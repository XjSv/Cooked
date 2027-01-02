import { getCookedSettings, wpCliArgs } from './wp-cli';

function readOption(name: string): string | null {
  try {
    return wpCliArgs(['option', 'get', name, '--format=json']);
  } catch {
    return null;
  }
}

function deleteOption(name: string): void {
  try {
    wpCliArgs(['option', 'delete', name]);
  } catch {
    // does not exist
  }
}

/** Remembers options and the settings, and returns a function that puts them back exactly. */
export function rememberOptions(names: string[]): () => void {
  const settings = Buffer.from(JSON.stringify(getCookedSettings())).toString('base64');
  const options = names.map((name) => [name, readOption(name)] as const);

  return () => {
    // Not through the sanitize callback, which keeps the value of a setting that is left out.
    wpCliArgs([
      'eval',
      `remove_all_filters( 'sanitize_option_cooked_settings' ); update_option( 'cooked_settings', json_decode( base64_decode( '${settings}' ), true ) );`,
    ]);
    for (const [name, value] of options) {
      if (value === null) {
        deleteOption(name);
      } else {
        wpCliArgs(['option', 'update', name, value, '--format=json']);
      }
    }
  };
}
