import type { FrameLocator, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

const TITLE = 'E2E Shortcode Blocks';

let ids: number[] = [];
let terms: number[] = [];

const create = (type: string, status: string, title = TITLE, content = '') => {
  const id = Number(
    wpCliArgs(['post', 'create', `--post_type=${type}`, `--post_title=${title}`, `--post_status=${status}`, `--post_content=${content}`, '--porcelain'])
  );
  ids.push(id);

  return id;
};

function createRecipe(title: string, category?: number) {
  const id = create('cp_recipe', 'publish', title);
  const settings = JSON.stringify({ cooked_version: '2.0.0', excerpt: 'Tasty.', ingredients: { i1: { amount: '2', name: 'eggs' } }, directions: { d1: { content: 'Mix.' } } });
  wpCliArgs(['eval', `update_post_meta(${id}, '_recipe_settings', json_decode(base64_decode('${Buffer.from(settings).toString('base64')}'), true));`]);
  if (category) {
    wpCliArgs(['post', 'term', 'set', String(id), 'cp_recipe_category', String(category), '--by=id']);
  }

  return id;
}

function createCategory(name: string, parent = 0) {
  const id = Number(wpCliArgs(['term', 'create', 'cp_recipe_category', name, `--parent=${parent}`, '--porcelain']));
  terms.push(id);

  return id;
}

const block = (name: string, attributes: Record<string, unknown> = {}) => `<!-- wp:cooked/${name} ${JSON.stringify(attributes)} /-->`;

async function openEditor(page: Page, postId: number): Promise<FrameLocator> {
  await page.goto(`/wp-admin/post.php?post=${postId}&action=edit`);
  await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/browse'));
  await page.evaluate(() => {
    const { dispatch } = (window as any).wp.data;
    dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
  });

  return page.frameLocator('iframe[name="editor-canvas"]');
}

/** Selects a block and opens its options. */
async function selectBlock(page: Page, index: number) {
  await page.evaluate((position) => {
    const { select, dispatch } = (window as any).wp.data;
    dispatch('core/block-editor').selectBlock(select('core/block-editor').getBlocks()[position].clientId);
    dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block');
  }, index);

  return page.getByRole('region', { name: 'Editor settings' });
}

const attributesOf = (page: Page, index: number) =>
  page.evaluate((position) => (window as any).wp.data.select('core/block-editor').getBlocks()[position].attributes, index);

const type = (canvas: FrameLocator, name: string) => canvas.locator(`[data-type="cooked/${name}"]`);

test.describe('Blocks for shortcodes', () => {
  test.afterEach(() => {
    ids.forEach(deletePost);
    ids = [];
    terms.reverse().forEach((id) => wpCliArgs(['term', 'delete', 'cp_recipe_category', String(id)]));
    terms = [];
  });

  test('each block matches its shortcode', async ({ page }) => {
    const parent = createCategory('E2E Soups');
    const child = createCategory('E2E Cold soups', parent);
    const first = createRecipe('E2E Soup & [cooked-recipe-list] one', child);
    const second = createRecipe('E2E Soup two', child);

    // Browse numbers its lists, so each case has a page of its own.
    const cases: [string, Record<string, unknown>, string][] = [
      ['recipe-buttons', { id: first, jumpText: 'Go "there"' }, `[cooked-jump-to-recipe id="${first}" text='Go "there"'] [cooked-print-recipe id="${first}"]`],
      ['recipe-card', { id: first, style: 'modern', width: '300px', showAuthor: false }, `[cooked-recipe-card id="${first}" style="modern" width="300px" hide_author="true"]`],
      ['recipe-list', { recipes: [second, first] }, `[cooked-recipe-list recipes="${second},${first}"]`],
      ['browse', { category: child, sort: 'title_asc', columns: 2 }, `[cooked-browse category="${child}" orderby="title" order="asc" columns="2" hide_sorting="true"]`],
      ['browse', { category: child, showSearch: false }, `[cooked-browse category="${child}" search="false"]`],
      ['search', { inlineFilters: true, compact: true }, '[cooked-search inline_browse="true" compact="true"]'],
      ['categories', { childOf: parent, style: 'list' }, `[cooked-categories child_of="${parent}" style="list"]`],
      ['categories', { childOf: parent }, `[cooked-categories child_of="${parent}"]`],
      ['related-recipes', { id: first, title: 'More', include: [second], limit: 1 }, `[cooked-related-recipes id="${first}" title="More" include_ids="${second}" limit="1"]`],
    ];
    const embed = `\n\n[cooked-recipe id="${first}"]`;
    const html = async (post: number, selector: string) => {
      await page.goto(`/?p=${post}`, { waitUntil: 'domcontentloaded' });

      // The page's scripts change some lists, so this reads what the server sent.
      return page.evaluate(
        async ([url, query]) => {
          const text = await (await fetch(url)).text();
          const element = new DOMParser().parseFromString(text, 'text/html').querySelector(query);

          return element?.innerHTML.replace(/\?p=\d+|page_id" value="\d+/g, '').trim();
        },
        [page.url(), selector]
      );
    };

    for (const [name, attributes, shortcode] of cases) {
      const same = `${TITLE} ${name}`;
      const expected = await html(create('post', 'publish', same, `<div class="e2e-shortcode">${shortcode}</div>${embed}`), '.e2e-shortcode');
      const actual = await html(create('post', 'publish', same, block(name, attributes) + embed), `.wp-block-cooked-${name}`);
      expect(expected, name).toBeTruthy();
      expect(actual, name).toBe(expected);
    }
  });

  test('the buttons use the recipe in the post', async ({ page }) => {
    const id = createRecipe('E2E Buttons soup');
    const post = create('post', 'publish', TITLE, `${block('recipe-buttons')}\n\n${block('recipe', { id })}`);
    await page.goto(`/?p=${post}`);
    const buttons = page.locator('.wp-block-cooked-recipe-buttons');
    await expect(buttons.getByRole('link', { name: 'Print' })).toHaveAttribute('href', /print=1/);
    await buttons.getByRole('link', { name: 'Jump to Recipe' }).click();
    await expect(page.locator(`#cooked-recipe-embed-${id}`)).toBeFocused();
  });

  test('the blocks can be set up in the editor', async ({ adminContext }) => {
    const parent = createCategory('E2E Soups');
    const first = createRecipe('E2E Editor soup one', parent);
    const second = createRecipe('E2E Editor soup two', parent);
    const names = ['recipe-buttons', 'recipe-card', 'recipe-list', 'browse', 'search', 'categories', 'related-recipes'];
    const post = create('post', 'draft', TITLE, names.map((name) => block(name)).join('\n\n'));
    const page = await adminContext.newPage();
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const canvas = await openEditor(page, post);

    await expect(type(canvas, 'recipe-buttons')).toContainText('Visitors see these buttons once the post has a recipe.');
    let options = await selectBlock(page, 0);
    await options.getByLabel('Text of the Print button').fill('Print it');
    await expect(type(canvas, 'recipe-buttons')).toContainText('Print it');

    await type(canvas, 'recipe-card').getByRole('combobox').fill('E2E Editor soup one');
    await canvas.getByRole('option', { name: 'E2E Editor soup one' }).click();
    await expect(type(canvas, 'recipe-card').locator('.cooked-recipe-card')).toContainText('E2E Editor soup one');
    options = await selectBlock(page, 1);
    await options.getByLabel('Show the title').uncheck();
    await expect(type(canvas, 'recipe-card').locator('.cooked-recipe-card-title')).toHaveCount(0);

    options = await selectBlock(page, 2);
    for (const title of ['E2E Editor soup one', 'E2E Editor soup two']) {
      await options.getByRole('combobox', { name: 'Add a recipe' }).fill(title);
      await page.getByRole('option', { name: title }).click();
    }
    await expect(options.getByLabel('Number of recipes')).toHaveCount(0);
    await options.getByRole('button', { name: 'Move up: E2E Editor soup two' }).click();
    await expect(options.getByRole('button', { name: 'Move up: E2E Editor soup two' })).toBeFocused();
    expect((await attributesOf(page, 2)).recipes).toEqual([second, first]);
    await expect(type(canvas, 'recipe-list').locator('.cooked-srl-title')).toHaveText(['E2E Editor soup two', 'E2E Editor soup one']);
    await expectAccessible(page, { include: ['.block-editor-block-inspector'] });
    await options.getByRole('button', { name: 'Remove: E2E Editor soup one' }).click();
    expect((await attributesOf(page, 2)).recipes).toEqual([second]);

    options = await selectBlock(page, 3);
    await options.getByLabel('Category').selectOption({ label: 'E2E Soups' });
    await expect(type(canvas, 'browse').locator('[data-cooked-recipe-count="2"]')).toBeVisible();
    await options.getByLabel('Order', { exact: true }).selectOption('title_asc');
    await expect(options.getByLabel('Let visitors choose the order')).toHaveCount(0);
    await expect(type(canvas, 'browse').locator('.cooked-sortby-select')).toHaveCount(0);

    await expect(type(canvas, 'search').locator('.cooked-browse-search')).toBeVisible();
    await expect(type(canvas, 'categories').locator('.cooked-term-block').first()).toBeVisible();

    await type(canvas, 'related-recipes').getByRole('combobox').fill('E2E Editor soup one');
    await canvas.getByRole('option', { name: 'E2E Editor soup one' }).click();
    await expect(type(canvas, 'related-recipes').locator('.cooked-recipe-card-title')).toHaveText(['E2E Editor soup two']);

    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost());
    expect(wpCliArgs(['post', 'get', String(post), '--field=post_content']).trim()).toContain(block('recipe-list', { recipes: [second] }));
    expect(errors).toEqual([]);
  });
});
