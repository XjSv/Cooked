import type { FrameLocator, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

const TITLE = 'E2E Recipe Parts';

let ids: number[] = [];

const create = (type: string, status: string, content = '') => {
  const id = Number(
    wpCliArgs(['post', 'create', `--post_type=${type}`, `--post_title=${TITLE}`, `--post_status=${status}`, `--post_content=${content}`, '--porcelain'])
  );
  ids.push(id);

  return id;
};

const settingsOf = (id: number) => JSON.parse(wpCliArgs(['post', 'meta', 'get', String(id), '_recipe_settings', '--format=json']));
const field = (id: number, name: string) => wpCliArgs(['post', 'get', String(id), `--field=${name}`]).trim();

const SETTINGS = {
  cooked_version: '2.0.0',
  notes: 'Old notes',
  prep_time: '10',
  difficulty_level: '1',
  nutrition: { servings: '4', calories: '120', fat: '3' },
  ingredients: { i1: { amount: '2', measurement: 'cup', name: 'flour' }, i2: { amount: '1', measurement: 'tsp', name: 'salt' } },
  directions: { d1: { content: 'Mix.' }, d2: { content: 'Bake.' } },
};

function createRecipe(status = 'publish') {
  const id = create('cp_recipe', status);
  const image = wpCliArgs(['post', 'list', '--post_type=attachment', '--post_mime_type=image/jpeg', '--posts_per_page=1', '--field=ID']).trim();
  const settings = JSON.stringify({ ...SETTINGS, gallery: { type: 'cooked', items: [image] } });
  wpCliArgs(['eval', `update_post_meta(${id}, '_recipe_settings', json_decode(base64_decode('${Buffer.from(settings).toString('base64')}'), true));`]);

  return id;
}

const block = (name: string, attributes: Record<string, unknown>) => `<!-- wp:cooked/${name} ${JSON.stringify(attributes)} /-->`;

async function openEditor(page: Page, postId: number): Promise<FrameLocator> {
  await page.goto(`/wp-admin/post.php?post=${postId}&action=edit`);
  await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/timer'));
  await page.evaluate(() => {
    const { dispatch } = (window as any).wp.data;
    dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
  });

  return page.frameLocator('iframe[name="editor-canvas"]');
}

/** Selects a block and presses a button in its toolbar. */
async function toolbar(page: Page, index: number, name: string) {
  await page.evaluate((position) => {
    const { select, dispatch } = (window as any).wp.data;
    dispatch('core/block-editor').selectBlock(select('core/block-editor').getBlocks()[position].clientId);
  }, index);
  await page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name, exact: true }).click();
}

const insert = (page: Page, name: string) =>
  page.evaluate((type) => {
    const { data, blocks } = (window as any).wp;
    data.dispatch('core/block-editor').insertBlock(blocks.createBlock(type));
  }, name);

const blockIds = (page: Page) =>
  page.evaluate(() => (window as any).wp.data.select('core/block-editor').getBlocks().map((item: any) => item.attributes.id as number));

async function save(page: Page) {
  await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost());
  expect(await page.evaluate(() => (window as any).wp.data.select('core/editor').didPostSaveRequestSucceed())).toBe(true);
}

const type = (canvas: FrameLocator, name: string) => canvas.locator(`[data-type="cooked/${name}"]`);

