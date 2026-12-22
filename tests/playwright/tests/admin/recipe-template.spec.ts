import type { BrowserContext, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { getLayout, RECIPE_LAYOUT, setLayout } from '../../utils/layout-editor';
import { ADMIN_USER, CONTRIB_USER } from '../../utils/users';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

// The Layout tab: a recipe follows a template, or has its own layout.

test.describe.configure({ mode: 'serial' });

const HOLIDAY = 'e2e-holiday';
const OWN_LAYOUT = '<p>E2E own layout</p>';
const created: string[] = [];
let originalSettings: Record<string, unknown> = {};
let originalSiteTemplate = '';

function createRecipe({ template = '', content = '', author = ADMIN_USER.user, status = 'publish' } = {}): string {
  const id = wpCliArgs(['post', 'create', '--post_type=cp_recipe', `--post_status=${status}`, `--post_title=E2E Template ${Date.now()}`, `--user=${author}`, '--porcelain',
    `--post_author=${wpCliArgs(['user', 'get', author, '--field=ID'])}`]);
  created.push(id);
  const settings = { cooked_version: wpCliArgs(['eval', 'echo COOKED_VERSION;']), excerpt: 'E2E', ...(content ? { content } : {}) };
  wpCliArgs(['post', 'meta', 'update', id, '_recipe_settings', JSON.stringify(settings), '--format=json']);
  if (template) {
    wpCliArgs(['post', 'meta', 'update', id, '_cooked_template', template]);
  }
  return id;
}

function stored(id: string): { template: string; content: string | null } {
  return JSON.parse(wpCliArgs(['eval', `echo wp_json_encode( [ 'template' => get_post_meta( ${id}, '_cooked_template', true ), 'content' => get_post_meta( ${id}, '_recipe_settings', true )['content'] ?? null ] );`]));
}

async function openLayout(context: BrowserContext, id: string): Promise<Page> {
  const page = await context.newPage();
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'networkidle' });
  await page.locator('#cooked-recipe-tab-content').click();
  return page;
}

async function pickTemplate(page: Page, name: string): Promise<void> {
  await page.locator('.cooked-template-actions .ts-control').click();
  await page.locator('.cooked-template-actions .ts-dropdown .option', { hasText: name }).click();
}

async function save(page: Page): Promise<void> {
  await Promise.all([page.waitForURL(/message=\d+/), page.locator('#publish').click()]);
}

test.beforeAll(() => {
  originalSettings = getCookedSettings();
  // Cooked Pro blocks every non-admin role from wp-admin when no roles are selected.
  setCookedSettings({ ...originalSettings, disable_dashboard_access: [] });
  originalSiteTemplate = wpCliArgs(['eval', "echo get_option( 'cooked_site_template', '' );"]);
  wpCliArgs(['option', 'update', 'cooked_site_template', 'classic']);
  created.push(wpCliArgs(['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', '--post_title=E2E Holiday', `--post_name=${HOLIDAY}`, '--post_content=<p>E2E holiday layout</p>', '--porcelain']));
});

test.afterAll(() => {
  created.forEach((id) => deletePost(id));
  setCookedSettings(originalSettings);
  wpCliArgs(originalSiteTemplate ? ['option', 'update', 'cooked_site_template', originalSiteTemplate] : ['eval', "delete_option( 'cooked_site_template' );"]);
});

test('a recipe without a layout follows the site template, and can follow another', async ({ adminContext }) => {
  const id = createRecipe();
  const page = await openLayout(adminContext, id);
  await expect(page.locator('.cooked-template-title')).toHaveText('Uses the site template: Classic');
  await expect(page.locator('.cooked-template-go-back')).toBeHidden();
  await save(page);
  expect(stored(id)).toEqual({ template: 'classic', content: null });

  await page.locator('#cooked-recipe-tab-content').click();
  await pickTemplate(page, 'E2E Holiday');
  await expect(page.locator('.cooked-template-title')).toHaveText('Uses the E2E Holiday template');
  await save(page);
  expect(stored(id)).toEqual({ template: HOLIDAY, content: null });

  await page.goto(`/?p=${id}`);
  await expect(page.getByText('E2E holiday layout')).toBeVisible();
});

test('customizing starts from the chosen template and going back keeps the saved layout', async ({ adminContext }) => {
  const id = createRecipe({ template: 'classic' });
  let page = await openLayout(adminContext, id);
  await pickTemplate(page, 'E2E Holiday');
  await page.locator('.cooked-template-customize').click();
  await expect(page.locator('.cooked-template-notice')).toBeVisible();
  await expect(page.locator('.cooked-template-go-back')).toBeFocused();
  await expect(page.locator('.cooked-template-go-back')).toHaveText('Go back to E2E Holiday');
  expect(await getLayout(page, RECIPE_LAYOUT)).toContain('E2E holiday layout');

  // Going back and customizing again does not lose what was typed.
  await setLayout(page, RECIPE_LAYOUT, OWN_LAYOUT);
  await page.locator('.cooked-template-go-back').click();
  await expect(page.locator('.cooked-template-customize')).toBeFocused();
  await page.locator('.cooked-template-customize').click();
  expect(await getLayout(page, RECIPE_LAYOUT)).toContain('E2E own layout');
  await save(page);
  expect(stored(id).template).toBe('custom');
  expect(stored(id).content).toContain('E2E own layout');

  page = await openLayout(adminContext, id);
  await expect(page.locator('.cooked-template-notice')).toBeVisible();
  await expect(page.locator('.cooked-template-card')).toBeHidden();
  await page.locator('.cooked-template-go-back').click();
  await save(page);
  expect(stored(id).template).toBe('classic');
  expect(stored(id).content).toContain('E2E own layout');
});

