import { test, expect, type Page } from '@playwright/test';
import { FULL_RECIPE, fullRecipeId } from '../../utils/seed';
import {
  installedThemes, installThemePreview, keepForComparison, lowContrast, previewTheme, removeThemePreview, type ThemePreview,
} from '../../utils/theme-preview';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

// Cooked in themes that are dark or have an unusual base text size.

const DARK_THEMES: Record<string, ThemePreview> = {
  'Twenty Seventeen dark': { theme: 'twentyseventeen', mods: { colorscheme: 'dark' } },
  'Twenty Twenty-Five Evening': { theme: 'twentytwentyfive', mods: {}, variation: '01-evening' },
  'Twenty Twenty-Three Pitch': { theme: 'twentytwentythree', mods: {}, variation: 'pitch' },
};

const LIGHT_THEMES: Record<string, ThemePreview> = {
  Basil: { theme: 'basil' },
  'Twenty Twenty-Five': { theme: 'twentytwentyfive', mods: {} },
  'Twenty Twenty-One': { theme: 'twentytwentyone', mods: {} },
  'Twenty Twenty': { theme: 'twentytwenty', mods: {} },
};

// The site's own choices must not change the result.
const DEFAULTS = { main_color: '#16a780', main_color_hover: '#1b9371', recipe_list_style: 'grid', dark_mode: 'off' };

const recipe = async (page: Page) => {
  await page.goto(`/?post_type=cp_recipe&p=${recipeId}`, { waitUntil: 'networkidle' });
  await expect(page.locator('.cooked-recipe-ingredients').first()).toBeVisible();
};

const PAGES: Record<string, { layout?: ThemePreview['layout']; scope?: string; open: (page: Page) => Promise<void> }> = {
  'classic recipe': { layout: 'classic', open: recipe },
  'modern recipe': { layout: 'modern', open: recipe },
  'cook mode': {
    layout: 'classic',
    scope: '.cooked-fsm',
    open: async (page) => {
      await recipe(page);
      await page.locator('.cooked-fsm-button').first().click();
      await expect(page.locator('.cooked-fsm.cooked-active')).toContainText(FULL_RECIPE.directionHeading);
    },
  },
  'browse with filters': {
    open: async (page) => {
      await page.goto(`/?page_id=${browseId}`, { waitUntil: 'networkidle' });
      await expect(page.locator('.cooked-recipe-card').first()).toBeVisible();
      await page.locator('.cooked-browse-select').first().click();
      await expect(page.locator('.cooked-browse-select-block').first()).toBeVisible();
    },
  },
  'related recipes': {
    open: async (page) => {
      await page.goto(`/?page_id=${relatedId}`, { waitUntil: 'networkidle' });
      await expect(page.locator('[class*="cooked-related-recipes"]').first()).toBeVisible();
    },
  },
};

let themes: string[] = [];
let recipeId = '';
let browseId = '';
let relatedId = '';
let categoryId = '';

const addPage = (title: string, content: string) =>
  wpCliArgs(['post', 'create', '--post_type=page', '--post_status=publish', `--post_title=${title}`, `--post_content=${content}`, '--porcelain']);

test.use({ storageState: { cookies: [], origins: [] } });

test.beforeAll(() => {
  installThemePreview();
  themes = installedThemes();
  recipeId = fullRecipeId();
  // The seed recipes are the oldest ones.
  browseId = addPage('E2E Theme Browse', '[cooked-browse order="asc" orderby="date" show="6"]');
  relatedId = addPage('E2E Theme Related', `[cooked-related-recipes id="${recipeId}"]`);
  categoryId = wpCliArgs(['term', 'create', 'cp_recipe_category', 'E2E Theme & Title', '--slug=e2e-theme-title', '--porcelain']);
});

test.afterAll(() => {
  removeThemePreview();
  deletePost(browseId);
  deletePost(relatedId);
  wpCliArgs(['term', 'delete', 'cp_recipe_category', categoryId]);
});

function skipMissing(preview: ThemePreview): void {
  test.skip(!themes.includes(String(preview.theme)), `${preview.theme} is not installed`);
}

