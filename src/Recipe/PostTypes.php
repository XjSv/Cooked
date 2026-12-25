<?php
/**
 * Post Types
 *
 * @package     Cooked
 * @subpackage  Post Types
 * @since       1.0.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PostTypes Class
 *
 * This class handles the post type creation.
 *
 * @since 1.0.0
 */
class PostTypes {

    /**
     * Registers the recipe post type hooks.
     */
    public function __construct() {
        register_activation_hook( COOKED_PLUGIN_FILE, [ &$this, 'activation' ] );
        register_deactivation_hook( COOKED_PLUGIN_FILE, [ 'Cooked_Post_Types', 'deactivation' ] );

        add_action( 'init', [ &$this, 'init' ] );
        add_action( 'admin_init', [ &$this, 'init_roles' ] );
        // Priority 20 runs after WordPress has created the site's tables and default roles.
        add_action( 'wp_initialize_site', [ __CLASS__, 'init_new_site_roles' ], 20 );
        add_action( 'after_setup_theme', [ &$this, 'image_sizes' ] );
        add_action( 'wp_head', [ &$this, 'cooked_meta_tags' ], 5 );
        add_action( 'manage_cp_recipe_posts_custom_column', [ &$this, 'custom_columns_data' ], 10, 2 );

        add_filter( 'enter_title_here', [ &$this, 'change_new_recipe_title' ] );
        add_filter( 'query_vars', [ &$this, 'add_query_vars_filter' ] );
        add_filter( 'request', [ __CLASS__, 'drop_array_query_vars' ] );
        add_filter( 'rest_pre_dispatch', [ $this, 'restrict_recipe_rest' ], 10, 3 );
        add_filter( 'manage_cp_recipe_posts_columns', [ &$this, 'custom_columns' ] );
        add_filter( 'nav_menu_css_class', [ &$this, 'cooked_nav_classes' ], 10, 2 );
        add_filter( 'redirect_canonical', [ &$this, 'disable_canonical_redirect' ] );

        // Runs before redirect_canonical().
        add_action( 'template_redirect', [ __CLASS__, 'handle_archive_request' ], 5 );

        // Taxonomy Titles.
        add_filter( 'document_title_parts', [ &$this, 'category_document_title' ] );
        add_filter( 'the_title', [ &$this, 'taxonomy_page_title' ], 10, 2 );
        add_filter( 'wp_title', [ &$this, 'taxonomy_meta_title' ], 10 );

        // Each pair of hooks always runs together, also when a menu location is empty.
        add_filter( 'pre_wp_setup_nav_menu_item', [ &$this, 'disable_taxonomy_page_title' ] );
        add_filter( 'wp_setup_nav_menu_item', [ &$this, 'enable_taxonomy_page_title' ] );
        add_filter( 'wp_nav_menu_objects', [ &$this, 'disable_taxonomy_page_title' ] );
        add_filter( 'wp_nav_menu_items', [ &$this, 'enable_taxonomy_page_title' ] );
        add_filter( 'wp_list_pages_excludes', [ &$this, 'disable_taxonomy_page_title' ] );
        add_filter( 'wp_list_pages', [ &$this, 'enable_taxonomy_page_title' ] );

        // Add a post display state for special pages.
        add_filter( 'display_post_states', [ &$this, 'add_display_post_states' ], 10, 2 );
    }

    /**
     * Stops the category title replacing page titles inside navigation menus and page lists.
     *
     * @param mixed $value Filtered value.
     * @return mixed
     */
    public function disable_taxonomy_page_title( $value ) {
        remove_filter( 'the_title', [ &$this, 'taxonomy_page_title' ], 10 );
        return $value;
    }

    /**
     * Restores the category page title after a navigation menu or page list.
     *
     * @param mixed $value Filtered value.
     * @return mixed
     */
    public function enable_taxonomy_page_title( $value ) {
        add_filter( 'the_title', [ &$this, 'taxonomy_page_title' ], 10, 2 );
        return $value;
    }

