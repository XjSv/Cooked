import { test, expect } from '@playwright/test';
import { FULL_RECIPE, fullRecipeId } from '../../../utils/seed';
import { deletePost, wpCliArgs } from '../../../utils/wp-cli';

const HOST_INGREDIENT = 'E2E host ingredient';

// A recipe whose template embeds another recipe, a nutrition label and a list before its own sections.
test.describe('Recipe with another recipe embedded', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  let hostId = '';

  test.beforeAll(() => {
    const embeddedId = fullRecipeId();
    const embedded = JSON.parse(wpCliArgs(['post', 'meta', 'get', embeddedId, '_recipe_settings', '--format=json']));

    hostId = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Host Recipe', '--porcelain']);
    wpCliArgs(['post', 'meta', 'update', hostId, '_recipe_settings', JSON.stringify({
      cooked_version: embedded.cooked_version,
      content: [
        `<div id="e2e-embed">[cooked-recipe id="${embeddedId}"]</div>`,
        '<div id="e2e-after-embed">[cooked-ingredients]</div>',
        `[cooked-nutrition id="${embeddedId}"]`,
        '<div id="e2e-after-nutrition">[cooked-ingredients]</div>',
        '[cooked-browse search="false" pagination="false" show="2"]',
        '<div id="e2e-after-list">[cooked-ingredients]</div>',
        '<div id="e2e-gallery">[cooked-gallery loop="0" autoplay="1500"]</div>',
        '<div id="e2e-gallery-off">[cooked-gallery loop="0" autoplay="0"]</div>',
        '<div id="e2e-gallery-loop">[cooked-gallery autoplay="1500"]</div>',
      ].join(''),
      ingredients: {
        h1: { amount: '1', measurement: 'cup', name: HOST_INGREDIENT, url: '', description: '', substitutions: [], sub_amount: '', sub_measurement: '', sub_name: '' },
      },
      gallery: { ...embedded.gallery, loop: '1', autoplay: '1' },
    }), '--format=json']);
  });

  test.afterAll(() => {
    deletePost(hostId);
  });

  test('sections after the embed, the label and the list show the host recipe', async ({ page }) => {
    await page.goto(`/?post_type=cp_recipe&p=${hostId}`);

    await expect(page.locator('#e2e-embed .cooked-recipe-ingredients').first()).toContainText(FULL_RECIPE.substitute);
    for (const id of ['e2e-after-embed', 'e2e-after-nutrition', 'e2e-after-list']) {
      const section = page.locator(`#${id}`);
      await expect(section).toContainText(HOST_INGREDIENT);
      await expect(section).not.toContainText(FULL_RECIPE.substitute);
    }
  });

  test('an embed can show the recipe with another template', async ({ page }) => {
    const embeddedId = fullRecipeId();
    const pageId = wpCliArgs(['post', 'create', '--post_type=page', '--post_status=publish', '--post_title=E2E Embed Layout', '--porcelain',
      `--post_content=${['modern', 'classic', 'unknown'].map((layout) => `<div id="e2e-${layout}">[cooked-recipe id="${embeddedId}" layout="${layout}"]</div>`).join('')}<div id="e2e-own">[cooked-recipe id="${embeddedId}"]</div>`]);

    try {
      await page.goto(`/?page_id=${pageId}`);
      const columns = (id: string) => page.locator(`#${id} .cooked-columns`);
      await expect(columns('e2e-modern')).toHaveCount(1);
      await expect(columns('e2e-modern')).toContainText(FULL_RECIPE.substitute);
      await expect(columns('e2e-classic')).toHaveCount(0);
      await expect(page.locator('#e2e-classic .cooked-recipe-ingredients')).toContainText(FULL_RECIPE.substitute);

      const blocks = (id: string) => page.locator(`#${id} .cooked-recipe-embed > *`).evaluateAll((all) => all.map((el) => el.textContent));
      expect(await blocks('e2e-unknown')).toEqual(await blocks('e2e-own'));
    } finally {
      deletePost(pageId);
    }
  });

  test('gallery autoplay stops on the last slide when loop is off', async ({ page }) => {
    await page.addInitScript(() => {
      const scrollTo = Element.prototype.scrollTo;
      Element.prototype.scrollTo = function (this: HTMLElement, ...args: unknown[]) {
        if (this.classList.contains('cooked-gallery-track')) {
          this.dataset.scrolls = String(Number(this.dataset.scrolls || 0) + 1);
        }
        return (scrollTo as (...a: unknown[]) => void).apply(this, args);
      } as typeof scrollTo;
    });
    await page.goto(`/?post_type=cp_recipe&p=${hostId}`);

    const scrolls = (id: string) => page.locator(`#${id} .cooked-gallery-track`).evaluate((el) => Number((el as HTMLElement).dataset.scrolls || 0));

    // The looping gallery starts at the same time, so its fifth move is past three more intervals.
    await expect.poll(() => scrolls('e2e-gallery-loop'), { timeout: 20000 }).toBeGreaterThanOrEqual(5);
    expect(await scrolls('e2e-gallery')).toBe(2);
    await expect(page.locator('#e2e-gallery .cooked-gallery-nav-item').last()).toHaveAttribute('aria-current', 'true');
    expect(await scrolls('e2e-gallery-off')).toBe(0);
  });
});
