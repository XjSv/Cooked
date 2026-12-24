import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { FULL_RECIPE } from '../../utils/seed';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

const DRAFT_RECIPE = 'E2E Draft Recipe';

let recipeId: number;
let draftRecipeId: number;
let postIds: number[] = [];

const create = (type: string, title: string, status: string, content = '') =>
  Number(
    wpCliArgs(['post', 'create', `--post_type=${type}`, `--post_title=${title}`, `--post_status=${status}`, `--post_content=${content}`, '--porcelain'])
  );

function createPost(content: string, status = 'draft'): number {
  const id = create('post', 'E2E Recipe Block', status, content);
  postIds.push(id);

  return id;
}

/** Opens a post in the editor without its welcome windows. Returns the editor's canvas. */
async function openEditor(page: Page, postId?: number) {
  await page.goto(postId ? `/wp-admin/post.php?post=${postId}&action=edit` : '/wp-admin/post-new.php');
  await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/recipe'));
  await page.evaluate(() => {
    const { dispatch } = (window as any).wp.data;
    dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
  });

  return page.frameLocator('iframe[name="editor-canvas"]');
}

const editedContent = (page: Page) =>
  page.evaluate(() => (window as any).wp.data.select('core/editor').getEditedPostContent());

/** Pastes plain text into an empty paragraph. */
async function paste(page: Page, text: string) {
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await canvas.getByLabel('Add default block').click();
  await canvas.locator('[data-type="core/paragraph"]').evaluate((element, value) => {
    const clipboardData = new DataTransfer();
    clipboardData.setData('text/plain', value);
    element.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
  }, text);
}

