import { test, expect } from '../../utils/fixtures';
import { gotoSettingsSection, saveSettings } from '../../utils/settings';
import { ADMIN_USER, CONTRIB_USER } from '../../utils/users';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

test.describe.configure({ mode: 'serial' });

type Result = { error?: string; data?: Record<string, any> };

const word = `qzagent${Date.now()}`;
const created: number[] = [];
let originalSettings: Record<string, unknown> = {};

/** Run abilities as a user, as an MCP client does. Each call is [ability, input]. */
function run(user: string, calls: [string, unknown][], setup = ''): Result[] {
  const php = `
    ${setup}
    $user = get_user_by('login', '${user}');
    wp_set_current_user($user ? $user->ID : 0);
    $results = array();
    foreach (json_decode(base64_decode('${Buffer.from(JSON.stringify(calls)).toString('base64')}'), true) as $call) {
      $ability = wp_has_ability('cooked/' . $call[0]) ? wp_get_ability('cooked/' . $call[0]) : null;
      $result = $ability ? $ability->execute($call[1]) : new WP_Error('not_registered');
      $results[] = is_wp_error($result) ? array('error' => $result->get_error_code()) : array('data' => $result);
    }
    echo wp_json_encode($results);
  `;
  return JSON.parse(wpCliArgs(['eval', php])) as Result[];
}

function createRecipe(author: string, fields: Record<string, string>): number {
  const id = Number(
    wpCliArgs([
      'post',
      'create',
      '--post_type=cp_recipe',
      `--post_author=${wpCliArgs(['user', 'get', author, '--field=ID'])}`,
      ...Object.entries({ post_title: `000 E2E ${word}`, ...fields }).map(([key, value]) => `--${key}=${value}`),
      '--porcelain',
    ])
  );
  created.push(id);
  const settings = {
    cooked_version: '2.0.0',
    nutrition: { servings: '4' },
    ingredients: { i1: { amount: '2', measurement: 'cup', name: 'all-purpose flour' } },
    directions: { d1: { content: 'Mix.' } },
  };
  wpCliArgs(['post', 'meta', 'update', String(id), '_recipe_settings', JSON.stringify(settings), '--format=json']);
  return id;
}

const field = (id: number, name: string) => wpCliArgs(['post', 'get', String(id), `--field=${name}`]);

test.beforeAll(() => {
  test.skip(wpCliArgs(['eval', "echo function_exists('wp_register_ability') ? 1 : 0;"]) !== '1', 'The Abilities API needs WordPress 6.9.');
  originalSettings = getCookedSettings();
  setCookedSettings({ ...originalSettings, agent_abilities: ['draft_write'] });
});

test.afterAll(() => {
  created.forEach((id) => deletePost(id));
  if (Object.keys(originalSettings).length) {
    setCookedSettings(originalSettings);
  }
});

test('the abilities that write exist only after the setting is turned on', async ({ adminContext }) => {
  setCookedSettings({ ...originalSettings, admin_interface: [], agent_abilities: [] });
  const calls: [string, unknown][] = [
    ['create-recipe-draft', { title: word }],
    ['update-recipe', { id: 1, title: word }],
    ['list-taxonomies', {}],
  ];
  expect(run(ADMIN_USER.user, calls).map((result) => result.error)).toEqual(['not_registered', 'not_registered', undefined]);

  const page = await adminContext.newPage();
  await gotoSettingsSection(page, 'recipe_settings');
  const option = page.getByLabel('Let AI Agents Create and Edit Draft Recipes');
  await expect(option).not.toBeChecked();
  await expect(page.getByRole('link', { name: 'How to connect an agent' })).toHaveAttribute('href', 'https://docs.cooked.pro/docs/ai-agents/');
  await option.click();
  await saveSettings(page);
  expect(getCookedSettings().agent_abilities).toEqual(['draft_write']);
});

test('an agent creates drafts only, and never publishes', () => {
  const recipe = { title: `000 E2E ${word}`, servings: 4, ingredients: [{ amount: '1 1/2', unit: 'cups', name: 'flour' }] };
  const [draft, withStatus] = run(CONTRIB_USER.user, [
    ['create-recipe-draft', recipe],
    ['create-recipe-draft', { ...recipe, status: 'publish' }],
  ]);

  const id = draft.data?.id as number;
  created.push(id);
  expect(field(id, 'post_status')).toBe('draft');
  expect(withStatus.error).toBe('ability_invalid_input');
});

