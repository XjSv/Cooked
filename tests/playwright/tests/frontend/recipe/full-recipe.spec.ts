import { test, expect, type Page } from '@playwright/test';
import { FULL_RECIPE, SEED_CATEGORY, fullRecipeId } from '../../../utils/seed';

// The seed's full recipe uses every feature, so this spec checks that each one renders on the
// single recipe page and that the interactive ones work for a visitor.

let recipeUrl = '';

async function openRecipe(page: Page, query = ''): Promise<void> {
  await page.goto(recipeUrl + query, { waitUntil: 'networkidle' });
  await page.locator('.cooked-recipe-ingredients').first().waitFor();
}

test.describe('Full recipe (anonymous user)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test.beforeAll(() => {
    recipeUrl = `/?post_type=cp_recipe&p=${fullRecipeId()}`;
  });

  test('renders every recipe feature', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await openRecipe(page);
    const recipe = page.locator('.cooked-recipe-info').first().locator('xpath=..');

    await test.step('info bar', async () => {
      await expect(recipe.locator('.cooked-author').first()).toBeVisible();
      await expect(recipe.locator('.cooked-taxonomy').first()).toContainText(SEED_CATEGORY.name);
      await expect(recipe.locator('.cooked-difficulty-level').first()).toContainText('Intermediate');
      await expect(recipe.locator('.cooked-print a').first()).toHaveAttribute('href', /print=1/);
      await expect(recipe.locator('.cooked-fsm-button').first()).toBeVisible();
    });

    await test.step('excerpt, image, servings and times', async () => {
      await expect(recipe.locator('.cooked-recipe-excerpt').first()).toContainText(FULL_RECIPE.excerpt);
      await expect(recipe.locator('.cooked-post-featured-image img').first()).toBeVisible();
      await expect(recipe.locator('.cooked-servings').first()).toContainText('Servings');
      await expect(recipe.locator('.cooked-servings .cooked-servings-changer').first()).toHaveValue(String(FULL_RECIPE.servings));
      for (const time of ['.cooked-prep-time', '.cooked-cook-time', '.cooked-total-time']) {
        await expect(recipe.locator(time).first()).toBeVisible();
      }
      await expect(recipe.locator('.cooked-allergens').first()).toBeVisible();
    });

    await test.step('ingredients', async () => {
      const ingredients = recipe.locator('.cooked-recipe-ingredients').first();
      await expect(ingredients.locator('.cooked-heading')).toContainText(FULL_RECIPE.ingredientHeading);
      await expect(ingredients.locator('.cooked-ingredient-substitution').first()).toContainText(FULL_RECIPE.substitute);
    });

    await test.step('directions', async () => {
      const directions = recipe.locator('.cooked-recipe-directions').first();
      await expect(directions.locator('.cooked-heading')).toContainText(FULL_RECIPE.directionHeading);
      await expect(directions.locator('.cooked-direction-has-image img')).toBeVisible();
      await expect(directions.locator('.cooked-timer a')).toContainText(FULL_RECIPE.timerLabel);
    });

    await test.step('notes, nutrition and gallery', async () => {
      await expect(recipe.locator('.cooked-recipe-notes').first()).toContainText(FULL_RECIPE.notes);
      const label = recipe.locator('.cooked-nutrition-label').first();
      await expect(label).toBeVisible();
      await expect(label.locator('.cooked-nut-headline')).toContainText('320');
      await expect(label.locator('tr.cooked-nut-level-1').first()).toContainText('Saturated Fat');
      await expect(label.locator('tr.cooked-nut-level-2')).toContainText('Added Sugars');
      await expect(label.locator('tbody')).toHaveCount(2);
      await expect(recipe.locator('.cooked-gallery .cooked-gallery-nav-item')).toHaveCount(3);
    });

    expect(errors).toEqual([]);
  });

  test('servings switcher scales the ingredients', async ({ page }) => {
    await openRecipe(page);
    const flour = page.locator('.cooked-recipe-ingredients .cooked-ing-amount').first();
    await expect(flour).toHaveAttribute('data-decimal', '2');

    const servings = page.locator('.cooked-recipe-info .cooked-servings-stepper .cooked-servings-changer').first();
    await servings.fill(String(FULL_RECIPE.servings * 2));
    await servings.press('Enter');
    await page.waitForURL(/servings=8/);
    await expect(page.locator('.cooked-recipe-ingredients .cooked-ing-amount').first()).toHaveAttribute('data-decimal', '4');
  });

  test('timer starts from a direction', async ({ page }) => {
    await openRecipe(page);
    await page.locator('.cooked-recipe-directions .cooked-timer a').first().click();
    await expect(page.locator('#cooked-timers-wrap .cooked-timer-block').first()).toBeVisible();
    await expect(page.locator('#cooked-timers-wrap')).toContainText(FULL_RECIPE.timerLabel);
  });

  test('timer sounds the alarm once after a pause and after a reset', async ({ page }) => {
    await page.addInitScript(() => {
      const state = window as unknown as { alarms: number };
      state.alarms = 0;
      HTMLMediaElement.prototype.play = () => {
        state.alarms++;
        return Promise.resolve();
      };
    });
    await openRecipe(page);
    await page.clock.install();

    const alarms = () => page.evaluate(() => (window as unknown as { alarms: number }).alarms);
    const timer = page.locator('#cooked-timers-wrap .cooked-timer-block').first();

    await page.locator('.cooked-recipe-directions .cooked-timer a').first().click();

    await test.step('pause and resume', async () => {
      await page.clock.runFor(10000);
      await timer.locator('.cooked-timer-pause').click();
      await page.clock.runFor(60000);
      expect(await alarms()).toBe(0);
      await expect(timer).not.toHaveClass(/cooked-complete/);

      await timer.locator('.cooked-timer-play').click();
      await page.clock.runFor(60000);
      await expect(timer).toHaveClass(/cooked-complete/);
      expect(await alarms()).toBe(1);
    });

    await test.step('reset and play', async () => {
      await timer.locator('.cooked-timer-reset').click();
      await timer.locator('.cooked-timer-play').click();
      await page.clock.runFor(70000);
      await expect(timer).toHaveClass(/cooked-complete/);
      expect(await alarms()).toBe(2);
    });
  });

  test('a timer stops counting when it is paused, reset or closed', async ({ page }) => {
    await page.addInitScript(() => {
      const state = window as unknown as { alarms: number };
      state.alarms = 0;
      HTMLMediaElement.prototype.play = () => {
        state.alarms++;
        return Promise.resolve();
      };
    });
    await openRecipe(page);
    await page.clock.install();

    // Counts the intervals still running, on top of the fake clock.
    await page.evaluate(() => {
      const state = window as unknown as { intervals: Set<unknown> };
      const setInterval = window.setInterval.bind(window);
      const clearInterval = window.clearInterval.bind(window);
      state.intervals = new Set();
      window.setInterval = ((handler: TimerHandler, timeout?: number) => {
        const id = setInterval(handler, timeout);
        state.intervals.add(id);
        return id;
      }) as typeof window.setInterval;
      window.clearInterval = ((id?: number) => {
        state.intervals.delete(id);
        clearInterval(id);
      }) as typeof window.clearInterval;
    });

    const alarms = () => page.evaluate(() => (window as unknown as { alarms: number }).alarms);
    const running = () => page.evaluate(() => (window as unknown as { intervals: Set<unknown> }).intervals.size);
    const timer = page.locator('#cooked-timers-wrap .cooked-timer-block').first();

    await page.locator('.cooked-recipe-directions .cooked-timer a').first().click();

    await test.step('play while running, then pause', async () => {
      await timer.locator('.cooked-timer-play').evaluate((button: HTMLElement) => button.click());
      await timer.locator('.cooked-timer-pause').click();
      expect(await running()).toBe(0);
      await page.clock.runFor(120000);
      expect(await alarms()).toBe(0);
    });

    await test.step('reset while running', async () => {
      await timer.locator('.cooked-timer-play').click();
      await page.clock.runFor(5000);
      await timer.locator('.cooked-timer-reset').click();
      expect(await running()).toBe(0);
    });

    await test.step('close while running', async () => {
      await timer.locator('.cooked-timer-play').click();
      await page.clock.runFor(5000);
      await timer.locator('.cooked-timer-close').click();
      await expect(page.locator('#cooked-timers-wrap .cooked-timer-block')).toHaveCount(0);
      expect(await running()).toBe(0);
      expect(await alarms()).toBe(0);
    });
  });

  test('full-screen mode opens and closes', async ({ page }) => {
    await openRecipe(page);
    await page.locator('.cooked-fsm-button').first().click();
    const fsm = page.locator('.cooked-fsm.cooked-active');
    await expect(fsm).toBeVisible();
    await expect(fsm).toContainText(FULL_RECIPE.directionHeading);
    await fsm.locator('.cooked-close-fsm').click();
    await expect(page.locator('.cooked-fsm.cooked-active')).toHaveCount(0);
  });

  test('a double tap opens Cook Mode once', async ({ page }) => {
    await openRecipe(page);
    await page.locator('.cooked-fsm-button').first().evaluate((button: HTMLElement) => {
      button.click();
      button.click();
    });
    await expect(page.locator('.cooked-fsm.cooked-active')).toBeVisible();
    await expect(page.locator('.cooked-fsm')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(page.locator('.cooked-fsm')).toHaveCount(0);

    await page.locator('.cooked-fsm-button').first().click();
    await expect(page.locator('.cooked-fsm.cooked-active')).toHaveCount(1);
  });

  test('gallery thumbnails change the slide', async ({ page }) => {
    await openRecipe(page);
    const thumbs = page.locator('.cooked-gallery .cooked-gallery-nav-item');
    await thumbs.nth(1).click();
    await expect(thumbs.nth(1)).toHaveAttribute('aria-current', 'true');
    await expect(thumbs.nth(0)).not.toHaveAttribute('aria-current', 'true');
  });

  test('print view shows the recipe', async ({ page }) => {
    await openRecipe(page, '&print=1');
    await expect(page.locator('.cooked-recipe-ingredients').first()).toContainText(FULL_RECIPE.substitute);
    await expect(page.locator('.cooked-recipe-directions').first()).toContainText(FULL_RECIPE.directionHeading);
  });
});
