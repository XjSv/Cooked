import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { wpCliArgs } from '../../utils/wp-cli';

// The Cooked Classic migration and the WP Delicious import run in batches of 10. When a batch
// fails, the screen says how far it got and offers the button again.

const CLASSIC_TITLE = 'E2E Classic Recipe';
const DELICIOUS_TITLE = 'E2E Delicious Recipe';
const IMPORTED_OPTION = 'cooked_delicious_recipes_imported';

function evalPhp(code: string): string {
  return wpCliArgs(['eval', code]).trim();
}

function removeTestData(): void {
  evalPhp(`
    global $wpdb;
    $ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE '${CLASSIC_TITLE}%' OR post_title LIKE '${DELICIOUS_TITLE}%'" );
    foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
    delete_transient( 'cooked_classic_recipes' );
  `);
}

function failBatches(page: Page, action: string, shouldFail: (request: number) => boolean) {
  let requests = 0;
  return page.route('**/admin-ajax.php', (route) => {
    if (!(route.request().postData() || '').includes(`action=${action}&`)) {
      return route.fallback();
    }
    requests += 1;
    return shouldFail(requests) ? route.fulfill({ status: 500, body: 'error' }) : route.fallback();
  });
}

test.describe('Migration and import failures', () => {
  let importedBefore = '';

  test.beforeAll(() => {
    removeTestData();
    importedBefore = evalPhp(`echo get_option( '${IMPORTED_OPTION}' ) ? '1' : '';`);
  });

  test.afterAll(() => {
    removeTestData();
    if (!importedBefore) {
      evalPhp(`delete_option( '${IMPORTED_OPTION}' );`);
    }
  });

  test('a migration that fails midway can be run again and completes', async ({ adminContext }) => {
    const pending = evalPhp(`
      for ( $i = 1; $i <= 12; $i++ ) {
        wp_insert_post( [ 'post_type' => 'cp_recipe', 'post_status' => 'publish', 'post_title' => "${CLASSIC_TITLE} $i" ] );
      }
      delete_transient( 'cooked_classic_recipes' );
      echo count( Cooked_Migration::pending_classic_recipes() );
    `);
    test.skip(pending !== '12', 'the site has Cooked Classic recipes of its own');

    const page = await adminContext.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.goto('/wp-admin/admin.php?page=cooked_settings#migration', { waitUntil: 'networkidle' });
    const button = page.locator('#cooked-migration-button');
    const errors = page.locator('#cooked-migration-errors');

    await failBatches(page, 'cooked_migrate_recipes', (request) => request === 2);
    await button.click();
    await expect(errors).toContainText('stopped after 10 of 12 recipes');
    await expect(button).toBeEnabled();

    await button.click();
    await expect(page.locator('#cooked-migration-completed')).toBeVisible();
    await expect(errors).toBeHidden();
    expect(evalPhp(`echo get_transient( 'cooked_classic_recipes' );`)).toBe('complete');
  });

  test('an import that fails warns about duplicates, then completes', async ({ adminContext }) => {
    const found = evalPhp(`
      $id = wp_insert_post( [ 'post_type' => 'recipe', 'post_status' => 'publish', 'post_title' => '${DELICIOUS_TITLE}' ] );
      update_post_meta( $id, 'delicious_recipes_metadata', [ 'recipeDescription' => 'Test' ] );
      echo count( Cooked_Delicious_Recipes::get_recipes() );
    `);
    test.skip(found !== '1', 'the site has WP Delicious recipes of its own');

    const page = await adminContext.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.goto('/wp-admin/admin.php?page=cooked_import', { waitUntil: 'networkidle' });
    const button = page.locator('#cooked-import-button');

    await failBatches(page, 'cooked_import_recipes', (request) => request === 1);
    await button.click();
    await expect(page.locator('#cooked-import-errors')).toContainText('stopped after 0 of 1 recipes');
    await expect(page.locator('#cooked-import-errors')).toContainText('duplicates');
    await expect(button).toBeEnabled();

    await button.click();
    await expect(page.locator('#cooked-import-completed')).toBeVisible();
    expect(evalPhp(`echo get_option( '${IMPORTED_OPTION}' ) ? '1' : '';`)).toBe('1');
  });
});