    /**
     * Shows the recipe category's name as the Browse page title on category URLs.
     *
     * @param string $title Post title.
     * @param int    $id    Post ID.
     * @return string
     */
    public function taxonomy_page_title( $title = '', $id = 0 ) {
        if ( is_admin() ) {
			return $title;
        }

        global $wp_query, $post, $_cooked_settings;
        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();

        if ( $browse_page_id && is_page( $browse_page_id ) && (int) $id === (int) $browse_page_id && isset( $wp_query->query['cp_recipe_category'] ) && taxonomy_exists( 'cp_recipe_category' ) && term_exists( $wp_query->query['cp_recipe_category'], 'cp_recipe_category' ) ) :
            $cooked_term = get_term_by( 'slug', $wp_query->query['cp_recipe_category'], 'cp_recipe_category' );
            return $cooked_term ? $cooked_term->name : $title;
        endif;

        return $title;
    }

    /**
     * Uses the recipe category's name in the document title on category URLs.
     *
     * @param string $title Document title.
     * @return string
     */
    public function taxonomy_meta_title( $title = '' ) {
        global $wp_query, $post, $_cooked_settings;
        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();

        if ( $browse_page_id && is_page( $browse_page_id ) && (int) $post->ID === (int) $browse_page_id && isset( $wp_query->query['cp_recipe_category'] ) && taxonomy_exists( 'cp_recipe_category' ) && term_exists( $wp_query->query['cp_recipe_category'], 'cp_recipe_category' ) ) :
            $cooked_term = get_term_by( 'slug', $wp_query->query['cp_recipe_category'], 'cp_recipe_category' );
            return $cooked_term ? $cooked_term->name : $title;
        endif;

        return $title;
    }

    /**
     * Adds the featured image column to the recipe list.
     *
     * @param array<string, string> $columns List table columns.
     * @return array<string, string>
     */
    public function custom_columns( $columns ) {
            $new_columns = [];
        foreach ( $columns as $key => $val ) :
            $new_columns[ $key ] = $val;
            if ( 'cb' === $key ) :
                $new_columns['featured_image'] = __( 'Photo', 'cooked' );
            endif;
        endforeach;
        return $new_columns;
    }

    /**
     * Outputs the featured image column.
     *
     * @param string $column  Column key.
     * @param int    $post_id Recipe ID.
     * @return void
     */
    public function custom_columns_data( $column, $post_id ) {
        if ( 'featured_image' === $column ) :
            echo '<span class="cooked-admin-recipes-list-image">';
                echo wp_kses_post( get_the_post_thumbnail( $post_id, 'thumbnail' ) );
            echo '</span>';
        endif;
    }

    /**
     * Fixes menu highlighting on recipe and Browse pages.
     *
     * @param array<int, string> $classes Menu item classes.
     * @param \WP_Post           $item    Menu item.
     * @return array<int, string>
     */
    public static function cooked_nav_classes( $classes, $item ) {
        global $_cooked_settings;
        $blog_page_id   = get_option( 'page_for_posts', false );
        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();
        $object_id      = isset( $item->object_id ) ? (int) $item->object_id : 0;

        if ( ( is_post_type_archive( 'cp_recipe' ) || is_singular( 'cp_recipe' ) )
            && $object_id === (int) $blog_page_id ) {
            $classes = array_diff( $classes, [ 'current_page_parent' ] );
        }

        if ( ( is_post_type_archive( 'cp_recipe' ) || is_singular( 'cp_recipe' ) )
            && $object_id === (int) $browse_page_id && is_array( $classes ) && ! in_array( 'current_page_parent', $classes, true ) ) {
            $classes[] = 'current_page_parent';
        }

        return $classes;
    }

    /**
     * Returns the category whose title and meta tags the current page gets, if there is one.
     *
     * Only the browse page and the category's own archive show a category. Any other page can
     * carry the query var too.
     *
     * @return \WP_Term|false
     */
    private static function meta_tags_category() {
        global $_cooked_settings, $wp_query;

        if ( ! empty( $_cooked_settings['advanced'] ) && in_array( 'disable_meta_tags', $_cooked_settings['advanced'], true ) ) {
            return false;
        }

        if ( ! isset( $wp_query->query['cp_recipe_category'] ) || ! taxonomy_exists( 'cp_recipe_category' ) || ! term_exists( $wp_query->query['cp_recipe_category'], 'cp_recipe_category' ) ) {
            return false;
        }

        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();

        if ( ! ( $browse_page_id && is_page( $browse_page_id ) ) && ! is_tax( 'cp_recipe_category' ) ) {
            return false;
        }

        $cooked_term = get_term_by( 'slug', $wp_query->query['cp_recipe_category'], 'cp_recipe_category' );

        return $cooked_term && $cooked_term->name ? $cooked_term : false;
    }

