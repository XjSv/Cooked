import { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { showShortcodes, TEMPLATE_LAYOUT } from '../../utils/layout-editor';
import { ADMIN_USER } from '../../utils/users';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

// Cooked's admin screens (the admin frame: Settings, Templates, Import, What's New, Upgrade to Pro),
// every section, and the modals and dropdowns they open, in light and dark mode. WordPress's
// own admin menu is excluded (the shared helper already excludes the admin bar).

async function openScreen(page: Page, slug: string, hash = '') {
  await page.goto(`/wp-admin/admin.php?page=${slug}&t=${Date.now()}${hash ? '#' + hash : ''}`, { waitUntil: 'networkidle' });
  await page.locator('.cooked-admin-ready').waitFor();
}

async function sectionSlugs(page: Page): Promise<string[]> {
  return page.locator('.cooked-admin-section').evaluateAll(() =>
    // The section menu has no slugs in the DOM; read them from the localized config.
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    ((window as any).cooked_admin_app_js_vars.screens[new URL(location.href).searchParams.get('page') || ''].sections as { slug: string }[]).map((s) => s.slug)
  );
}

function proActive(): boolean {
  try {
    wpCliArgs(['plugin', 'is-active', 'cooked-pro']);
    return true;
  } catch {
    return false;
  }
}

for (const theme of ['light', 'dark'] as const) {
  test.describe(`Admin screens accessibility (${theme})`, () => {
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(() => {
      if (theme === 'dark') {
        wpCliArgs(['user', 'meta', 'update', ADMIN_USER.user, 'cooked_admin_dark_mode', 'enabled']);
      }
    });

    test.afterAll(() => {
      if (theme === 'dark') {
        wpCliArgs(['user', 'meta', 'delete', ADMIN_USER.user, 'cooked_admin_dark_mode']);
      }
    });

    for (const screen of ['cooked_settings', 'cooked_import']) {
      test(`${screen} - every section`, async ({ adminContext }) => {
        const page = await adminContext.newPage();
        await openScreen(page, screen);
        for (const slug of await sectionSlugs(page)) {
          await test.step(slug, async () => {
            await openScreen(page, screen, slug);
            await expectAccessible(page, { exclude: ['#adminmenumain'] });
          });
        }
      });
    }

    for (const view of ['', '&template=classic', '&add=1']) {
      test(`cooked_templates${view}`, async ({ adminContext }) => {
        const page = await adminContext.newPage();
        await openScreen(page, `cooked_templates${view}`);
        if (view) {
          await page.locator('.cooked-layout-toggle').first().click();
          await page.locator('.cooked-layout-add').click();
        }
        // The editor's toolbar is WordPress's own.
        await expectAccessible(page, { exclude: ['#adminmenumain', '.wp-editor-wrap'] });
        if (view) {
          await showShortcodes(page, TEMPLATE_LAYOUT);
          await expectAccessible(page, { exclude: ['#adminmenumain', '.mce-toolbar-grp'] });
        }
      });
    }

    test('deleting a template, and the notice after a switch', async ({ adminContext }) => {
      expect(wpCliArgs(['eval', "echo wp_json_encode( get_option( 'cooked_template_switch' ) );"]), 'This site has a switch that this test would replace').toBe('false');
      const template = wpCliArgs(['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', '--post_title=E2E A11y', '--post_name=e2e-a11y', '--post_content=[cooked-image]', '--porcelain']);
      const unused = wpCliArgs(['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', '--post_title=E2E Unused', '--porcelain']);
      const recipe = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=draft', '--post_title=E2E A11y Template', '--porcelain']);
      wpCliArgs(['post', 'meta', 'update', recipe, '_cooked_template', 'e2e-a11y']);
      wpCliArgs(['eval', "add_option( 'cooked_template_switch', [ 'to' => 'e2e-a11y', 'site' => 'classic', 'count' => 1, 'recipes' => [] ] );"]);
      try {
        const page = await adminContext.newPage();
        await openScreen(page, 'cooked_templates&template=e2e-a11y');
        await page.locator('.cooked-templates summary', { hasText: 'Delete' }).click();
        await page.locator('.cooked-templates-more .ts-control').waitFor();
        await expectAccessible(page, { exclude: ['#adminmenumain', '.wp-editor-wrap'] });

        await openScreen(page, 'cooked_templates');
        await page.locator('.cooked-templates-switched').waitFor();
        await page.locator('.cooked-templates-unused summary').click();
        await expectAccessible(page, { exclude: ['#adminmenumain'] });
      } finally {
        wpCliArgs(['eval', "delete_option( 'cooked_template_switch' );"]);
        deletePost(recipe);
        deletePost(template);
        deletePost(unused);
      }
    });

    test('template preview and switch dialog', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await openScreen(page, 'cooked_templates');
      await page.locator('.cooked-template-preview').first().click();
      await page.frameLocator('iframe.cooked-compare-new').locator('.cooked-recipe-info, .cooked-recipe-ingredients').first().waitFor();
      // The recipe pages in the frames belong to the theme.
      await expectAccessible(page, { include: ['#cooked-template-switch'], exclude: ['iframe'] });
    });

    for (const screen of ['cooked_welcome', 'cooked_pro']) {
      test(`${screen}`, async ({ adminContext }) => {
        // Upgrade to Pro is not registered while Cooked Pro is active.
        test.skip(screen === 'cooked_pro' && proActive(), 'Cooked Pro is active');
        const page = await adminContext.newPage();
        await openScreen(page, screen);
        await expectAccessible(page, { exclude: ['#adminmenumain'] });
      });
    }

    test('changelog modal', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await openScreen(page, 'cooked_welcome');
      await page.locator('.cooked-full-changelog-button').click();
      await page.locator('.cooked-changelog-full').waitFor();
      await expectAccessible(page, { include: ['.cooked-modal'] });
    });

    test('CSV preview modal', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await openScreen(page, 'cooked_import', 'csv_import');
      await page.locator('.cooked-csv-sample').first().click();
      await page.locator('.cooked-csv-preview table').waitFor();
      await expectAccessible(page, { include: ['.cooked-modal'] });
    });

    test('settings search with suggestions open', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await openScreen(page, 'cooked_welcome');
      await page.locator('.cooked-admin-search-input').fill('main color');
      await page.locator('.cooked-admin-search-result').first().waitFor();
      await page.keyboard.press('ArrowDown');
      await expectAccessible(page, { exclude: ['#adminmenumain'] });
    });

    test('settings select dropdown (Tom Select)', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await openScreen(page, 'cooked_settings', 'recipe_settings');
      await page.locator('select[name="cooked_settings[carb_format]"] + .ts-wrapper .ts-control').click();
      await page.locator('select[name="cooked_settings[carb_format]"] + .ts-wrapper .ts-dropdown').waitFor();
      await expectAccessible(page, { exclude: ['#adminmenumain'] });
    });
  });
}
