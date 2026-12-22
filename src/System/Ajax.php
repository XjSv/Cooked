<?php
/**
 * Cooked AJAX-Specific Functions
 *
 * @package     Cooked
 * @subpackage  AJAX-Specific Functions
 * @since       1.0.0
 */

namespace Cooked\System;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

/**
 * Ajax Class
 *
 * This class handles the Cooked Recipe Meta Box creation.
 *
 * @since 1.0.0
 */
class Ajax {

    /**
     * Registers Cooked's AJAX actions.
     */
    public function __construct() {
        /**
         * Back-End Ajax
         */

        // Save Default Template.
        add_action( 'wp_ajax_cooked_save_default', [ &$this, 'save_default' ] );

        // Save Default Template in Bulk.
        add_action( 'wp_ajax_cooked_save_default_bulk', [ &$this, 'save_default_bulk' ] );

        // Load Default Template.
        add_action( 'wp_ajax_cooked_load_default', [ &$this, 'load_default' ] );

        // Get a Recipe Template's layout.
        add_action( 'wp_ajax_cooked_get_template', [ &$this, 'get_template' ] );

        // Get JSON list of Recipe IDs.
        add_action( 'wp_ajax_cooked_get_recipe_ids', [ &$this, 'get_recipe_ids' ] );

        // Get Recipe Count.
        add_action( 'wp_ajax_cooked_get_recipe_count', [ &$this, 'get_recipe_count' ] );

        // Get JSON list of Recipe IDs, ready for Migration.
        add_action( 'wp_ajax_cooked_get_migrate_ids', [ &$this, 'get_migrate_ids' ] );

        // Get JSON list of Recipe IDs, ready for Import.
        add_action( 'wp_ajax_cooked_get_import_ids', [ &$this, 'get_import_ids' ] );

        // Migrate Recipes.
        add_action( 'wp_ajax_cooked_migrate_recipes', [ &$this, 'migrate_recipes' ] );

        // Import Recipes.
        add_action( 'wp_ajax_cooked_import_recipes', [ &$this, 'import_recipes' ] );

        // CSV Import - Upload file.
        add_action( 'wp_ajax_cooked_upload_csv', [ &$this, 'upload_csv' ] );

        // CSV Import - Process file.
        add_action( 'wp_ajax_cooked_process_csv', [ &$this, 'process_csv' ] );

        // What's New - Full changelog.
        add_action( 'wp_ajax_cooked_full_changelog', [ &$this, 'full_changelog' ] );

        // Bulk Add - Parse Ingredients.
        add_action( 'wp_ajax_cooked_parse_bulk_ingredients', [ &$this, 'parse_bulk_ingredients' ] );
        add_action( 'wp_ajax_nopriv_cooked_parse_bulk_ingredients', [ &$this, 'parse_bulk_ingredients' ] );

        // Gallery tab - Preview.
        add_action( 'wp_ajax_cooked_gallery_preview', [ &$this, 'gallery_preview' ] );
    }

    /**
     * Gallery tab preview: a small page with the recipe's gallery as the front end shows it,
     * built from the (unsaved) values in the editor, for the preview dialog's iframe.
     *
     * @since 2.0.0
     * @return void
     */
    public function gallery_preview() {
        $nonce = isset( $_GET['nonce'] ) ? wp_unslash( $_GET['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_gallery_preview' ) || ! current_user_can( 'edit_cooked_recipes' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'cooked' ), 403 );
        }

        $items = self::gallery_preview_items( isset( $_GET['items'] ) ? sanitize_text_field( wp_unslash( $_GET['items'] ) ) : '' );

