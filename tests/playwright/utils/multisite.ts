import { wpCliArgs } from './wp-cli';

export type Site = { id: number; url: string };

export type SiteState = {
  settings: boolean;
  version: string;
  attempts: boolean;
  role: boolean;
  adminCap: boolean;
  recipes: number;
  templates: number;
};

export function isMultisite(): boolean {
  return wpCliArgs(['eval', 'echo is_multisite() ? "1" : "0";']) === '1';
}

/** Create a site of the network. Cooked only sets up its roles until its first request. */
export function createSite(name: string): Site {
  const slug = `e2e-${name}-${Date.now()}`;
  const id = Number(wpCliArgs(['site', 'create', `--slug=${slug}`, `--title=${slug}`, '--porcelain']));
  return { id, url: wpCliArgs(['site', 'list', `--site__in=${id}`, '--field=url']) };
}

export function deleteSite(site: Site | undefined): void {
  if (site) {
    wpCliArgs(['site', 'delete', String(site.id), '--yes']);
  }
}

/** WP-CLI on one site of the network. */
export function wpSite(site: Site, args: string[]): string {
  return wpCliArgs([...args, `--url=${site.url}`]);
}

/** What Cooked stored on a site. Plugins are not loaded, so reading it does not set up the site. */
export function siteState(site: Site): SiteState {
  const php = `
    global $wpdb;
    $admin = get_role( 'administrator' );
    echo wp_json_encode( [
      'settings' => false !== get_option( 'cooked_settings' ),
      'version'  => (string) get_option( 'cooked_settings_version', '' ),
      'attempts' => false !== get_option( 'cooked_update_attempts' ),
      'role'     => null !== get_role( 'cooked_recipe_editor' ),
      'adminCap' => $admin && $admin->has_cap( 'edit_cooked_recipes' ),
      'recipes'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cp_recipe' AND post_status = 'publish'" ),
      'templates' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cp_recipe_template'" ),
    ] );
  `;
  return JSON.parse(wpSite(site, ['eval', php, '--skip-plugins'])) as SiteState;
}

export function isNetworkActive(): boolean {
  return wpCliArgs(['plugin', 'get', 'cooked', '--field=status']) === 'active-network';
}

export function activateForNetwork(): void {
  if (!isNetworkActive()) {
    wpCliArgs(['plugin', 'deactivate', 'cooked']);
    wpCliArgs(['plugin', 'activate', 'cooked', '--network']);
  }
}

/** Activate Cooked the way it was before the spec: for the network, or on the main site only. */
export function restoreActivation(networkActive: boolean): void {
  if (networkActive) {
    activateForNetwork();
    return;
  }
  if (isNetworkActive()) {
    wpCliArgs(['plugin', 'deactivate', 'cooked', '--network']);
  }
  wpCliArgs(['plugin', 'activate', 'cooked']);
}
