import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { rememberOptions } from '../../utils/options';
import { gotoSettingsSection } from '../../utils/settings';
import { deletePost, getCookedSettings, wpCliArgs } from '../../utils/wp-cli';

test.describe.configure({ mode: 'serial' });

const CORE_STEPS = ['welcome', 'recipes_page', 'display', 'template', 'design', 'usage_data', 'finish'];
const PRO_STEPS = ['license', 'profile_page', 'recipe_submission', 'meal_planning', 'nutrition'];
const PAGE_TITLE = 'E2E Setup Recipes';

let restore = () => {};

const stepUrl = (step = '') => `/wp-admin/admin.php?page=cooked_setup${step ? `&step=${step}` : ''}`;
const wizardState = () => JSON.parse(wpCliArgs(['option', 'get', 'cooked_setup_wizard', '--format=json']));
const reportScheduled = () => wpCliArgs(['eval', "echo wp_next_scheduled( 'cooked_send_telemetry' ) ? 'yes' : 'no';"]);
const telemetryId = () => wpCliArgs(['eval', "echo get_option( 'cooked_telemetry' )['id'] ?? '';"]);

async function save(page: Page): Promise<void> {
  await page.getByRole('button', { name: /Save and continue|Let's go/ }).click();
}

/** Goes to a step of Cooked's own, whatever steps other plugins add. */
async function openStep(page: Page, step: string): Promise<void> {
  await page.goto(stepUrl(step), { waitUntil: 'networkidle' });
  await expect(page.locator(`input[name="step"][value="${step}"]`)).toHaveCount(1);
}

test.beforeAll(() => {
  restore = rememberOptions(['cooked_setup_wizard', 'cooked_telemetry_prompt', 'cooked_site_template', 'cooked_telemetry']);
});

test.beforeEach(() => {
  wpCliArgs([
    'eval',
    "update_option( 'cooked_settings', [ 'usage_data' => [] ] ); delete_option( 'cooked_telemetry_prompt' ); update_option( 'cooked_setup_wizard', [ 'status' => 'pending', 'steps' => [] ] );",
  ]);
});

test.afterAll(() => {
  restore();
  const pages = wpCliArgs(['post', 'list', '--post_type=page', `--title=${PAGE_TITLE}`, '--field=ID']);
  pages.split('\n').forEach((id) => deletePost(id.trim()));
});

test('opens once after the activation, then waits behind a notice', async ({ adminContext }) => {
  wpCliArgs(['transient', 'set', 'cooked_setup_redirect', '1', '60']);
  const page = await adminContext.newPage();

  await page.goto('/wp-admin/index.php');
  await expect(page).toHaveURL(/page=cooked_setup/);
  await expect(page.getByRole('heading', { name: 'Welcome' })).toBeVisible();

  await page.goto('/wp-admin/index.php');
  await expect(page).toHaveURL(/index\.php/);
  await page.getByRole('link', { name: 'Continue setup' }).click();
  await expect(page).toHaveURL(/page=cooked_setup/);
});

test('creates the recipes page and moves on', async ({ adminContext }) => {
  const page = await adminContext.newPage();
  await openStep(page, 'recipes_page');

  await page.getByLabel('Create a new page').check();
  await page.getByLabel('Page title').fill(PAGE_TITLE);
  await page.locator('select[name="cooked_settings[browse_default_sort]"]').selectOption('title_asc', { force: true });
  await save(page);
  await expect(page).toHaveURL(/step=display/);

  const settings = getCookedSettings();
  expect(settings.browse_default_sort).toBe('title_asc');
  expect(wpCliArgs(['post', 'get', String(settings.browse_page), '--field=post_title'])).toBe(PAGE_TITLE);

  await openStep(page, 'recipes_page');
  await expect(page.getByLabel('Use an existing page')).toBeChecked();
  await page.locator('select[name="cooked_setup_page[id]"]').selectOption('0', { force: true });
  await save(page);
  await expect(page).toHaveURL(/step=recipes_page/);
  await expect(page.getByText('Choose a page, or skip this step.')).toBeVisible();
});

test('skipping changes nothing', async ({ adminContext }) => {
  const before = getCookedSettings();
  const page = await adminContext.newPage();
  await openStep(page, 'display');

  await page.locator('input[name="cooked_settings[hide_author_avatars][]"]').first().click();
  await page.getByRole('link', { name: 'Skip this step' }).click();
  await expect(page).toHaveURL(/step=template/);

  expect(getCookedSettings()).toEqual(before);
  expect(wizardState().steps.display).toBe('skipped');
});

test('usage data is off until it is ticked, and off again when unticked', async ({ adminContext }) => {
  // The only open step, also with Cooked Pro's steps.
  const others = [...CORE_STEPS.filter((step) => !['usage_data', 'finish'].includes(step)), ...PRO_STEPS];
  wpCliArgs(['eval', `update_option( 'cooked_setup_wizard', [ 'status' => 'pending', 'steps' => array_fill_keys( explode( ' ', '${others.join(' ')}' ), 'skipped' ) ] );`]);
  const page = await adminContext.newPage();
  await openStep(page, 'usage_data');
  const checkbox = page.getByLabel('Share anonymous usage data');
  await expect(checkbox).not.toBeChecked();
  await expect(page.getByRole('link', { name: 'Privacy policy' })).toBeVisible();

  await page.getByText('This is what we send').click();
  await expect(page.locator('.cooked-telemetry-preview pre')).toContainText('"cooked_version"');
  await expect(page.locator('.cooked-telemetry-preview pre')).not.toContainText(new URL(page.url()).hostname);

  await save(page);
  await expect(page).toHaveURL(/step=finish/);
  expect(reportScheduled()).toBe('no');

  await openStep(page, 'usage_data');
  await checkbox.check();
  await save(page);
  await expect(page).toHaveURL(/step=finish/);
  expect(reportScheduled()).toBe('yes');
  const id = telemetryId();
  expect(id).toMatch(/^[0-9a-f-]{36}$/);

  await gotoSettingsSection(page, 'recipe_settings');
  await expect(page.locator('.cooked-telemetry-preview pre')).toContainText(id);

  await openStep(page, 'usage_data');
  await checkbox.uncheck();
  await save(page);
  await expect(page).toHaveURL(/step=finish/);
  expect(reportScheduled()).toBe('no');
  expect(telemetryId()).toBe('');
});

test('a closed wizard stays closed, and a live site gets the usage data question once', async ({ adminContext }) => {
  const page = await adminContext.newPage();
  await page.goto('/wp-admin/edit.php?post_type=cp_recipe');
  await expect(page.locator('.cooked-telemetry-prompt')).toHaveCount(0);
  await page.locator('.cooked-notice').filter({ hasText: 'Finish setting up Cooked' }).getByRole('link', { name: 'Dismiss' }).click();

  await expect(page.getByText('Finish setting up Cooked')).toHaveCount(0);
  expect(wizardState().status).toBe('dismissed');

  // wp-env is a "local" site.
  if (wpCliArgs(['eval', 'echo wp_get_environment_type();']) !== 'production') {
    await expect(page.locator('.cooked-telemetry-prompt')).toHaveCount(0);
    return;
  }

  await expect(page.locator('.cooked-telemetry-prompt')).toBeVisible();
  await expectAccessible(page, { include: ['.cooked-telemetry-prompt'] });
  await page.getByRole('button', { name: 'No, thanks' }).click();
  await expect(page).toHaveURL(/edit\.php\?post_type=cp_recipe/);
  await expect(page.locator('.cooked-telemetry-prompt')).toHaveCount(0);
  expect(reportScheduled()).toBe('no');
});

test('needs the settings capability', async ({ contribContext }) => {
  const page = await contribContext.newPage();
  const response = await page.goto(stepUrl());
  expect(response?.status()).toBe(403);

  await page.goto('/wp-admin/index.php');
  await expect(page.getByText('Finish setting up Cooked')).toHaveCount(0);
});

for (const width of [1280, 390]) {
  test(`every step is accessible and fits at ${width}px`, async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await page.setViewportSize({ width, height: 900 });

    for (const step of CORE_STEPS) {
      await page.goto(stepUrl(step), { waitUntil: 'networkidle' });
      await expect(page.locator('.cooked-setup-card h2')).toBeVisible();
      await expectAccessible(page, { include: ['.cooked-setup'] });
      expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
    }
  });
}