    /**
     * Prints Open Graph and description meta tags for recipes.
     *
     * @return void
     */
    public static function cooked_meta_tags() {
        global $_cooked_settings;

        if ( isset( $_cooked_settings['advanced'] ) && ! empty( $_cooked_settings['advanced'] ) && in_array( 'disable_meta_tags', $_cooked_settings['advanced'], true ) ) {
            return;
        }

        $cooked_term = self::meta_tags_category();

        // Browse page.
        if ( $cooked_term ) {
            ?>
            <meta name="description" content="<?php echo esc_attr( $cooked_term->description ); ?>">
            <meta property="og:title" content="<?php echo esc_attr( $cooked_term->name ); ?>">
            <meta property="og:description" content="<?php echo esc_attr( $cooked_term->description ); ?>">
            <?php
        }

        // Single recipe.
        $post = get_post();
        if ( $post && 'cp_recipe' === $post->post_type ) {
            ob_start();

            $recipe          = $post;
            $recipe_settings = \Cooked_Recipes::get( $post->ID, true );
            $image_url       = false;

            if ( has_post_thumbnail( $recipe ) ) {
                $image_url = get_the_post_thumbnail_url( $recipe, 'cooked-large' );
            }

            $description = '';
            $can_view    = \Cooked_Recipes::visitor_can_view( $post->ID );
            if ( $can_view && ! empty( $recipe_settings['seo_description'] ) ) :
                $description = wp_strip_all_tags( (string) preg_replace( '~(?:\[/?)[^/\]]+/?\]~s', '', wp_specialchars_decode( $recipe_settings['seo_description'], ENT_QUOTES ) ) );
            elseif ( $can_view && ! empty( $recipe_settings['excerpt'] ) ) :
                $description = wp_strip_all_tags( (string) preg_replace( '~(?:\[/?)[^/\]]+/?\]~s', '', $recipe_settings['excerpt'] ) );
            elseif ( ! empty( $recipe_settings['title'] ) ) :
                $description = $recipe_settings['title'];
            endif;
            ?>

            <meta name="description" content="<?php echo esc_attr( $description ); ?>">
            <meta property="og:type" content="website">
            <meta property="og:title" content="<?php echo esc_attr( $post->post_title ); ?>">
            <meta property="og:description" content="<?php echo esc_attr( $description ); ?>">
            <meta property="og:image" content="<?php echo esc_url( (string) $image_url ); ?>">
            <meta property="og:locale" content="<?php echo esc_attr( get_locale() ); ?>">
            <meta property="og:url" content="<?php echo esc_url( (string) get_permalink( $post ) ); ?>">
            <?php

            echo wp_kses(
                (string) ob_get_clean(),
                [
					'meta' => [
						'name'     => true,
						'content'  => true,
						'property' => true,
					],
				]
            );
        }
    }

    /**
     * Registers Cooked's query variables.
     *
     * @param array<int, string> $vars Public query variables.
     * @return array<int, string>
     */
    public static function add_query_vars_filter( $vars ) {
        $vars[] = 'servings';
        $vars[] = 'measurement_system';
        $vars[] = 'cooked_category_filter';
        $vars[] = 'cooked_print';

        return $vars;
    }

    /**
     * Ignores array values for Cooked's single-value query variables.
     *
     * @since 2.0.0
     * @param array<string, mixed> $query_vars Requested query variables.
     * @return array<string, mixed>
     */
    public static function drop_array_query_vars( $query_vars ) {
        $single_vars = [ 'cooked_search_s', 'cooked_browse_sort_by', 'cp_recipe_category', 'recipe_author', 'servings', 'measurement_system', 'cooked_print' ];

        foreach ( $single_vars as $var ) {
            if ( isset( $query_vars[ $var ] ) && is_array( $query_vars[ $var ] ) ) {
                unset( $query_vars[ $var ] );
            }
        }

        return $query_vars;
    }