test.describe('Recipe block', () => {
  test.beforeAll(() => {
    recipeId = Number(
      wpCliArgs(['post', 'list', '--post_type=cp_recipe', '--post_status=publish', `--title=${FULL_RECIPE.title}`, '--field=ID'])
    );
    draftRecipeId = create('cp_recipe', DRAFT_RECIPE, 'draft');
  });

  test.afterEach(() => {
    postIds.forEach(deletePost);
    postIds = [];
  });

  test.afterAll(() => {
    deletePost(draftRecipeId);
  });

  test('is offered in the Cooked category and shows the chosen recipe', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    const canvas = await openEditor(page);
    await page.getByRole('button', { name: 'Block Inserter', exact: true }).click();
    const cooked = page.getByRole('listbox', { name: 'Cooked', exact: true });
    await cooked.getByRole('option', { name: 'Recipe', exact: true }).click();

    const block = canvas.locator('[data-type="cooked/recipe"]');
    await block.getByRole('combobox', { name: 'Choose a recipe' }).fill(FULL_RECIPE.title);
    await block.getByRole('option', { name: FULL_RECIPE.title, exact: true }).click();

    await expect(block.locator(`#cooked-recipe-embed-${recipeId}`)).toBeVisible();
    await expect(block).toContainText(FULL_RECIPE.ingredientHeading);
    await expect(block).toContainText(FULL_RECIPE.notes);
    expect(await editedContent(page)).toBe(`<!-- wp:cooked/recipe {"id":${recipeId}} /-->`);
    expect(errors).toEqual([]);
  });

  test('looks the same in the editor and on the page', async ({ adminContext }) => {
    const postId = createPost(`<!-- wp:cooked/recipe {"id":${recipeId}} /-->`, 'publish');
    const page = await adminContext.newPage();
    const embed = `#cooked-recipe-embed-${recipeId}`;
    const look = (element: Element) => {
      // The page also has the recipe's schema.
      const copy = element.cloneNode(true) as Element;
      copy.querySelectorAll('script').forEach((script) => script.remove());
      const ingredient = element.querySelector('.cooked-single-ingredient') as Element;
      const { getComputedStyle } = element.ownerDocument.defaultView!;

      return {
        text: (copy.textContent ?? '').replace(/\s+/g, ' ').trim(),
        accent: getComputedStyle(element).getPropertyValue('--cooked-color-accent'),
        ingredient: getComputedStyle(ingredient).display,
      };
    };

    const canvas = await openEditor(page, postId);
    await expect(canvas.locator(embed)).toBeVisible();
    const inEditor = await canvas.locator(embed).evaluate(look);

    await page.goto(`/?p=${postId}`);
    expect(inEditor).toEqual(await page.locator(embed).evaluate(look));
  });

  test('can show the recipe with another template', async ({ adminContext }) => {
    const postId = createPost(`<!-- wp:cooked/recipe {"id":${recipeId}} /-->`);
    const page = await adminContext.newPage();
    const canvas = await openEditor(page, postId);

    const block = canvas.locator('[data-type="cooked/recipe"]');
    await expect(block.locator('.cooked-recipe-embed')).toBeVisible();
    await expect(block.locator('.cooked-columns')).toHaveCount(0);
    await page.evaluate(() => {
      const { select, dispatch } = (window as any).wp.data;
      dispatch('core/block-editor').selectBlock(select('core/block-editor').getBlocks()[0].clientId);
      dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block');
    });

    await page.getByRole('combobox', { name: 'Template', exact: true }).selectOption('modern');
    await expect(block.locator('.cooked-columns')).toBeVisible();
    expect(await editedContent(page)).toBe(`<!-- wp:cooked/recipe {"id":${recipeId},"layout":"modern"} /-->`);
  });

  test('shows a draft recipe to its writer only', async ({ adminContext, page: visitor }) => {
    const content = `<!-- wp:cooked/recipe {"id":${draftRecipeId}} /-->`;
    const draftPostId = createPost(content);
    const page = await adminContext.newPage();

    let canvas = await openEditor(page, createPost('<!-- wp:cooked/recipe /-->'));
    await canvas.getByRole('combobox', { name: 'Choose a recipe' }).fill(DRAFT_RECIPE);
    await expect(canvas.getByRole('option', { name: `${DRAFT_RECIPE} (not published)`, exact: true })).toBeVisible();

    canvas = await openEditor(page, draftPostId);
    const block = canvas.locator('[data-type="cooked/recipe"]');
    await expect(block.locator('.components-notice')).toContainText('This recipe is not published');
    await expect(block.locator('.cooked-recipe-embed')).toBeVisible();
    await expect(block).not.toContainText('recipe not found');

    await page.goto(`/?p=${draftPostId}&preview=true`);
    await expect(page.locator('.cooked-recipe-embed')).toHaveCount(1);
    await expect(page.locator('.cooked-recipe-embed')).not.toContainText('recipe not found');

    await visitor.goto(`/?p=${createPost(content, 'publish')}`);
    await expect(visitor.locator('.cooked-recipe-embed')).toHaveCount(1);
    await expect(visitor.locator('.cooked-recipe-embed')).toContainText('recipe not found');
  });

  test('replaces a pasted shortcode', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await openEditor(page);
    await paste(page, `[cooked-recipe id="${recipeId}" layout="modern"]`);

    await expect.poll(() => editedContent(page)).toBe(`<!-- wp:cooked/recipe {"id":${recipeId},"layout":"modern"} /-->`);
  });

  test('can replace a Shortcode block that only holds a recipe', async ({ adminContext }) => {
    const shortcode = (text: string) => `<!-- wp:shortcode -->\n${text}\n<!-- /wp:shortcode -->`;
    const postId = createPost(`${shortcode(`[cooked-recipe id="${recipeId}"]`)}\n\n${shortcode('[cooked-recipe-card id="1"]')}`);
    const page = await adminContext.newPage();
    await openEditor(page, postId);
    await page.waitForFunction(() => (window as any).wp.data.select('core/block-editor').getBlockCount() === 2);

    const offered = await page.evaluate(() => {
      const { data, blocks } = (window as any).wp;

      return data
        .select('core/block-editor')
        .getBlocks()
        .map((block: any) => {
          const types = blocks.getPossibleBlockTransformations([block]).map(({ name }: { name: string }) => name);

          return types.includes('cooked/recipe') && blocks.switchToBlockType(block, 'cooked/recipe')[0].attributes.id;
        });
    });
    expect(offered).toEqual([recipeId, false]);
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

    test('offers published recipes and none of the drafts of others', async ({ contribContext }) => {
      const page = await contribContext.newPage();
      const canvas = await openEditor(page);
      await page.evaluate(() => {
        const { data, blocks } = (window as any).wp;
        data.dispatch('core/block-editor').insertBlock(blocks.createBlock('cooked/recipe'));
      });

      const block = canvas.locator('[data-type="cooked/recipe"]');
      const search = block.getByRole('combobox', { name: 'Choose a recipe' });
      await search.fill(DRAFT_RECIPE);
      await expect(block.getByText('No items found')).toBeVisible();

      await search.fill(FULL_RECIPE.title);
      await block.getByRole('option', { name: FULL_RECIPE.title, exact: true }).click();
      await expect(block.locator(`#cooked-recipe-embed-${recipeId}`)).toBeVisible();
    });
  });
});
