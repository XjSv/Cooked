import fs from 'fs';
import path from 'path';
import dotenv from 'dotenv';
import { getAuthPath } from './utils/auth';
import { ADMIN_USER, CONTRIB_USER } from './utils/users';
import { ensureUser, wpCliArgs } from './utils/wp-cli';
import { seedSite } from './utils/seed';
import { markSeeded, rememberSite } from './utils/site-state';

dotenv.config({ path: path.resolve(__dirname, '.env'), quiet: true });

export default function globalSetup(): void {
  rememberSite([ADMIN_USER, CONTRIB_USER]);
  ensureUser(ADMIN_USER);
  ensureUser(CONTRIB_USER);
  // WordPress remembers the editor's last tab, also in the saved login's cookies, and in "Code"
  // TinyMCE does not start.
  fs.rmSync(getAuthPath(ADMIN_USER.user), { force: true });
  wpCliArgs(['eval', `delete_user_option( get_user_by( 'login', '${ADMIN_USER.user}' )->ID, 'user-settings' );`]);
  // On a new site the setup wizard is open and holds back other notices. It has its own spec.
  wpCliArgs(['eval', "if ( 'pending' === ( get_option( 'cooked_setup_wizard' )['status'] ?? '' ) ) { update_option( 'cooked_setup_wizard', [ 'status' => 'dismissed', 'steps' => [] ] ); }"]);
  seedSite();
  markSeeded();
}
