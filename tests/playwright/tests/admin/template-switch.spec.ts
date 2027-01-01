import type { BrowserContext, Locator, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { ADMIN_USER } from '../../utils/users';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

// Recipes > Templates: preview a template on a recipe, switch recipes to it and undo that.
// The site template is one of the test's own, so that the site's recipes are never switched.

test.describe.configure({ mode: 'serial' });

let originalSiteTemplate: string | null = null;
let originalNotice = '';
const posts: string[] = [];
const recipes: Record<string, string> = {};

const option = (name: string) => wpCliArgs(['eval', `echo wp_json_encode( get_option( '${name}', '' ) );`]);
const templateOf = (recipe: string) => wpCliArgs(['post', 'meta', 'get', recipes[recipe], '_cooked_template']);

function createTemplate(key: string, layout: string): void {
  posts.push(wpCliArgs(['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', `--post_title=${key}`, `--post_name=${key}`, `--post_content=${layout}`, '--porcelain']));
}

function createRecipe(name: string, template: string): void {
  recipes[name] = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', `--post_title=E2E Switch ${name}`, `--user=${ADMIN_USER.user}`, '--porcelain']);
  posts.push(recipes[name]);
  wpCliArgs(['post', 'meta', 'update', recipes[name], '_recipe_settings', JSON.stringify({ cooked_version: '2.0.0', excerpt: 'E2E', content: '<p>E2E own layout</p>' }), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', recipes[name], '_cooked_template', template]);
}

async function open(context: BrowserContext): Promise<Page> {
  const page = await context.newPage();
  await page.goto('/wp-admin/admin.php?page=cooked_templates', { waitUntil: 'networkidle' });
  return page;
}

async function submit(page: Page, button: Locator): Promise<void> {
  await Promise.all([page.waitForResponse((response) => response.url().includes('admin-post.php')), button.click()]);
  await page.waitForLoadState('networkidle');
}

const group = (page: Page, key: string) => page.locator(`#cooked-template-switch input[name="from[]"][value="${key}"]`);

test.beforeAll(() => {
  expect(option('cooked_template_switch'), 'This site has a switch that these tests would replace').toBe('""');
  originalNotice = option('cooked_modern_notice');
  originalSiteTemplate = JSON.parse(option('cooked_site_template'));
  createTemplate('e2e-old', '<p>E2E old layout</p>');
  createTemplate('e2e-new', '<p>E2E new layout</p><div style="height:4000px"></div><p>E2E end</p>');
  createRecipe('one', 'e2e-old');
  createRecipe('two', 'e2e-old');
  createRecipe('custom', 'custom');
  wpCliArgs(['option', 'update', 'cooked_site_template', 'e2e-old']);
  wpCliArgs(['eval', "delete_option( 'cooked_modern_notice' );"]);
});

test.afterAll(() => {
  if (originalSiteTemplate === null) {
    return;
  }
  wpCliArgs(['eval', "delete_option( 'cooked_template_switch' ); delete_option( 'cooked_modern_notice' ); delete_option( 'cooked_site_template' );"]);
  if (originalSiteTemplate) {
    wpCliArgs(['option', 'update', 'cooked_site_template', originalSiteTemplate]);
  }
  if (originalNotice !== '""') {
    wpCliArgs(['option', 'update', 'cooked_modern_notice', JSON.parse(originalNotice)]);
  }
  posts.forEach((id) => deletePost(id));
});

test('the preview shows the recipe page with both layouts', async ({ adminContext }) => {
  const page = await open(adminContext);
  const opener = page.getByRole('button', { name: 'Preview e2e-new' });
  await opener.click();
  const dialog = page.locator('#cooked-template-switch');
  await expect(dialog.locator('h2')).toHaveText('Switch to the e2e-new layout');

  // Tom Select hides the select, which still has the value.
  await dialog.locator('select').evaluate((select: HTMLSelectElement) => {
    select.value = Array.from(select.options).find((o) => o.text === 'E2E Switch one')!.value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
  });
  const today = page.frameLocator('iframe.cooked-compare-classic');
  const next = page.frameLocator('iframe.cooked-compare-new');
  await expect(today.getByText('E2E old layout')).toBeVisible();
  await expect(next.getByText('E2E new layout')).toBeVisible();
  await expect(next.locator('#wpadminbar')).toHaveCount(0);

  const compare = dialog.locator('.cooked-compare');
  const position = () => compare.evaluate((el) => el.style.getPropertyValue('--cooked-compare-pos'));
  await dialog.locator('.cooked-compare-range').focus();
  await page.keyboard.press('ArrowRight');
  expect(await position()).toBe('51%');
  await dialog.getByRole('button', { name: 'Today' }).click();
  expect(await position()).toBe('100%');
  await expect(dialog.locator('.cooked-compare-range')).toBeHidden();
  await dialog.getByRole('button', { name: 'e2e-new' }).click();
  expect(await position()).toBe('0%');

  // The box scrolls the page in the frame, to its end.
  await dialog.locator('.cooked-template-switch-scroll').evaluate((el) => el.scrollTo(0, el.scrollHeight));
  await expect
    .poll(() => dialog.locator('iframe.cooked-compare-new').evaluate((frame: HTMLIFrameElement) => {
      const root = frame.contentDocument!.documentElement;
      return Math.round(root.scrollHeight - root.clientHeight - frame.contentWindow!.scrollY);
    }))
    .toBeLessThanOrEqual(2);

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(opener).toBeFocused();
  expect(templateOf('one')).toBe('e2e-old');
});

test('visitors never see a preview', async ({ browser }) => {
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const page = await context.newPage();
  await page.goto(`/?p=${recipes.one}`);
  await page.goto(`${page.url().split('?')[0]}?cooked_template_preview=e2e-new`);
  await expect(page.getByText('E2E old layout')).toBeVisible();
  await context.close();
});

test('Select all chooses the recipes of every other template', async ({ adminContext }) => {
  const page = await open(adminContext);
  await page.getByRole('button', { name: 'Preview e2e-new' }).click();
  const dialog = page.locator('#cooked-template-switch');
  const all = dialog.getByLabel('Select all');
  const others = dialog.locator('[data-recipes]:not([hidden]) input');
  const isMixed = () => all.evaluate((input: HTMLInputElement) => input.indeterminate);
  const total = await others.count();
  expect(total).toBeGreaterThan(1);
  expect(await isMixed()).toBe(true);

  await all.check();
  await expect(dialog.locator('[data-recipes]:not([hidden]) input:checked')).toHaveCount(total);
  await group(page, 'custom').uncheck();
  await expect(all).not.toBeChecked();
  expect(await isMixed()).toBe(true);
  await all.check();
  await all.uncheck();
  await expect(others.and(page.locator(':checked'))).toHaveCount(0);
  await expect(dialog.locator('[type="submit"]')).toHaveText('Use for new recipes only');
});

test('switching the recipes of the site template, and undoing it', async ({ adminContext }) => {
  const page = await open(adminContext);
  await page.getByRole('button', { name: 'Preview e2e-new' }).click();
  const button = page.locator('#cooked-template-switch [type="submit"]');
  await expect(group(page, 'e2e-old')).toBeChecked();
  await expect(group(page, 'custom')).not.toBeChecked();
  await expect(button).toHaveText('Switch recipes (2)');
  await group(page, 'e2e-old').uncheck();
  await expect(button).toHaveText('Use for new recipes only');
  await group(page, 'e2e-old').check();
  // It cannot be sent twice, but works again when the dialog is opened again.
  await page.locator('.cooked-template-switch-form').evaluate((form) => form.addEventListener('submit', (e) => e.preventDefault(), { once: true }));
  await button.click();
  await expect(button).toBeDisabled();
  await page.locator('.cooked-template-switch-cancel').click();
  await page.getByRole('button', { name: 'Preview e2e-new' }).click();
  await submit(page, button);

  const notice = page.locator('.cooked-templates-switched');
  await expect(notice).toContainText('2 recipes now use e2e-new, and so do new ones.');
  await expect(page.getByRole('button', { name: 'Preview and switch' })).toBeVisible();
  await expect(page.locator('.cooked-templates-card[data-template="e2e-new"]')).toContainText('Site template');
  expect([templateOf('one'), templateOf('two'), templateOf('custom')]).toEqual(['e2e-new', 'e2e-new', 'custom']);

  // A recipe changed after the switch keeps that change.
  wpCliArgs(['post', 'meta', 'update', recipes.two, '_cooked_template', 'custom']);
  await submit(page, notice.getByRole('button', { name: 'Undo' }));
  await expect(page.locator('.cooked-templates-message')).toContainText('The switch was undone.');
  await expect(notice).toHaveCount(0);
  await expect(page.locator('.cooked-templates-card[data-template="e2e-old"]')).toContainText('Site template');
  expect([templateOf('one'), templateOf('two')]).toEqual(['e2e-old', 'custom']);
});

test('keeping a switch', async ({ adminContext }) => {
  const page = await open(adminContext);
  await page.getByRole('button', { name: 'Preview e2e-new' }).click();
  await submit(page, page.locator('#cooked-template-switch [type="submit"]'));
  await submit(page, page.locator('.cooked-templates-switched').getByRole('button', { name: 'Keep it' }));
  await expect(page.locator('.cooked-templates-switched')).toHaveCount(0);
  expect(templateOf('one')).toBe('e2e-new');

  // The site template offers no switch until recipes of another one are chosen.
  await page.getByRole('button', { name: 'Preview e2e-new' }).click();
  await expect(page.locator('#cooked-template-switch [type="submit"]')).toBeDisabled();
  await expect(group(page, 'e2e-new')).toBeHidden();
});

test('the notice about the new layout opens the dialog and can be hidden', async ({ adminContext }) => {
  // Modern, or the template of Cooked Pro while that is active.
  const name = wpCliArgs(['eval', "echo defined( 'COOKED_PRO_DIR' ) ? 'Pro' : 'Modern';"]);
  const page = await open(adminContext);
  await expect(page.getByText(`The new ${name} layout is ready`)).toBeVisible();
  await page.getByRole('button', { name: 'Preview and switch' }).click();
  await expect(page.locator('#cooked-template-switch h2')).toHaveText(`Switch to the ${name} layout`);
  await page.locator('.cooked-template-switch-cancel').click();
  await submit(page, page.getByRole('button', { name: 'Not now' }));
  await expect(page.getByText(`The new ${name} layout is ready`)).toHaveCount(0);
  await expect(page.getByRole('button', { name: `Preview ${name}` })).toBeVisible();
});

test('unused templates are listed and deleted together', async ({ adminContext }) => {
  createTemplate('e2e-spare', '<p>E2E spare layout</p>');
  createTemplate('e2e-trashed', '<p>E2E trashed layout</p>');
  createRecipe('trashed', 'e2e-trashed');
  wpCliArgs(['eval', `wp_trash_post( ${recipes.trashed} );`]);
  const page = await open(adminContext);
  const panel = page.locator('.cooked-templates-unused');
  await panel.locator('summary').click();
  await expect(panel.getByRole('listitem').filter({ hasText: 'e2e-spare' })).toBeVisible();
  await expect(panel.getByRole('listitem').filter({ hasText: 'e2e-new' })).toHaveCount(0);
  await expect(panel.getByRole('listitem').filter({ hasText: 'e2e-trashed' })).toHaveCount(0);

  // Only the test's own templates are sent, so that the site keeps its unused ones.
  await panel.locator('input[name="unused"]').evaluate((input: HTMLInputElement) => { input.value = 'e2e-spare,e2e-new,e2e-trashed'; });
  await submit(page, panel.getByRole('button', { name: 'Delete unused templates' }));
  await expect(page.locator('.cooked-templates-message')).toContainText('Unused templates deleted.');
  await expect(page.locator('.cooked-templates-card[data-template="e2e-spare"]')).toHaveCount(0);
  await expect(page.locator('.cooked-templates-card[data-template="e2e-new"]')).toBeVisible();

  // Its own Delete form says that a recipe in the trash moves too.
  await page.goto('/wp-admin/admin.php?page=cooked_templates&template=e2e-trashed', { waitUntil: 'networkidle' });
  await page.locator('.cooked-templates summary', { hasText: 'Delete' }).click();
  await expect(page.getByText('This includes 1 recipe in the trash.')).toBeVisible();
});
