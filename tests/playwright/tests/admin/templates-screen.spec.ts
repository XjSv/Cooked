import type { BrowserContext, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { ADMIN_USER, CONTRIB_USER } from '../../utils/users';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

// Recipes > Templates: the list, the editor, and what each change does to the recipes.

test.describe.configure({ mode: 'serial' });

let originalSettings: Record<string, unknown> = {};
let originalSiteTemplate = '';
let originalTemplates: string[] | null = null;
const recipes: string[] = [];

function createRecipe(template: string): string {
  const id = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', `--post_title=E2E Templates ${template} ${recipes.length}`, `--user=${ADMIN_USER.user}`, '--porcelain']);
  recipes.push(id);
  wpCliArgs(['post', 'meta', 'update', id, '_recipe_settings', JSON.stringify({ cooked_version: '2.0.0', excerpt: 'E2E', content: '<p>E2E own layout</p>' }), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', id, '_cooked_template', template]);
  return id;
}

const templateOf = (id: string) => wpCliArgs(['post', 'meta', 'get', id, '_cooked_template']);

const templateIds = () => wpCliArgs(['post', 'list', '--post_type=cp_recipe_template', '--posts_per_page=-1', '--format=ids']).split(' ').filter(Boolean);

async function open(context: BrowserContext, args = ''): Promise<Page> {
  const page = await context.newPage();
  await page.goto(`/wp-admin/admin.php?page=cooked_templates${args}`, { waitUntil: 'networkidle' });
  return page;
}

const card = (page: Page, key: string) => page.locator(`.cooked-templates-card[data-template="${key}"]`);

async function setLayout(page: Page, html: string): Promise<void> {
  await page.locator('#cooked_template_content_ifr').waitFor();
  await page.waitForFunction(() => window.tinyMCE.get('cooked_template_content')?.initialized);
  await page.evaluate((content) => window.tinyMCE.get('cooked_template_content')!.setContent(content), html);
}

async function submit(page: Page, action: string): Promise<void> {
  const form = page.locator(`form:has(input[name="do"][value="${action}"])`);
  await Promise.all([page.waitForResponse((response) => response.url().includes('admin-post.php')), form.locator('button[type="submit"]').click()]);
  await page.waitForLoadState('networkidle');
}

test.beforeAll(() => {
  originalSettings = getCookedSettings();
  // Cooked Pro blocks every non-admin role from wp-admin when no roles are selected.
  setCookedSettings({ ...originalSettings, disable_dashboard_access: [] });
  originalSiteTemplate = wpCliArgs(['eval', "echo get_option( 'cooked_site_template', '' );"]);
  const edited = wpCliArgs(['post', 'list', '--post_type=cp_recipe_template', '--name=classic', '--format=count']);
  expect(edited, 'This site has its own version of Classic, which these tests would change').toBe('0');
  originalTemplates = templateIds();
});

test.afterAll(() => {
  setCookedSettings(originalSettings);
  if (!originalTemplates) {
    return;
  }
  recipes.forEach((id) => deletePost(id));
  templateIds().filter((id) => !originalTemplates!.includes(id)).forEach((id) => deletePost(id));
  if (originalSiteTemplate) {
    wpCliArgs(['option', 'update', 'cooked_site_template', originalSiteTemplate]);
  } else {
    wpCliArgs(['eval', "delete_option( 'cooked_site_template' );"]);
  }
});

test('adding a template and editing it changes the recipes that follow it', async ({ adminContext }) => {
  const page = await open(adminContext);
  await page.locator('.cooked-templates-add').click();
  await page.locator('#cooked-template-name').fill('E2E Holiday');
  await setLayout(page, '<p>E2E first layout</p>');
  await submit(page, 'save');
  await expect(page.locator('.cooked-templates-message')).toHaveText('Template saved.');
  await expect(page.locator('.cooked-templates h2')).toHaveText('Edit template: E2E Holiday');

  const id = createRecipe('e2e-holiday');
  await page.goto(`/?p=${id}`);
  await expect(page.getByText('E2E first layout')).toBeVisible();

  await page.goto('/wp-admin/admin.php?page=cooked_templates', { waitUntil: 'networkidle' });
  await expect(card(page, 'e2e-holiday')).toContainText('Used by 1 recipe');
  await card(page, 'e2e-holiday').getByRole('link', { name: 'Edit E2E Holiday' }).click();
  await expect(page.locator('.cooked-templates-reach')).toHaveText('Saving changes the layout of 1 recipe.');
  // The new name does not change the key the recipes have.
  await page.locator('#cooked-template-name').fill('E2E Christmas');
  await setLayout(page, '<p>E2E second layout</p>');
  await submit(page, 'save');
  await page.goto(`/?p=${id}`);
  await expect(page.getByText('E2E second layout')).toBeVisible();
});

test('the editor survives a reload and the Templates tab goes back to the list', async ({ adminContext }) => {
  const page = await open(adminContext, '&template=e2e-holiday');
  await expect(page).toHaveURL(/template=e2e-holiday/);
  await page.reload({ waitUntil: 'networkidle' });
  await expect(page.locator('#cooked-template-name')).toHaveValue('E2E Christmas');
  await page.waitForFunction(() => window.tinyMCE.get('cooked_template_content')?.getContent().includes('E2E second layout'));

  await page.locator('.cooked-admin-page-tab', { hasText: 'Import' }).click();
  await expect(page.locator('.cooked-templates')).toBeHidden();
  await page.locator('.cooked-admin-page-tab', { hasText: 'Templates' }).click();
  await expect(page.locator('#cooked-template-name')).toBeVisible();
  await page.locator('.cooked-admin-page-tab', { hasText: 'Templates' }).click();
  await expect(card(page, 'classic')).toBeVisible();
});

test('a template named like a reserved key gets another one', async ({ adminContext }) => {
  const page = await open(adminContext, '&add=1');
  await page.locator('#cooked-template-name').fill('Custom');
  await submit(page, 'save');
  await expect(page).toHaveURL(/template=custom-\d+/);
});

test('choosing the site template', async ({ adminContext }) => {
  const page = await open(adminContext, '&template=e2e-holiday');
  await submit(page, 'site');
  await expect(page.locator('.cooked-templates-message')).toContainText('Site template changed.');
  await expect(card(page, 'e2e-holiday')).toContainText('Site template');
  await expect(card(page, 'e2e-holiday')).toContainText('and all new ones');
  await expect(card(page, 'classic')).not.toContainText('Site template');

  // The site template cannot be deleted.
  await page.goto('/wp-admin/admin.php?page=cooked_templates&template=e2e-holiday', { waitUntil: 'networkidle' });
  await expect(page.locator('input[name="do"][value="delete"]')).toHaveCount(0);
  await page.goto('/wp-admin/admin.php?page=cooked_templates&template=classic', { waitUntil: 'networkidle' });
  await submit(page, 'site');
  await expect(card(page, 'classic')).toContainText('Site template');
});

test('Classic can be edited and restored', async ({ adminContext }) => {
  const page = await open(adminContext, '&template=classic');
  await expect(page.locator('.cooked-templates details')).toHaveCount(0);
  await setLayout(page, '<p>E2E my classic</p>');
  await submit(page, 'save');
  await expect(page).toHaveURL(/template=classic/);
  await page.locator('.cooked-templates summary', { hasText: 'Restore original' }).click();
  await submit(page, 'restore');
  await expect(page.locator('.cooked-templates-message')).toHaveText('The original template is back.');
  await page.waitForFunction(() => window.tinyMCE.get('cooked_template_content')?.getContent().includes('[cooked-ingredients'));
});

test('deleting a template moves its recipes', async ({ adminContext }) => {
  wpCliArgs(['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', '--post_title=E2E Summer', '--post_name=e2e-summer', '--post_content=<p>E2E summer</p>']);
  const page = await open(adminContext, '&template=e2e-holiday');
  await page.locator('.cooked-templates summary', { hasText: 'Delete' }).click();
  await expect(page.locator('#cooked-template-move-to')).toHaveValue('classic');
  await page.locator('.cooked-templates-more .ts-control').click();
  await page.locator('.cooked-templates-more .ts-dropdown .option', { hasText: 'E2E Summer' }).click();
  await submit(page, 'delete');
  await expect(page.locator('.cooked-templates-message')).toHaveText('Template deleted.');
  await expect(card(page, 'e2e-holiday')).toHaveCount(0);
  await expect(card(page, 'e2e-summer')).toContainText('Used by 1 recipe');
  expect(templateOf(recipes[0])).toBe('e2e-summer');
});

test('the customized recipes can be listed', async ({ adminContext }) => {
  const customized = createRecipe('custom');
  const page = await open(adminContext);
  await page.locator('.cooked-templates-custom a').click();
  await expect(page.locator(`#post-${customized}`)).toBeVisible();
  await expect(page.locator(`#post-${recipes[0]}`)).toHaveCount(0);
  await expect(page.locator('#cooked-template-filter')).toHaveValue('custom');
});

test('a Recipe Editor only gets the Templates screen, a contributor none', async ({ contribContext }) => {
  wpCliArgs(['user', 'set-role', CONTRIB_USER.user, 'cooked_recipe_editor']);
  try {
    let page = await open(contribContext);
    await expect(page.locator('.cooked-admin-page-tab')).toHaveText(['Templates']);
    await expect(page.locator('.cooked-admin-screen')).toHaveCount(1);
    await expect(page.locator('#cooked-settings-panel, .cooked-admin-search')).toHaveCount(0);
    await page.goto('/wp-admin/admin.php?page=cooked_templates&template=e2e-summer', { waitUntil: 'networkidle' });
    await setLayout(page, '<p>E2E by a recipe editor</p>');
    await submit(page, 'save');
    await expect(page.locator('.cooked-templates-message')).toHaveText('Template saved.');

    wpCliArgs(['user', 'set-role', CONTRIB_USER.user, 'contributor']);
    page = await contribContext.newPage();
    const response = await page.goto('/wp-admin/admin.php?page=cooked_templates');
    expect(response!.status()).toBe(403);
  } finally {
    wpCliArgs(['user', 'set-role', CONTRIB_USER.user, CONTRIB_USER.role]);
  }
});

test('the classic interface has the same screen', async ({ adminContext }) => {
  setCookedSettings({ ...originalSettings, admin_interface: ['classic'] });
  try {
    const page = await open(adminContext, '&template=e2e-summer');
    await expect(page.locator('.cooked-settings-header')).toContainText('Cooked Templates');
    await setLayout(page, '<p>E2E classic interface</p>');
    await submit(page, 'save');
    await expect(page.locator('.cooked-templates-message')).toHaveText('Template saved.');
    await page.waitForFunction(() => window.tinyMCE.get('cooked_template_content')?.getContent().includes('E2E classic interface'));
  } finally {
    setCookedSettings(originalSettings);
  }
});
