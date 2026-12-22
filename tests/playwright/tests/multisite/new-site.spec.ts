import { test, expect } from '../../utils/fixtures';
import { wpCliArgs } from '../../utils/wp-cli';
import {
  activateForNetwork, createSite, deleteSite, isMultisite, isNetworkActive, restoreActivation, siteState, wpSite, type Site,
} from '../../utils/multisite';

test.describe('New site of a network', () => {
  let site: Site | undefined;
  let networkActive: boolean | undefined;

  test.beforeAll(() => {
    test.skip(!isMultisite(), 'Needs a multisite network');
    networkActive = isNetworkActive();
    activateForNetwork();
    site = createSite('new');
  });

  test.afterAll(() => {
    deleteSite(site);
    if (networkActive !== undefined) {
      restoreActivation(networkActive);
    }
  });

  test('creating it sets up roles, and the first visit sets up versions and recipe URLs', async ({ page }) => {
    const newSite = site as Site;
    expect(siteState(newSite)).toMatchObject({ version: '', role: true, adminCap: true });

    const firstVisit = await page.goto(newSite.url);
    expect(firstVisit?.status()).toBe(200);

    // The setup runs on shutdown, which can end after the response.
    await expect.poll(() => siteState(newSite).version).toBe(wpCliArgs(['eval', 'echo COOKED_VERSION;']));
    expect(siteState(newSite)).toMatchObject({ attempts: false, role: true, adminCap: true });

    const recipeId = wpSite(newSite, ['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Network Recipe', '--porcelain']);
    const recipeUrl = wpSite(newSite, ['post', 'get', recipeId, '--field=url']);
    expect(recipeUrl).toContain(newSite.url);
    expect(recipeUrl).not.toContain('?');

    const recipe = await page.goto(recipeUrl);
    expect(recipe?.status()).toBe(200);
    await expect(page).toHaveTitle(/E2E Network Recipe/);
  });
});