test('saving a recipe from before templates keeps its layout and gives it no template', async ({ adminContext }) => {
  const id = createRecipe({ content: OWN_LAYOUT });
  const page = await openLayout(adminContext, id);
  await expect(page.locator('.cooked-template-notice')).toBeVisible();
  await save(page);
  expect(stored(id).template).toBe('');
  expect(stored(id).content).toContain('E2E own layout');
});

test('a template that cannot be loaded changes nothing', async ({ adminContext }) => {
  const id = createRecipe({ template: 'classic' });
  const page = await openLayout(adminContext, id);
  await page.route('**/admin-ajax.php', (route) => ((route.request().postData() || '').includes('cooked_get_template') ? route.fulfill({ body: '-1' }) : route.fallback()));
  await pickTemplate(page, 'E2E Holiday');
  await page.locator('.cooked-template-customize').click();
  await expect(page.locator('.cooked-template-card .cooked-template-error')).toContainText('could not be loaded');
  await expect(page.locator('.cooked-template-card')).toBeVisible();
  await expect(page.locator('.cooked-template-customize')).toBeEnabled();
  await expect(page.locator('input[name="_cooked_template"]')).toHaveValue(HOLIDAY);
});

for (const role of ['contributor', 'cooked_recipe_editor']) {
  test(`a ${role} can follow and customize a template`, async ({ contribContext }) => {
    const id = createRecipe({ template: 'classic', author: CONTRIB_USER.user, status: 'draft' });
    // Added to Contributor: on sites set up since 2024 the Recipe Editor role alone cannot edit posts.
    wpCliArgs(['user', 'add-role', CONTRIB_USER.user, role]);
    try {
      let page = await openLayout(contribContext, id);
      await pickTemplate(page, 'E2E Holiday');
      await Promise.all([page.waitForURL(/message=\d+/), page.locator('#save-post').click()]);
      expect(stored(id)).toEqual({ template: HOLIDAY, content: null });

      page = await openLayout(contribContext, id);
      await pickTemplate(page, 'Classic');
      await page.locator('.cooked-template-customize').click();
      await expect(page.locator('.cooked-template-notice')).toBeVisible();
      await Promise.all([page.waitForURL(/message=\d+/), page.locator('#save-post').click()]);
      expect(stored(id).template).toBe('custom');
      expect(stored(id).content).toContain('[cooked-ingredients]');

      // Only who may change templates can save one.
      page = await openLayout(contribContext, id);
      await expect(page.locator('.cooked-template-save-as')).toHaveCount(role === 'contributor' ? 0 : 1);
    } finally {
      wpCliArgs(['user', 'set-role', CONTRIB_USER.user, CONTRIB_USER.role]);
    }
  });
}

test('a customized layout can be saved as a template', async ({ adminContext }) => {
  const id = createRecipe({ template: 'custom', content: OWN_LAYOUT });
  const page = await openLayout(adminContext, id);
  await page.locator('.cooked-template-save-as').click();
  await expect(page.locator('#cooked-template-new-name')).toBeFocused();
  await page.keyboard.type('E2E From Recipe');
  await page.keyboard.press('Enter');

  await expect(page.locator('.cooked-template-saved')).toContainText('Saved as the E2E From Recipe template.');
  created.push(wpCliArgs(['post', 'list', '--post_type=cp_recipe_template', '--name=e2e-from-recipe', '--field=ID']));
  await expect(page.locator('.cooked-template-title')).toHaveText('Uses the E2E From Recipe template');
  expect(stored(id).template).toBe('custom');

  await save(page);
  expect(stored(id).template).toBe('e2e-from-recipe');
  await page.goto(`/?p=${id}`);
  await expect(page.getByText('E2E own layout')).toBeVisible();
});

test('without the visual editor', async ({ adminContext }) => {
  const id = createRecipe({ template: 'classic' });
  wpCliArgs(['user', 'meta', 'update', ADMIN_USER.user, 'rich_editing', 'false']);
  try {
    const page = await openLayout(adminContext, id);
    await pickTemplate(page, 'E2E Holiday');
    await page.locator('.cooked-template-customize').click();
    await expect(page.locator('#_recipe_settings_content')).toHaveValue('<p>E2E holiday layout</p>');
    await save(page);
    expect(stored(id)).toEqual({ template: 'custom', content: '<p>E2E holiday layout</p>' });
  } finally {
    wpCliArgs(['user', 'meta', 'update', ADMIN_USER.user, 'rich_editing', 'true']);
  }
});

test('the classic interface has the same card', async ({ adminContext }) => {
  const id = createRecipe({ template: 'classic' });
  setCookedSettings({ ...originalSettings, admin_interface: ['classic'] });
  try {
    const page = await openLayout(adminContext, id);
    await expect(page.locator('#cooked-recipe-tab-shortcodes')).toBeVisible();
    await page.locator('#cooked-template-menu').selectOption(HOLIDAY);
    await expect(page.locator('.cooked-template-title')).toHaveText('Uses the E2E Holiday template');
    await page.locator('.cooked-template-customize').click();
    await expect(page.locator('.cooked-template-notice')).toBeVisible();
    await page.locator('.cooked-template-go-back').click();
    await save(page);
    expect(stored(id)).toEqual({ template: HOLIDAY, content: null });
  } finally {
    setCookedSettings(originalSettings);
  }
});
