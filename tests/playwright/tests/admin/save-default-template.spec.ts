import type { Page, Route } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { wpCliArgs } from '../../utils/wp-cli';

// "Apply to All" is always answered by the test, so no recipe on the site is changed.

const json = (body: unknown) => ({ contentType: 'application/json', body: JSON.stringify(body) });

async function openPanel(page: Page): Promise<void> {
  page.on('dialog', (dialog) => dialog.accept());
  await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
  await page.locator('.cooked-layout-save-default').click();
  await expect(page.locator('.cooked-save-default-new')).toBeVisible();
}

/** Answers the template requests; anything without an answer goes to the site, except the bulk save. */
async function answerTemplateRequests(page: Page, answers: Record<string, (route: Route, data: URLSearchParams) => Promise<void>>) {
  await page.route('**/admin-ajax.php', async (route) => {
    const data = new URLSearchParams(route.request().postData() || '');
    const action = data.get('action') || '';
    if (answers[action]) {
      return answers[action](route, data);
    }
    return action === 'cooked_save_default_bulk' ? route.abort() : route.fallback();
  });
}

test.describe('Save as Default panel', () => {
  test('an expired nonce shows an error instead of "Saved"', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await openPanel(page);
    const save = page.locator('.cooked-save-default-new');
    const error = page.locator('.cooked-save-default-error');
    await expect(error).toBeHidden();

    await save.evaluate((button) => window.jQuery(button).data('nonce', 'expired'));
    await save.click();

    await expect(error).toContainText('could not be saved');
    await expect(save).toHaveText('Save as Default');
    await expect(save).not.toHaveClass(/disabled/);
    await expect(page.locator('.cooked-save-default-all')).not.toHaveClass(/disabled/);
  });

  test('a valid save shows "Saved" and stores the template', async ({ adminContext }) => {
    const before = wpCliArgs(['eval', `echo base64_encode( serialize( get_option( 'cooked_settings' ) ) );`]).trim();
    try {
      const page = await adminContext.newPage();
      await openPanel(page);
      await page.evaluate(() => {
        const editor = window.tinyMCE && window.tinyMCE.get('_recipe_settings_content');
        if (editor) {
          editor.setContent('<p>E2E default template</p>');
        } else {
          (document.getElementById('_recipe_settings_content') as HTMLTextAreaElement).value = '<p>E2E default template</p>';
        }
      });
      await page.locator('.cooked-save-default-new').click();

      await expect(page.locator('.cooked-save-default-new')).toHaveText('Saved');
      await expect(page.locator('.cooked-save-default-error')).toBeHidden();
      expect(wpCliArgs(['eval', `echo get_option( 'cooked_settings' )['default_content'];`])).toContain('E2E default template');
    } finally {
      // The sanitize callback would keep a default template the site did not have.
      wpCliArgs(['eval', `remove_all_filters( 'sanitize_option_cooked_settings' ); update_option( 'cooked_settings', unserialize( base64_decode( '${before}' ) ) );`]);
    }
  });

  test('Apply to All that fails midway says how far it got and can run again', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const cursors: number[] = [];
    let fail = true;
    await answerTemplateRequests(page, {
      cooked_save_default: (route) => route.fulfill(json({ success: true })),
      cooked_get_recipe_count: (route) => route.fulfill(json({ success: true, data: { total: 50 } })),
      cooked_save_default_bulk: (route, data) => {
        const after = Number(data.get('after_id'));
        cursors.push(after);
        const count = after === 80 ? 10 : 20;
        return after === 40 && fail
          ? route.fulfill({ status: 500, body: 'error' })
          : route.fulfill(json({ success: true, data: { updated: count, failed: 0, skipped: 0, processed: count, last_id: after + 40, has_more: after < 80 } }));
      },
    });
    await openPanel(page);
    const apply = page.locator('.cooked-save-default-all');
    const error = page.locator('.cooked-save-default-error');

    await apply.click();
    await expect(error).toContainText('applied to 20 of 50 recipes');
    await expect(apply).not.toHaveClass(/disabled/);
    await expect(apply).toHaveClass(/button-primary/);
    await expect(page.locator('#cooked-template-progress')).not.toHaveClass(/cooked-active/);

    fail = false;
    await apply.click();
    await expect(apply).toHaveText('Applied');
    await expect(error).toBeHidden();
    expect(cursors).toEqual([0, 40, 0, 40, 80]);
  });

  test('Apply to All says so when some recipes could not be saved', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await answerTemplateRequests(page, {
      cooked_save_default: (route) => route.fulfill(json({ success: true })),
      cooked_get_recipe_count: (route) => route.fulfill(json({ success: true, data: { total: 5 } })),
      cooked_save_default_bulk: (route) =>
        route.fulfill(json({ success: true, data: { updated: 3, failed: 2, skipped: 0, processed: 5, last_id: 9, has_more: false } })),
    });
    await openPanel(page);

    await page.locator('.cooked-save-default-all').click();
    await expect(page.locator('.cooked-save-default-error')).toContainText('applied to 3 of 5 recipes');
    await expect(page.locator('.cooked-save-default-all')).not.toHaveText('Applied');
  });

  test('Apply to All says so when some recipes were skipped', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await answerTemplateRequests(page, {
      cooked_save_default: (route) => route.fulfill(json({ success: true })),
      cooked_get_recipe_count: (route) => route.fulfill(json({ success: true, data: { total: 5 } })),
      cooked_save_default_bulk: (route) =>
        route.fulfill(json({ success: true, data: { updated: 4, failed: 0, skipped: 1, processed: 5, last_id: 9, has_more: false } })),
    });
    await openPanel(page);

    await page.locator('.cooked-save-default-all').click();
    await expect(page.locator('.cooked-save-default-error')).toContainText('applied to 4 of 5 recipes. The others have no Cooked recipe data');
    await expect(page.locator('.cooked-save-default-all')).not.toHaveText('Applied');
  });

  test('Apply to All does not start when the template or the recipe count fails', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    let saved = false;
    let bulk = 0;
    await answerTemplateRequests(page, {
      cooked_save_default: (route) => route.fulfill(json({ success: saved })),
      cooked_get_recipe_count: (route) => route.fulfill({ body: '' }),
      cooked_save_default_bulk: (route) => {
        bulk += 1;
        return route.abort();
      },
    });
    await openPanel(page);
    const apply = page.locator('.cooked-save-default-all');
    const error = page.locator('.cooked-save-default-error');

    await apply.click();
    await expect(error).toContainText('could not be saved');

    saved = true;
    await apply.click();
    await expect(error).toContainText('was not applied to your recipes');
    await expect(apply).not.toHaveClass(/disabled/);
    expect(bulk).toBe(0);
  });

  test('Load Default changes the editor only with a template', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    let answer = { body: '-1' };
    let answered = 0;
    await answerTemplateRequests(page, {
      cooked_load_default: (route) => {
        answered += 1;
        return route.fulfill(answer);
      },
    });
    page.on('dialog', (dialog) => dialog.accept());
    await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
    const editorContent = () => page.evaluate(() => {
      const editor = window.tinyMCE ? window.tinyMCE.get('_recipe_settings_content') : null;
      return editor ? editor.getContent() : (document.getElementById('_recipe_settings_content') as HTMLTextAreaElement).value;
    });
    const loadDefault = async () => {
      const count = answered;
      await page.locator('.cooked-layout-load-default').click();
      await expect.poll(() => answered).toBe(count + 1);
      await page.evaluate(() => new Promise((resolve) => setTimeout(resolve, 200)));
    };
    const before = await editorContent();
    expect(before).not.toBe('');

    await loadDefault();
    expect(await editorContent()).toBe(before);

    answer = json({ success: true, data: { content: '<p>E2E default template</p>' } });
    await loadDefault();
    expect(await editorContent()).toContain('E2E default template');

    await page.unroute('**/admin-ajax.php');
    const response = page.waitForResponse((res) => (res.request().postData() || '').includes('action=cooked_load_default'));
    await page.locator('.cooked-layout-load-default').click();
    expect((await (await response).json()).success).toBe(true);
    await expect.poll(editorContent).not.toContain('E2E default template');
    expect(await editorContent()).not.toBe('');
  });
});

