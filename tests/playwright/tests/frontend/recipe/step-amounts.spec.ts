import type { Page } from '@playwright/test';
import { expectAccessible } from '../../../utils/a11y';
import { test, expect } from '../../../utils/fixtures';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../../utils/wp-cli';

// An ingredient's amount after its first mention in the steps.

let settings: Record<string, unknown>;
let recipeId = '';

const RECIPE = {
  cooked_version: '2.0.0',
  content: '[cooked-info left="servings" right="print,cook_mode"][cooked-ingredients][cooked-directions]',
  nutrition: { servings: '4' },
  ingredients: {
    11: { amount: '1', measurement: 'lb', name: 'ground beef' },
    12: { amount: '1/2', measurement: 'tsp', name: 'kosher salt, divided' },
  },
  directions: {
    21: { content: 'Brown the beef in a <a href="#">beef pan</a>. [cooked-timer minutes="5"]Rest the salt[/cooked-timer]' },
    22: { content: 'Season with <strong>salt</strong>, then return the beef.' },
  },
};

test.beforeAll(() => {
  // A setting that is missing from a save keeps its stored value, so a site that never saved it needs the default.
  settings = { step_amounts: [], ...getCookedSettings() };
  recipeId = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Step Amounts', '--porcelain']);
  wpCliArgs(['post', 'meta', 'update', recipeId, '_recipe_settings', JSON.stringify(RECIPE), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', recipeId, '_cooked_template', 'custom']);
});

test.beforeEach(() => {
  setCookedSettings({ ...settings, step_amounts: ['enabled'] });
});

test.afterAll(() => {
  setCookedSettings(settings);
  deletePost(recipeId);
});

async function openRecipe(page: Page, query = ''): Promise<void> {
  await page.goto(`/?post_type=cp_recipe&p=${recipeId}${query}`, { waitUntil: 'networkidle' });
}

const amounts = (page: Page) => page.locator('body > :not(.cooked-fsm) .cooked-step-amount');

test('amounts follow the servings and units', async ({ page }) => {
  await openRecipe(page);
  await expect(amounts(page)).toHaveText(['(1 lb)', '(½ tsp)']);
  await expect(page.locator('body > :not(.cooked-fsm) .cooked-direction').nth(1)).toContainText('Season with salt (½ tsp), then return the beef.');
  await expectAccessible(page, { include: ['.cooked-step-amount'] });

  await openRecipe(page, '&servings=8');
  await expect(amounts(page)).toHaveText(['(2 lbs)', '(1 tsp)']);

  await openRecipe(page, '&measurement_system=metric');
  await expect(amounts(page).first()).toHaveText('(455 g)');
});

test('Cook Mode and the print view show them too', async ({ page }) => {
  await openRecipe(page);
  await page.locator('.cooked-fsm-button').first().click();
  await expect(page.locator('.cooked-fsm.cooked-active .cooked-step-amount')).toHaveText(['(1 lb)', '(½ tsp)']);

  await openRecipe(page, '&print=1');
  await expect(page.locator('.cooked-step-amount')).toHaveText(['(1 lb)', '(½ tsp)']);
});

test('nothing changes while the setting is off', async ({ page }) => {
  setCookedSettings({ ...settings, step_amounts: [] });
  await openRecipe(page);
  await expect(page.locator('.cooked-direction').first()).toBeVisible();
  await expect(page.locator('.cooked-step-amount')).toHaveCount(0);
});

for (const layout of ['new', 'classic'] as const) {
  test(`one recipe can hide its amounts (${layout} layout)`, async ({ adminContext }) => {
    const on = { ...settings, step_amounts: ['enabled'], admin_interface: layout === 'classic' ? ['classic'] : [] };
    setCookedSettings(on);
    const page = await adminContext.newPage();
    const hide = page.getByRole('checkbox', { name: "Hide ingredient amounts in this recipe's steps" });
    const editor = async () => {
      await page.goto(`/wp-admin/post.php?post=${recipeId}&action=edit`, { waitUntil: 'networkidle' });
      await page.locator('#cooked-recipe-tab-directions').click();
    };
    const save = async () => {
      await page.locator('#publish').click();
      await expect(page.locator('#message')).toBeVisible();
    };

    await editor();
    await expect(hide).not.toBeChecked();
    await expectAccessible(page, { include: ['.cooked-step-amounts-field'] });
    await hide.check();
    await save();
    expect(wpCliArgs(['post', 'get', recipeId, '--field=post_content'])).toContain('Brown the beef in a');

    // Saving while the box is not shown keeps the choice.
    setCookedSettings({ ...on, step_amounts: [] });
    await editor();
    await expect(hide).toHaveCount(0);
    await save();
    setCookedSettings(on);

    await openRecipe(page);
    await expect(page.locator('.cooked-step-amount')).toHaveCount(0);

    await editor();
    await expect(hide).toBeChecked();
    await hide.uncheck();
    await save();
    expect(wpCliArgs(['post', 'get', recipeId, '--field=post_content'])).not.toContain('cooked-step-amount');
    await openRecipe(page);
    await expect(amounts(page)).toHaveText(['(1 lb)', '(½ tsp)']);
  });
}
