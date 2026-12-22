import { test, expect } from '../../utils/fixtures';
import { BROWSE_SLUG, SEED_CATEGORY, SEED_RECIPES } from '../../utils/seed';
import { gotoSettingsSection, saveSettings } from '../../utils/settings';
import { getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

test.describe.configure({ mode: 'serial' });

const ARCHIVE_OPTIONS = [
  'disable_cp_recipe_archive',
  'redirect_cp_recipe_archive',
  'disable_cp_recipe_category_archive',
  'redirect_cp_recipe_category_archive',
];
const categoryArchive = `/recipe-category/${SEED_CATEGORY.slug}`;
const browseCategory = `/${BROWSE_SLUG}/recipe-category/${SEED_CATEGORY.slug}`;
const recipeArchive = '/recipe-archive';

let originalSettings: Record<string, unknown> = {};

function advancedList(settings: Record<string, unknown>): string[] {
  const value = settings.advanced;
  return Array.isArray(value) ? value.map(String) : [];
}

function setArchiveOptions(options: string[]): void {
  const advanced = advancedList(originalSettings).filter((item) => !ARCHIVE_OPTIONS.includes(item));
  setCookedSettings({
    ...originalSettings,
    recipe_category_permalink: 'recipe-category',
    advanced: [...advanced, ...options],
  });
  wpCliArgs(['rewrite', 'flush']);
}

/** The path without a trailing slash, which depends on the site's permalinks. */
function pathOf(url: string): string {
  return new URL(url).pathname.replace(/\/$/, '');
}

test.beforeAll(() => {
  originalSettings = getCookedSettings();
});

test.afterAll(() => {
  if (Object.keys(originalSettings).length) {
    setCookedSettings(originalSettings);
    wpCliArgs(['rewrite', 'flush']);
  }
});

test.describe('Recipe archives (anonymous user)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('are shown when every option is off', async ({ page }) => {
    setArchiveOptions([]);

    for (const path of [recipeArchive, categoryArchive]) {
      const response = await page.request.get(path);
      expect(response.status(), path).toBe(200);
      expect(pathOf(response.url())).toBe(path);
    }
  });

  test('redirect to the browse page', async ({ page }) => {
    setArchiveOptions(['redirect_cp_recipe_archive', 'redirect_cp_recipe_category_archive']);

    const archive = await page.request.get(recipeArchive);
    expect(archive.status()).toBe(200);
    expect(pathOf(archive.url())).toBe(`/${BROWSE_SLUG}`);

    await page.goto(categoryArchive, { waitUntil: 'domcontentloaded' });
    expect(pathOf(page.url())).toBe(browseCategory);
    await expect(page.locator('.cooked-recipe').filter({ hasText: SEED_RECIPES.bread.title })).toBeVisible();
    await expect(page.locator('.cooked-recipe').filter({ hasText: SEED_RECIPES.beef.title })).toHaveCount(0);
  });

  test('redirect one archive without the other', async ({ page }) => {
    setArchiveOptions(['redirect_cp_recipe_category_archive']);

    expect(pathOf((await page.request.get(recipeArchive)).url())).toBe(recipeArchive);
    expect(pathOf((await page.request.get(categoryArchive)).url())).toBe(browseCategory);
  });

  test('leave a recipe search and the archive feed alone when they redirect', async ({ page }) => {
    setArchiveOptions(['redirect_cp_recipe_archive']);

    const search = await page.request.get('/?s=E2E&post_type=cp_recipe');
    expect(search.status()).toBe(200);
    expect(new URL(search.url()).searchParams.get('s')).toBe('E2E');

    const feed = await page.request.get(`${recipeArchive}/feed`);
    expect(feed.status()).toBe(200);
    expect(feed.headers()['content-type']).toContain('xml');
  });

  test('return 404 when disabled, even with the redirect on', async ({ page }) => {
    setArchiveOptions(ARCHIVE_OPTIONS);

    for (const path of [recipeArchive, categoryArchive, `${categoryArchive}/feed`]) {
      const response = await page.request.get(path);
      expect(response.status(), path).toBe(404);
      expect(await response.text(), path).not.toContain(SEED_RECIPES.bread.title);
    }

    // The browse page still filters by category.
    await page.goto(browseCategory, { waitUntil: 'domcontentloaded' });
    expect(pathOf(page.url())).toBe(browseCategory);
    await expect(page.locator('.cooked-recipe').filter({ hasText: SEED_RECIPES.bread.title })).toBeVisible();
  });
});

test.describe('Recipe archive settings', () => {
  test('show each redirect option only while its archive is enabled, and save it', async ({ adminContext }) => {
    setArchiveOptions([]);

    const page = await adminContext.newPage();
    await gotoSettingsSection(page, 'recipe_settings');

    for (const archive of ['cp_recipe_archive', 'cp_recipe_category_archive']) {
      const disable = page.locator(`#checkbox-group-advanced-disable_${archive}`);
      const redirect = page.locator(`#checkbox-group-advanced-redirect_${archive}`);

      await expect(redirect).toBeVisible();
      await disable.click();
      await expect(redirect).toBeHidden();
      await disable.click();
      await expect(redirect).toBeVisible();
      await redirect.click();
    }

    await saveSettings(page);

    const saved = advancedList(getCookedSettings());
    expect(saved).toContain('redirect_cp_recipe_archive');
    expect(saved).toContain('redirect_cp_recipe_category_archive');
    expect(saved).not.toContain('disable_cp_recipe_archive');
    expect(saved).not.toContain('disable_cp_recipe_category_archive');
  });
});