test.describe('Readable text', () => {
  const modes: [string, Record<string, ThemePreview>, string][] = [
    ['dark theme', DARK_THEMES, 'off'],
    ['dark theme and Dark Mode', DARK_THEMES, 'enabled'],
    ['light theme', LIGHT_THEMES, 'off'],
  ];

  for (const [mode, list, darkMode] of modes) {
    for (const [name, preview] of Object.entries(list)) {
      for (const [view, { layout, scope, open }] of Object.entries(PAGES)) {
        test(`${mode}: ${name}, ${view}`, async ({ page, context, baseURL }) => {
          skipMissing(preview);
          await previewTheme(context, baseURL!, { ...preview, layout, withoutPro: true, settings: { ...DEFAULTS, dark_mode: darkMode } });
          await open(page);
          const found = await lowContrast(page, scope);
          await keepForComparison(page, found);
          expect(found).toEqual([]);
        });
      }
    }
  }
});

test.describe('Main Color', () => {
  const colors = {
    red: { main_color: '#ff0000', main_color_hover: '#cc0000' },
    yellow: { main_color: '#ffff00', main_color_hover: '#dddd00' },
    navy: { main_color: '#1a237e', main_color_hover: '#121858' },
  };
  const modes: [string, ThemePreview, string][] = [
    ['light', LIGHT_THEMES['Twenty Twenty-Five'], 'off'],
    ['dark', DARK_THEMES['Twenty Twenty-Five Evening'], 'enabled'],
  ];
  // The default accents, in every form the stylesheets have them.
  const greens = [
    'rgb(0, 192, 134)', 'rgb(0, 224, 169)', 'rgb(0, 122, 85)', 'rgb(0, 102, 74)', 'rgb(0, 85, 62)',
    'rgb(232, 247, 241)', 'rgb(18, 134, 102)', 'rgb(22, 118, 90)', 'rgb(22, 167, 128)',
  ];
  const greenParts = (page: Page) => page.evaluate((list) => {
    const properties = ['color', 'background-color', 'border-top-color', 'outline-color', 'accent-color', 'box-shadow'];
    return Array.from(document.querySelectorAll('[class*="cooked-"]:not(html, body), [class*="cooked-"]:not(html, body) *')).flatMap((element) => {
      const style = getComputedStyle(element);
      return properties.filter((property) => list.some((green) => style.getPropertyValue(property).includes(green)))
        .map((property) => `${element.className} ${property}`);
    });
  }, greens);

  for (const [color, settings] of Object.entries(colors)) {
    for (const [mode, preview, darkMode] of modes) {
      test(`${color}, ${mode}`, async ({ page, context, baseURL }) => {
        skipMissing(preview);
        await previewTheme(context, baseURL!, { ...preview, layout: 'classic', withoutPro: true, settings: { ...DEFAULTS, ...settings, dark_mode: darkMode } });

        await recipe(page);
        expect(await lowContrast(page)).toEqual([]);
        expect(await greenParts(page)).toEqual([]);

        await PAGES['browse with filters'].open(page);
        await page.locator('.cooked-filter-option input[value="e2e-bread"]').first().check();
        await expect(page.locator('.cooked-filter-chip')).toHaveCount(1);
        expect(await greenParts(page)).toEqual([]);
        const found = await lowContrast(page);
        await keepForComparison(page, found);
        expect(found).toEqual([]);

        await page.keyboard.press('Escape');
        await page.locator('.cooked-recipe-card').first().hover();
        expect(await lowContrast(page)).toEqual([]);
        expect(await greenParts(page)).toEqual([]);
      });
    }
  }
});

