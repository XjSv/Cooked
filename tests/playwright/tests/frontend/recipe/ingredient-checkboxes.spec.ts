import { test, expect, type Page } from '@playwright/test';
import { expectAccessible } from '../../../utils/a11y';
import { fullRecipeId } from '../../../utils/seed';

// The ingredient checkboxes work with a keyboard and are announced as checkboxes.

test.use({ storageState: { cookies: [], origins: [] } });

async function openRecipe(page: Page): Promise<void> {
  await page.goto(`/?post_type=cp_recipe&p=${fullRecipeId()}`, { waitUntil: 'networkidle' });
}

test('ingredients are checkboxes named after the ingredient', async ({ page }) => {
  await openRecipe(page);
  const ingredients = page.locator('.cooked-recipe-ingredients').first();
  const boxes = ingredients.getByRole('checkbox');
  await expect(boxes).toHaveCount(await ingredients.locator('.cooked-ingredient').count());
  await expect(boxes.first()).toHaveAccessibleName(/^2 cups? strong white flour$/);
  // Without its substitutes.
  await expect(boxes.nth(1)).toHaveAccessibleName(/^1 cup whole milk$/);
  await expect(boxes.first()).not.toBeChecked();
});

test('Tab, Space and Enter work, with a visible focus ring', async ({ page }) => {
  await openRecipe(page);
  const boxes = page.locator('.cooked-recipe-ingredients').first().getByRole('checkbox');
  const row = page.locator('.cooked-recipe-ingredients .cooked-ingredient').first();

  await boxes.first().focus();
  await page.keyboard.press('Space');
  await expect(boxes.first()).toBeChecked();
  await expect(row).toHaveClass(/cooked-checked/);
  await expect(boxes.first()).toHaveCSS('outline-style', 'solid');
  await expect(row).toHaveCSS('opacity', '1');

  await page.keyboard.press('Enter');
  await expect(boxes.first()).not.toBeChecked();
  await expect(row).not.toHaveClass(/cooked-checked/);

  await page.keyboard.press('Tab');
  await expect(boxes.nth(1)).toBeFocused();
});

test('a click still ticks an ingredient, and the list is accessible', async ({ page }) => {
  await openRecipe(page);
  const box = page.locator('.cooked-recipe-ingredients').first().getByRole('checkbox').first();
  await box.click();
  await expect(box).toBeChecked();
  await box.click();
  await expect(box).not.toBeChecked();
  await expectAccessible(page, { include: ['.cooked-recipe-ingredients'] });
});

test('the checkboxes work in Cook Mode', async ({ page }) => {
  await openRecipe(page);
  await page.locator('.cooked-fsm-button').first().click();
  const box = page.locator('.cooked-fsm.cooked-active').getByRole('checkbox', { name: /strong white flour/ });
  await box.focus();
  await page.keyboard.press('Space');
  await expect(box).toBeChecked();
  await page.keyboard.press('Space');
  await expect(box).not.toBeChecked();
});
