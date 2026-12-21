import { test, expect } from '../../utils/fixtures';
import { Page } from '@playwright/test';
import { deletePostsByTitle, deleteTerm, findTermIdByName, wpCliArgs } from '../../utils/wp-cli';
import path from 'path';

const SAMPLE_DATA_DIR = path.resolve(__dirname, '../../../../sample-data');

const SMALL_CSV_TITLES = ['Chocolate Chip Cookies'];
const MEDIUM_CSV_TITLES = ['Classic Beef Lasagna', 'Vegetarian Buddha Bowl', 'Chocolate Lava Cake'];
const LARGE_CSV_TITLES = [
  'Simple Scrambled Eggs', 'Classic Caesar Salad', 'Beef Stroganoff',
  'Banana Bread', 'Chicken Tikka Masala', 'Caprese Salad',
  'Beef and Broccoli Stir Fry', 'Apple Pie', 'Greek Salad', 'Chicken Noodle Soup'
];
const DOUBLE_IMPORT_TITLE = 'E2E Double Import Recipe';
const RANGE_TITLE = 'E2E Range <b>Recipe</b>';
const ALL_CSV_TITLES = [...SMALL_CSV_TITLES, ...MEDIUM_CSV_TITLES, ...LARGE_CSV_TITLES, DOUBLE_IMPORT_TITLE, 'E2E Range Recipe'];

const CSV_TERMS: Record<string, string[]> = {
  cp_recipe_category: ['Breakfast', 'Desserts', 'Main Dishes', 'Salads', 'Soups'],
  cp_recipe_cuisine: ['American', 'Asian', 'French', 'Indian', 'Italian', 'Mediterranean', 'Russian'],
  cp_recipe_cooking_method: ['baking', 'no-cook', 'roasting', 'stir-frying', 'stovetop'],
  cp_recipe_tags: [
    'apple', 'baking', 'banana', 'beef', 'bread', 'breakfast', 'broccoli', 'buddha bowl',
    'cake', 'caesar', 'caprese', 'cheese', 'chicken', 'chocolate', 'classic', 'comfort',
    'comfort food', 'cookies', 'curry', 'decadent', 'eggs', 'feta', 'fresh', 'greek',
    'healthy', 'indian', 'lasagna', 'mozzarella', 'noodles', 'olives', 'pasta', 'pie',
    'quinoa', 'quick', 'romaine', 'salad', 'simple', 'soup', 'spicy', 'stir fry',
    'stroganoff', 'tomato', 'vegetarian',
  ],
};

const allImportedTitles: string[] = [];

let preexistingTermIds = new Set<string>();

function termIdKey(taxonomy: string, id: number): string {
  return `${taxonomy}:${id}`;
}

function recordPreexistingCsvTermIds(): Set<string> {
  const preexisting = new Set<string>();
  for (const [taxonomy, names] of Object.entries(CSV_TERMS)) {
    for (const name of names) {
      const id = findTermIdByName(taxonomy, name);
      if (id) {
        preexisting.add(termIdKey(taxonomy, id));
      }
    }
  }
  return preexisting;
}

function deleteCreatedCsvTerms(preexisting: Set<string>): void {
  for (const [taxonomy, names] of Object.entries(CSV_TERMS)) {
    for (const name of names) {
      const id = findTermIdByName(taxonomy, name);
      if (id && !preexisting.has(termIdKey(taxonomy, id))) {
        deleteTerm(taxonomy, id);
      }
    }
  }
}

function deleteCsvRecipes(): void {
  for (const title of ALL_CSV_TITLES) {
    deletePostsByTitle(title);
  }
}

async function importCsvFile(adminPage: Page, csvFileName: string) {
  await adminPage.goto('/wp-admin/admin.php?page=cooked_import#csv_import', { waitUntil: 'networkidle' });
  await adminPage.locator('.cooked-admin-ready').waitFor();

  await expect(adminPage.locator('#cooked-csv-file')).toBeAttached({ timeout: 10000 });

  const csvPath = path.join(SAMPLE_DATA_DIR, csvFileName);
  await adminPage.setInputFiles('#cooked-csv-file', csvPath);

  adminPage.once('dialog', dialog => dialog.accept());
  await adminPage.click('#cooked-csv-import-button');

  await expect(adminPage.locator('#cooked-csv-import-completed')).toBeVisible({ timeout: 60000 });
  await expect(adminPage.locator('#cooked-csv-import-completed')).toContainText('Import Complete!');
}

