import { BROWSE_SLUG } from './seed';
import type { TestUser } from './users';
import { wpCliArgs } from './wp-cli';

// The pages seed.ts writes to, which a site may already have.
const PAGES = [BROWSE_SLUG];

function run(call: string): void {
  const output = wpCliArgs(['eval', `require COOKED_DIR . 'tests/playwright/utils/site-state.php'; ${call}`]);
  if (output) {
    console.log(output);
  }
}

/** Saves the site's settings, accounts and pages. Call it before the setup changes anything. */
export function rememberSite(accounts: TestUser[]): void {
  const data = Buffer.from(JSON.stringify([accounts.map(({ user, email }) => ({ user, email })), PAGES])).toString('base64');
  run(`e2e_remember( ...json_decode( base64_decode( '${data}' ), true ) );`);
}

/** Saves the values the seed wrote. Call it when the setup is done. */
export function markSeeded(): void {
  run('e2e_seeded();');
}

/** Deletes what the run created and puts the saved values back. Everything else stays. */
export function restoreSite(): void {
  run('e2e_restore();');
}
