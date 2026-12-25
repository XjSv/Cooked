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
  blocks: {
    open: async (page) => {
      await page.goto(`/?page_id=${blocksId}`, { waitUntil: 'networkidle' });
      await expect(page.locator('.cooked-roundup-note')).toBeVisible();
      await expect(page.locator('.cooked-recipe-part').first()).toBeVisible();
    },
  },
};

let themes: string[] = [];
let blocksId = '';
let recipeId = '';
let browseId = '';
let relatedId = '';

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
  blocksId = addPage(
    'E2E Theme Blocks',
    [
      `recipe-buttons {"id":${recipeId}}`,
      `roundup {"items":[{"id":${recipeId},"note":"Our favorite."}]}`,
      ...['details', 'ingredients', 'directions', 'nutrition', 'notes'].map((part) => `recipe-${part} {"id":${recipeId}}`),
    ]
      .map((block) => `<!-- wp:cooked/${block} /-->`)
      .join('\n\n')
  );
});

test.afterAll(() => {
  removeThemePreview();
  deletePost(browseId);
  deletePost(relatedId);
  deletePost(blocksId);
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
        if ('enabled' === darkMode) {
          const print = page.locator('span.cooked-print > a, span.cooked-print > button').first();
          await print.focus();
          await expect(print).toHaveCSS('outline-style', 'solid');
          await expect(print).not.toHaveCSS('outline-color', 'rgb(26, 35, 126)');
        }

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

test.describe('Text sizes and spacing', () => {
  // The base text size Cooked uses: the theme's, but at least 16px. Basil's is the owner's choice.
  const cases: [string, ThemePreview, number][] = [
    ['Twenty Twenty', { theme: 'twentytwenty', mods: {} }, 16],
    ['Twenty Nineteen', { theme: 'twentynineteen', mods: {} }, 22],
    ['Twenty Twenty-Five', { theme: 'twentytwentyfive', mods: {} }, 16],
    ['Basil', { theme: 'basil', options: { basil_default_text_size: '16px' } }, 16],
    ['Basil with a small Base Text Size', { theme: 'basil', options: { basil_default_text_size: '12px' } }, 12],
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
          gap: parseFloat(getComputedStyle(document.querySelector('.cooked-recipe-info')!).columnGap),
        };
      });
      await keepForComparison(page, sizes);
      expect(sizes.button).toBeCloseTo(0.875 * unit, 0);
      expect(sizes.label).toBeCloseTo(0.75 * unit, 0);
      expect(sizes.gap).toBeCloseTo(1.5 * unit, 0);
      // Basil has its own heading size.
      if (preview.theme !== 'basil') {
        expect(sizes.heading).toBeCloseTo(1.25 * unit, 0);
      }
    });
  }
});