test.describe('CSV Import (admin)', () => {
  test.beforeAll(() => {
    deleteCsvRecipes();
    preexistingTermIds = recordPreexistingCsvTermIds();
  });

  test.afterAll(() => {
    deleteCsvRecipes();
    deleteCreatedCsvTerms(preexistingTermIds);
  });

  test('Import small CSV (1 recipe)', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await importCsvFile(adminPage, 'recipes-small.csv');
    allImportedTitles.push(...SMALL_CSV_TITLES);
  });

  test('Verify small CSV recipe exists as draft', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await adminPage.goto('/wp-admin/edit.php?post_type=cp_recipe&post_status=draft', { waitUntil: 'networkidle' });

    for (const title of SMALL_CSV_TITLES) {
      await expect(adminPage.locator('.wp-list-table a.row-title').filter({ hasText: title }).first()).toBeVisible();
    }
  });

  test('Import medium CSV (3 recipes with section headings and substitutions)', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await importCsvFile(adminPage, 'recipes-medium.csv');
    allImportedTitles.push(...MEDIUM_CSV_TITLES);
  });

  test('Verify medium CSV recipes exist as drafts', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await adminPage.goto('/wp-admin/edit.php?post_type=cp_recipe&post_status=draft', { waitUntil: 'networkidle' });

    for (const title of MEDIUM_CSV_TITLES) {
      await expect(adminPage.locator('.wp-list-table a.row-title').filter({ hasText: title }).first()).toBeVisible();
    }
  });

  test('Import large CSV (10 recipes)', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await importCsvFile(adminPage, 'recipes-large.csv');
    allImportedTitles.push(...LARGE_CSV_TITLES);
  });

  test('Verify large CSV recipes exist as drafts', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await adminPage.goto('/wp-admin/edit.php?post_type=cp_recipe&post_status=draft', { waitUntil: 'networkidle' });

    for (const title of LARGE_CSV_TITLES) {
      await expect(adminPage.locator('.wp-list-table a.row-title').filter({ hasText: title }).first()).toBeVisible();
    }
  });

  test('Verify imported recipe content (spot check)', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await adminPage.goto('/wp-admin/edit.php?post_type=cp_recipe&post_status=draft', { waitUntil: 'networkidle' });

    const recipeLink = adminPage.locator('.wp-list-table .row-title').filter({ hasText: 'Chocolate Chip Cookies' }).first();
    await recipeLink.click();
    await adminPage.waitForURL(/post\.php\?post=\d+&action=edit/, { timeout: 15000 });

    await expect(adminPage.locator('input[name="_recipe_settings[prep_time]"]')).toHaveValue('15');
    await expect(adminPage.locator('input[name="_recipe_settings[cook_time]"]')).toHaveValue('12');
    await expect(adminPage.locator('select[name="_recipe_settings[difficulty_level]"]')).toHaveValue('1');
  });

  test('Two simultaneous requests import an uploaded CSV once', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    await adminPage.goto('/wp-admin/admin.php?page=cooked_import', { waitUntil: 'load' });
    const nonce = await adminPage.evaluate(
      () => (window as unknown as { cooked_admin_functions_js_vars: { cooked_import_nonce: string } }).cooked_admin_functions_js_vars.cooked_import_nonce
    );

    const upload = await adminPage.request.post('/wp-admin/admin-ajax.php', {
      multipart: {
        action: 'cooked_upload_csv',
        nonce,
        csv_file: { name: 'double.csv', mimeType: 'text/csv', buffer: Buffer.from(`title\n${DOUBLE_IMPORT_TITLE}\n`) },
      },
    });
    const transientKey = (await upload.json()).data.transient_key as string;

    const process = async () => {
      const response = await adminPage.request.post('/wp-admin/admin-ajax.php', {
        form: { action: 'cooked_process_csv', nonce, transient_key: transientKey },
      });
      return (await response.json()).success as boolean;
    };
    const results = await Promise.all([process(), process()]);

    expect(results.sort()).toEqual([false, true]);
    const count = wpCliArgs(['post', 'list', '--post_type=cp_recipe', '--post_status=draft', `--title=${DOUBLE_IMPORT_TITLE}`, '--format=count']);
    expect(count).toBe('1');
  });

  test('A range as an amount is listed in the import results', async ({ adminContext }) => {
    const adminPage = await adminContext.newPage();
    adminPage.on('dialog', dialog => dialog.accept());
    await adminPage.goto('/wp-admin/admin.php?page=cooked_import#csv_import', { waitUntil: 'load' });
    await adminPage.locator('.cooked-admin-ready').waitFor();
    await adminPage.locator('#cooked-csv-file').setInputFiles({
      name: 'range.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(`title,ingredients\n${RANGE_TITLE},2-3|cloves|garlic\n`),
    });
    await adminPage.click('#cooked-csv-import-button');

    await expect(adminPage.locator('#cooked-csv-import-completed')).toBeVisible({ timeout: 60000 });
    const warnings = adminPage.locator('#cooked-csv-import-form .cooked-import-warnings');
    await expect(warnings).toBeVisible();
    await expect(warnings.locator('li')).toHaveText([`Row 2: ${RANGE_TITLE}: 2-3 garlic`]);
  });

  for (const [name, body] of Object.entries({ empty: '', 'whitespace-only': ' \n  \n' })) {
    test(`Previewing a sample CSV that is ${name} shows an error`, async ({ adminContext }) => {
      const adminPage = await adminContext.newPage();
      const errors: Error[] = [];
      adminPage.on('pageerror', error => errors.push(error));
      await adminPage.route(/sample-data\/.*\.csv/, route => route.fulfill({ contentType: 'text/csv', body }));
      await adminPage.goto('/wp-admin/admin.php?page=cooked_import#csv_import', { waitUntil: 'load' });
      await adminPage.locator('.cooked-admin-ready').waitFor();
      await adminPage.locator('.cooked-csv-sample').first().click();

      await expect(adminPage.locator('.cooked-csv-preview-modal .cooked-modal-error')).toBeVisible();
      await expect(adminPage.locator('.cooked-csv-preview-modal').getByRole('button', { name: 'Import Now' })).toBeDisabled();
      expect(errors).toEqual([]);
    });
  }
});
