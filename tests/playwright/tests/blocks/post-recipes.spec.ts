import { test, expect } from '../../utils/fixtures';
import { ensureUser, wpCliArgs } from '../../utils/wp-cli';
import { ADMIN_USER, CONTRIB_USER } from '../../utils/users';

type Call = { user: string; method: string; route: string; params?: Record<string, unknown> };

const AUTHOR_USER = { user: 'e2e_author', password: 'password', email: 'e2e_author@test.local', role: 'author' };
const EDITOR_USER = { user: 'e2e_editor', password: 'password', email: 'e2e_editor@test.local', role: 'editor' };

const [admin, contributor, author, editor] = [ADMIN_USER, CONTRIB_USER, AUTHOR_USER, EDITOR_USER].map(({ user }) => user);

const created: number[] = [];

/** Sends REST requests as the given users, in order. "@0@" stands for the ID in the first response. */
function rest(calls: Call[]): { status: number; data: any }[] {
  const results = JSON.parse(
    wpCliArgs([
      'eval',
      `
      $results = array();
      foreach (json_decode(base64_decode('${Buffer.from(JSON.stringify(calls)).toString('base64')}'), true) as $call) {
        $json = wp_json_encode($call);
        foreach ($results as $index => $result) {
          $json = str_replace("@$index@", (string) ($result['data']['id'] ?? 0), $json);
        }
        $call = json_decode($json, true);
        $user = get_user_by('login', $call['user']);
        wp_set_current_user($user ? $user->ID : 0);
        kses_init();
        $request = new WP_REST_Request($call['method'], $call['route']);
        $params  = $call['params'] ?? array();
        if ('GET' === $call['method']) {
          $request->set_query_params($params);
        } else {
          $request->set_header('Content-Type', 'application/json');
          $request->set_body(wp_json_encode($params));
        }
        $response  = rest_do_request($request);
        $results[] = array('status' => $response->get_status(), 'data' => $response->get_data());
      }
      echo wp_json_encode($results);
      `,
    ])
  );
  results.forEach(({ status, data }: any) => status === 201 && created.push(data.id));

  return results;
}

const createRecipe = (user: string, post: number | string): Call => ({ user, method: 'POST', route: '/cooked/v2/post-recipes', params: { post } });
const saveRecipe = (user: string, id: number | string, params: Record<string, unknown>): Call => ({
  user,
  method: 'PUT',
  route: `/wp/v2/cooked_recipe/${id}`,
  params,
});
const savePost = (user: string, id: number | string, params: Record<string, unknown>): Call => ({
  user,
  method: 'PUT',
  route: `/wp/v2/posts/${id}`,
  params,
});
const readRecipe = (user: string, id: number | string, context = 'edit'): Call => ({
  user,
  method: 'GET',
  route: `/wp/v2/cooked_recipe/${id}`,
  params: { context },
});
const block = (id: number | string) => `<!-- wp:cooked/recipe {"id":${id}} /-->`;

/** A draft post of the user with a saved draft recipe in it. */
function draftWithRecipe(user: string) {
  const [post, recipe] = rest([
    { user, method: 'POST', route: '/wp/v2/posts', params: { title: 'E2E post recipes', status: 'draft' } },
    createRecipe(user, '@0@'),
    saveRecipe(user, '@1@', {
      title: 'E2E recipe in a post',
      status: 'draft',
      cooked_recipe: { ingredients: [{ amount: '2', measurement: 'cup', name: 'flour' }], directions: [{ content: 'Mix.' }] },
    }),
    savePost(user, '@0@', { content: block('@1@') }),
  ]);

  return { postId: post.data.id as number, recipeId: recipe.data.id as number };
}