test.describe('Theme styles that must not leak in', () => {
  const style = (page: Page, selector: string) => page.locator(selector).first().evaluate((element) => {
    const { backgroundColor, color, padding } = getComputedStyle(element);
    return { backgroundColor, color, padding };
  });

  test('Twenty Twenty, space around every section', async ({ page, context, baseURL }) => {
    const preview = LIGHT_THEMES['Twenty Twenty'];
    skipMissing(preview);
    await previewTheme(context, baseURL!, { ...preview, layout: 'classic', withoutPro: true, settings: DEFAULTS });
    await recipe(page);
    expect((await style(page, 'section.cooked-left')).padding).toBe('0px');
    expect((await style(page, 'section.cooked-right')).padding).toBe('0px');
    await PAGES['browse with filters'].open(page);
    expect((await style(page, 'section.cooked-recipe-loader')).padding).toBe('0px');
  });

  for (const width of [1280, 600]) {
    test(`Twenty Twenty, info bar in line with the text, ${width}px`, async ({ page, context, baseURL }) => {
      const preview = LIGHT_THEMES['Twenty Twenty'];
      skipMissing(preview);
      await page.setViewportSize({ width, height: 900 });
      await previewTheme(context, baseURL!, { ...preview, layout: 'classic', withoutPro: true, settings: DEFAULTS });
      await recipe(page);
      const edges = (selector: string) => page.locator(selector).evaluateAll((elements) => elements.map((element) => {
        const { left, right } = element.getBoundingClientRect();
        return [left, right];
      }));
      const [text] = await edges('.cooked-recipe-ingredients');
      const bars = await edges('.cooked-recipe-info');
      expect(bars.length).toBeGreaterThan(0);
      expect(bars).toEqual(bars.map(() => text));
    });
  }

  for (const [mode, darkMode, background] of [['light', 'off', 'd1e4dd'], ['dark', 'enabled', '28303d']]) {
    test(`Twenty Twenty-One, colors of every button, ${mode}`, async ({ page, context, baseURL }) => {
      const preview = { theme: 'twentytwentyone', mods: { background_color: background } };
      skipMissing(preview);
      await previewTheme(context, baseURL!, { ...preview, layout: 'classic', withoutPro: true, settings: { ...DEFAULTS, dark_mode: darkMode } });

      await recipe(page);
      const arrow = { backgroundColor: 'rgba(255, 255, 255, 0.92)', color: 'rgb(30, 30, 30)', padding: '0px' };
      expect(await style(page, '.cooked-gallery-prev')).toEqual(arrow);
      expect(await style(page, '.cooked-gallery-next')).toEqual(arrow);

      await page.goto(`/?page_id=${browseId}`);
      expect((await style(page, '.cooked-browse-search-button')).backgroundColor).toBe('rgb(18, 134, 102)');
      expect((await style(page, '.cooked-browse-select')).backgroundColor).toBe('off' === darkMode ? 'rgb(255, 255, 255)' : 'rgba(255, 255, 255, 0.075)');
      const found = await lowContrast(page);
      await keepForComparison(page, found);
      expect(found).toEqual([]);
    });
  }
});

