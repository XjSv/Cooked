import type { BrowserContext, Locator, Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { blockTitles, getLayout, setLayout, showBlocks, showShortcodes, RECIPE_LAYOUT, TEMPLATE_LAYOUT } from '../../utils/layout-editor';
import { ADMIN_USER } from '../../utils/users';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

// The blocks and shortcodes views of a layout, on the Templates screen and in the recipe editor.

const created: string[] = [];

async function openNew(context: BrowserContext, layout = ''): Promise<Page> {
  const page = await context.newPage();
  await page.goto('/wp-admin/admin.php?page=cooked_templates&add=1', { waitUntil: 'networkidle' });
  if (layout) {
    await setLayout(page, TEMPLATE_LAYOUT, layout);
  }
  return page;
}

const layoutOf = (page: Page) => getLayout(page, TEMPLATE_LAYOUT);
const block = (page: Page, title: string): Locator => page.locator('.cooked-layout-block', { has: page.locator('strong', { hasText: new RegExp(`^${title}$`) }) });

function createTemplate(key: string, layout: string): string {
  const id = wpCliArgs(['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', `--post_title=E2E ${key}`, `--post_name=${key}`, `--post_content=${layout}`, '--porcelain']);
  created.push(id);
  return id;
}

test.afterAll(() => {
  created.forEach((id) => deletePost(id));
});

test('reads every kind of layout and leaves the text alone', async ({ adminContext }) => {
  const page = await openNew(adminContext);
  const cases: [string, string[]][] = [
    ['<p>[cooked-image]</p><p>[cooked-notes show_header=true]</p>', ['Featured image', 'Notes']],
    ['[cooked-image]\n<h2>[cooked-excerpt]</h2>\n[cooked-ingredients]\n\n[cooked-directions]\n', ['Featured image', 'HTML', 'Ingredients', 'Directions']],
    // What the visual editor makes of shortcodes without paragraphs.
    ['<p>[cooked-image] [cooked-excerpt]<br />[cooked-notes]&nbsp;</p>', ['Featured image', 'Excerpt', 'Notes']],
    ['<p>Enjoy [cooked-image]</p><p>&nbsp;</p><p style="text-align: center">[cooked-gallery]</p>', ['HTML', 'Gallery']],
    ['First line\nsecond line\n\nthird line\n[cooked-image]', ['HTML', 'Featured image']],
    ['<div class="a"><div>[cooked-image]</div></div><hr><p>[cooked-notes]</p>', ['HTML', 'HTML', 'Notes']],
    ['[e2e-unknown]\n[[cooked-image]]\n[cooked-notes]', ['HTML', 'Notes']],
    ['<p>[cooked-image]</p><p>never closed [cooked-notes]', ['Featured image', 'HTML']],
    ['<!-- a <p> --><p title="</p>">[cooked-image]</p>', ['HTML', 'Featured image']],
    // A shortcode with content is one block, also when the content is in other paragraphs.
    ['<p>[cooked-image]</p><p>[cooked-columns sticky="left"][cooked-ingredients][cooked-directions][/cooked-columns]</p>\n<p>[cooked-notes]</p>', ['Featured image', 'Ingredients and directions', 'Notes']],
    ['<p>[cooked-columns]</p><p>[cooked-ingredients]</p><h2>Steps</h2><p>[cooked-directions]</p><p>[/cooked-columns]</p>[cooked-notes]', ['Ingredients and directions', 'Notes']],
    ['[cooked-image]\n[cooked-columns]\n[cooked-ingredients]\n[cooked-directions]\n[/cooked-columns]\n\nText', ['Featured image', 'Ingredients and directions', 'HTML']],
    ['<div>[cooked-columns][cooked-notes][/cooked-columns]</div><p>[cooked-image]</p>', ['HTML', 'Featured image']],
    // Without its last tag, WordPress runs it on its own too.
    ['<p>[cooked-columns][cooked-ingredients]</p><p>[cooked-image]</p>', ['Ingredients and directions', 'Ingredients', 'Featured image']],
  ];
  for (const [layout, titles] of cases) {
    await setLayout(page, TEMPLATE_LAYOUT, layout);
    expect(await blockTitles(page), layout).toEqual(titles);
    expect(await layoutOf(page)).toBe(layout);
  }
  await setLayout(page, TEMPLATE_LAYOUT, '');
  expect(await blockTitles(page)).toEqual([]);
});

test('opening and saving keeps a layout exactly as it was', async ({ adminContext }) => {
  const layout = '[cooked-info left="author,print,fullscreen" right="rating"]\n<h2>[cooked-excerpt]</h2>\n[cooked-image]\n[cooked-notes show_header=true]';
  const template = createTemplate('e2e-lossless', layout);
  const recipe = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Lossless', `--user=${ADMIN_USER.user}`, '--porcelain']);
  created.push(recipe);
  wpCliArgs(['post', 'meta', 'update', recipe, '_recipe_settings', JSON.stringify({ cooked_version: '2.0.0', content: layout }), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', recipe, '_cooked_template', 'custom']);

  const page = await adminContext.newPage();
  await page.goto('/wp-admin/admin.php?page=cooked_templates&template=e2e-lossless', { waitUntil: 'networkidle' });
  // Looking at the shortcodes and the options changes nothing either.
  await showShortcodes(page, TEMPLATE_LAYOUT);
  await showBlocks(page);
  await page.locator('.cooked-layout-toggle').first().click();
  await expect(page.locator('.cooked-layout-option .item')).toHaveText([/Author/, /Print Mode/, /Fullscreen/, /rating/i]);
  await page.locator('.cooked-templates-form button[type="submit"]').click();
  await expect(page.locator('.cooked-templates-message')).toHaveText('Template saved.');
  expect(wpCliArgs(['post', 'get', template, '--field=post_content'])).toBe(layout);

  await page.goto(`/wp-admin/post.php?post=${recipe}&action=edit`, { waitUntil: 'networkidle' });
  await page.locator('#cooked-recipe-tab-content').click();
  expect(await blockTitles(page)).toEqual(['Recipe information', 'HTML', 'Featured image', 'Notes']);
  await Promise.all([page.waitForURL(/message=\d+/), page.locator('#publish').click()]);
  expect(wpCliArgs(['eval', `echo get_post_meta( ${recipe}, '_recipe_settings', true )['content'];`])).toBe(layout);
});

test('moving blocks with the buttons and by dragging', async ({ adminContext }) => {
  const page = await openNew(adminContext, '[cooked-image]\n<h2>Hello</h2>\n[cooked-notes]');
  const up = block(page, 'Notes').locator('.cooked-layout-up');
  await up.click();
  expect(await layoutOf(page)).toBe('[cooked-image]\n[cooked-notes]\n<h2>Hello</h2>');
  await expect(up).toBeFocused();
  await expect(page.locator('.cooked-layout-status')).toHaveText('Notes moved to position 2 of 3.');
  await up.click();
  await expect(up).toHaveAttribute('aria-disabled', 'true');
  // Already the first: nothing happens.
  await up.click({ force: true });
  expect(await layoutOf(page)).toBe('[cooked-notes]\n[cooked-image]\n<h2>Hello</h2>');

  const from = (await block(page, 'HTML').locator('.cooked-icon-drag').boundingBox())!;
  const to = (await block(page, 'Notes').boundingBox())!;
  await page.mouse.move(from.x + 5, from.y + 5);
  await page.mouse.down();
  await page.mouse.move(to.x + 10, to.y + 20, { steps: 10 });
  await page.mouse.move(to.x + 10, to.y - 5, { steps: 5 });
  await page.mouse.up();
  expect(await layoutOf(page)).toBe('<h2>Hello</h2>\n[cooked-notes]\n[cooked-image]');
});

test('text never runs into the block next to it', async ({ adminContext }) => {
  const page = await openNew(adminContext, '<h2>One</h2>Plain text<h2>Two</h2>');
  await block(page, 'HTML').last().locator('.cooked-layout-up').click();
  expect(await layoutOf(page)).toBe('<h2>One</h2><h2>Two</h2>\n\nPlain text');
});

test('hiding and adding blocks', async ({ adminContext }) => {
  const page = await openNew(adminContext, '<p>[cooked-image]</p><p>[cooked-notes]</p><p>[cooked-gallery]</p>');
  await page.getByRole('button', { name: 'Hide Notes' }).click();
  expect(await layoutOf(page)).toBe('<p>[cooked-image]</p><p>[cooked-gallery]</p>');

  // It is still there after a look at the shortcodes.
  await showShortcodes(page, TEMPLATE_LAYOUT);
  await showBlocks(page);
  await page.getByRole('button', { name: 'Show Notes' }).click();
  expect(await layoutOf(page)).toBe('<p>[cooked-image]</p><p>[cooked-notes]</p><p>[cooked-gallery]</p>');

  const add = page.locator('.cooked-layout-add');
  await add.click();
  await expect(add).toHaveAttribute('aria-expanded', 'true');
  await page.locator('.cooked-layout-choices button').first().focus();
  await page.keyboard.press('Escape');
  await expect(page.locator('.cooked-layout-choices')).toBeHidden();
  await expect(add).toBeFocused();
  await add.click();
  await page.locator('.cooked-layout-choices button', { hasText: 'Ingredients' }).first().click();
  await expect(block(page, 'Ingredients').locator('.cooked-layout-toggle')).toBeFocused();
  await expect(block(page, 'Ingredients').locator('.cooked-layout-options')).toBeVisible();
  expect(await layoutOf(page)).toBe('<p>[cooked-image]</p><p>[cooked-notes]</p><p>[cooked-gallery]</p><p>[cooked-ingredients]</p>');
});

test('hiding a block leaves the gaps of the others alone', async ({ adminContext }) => {
  const gap = '<p>&nbsp;</p>';
  const page = await openNew(adminContext, `<p>[cooked-image]</p>${gap}<p>[cooked-notes]</p><p>[cooked-gallery]</p>\n<p>[cooked-excerpt]</p>`);
  await page.getByRole('button', { name: 'Hide Featured image' }).click();
  expect(await layoutOf(page)).toBe('<p>[cooked-notes]</p><p>[cooked-gallery]</p>\n<p>[cooked-excerpt]</p>');
  await page.getByRole('button', { name: 'Show Featured image' }).click();
  await page.getByRole('button', { name: 'Hide Gallery' }).click();
  expect(await layoutOf(page)).toBe(`<p>[cooked-image]</p>${gap}<p>[cooked-notes]</p>\n<p>[cooked-excerpt]</p>`);
});

test('options change one attribute and keep the rest', async ({ adminContext }) => {
  const page = await openNew(adminContext, '<p>[cooked-gallery ratio=\'2/1\' id=5 width="50%" nav="dots"]</p><p>[cooked-info left="e2e-unknown, author"]</p>');
  const gallery = block(page, 'Gallery');
  await gallery.locator('.cooked-layout-toggle').click();
  const ratio = gallery.getByLabel('The shape of the slides.');
  // A value that is not one of the choices.
  await expect(ratio).toHaveValue('2/1');
  await ratio.selectOption('16/9');
  await gallery.getByLabel('Dots, thumbnails or arrows only.').selectOption({ label: 'Default' });
  const width = gallery.getByLabel('Gallery width, in px or %.');
  await width.fill('<"600px"> & [x]');
  // Enter must not send the form.
  await width.press('Enter');
  expect(await layoutOf(page)).toContain('<p>[cooked-gallery ratio="16/9" id=5 width="&lt;&quot;600px&quot;&gt; &amp; &#91;x&#93;"]</p>');
  await expect(gallery.locator('.cooked-layout-options > code')).toContainText('ratio="16/9"');

  const info = block(page, 'Recipe information');
  await expect(info.locator('.cooked-layout-desc')).toHaveText('e2e-unknown, Author');
  await info.locator('.cooked-layout-toggle').click();
  await info.getByRole('combobox', { name: 'Details on the left of the row.' }).click();
  await page.locator('.cooked-layout-option .option:visible', { hasText: 'Difficulty' }).click();
  await expect(info.locator('.cooked-layout-desc')).toHaveText('e2e-unknown, Author, Difficulty');
  expect(await layoutOf(page)).toContain('<p>[cooked-info left="e2e-unknown,author,difficulty"]</p>');

  // The values are read back the same way.
  await setLayout(page, TEMPLATE_LAYOUT, `${await layoutOf(page)}<p>[cooked-image]</p>`);
  await block(page, 'Gallery').locator('.cooked-layout-toggle').click();
  await expect(width).toHaveValue('<"600px"> & [x]');
});

test('a block with content keeps it when it is changed, moved and added', async ({ adminContext }) => {
  const page = await openNew(adminContext, '<p>[cooked-columns sticky="left" id=5][cooked-ingredients checkboxes=false][cooked-directions][/cooked-columns]</p><p>[cooked-image]</p>');
  const columns = block(page, 'Ingredients and directions');
  await columns.locator('.cooked-layout-toggle').click();
  await columns.getByLabel(/stays in view/).selectOption('right');
  await expect(columns.locator('.cooked-layout-options > code')).toHaveText('[cooked-columns sticky="right" id=5][cooked-ingredients checkboxes=false][cooked-directions][/cooked-columns]');
  await columns.locator('.cooked-layout-down').click();
  expect(await layoutOf(page)).toBe('<p>[cooked-image]</p><p>[cooked-columns sticky="right" id=5][cooked-ingredients checkboxes=false][cooked-directions][/cooked-columns]</p>');

  await setLayout(page, TEMPLATE_LAYOUT, '');
  await page.locator('.cooked-layout-add').click();
  await page.locator('.cooked-layout-choices button', { hasText: 'Ingredients and directions' }).click();
  const added = await layoutOf(page);
  expect(added).toMatch(/^<p>\[cooked-columns sticky="left"\]\[cooked-ingredients .*\[\/cooked-columns\]<\/p>$/);

  // The visual editor keeps it one block.
  await showShortcodes(page, TEMPLATE_LAYOUT);
  await page.evaluate((id) => window.tinyMCE.get(id)!.setContent(`${window.tinyMCE.get(id)!.getContent()}<p>Hi</p>`), TEMPLATE_LAYOUT);
  await showBlocks(page);
  expect(await blockTitles(page)).toContain('Ingredients and directions');
});

test('changes to the shortcodes show in the blocks and the other way round', async ({ adminContext }) => {
  const page = await openNew(adminContext, '<p>[cooked-image]</p><p>[cooked-notes]</p>');
  await showShortcodes(page, TEMPLATE_LAYOUT);
  await page.evaluate((id) => window.tinyMCE.get(id)!.setContent('<p>[cooked-gallery]</p><p>Hi</p>'), TEMPLATE_LAYOUT);
  await showBlocks(page);
  expect(await blockTitles(page)).toEqual(['Gallery', 'HTML']);
  await page.getByRole('button', { name: 'Hide Gallery' }).click();
  await showShortcodes(page, TEMPLATE_LAYOUT);
  expect(await page.evaluate((id) => window.tinyMCE.get(id)!.getContent(), TEMPLATE_LAYOUT)).toBe('<p>Hi</p>');

  // The editor's own Code tab.
  await page.locator(`#${TEMPLATE_LAYOUT}-html`).click();
  await page.locator(`#${TEMPLATE_LAYOUT}`).fill('[cooked-notes]');
  await showBlocks(page);
  expect(await blockTitles(page)).toEqual(['Notes']);
  expect(await layoutOf(page)).toBe('[cooked-notes]');
});

test('the recipe editor saves the blocks', async ({ adminContext }) => {
  const id = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Blocks', `--user=${ADMIN_USER.user}`, '--porcelain']);
  created.push(id);
  const page = await adminContext.newPage();
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'networkidle' });
  await page.locator('#cooked-recipe-tab-content').click();
  await page.locator('.cooked-template-customize').click();
  await setLayout(page, RECIPE_LAYOUT, '<p>[cooked-image]</p><p>[cooked-notes]</p>');
  await block(page, 'Featured image').locator('.cooked-layout-down').click();
  await Promise.all([page.waitForURL(/message=\d+/), page.locator('#publish').click()]);
  expect(wpCliArgs(['eval', `echo get_post_meta( ${id}, '_recipe_settings', true )['content'];`])).toBe('<p>[cooked-notes]</p><p>[cooked-image]</p>');
});

test('a copy button gets its label back after two quick clicks', async ({ adminContext }) => {
  const settings = getCookedSettings();
  setCookedSettings({ ...settings, admin_interface: [] });
  try {
    const page = await adminContext.newPage();
    await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
    await page.evaluate(() => {
      Object.defineProperty(window.navigator, 'clipboard', { value: { writeText: () => Promise.resolve() } });
    });
    const button = page.locator('.cooked-copy-code').first();
    await button.dispatchEvent('click');
    await expect(button).toHaveText('Copied');
    await button.dispatchEvent('click');
    await expect(button).toHaveText('Copy');
  } finally {
    setCookedSettings(settings);
  }
});
