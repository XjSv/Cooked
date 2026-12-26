import type { FrameLocator, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

const TITLE = 'E2E Recipe Form';

let ids: number[] = [];

const create = (type: string, status: string, content = '') => {
  const id = Number(
    wpCliArgs(['post', 'create', `--post_type=${type}`, `--post_title=${TITLE}`, `--post_status=${status}`, `--post_content=${content}`, '--porcelain'])
  );
  ids.push(id);

  return id;
};

const recipeInfo = (id: number) =>
  JSON.parse(
    wpCliArgs([
      'eval',
      `$post = get_post(${id}); echo wp_json_encode(array('title' => $post->post_title, 'status' => $post->post_status, 'content' => $post->post_content, 'parent' => (int) get_post_meta(${id}, '_cooked_parent_post', true), 'settings' => get_post_meta(${id}, '_recipe_settings', true)));`,
    ])
  );

const storeSettings = (id: number, settings: Record<string, unknown>) =>
  wpCliArgs([
    'eval',
    `update_post_meta(${id}, '_recipe_settings', wp_slash(json_decode(base64_decode('${Buffer.from(JSON.stringify(settings)).toString('base64')}'), true)));`,
  ]);

const SETTINGS = {
  cooked_version: '2.0.0',
  notes: 'Old notes',
  nutrition: { servings: '4', calories: '120' },
  ingredients: {
    a902: { amount: '&frac12;', measurement: 'cup', name: 'flour', url: 'https://example.com/flour', description: 'Sifted &amp; dry' },
    a101: { section_heading_name: 'Topping', section_heading_element: 'h3' },
    i3: { amount: '1', measurement: 'tsp', name: 'salt', substitutions: [{ amount: '2', measurement: 'tsp', name: 'soy sauce' }] },
  },
  directions: { d1: { content: 'Mix.', video: '' } },
};

async function openEditor(page: Page, postId?: number): Promise<FrameLocator> {
  await page.goto(postId ? `/wp-admin/post.php?post=${postId}&action=edit` : '/wp-admin/post-new.php');
  await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/recipe'));
  await page.evaluate(() => {
    const { dispatch } = (window as any).wp.data;
    dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
  });

  return page.frameLocator('iframe[name="editor-canvas"]');
}

/** Selects the first block and presses a button in its toolbar. */
async function toolbar(page: Page, name: string) {
  await page.evaluate(() => {
    const { select, dispatch } = (window as any).wp.data;
    dispatch('core/block-editor').selectBlock(select('core/block-editor').getBlocks()[0].clientId);
  });
  await page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name, exact: true }).click();
}

const blockId = (page: Page) =>
  page.evaluate(() => (window as any).wp.data.select('core/block-editor').getBlocks()[0].attributes.id as number);

const postId = (page: Page) => page.evaluate(() => (window as any).wp.data.select('core/editor').getCurrentPostId() as number);

async function newPostWithRecipe(page: Page) {
  const canvas = await openEditor(page);
  await page.evaluate((title) => {
    const { data, blocks } = (window as any).wp;
    data.dispatch('core/editor').editPost({ title });
    data.dispatch('core/block-editor').insertBlock(blocks.createBlock('cooked/recipe'));
  }, TITLE);
  await canvas.getByRole('button', { name: 'Create a recipe' }).click();
  await expect(canvas.getByLabel('Recipe title')).toBeVisible();

  const recipeId = await blockId(page);
  ids.push(await postId(page), recipeId);

  return { canvas, recipeId };
}

/** Opens the form of a saved recipe in a post with the given status. */
async function editRecipe(page: Page, recipeId: number, status: string) {
  const post = create('post', status, `<!-- wp:cooked/recipe {"id":${recipeId}} /-->`);
  const canvas = await openEditor(page, post);
  await expect(canvas.locator('.cooked-recipe-embed')).toBeVisible();
  await toolbar(page, 'Edit');
  await expect(canvas.getByLabel('Recipe title')).toBeVisible();

  return { canvas, post };
}

const saved = (page: Page) => expect(page.getByTestId('snackbar').filter({ hasText: /saved|updated|published/i }).first()).toBeVisible();