        $gallery = [
            'items'     => $items,
            'video_url' => isset( $_GET['video_url'] ) ? esc_url_raw( wp_unslash( $_GET['video_url'] ) ) : '',
        ];
        // The style values are validated where they are used (Cooked_Shortcodes::gallery_options()).
        foreach ( [ 'style', 'loop', 'autoplay', 'ratio', 'fit' ] as $key ) {
            if ( isset( $_GET[ $key ] ) ) {
                $gallery[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
            }
        }

        $html = \Cooked\Frontend\Shortcodes::gallery_preview_html( $gallery, __( 'Recipe video', 'cooked' ) );
        if ( '' === $html ) {
            $html = '<p class="cooked-gallery-preview-empty">' . esc_html__( 'Add images or a video to see the gallery.', 'cooked' ) . '</p>';
        }

        // The live preview on the Gallery tab: no page padding or outer margins (the frame takes the
        // body's height, so nothing may collapse past it), the full width of its frame.
        $mini = ! empty( $_GET['mini'] );

        $asset = function ( $path ) {
            return esc_url( COOKED_URL . $path . '?ver=' . COOKED_VERSION );
        };

        header( 'Content-Type: text/html; charset=utf-8' );
        // phpcs:disable WordPress.WP.EnqueuedResources -- A standalone page for an iframe, not a WordPress screen.
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<link rel="stylesheet" href="' . $asset( 'assets/css/essentials.min.css' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $asset().
        echo '<link rel="stylesheet" href="' . $asset( 'assets/css/style.min.css' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $asset().
        echo '<link rel="stylesheet" href="' . $asset( 'assets/vendor/photoswipe/photoswipe.css' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $asset().
        echo '<style>body{margin:0;padding:20px;background:#fff;color:#1e1e1e;font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}.cooked-gallery{max-width:720px;margin:0 auto}.cooked-gallery-preview-empty{margin:60px 0;text-align:center;color:#757575}body.is-mini{padding:0;overflow:hidden;background:transparent}.is-mini .cooked-gallery{max-width:none;margin:0}.is-mini .cooked-gallery-preview-empty{margin:0;padding:40px 16px;font-size:13px}</style>';
        echo '</head><body' . ( $mini ? ' class="is-mini"' : '' ) . '>';
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Shortcodes::gallery_preview_html(), or the escaped empty message above.
        echo '<script src="' . $asset( 'assets/vendor/photoswipe/photoswipe.umd.min.js' ) . '"></script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $asset().
        echo '<script src="' . $asset( 'assets/vendor/photoswipe/photoswipe-lightbox.umd.min.js' ) . '"></script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $asset().
        echo '<script src="' . $asset( 'assets/js/cooked-gallery.js' ) . '"></script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $asset().
        echo '</body></html>';
        // phpcs:enable WordPress.WP.EnqueuedResources
        exit;
    }

    /**
     * Attachment IDs for the gallery preview: at most 50 images the current user can read.
     *
     * @param string $items Comma-separated attachment IDs.
     * @return int[]
     */
    private static function gallery_preview_items( $items ) {
        $ids = [];
        foreach ( array_filter( array_map( 'absint', explode( ',', (string) $items ) ) ) as $id ) {
            if ( Functions::attachment_is_image( $id ) && current_user_can( 'read_post', $id ) ) {
                $ids[] = $id;
            }
            if ( count( $ids ) >= 50 ) {
                break;
            }
        }

        return $ids;
    }

    /**
     * Positive recipe IDs from a JSON array.
     *
     * @param string $json JSON array of IDs.
     * @return int[]
     */
    private static function recipe_ids_from_json( $json ) {
        if ( ! is_string( $json ) ) {
            return [];
        }

        $decoded = json_decode( $json, true );
        if ( ! is_array( $decoded ) || empty( $decoded ) ) {
            return [];
        }

        $ids = [];
        foreach ( $decoded as $rid ) {
            $safe_id = absint( $rid );
            if ( $safe_id ) {
                $ids[] = $safe_id;
            }
        }

        return $ids;
    }

    /**
     * Accepts only the supported importer names.
     *
     * @param string $import_type Importer name.
     * @return string
     */
    private static function sanitize_import_type( $import_type ) {
        if ( ! in_array( $import_type, [ 'delicious_recipes', 'wp_recipe_maker' ], true ) ) {
            return '';
        }
        return $import_type;
    }

    /**
     * Stops the request unless the nonce is valid and the user can edit Cooked settings.
     *
     * @param string $nonce_action Nonce action.
     * @return void
     */
    private static function require_settings_ajax( $nonce_action ) {
        check_ajax_referer( $nonce_action, 'nonce' );
        if ( ! current_user_can( 'edit_cooked_settings' ) ) {
            wp_die();
        }
    }

    /**
     * Whether the user can edit a post, and it is of the given type.
     *
     * @param int    $post_id   Post ID.
     * @param string $post_type Expected post type.
     * @return bool
     */
    private static function user_can_edit_post_of_type( $post_id, $post_type ) {
        return $post_type && get_post_type( $post_id ) === $post_type && current_user_can( 'edit_post', $post_id );
    }

    /**
     * The whole readme.txt changelog as HTML, for the What's New "View Full Changelog" modal.
     *
     * @since 2.0.0
     * @return void
     */
    public function full_changelog() {
        self::require_settings_ajax( 'cooked_full_changelog' );
        wp_send_json_success( [ 'html' => wp_kses_post( Functions::parse_readme_full_changelog() ) ] );
    }

    /**
     * Sends the IDs of Cooked Classic recipes still to migrate.
     *
     * @return void
     */
    public function get_migrate_ids() {
        self::require_settings_ajax( 'cooked_migrate_recipes' );

        // The cached list may hold recipes that were migrated or deleted since.
        $old_recipes = \Cooked_Migration::find_classic_recipes();
        echo is_array( $old_recipes ) ? wp_json_encode( $old_recipes ) : 'false';

        wp_die();
    }

    /**
     * Sends the IDs of recipes to import from another plugin.
     *
     * @return void
     */
    public function get_import_ids() {
        self::require_settings_ajax( 'cooked_import_recipes' );

        $import_type = isset( $_POST['import_type'] ) ? sanitize_key( wp_unslash( $_POST['import_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in require_settings_ajax().
        $import_type = self::sanitize_import_type( $import_type );
        $recipes     = [];

        if ( 'delicious_recipes' === $import_type ) {
            $args = [
                'post_type'      => 'recipe',
                'posts_per_page' => -1,
                'post_status'    => 'any',
                'fields'         => 'ids',
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only import lookup.
                    [
                        'key'     => 'delicious_recipes_metadata',
                        'compare' => 'EXISTS',
                    ],
                ],
            ];
        } elseif ( 'wp_recipe_maker' === $import_type ) {
            $args = [
                'post_type'      => 'wprm_recipe',
                'posts_per_page' => -1,
                'post_status'    => 'any',
                'fields'         => 'ids',
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only import lookup.
                    [
                        'key'     => 'wprm_type',
                        'value'   => 'food',
                        'compare' => '=',
                    ],
                ],
            ];
        } else {
            echo 'false';
            wp_die();
        }

        $_recipes = new \WP_Query( $args );

        if ( ! empty( $_recipes->posts ) ) {
            foreach ( $_recipes->posts as $rid ) {
                $recipes[] = $rid;
            }
        }

        if ( ! empty( $recipes ) ) {
            $total = count( $recipes );

            if ( $total > 0 ) {
                echo wp_json_encode( $recipes );
            } else {
                echo 'false';
            }
        } else {
            echo 'false';
        }

        wp_die();
    }

    /**
     * Migrates a batch of Cooked Classic recipes. The screen sends "more" with every batch but the last.
     *
     * @return void
     */
    public function migrate_recipes() {
        $bulk_amount = 10;

        self::require_settings_ajax( 'cooked_migrate_recipes' );

        $recipe_ids = self::recipe_ids_from_json( isset( $_POST['recipe_ids'] ) ? wp_unslash( $_POST['recipe_ids'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON decoded then absint in recipe_ids_from_json; nonce checked in require_settings_ajax().
        if ( empty( $recipe_ids ) ) {
            wp_die();
        }

        $leftover_recipe_ids = array_slice( $recipe_ids, $bulk_amount );
        $recipe_ids          = array_slice( $recipe_ids, 0, $bulk_amount );

        $done   = 0;
        $failed = 0;
        foreach ( $recipe_ids as $rid ) {
            if ( self::user_can_edit_post_of_type( $rid, 'cp_recipe' ) && self::migrate_recipe( $rid ) ) {
                ++$done;
            } else {
                ++$failed;
            }
        }

        $is_last_batch = empty( $leftover_recipe_ids ) && empty( $_POST['more'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in require_settings_ajax().
        if ( $is_last_batch ) {
            // Look again for recipes to migrate, so any that were skipped are still offered.
            \Cooked_Migration::find_classic_recipes();
        }

        self::send_batch_result( $leftover_recipe_ids, $done, $failed );
    }

    /**
     * Migrates one Cooked Classic recipe. Does nothing if it was already migrated.
     *
     * @since 2.0.0
     * @param int $rid Recipe ID.
     * @return bool Whether the recipe is in the current format.
     */
    private static function migrate_recipe( $rid ) {
        global $recipe_settings;

        $previous_recipe_settings = $recipe_settings;

        try {
            $new_settings = \Cooked_Recipes::get_settings( $rid );
            if ( empty( $new_settings ) ) {
                return false;
            }
            if ( ! empty( $new_settings['cooked_version'] ) ) {
                return true;
            }

            $new_settings['cooked_version'] = COOKED_VERSION;
            $recipe_excerpt                 = isset( $new_settings['excerpt'] ) && $new_settings['excerpt'] ? $new_settings['excerpt'] : get_the_title( $rid );

            // The shortcodes read this global and fall back to another recipe when it is empty.
            $recipe_settings = $new_settings;
            $seo_content     = apply_filters( 'cooked_seo_recipe_content', '[cooked-excerpt]<h2>' . __( 'Ingredients', 'cooked' ) . '</h2>[cooked-ingredients checkboxes=false]<h2>' . __( 'Directions', 'cooked' ) . '</h2>[cooked-directions numbers=false]' );
            $seo_content     = \Cooked_Recipe_Meta::render_seo_content( $seo_content, $new_settings );

            $updated = wp_update_post(
                [
                    'ID'           => $rid,
                    'post_excerpt' => wp_slash( $recipe_excerpt ),
                    'post_content' => wp_slash( $seo_content ),
                ]
            );

            // Saved last: the settings are what marks the recipe as migrated.
            return $updated && update_post_meta( $rid, '_recipe_settings', wp_slash( $new_settings ) );
        } catch ( \Throwable $e ) {
            self::log_batch_error( $rid, $e );
            return false;
        } finally {
            $recipe_settings = $previous_recipe_settings;
        }
    }

    /**
     * Logs an error that stopped one recipe from being migrated or imported.
     *
     * @since 2.0.0
     * @param int        $rid   Recipe ID.
     * @param \Throwable $error Error.
     * @return void
     */
    private static function log_batch_error( $rid, $error ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( sprintf( 'Cooked: Could not migrate or import recipe %d: %s', $rid, $error->getMessage() ) );
        }
    }

    /**
     * Sends the result of a migration or import batch.
     *
     * @since 2.0.0
     * @param int[]                   $remaining Recipe IDs from the request that did not fit in this batch.
     * @param int                     $done      Recipes completed in this batch.
     * @param int                     $failed    Recipes skipped or failed in this batch.
     * @param array<string, string[]> $extra     Other values to send.
     * @return void
     */
    private static function send_batch_result( $remaining, $done, $failed, $extra = [] ) {
        wp_send_json(
            [
                'remaining' => $remaining,
                'done'      => $done,
                'failed'    => $failed,
            ] + $extra
        );
    }

    /**
     * Imports a batch of recipes from another plugin. The screen sends "more" with every batch but the last.
     *
     * @return void
     */
    public function import_recipes() {
        self::require_settings_ajax( 'cooked_import_recipes' );

        $bulk_amount = 10;
        $recipe_ids  = self::recipe_ids_from_json( isset( $_POST['recipe_ids'] ) ? wp_unslash( $_POST['recipe_ids'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON decoded then absint in recipe_ids_from_json; nonce checked in require_settings_ajax().
        $import_type = isset( $_POST['import_type'] ) ? sanitize_key( wp_unslash( $_POST['import_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in require_settings_ajax().
        $import_type = self::sanitize_import_type( $import_type );

        if ( empty( $recipe_ids ) || ! $import_type ) {
            wp_die();
        }

        $expected_type       = 'delicious_recipes' === $import_type ? 'recipe' : 'wprm_recipe';
        $leftover_recipe_ids = array_slice( $recipe_ids, $bulk_amount );
        $recipe_ids          = array_slice( $recipe_ids, 0, $bulk_amount );

        $done     = 0;
        $failed   = 0;
        $warnings = [];
        foreach ( $recipe_ids as $rid ) {
            $ranges = self::user_can_edit_post_of_type( $rid, $expected_type ) ? self::import_recipe( $rid, $import_type ) : false;
            if ( false === $ranges ) {
                ++$failed;
                continue;
            }

            ++$done;
            if ( '' !== $ranges ) {
                $warnings[] = $ranges;
            }
        }

        // Failures in the earlier batches of this run, as counted by the import screen.
        $earlier_failures = isset( $_POST['failed'] ) ? absint( $_POST['failed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in require_settings_ajax().
        $is_last_batch    = empty( $leftover_recipe_ids ) && empty( $_POST['more'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in require_settings_ajax().
        if ( $is_last_batch && ! $failed && ! $earlier_failures ) {
            update_option( 'delicious_recipes' === $import_type ? 'cooked_delicious_recipes_imported' : 'cooked_wp_recipe_maker_imported', true );
        }

        self::send_batch_result( $leftover_recipe_ids, $done, $failed, [ 'warnings' => $warnings ] );
    }

    /**
     * Imports one recipe from another plugin.
     *
     * Importing a recipe again creates another copy on purpose: the import screen says so, and
     * skipping it would stop people from importing again after deleting or changing the first copy.
     *
     * @since 2.0.0
     * @param int    $rid         Source recipe ID.
     * @param string $import_type Importer name.
     * @return string|false The ingredients with a range as amount ('' without any), or false when it was not imported.
     */
    private static function import_recipe( $rid, $import_type ) {
        try {
            $result = 'delicious_recipes' === $import_type ? \Cooked_Delicious_Recipes::import_recipe( $rid ) : \Cooked_Recipe_Maker_Recipes::import_recipe( $rid );
            return $result['status'] ? (string) ( $result['ranges'] ?? '' ) : false;
        } catch ( \Throwable $e ) {
            self::log_batch_error( $rid, $e );
            return false;
        }
    }

    /**
     * Sends a page of recipe IDs for "Apply to All".
     *
     * @return void
     */
    public function get_recipe_ids() {
        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_save_default_bulk' ) || ! current_user_can( 'edit_cooked_default_template' ) ) {
            wp_die();
        }

        $args = [
            'post_type'      => 'cp_recipe',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
        ];

        $_recipe_ids = \Cooked_Recipes::get( $args, false, true );
        echo wp_json_encode( $_recipe_ids );
        wp_die();
    }

    /**
     * Sends the number of recipes for "Apply to All".
     *
     * @return void
     */
    public function get_recipe_count() {
        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_save_default_bulk' ) || ! current_user_can( 'edit_cooked_default_template' ) ) {
            wp_die();
        }

        $args = [
            'post_type'      => 'cp_recipe',
            'posts_per_page' => 1,
            'post_status'    => 'any',
            'fields'         => 'ids',
        ];

        $query = new \WP_Query( $args );
        wp_send_json_success( [ 'total' => $query->found_posts ] );
    }

    /**
     * Applies the default template to a batch of recipes, in the order of their IDs.
     *
     * Each batch starts after the last ID of the one before, so a recipe that is deleted or added
     * during the run does not shift the rest.
     *
     * @return void
     */
    public function save_default_bulk() {
        $per_page = 20;

        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_save_default_bulk' ) || ! current_user_can( 'edit_cooked_default_template' ) ) {
            wp_die();
        }

        if ( ! isset( $_POST['default_content'] ) ) {
            wp_send_json_error( [ 'message' => __( 'No default content provided.', 'cooked' ) ] );
        }

        if ( ! isset( $_POST['after_id'] ) ) {
            wp_send_json_error();
        }

        $after_id = absint( wp_unslash( $_POST['after_id'] ) );
        $content  = wp_kses_post( wp_unslash( $_POST['default_content'] ) );

        $args = [
            'post_type'      => 'cp_recipe',
            'posts_per_page' => $per_page,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'cooked_bulk'    => true,
        ];

        $after_last_id = function ( $where, $query ) use ( $after_id ) {
            global $wpdb;
            // Other plugins can run queries of their own during this one.
            return $query->get( 'cooked_bulk' ) ? $where . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after_id ) : $where;
        };

        add_filter( 'posts_where', $after_last_id, 10, 2 );
        try {
            $query = new \WP_Query( $args );
        } finally {
            remove_filter( 'posts_where', $after_last_id );
        }

        $recipe_ids = (array) $query->posts;
        $updated    = 0;
        $failed     = 0;
        $skipped    = 0;

        foreach ( $recipe_ids as $rid ) {
            $rid             = $rid instanceof \WP_Post ? $rid->ID : (int) $rid;
            $after_id        = $rid;
            $recipe_settings = get_post_meta( $rid, '_recipe_settings', true );
            if ( empty( $recipe_settings ) || ! is_array( $recipe_settings ) ) {
                // Saving only a template would hide a Cooked Classic recipe from the migration.
                ++$skipped;
                continue;
            }

            // update_post_meta() also returns false when nothing changes.
            $is_applied                 = isset( $recipe_settings['content'] ) && $content === $recipe_settings['content'];
            $recipe_settings['content'] = $content;
            if ( $is_applied || update_post_meta( $rid, '_recipe_settings', wp_slash( $recipe_settings ) ) ) {
                ++$updated;
            } else {
                ++$failed;
            }
        }

        wp_send_json_success(
            [
				'updated'   => $updated,
				'failed'    => $failed,
				'skipped'   => $skipped,
				'processed' => count( $recipe_ids ),
				'last_id'   => $after_id,
				'has_more'  => $query->found_posts > count( $recipe_ids ),
			]
        );
    }

    /**
     * Saves the default recipe template.
     *
     * @return void
     */
    public function save_default() {
        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_save_default' ) || ! current_user_can( 'edit_cooked_default_template' ) ) {
            wp_send_json_error();
        }

        if ( ! isset( $_POST['default_content'] ) ) {
            wp_send_json_error( [ 'message' => __( 'No default content provided.', 'cooked' ) ] );
        }

        $settings                    = \Cooked_Settings::build_settings();
        $settings['default_content'] = wp_kses_post( wp_unslash( $_POST['default_content'] ) );
        update_option( 'cooked_settings', $settings );

        wp_send_json_success();
    }

    /**
     * Sends the default recipe template, or the plugin's own when none was saved.
     *
     * @return void
     */
    public function load_default() {
        global $_cooked_settings;

        if ( ! check_ajax_referer( 'cooked_load_default', 'nonce', false ) || ! current_user_can( 'edit_cooked_recipes' ) ) {
            wp_send_json_error();
        }

        $default_content = isset( $_cooked_settings['default_content'] ) ? wp_unslash( $_cooked_settings['default_content'] ) : '';

        if ( '' === trim( (string) $default_content ) ) {
            $default_content = \Cooked_Recipes::default_content();
        }

        wp_send_json_success( [ 'content' => wp_kses_post( $default_content ) ] );
    }

    /**
     * Sends a recipe template's layout, for a recipe that is customized from it.
     *
     * @return void
     */
    public function get_template() {
        if ( ! check_ajax_referer( 'cooked_get_template', 'nonce', false ) || ! current_user_can( 'edit_cooked_recipes' ) ) {
            wp_send_json_error();
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with the keys of existing templates; sanitize_text_field() would strip percent-encoded keys.
        $key      = isset( $_POST['template'] ) && is_string( $_POST['template'] ) ? wp_unslash( $_POST['template'] ) : '';
        $template = \Cooked\Recipe\Templates::get( $key );
        if ( ! $template ) {
            wp_send_json_error();
        }

        wp_send_json_success( [ 'content' => wp_kses_post( $template['content'] ) ] );
    }

    /**
     * Handle CSV file upload
     *
     * @return void
     */
    public function upload_csv() {
        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_admin_import' ) || ! current_user_can( 'edit_cooked_settings' ) ) {
            wp_send_json_error( [ 'message' => __( 'You do not have permission to import recipes.', 'cooked' ) ] );
        }

        if ( ! isset( $_FILES['csv_file'] ) || ! isset( $_FILES['csv_file']['error'] ) || UPLOAD_ERR_OK !== (int) $_FILES['csv_file']['error'] ) {
            wp_send_json_error( [ 'message' => __( 'File upload failed.', 'cooked' ) ] );
        }

        $csv_name = isset( $_FILES['csv_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv_file']['name'] ) ) : '';
        if ( ! $csv_name ) {
            wp_send_json_error( [ 'message' => __( 'File upload failed.', 'cooked' ) ] );
        }
        $_FILES['csv_file']['name'] = $csv_name;

        // Validate file type.
        $file_type = wp_check_filetype( $csv_name );
        if ( 'csv' !== $file_type['ext'] ) {
            wp_send_json_error( [ 'message' => __( 'Invalid file type. Please upload a CSV file.', 'cooked' ) ] );
        }

        self::delete_stale_csv_imports();

        // Use WordPress upload handler, saving into the private import folder under a random
        // name rather than the public, date-based uploads folder.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        add_filter( 'upload_dir', [ __CLASS__, 'csv_import_upload_dir' ] );
        $upload = wp_handle_upload(
            $_FILES['csv_file'],
            [
				'test_form'                => false,
				'unique_filename_callback' => function () {
					return 'cooked-import-' . wp_generate_password( 20, false ) . '.csv';
				},
			]
        );
        remove_filter( 'upload_dir', [ __CLASS__, 'csv_import_upload_dir' ] );

        if ( isset( $upload['error'] ) ) {
            wp_send_json_error( [ 'message' => $upload['error'] ] );
        }
        self::protect_csv_import_dir();

        // Move the upload out of the uploads folder, into a cooked-csv-* file in the temp folder.
        $temp_file = wp_tempnam( 'cooked-csv-' );
        $copied    = is_string( $temp_file ) && '' !== $temp_file && copy( $upload['file'], $temp_file );
        wp_delete_file( $upload['file'] );

        $stored_path = $copied ? self::csv_import_file_path( $temp_file, get_temp_dir() ) : false;
        if ( ! $stored_path ) {
            if ( is_string( $temp_file ) && '' !== $temp_file ) {
                wp_delete_file( $temp_file );
            }
            wp_send_json_error( [ 'message' => __( 'File upload failed.', 'cooked' ) ] );
        }

        $transient_key = self::store_csv_import( $stored_path );
        if ( ! $transient_key ) {
            wp_send_json_error( [ 'message' => __( 'File upload failed.', 'cooked' ) ] );
        }

        wp_send_json_success( [ 'transient_key' => $transient_key ] );
    }

    /**
     * Stores the path of an uploaded CSV for processing. Deletes the file if that fails.
     *
     * @since 2.0.0
     * @param string $file_path The uploaded file.
     * @return string|false The transient key, or false on failure.
     */
    private static function store_csv_import( $file_path ) {
        $transient_key = 'cooked_csv_import_' . get_current_user_id() . '_' . time() . '_' . wp_generate_password( 12, false );
        if ( ! set_transient( $transient_key, $file_path, HOUR_IN_SECONDS ) ) {
            wp_delete_file( $file_path );
            return false;
        }

        return $transient_key;
    }

    /**
     * Claims an uploaded CSV, so that only one request can import it.
     *
     * @since 2.0.0
     * @param string $file_path The uploaded file.
     * @return string|false The claimed file's new path, or false if another request has it.
     */
    private static function claim_csv_import( $file_path ) {
        $claimed_path = dirname( $file_path ) . '/cooked-csv-processing-' . wp_generate_password( 20, false ) . '.tmp';

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- rename() is atomic; it warns when another request already moved the file.
        return @rename( $file_path, $claimed_path ) ? $claimed_path : false;
    }

    /**
     * The private folder that uploaded CSV imports wait in until they are processed.
     *
     * @since 2.0.0
     * @return string Absolute path, without a trailing slash.
     */
    private static function csv_import_dir() {
        $uploads = wp_upload_dir( null, false );
        return trailingslashit( $uploads['basedir'] ) . 'cooked-imports';
    }

    /**
     * Points the CSV upload at the private import folder (an upload_dir filter).
     *
     * @since 2.0.0
     * @param array<string, mixed> $dirs Upload directory data.
     * @return array<string, mixed>
     */
    public static function csv_import_upload_dir( $dirs ) {
        $dirs['subdir'] = '/cooked-imports';
        $dirs['path']   = $dirs['basedir'] . '/cooked-imports';
        $dirs['url']    = $dirs['baseurl'] . '/cooked-imports';
        return $dirs;
    }

    /**
     * Denies web access to the import folder (Apache) and hides its listing; the random
     * file names cover servers that ignore .htaccess.
     *
     * @since 2.0.0
     * @return void
     */
    private static function protect_csv_import_dir() {
        $dir = self::csv_import_dir();
        if ( ! file_exists( $dir . '/.htaccess' ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small static file in our own uploads folder.
            file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
        }
        if ( ! file_exists( $dir . '/index.php' ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small static file in our own uploads folder.
            file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
        }
    }

    /**
     * Deletes CSV uploads that were never processed (their transient lasts an hour).
     *
     * @since 2.0.0
     * @return void
     */
    private static function delete_stale_csv_imports() {
        $files = (array) glob( self::csv_import_dir() . '/*.csv' );

        $temp_dir = get_temp_dir();
        if ( is_string( $temp_dir ) && '' !== $temp_dir && is_dir( $temp_dir ) ) {
            $files = array_merge( $files, (array) glob( trailingslashit( $temp_dir ) . 'cooked-csv-*' ) );
        }

        foreach ( $files as $file ) {
            if ( ! $file || ! is_file( $file ) ) {
                continue;
            }
            $mtime = filemtime( $file );
            if ( false !== $mtime && $mtime < time() - HOUR_IN_SECONDS ) {
                wp_delete_file( $file );
            }
        }
    }

    /**
     * Whether a transient key names one of this user's CSV uploads.
     *
     * @since 2.0.0
     * @param mixed $key     The transient key.
     * @param int   $user_id The current user.
     * @return bool
     */
    private static function is_csv_import_transient_key( $key, $user_id ) {
        $user_id = (int) $user_id;
        if ( $user_id < 1 || ! is_string( $key ) || '' === $key ) {
            return false;
        }

        return 1 === preg_match( '/^cooked_csv_import_' . $user_id . '_\d+_[A-Za-z0-9]{12}$/', $key );
    }

    /**
     * The real path of a cooked-csv-* file directly inside the temp folder, or false.
     *
     * @since 2.0.0
     * @param mixed $file_path The stored path.
     * @param mixed $temp_dir  The temp folder.
     * @return string|false
     */
    private static function csv_import_file_path( $file_path, $temp_dir ) {
        if ( ! is_string( $file_path ) || ! is_string( $temp_dir ) || '' === $temp_dir ) {
            return false;
        }

        $real_dir  = realpath( $temp_dir );
        $real_file = realpath( $file_path );
        if ( ! $real_dir || ! $real_file || ! is_file( $real_file ) ) {
            return false;
        }

        $real_dir  = rtrim( str_replace( '\\', '/', $real_dir ), '/' );
        $real_file = str_replace( '\\', '/', $real_file );
        if ( dirname( $real_file ) !== $real_dir || 0 !== strpos( basename( $real_file ), 'cooked-csv-' ) ) {
            return false;
        }

        return $real_file;
    }

    /**
     * Process CSV file and import recipes
     *
     * @return void
     */
    public function process_csv() {
        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_admin_import' ) || ! current_user_can( 'edit_cooked_settings' ) ) {
            wp_send_json_error( [ 'message' => __( 'You do not have permission to import recipes.', 'cooked' ) ] );
        }

        $transient_key = isset( $_POST['transient_key'] ) ? sanitize_text_field( wp_unslash( $_POST['transient_key'] ) ) : '';

        // Only this user's own upload, and only a cooked-csv-* file in the temp folder: the
        // file is parsed and then deleted.
        $file_path = self::is_csv_import_transient_key( $transient_key, get_current_user_id() ) ? self::csv_import_file_path( get_transient( $transient_key ), get_temp_dir() ) : false;
        $file_path = $file_path ? self::claim_csv_import( $file_path ) : false;

        if ( ! $file_path ) {
            wp_send_json_error( [ 'message' => __( 'CSV file not found. Please upload again.', 'cooked' ) ] );
        }

        delete_transient( $transient_key );

        try {
            $results = \Cooked_CSV_Import::import_from_file( $file_path );
        } finally {
            if ( file_exists( $file_path ) ) {
                wp_delete_file( $file_path );
            }
        }

        if ( $results['success'] > 0 ) {
            wp_send_json_success(
                [
					'message'  => sprintf(
						/* translators: %d: number of recipes imported */
						__( 'Successfully imported %d recipe(s).', 'cooked' ),
						$results['success']
					),
					'success'  => $results['success'],
					'total'    => $results['total'],
					'errors'   => $results['errors'],
					'warnings' => $results['warnings'],
				]
            );
        } else {
            wp_send_json_error(
                [
					'message' => __( 'No recipes were imported.', 'cooked' ),
					'errors'  => $results['errors'],
				]
            );
        }
    }

    /**
     * Whether the visitor may parse Bulk Add lines: any logged-in user (Cooked Pro's
     * front-end form), or a guest while Pro's guest submissions are on.
     *
     * @return bool
     */
    private static function current_user_can_parse_bulk_ingredients() {
        if ( is_user_logged_in() ) {
            return true;
        }

        return class_exists( 'Cooked_Add_Recipe' ) && \Cooked_Add_Recipe::guest_mode_active();
    }

    /**
     * Caps Bulk Add input to bound the regex work: false for more than 300 lines, and each
     * line cut to 500 characters.
     *
     * @param mixed $lines The posted lines.
     * @return array<int|string, string>|false
     */
    private static function limit_bulk_ingredient_lines( $lines ) {
        if ( ! is_array( $lines ) || count( $lines ) > 300 ) {
            return false;
        }

        $limited = [];
        foreach ( $lines as $index => $line ) {
            $limited[ $index ] = is_string( $line ) ? mb_substr( $line, 0, 500 ) : '';
        }

        return $limited;
    }

    /**
     * Parses Bulk Add lines into ingredients (amount, unit, name). A line that starts with a range,
     * such as "2-3 cloves garlic", stays whole as the name and is marked with `range`.
     *
     * @return void
     */
    public function parse_bulk_ingredients() {
        $nonce = isset( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_bulk_add' ) || ! self::current_user_can_parse_bulk_ingredients() ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', 'cooked' ) ] );
        }

        $lines = isset( $_POST['lines'] ) ? wp_unslash( (array) $_POST['lines'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each line is sanitize_text_field'd below.
        $lines = self::limit_bulk_ingredient_lines( $lines );

        if ( false === $lines ) {
            wp_send_json_error( [ 'message' => __( 'Please paste fewer lines at a time.', 'cooked' ) ] );
        }

        if ( empty( $lines ) ) {
            wp_send_json_error( [ 'message' => __( 'No ingredients provided.', 'cooked' ) ] );
        }

        $measurements = \Cooked_Measurements::get();

        $variations_map = [];
        foreach ( $measurements as $key => $m ) {
            if ( ! empty( $m['variations'] ) ) {
                foreach ( $m['variations'] as $variation ) {
                    $variations_map[ $variation ] = $key;
                }
            }
        }

        // Sort variations longest-first to avoid partial matches.
        $variation_strings = array_keys( $variations_map );
        usort(
            $variation_strings,
            function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
        );

        $escaped = array_map(
            function ( $v ) {
                return preg_quote( $v, '/' );
            },
            $variation_strings
        );

        $units_pattern = '/^(' . implode( '|', $escaped ) . ')\.?(?:\s*([,;:])\s*|\s+)/iu';

        $fractions    = \Cooked_Measurements::get_fraction_array();
        $fraction_map = [];
        foreach ( $fractions['fractions_a'] as $key => $symbols ) {
            $fraction_map[ $symbols[0] ] = $fractions['fractions_b'][ $key ];
        }

        $parsed = [];

        foreach ( $lines as $index => $line ) {
            // Do not use Cooked_Functions::sanitize_text_field() here — it runs htmlentities() and turns
            // Unicode like en dash or ½ into &ndash; / &frac12;, which breaks parsing and leaks into output.
            $line = is_string( $line ) ? $line : '';
            $line = html_entity_decode( $line, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $line = trim( sanitize_text_field( $line ) );

            if ( '' === $line ) {
                $parsed[ $index ] = [
					'amount'      => '',
					'measurement' => '',
					'name'        => '',
				];
                continue;
            }

            $raw         = $line;
            $amount      = '';
            $measurement = '';

            $raw = str_replace( "\xE2\x81\x84", '/', $raw );

            // "1½" must become "1 1/2", not "11/2".
            foreach ( $fraction_map as $symbol => $replacement ) {
                $raw = (string) preg_replace( '/(\d)' . preg_quote( $symbol, '/' ) . '/u', '$1 ' . $replacement, $raw );
            }
            foreach ( $fraction_map as $symbol => $replacement ) {
                $raw = str_replace( $symbol, $replacement, $raw );
            }

            // En dash (U+2013) and em dash (U+2014) are for ranges like "2–3".
            $amount_regex = '/^\s*([\d][\s\/\-\d.,\x{2013}\x{2014}]*)\s*/u';
            if ( preg_match( $amount_regex, $raw, $match ) ) {
                $amount = trim( $match[1] );
                $raw    = trim( substr( $raw, strlen( $match[0] ) ) );
            }

            if ( \Cooked_Measurements::is_range( $amount ) ) {
                $parsed[ $index ] = [
                    'amount'      => '',
                    'measurement' => '',
                    'name'        => $line,
                    'range'       => true,
                ];
                continue;
            }

            if ( preg_match( $units_pattern, $raw, $match ) ) {
                $unit = (string) \Cooked_Measurements::match( $match[1], $measurements );

                // "2 cloves, minced" names the ingredient itself, "2 cups, flour" does not.
                if ( empty( $match[2] ) || ! in_array( $unit, [ 'stick', 'clove', 'jar', 'can' ], true ) ) {
                    $measurement = $unit;
                    $raw         = trim( substr( $raw, strlen( $match[0] ) ) );
                }
            }

            $name = trim( $raw );

            if ( ! $name ) {
                $amount      = '';
                $measurement = '';
                $name        = trim( $line );
            }

            $parsed[ $index ] = [
                'amount'      => $amount,
                'measurement' => $measurement,
                'name'        => $name,
            ];
        }

        wp_send_json_success( [ 'parsed' => $parsed ] );
    }
}
