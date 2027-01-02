import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

const TITLE = 'E2E Roundup';

let ids: number[] = [];

const create = (type: string, status: string, title = TITLE, content = '') => {
  const id = Number(
    wpCliArgs(['post', 'create', `--post_type=${type}`, `--post_title=${title}`, `--post_status=${status}`, `--post_content=${content}`, '--porcelain'])
  );
  ids.push(id);

  return id;
};

function createRecipe(title: string) {
  const id = create('cp_recipe', 'publish', title);
  const settings = JSON.stringify({ cooked_version: '2.0.0', excerpt: 'Tasty.', ingredients: { i1: { amount: '2', name: 'eggs' } }, directions: { d1: { content: 'Mix.' } } });
  wpCliArgs(['eval', `update_post_meta(${id}, '_recipe_settings', json_decode(base64_decode('${Buffer.from(settings).toString('base64')}'), true));`]);

  return id;
}

const block = (attributes: Record<string, unknown>) => `<!-- wp:cooked/roundup ${JSON.stringify(attributes)} /-->`;

const itemLists = (page: Page) =>
  page.evaluate(() =>
    [...document.querySelectorAll('script[type="application/ld+json"]')]
      .map((script) => JSON.parse(script.textContent ?? '{}'))
      .filter((schema) => schema['@type'] === 'ItemList')
  );

test.describe('Recipe Roundup', () => {
  test.afterEach(() => {
    ids.forEach(deletePost);
    ids = [];
  });

  test('the block and both forms of the shortcode match, with one schema for the page', async ({ page }) => {
    const [first, second, third] = ['one', 'two', 'three'].map((name) => createRecipe(`E2E Roundup soup ${name}`));
    const items = [{ id: second, note: 'My <strong>favorite</strong>.' }, { id: first, note: '' }];
    // In a classic post, WordPress puts paragraphs around the shortcodes.
    const long = `[cooked-roundup]\n[cooked-roundup-item id="${second}"]My <strong>favorite</strong>.[/cooked-roundup-item]\n\n[cooked-roundup-item id="${first}"]\n[/cooked-roundup]`;
    const classic = create('post', 'publish', TITLE, `Soups\n\n${long}\n\n[cooked-roundup recipes="${third},${first}"]`);
    const blocks = create('post', 'publish', TITLE, `${block({ items })}\n\n${block({ items: [{ id: third, note: '' }, { id: first, note: '' }] })}`);

    const seen: { html: string[]; schema: unknown }[] = [];
    for (const post of [classic, blocks]) {
      await page.goto(`/?p=${post}`);
      const roundups = page.locator('.cooked-roundup');
      await expect(roundups).toHaveCount(2);
      seen.push({
        html: await roundups.evaluateAll((elements) => elements.map((element) => element.outerHTML.replace(/\s+/g, ' '))),
        schema: await itemLists(page),
      });
    }
    expect(seen[1]).toEqual(seen[0]);

    await expect(page.locator('.cooked-roundup').first().getByRole('listitem')).toHaveCount(2);
    await expect(page.locator('.cooked-roundup-note')).toHaveText('My favorite.');
    await expect(page.locator('.cooked-roundup-number')).toHaveText(['1', '2', '1', '2']);
    await expectAccessible(page, { include: ['.cooked-roundup'] });

    const [schema, ...others] = await itemLists(page);
    expect(others).toEqual([]);
    const cards = await page.locator('.cooked-roundup a.cooked-recipe-card').evaluateAll((links) => links.map((link) => (link as HTMLAnchorElement).href));
    expect(schema.itemListElement.map(({ url }: { url: string }) => url)).toEqual([...new Set(cards)]);
    expect(schema.itemListElement).toHaveLength(3);
  });

  test('recipes and notes can be added in the editor', async ({ adminContext }) => {
    const [first, second] = ['one', 'two'].map((name) => createRecipe(`E2E Roundup stew ${name}`));
    const post = create('post', 'draft', TITLE, '<!-- wp:cooked/roundup /-->');
    const page = await adminContext.newPage();
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await page.goto(`/wp-admin/post.php?post=${post}&action=edit`);
    await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/roundup'));
    await page.evaluate(() => {
      const { dispatch } = (window as any).wp.data;
      dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
      dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
    });
    const roundup = page.frameLocator('iframe[name="editor-canvas"]').locator('[data-type="cooked/roundup"]');

    for (const name of ['one', 'two']) {
      await roundup.getByRole('combobox', { name: 'Add a recipe' }).fill(`E2E Roundup stew ${name}`);
      await roundup.getByRole('option', { name: `E2E Roundup stew ${name}` }).click();
    }
    const note = roundup.getByRole('textbox', { name: 'Note for: E2E Roundup stew two' });
    await note.click();
    await page.keyboard.type('Best with');
    await page.keyboard.press('Enter');
    await page.keyboard.type('bread.');
    await expect(roundup).toHaveCount(1);

    // The note moves along with its recipe.
    await roundup.getByRole('button', { name: 'Move up: E2E Roundup stew two' }).click();
    await expect(roundup.getByRole('button', { name: 'Move up: E2E Roundup stew two' })).toBeFocused();
    await expectAccessible(page, { include: [['iframe[name="editor-canvas"]', '.cooked-recipe-form']] });
    // The editor hides the toolbar while someone types, until the mouse moves.
    await note.hover({ position: { x: 5, y: 5 } });
    await note.hover({ position: { x: 40, y: 10 } });
    await page.getByRole('toolbar', { name: 'Block tools' }).getByRole('button', { name: 'Preview' }).click();
    await expect(roundup.locator('.cooked-recipe-card-title')).toHaveText(['E2E Roundup stew two', 'E2E Roundup stew one']);
    await expect(roundup.locator('.cooked-roundup-note')).toHaveText(/Best with\s*bread\./);

    await page.evaluate(() => (window as any).wp.data.dispatch('core/editor').savePost());
    const saved = wpCliArgs(['post', 'get', String(post), '--field=post_content']);
    expect(JSON.parse(saved.match(/{.*}/)![0]).items).toEqual([
      { id: second, note: 'Best with<br>bread.' },
      { id: first, note: '' },
    ]);
    expect(errors).toEqual([]);
  });
});