test('published, scheduled and private recipes are refused, a pending one becomes a draft', () => {
  const update = (id: number) => run(ADMIN_USER.user, [['update-recipe', { id, title: 'Changed' }]])[0].error;

  const refused: Record<string, string>[] = [{ post_status: 'publish' }, { post_status: 'private' }, { post_status: 'future', post_date: '2090-01-01 00:00:00' }];
  for (const fields of refused) {
    const id = createRecipe(ADMIN_USER.user, fields);
    expect(update(id), fields.post_status).toBe('cooked_recipe_not_draft');
    expect(field(id, 'post_status')).toBe(fields.post_status);
    expect(field(id, 'post_title')).toContain(word);
  }

  const pending = createRecipe(ADMIN_USER.user, { post_status: 'pending' });
  expect(update(pending)).toBeUndefined();
  expect(field(pending, 'post_status')).toBe('draft');
  expect(field(pending, 'post_title')).toBe('Changed');
});

test('an agent sets existing recipe terms, and nothing else', () => {
  const terms = JSON.parse(
    wpCliArgs(['eval', `
      $ids = array();
      foreach (array('cp_recipe_category', 'cp_recipe_category', 'category') as $i => $taxonomy) {
        $ids[] = wp_insert_term('${word} ' . $i, $taxonomy)['term_id'];
      }
      echo wp_json_encode($ids);`])
  ) as number[];
  const saved = (id: number) => JSON.parse(wpCliArgs(['post', 'term', 'list', String(id), 'cp_recipe_category', '--field=term_id', '--format=json'])).map(Number);

  try {
    const [draft, blogCategory] = run(CONTRIB_USER.user, [
      ['create-recipe-draft', { title: `000 E2E ${word}`, term_ids: [terms[0]] }],
      ['create-recipe-draft', { title: `000 E2E ${word}`, term_ids: [terms[2]] }],
    ]);
    const id = draft.data?.id as number;
    created.push(id);
    expect(saved(id)).toEqual([terms[0]]);
    expect(blogCategory.error).toBe('cooked_term_not_found');

    run(CONTRIB_USER.user, [['update-recipe', { id, excerpt: 'Changed' }]]);
    expect(saved(id)).toEqual([terms[0]]);
    run(CONTRIB_USER.user, [['update-recipe', { id, term_ids: [terms[1]] }]]);
    expect(saved(id)).toEqual([terms[1]]);

    const deny = `add_filter('user_has_cap', function ($caps) { return array('assign_e2e' => false) + $caps; });
      get_taxonomy('cp_recipe_category')->cap->assign_terms = 'assign_e2e';`;
    expect(run(CONTRIB_USER.user, [['update-recipe', { id, term_ids: [] }]], deny)[0].error).toBe('cooked_terms_forbidden');
    expect(saved(id)).toEqual([terms[1]]);

    run(CONTRIB_USER.user, [['update-recipe', { id, term_ids: [] }]]);
    expect(saved(id)).toEqual([]);
  } finally {
    wpCliArgs(['term', 'delete', 'cp_recipe_category', String(terms[0]), String(terms[1])]);
    wpCliArgs(['term', 'delete', 'category', String(terms[2])]);
  }
});

test("an agent cannot open or edit another user's draft", () => {
  const draft = createRecipe(ADMIN_USER.user, { post_status: 'draft' });
  const published = createRecipe(ADMIN_USER.user, { post_status: 'publish' });
  const results = run(CONTRIB_USER.user, [
    ['get-recipe', { id: draft }],
    ['update-recipe', { id: draft, title: 'Changed' }],
    ['update-recipe', { id: published, title: 'Changed' }],
    ['search-recipes', { search: word, status: 'draft' }],
  ]);

  expect(results.slice(0, 3).map((result) => result.error)).toEqual([
    'cooked_recipe_not_found',
    'cooked_recipe_not_found',
    'cooked_recipe_forbidden',
  ]);
  expect(results[3].data?.recipes.map((recipe: { id: number }) => recipe.id)).not.toContain(draft);
  expect(field(draft, 'post_title')).toContain(word);
});

test('users without the capability and logged-out visitors are refused', () => {
  const calls: [string, unknown][] = [
    ['create-recipe-draft', { title: word }],
    ['search-recipes', {}],
  ];
  const subscriber = `$user = new WP_User(get_user_by('login', '${CONTRIB_USER.user}')->ID);
    add_filter('user_has_cap', function ($caps) { return array('read' => true, 'exist' => true); });`;

  expect(run(CONTRIB_USER.user, calls, subscriber).map((result) => result.error)).toEqual(['ability_invalid_permissions', undefined]);
  expect(run('', calls).map((result) => result.error)).toEqual(['ability_invalid_permissions', 'ability_invalid_permissions']);
});

