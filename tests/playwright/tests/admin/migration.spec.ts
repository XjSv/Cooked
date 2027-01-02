import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { wpCliArgs } from '../../utils/wp-cli';

// The Cooked Classic migration and the imports run in batches of 10. When a batch
// fails, the screen says how far it got and offers the button again.

const CLASSIC_TITLE = 'E2E Classic Recipe';
const DELICIOUS_TITLE = 'E2E Delicious Recipe';
const RECIPE_MAKER_TITLE = 'E2E Recipe Maker Recipe';
const IMPORTED_OPTIONS = ['cooked_delicious_recipes_imported', 'cooked_wp_recipe_maker_imported'];

function evalPhp(code: string): string {
  return wpCliArgs(['eval', code]).trim();
}

function removeTestData(): void {
  evalPhp(`
    global $wpdb;
    $ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE '${CLASSIC_TITLE}%' OR post_title LIKE '${DELICIOUS_TITLE}%' OR post_title LIKE '${RECIPE_MAKER_TITLE}%'" );
    foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
    delete_transient( 'cooked_classic_recipes' );
  `);
}

function importedTitles(): string {
  return evalPhp(`
    global $wpdb;
    echo implode( ',', $wpdb->get_col( "SELECT post_title FROM {$wpdb->posts} WHERE post_type = 'cp_recipe' AND post_title IN ( '${DELICIOUS_TITLE}', '${RECIPE_MAKER_TITLE}' ) ORDER BY post_title" ) );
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
  let optionsBefore: string[] = [];

  test.beforeAll(() => {
    removeTestData();
    optionsBefore = IMPORTED_OPTIONS.filter((option) => evalPhp(`echo get_option( '${option}' ) ? '1' : '';`) === '1');
  });

  test.afterAll(() => {
    removeTestData();
    for (const option of IMPORTED_OPTIONS.filter((name) => !optionsBefore.includes(name))) {
      evalPhp(`delete_option( '${option}' );`);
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
    const errors = page.locator('.migrate_button .cooked-batch-errors');

    await failBatches(page, 'cooked_migrate_recipes', (request) => request === 2);
    await button.click();
    await expect(errors).toContainText('stopped after 10 of 12 recipes');
    await expect(button).toBeEnabled();

    await button.click();
    await expect(page.locator('#cooked-migration-completed')).toBeVisible();
    await expect(errors).toBeHidden();
    expect(evalPhp(`echo get_transient( 'cooked_classic_recipes' );`)).toBe('complete');
  });

  test('a migration run again starts its time estimate afresh', async ({ adminContext }) => {
    const pending = evalPhp(`
      for ( $i = 1; $i <= 2; $i++ ) {
        wp_insert_post( [ 'post_type' => 'cp_recipe', 'post_status' => 'publish', 'post_title' => "${CLASSIC_TITLE} ETA $i" ] );
      }
      delete_transient( 'cooked_classic_recipes' );
      echo count( Cooked_Migration::pending_classic_recipes() );
    `);
    test.skip(pending !== '2', 'the site has Cooked Classic recipes of its own');

    // Both requests are answered here, so nothing is migrated.
    const ids = Array.from({ length: 200 }, (_, index) => index + 1);
    const sent: number[] = [];
    let batches = 0;
    let failAfter = 10;
    const page = await adminContext.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.route('**/admin-ajax.php', (route) => {
      const data = new URLSearchParams(route.request().postData() || '');
      if (data.get('action') === 'cooked_get_migrate_ids') {
        batches = 0;
        return route.fulfill({ contentType: 'application/json', body: JSON.stringify(ids) });
      }
      if (data.get('action') === 'cooked_migrate_recipes') {
        batches += 1;
        if (batches > failAfter) {
          return route.fulfill({ status: 500, body: 'error' });
        }
        sent.push((JSON.parse(data.get('recipe_ids') || '[]') as number[]).length);
        return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ failed: 0, remaining: [] }) });
      }
      return route.fallback();
    });
    await page.goto('/wp-admin/admin.php?page=cooked_settings#migration', { waitUntil: 'networkidle' });
    const button = page.locator('#cooked-migration-button');
    const errors = page.locator('.migrate_button .cooked-batch-errors');
    const progressText = page.locator('.migrate_button .cooked-progress-text');

    await button.click();
    await expect(errors).toContainText('stopped after 100 of 200 recipes');

    failAfter = 1;
    await button.click();
    await expect(errors).toContainText('stopped after 10 of 200 recipes');
    expect(await progressText.textContent()).toBe('10 / 200');
    expect(sent).toEqual(Array(11).fill(10));
  });

  test('an answer that is not a batch result stops the migration', async ({ adminContext }) => {
    const pending = evalPhp(`
      wp_insert_post( [ 'post_type' => 'cp_recipe', 'post_status' => 'publish', 'post_title' => "${CLASSIC_TITLE} Zero" ] );
      delete_transient( 'cooked_classic_recipes' );
      echo count( Cooked_Migration::pending_classic_recipes() ) > 0 ? 'yes' : 'no';
    `);
    expect(pending).toBe('yes');

    // Both requests are answered here, so nothing is migrated.
    let list = '0';
    const page = await adminContext.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.route('**/admin-ajax.php', (route) => {
      const action = new URLSearchParams(route.request().postData() || '').get('action');
      if (action === 'cooked_get_migrate_ids') {
        return route.fulfill({ body: list });
      }
      return action === 'cooked_migrate_recipes' ? route.fulfill({ body: '0' }) : route.fallback();
    });
    await page.goto('/wp-admin/admin.php?page=cooked_settings#migration', { waitUntil: 'networkidle' });
    const button = page.locator('#cooked-migration-button');
    const errors = page.locator('.migrate_button .cooked-batch-errors');

    await button.click();
    await expect(errors).toContainText('list of recipes could not be loaded');
    await expect(button).toBeEnabled();

    list = '[1,2]';
    await button.click();
    await expect(errors).toContainText('stopped after 0 of 2 recipes');
    await expect(button).toBeEnabled();
  });

  test('with two importers, each button runs its own import', async ({ adminContext }) => {
    const found = evalPhp(`
      $id = wp_insert_post( [ 'post_type' => 'recipe', 'post_status' => 'publish', 'post_title' => '${DELICIOUS_TITLE}' ] );
      update_post_meta( $id, 'delicious_recipes_metadata', [ 'recipeDescription' => 'Test' ] );
      $id = wp_insert_post( [ 'post_type' => 'wprm_recipe', 'post_status' => 'publish', 'post_title' => '${RECIPE_MAKER_TITLE}' ] );
      update_post_meta( $id, 'wprm_type', 'food' );
      echo count( Cooked_Delicious_Recipes::get_recipes() ), '/', count( Cooked_Recipe_Maker_Recipes::get_recipes() );
    `);
    test.skip(found !== '1/1', 'the site has recipes to import of its own');

    const page = await adminContext.newPage();
    page.on('dialog', (dialog) => dialog.accept());
    await page.goto('/wp-admin/admin.php?page=cooked_import', { waitUntil: 'networkidle' });
    await page.locator('.cooked-admin-ready').waitFor();

    const importer = (slug: string) => page.locator(`#cooked-settings-tab-content-${slug}`);
    const delicious = importer('delicious_recipes_import');
    const recipeMaker = importer('wp_recipe_maker_import');

    await page.locator('.cooked-admin-section').filter({ hasText: 'WP Recipe Maker' }).click();
    await failBatches(page, 'cooked_import_recipes', (request) => request === 1);
    await recipeMaker.locator('.cooked-import-button').click();
    const errors = recipeMaker.locator('.cooked-batch-errors');
    await expect(errors).toContainText('stopped after 0 of 1 recipes');
    await expect(errors).toContainText('duplicates');

    await recipeMaker.locator('.cooked-import-button').click();
    await expect(recipeMaker.locator('.cooked-import-completed')).toBeVisible();
    await expect(errors).toBeHidden();
    expect(importedTitles()).toBe(RECIPE_MAKER_TITLE);

    await page.locator('.cooked-admin-section').filter({ hasText: 'WP Delicious' }).click();
    await expect(delicious.locator('.cooked-import-completed')).toBeHidden();
    await delicious.locator('.cooked-import-button').click();
    await expect(delicious.locator('.cooked-import-completed')).toBeVisible();
    expect(importedTitles()).toBe(`${DELICIOUS_TITLE},${RECIPE_MAKER_TITLE}`);
  });
});
