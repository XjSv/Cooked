import { type Page, type Route } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { deletePostsByTitle } from '../../utils/wp-cli';

const TIMER_SHORTCODE = '[cooked-timer minutes="5"]5 Minutes[/cooked-timer]';

test.describe('Bulk Add directions with cooked-timer shortcode', () => {
  let title: string;

  test.afterEach(() => {
    if (title) {
      deletePostsByTitle(title, 'draft');
      deletePostsByTitle(title, 'auto-draft');
    }
  });

  test('keeps quoted timer shortcode intact in preview and direction field', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    title = 'Bulk Add Timer Playwright: ' + Date.now();

    await adminPage.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
    await adminPage.getByLabel('Recipe title ...').fill(title);

    await adminPage.click('#cooked-recipe-tab-directions');
    await adminPage.locator('#cooked-recipe-tab-content-directions .cooked-bulk-add-button').click();

    const textarea = adminPage.locator('#cooked-bulk-add-textarea');
    await expect(textarea).toBeVisible();
    await textarea.fill(TIMER_SHORTCODE);

    const preview = adminPage.locator('.cooked-bulk-add-preview-text');
    await expect(preview).toHaveValue(TIMER_SHORTCODE);

    await adminPage.locator('.cooked-bulk-add-submit').click();
    await expect(adminPage.locator('#cooked-bulk-add-overlay')).toBeHidden();

    const directionContents = await adminPage.evaluate(() => {
      const values: string[] = [];
      const textareas = document.querySelectorAll(
        '#cooked-directions-builder textarea[data-direction-part="content"]'
      );
      textareas.forEach((el) => {
        const textareaEl = el as HTMLTextAreaElement;
        const editor = window.tinyMCE && textareaEl.id ? window.tinyMCE.get(textareaEl.id) : null;
        values.push(editor ? editor.getContent({ format: 'text' }) : textareaEl.value);
      });
      return values;
    });

    expect(directionContents.some((content) => content.includes(TIMER_SHORTCODE))).toBeTruthy();
  });
});

/** Opens Bulk Add for ingredients with the parse requests held back, so a test can answer them in any order. */
async function openWithHeldParses(page: Page) {
  const held: Route[] = [];
  await page.route('**/admin-ajax.php', async (route) => {
    if ((route.request().postData() || '').includes('cooked_parse_bulk_ingredients')) {
      held.push(route);
    } else {
      await route.continue();
    }
  });
  await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
  await page.click('#cooked-recipe-tab-ingredients');
  await page.locator('.cooked-bulk-add-button[data-type="ingredients"]').click();

  return {
    paste: async (lines: string[]) => {
      const count = held.length;
      await page.locator('#cooked-bulk-add-textarea').fill(lines.join('\n'));
      await expect.poll(() => held.length).toBe(count + 1);
    },
    answer: async (index: number, fail = false) => {
      if (fail) {
        await held[index].fulfill({ status: 500, body: '' });
      } else {
        const response = page.waitForResponse((res) => res.request() === held[index].request());
        await held[index].continue();
        await (await response).finished();
      }
      // Lets the page's own response handler run.
      await page.evaluate(() => new Promise((resolve) => setTimeout(resolve, 100)));
    },
  };
}

