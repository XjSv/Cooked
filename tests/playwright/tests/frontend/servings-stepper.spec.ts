import { test, expect, type Page } from '@playwright/test';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

test.describe.configure({ mode: 'serial' });
test.use({ storageState: { cookies: [], origins: [] } });

const stamp = Date.now();
const recipeTitle = `E2E Servings Stepper ${stamp}`;
const recipeSlug = `e2e-servings-stepper-${stamp}`;

let originalSettings: Record<string, unknown> = {};
let recipeId = 0;
let recipePath = '';

function advancedList(settings: Record<string, unknown>): string[] {
  const value = settings.advanced;
  return Array.isArray(value) ? value.map(String) : [];
}

function setSwitcherDisabled(disabled: boolean): void {
  const advanced = advancedList(originalSettings).filter((item) => item !== 'disable_servings_switcher');
  if (disabled) {
    advanced.push('disable_servings_switcher');
  }
  const display = originalSettings.recipe_info_display_options;
  const options = Array.isArray(display) ? display.map(String) : [];
  if (!options.includes('servings')) {
    options.push('servings');
  }
  setCookedSettings({ ...originalSettings, advanced, recipe_info_display_options: options });
}

const DEFAULT_CONTENT = '<div style="height:1500px"></div><p>[cooked-info style="modern" left="servings"]</p><p>[cooked-ingredients]</p><div style="height:1500px"></div>';

function createRecipe(title = recipeTitle, slug = recipeSlug, content = DEFAULT_CONTENT): number {
  const php = `
    $recipe_id = wp_insert_post(array(
      'post_type' => 'cp_recipe',
      'post_status' => 'publish',
      'post_title' => ${JSON.stringify(title)},
      'post_name' => ${JSON.stringify(slug)},
    ), true);
    if (is_wp_error($recipe_id)) {
      WP_CLI::error($recipe_id->get_error_message());
    }
    update_post_meta($recipe_id, '_recipe_settings', array(
      'cooked_version' => '1.0.0',
      'content' => ${JSON.stringify(content)},
      'nutrition' => array('servings' => 4),
      'ingredients' => array(
        array(
          'amount' => '2',
          'measurement' => 'cup',
          'name' => 'Flour',
          'section_heading_name' => '',
        ),
      ),
      'directions' => array(),
    ));
    echo (int) $recipe_id;
  `;
  return parseInt(wpCliArgs(['eval', php]), 10);
}

function stepper(page: Page) {
  const root = page.locator('.cooked-servings-stepper').first();
  return {
    root,
    input: root.locator('.cooked-servings-changer'),
    minus: root.locator('.cooked-servings-step[data-step="-1"]'),
    plus: root.locator('.cooked-servings-step[data-step="1"]'),
  };
}

function amount(page: Page) {
  return page.locator('.cooked-recipe-ingredients .cooked-ing-amount').first();
}

test.beforeAll(() => {
  originalSettings = getCookedSettings();
  setSwitcherDisabled(false);
  recipeId = createRecipe();
  recipePath = new URL(wpCliArgs(['post', 'get', String(recipeId), '--field=url'])).pathname;
});

test.afterAll(() => {
  deletePost(recipeId);
  if (Object.keys(originalSettings).length) {
    setCookedSettings(originalSettings);
  }
});

