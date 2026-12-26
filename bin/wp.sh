#!/bin/sh
# Runs WP-CLI in the folder of this plugin, in DDEV (from the host or inside the web container) or wp-env.
# Usage: sh bin/wp.sh i18n make-mo languages/

dir=wp-content/plugins/cooked

if [ "$IS_DDEV_PROJECT" = true ]; then
    # In a standalone checkout, the project root also contains WordPress.
    if [ -f wordpress/wp-load.php ]; then
        cd "wordpress/$dir" || exit 1
    fi
    exec wp "$@"
elif [ -d .ddev ]; then
    exec ddev exec --raw -d "/var/www/html/wordpress/$dir" -- wp "$@"
elif [ -d ../../../.ddev ]; then
    exec ddev exec --raw -d "/var/www/html/$dir" -- wp "$@"
else
    exec wp-env run cli --env-cwd="$dir" wp "$@"
fi