test.describe('Recipe form in a post', () => {
  test.afterEach(() => {
    ids.forEach(deletePost);
    ids = [];
  });

  test('a new recipe is written in a new post and published with it', async ({ adminContext, page: visitor }) => {
    const page = await adminContext.newPage();
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const { canvas, recipeId } = await newPostWithRecipe(page);

    await canvas.getByLabel('Recipe title').fill('E2E Soup');
    await canvas.getByLabel('Recipe Excerpt').fill('A quick soup.');
    await canvas.getByLabel('Prep Time (minutes)').fill('10');
    await canvas.getByLabel('Cook Time (minutes)').fill('25');
    await expect(canvas.getByLabel('Total Time (minutes)')).toHaveValue('35');
    await canvas.getByLabel('Servings').fill('4');

    await canvas.getByRole('button', { name: 'Add Ingredient', exact: true }).click();
    const first = canvas.getByRole('group', { name: 'Ingredients: row 1' });
    await expect(first.getByLabel('Amount')).toBeFocused();
    await first.getByLabel('Amount').fill('1/2');
    await first.getByLabel('Measurement').selectOption('cup');
    await first.getByLabel('Item').fill('Salt & pepper');

    await canvas.getByRole('button', { name: 'Bulk Add Ingredients' }).click();
    await canvas.getByRole('textbox', { name: 'Bulk Add Ingredients' }).fill('For the top:\n- 2 tbsp olive oil\n2-3 cloves garlic');
    await canvas.getByRole('button', { name: 'Add lines' }).click();
    await expect(canvas.getByRole('group', { name: 'Ingredients: row 2' }).getByLabel('Section heading')).toHaveValue('For the top');
    await expect(canvas.getByRole('group', { name: 'Ingredients: row 3' }).getByLabel('Measurement')).toHaveValue('tbsp');
    await expect(canvas.getByRole('group', { name: 'Ingredients: row 4' }).getByLabel('Item')).toHaveValue('2-3 cloves garlic');
    await expect(canvas.getByText('Ranges are not supported as an amount.').first()).toBeVisible();

    await canvas.getByRole('button', { name: 'Add Direction', exact: true }).click();
    await canvas.getByLabel('Step 1').fill('Boil it.');
    // Left empty on purpose.
    await canvas.getByRole('button', { name: 'Add Direction', exact: true }).click();
    await expectAccessible(page, { include: [['iframe[name="editor-canvas"]', '.cooked-recipe-form']] });

    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    await page.getByLabel('Editor publish').getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(page.getByLabel('Editor publish').getByText('is now live')).toBeVisible();

    const recipe = recipeInfo(recipeId);
    expect(recipe).toMatchObject({ title: 'E2E Soup', status: 'publish', parent: await postId(page) });
    expect(Object.values(recipe.settings.directions)).toHaveLength(1);
    expect(recipe.settings.total_time).toEqual(35);
    expect(recipe.content).toContain('Boil it.');

    await visitor.goto(`/?p=${await postId(page)}`);
    const embed = visitor.locator(`#cooked-recipe-embed-${recipeId}`);
    await expect(embed).toContainText('Salt & pepper');
    await expect(embed).toContainText('Boil it.');
    const schema = (await visitor.locator('script[type="application/ld+json"]').allTextContents()).join('');
    expect(schema).toContain('E2E Soup');
    expect(schema).toContain('"Recipe"');
    expect(errors).toEqual([]);
  });

  test('an edit keeps the fields the form does not show', async ({ adminContext }) => {
    const recipeId = create('cp_recipe', 'publish');
    storeSettings(recipeId, SETTINGS);
    const page = await adminContext.newPage();
    const { canvas, post } = await editRecipe(page, recipeId, 'publish');

    const row = canvas.getByRole('group', { name: 'Ingredients: row 1' });
    await expect(row.getByLabel('Amount')).toHaveValue('½');
    await row.getByLabel('Item').fill('rye flour');
    await canvas.getByRole('group', { name: 'Ingredients: row 3' }).getByRole('button', { name: 'Move up' }).click();
    await expect(canvas.getByRole('group', { name: 'Ingredients: row 2' }).getByRole('button', { name: 'Move up' })).toBeFocused();
    await canvas.getByLabel('Servings').fill('6');

    // Only the recipe changed, and one click on the post's button saves it.
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saved(page);

    const { settings } = recipeInfo(recipeId);
    expect(Object.keys(settings.ingredients)).toEqual(['a902', 'i3', 'a101']);
    expect(settings.ingredients.a902).toMatchObject({ ...SETTINGS.ingredients.a902, name: 'rye flour' });
    expect(settings.ingredients.i3).toMatchObject(SETTINGS.ingredients.i3);
    expect(settings.nutrition).toEqual({ servings: '6', calories: '120' });
    expect(settings.notes).toBe('Old notes');
    expect(settings.directions).toEqual(SETTINGS.directions);

    const content = wpCliArgs(['post', 'get', String(post), '--field=post_content']);
    expect(content.trim()).toBe(`<!-- wp:cooked/recipe {"id":${recipeId}} /-->`);

    await toolbar(page, 'Preview');
    await expect(canvas.locator('.cooked-recipe-embed')).toContainText('rye flour');
    await expect(canvas.getByText('as it was last saved')).toHaveCount(0);
  });

  test('undo goes back one field at a time, also after saving', async ({ adminContext }) => {
    const recipeId = create('cp_recipe', 'publish');
    storeSettings(recipeId, SETTINGS);
    const page = await adminContext.newPage();
    const { canvas } = await editRecipe(page, recipeId, 'publish');
    const undo = () => page.evaluate(() => (window as any).wp.data.dispatch('core/editor').undo());

    await canvas.getByLabel('Recipe title').press('End');
    await canvas.getByLabel('Recipe title').pressSequentially(' two');
    await canvas.getByLabel('Recipe Notes').press('End');
    await canvas.getByLabel('Recipe Notes').pressSequentially(' more');
    await undo();
    await expect(canvas.getByLabel('Recipe Notes')).toHaveValue('Old notes');
    await expect(canvas.getByLabel('Recipe title')).toHaveValue(`${TITLE} two`);

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saved(page);
    expect(recipeInfo(recipeId).title).toBe(`${TITLE} two`);

    await undo();
    await expect(canvas.getByLabel('Recipe title')).toHaveValue(TITLE);
    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost());
    expect(recipeInfo(recipeId).title).toBe(TITLE);
  });

  test('saving a draft post saves its draft recipe', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { canvas, recipeId } = await newPostWithRecipe(page);
    await canvas.getByLabel('Recipe title').fill('E2E Draft Soup');
    await page.getByRole('button', { name: 'Save draft' }).click();
    await saved(page);
    expect(recipeInfo(recipeId)).toMatchObject({ title: 'E2E Draft Soup', status: 'draft' });

    // A change to the recipe alone can be saved too.
    await canvas.getByLabel('Recipe Notes').fill('Serve hot.');
    await expect(page.getByRole('button', { name: 'Save draft' })).toBeEnabled();

    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').autosave());
    expect(recipeInfo(recipeId).settings.notes).toBe('Serve hot.');
  });

  test('an autosave or a preview does not change a published recipe', async ({ adminContext }) => {
    const recipeId = create('cp_recipe', 'publish');
    storeSettings(recipeId, SETTINGS);
    const page = await adminContext.newPage();
    const { canvas } = await editRecipe(page, recipeId, 'draft');
    await expect(canvas.getByText('Your changes show everywhere this recipe is used')).toBeVisible();

    await canvas.getByLabel('Recipe Notes').fill('Not ready');
    const locked = () => page.evaluate(() => (window as any).wp.data.select('core/editor').isPostAutosavingLocked());
    expect(await locked()).toBe(true);
    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost({ isPreview: true }));
    expect(recipeInfo(recipeId).settings.notes).toBe('Old notes');

    await page.getByRole('button', { name: 'Save draft' }).click();
    await saved(page);
    expect(recipeInfo(recipeId).settings.notes).toBe('Not ready');
    expect(await locked()).toBe(false);
  });

  test('a recipe that was changed somewhere else is not overwritten', async ({ adminContext }) => {
    const recipeId = create('cp_recipe', 'publish');
    storeSettings(recipeId, SETTINGS);
    const page = await adminContext.newPage();
    const { canvas } = await editRecipe(page, recipeId, 'publish');
    storeSettings(recipeId, { ...SETTINGS, notes: 'From the recipe editor' });

    await canvas.getByLabel('Recipe Notes').fill('From the post');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('The recipe was changed somewhere else').first()).toBeVisible();
    expect(recipeInfo(recipeId).settings.notes).toBe('From the recipe editor');
  });

  test('a recipe created in a published post is published with the next save', async ({ adminContext }) => {
    const post = create('post', 'publish', '<!-- wp:cooked/recipe /-->');
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, post);
    await canvas.getByRole('button', { name: 'Create a recipe' }).click();
    await canvas.getByLabel('Recipe title').fill('E2E Late Soup');
    const recipeId = await blockId(page);
    ids.push(recipeId);

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saved(page);
    expect(recipeInfo(recipeId)).toMatchObject({ title: 'E2E Late Soup', status: 'publish', parent: post });
    await expect(canvas.getByText('saved and published together')).toHaveCount(0);
  });

  test('a new recipe stays a draft when the update of its post fails', async ({ adminContext }) => {
    const post = create('post', 'publish', '<!-- wp:cooked/recipe /-->');
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, post);
    await canvas.getByRole('button', { name: 'Create a recipe' }).click();
    await canvas.getByLabel('Recipe title').fill('E2E Failed Soup');
    const recipeId = await blockId(page);
    ids.push(recipeId);

    const url = (address: URL) => decodeURIComponent(address.href).includes(`/wp/v2/posts/${post}`);
    await page.route(url, (route) => ('GET' === route.request().method() ? route.fallback() : route.abort()));
    const update = () => page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost());
    await update();
    expect(recipeInfo(recipeId)).toMatchObject({ title: 'E2E Failed Soup', status: 'draft' });

    await page.unroute(url);
    await update();
    expect(recipeInfo(recipeId).status).toBe('publish');
  });

  test('says when the recipe stays in the post', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { canvas, recipeId } = await newPostWithRecipe(page);
    const edit = (changes: Record<string, unknown>) =>
      page.evaluate((edits) => (window as any).wp.data.dispatch('core/editor').editPost(edits), changes);

    await expect(canvas.getByText('saved and published together')).toBeVisible();
    await edit({ password: 'family' });
    await expect(canvas.getByText('only this post shows it')).toBeVisible();
    await edit({ password: '', status: 'publish' });
    await canvas.getByLabel('Recipe title').fill('E2E Public Soup');
    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost());
    expect(recipeInfo(recipeId).status).toBe('publish');
    await edit({ password: 'family' });
    await expect(canvas.getByText('This recipe is public')).toBeVisible();
  });

  test('says that a recipe without ingredients in its block stays in the post', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { canvas, recipeId } = await newPostWithRecipe(page);
    await expect(canvas.getByText('saved and published together')).toBeVisible();

    await page.evaluate((id) => {
      const { data, blocks } = (window as any).wp;
      const [recipe] = data.select('core/block-editor').getBlocks();
      data.dispatch('core/block-editor').replaceBlock(recipe.clientId, blocks.createBlock('cooked/recipe-ingredients', { id }));
    }, recipeId);
    await expect(canvas.getByText('only this post shows it')).toBeVisible();

    await toolbar(page, 'Edit');
    await canvas.getByRole('button', { name: 'Add Ingredient', exact: true }).click();
    await expect(canvas.getByText('only this post shows it')).toBeVisible();
    await canvas.getByRole('group', { name: 'Ingredients: row 1' }).getByLabel('Item').fill('flour');
    await expect(canvas.getByText('saved and published together')).toBeVisible();
  });

  test('says where else a recipe is used, and a copy takes the unsaved changes along', async ({ adminContext }) => {
    const recipeId = create('cp_recipe', 'publish');
    storeSettings(recipeId, { ...SETTINGS, notes: 'Back\\slash' });
    wpCliArgs(['eval', `update_post_meta(${recipeId}, '_cooked_template', 'modern');`]);
    const other = create('post', 'publish', `[cooked-recipe id="${recipeId}"]`);
    const page = await adminContext.newPage();
    const { canvas, post } = await editRecipe(page, recipeId, 'draft');

    const notice = canvas.locator('.components-notice').filter({ hasText: 'Your changes show everywhere' });
    await expect(notice.getByRole('link')).toHaveCount(1);
    await expect(notice.getByRole('link')).toHaveAttribute('href', new RegExp(`post=${other}&`));

    await canvas.getByLabel('Servings').fill('8');
    await notice.getByRole('button', { name: 'Make a copy' }).click();
    await expect(canvas.getByLabel('Recipe title')).toHaveValue(`${TITLE} (copy)`);
    await expect(canvas.getByLabel('Servings')).toHaveValue('8');
    await expect(notice).toHaveCount(0);
    const copyId = await blockId(page);
    ids.push(copyId);

    await page.getByRole('button', { name: 'Save draft' }).click();
    await saved(page);
    expect(await page.evaluate(() => (window as any).wp.data.select('core/editor').isPostAutosavingLocked())).toBe(false);

    const copy = recipeInfo(copyId);
    expect(copy).toMatchObject({ title: `${TITLE} (copy)`, status: 'draft', parent: post });
    expect(copy.settings.notes).toBe('Back\\slash');
    expect(copy.settings.nutrition).toEqual({ servings: '8', calories: '120' });
    expect(copy.settings.ingredients.a902).toMatchObject(SETTINGS.ingredients.a902);
    expect(wpCliArgs(['post', 'meta', 'get', String(copyId), '_cooked_template']).trim()).toBe('modern');
    expect(recipeInfo(recipeId)).toMatchObject({ title: TITLE, settings: { nutrition: { servings: '4' } } });
  });

  test('says who has the recipe open in the recipe editor', async ({ adminContext }) => {
    const recipeId = create('cp_recipe', 'publish');
    wpCliArgs(['eval', `update_post_meta(${recipeId}, '_edit_lock', time() . ':' . get_user_by('login', 'e2e_contributor')->ID);`]);
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, create('post', 'draft', `<!-- wp:cooked/recipe {"id":${recipeId}} /-->`));

    await expect(canvas.getByText('is editing this recipe in the recipe editor right now')).toBeVisible();
  });

  test('a step gets a photo from the media library', async ({ adminContext }) => {
    const image = Number(wpCliArgs(['post', 'list', '--post_type=attachment', '--post_mime_type=image/jpeg', '--posts_per_page=1', '--field=ID']));
    const recipeId = create('cp_recipe', 'draft');
    storeSettings(recipeId, { ...SETTINGS, directions: { d1: { content: 'Mix.', image: String(image) }, d2: { content: 'Bake.' } } });
    const page = await adminContext.newPage();
    const { canvas } = await editRecipe(page, recipeId, 'draft');

    await expect(canvas.getByRole('group', { name: 'Directions: row 1' }).locator('img')).toBeVisible();
    await canvas.getByRole('group', { name: 'Directions: row 1' }).getByRole('button', { name: 'Remove image' }).click();
    await canvas.getByRole('group', { name: 'Directions: row 2' }).getByRole('button', { name: 'Add Image' }).click();
    await page.getByRole('tab', { name: 'Media Library' }).click();
    const attachment = page.locator('.attachments .attachment').first();
    const chosen = await attachment.getAttribute('data-id');
    await attachment.click();
    await page.locator('.media-button-select').click();
    await page.getByRole('button', { name: 'Save draft' }).click();
    await saved(page);

    const { directions } = recipeInfo(recipeId).settings;
    expect([directions.d1.image, directions.d2.image]).toEqual(['', chosen]);
  });

  test.describe('for a contributor', () => {
    let settings: Record<string, unknown>;

    test.beforeAll(() => {
      settings = getCookedSettings();
      // Cooked Pro can keep contributors out of wp-admin.
      setCookedSettings({ ...settings, disable_dashboard_access: [] });
    });

    test.afterAll(() => {
      setCookedSettings(settings);
    });

    test('creates a recipe in their own post, but does not edit those of others', async ({ contribContext }) => {
      const page = await contribContext.newPage();
      const { canvas, recipeId } = await newPostWithRecipe(page);
      await canvas.getByLabel('Recipe title').fill('E2E Contributor Soup');
      await page.getByRole('button', { name: 'Save draft' }).click();
      await saved(page);
      expect(recipeInfo(recipeId)).toMatchObject({ title: 'E2E Contributor Soup', status: 'draft' });

      const other = create('cp_recipe', 'publish');
      await page.evaluate(
        (id) => {
          const { data } = (window as any).wp;
          data.dispatch('core/block-editor').updateBlockAttributes(data.select('core/block-editor').getBlocks()[0].clientId, { id, edits: undefined });
        },
        other
      );
      await expect(page.getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0);
    });
  });
});
