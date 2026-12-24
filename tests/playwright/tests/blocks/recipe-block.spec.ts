import { test, expect } from '../../utils/fixtures';

test.describe('Recipe block', () => {
  test('is offered in the Cooked category and shows its placeholder', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await page.goto('/wp-admin/post-new.php');
    await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/recipe'));
    await page.evaluate(() => {
      const { dispatch } = (window as any).wp.data;
      dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
      dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
    });

    await page.getByRole('button', { name: 'Block Inserter', exact: true }).click();
    const cooked = page.getByRole('listbox', { name: 'Cooked', exact: true });
    await cooked.getByRole('option', { name: 'Recipe', exact: true }).click();

    const block = page.frameLocator('iframe[name="editor-canvas"]').locator('[data-type="cooked/recipe"]');
    await expect(block).toBeVisible();
    await expect(block.locator('.components-placeholder__label')).toHaveText('Recipe');

    const content = await page.evaluate(() => (window as any).wp.data.select('core/editor').getEditedPostContent());
    expect(content).toBe('<!-- wp:cooked/recipe /-->');
    expect(errors).toEqual([]);
  });
});
