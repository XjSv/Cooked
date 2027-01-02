import type { Page } from '@playwright/test';
import { expectAccessible } from '../../../utils/a11y';
import { test, expect } from '../../../utils/fixtures';
import { deletePost, wpCliArgs } from '../../../utils/wp-cli';

// The left and right items of [cooked-info] stay on their own side.

const STYLES = ['classic', 'modern'];
const ids: Record<string, string> = {};

const content = (style: string) => [
  'left="author,taxonomies,difficulty" right="print,fullscreen,cook_mode"',
  'left="servings" right="prep_time,rest_time,cook_time,total_time"',
  'left="print,total_time" right="author,servings"',
  'right="cook_mode"',
  'include="servings,prep_time,print"',
].map((items) => `[cooked-info${style === 'modern' ? ' style="modern"' : ''} ${items}]`).join('') + '[cooked-ingredients][cooked-directions]';

const RECIPE = {
  cooked_version: '2.0.0',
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
  for (const style of STYLES) {
    ids[style] = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', `--post_title=E2E Info Bar ${style}`, '--porcelain']);
    wpCliArgs(['post', 'meta', 'update', ids[style], '_recipe_settings', JSON.stringify({ ...RECIPE, content: content(style) }), '--format=json']);
    wpCliArgs(['post', 'meta', 'update', ids[style], '_cooked_template', 'custom']);
  }
});

test.afterAll(() => {
  Object.values(ids).forEach((id) => deletePost(id));
});

const open = (page: Page, style: string) => page.goto(`/?post_type=cp_recipe&p=${ids[style]}`, { waitUntil: 'networkidle' });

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

for (const style of STYLES) {
  for (const width of [1400, 800]) {
    test(`left and right items are on their own side, ${style}, ${width}px`, async ({ page }) => {
      await page.setViewportSize({ width, height: 900 });
      await open(page, style);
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
}

test('times and servings show in the order they are listed on a phone, modern', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 900 });
  await open(page, 'modern');
  const [, bar] = await bars(page);
  const [servings] = bar.leftItems;
  const [prep, ...rest] = bar.rightItems;
  expect(servings.left).toBe(bar.left);
  expect(prep.left).toBeGreaterThan(servings.right);
  for (const item of rest) {
    expect(item.top).toBeGreaterThan(prep.top);
  }
});

test('the buttons have a line of their own on a phone, modern', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 900 });
  await open(page, 'modern');
  const bar = (await bars(page))[2];
  const [print, time] = bar.leftItems;
  expect([print.left, print.right]).toEqual([bar.left, bar.right]);
  for (const item of [time, bar.rightItems[1]]) {
    expect(item.top).toBeGreaterThan(print.top + 40);
  }
});

test('the classic bar is the default: plain icons on one line with the times', async ({ page }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await open(page, 'classic');
  const bar = page.locator('.cooked-recipe-info').first();
  await expect(bar).not.toHaveClass(/modern/);
  for (const button of await bar.locator('.cooked-print > a, .cooked-fsm-button').all()) {
    await expect(button).toHaveCSS('border-top-width', '0px');
    await expect(button).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(button).toHaveCSS('height', '32px');
  }
  // The names stay, for screen readers only.
  await expect(bar.getByRole('link', { name: 'Print' })).toBeVisible();
  await expect(bar.getByRole('button', { name: 'Fullscreen' })).toBeVisible();
  await expect(bar.getByRole('button', { name: 'Cook Mode' })).toBeVisible();
  expect((await bar.locator('.cooked-action-label').first().boundingBox())!.width).toBeLessThanOrEqual(1);

  const times = (await bars(page))[1].rightItems;
  expect(new Set(times.map((item) => item.top)).size).toBe(1);
  await expect(page.locator('.cooked-recipe-info').nth(1)).toHaveCSS('border-top-width', '0px');
});

test('fullscreen opens the Cook Mode view with the keyboard', async ({ page }) => {
  await open(page, 'classic');
  await page.getByRole('button', { name: 'Fullscreen' }).press('Enter');
  await expect(page.locator('.cooked-fsm.cooked-active')).toBeVisible();
});

for (const style of STYLES) {
  test(`info bars are accessible, ${style}`, async ({ page }) => {
    await open(page, style);
    await expectAccessible(page, { include: ['.cooked-recipe-info'] });
  });
}
