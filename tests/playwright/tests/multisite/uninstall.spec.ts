import { test, expect } from '../../utils/fixtures';
import { wpCliArgs } from '../../utils/wp-cli';
import {
  activateForNetwork, createSite, deleteSite, isMultisite, isNetworkActive, restoreActivation, siteState, wpSite, type Site,
} from '../../utils/multisite';

const DELETE_CHOICE = 'delete_cooked_data_on_uninstall';

/** Sites whose settings ask to delete the data on uninstall. */
function sitesToDelete(): number[] {
  const php = `
    $ids = [];
    foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $id ) {
      $settings = get_blog_option( $id, 'cooked_settings' );
      if ( in_array( '${DELETE_CHOICE}', (array) ( $settings['advanced'] ?? [] ), true ) ) {
        $ids[] = (int) $id;
      }
    }
    echo wp_json_encode( $ids );
  `;
  return JSON.parse(wpCliArgs(['eval', php])) as number[];
}

/** Set up Cooked on a site, with one recipe, one template and its choice for the uninstall. */
function seedSite(site: Site, deleteData: boolean): void {
  wpSite(site, ['eval', `
    Cooked_Updates::maybe_backfill_settings();
    $settings             = get_option( 'cooked_settings' );
    $settings['advanced'] = ${deleteData ? `[ '${DELETE_CHOICE}' ]` : '[]'};
    update_option( 'cooked_settings', $settings );
  `]);
  wpSite(site, ['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Network Recipe']);
  wpSite(site, ['post', 'create', '--post_type=cp_recipe_template', '--post_status=publish', '--post_title=E2E Network Template']);
}

test.describe('Uninstall on a network', () => {
  let deleting: Site | undefined;
  let keeping: Site | undefined;
  let networkActive: boolean | undefined;

  test.beforeAll(() => {
    test.skip(!isMultisite(), 'Needs a multisite network');
    networkActive = isNetworkActive();
    activateForNetwork();
    deleting = createSite('delete');
    keeping = createSite('keep');
    seedSite(deleting, true);
    seedSite(keeping, false);
  });

  test.afterAll(() => {
    deleteSite(deleting);
    deleteSite(keeping);
    if (networkActive !== undefined) {
      restoreActivation(networkActive);
    }
  });

  test('deletes the data only on the site that asks for it', () => {
    const main: Site = { id: 1, url: wpCliArgs(['eval', 'echo network_home_url( "/" );']) };
    const [deletingSite, keepingSite] = [deleting as Site, keeping as Site];

    // Any other site with this choice would lose its data below.
    expect(sitesToDelete()).toEqual([deletingSite.id]);

    const mainBefore = siteState(main);
    const keepingBefore = siteState(keepingSite);
    const setUp = { settings: true, role: true, adminCap: true };
    expect(mainBefore).toMatchObject(setUp);
    expect(keepingBefore).toMatchObject({ ...setUp, recipes: 1, templates: 1 });
    expect(siteState(deletingSite)).toMatchObject({ ...setUp, recipes: 1, templates: 1 });

    wpCliArgs(['plugin', 'deactivate', 'cooked', '--network']);
    // --skip-delete: the plugin folder is the repository itself.
    wpCliArgs(['plugin', 'uninstall', 'cooked', '--skip-delete']);

    expect(siteState(deletingSite)).toEqual({
      settings: false, version: '', attempts: false, role: false, adminCap: false, recipes: 0, templates: 0,
    });
    expect(siteState(keepingSite)).toEqual(keepingBefore);
    expect(siteState(main)).toEqual(mainBefore);
  });
});