test.describe('Blocks for parts of a recipe', () => {
  let settings: Record<string, unknown>;

  test.beforeAll(() => {
    settings = getCookedSettings();
    setCookedSettings({
      ...settings,
      advanced: [],
      recipe_info_display_options: ['author', 'taxonomies', 'difficulty_level', 'excerpt', 'notes', 'timing_prep', 'timing_rest', 'timing_cook', 'timing_total', 'servings'],
    });
  });

  test.afterAll(() => {
    setCookedSettings(settings);
  });

  test.afterEach(() => {
    ids.forEach(deletePost);
    ids = [];
  });

  test('each block matches its shortcode, and the recipe has one schema', async ({ page }) => {
    const id = createRecipe();
    const parts: [string, Record<string, unknown>, string][] = [
      ['details', {}, `[cooked-info id="${id}"]`],
      ['details', { details: ['units', 'prep_time'] }, `[cooked-info id="${id}" include="units,prep_time"]`],
      ['details', { details: ['units_dropdown'] }, `[cooked-info id="${id}" include="units_dropdown"]`],
      ['ingredients', { checkboxes: false, showHeading: true }, `[cooked-ingredients id="${id}" checkboxes="false" show_header="true"]`],
      ['directions', {}, `[cooked-directions id="${id}"]`],
      ['nutrition', { display: 'tiles' }, `[cooked-nutrition id="${id}" style="tiles"]`],
      ['nutrition', {}, `[cooked-nutrition id="${id}"]`],
      ['notes', { showHeading: true }, `[cooked-notes id="${id}" show_header="true"]`],
      ['gallery', { ratio: '16/9', nav: 'thumbs' }, `[cooked-gallery id="${id}" ratio="16/9" nav="thumbs"]`],
    ];
    const jump = '<p>[cooked-jump-to-recipe]</p>';
    const blocks = create('post', 'publish', jump + parts.map(([name, attributes]) => block(`recipe-${name}`, { id, ...attributes })).join('\n'));
    const shortcodes = create('post', 'publish', parts.map(([, , shortcode]) => `<div class="e2e-part">${shortcode}</div>`).join('\n'));

    const html = async (post: number, selector: string) => {
      await page.goto(`/?p=${post}`);

      return page.locator(selector).evaluateAll((all) => all.map((element) => element.innerHTML.trim()));
    };
    const expected = await html(shortcodes, '.e2e-part');
    expect(expected).toHaveLength(parts.length);
    expect(expected.every(Boolean)).toBe(true);
    const actual = await html(blocks, '.cooked-recipe-part');
    parts.forEach(([name], index) => expect(actual[index], name).toBe(expected[index]));

    const schemas = (await page.locator('script[type="application/ld+json"]').allTextContents()).filter((text) => text.includes('"@type":"Recipe"'));
    expect(schemas).toHaveLength(1);
    expect(schemas[0]).toContain('Bake.');

    // Two servings fields and two unit switches would otherwise share an ID.
    const controls = await page.locator('.cooked-recipe-part :is(select, input, [role="radiogroup"])[id]').evaluateAll((all) => all.map((element) => element.id));
    expect(new Set(controls).size).toBe(controls.length);

    await page.locator('.cooked-jump-to-recipe a').click();
    await expect(page.locator(`#cooked-recipe-${id}-details`).first()).toBeFocused();
  });

  test('changing the servings changes every part', async ({ page }) => {
    const id = createRecipe();
    const post = create('post', 'publish', ['details', 'ingredients'].map((name) => block(`recipe-${name}`, { id })).join('\n'));
    await page.goto(`/?p=${post}`);
    const amount = page.locator('.cooked-recipe-ingredients .cooked-ing-amount').first();
    await expect(amount).toHaveAttribute('data-decimal', '2');
    await page.goto(`/?p=${post}&servings=8`);
    await expect(amount).toHaveAttribute('data-decimal', '4');
    await expect(page.locator('.cooked-servings .cooked-servings-changer').first()).toHaveValue('8');
  });

  test('the full recipe on the page leaves one schema', async ({ page }) => {
    const id = createRecipe();
    const post = create('post', 'publish', ['recipe-ingredients', 'recipe-directions', 'recipe'].map((name) => block(name, { id })).join('\n'));
    await page.goto(`/?p=${post}`);

    const schemas = (await page.locator('script[type="application/ld+json"]').allTextContents()).filter((text) => text.includes('"@type":"Recipe"'));
    expect(schemas).toHaveLength(1);
  });

  test('a new block takes the recipe in the post, and an edit shows in all of them', async ({ adminContext }) => {
    const id = createRecipe();
    const post = create('post', 'draft', block('recipe-ingredients', { id }));
    const page = await adminContext.newPage();
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const canvas = await openEditor(page, post);
    await expect(type(canvas, 'recipe-ingredients').locator('.cooked-recipe-ingredients')).toBeVisible();

    await insert(page, 'cooked/recipe-notes');
    await expect(type(canvas, 'recipe-notes').locator('.cooked-recipe-notes')).toContainText('Old notes');
    await insert(page, 'cooked/recipe');
    // The full recipe block asks which recipe.
    await expect(type(canvas, 'recipe').getByRole('button', { name: 'Create a recipe' })).toBeVisible();
    await page.evaluate((recipe) => {
      const { select, dispatch } = (window as any).wp.data;
      dispatch('core/block-editor').updateBlockAttributes(select('core/block-editor').getBlocks()[2].clientId, { id: recipe });
    }, id);

    await toolbar(page, 0, 'Edit');
    await toolbar(page, 1, 'Edit');
    await toolbar(page, 2, 'Edit');
    const full = type(canvas, 'recipe');
    await type(canvas, 'recipe-notes').getByLabel('Recipe Notes').fill('New notes');
    await expect(full.getByLabel('Recipe Notes')).toHaveValue('New notes');
    await full.getByRole('group', { name: 'Ingredients: row 2' }).getByLabel('Item').fill('sea salt');
    await expect(type(canvas, 'recipe-ingredients').getByRole('group', { name: 'Ingredients: row 2' }).getByLabel('Item')).toHaveValue('sea salt');
    await expectAccessible(page, { include: [['iframe[name="editor-canvas"]', '[data-type="cooked/recipe-ingredients"] .cooked-recipe-form']] });

    await save(page);
    expect(settingsOf(id)).toMatchObject({ notes: 'New notes', ingredients: { i2: { name: 'sea salt' } }, directions: SETTINGS.directions });
    expect(field(post, 'post_content')).toBe(['recipe-ingredients', 'recipe-notes', 'recipe'].map((name) => block(name, { id })).join('\n\n'));
    expect(errors).toEqual([]);
  });

  test('a recipe created in a part is published with the post', async ({ adminContext }) => {
    const post = create('post', 'draft', '');
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, post);
    await insert(page, 'cooked/recipe-directions');
    await canvas.getByRole('button', { name: 'Create a recipe' }).click();
    await canvas.getByLabel('Recipe title').fill('E2E Part Soup');
    await canvas.getByRole('button', { name: 'Add Direction', exact: true }).click();
    await canvas.getByLabel('Step 1').fill('Boil it.');
    const [id] = await blockIds(page);
    ids.push(id);

    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').editPost({ status: 'publish' }));
    await save(page);
    expect([field(id, 'post_title'), field(id, 'post_status')]).toEqual(['E2E Part Soup', 'publish']);
  });

  test('a block that is removed and added again keeps what was saved', async ({ adminContext }) => {
    const id = createRecipe();
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, create('post', 'draft', block('recipe', { id })));
    await toolbar(page, 0, 'Edit');
    await canvas.getByLabel('Recipe Notes').fill('Saved notes');
    await save(page);

    await page.evaluate((recipe) => {
      const { data, blocks } = (window as any).wp;
      data.dispatch('core/block-editor').resetBlocks([]);
      data.dispatch('core/block-editor').insertBlock(blocks.createBlock('cooked/recipe', { id: recipe }));
    }, id);
    await toolbar(page, 0, 'Edit');
    await expect(canvas.getByLabel('Recipe Notes')).toHaveValue('Saved notes');
    await save(page);
    expect(settingsOf(id).notes).toBe('Saved notes');
  });

  test('a copy replaces the recipe in all of its blocks', async ({ adminContext }) => {
    const id = createRecipe();
    const other = createRecipe();
    const post = create('post', 'draft', [block('recipe-ingredients', { id }), block('recipe-directions', { id }), block('recipe-notes', { id: other })].join('\n'));
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, post);
    await toolbar(page, 1, 'Edit');
    await canvas.getByLabel('Step 2').fill('Bake longer.');
    await canvas.getByRole('button', { name: 'Make a copy' }).click();
    await expect(canvas.getByLabel('Recipe title')).toHaveValue(`${TITLE} (copy)`);

    const [ingredients, directions, notes] = await blockIds(page);
    ids.push(ingredients);
    expect(ingredients).not.toBe(id);
    expect([directions, notes]).toEqual([ingredients, other]);

    await save(page);
    expect(settingsOf(ingredients).directions.d2.content).toBe('Bake longer.');
    expect(settingsOf(id).directions.d2.content).toBe('Bake.');
  });

  test('the details block can show only the category', async ({ adminContext }) => {
    const id = createRecipe();
    const term = wpCliArgs(['term', 'create', 'cp_recipe_category', 'E2E Parts Category', '--porcelain']).trim();
    try {
      wpCliArgs(['post', 'term', 'set', String(id), 'cp_recipe_category', term, '--by=id']);
      const page = await adminContext.newPage();
      const canvas = await openEditor(page, create('post', 'draft', block('recipe-details', { id, details: ['prep_time'] })));
      const details = type(canvas, 'recipe-details');
      await expect(details.locator('.cooked-prep-time')).toBeVisible();
      await expect(details.locator('.cooked-category')).toHaveCount(0);

      await page.evaluate(() => {
        const { select, dispatch } = (window as any).wp.data;
        dispatch('core/block-editor').selectBlock(select('core/block-editor').getBlocks()[0].clientId);
        dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block');
      });
      const options = page.getByRole('region', { name: 'Editor settings' });
      await expect(options.getByLabel('Taxonomies', { exact: true })).not.toBeChecked();
      await options.getByLabel('Category', { exact: true }).check();
      await expect(details.locator('.cooked-category')).toContainText('E2E Parts Category');
    } finally {
      wpCliArgs(['term', 'delete', 'cp_recipe_category', term]);
    }
  });

  test('the timer block needs no recipe', async ({ adminContext }) => {
    const post = create('post', 'publish', '');
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, post);
    await insert(page, 'cooked/timer');
    const timer = type(canvas, 'timer');
    await timer.getByLabel('Label').fill('Simmer [gently]');
    await timer.getByLabel('Minutes').fill('10');
    await expect(timer.locator('.cooked-timer')).toContainText('Simmer [gently]');
    await save(page);

    await page.goto(`/?p=${post}`);
    await page.locator('.cooked-timer a').click();
    await expect(page.locator('#cooked-timers-wrap')).toContainText('Simmer [gently]');
  });
});
