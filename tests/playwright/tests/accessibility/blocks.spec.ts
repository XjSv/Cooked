import type { FrameLocator, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { fullRecipeId } from '../../utils/seed';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

// Cooked's blocks on whole pages, in the editor before anything is chosen, and without a mouse.

let ids: number[] = [];

const create = (status: string, content: string) => {
  const id = Number(wpCliArgs(['post', 'create', '--post_type=post', '--post_title=E2E Accessible Blocks', '--post_author=1', `--post_status=${status}`, `--post_content=${content}`, '--porcelain']));
  ids.push(id);

  return id;
};

const block = (name: string, attributes: Record<string, unknown> = {}) => `<!-- wp:cooked/${name} ${JSON.stringify(attributes)} /-->`;

async function openEditor(page: Page, content: string): Promise<FrameLocator> {
  await page.goto(`/wp-admin/post.php?post=${create('draft', content)}&action=edit`);
  await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/recipe'));
  await page.evaluate(() => {
    const { dispatch } = (window as any).wp.data;
    dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
  });

  return page.frameLocator('iframe[name="editor-canvas"]');
}

test.describe('Blocks accessibility', () => {
  test.afterEach(() => {
    ids.forEach(deletePost);
    ids = [];
  });

  test('a post with a recipe and its buttons', async ({ page }) => {
    const id = Number(fullRecipeId());
    await page.goto(`/?p=${create('publish', [block('recipe-buttons'), block('recipe', { id })].join('\n\n'))}`, { waitUntil: 'networkidle' });
    await expect(page.locator(`#cooked-recipe-embed-${id}`)).toBeVisible();
    await expectAccessible(page);
  });

  test('a post with the parts of a recipe', async ({ page }) => {
    const id = Number(fullRecipeId());
    const parts = ['details', 'ingredients', 'directions', 'nutrition', 'notes', 'gallery'].map((part) => block(`recipe-${part}`, { id }));
    await page.goto(`/?p=${create('publish', [...parts, block('timer', { minutes: 10, label: 'Simmer' })].join('\n\n'))}`, { waitUntil: 'networkidle' });
    await expect(page.locator('.cooked-recipe-part')).toHaveCount(parts.length);
    await expectAccessible(page);
  });

  test('a post with cards, lists, a roundup and a search', async ({ page }) => {
    const id = Number(fullRecipeId());
    const blocks = [
      block('recipe-card', { id }),
      block('recipe-list'),
      block('categories'),
      block('related-recipes', { id }),
      block('roundup', { items: [{ id, note: 'Our favorite.' }] }),
      block('browse'),
    ];
    await page.goto(`/?p=${create('publish', blocks.join('\n\n'))}`, { waitUntil: 'networkidle' });
    await expect(page.locator('.cooked-roundup-note')).toBeVisible();
    await expectAccessible(page);
  });

  test('new blocks in the editor', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const names = ['recipe', 'recipe-ingredients', 'recipe-card', 'recipe-list', 'related-recipes', 'roundup', 'timer', 'recipe-buttons'];
    const canvas = await openEditor(page, names.map((name) => block(name)).join('\n\n'));
    await expect(canvas.getByRole('button', { name: 'Create a recipe' }).first()).toBeVisible();
    await expect(canvas.locator('[data-type="cooked/recipe-list"] .cooked-srl-title').first()).toBeVisible();
    await expectAccessible(page, { include: [['iframe[name="editor-canvas"]', '[data-type^="cooked/"]']] });
  });

  test('a recipe is written with the keyboard', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, block('recipe'));
    const createButton = canvas.getByRole('button', { name: 'Create a recipe' });
    const pasteButton = canvas.getByRole('button', { name: 'Paste a recipe' });
    await expect(createButton).toBeVisible();
    await canvas.locator('[data-type="cooked/recipe"]').focus();
    await page.keyboard.press('Tab');
    await expect(createButton).toBeFocused();

    await page.keyboard.press('Tab');
    await expect(pasteButton).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(canvas.getByLabel('Recipe text')).toBeFocused();
    await canvas.getByRole('button', { name: 'Cancel' }).focus();
    await page.keyboard.press('Enter');
    await expect(pasteButton).toBeFocused();

    await page.keyboard.press('Shift+Tab');
    await page.keyboard.press('Enter');
    await expect(canvas.getByLabel('Recipe title')).toBeFocused();
    ids.push(await page.evaluate(() => (window as any).wp.data.select('core/block-editor').getBlocks()[0].attributes.id));
    await page.keyboard.type('E2E Keyboard soup');
    await expect(canvas.getByLabel('Recipe title')).toHaveValue('E2E Keyboard soup');

    await canvas.getByRole('button', { name: 'Add Ingredient', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(canvas.getByRole('group', { name: 'Ingredients: row 1' }).getByLabel('Amount')).toBeFocused();
    await page.keyboard.type('2');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await page.keyboard.type('eggs');
    await expect(canvas.getByRole('group', { name: 'Ingredients: row 1' }).getByLabel('Item')).toHaveValue('eggs');
  });
});