test.describe('Gallery buttons keep their own background', () => {
  let galleryId = '';

  test.beforeAll(() => {
    const { gallery } = JSON.parse(wpCliArgs(['post', 'meta', 'get', recipeId, '_recipe_settings', '--format=json']));
    galleryId = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Theme Gallery', '--porcelain']);
    wpCliArgs(['post', 'meta', 'update', galleryId, '_cooked_template', 'custom']);
    wpCliArgs(['post', 'meta', 'update', galleryId, '_recipe_settings', JSON.stringify({
      content: '[cooked-gallery nav="dots"][cooked-gallery nav="thumbs"]',
      gallery: { ...gallery, style: '', video_url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' },
    }), '--format=json']);
  });

  test.afterAll(() => deletePost(galleryId));

  // Basil's own button color from the Customizer is left out: it is meant for every button.
  const { Basil: _basil, ...otherThemes } = LIGHT_THEMES;
  const galleryThemes: Record<string, ThemePreview> = {
    ...otherThemes,
    'Twenty Seventeen': { theme: 'twentyseventeen', mods: {} },
    'Twenty Seventeen dark': DARK_THEMES['Twenty Seventeen dark'],
    'Twenty Twenty-One dark': { theme: 'twentytwentyone', mods: { background_color: '28303d' } },
  };
  const faded = 'color-mix(in srgb, currentColor 25%, transparent)';
  // At rest and focused, then under the mouse.
  const buttons: Record<string, [string, string]> = {
    '.cooked-gallery-prev': ['rgba(255, 255, 255, 0.92)', 'rgb(255, 255, 255)'],
    '.cooked-gallery-play': ['rgb(34, 34, 34)', 'rgb(34, 34, 34)'],
    // The dots follow the theme's text color.
    '.cooked-gallery-nav-dots .cooked-gallery-active': ['currentColor', 'currentColor'],
    '.cooked-gallery-nav-dots .cooked-gallery-nav-item:not(.cooked-gallery-active)': [faded, faded],
    '.cooked-gallery-nav-thumbs .cooked-gallery-nav-item:has(img)': ['rgba(0, 0, 0, 0)', 'rgba(0, 0, 0, 0)'],
    '.cooked-gallery-nav-thumbs .cooked-gallery-nav-item:not(:has(img))': ['rgb(51, 51, 51)', 'rgb(51, 51, 51)'],
  };

  for (const [name, preview] of Object.entries(galleryThemes)) {
    test(name, async ({ page, context, baseURL }) => {
      skipMissing(preview);
      await previewTheme(context, baseURL!, { ...preview, withoutPro: true, settings: DEFAULTS });
      await page.goto(`/?post_type=cp_recipe&p=${galleryId}`);
      await page.addStyleTag({ content: '* { transition: none !important; }' });

      const found: Record<string, string[]> = {};
      const expected: Record<string, string[]> = {};
      for (const [selector, [background, hovered]] of Object.entries(buttons)) {
        const button = page.locator(selector).first();
        const color = () => button.evaluate((element) => getComputedStyle(element).backgroundColor);
        await page.mouse.move(0, 0);
        const rest = await color();
        await button.focus();
        const focus = await color();
        await button.blur();
        await button.hover();
        found[selector] = [rest, focus, await color()];
        expected[selector] = await page.locator('.cooked-gallery').first().evaluate((gallery, colors) => colors.map((value) => {
          const sample = gallery.appendChild(document.createElement('span'));
          sample.style.backgroundColor = value;
          const computed = getComputedStyle(sample).backgroundColor;
          sample.remove();
          return computed;
        }), [background, background, hovered]);
      }
      await keepForComparison(page, found);
      expect(found).toEqual(expected);
    });
  }
});

test.describe('Print view', () => {
  const themesToPrint: Record<string, ThemePreview> = {
    ...DARK_THEMES,
    'Twenty Twenty-One dark': { theme: 'twentytwentyone', mods: { background_color: '28303d' } },
    Basil: LIGHT_THEMES.Basil,
  };

  for (const [name, preview] of Object.entries(themesToPrint)) {
    test(name, async ({ page, context, baseURL }) => {
      skipMissing(preview);
      await previewTheme(context, baseURL!, { ...preview, layout: 'classic', settings: { ...DEFAULTS, dark_mode: 'enabled' } });
      await page.goto(`/?post_type=cp_recipe&p=${recipeId}&print=1`, { waitUntil: 'networkidle' });
      await expect(page.locator('#cooked-print-css')).toHaveCount(1);
      await expect(page.locator('#cooked-essentials-css, #cooked-styling-css, #cooked-pro-style-css')).toHaveCount(0);
      await expect(page.locator('script[type="application/ld+json"]', { hasText: '"Recipe"' })).toHaveCount(0);
      await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
      await expect(page.locator('#printTitle')).toHaveCSS('color', 'rgb(0, 0, 0)');
      for (const option of await page.locator('#cooked-print-options input').all()) {
        await expect(option).not.toHaveCSS('border-top-color', 'rgb(255, 255, 255)');
        await option.check();
      }
      const found = await lowContrast(page);
      await keepForComparison(page, found);
      expect(found).toEqual([]);
    });
  }
});

test('The sort menu of a search box outside the page content', async ({ page, context, baseURL }) => {
  // Cooked can't see a search box in a synced pattern, a widget or a page builder in advance.
  const patternId = wpCliArgs(['post', 'create', '--post_type=wp_block', '--post_status=publish', '--post_title=E2E Theme Pattern', '--post_content=[cooked-search]', '--porcelain']);
  const pageId = addPage('E2E Theme Pattern', `<!-- wp:block {"ref":${patternId}} /-->`);

  try {
    for (const preview of [LIGHT_THEMES['Twenty Twenty-Five'], LIGHT_THEMES['Twenty Twenty-One']]) {
      if (themes.includes(String(preview.theme))) {
        await previewTheme(context, baseURL!, { ...preview, withoutPro: true, settings: DEFAULTS });
        await page.goto(`/?page_id=${pageId}`);
        await expect(page.locator('.cooked-recipe-search .cooked-sortby-wrap .ts-control')).toBeVisible();
        await expect(page.locator('link#cooked-tom-select-css')).toHaveCount(1);
      }
    }
  } finally {
    deletePost(pageId);
    deletePost(patternId);
  }
});

test.describe('Page title', () => {
  let categoryId = '';

  test.beforeAll(() => {
    categoryId = wpCliArgs(['term', 'create', 'cp_recipe_category', 'E2E Theme & Title', '--slug=e2e-theme-title', '--porcelain']);
  });

  test.afterAll(() => {
    wpCliArgs(['term', 'delete', 'cp_recipe_category', categoryId]);
  });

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