test.describe('Dark Mode Auto', () => {
  const preview: ThemePreview = { theme: 'twentytwentyone', mods: { respect_user_color_preference: true } };
  const cardBackground = (page: Page) => page.locator('.cooked-recipe-card').first().evaluate((card) => getComputedStyle(card).backgroundColor);

  test('follows the selector from the filter', async ({ page, context, baseURL }) => {
    skipMissing(preview);
    await previewTheme(context, baseURL!, { ...preview, darkScope: '.is-dark-theme', withoutPro: true, settings: { ...DEFAULTS, dark_mode: 'auto' } });
    await PAGES['browse with filters'].open(page);
    await expect(page.locator('html')).not.toHaveClass(/is-dark-theme/);
    expect(await cardBackground(page)).toBe('rgb(255, 255, 255)');
    expect(await lowContrast(page)).toEqual([]);

    await page.keyboard.press('Escape');
    await page.locator('#dark-mode-toggler').click();
    await expect(page.locator('html')).toHaveClass(/is-dark-theme/);
    await expect.poll(() => cardBackground(page)).toBe('rgba(255, 255, 255, 0.06)');
    await PAGES['browse with filters'].open(page);
    const found = await lowContrast(page);
    await keepForComparison(page, found);
    expect(found).toEqual([]);
  });

  test('uses the stylesheet file without the filter', async ({ page, context, baseURL }) => {
    skipMissing(preview);
    await previewTheme(context, baseURL!, { ...preview, withoutPro: true, settings: { ...DEFAULTS, dark_mode: 'auto' } });
    await page.goto(`/?page_id=${browseId}`);
    await expect(page.locator('link#cooked-colors-css')).toHaveCount(1);
    await page.locator('html').evaluate((html) => html.setAttribute('data-theme', 'dark'));
    await expect.poll(() => cardBackground(page)).toBe('rgba(255, 255, 255, 0.06)');
  });
});

test.describe('Text sizes', () => {
  // The base text size a theme sets, and the sizes Cooked shows with a normal one.
  const cases: [string, ThemePreview, number][] = [
    ['Twenty Twenty', { theme: 'twentytwenty', mods: {} }, 16],
    ['Twenty Nineteen', { theme: 'twentynineteen', mods: {} }, 22],
    ['Twenty Twenty-Five', { theme: 'twentytwentyfive', mods: {} }, 16],
  ];

  for (const [name, preview, unit] of cases) {
    test(name, async ({ page, context, baseURL }) => {
      skipMissing(preview);
      await previewTheme(context, baseURL!, { ...preview, layout: 'classic', withoutPro: true, settings: DEFAULTS });
      await recipe(page);
      const sizes = await page.evaluate(() => {
        const size = (selector: string) => parseFloat(getComputedStyle(document.querySelector(selector)!).fontSize);
        return {
          base: parseFloat(getComputedStyle(document.documentElement).fontSize),
          button: size('span.cooked-print > a, span.cooked-print > button'),
          label: size('.cooked-recipe-info strong.cooked-meta-title'),
          heading: size('.cooked-recipe-ingredients .cooked-heading, .cooked-recipe-directions .cooked-heading'),
        };
      });
      await keepForComparison(page, sizes);
      expect(sizes.button).toBeCloseTo(0.875 * unit, 0);
      expect(sizes.label).toBeCloseTo(0.75 * unit, 0);
      expect(sizes.heading).toBeCloseTo(1.25 * unit, 0);
    });
  }
});

test.describe('Page title', () => {
  for (const name of ['Basil', 'Twenty Twenty-Five']) {
    test(name, async ({ page, context, baseURL }) => {
      const preview = LIGHT_THEMES[name];
      skipMissing(preview);
      const settings = { ...DEFAULTS, advanced: [], browse_page: browseId };
      await previewTheme(context, baseURL!, { ...preview, withoutPro: true, settings });
      const title = page.locator('head > title');

      for (const url of [`/?page_id=${browseId}&cp_recipe_category=e2e-theme-title`, '/?cp_recipe_category=e2e-theme-title']) {
        await page.goto(url);
        await expect(title).toHaveCount(1);
        await expect(page).toHaveTitle(/^E2E Theme & Title \S/);
        await expect(page.locator('meta[property="og:title"]')).toHaveAttribute('content', 'E2E Theme & Title');
      }

      await page.goto(`/?page_id=${browseId}`);
      await expect(title).toHaveCount(1);
      await expect(page).toHaveTitle(/^E2E Theme Browse \S/);
    });
  }
});
