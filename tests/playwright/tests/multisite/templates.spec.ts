import { test, expect } from '../../utils/fixtures';
import { wpCliArgs } from '../../utils/wp-cli';
import {
  activateForNetwork, createSite, deleteSite, isMultisite, isNetworkActive, restoreActivation, siteState, wpSite, type Site,
} from '../../utils/multisite';

const LAYOUT = '<p>E2E network layout</p>[cooked-ingredients]';

type Templates = { site: string; templates: string[]; followed: string[] };

function templatesOf(site: Site): Templates {
  const php = `
    global $wpdb;
    echo wp_json_encode( [
      'site'      => (string) get_option( 'cooked_site_template', '' ),
      'templates' => $wpdb->get_col( "SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'cp_recipe_template' ORDER BY ID" ),
      'followed'  => $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_cooked_template' ORDER BY post_id" ),
    ] );
  `;
  return JSON.parse(wpSite(site, ['eval', php, '--skip-plugins'])) as Templates;
}

/** Makes a site look like one from 1.18: two recipes with the same layout, and the old version. */
function seedOldSite(site: Site): number[] {
  const php = `
    $ids = [];
    foreach ( [ 'One', 'Two' ] as $title ) {
      $id = wp_insert_post( [ 'post_type' => 'cp_recipe', 'post_status' => 'publish', 'post_title' => "E2E Network $title" ] );
      update_post_meta( $id, '_recipe_settings', [ 'cooked_version' => '1.18.1', 'content' => '${LAYOUT}' ] );
      $ids[] = $id;
    }
    delete_option( 'cooked_site_template' );
    update_option( 'cooked_settings_version', '1.18.1' );
    echo wp_json_encode( $ids );
  `;
  // Without the plugins, or the update would already run at the end of this command.
  return JSON.parse(wpSite(site, ['eval', php, '--skip-plugins'])) as number[];
}

test.describe('Recipe templates on a network', () => {
  let updated: Site | undefined;
  let fresh: Site | undefined;
  let networkActive: boolean | undefined;

  test.beforeAll(() => {
    test.skip(!isMultisite(), 'Needs a multisite network');
    networkActive = isNetworkActive();
    activateForNetwork();
    updated = createSite('templates');
    fresh = createSite('fresh');
  });

  test.afterAll(() => {
    deleteSite(updated);
    deleteSite(fresh);
    if (networkActive !== undefined) {
      restoreActivation(networkActive);
    }
  });

  test('the update makes templates from the recipes of its own site only', async ({ page }) => {
    const [updatedSite, freshSite] = [updated as Site, fresh as Site];
    const version = wpCliArgs(['eval', 'echo COOKED_VERSION;']);
    const [recipeId] = seedOldSite(updatedSite);
    expect(templatesOf(updatedSite)).toEqual({ site: '', templates: [], followed: [] });

    await page.goto(freshSite.url);
    await expect.poll(() => siteState(freshSite).version).toBe(version);
    await page.goto(updatedSite.url);
    await expect.poll(() => siteState(updatedSite).version).toBe(version);

    expect(templatesOf(updatedSite)).toEqual({ site: 'classic', templates: ['layout-1'], followed: ['layout-1', 'layout-1'] });
    // A new site has nothing to update and starts with Modern.
    expect(templatesOf(freshSite)).toEqual({ site: '', templates: [], followed: [] });

    await page.goto(`${updatedSite.url}?post_type=cp_recipe&p=${recipeId}`);
    await expect(page.getByText('E2E network layout')).toBeVisible();
  });
});