    /**
     * With public recipes disabled, the REST recipe routes are refused to anyone who can't
     * edit recipes (the post type stays in REST for the editor).
     *
     * @since 1.17.0
     * @param mixed            $result  Response to replace the requested one, or null.
     * @param \WP_REST_Server  $server  REST server.
     * @param \WP_REST_Request $request The request.
     * @return mixed
     */
    public function restrict_recipe_rest( $result, $server, $request ) {
        if ( null !== $result || ! self::public_recipes_disabled() ) {
            return $result;
        }

        // WordPress matches REST routes case-insensitively, so /wp/v2/Cooked_Recipe reaches the
        // same controller.
        $route = strtolower( (string) $request->get_route() );
        if ( '/wp/v2/cooked_recipe' !== $route && 0 !== strpos( $route, '/wp/v2/cooked_recipe/' ) ) {
            return $result;
        }

        if ( current_user_can( 'edit_cooked_recipes' ) ) {
            return $result;
        }

        return new \WP_Error(
            'rest_cannot_view',
            __( 'Sorry, you are not allowed to view recipes.', 'cooked' ),
            [ 'status' => rest_authorization_required_code() ]
        );
    }

    /**
     * Whether "Disable Public Recipes" is on.
     *
     * @since 1.17.0
     * @return bool
     */
    public static function public_recipes_disabled() {
        return \Cooked_Recipes::public_recipes_disabled();
    }

    /**
     * Uses the category name in the document title.
     *
     * @since 2.0.0
     * @param array<string, string> $parts Document title parts.
     * @return array<string, string>
     */
    public function category_document_title( $parts ) {
        $cooked_term = self::meta_tags_category();

        if ( ! $cooked_term ) {
            return $parts;
        }

        $parts['title'] = esc_html( $cooked_term->name );

        // The front page has the site's tagline instead of its name.
        if ( isset( $parts['tagline'] ) ) {
            unset( $parts['tagline'] );
            $parts['site'] = get_bloginfo( 'name', 'display' );
        }

        return $parts;
    }

    /**
     * Formerly removed WordPress's title tag on category pages. The title is now set by category_document_title().
     *
     * @deprecated 2.0.0
     * @return void
     */
    public function remove_default_title_tag() {
        _deprecated_function( 'Cooked_Post_Types::remove_default_title_tag', '2.0.0' );
    }

    /**
     * Sets up roles and flushes rewrite rules on activation.
     *
     * @return void
     */
    public static function activation() {
        self::init();
        self::init_roles();
        flush_rewrite_rules();

        // Activating the plugin again retries an update that failed too often.
        delete_option( \Cooked_Updates::ATTEMPTS_OPTION );
    }

    /**
     * Flushes rewrite rules on deactivation.
     *
     * @param bool $network_wide Whether the plugin is deactivated for the whole network.
     * @return void
     */
    public static function deactivation( $network_wide = false ) {
        if ( ! is_multisite() || ! $network_wide ) {
            delete_option( 'rewrite_rules' );
            return;
        }

        $site_ids = get_sites(
            [
                'fields' => 'ids',
                'number' => 0,
            ]
        );
        foreach ( $site_ids as $site_id ) {
            delete_blog_option( $site_id, 'rewrite_rules' );
        }
    }

    /**
     * Adds the Recipe Editor role and Cooked capabilities.
     *
     * @return void
     */
    public static function init_roles() {
        // Clean up for any old caps or caps that were inserted incorrectly.
        $role_object = get_role( 'subscriber' );
        if ( $role_object ) {
            if ( $role_object->has_cap( 'edit_cp_recipes' ) ) {
                \Cooked_Roles::clean_caps();
            }
        }

        \Cooked_Roles::add_roles();
        \Cooked_Roles::add_caps();
    }

    /**
     * Sets up the roles of a new site when Cooked is active for its network.
     *
     * @since 2.0.0
     * @param \WP_Site $new_site The new site.
     * @return void
     */
    public static function init_new_site_roles( $new_site ) {
        $network_active = get_network_option( $new_site->network_id, 'active_sitewide_plugins', [] );
        if ( ! is_array( $network_active ) || ! isset( $network_active[ plugin_basename( COOKED_PLUGIN_FILE ) ] ) ) {
            return;
        }

        switch_to_blog( $new_site->id );
        self::init_roles();
        restore_current_blog();
    }