test.describe('Bulk Add ingredients preview', () => {
  for (const fail of [false, true]) {
    test(`a late ${fail ? 'failure' : 'answer'} does not replace the preview of newer text`, async ({ adminContext }) => {
      const page = await adminContext.newPage();
      const { paste, answer } = await openWithHeldParses(page);
      const names = page.locator('.cooked-bulk-add-parsed-name');

      await paste(['2 cups flour']);
      await paste(['3 cups sugar']);
      await answer(1);
      await expect(names).toHaveValue('sugar');
      await answer(0, fail);

      await expect(names).toHaveValue('sugar');
      await expect(page.locator('.cooked-bulk-add-parsed-amount')).toHaveValue('3');
      await expect(page.locator('.cooked-bulk-add-spinner')).toBeHidden();
    });
  }

  test('an answer keeps the edits made while it was loading', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);
    const rows = page.locator('.cooked-bulk-add-preview-row-ingredient');

    await paste(['2 cups flour', '3 cups sugar', 'Dough']);
    await rows.nth(0).locator('.cooked-bulk-add-parsed-name').fill('rye flour');
    await rows.nth(2).locator('.cooked-bulk-add-heading-toggle input').check();
    await answer(0);

    await expect(rows.nth(1).locator('.cooked-bulk-add-parsed-amount')).toHaveValue('3');
    await expect(rows.nth(0).locator('.cooked-bulk-add-parsed-name')).toHaveValue('rye flour');
    await expect(rows.nth(2).locator('.cooked-bulk-add-heading-toggle input')).toBeChecked();
  });

  test('adding a line keeps the edits and headings of the other rows', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);
    const rows = page.locator('.cooked-bulk-add-preview-row-ingredient');

    await paste(['2 cups flour', '3 cups sugar', 'Dough']);
    await answer(0);
    await rows.nth(0).locator('.cooked-bulk-add-parsed-name').fill('rye flour');
    await rows.nth(2).locator('.cooked-bulk-add-heading-toggle input').check();

    await paste(['2 cups flour', '3 cups sugar', 'Dough', '1 egg']);
    await answer(1);

    await expect(rows).toHaveCount(4);
    await expect(rows.nth(0).locator('.cooked-bulk-add-parsed-name')).toHaveValue('rye flour');
    await expect(rows.nth(2).locator('.cooked-bulk-add-heading-toggle input')).toBeChecked();
    await expect(rows.nth(3).locator('.cooked-bulk-add-parsed-amount')).toHaveValue('1');
  });

  test('the unit is shown by its name and can be changed', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);
    const units = page.locator('.cooked-bulk-add-parsed-unit');
    const added = page.locator('#cooked-ingredients-builder select[data-ingredient-part="measurement"]');

    await paste(['2 cups flour', '3 cups sugar', '1 egg']);
    await answer(0);
    await expect(units.nth(0)).toHaveValue('cup');
    await expect(units.nth(0).locator('option:checked')).toHaveText('cups');
    await expect(units.nth(2)).toHaveValue('');
    await units.nth(1).selectOption('tbsp');
    await page.locator('.cooked-bulk-add-submit').click();

    const values = await added.evaluateAll((selects) => selects.map((select) => (select as HTMLSelectElement).value));
    expect(values.slice(-3)).toEqual(['cup', 'tbsp', '']);
  });

  test('the column titles line up with their fields when the heading label is long', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste } = await openWithHeldParses(page);
    await page.evaluate(() => {
      (window as any).cooked_bulk_add_js_vars.i18n_bulk_add_section_heading = 'Abschnittsüberschrift';
    });
    await paste(['2 cups flour']);

    for (const column of ['amount', 'unit', 'name']) {
      const title = await page.locator(`.cooked-bulk-add-col-${column}`).boundingBox();
      const field = await page.locator(`.cooked-bulk-add-parsed-${column}`).boundingBox();
      expect(Math.abs(title!.x - field!.x)).toBeLessThan(2);
    }
  });

  test('the ingredients can be added only once they are parsed', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);
    const submit = page.locator('.cooked-bulk-add-submit');

    await paste(['2 cups flour']);
    await expect(submit).toBeDisabled();
    await answer(0);
    await expect(submit).toBeEnabled();

    await paste(['2 cups flour', '1 egg']);
    await expect(submit).toBeDisabled();
    await answer(1, true);
    await expect(submit).toBeEnabled();
  });

  test('an answer for a closed window does not fill the next one', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);

    await paste(['2 cups flour']);
    await page.locator('.cooked-bulk-add-cancel').click();
    await page.locator('.cooked-bulk-add-button[data-type="ingredients"]').click();
    await answer(0);

    await expect(page.locator('.cooked-bulk-add-preview-row-ingredient')).toHaveCount(0);
    await expect(page.locator('.cooked-bulk-add-submit')).toBeDisabled();
  });
});