test('the classic dropdown reloads with the chosen servings and keeps its place', async ({ page }) => {
  setSwitcherDisabled(false);
  const classicId = createRecipe(`${recipeTitle} Classic`, `${recipeSlug}-classic`, DEFAULT_CONTENT.replace(' style="modern"', ''));

  try {
    await page.goto(new URL(wpCliArgs(['post', 'get', String(classicId), '--field=url'])).pathname, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.cooked-servings-stepper')).toHaveCount(0);
    const servings = page.getByLabel('Servings', { exact: true });
    await expect(servings).toHaveValue('4');
    await servings.scrollIntoViewIfNeeded();

    await servings.selectOption('Double (8 Servings)');
    await page.waitForURL(/[?&]servings=8\b/);
    await expect(servings).toHaveValue('8');
    await expect(servings).toBeFocused();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(500);
    await expect(amount(page)).toHaveAttribute('data-decimal', '4');
  } finally {
    deletePost(classicId);
  }
});

test.describe('Servings stepper', () => {
  test('quick clicks on + reload once with the final servings', async ({ page }) => {
    setSwitcherDisabled(false);
    await page.goto(recipePath, { waitUntil: 'domcontentloaded' });
    const { input, plus } = stepper(page);
    await expect(input).toHaveValue('4');

    // Count page loads, not framenavigated: block themes' Interactivity API calls history.replaceState on load.
    let navigations = 0;
    page.on('request', (request) => {
      if (request.isNavigationRequest() && request.frame() === page.mainFrame()) {
        navigations++;
      }
    });

    await plus.click();
    await plus.click();
    await expect(input).toHaveValue('6');
    await page.waitForURL(/[?&]servings=6\b/);
    await page.waitForLoadState('domcontentloaded');

    expect(navigations).toBe(1);
    await expect(stepper(page).input).toHaveValue('6');
    await expect(amount(page)).toHaveAttribute('data-decimal', '3');
  });

  test('restores scroll position and focus after reloading', async ({ page }) => {
    setSwitcherDisabled(false);
    await page.goto(recipePath, { waitUntil: 'domcontentloaded' });
    const { plus } = stepper(page);
    await plus.scrollIntoViewIfNeeded();
    const before = await page.evaluate(() => window.scrollY);
    expect(before).toBeGreaterThan(500);

    await plus.click();
    await page.waitForURL(/[?&]servings=5\b/);
    await page.waitForLoadState('domcontentloaded');

    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(before - 50);
    await expect(stepper(page).plus).toBeFocused();
  });

  test('restores focus on the stepper that was used when the page has several', async ({ page }) => {
    setSwitcherDisabled(false);
    const twoStepperId = createRecipe(`${recipeTitle} Two`, `${recipeSlug}-two`, '<p>[cooked-info style="modern" left="servings"]</p><div style="height:1500px"></div><p>[cooked-info style="modern" left="servings"]</p><div style="height:1500px"></div>');

    try {
      await page.goto(new URL(wpCliArgs(['post', 'get', String(twoStepperId), '--field=url'])).pathname, { waitUntil: 'domcontentloaded' });
      const second = page.locator('.cooked-servings-stepper').nth(1).locator('.cooked-servings-step[data-step="1"]');
      await expect(page.locator('.cooked-servings-stepper')).toHaveCount(2);

      await second.click();
      await page.waitForURL(/[?&]servings=5\b/);
      await page.waitForLoadState('domcontentloaded');

      await expect(second).toBeFocused();
    } finally {
      deletePost(twoStepperId);
    }
  });

  test('a typed value reloads on Enter and is clamped to at least 1', async ({ page }) => {
    setSwitcherDisabled(false);
    await page.goto(recipePath, { waitUntil: 'domcontentloaded' });

    await stepper(page).input.fill('3');
    await stepper(page).input.press('Enter');
    await page.waitForURL(/[?&]servings=3\b/);
    await expect(amount(page)).toHaveAttribute('data-decimal', '1.5');

    await stepper(page).input.fill('0');
    await stepper(page).input.press('Enter');
    await page.waitForURL(/[?&]servings=1\b/);
    await expect(stepper(page).input).toHaveValue('1');
    await expect(stepper(page).minus).toBeDisabled();
    await expect(amount(page)).toHaveAttribute('data-decimal', '0.5');
  });

  test('shows plain servings text when the switcher is disabled', async ({ page }) => {
    setSwitcherDisabled(true);
    await page.goto(recipePath, { waitUntil: 'domcontentloaded' });

    await expect(page.locator('.cooked-servings-stepper')).toHaveCount(0);
    await expect(page.locator('.cooked-servings')).toContainText('4 Servings');
    setSwitcherDisabled(false);
  });
});
