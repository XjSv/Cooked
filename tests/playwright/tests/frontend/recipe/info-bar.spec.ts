import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/fixtures';
import { deletePost, wpCliArgs } from '../../../utils/wp-cli';

// The left and right items of [cooked-info] stay on their own side.

let recipeId = '';

const RECIPE = {
  cooked_version: '2.0.0',
  content: [
    '[cooked-info left="author,taxonomies,difficulty" right="print,cook_mode"]',
    '[cooked-info left="servings" right="prep_time,rest_time,cook_time,total_time"]',
    '[cooked-info left="print,total_time" right="author,servings"]',
    '[cooked-info right="cook_mode"]',
    '[cooked-info include="servings,prep_time,print"]',
    '[cooked-ingredients][cooked-directions]',
  ].join(''),
  nutrition: { servings: '4' },
  difficulty_level: 1,
  prep_time: 10,
  rest_time: 5,
  cook_time: 20,
  total_time: 35,
  ingredients: { 11: { amount: '1', measurement: 'lb', name: 'ground beef' } },
  directions: { 21: { content: 'Brown the beef.' } },
};

test.beforeAll(() => {
  recipeId = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Info Bar', '--porcelain']);
  wpCliArgs(['post', 'meta', 'update', recipeId, '_recipe_settings', JSON.stringify(RECIPE), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', recipeId, '_cooked_template', 'custom']);
});

test.afterAll(() => {
  deletePost(recipeId);
});

const bars = (page: Page) => page.locator('body > :not(.cooked-fsm) .cooked-recipe-info').evaluateAll((elements) => elements.map((bar) => {
  const box = (element: Element) => {
    const { left, right, top } = element.getBoundingClientRect();
    return { name: element.className, left: Math.round(left), right: Math.round(right), top: Math.round(top) };
  };
  return {
    ...box(bar),
    leftItems: [...bar.querySelectorAll('.cooked-left > *')].map(box),
    rightItems: [...bar.querySelectorAll('.cooked-right > *')].map(box),
  };
}));

for (const width of [1400, 800]) {
  test(`left and right items are on their own side, ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto(`/?post_type=cp_recipe&p=${recipeId}`, { waitUntil: 'networkidle' });
    const all = await bars(page);
    expect(all).toHaveLength(5);

    for (const bar of all.slice(0, 3)) {
      expect(bar.leftItems.length).toBeGreaterThan(0);
      expect(Math.min(...bar.leftItems.map((item) => item.left))).toBe(bar.left);
    }
    for (const bar of all.slice(0, 4)) {
      expect(bar.rightItems.length).toBeGreaterThan(0);
      expect(Math.abs(Math.max(...bar.rightItems.map((item) => item.right)) - bar.right)).toBeLessThanOrEqual(1);
      for (const right of bar.rightItems) {
        for (const left of bar.leftItems.filter((item) => Math.abs(item.top - right.top) < 20)) {
          expect(left.right, `${left.name} before ${right.name}`).toBeLessThanOrEqual(right.left);
        }
      }
    }
  });
}

test('times and servings show in the order they are listed on a phone', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 900 });
  await page.goto(`/?post_type=cp_recipe&p=${recipeId}`, { waitUntil: 'networkidle' });
  const [, bar] = await bars(page);
  const [servings] = bar.leftItems;
  const [prep, ...rest] = bar.rightItems;
  expect(servings.left).toBe(bar.left);
  expect(prep.left).toBeGreaterThan(servings.right);
  for (const item of rest) {
    expect(item.top).toBeGreaterThan(prep.top);
  }
});