test.describe('Ranges as an amount', () => {
  test('a pasted range stays in the name and is flagged until it has one amount', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);
    const rows = page.locator('.cooked-bulk-add-preview-row-ingredient');
    const amount = rows.nth(0).locator('.cooked-bulk-add-parsed-amount');
    const warning = page.locator('.cooked-bulk-add-preview-row .cooked-range-warning');

    await paste(['2-3 cloves garlic', '2 cups flour']);
    await answer(0);
    await expect(amount).toHaveValue('');
    await expect(rows.nth(0).locator('.cooked-bulk-add-parsed-name')).toHaveValue('2-3 cloves garlic');
    await expect(warning).toHaveCount(1);
    await expect(rows.nth(0).locator('.cooked-range-warning')).toBeVisible();

    await amount.fill('2');
    await expect(warning).toHaveCount(0);
    await amount.fill('2–3');
    await expect(warning).toHaveCount(1);

    await page.locator('.cooked-bulk-add-submit').click();
    await expect(page.locator('#cooked-ingredients-builder .cooked-range-warning')).toHaveCount(1);
  });

  test('the warning goes away when the name no longer starts with the range', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const { paste, answer } = await openWithHeldParses(page);
    const row = page.locator('.cooked-bulk-add-preview-row-ingredient').first();
    const name = row.locator('.cooked-bulk-add-parsed-name');
    const warning = row.locator('.cooked-range-warning');

    await paste(['½–1 cup chopped nuts']);
    await answer(0);
    await expect(warning).toBeVisible();

    await name.fill('½–1 cup nuts');
    await expect(warning).toBeVisible();
    await name.fill('nuts (½–1 cup)');
    await expect(warning).toHaveCount(0);
    await expect(row).not.toHaveClass(/cooked-bulk-add-has-range/);
  });

  test('typing a range in an amount field shows a warning', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
    await page.click('#cooked-recipe-tab-ingredients');
    const block = page.locator('#cooked-ingredients-builder .cooked-ingredient-block:not(.cooked-ingredient-heading)').first();
    const amount = block.locator('[data-ingredient-part="amount"]');
    const warning = block.locator('.cooked-range-warning');

    await amount.fill('1-2');
    await expect(warning).toBeVisible();
    await expect(amount).toHaveAttribute('aria-describedby', (await warning.getAttribute('id'))!);
    await amount.fill('1 1/2');
    await expect(warning).toHaveCount(0);
    await expect(amount).not.toHaveAttribute('aria-invalid');

    await block.locator('.cooked-show-substitution').click();
    const substitute = block.locator('[data-substitution-part="amount"]').first();
    await substitute.fill('1-2');
    await expect(warning).toBeVisible();
    await block.locator('.cooked-delete-substitution').first().click();
    await expect(warning).toHaveCount(0);
  });
});

test.describe('Bulk Add directions preview', () => {
  test('adding a line keeps the headings and edits of the other rows', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
    await page.click('#cooked-recipe-tab-directions');
    await page.locator('.cooked-bulk-add-button[data-type="directions"]').click();
    const rows = page.locator('.cooked-bulk-add-preview-row');
    const textarea = page.locator('#cooked-bulk-add-textarea');

    await textarea.fill('Prepare\nMix the flour');
    await rows.nth(0).locator('.cooked-bulk-add-heading-toggle input').check();
    await rows.nth(1).locator('.cooked-bulk-add-preview-text').fill('Mix the flour well');
    await textarea.fill('Prepare\nMix the flour\nBake');

    await expect(rows).toHaveCount(3);
    await expect(rows.nth(0).locator('.cooked-bulk-add-heading-toggle input')).toBeChecked();
    await expect(rows.nth(1).locator('.cooked-bulk-add-preview-text')).toHaveValue('Mix the flour well');
    await expect(rows.nth(2).locator('.cooked-bulk-add-preview-text')).toHaveValue('Bake');
  });
});
