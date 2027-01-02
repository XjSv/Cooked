import { expect, type Page } from '@playwright/test';

export const RECIPE_LAYOUT = '_recipe_settings_content';
export const TEMPLATE_LAYOUT = 'cooked_template_content';

/** The layout as the form would send it, while the blocks are shown. */
export const getLayout = (page: Page, id: string): Promise<string> => page.locator(`[id="${id}"]`).inputValue();

export async function setLayout(page: Page, id: string, layout: string): Promise<void> {
  await page.waitForFunction((editor) => window.cookedLayoutEditor?.(editor), id);
  await page.evaluate(([editor, content]) => window.cookedLayoutEditor(editor).setContent(content), [id, layout]);
}

export const blockTitles = (page: Page): Promise<string[]> => page.locator('.cooked-layout-text strong').allInnerTexts();

export async function showShortcodes(page: Page, id: string): Promise<void> {
  await page.locator('[data-view="shortcodes"]').click();
  await page.waitForFunction((editor) => window.tinyMCE.get(editor)?.initialized, id);
}

export async function showBlocks(page: Page): Promise<void> {
  await page.locator('[data-view="blocks"]').click();
  await expect(page.locator('.cooked-layout-blocks')).toBeVisible();
}