test.describe('Recipes created in a post', () => {
  test.beforeAll(() => {
    ensureUser(AUTHOR_USER);
    ensureUser(EDITOR_USER);
  });

  test.afterAll(() => {
    if (created.length) {
      wpCliArgs(['post', 'delete', ...created.map(String), '--force']);
    }
    wpCliArgs(['user', 'delete', author, editor, '--yes', '--reassign=1']);
  });

  test('every role creates recipes only in posts it can edit', () => {
    const own = [contributor, author, editor].map((user) => draftWithRecipe(user).recipeId);
    const adminPost = draftWithRecipe(admin).postId;

    const results = rest([
      createRecipe(contributor, adminPost),
      createRecipe(author, adminPost),
      createRecipe('nobody', adminPost),
      createRecipe(editor, own[0]),
      createRecipe(editor, adminPost),
      ...[...own, '@4@'].map((id) => readRecipe(admin, id)),
    ]);
    expect(results.slice(0, 5).map(({ status }) => status)).toEqual([403, 403, 401, 400, 201]);
    expect(results.slice(5).map(({ data }) => data.status)).toEqual(['draft', 'draft', 'draft', 'auto-draft']);
  });

  test('settings are only shown to and saved by users who can edit the recipe', () => {
    const { recipeId } = draftWithRecipe(admin);

    const results = rest([
      saveRecipe(admin, recipeId, { status: 'publish' }),
      readRecipe(editor, recipeId),
      readRecipe(editor, recipeId, 'view'),
      readRecipe(contributor, recipeId),
      { user: contributor, method: 'GET', route: '/wp/v2/cooked_recipe', params: { context: 'edit', include: [recipeId] } },
      saveRecipe(contributor, recipeId, { cooked_recipe: { notes: 'Changed' } }),
      saveRecipe(author, recipeId, { cooked_recipe: { notes: 'Changed' } }),
      saveRecipe(editor, recipeId, { cooked_recipe: { notes: ['No text'] } }),
      saveRecipe(editor, recipeId, { cooked_recipe: { notes: 'From the editor' } }),
    ]);

    expect(results[1].data.cooked_recipe.ingredients[0]).toMatchObject({ amount: '2', measurement: 'cup', name: 'flour' });
    expect(results[2].data).not.toHaveProperty('cooked_recipe');
    expect(results[3].status).toBe(403);
    // Whether the list holds the recipe at all depends on the version of WordPress.
    expect(results[4].status).toBe(200);
    expect(results[4].data.filter((recipe: any) => recipe.cooked_recipe)).toEqual([]);
    expect(results.slice(5).map(({ status }) => status)).toEqual([403, 403, 400, 200]);
    expect(results[8].data.cooked_recipe.notes).toBe('From the editor');
    expect(results[8].data.cooked_recipe.ingredients).toEqual(results[1].data.cooked_recipe.ingredients);
  });

  test('an editor who publishes the post of a contributor publishes its recipe', () => {
    const { postId, recipeId } = draftWithRecipe(contributor);

    const results = rest([
      saveRecipe(contributor, recipeId, { status: 'publish' }),
      savePost(contributor, postId, { status: 'pending' }),
      readRecipe(admin, recipeId),
      savePost(editor, postId, { status: 'publish' }),
      readRecipe(admin, recipeId),
      savePost(editor, postId, { status: 'draft' }),
      readRecipe(admin, recipeId),
    ]);
    expect(results.map(({ status }) => status)).toEqual([403, 200, 200, 200, 200, 200, 200]);
    expect([2, 4, 6].map((index) => results[index].data.status)).toEqual(['draft', 'publish', 'publish']);
    expect(results[4].data.slug).toMatch(/^e2e-recipe-in-a-post/);
  });

  test('a post does not publish the draft of someone else', () => {
    const { recipeId } = draftWithRecipe(admin);
    const { postId } = draftWithRecipe(author);

    const [post, recipe] = rest([
      savePost(author, postId, { content: block(recipeId), status: 'publish', meta: { _cooked_parent_post: postId } }),
      readRecipe(admin, recipeId),
    ]);
    expect(post.data.status).toBe('publish');
    expect(recipe.data.status).toBe('draft');
  });

  test('a scheduled post publishes its recipe without a logged-in user', () => {
    const { postId, recipeId } = draftWithRecipe(author);
    const date = new Date(Date.now() + 3 * 24 * 3600 * 1000).toISOString().slice(0, 19);
    const [post, before] = rest([savePost(author, postId, { status: 'future', date_gmt: date }), readRecipe(admin, recipeId)]);
    expect([post.data.status, before.data.status]).toEqual(['future', 'draft']);

    // HTML that only an administrator may add stays in the recipe.
    const content = '<p>Mix.</p><iframe src="https://example.com/"></iframe>';
    wpCliArgs(['eval', `kses_remove_filters(); wp_update_post(array('ID' => ${recipeId}, 'post_content' => '${content}'));`]);
    wpCliArgs(['eval', `wp_set_current_user(0); kses_init(); wp_publish_post(${postId});`]);

    const [after] = rest([readRecipe(admin, recipeId)]);
    expect(after.data.status).toBe('publish');
    expect(after.data.slug).toMatch(/^e2e-recipe-in-a-post/);
    expect(after.data.cooked_recipe).toEqual(before.data.cooked_recipe);
    expect(wpCliArgs(['post', 'get', String(recipeId), '--field=post_content']).trim()).toBe(content);
  });

  test('a post with a password shows its recipe behind that password only', async ({ page }) => {
    const { postId, recipeId } = draftWithRecipe(admin);
    const results = rest([
      savePost(admin, postId, { status: 'publish', password: 'family' }),
      savePost(admin, postId, { title: 'E2E post recipes again' }),
      readRecipe(admin, recipeId),
    ]);
    expect(results[2].data.status).toBe('draft');

    const response = await page.goto(`/?post_type=cp_recipe&p=${recipeId}`);
    expect(response?.status()).toBe(404);

    await page.goto(`/?p=${postId}`);
    await expect(page.locator('.cooked-recipe-embed')).toHaveCount(0);
    await page.locator('input[name="post_password"]').fill('family');
    await page.locator('input[name="post_password"]').press('Enter');
    await expect(page.locator('.cooked-recipe-embed')).toContainText('flour');
    await expect(page.locator('.cooked-recipe-embed .cooked-print')).toHaveCount(0);

    // Without the password, the recipe is as public as its post.
    const [, recipe] = rest([savePost(admin, postId, { password: '' }), readRecipe(admin, recipeId)]);
    expect(recipe.data.status).toBe('publish');
  });

  test('a private post shows its recipe to those who can read it', async ({ adminContext }) => {
    const { postId, recipeId } = draftWithRecipe(author);
    const [, recipe] = rest([savePost(author, postId, { status: 'private' }), readRecipe(admin, recipeId)]);
    expect(recipe.data.status).toBe('draft');

    const page = await adminContext.newPage();
    await page.goto(`/?p=${postId}`);
    await expect(page.locator('.cooked-recipe-embed')).toContainText('flour');
  });

  test('a Query Loop in another post does not show the draft', async ({ page }) => {
    const { postId, recipeId } = draftWithRecipe(author);
    const title = `E2E loop item ${postId}`;
    const query = JSON.stringify({ queryId: 1, query: { perPage: 2, postType: 'post', search: title, inherit: false } });
    const loop = `<!-- wp:query ${query} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /-->${block(recipeId)}<!-- /wp:post-template --></div><!-- /wp:query -->`;

    // The author took the recipe out of the post, so it was not published with it.
    const [, recipe, listing] = rest([
      savePost(author, postId, { title, content: '<!-- wp:paragraph --><p>No recipe</p><!-- /wp:paragraph -->', status: 'publish' }),
      readRecipe(admin, recipeId),
      { user: contributor, method: 'POST', route: '/wp/v2/posts', params: { title: 'E2E listing', status: 'draft', content: loop } },
      savePost(admin, '@2@', { status: 'publish' }),
    ]);
    expect(recipe.data.status).toBe('draft');

    await page.goto(`/?p=${listing.data.id}`);
    await expect(page.locator('.wp-block-post-title', { hasText: title })).toBeVisible();
    await expect(page.locator('.cooked-recipe-embed', { hasText: 'flour' })).toHaveCount(0);
  });

  test('the posts that show a recipe are found by its exact ID', () => {
    const { postId, recipeId } = draftWithRecipe(admin);
    const content = [
      `<!-- wp:cooked/recipe {"layout":"modern","id":${recipeId}} /-->`,
      `<!-- wp:cooked/recipe-ingredients {"id":${recipeId},"checkboxes":false} /-->`,
      `[cooked-recipe id=${recipeId}]`,
      `[cooked-ingredients show_header="true" id='${recipeId}']`,
      `<!-- wp:cooked/recipe {"id":${recipeId}1} /--><!-- wp:image {"id":${recipeId}} /-->`,
      `[cooked-recipe id="1${recipeId}"]`,
    ].map((text): Call => ({ user: admin, method: 'POST', route: '/wp/v2/posts', params: { title: 'E2E usage', status: 'draft', content: text } }));

    const results = rest([...content, { user: admin, method: 'GET', route: `/cooked/v2/post-recipes/${recipeId}/posts`, params: { exclude: postId } }]);
    expect(results[6].data.total).toBe(4);
  });
});