test('a recipe that an agent reads can be sent back', () => {
  const id = createRecipe(CONTRIB_USER.user, { post_status: 'draft' });
  const image = wpCliArgs(['eval', "echo get_posts(array('post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids'))[0] ?? 0;"]);
  const settings = {
    cooked_version: '2.0.0',
    difficulty_level: '2',
    prep_time: 7.5,
    cook_time: 22.5,
    total_time: 30,
    nutrition: { servings: '4', calories: '120' },
    ingredients: { i0: { section_heading_name: 'Dough' }, i1: { amount: '2', measurement: 'cup', name: 'flour', sub_amount: '1', sub_measurement: 'cup', sub_name: 'spelt' } },
    directions: { d0: { section_heading_name: 'Bake' }, d1: { content: 'Mix.', image }, d2: { content: '' } },
  };
  wpCliArgs(['post', 'meta', 'update', String(id), '_recipe_settings', JSON.stringify(settings), '--format=json']);
  const read = () => run(CONTRIB_USER.user, [['get-recipe', { id }]])[0].data!;

  const recipe = read();
  expect(recipe.directions).toHaveLength(2);
  const description = wpCliArgs(['eval', "echo wp_get_ability('cooked/update-recipe')->get_description();"]);
  const refused = description.match(/refused here: ([^.]+)\./)![1].split(', ');
  const fields = Object.fromEntries(Object.entries(recipe).filter(([name]) => !refused.includes(name)));
  expect(run(CONTRIB_USER.user, [['update-recipe', recipe]])[0].error).toBe('ability_invalid_input');
  expect(run(CONTRIB_USER.user, [['update-recipe', fields]])[0].error).toBeUndefined();
  // WordPress moves the date of a draft with every save.
  expect(read()).toEqual({ ...recipe, date: expect.any(String) });

  expect(run(CONTRIB_USER.user, [['update-recipe', { id, cook_time: 25, difficulty: 0 }]])[0].error).toBeUndefined();
  expect(read()).toMatchObject({ total_time: 32.5, difficulty: 0 });
});

test('search takes a limited number of terms, and only editors see unused ones', () => {
  const term = Number(wpCliArgs(['term', 'create', 'cp_recipe_category', `${word} unused`, '--porcelain']));
  const calls: [string, unknown][] = [
    ['search-recipes', { term_ids: Array(20).fill(term) }],
    ['search-recipes', { term_ids: Array(21).fill(term) }],
    ['list-taxonomies', { taxonomy: 'cp_recipe_category', search: word }],
  ];
  const subscriber = `add_filter('user_has_cap', function ($caps) { return array('read' => true, 'exist' => true); });`;

  try {
    const [found, tooMany, all] = run(CONTRIB_USER.user, calls);
    expect(found.data?.total).toBe(0);
    expect(tooMany.error).toBe('ability_invalid_input');
    expect(all.data?.taxonomies[0].terms.map((item: { id: number }) => item.id)).toEqual([term]);
    expect(run(CONTRIB_USER.user, calls.slice(2), subscriber)[0].data?.taxonomies[0].terms).toEqual([]);
  } finally {
    wpCliArgs(['term', 'delete', 'cp_recipe_category', String(term)]);
  }
});

test('malformed ingredients are refused and create nothing', () => {
  const bad = [[{ amount: '1-2', name: 'eggs' }], [{ amount: 'a pinch', name: 'salt' }], [{}], ['flour'], [{ name: { a: 1 } }], [{ name: 'a', url: 'x' }]];
  const results = run(
    CONTRIB_USER.user,
    bad.map((ingredients) => ['create-recipe-draft', { title: `Malformed ${word}`, ingredients }])
  );

  expect(results.every((result) => result.error)).toBe(true);
  expect(wpCliArgs(['post', 'list', '--post_type=cp_recipe', '--post_status=any', `--title=Malformed ${word}`, '--format=count'])).toBe('0');
});

test('password-protected and members-only recipes stay closed', () => {
  const secret = createRecipe(ADMIN_USER.user, { post_status: 'publish', post_password: 'secret' });
  const members = createRecipe(ADMIN_USER.user, { post_status: 'publish' });
  const open = createRecipe(ADMIN_USER.user, { post_status: 'publish' });
  const restrict = `add_filter('cooked_membership_restricted', function ($restricted, $post) {
    return ${members} === (int) (is_object($post) ? $post->ID : $post) ? true : $restricted;
  }, 10, 2);`;

  const calls: [string, unknown][] = [secret, members, open].flatMap((id): [string, unknown][] => [
    ['get-recipe', { id }],
    ['get-recipe-scaled', { id, servings: 8 }],
    ['get-shopping-list', { recipes: [{ id }] }],
  ]);
  const results = run(CONTRIB_USER.user, [...calls, ['search-recipes', { search: word, per_page: 50 }]], restrict);

  expect(results.slice(0, 6).map((result) => result.error)).toEqual(Array(6).fill('cooked_recipe_not_found'));
  expect(results.slice(6, 9).map((result) => result.error)).toEqual(Array(3).fill(undefined));
  expect(results[7].data?.ingredients[0].text).toBe('4 cups all-purpose flour');

  const found = results[9].data?.recipes.map((recipe: { id: number }) => recipe.id);
  expect(found).toContain(open);
  expect(found).not.toContain(secret);
  expect(found).not.toContain(members);
});