    /**
     * Registers the recipe post type and its rewrite rules.
     *
     * @return void
     */
    public static function init() {
        $_cooked_settings   = \Cooked_Settings::get();
        $_cooked_taxonomies = \Cooked_Taxonomies::get();

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only Settings API query vars.
        $page             = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $settings_updated = isset( $_GET['settings-updated'] ) ? rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) ) : false;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        // Security check: Only allow settings update from admin area with proper permissions.
        if ( $settings_updated && is_admin() && current_user_can( 'manage_options' ) && 'cooked_settings' === $page ) {
            // Recipe Permalink.
            $permalink_parts = explode( '/', (string) ( $_cooked_settings['recipe_permalink'] ?? '' ) );
            if ( isset( $permalink_parts[1] ) ) :
                foreach ( $permalink_parts as $key => $part ) :
                    $part                    = sanitize_title_with_dashes( $part, '', 'save' );
                    $permalink_parts[ $key ] = sanitize_title_with_dashes( $part, '', 'save' );
                endforeach;
                $recipe_permalink = implode( '/', $permalink_parts );
            else :
                $recipe_permalink = sanitize_title_with_dashes( (string) ( $_cooked_settings['recipe_permalink'] ?? '' ), '', 'save' );
            endif;

            // Recipe Author Permalink.
            $permalink_parts = explode( '/', (string) ( $_cooked_settings['recipe_author_permalink'] ?? '' ) );
            if ( isset( $permalink_parts[1] ) ) :
                foreach ( $permalink_parts as $key => $part ) :
                    $part                    = sanitize_title_with_dashes( $part, '', 'save' );
                    $permalink_parts[ $key ] = sanitize_title_with_dashes( $part, '', 'save' );
                endforeach;
                $recipe_author_permalink = implode( '/', $permalink_parts );
            else :
                $recipe_author_permalink = sanitize_title_with_dashes( (string) ( $_cooked_settings['recipe_author_permalink'] ?? '' ), '', 'save' );
            endif;

            // Recipe Category Permalink.
            $permalink_parts = explode( '/', (string) ( $_cooked_settings['recipe_category_permalink'] ?? '' ) );
            if ( isset( $permalink_parts[1] ) ) :
                foreach ( $permalink_parts as $key => $part ) :
                    $part                    = sanitize_title_with_dashes( $part, '', 'save' );
                    $permalink_parts[ $key ] = sanitize_title_with_dashes( $part, '', 'save' );
                endforeach;
                $recipe_category_permalink = implode( '/', $permalink_parts );
            else :
                $recipe_category_permalink = sanitize_title_with_dashes( (string) ( $_cooked_settings['recipe_category_permalink'] ?? '' ), '', 'save' );
            endif;

            $taxonomy_settings_update = apply_filters(
                'cooked_taxonomy_settings_update',
                [
					'recipe_permalink'          => ( ! $_cooked_settings['recipe_permalink'] ? 'recipes' : $recipe_permalink ),
					'recipe_author_permalink'   => ( ! $_cooked_settings['recipe_author_permalink'] || 'author' === $_cooked_settings['recipe_author_permalink'] ? 'recipe-author' : $recipe_author_permalink ),
					'recipe_category_permalink' => ( ! $_cooked_settings['recipe_category_permalink'] ? 'recipe-category' : $recipe_category_permalink ),
				]
            );

            foreach ( $taxonomy_settings_update as $setting_key => $setting_value ) {
                $_cooked_settings[ $setting_key ] = $setting_value;
            }

            update_option( 'cooked_settings', $_cooked_settings );
            update_option( 'cooked_settings_saved', true );

            flush_rewrite_rules();
        }

        global $cooked_taxonomies_for_menu;

        // Register taxonomies first (only once).
        if ( ! empty( $_cooked_taxonomies ) ) {
            foreach ( $_cooked_taxonomies as $slug => $args ) {
                register_taxonomy( $slug, [ 'cp_recipe' ], $args );
                add_rewrite_tag( "%{$slug}%", '([^/]+)' );

                $cooked_taxonomies_for_menu[] = [
                    'menu'       => 'cooked_recipes_menu',
                    'name'       => $args['labels']['menu_name'],
                    'capability' => 'manage_categories',
                    'url'        => 'edit-tags.php?taxonomy=' . $slug . '&post_type=cp_recipe',
                ];
            }
        }

        // Get all browse page translations (including default).
        $browse_pages = \Cooked_Multilingual::get_all_browse_pages();

        // Create rewrite rules for each browse page translation.
        foreach ( $browse_pages as $lang => $page_data ) {
            self::add_browse_page_rewrite_rules( $page_data['id'], $page_data['slug'], $_cooked_taxonomies );
        }

        add_rewrite_tag( '%cooked_search_s%', '([^&]+)' );
        add_rewrite_tag( '%cooked_browse_sort_by%', '([^&]+)' );

        $post_types = self::get();
        if ( ! empty( $post_types ) ) {
            foreach ( $post_types as $slug => $args ) {
                $slug = sanitize_key( $slug );
                if ( '' === $slug ) {
                    continue;
                }
                register_post_type( $slug, $args );
            }
        }
    }

    /**
     * Add rewrite rules for a specific browse page
     *
     * @param int                                 $page_id    The browse page ID.
     * @param string|null                         $page_slug  The browse page slug/path (empty string for homepage, null if invalid).
     * @param array<string, array<string, mixed>> $taxonomies The registered taxonomies.
     * @return void
     */
    private static function add_browse_page_rewrite_rules( $page_id, $page_slug, $taxonomies ) {
        // Page ID is required, but slug can be empty string (for homepage).
        if ( ! $page_id || null === $page_slug ) {
            return;
        }

        // Get base path - either parent page slug or empty (for homepage).
        $base_path = '' !== $page_slug ? $page_slug . '/' : '';

        // Add taxonomy rewrite rules.
        if ( ! empty( $taxonomies ) ) {
            foreach ( $taxonomies as $slug => $args ) {
                // Taxonomy search sort pagination.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/search/([^/]*)/sort/([^/]*)/page/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&' . $slug . '=$matches[1]&cooked_search_s=$matches[2]&cooked_browse_sort_by=$matches[3]&paged=$matches[4]',
                    'top'
                );

                // Taxonomy search sort.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/search/([^/]*)/sort/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&' . $slug . '=$matches[1]&cooked_search_s=$matches[2]&cooked_browse_sort_by=$matches[3]',
                    'top'
                );

                // Taxonomy sort pagination.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/sort/([^/]*)/page/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&' . $slug . '=$matches[1]&cooked_browse_sort_by=$matches[2]&paged=$matches[3]',
                    'top'
                );

                // Taxonomy sort.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/sort/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&' . $slug . '=$matches[1]&cooked_browse_sort_by=$matches[2]',
                    'top'
                );

                // Taxonomy search.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/search/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&' . $slug . '=$matches[1]&cooked_search_s=$matches[2]',
                    'top'
                );

                // Taxonomy pagination.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/page/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&paged=$matches[2]&' . $slug . '=$matches[1]',
                    'top'
                );

                // Taxonomy.
                add_rewrite_rule(
                    '^' . $base_path . $args['rewrite']['slug'] . '/([^/]*)/?',
                    'index.php?page_id=' . $page_id . '&' . $slug . '=$matches[1]',
                    'top'
                );
            }
        }

        // Search sort pagination.
        add_rewrite_rule(
            '^' . $base_path . 'search/([^/]*)/sort/([^/]*)/page/([^/]*)/?',
            'index.php?page_id=' . $page_id . '&cooked_search_s=$matches[1]&cooked_browse_sort_by=$matches[2]&paged=$matches[3]',
            'top'
        );

        // Search sort.
        add_rewrite_rule(
            '^' . $base_path . 'search/([^/]*)/sort/([^/]*)/?',
            'index.php?page_id=' . $page_id . '&cooked_search_s=$matches[1]&cooked_browse_sort_by=$matches[2]',
            'top'
        );

        // Sort Pagination.
        add_rewrite_rule(
            '^' . $base_path . 'sort/([^/]*)/page/([^/]*)/?',
            'index.php?page_id=' . $page_id . '&cooked_browse_sort_by=$matches[1]&paged=$matches[2]',
            'top'
        );

        // Sort.
        add_rewrite_rule(
            '^' . $base_path . 'sort/([^/]*)/?',
            'index.php?page_id=' . $page_id . '&cooked_browse_sort_by=$matches[1]',
            'top'
        );

        // Search.
        add_rewrite_rule(
            '^' . $base_path . 'search/([^/]*)/?',
            'index.php?page_id=' . $page_id . '&cooked_search_s=$matches[1]',
            'top'
        );

        // Pagination.
        add_rewrite_rule(
            '^' . $base_path . 'page/([^/]*)/?',
            'index.php?page_id=' . $page_id . '&paged=$matches[1]',
            'top'
        );

        // Plain - only add for non-homepage pages (WordPress handles homepage already).
        if ( '' !== $page_slug ) {
            add_rewrite_rule(
                '^' . $page_slug . '/?$',
                'index.php?page_id=' . $page_id,
                'top'
            );
        }
    }

    /**
     * Registers Cooked's image sizes.
     *
     * @return void
     */
    public static function image_sizes() {
        add_image_size( 'cooked-profile-photo', 150, 150, true );
        add_image_size( 'cooked-square', 700, 700, true );
        add_image_size( 'cooked-medium', 700, 525, true );
        add_image_size( 'cooked-large', 2000, 2000 );
    }

    /**
     * The recipe post type arguments (filterable).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get() {
        global $_cooked_settings;

        $recipe_permalink    = isset( $_cooked_settings['recipe_permalink'] ) && $_cooked_settings['recipe_permalink'] ? $_cooked_settings['recipe_permalink'] : 'recipes';
        $public_recipes      = true;
        $has_archive_slug    = sanitize_title_with_dashes( __( 'Recipe Archive', 'cooked' ) );
        $exclude_from_search = false;

        // Embedded recipes print from their page (?cooked_print), so recipes stay non-public.
        if ( self::public_recipes_disabled() ) {
            $public_recipes      = false;
            $has_archive_slug    = false;
            $exclude_from_search = true;
        }

        if ( self::advanced_option_enabled( 'disable_cp_recipe_archive' ) ) {
            $has_archive_slug = false;
        }

        $post_types = apply_filters(
            'cooked_post_types',
            [
				'cp_recipe' => [
					'labels'                => [
						'name'               => _x( 'Recipes', 'post type general name', 'cooked' ),
						'singular_name'      => _x( 'Recipe', 'post type singular name', 'cooked' ),
						'menu_name'          => __( 'Recipes', 'cooked' ),
						'name_admin_bar'     => __( 'Recipe', 'cooked' ),
						'add_new'            => __( 'Add New', 'cooked' ),
						'add_new_item'       => __( 'Add New Recipe', 'cooked' ),
						'new_item'           => __( 'New Recipe', 'cooked' ),
						'edit_item'          => __( 'Edit Recipe', 'cooked' ),
						'view_item'          => __( 'View Recipe', 'cooked' ),
						'all_items'          => __( 'All Recipes', 'cooked' ),
						'search_items'       => __( 'Search Recipes', 'cooked' ),
						'not_found'          => __( 'No recipes found.', 'cooked' ),
						'not_found_in_trash' => __( 'No recipes found in trash.', 'cooked' ),
					],
					'description'           => __( 'Recipes', 'cooked' ),
					'public'                => $public_recipes,
					'show_ui'               => true,
					'show_in_admin_bar'     => true,
					'show_in_menu'          => 'cooked_recipes_menu',
					'show_in_rest'          => true,
					'rest_base'             => 'cooked_recipe',
					'rest_controller_class' => 'WP_REST_Posts_Controller',
					'exclude_from_search'   => $exclude_from_search,
					'has_archive'           => $has_archive_slug,
					'menu_position'         => 25,
					'supports'              => [ 'title', 'editor', 'thumbnail', 'comments', 'author' ],
					'rewrite'               => [
						'with_front' => false,
						'slug'       => $recipe_permalink,
					],
				],
			]
        );

        return $post_types;
    }

    /**
     * Sets the title placeholder for new recipes.
     *
     * @param string $title Placeholder text.
     * @return string
     */
    public function change_new_recipe_title( $title ) {
        $screen = get_current_screen();
        if ( $screen && 'cp_recipe' === $screen->post_type ) {
            $title = __( 'Recipe title ...', 'cooked' );
        }

        return $title;
    }

    /**
     * Add a post display state for special Cooked pages in the page list table.
     *
     * @param array<string, string> $post_states An array of post display states.
     * @param \WP_Post              $post        The current post object.
     * @return array<string, string>
     */
    public function add_display_post_states( $post_states, $post ) {
        global $_cooked_settings;

        // Check both the main browse page and any translations.
        $main_browse_page_id = ! empty( $_cooked_settings['browse_page'] ) ? $_cooked_settings['browse_page'] : false;
        $browse_pages        = \Cooked_Multilingual::get_all_browse_pages();

        // Check if this post is the main browse page or any translation.
        $is_browse_page = ( (int) $main_browse_page_id === (int) $post->ID );
        if ( ! $is_browse_page && ! empty( $browse_pages ) ) {
            foreach ( $browse_pages as $lang => $page_data ) {
                if ( (int) $page_data['id'] === (int) $post->ID ) {
                    $is_browse_page = true;
                    break;
                }
            }
        }

        if ( $is_browse_page ) {
            $post_states['cooked_page_for_browse_recipes'] = __( 'Cooked Browse Recipes Page', 'cooked' );
        }

        return $post_states;
    }

    /**
     * Whether an option in Advanced Settings is on.
     *
     * @param string $option Option key.
     * @return bool
     */
    private static function advanced_option_enabled( $option ) {
        global $_cooked_settings;

        return ! empty( $_cooked_settings['advanced'] ) && in_array( $option, (array) $_cooked_settings['advanced'], true );
    }

    /**
     * Disables the recipe category archive, or redirects the recipe archives to the Browse page.
     *
     * @since 2.0.0
     * @return void
     */
    public static function handle_archive_request() {
        if ( self::is_disabled_category_archive() ) {
            global $wp_query;

            $wp_query->set_404();
            // Feeds and meta tags read the queried posts even on a 404.
            $wp_query->posts      = [];
            $wp_query->post_count = 0;
            $wp_query->post       = null;
            $GLOBALS['post']      = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The request has no post.

            status_header( 404 );
            nocache_headers();
            return;
        }

        $redirect_url = self::archive_redirect_url();

        if ( $redirect_url ) {
            wp_safe_redirect( $redirect_url, 301, 'Cooked' );
            exit;
        }
    }

    /**
     * Whether the current request is for a recipe category archive that is disabled.
     *
     * The Browse page filters by the same query variable, so the taxonomy stays queryable.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function is_disabled_category_archive() {
        return self::advanced_option_enabled( 'disable_cp_recipe_category_archive' ) && is_tax( 'cp_recipe_category' ) && ! is_search();
    }

    /**
     * The Browse page URL the current recipe archive redirects to. A category archive goes to
     * the Browse page filtered by that category.
     *
     * @since 2.0.0
     * @return string|false False when the request is not redirected.
     */
    public static function archive_redirect_url() {
        // These list something narrower than the archive, or are not pages.
        if ( is_search() || is_author() || is_date() || is_feed() ) {
            return false;
        }

        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();

        if ( ! $browse_page_id || 'publish' !== get_post_status( $browse_page_id ) ) {
            return false;
        }

        if ( is_tax( 'cp_recipe_category' ) ) {
            if ( ! self::advanced_option_enabled( 'redirect_cp_recipe_category_archive' ) || self::advanced_option_enabled( 'disable_cp_recipe_category_archive' ) ) {
                return false;
            }

            $term_link = get_term_link( get_queried_object_id(), 'cp_recipe_category' );

            return is_wp_error( $term_link ) ? false : $term_link;
        }

        if ( is_post_type_archive( 'cp_recipe' ) && ! is_tax() && self::advanced_option_enabled( 'redirect_cp_recipe_archive' ) && ! self::advanced_option_enabled( 'disable_cp_recipe_archive' ) ) {
            return get_permalink( $browse_page_id );
        }

        return false;
    }

    /**
     * Disable canonical redirects for Cooked URLs on the homepage
     *
     * @param string $redirect_url The redirect URL.
     * @return string|bool The redirect URL or false to prevent redirect
     */
    public function disable_canonical_redirect( $redirect_url ) {
        global $_cooked_settings;
        $_cooked_taxonomies = \Cooked_Taxonomies::get();

        // Only process if this is the homepage.
        if ( ! is_front_page() ) {
            return $redirect_url;
        }

        // Check if any Cooked query vars are present.
        $cooked_query_vars = [
            'cooked_search_s',
            'cooked_browse_sort_by',
            'paged',
        ];

        // Add taxonomy query vars.
        if ( ! empty( $_cooked_taxonomies ) ) {
            foreach ( $_cooked_taxonomies as $slug => $args ) {
                $cooked_query_vars[] = $slug;
            }
        }

        foreach ( $cooked_query_vars as $var ) {
            if ( get_query_var( $var ) ) {
                return false;
            }
        }

        return $redirect_url;
    }
}
