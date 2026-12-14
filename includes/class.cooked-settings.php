<?php
/**
 * Register Settings
 *
 * @package     Cooked
 * @subpackage  Settings
 * @since       1.0.0
*/

// Exit if accessed directly
if ( !defined( 'ABSPATH' ) ) exit;

/**
 * Cooked_Settings Class
 *
 * This class handles the settings creation and contains functions for retreiving those settings.
 *
 * @since 1.0.0
 */
class Cooked_Settings {

    /**
     * Merged settings per blog, without the cooked_get_settings filter.
     *
     * @var array
     */
    private static $cache = [];

    /**
     * Whether get() may reuse a built settings array.
     *
     * Opened at the end of init so fields registered during init are included.
     *
     * @var bool
     */
    private static $ready = false;

    /**
     * Page rows per blog for the settings screen. Labels are applied per call.
     *
     * @var array
     */
    private static $pages = [];

    /**
     * Whether the current tabs_fields() call should build page and term option lists.
     *
     * @var bool
     */
    private static $include_setting_options = true;

    public function __construct() {
        add_action( 'admin_init', [&$this, 'init'] );
        add_action( 'init', [&$this, 'init'] );
        add_action( 'init', static function () {
            self::$ready = true;
            self::$cache = [];
        }, 999 );
        add_action( 'add_option_cooked_settings', [ __CLASS__, 'flush_cache' ] );
        add_action( 'update_option_cooked_settings', [ __CLASS__, 'flush_cache' ] );
        add_action( 'delete_option_cooked_settings', [ __CLASS__, 'flush_cache' ] );
        add_action( 'save_post', [&$this, 'browse_page_saved'], 10, 1 );
        add_action( 'admin_notices', [ &$this, 'cooked_settings_saved_admin_notice' ] );
        add_action( 'admin_notices', [ &$this, 'browse_page_missing_notice' ] );
        add_filter( 'wp_redirect', [ __CLASS__, 'redirect_to_active_tab' ] );
    }

    /**
     * Drop the per-request settings cache.
     *
     * Does not rebuild. The next get() reads the option again.
     *
     * @return void
     */
    public static function flush_cache() {
        self::$cache = [];
        self::$pages = [];
    }

    /**
     * Whether tabs_fields() is building select options for the settings screen.
     *
     * @return bool
     */
    public static function includes_setting_options() {
        return self::$include_setting_options;
    }

    public function browse_page_saved( $post_id ) {
        // Just a revision, don't do anything
        if ( wp_is_post_revision( $post_id ) ) return;

        if ( 'page' !== get_post_type( $post_id ) ) {
            return;
        }

        $_cooked_settings = Cooked_Settings::get();
        $main_browse_page_id = isset($_cooked_settings['browse_page']) ? $_cooked_settings['browse_page'] : false;

        // Check if this is the main browse page
        if ( $main_browse_page_id == $post_id ) {
            flush_rewrite_rules(false);
            return;
        }

        // Also flush if this is a translation of the browse page
        $browse_pages = Cooked_Multilingual::get_all_browse_pages();
        foreach ( $browse_pages as $lang => $page_data ) {
            if ( $page_data['id'] == $post_id ) {
                flush_rewrite_rules(false);
                return;
            }
        }
    }

    public static function init() {
        global $_cooked_settings, $list_id_counter;

        $list_id_counter = 0;
        $_cooked_settings = Cooked_Settings::get();
        register_setting( 'cooked_settings_group', 'cooked_settings', ['sanitize_callback' => [__CLASS__, 'sanitize_settings']] );
        register_setting( 'cooked_settings_group', 'cooked_settings_saved', ['sanitize_callback' => [__CLASS__, 'sanitize_saved_flag']] );
    }

    public static function sanitize_saved_flag( $value ) {
        return rest_sanitize_boolean( $value );
    }

    // Add this new method to handle settings sanitization.
    public static function sanitize_settings($settings) {
        $cooked_tabs_fields = self::tabs_fields( false );

        // Process each field
        foreach ($cooked_tabs_fields as $tab) {
            if (isset($tab['fields']) && !empty($tab['fields'])) {
                foreach ($tab['fields'] as $field_name => $field) {
                    // Handle checkbox fields specifically
                    if ($field['type'] === 'checkboxes') {
                        // If the field is missing from submission, set it as an empty array
                        if (!isset($settings[$field_name])) {
                            $settings[$field_name] = [];
                        } else {
                            // Remove any empty string values from checkbox arrays
                            if (!isset($settings[$field_name]) || !is_array($settings[$field_name])) {
                                $settings[$field_name] = [];
                            } else {
                                $settings[$field_name] = array_filter($settings[$field_name], function($value) {
                                    return $value !== '';
                                });
                            }
                        }
                    } elseif ( $field['type'] === 'image_field' ) {
                        $image_id = isset( $settings[ $field_name ] ) ? absint( $settings[ $field_name ] ) : 0;

                        if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
                            $image_id = 0;
                        }

                        $settings[ $field_name ] = $image_id;
                    }
                }
            }
        }

        if ( isset( $settings['dark_mode'] ) ) {
            $settings['dark_mode'] = self::normalize_dark_mode( $settings['dark_mode'] );
        }

        return $settings;
    }

    /**
     * Keep the settings screen on the tab that was open when the form was saved.
     *
     * options.php redirects to the referer, which does not include the URL hash.
     *
     * @param string $location Redirect target.
     * @return string
     */
    public static function redirect_to_active_tab( $location ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php verified the settings nonce before this redirect.
        $option_page = isset( $_POST['option_page'] ) ? sanitize_key( wp_unslash( $_POST['option_page'] ) ) : '';
        $tab         = isset( $_POST['cooked_settings_tab'] ) ? sanitize_key( wp_unslash( $_POST['cooked_settings_tab'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( 'cooked_settings_group' !== $option_page || '' === $tab ) {
            return $location;
        }

        if ( false === strpos( (string) $location, 'page=cooked_settings' ) ) {
            return $location;
        }

        $tabs = self::tabs_fields( false );
        if ( ! isset( $tabs[ $tab ] ) ) {
            return $location;
        }

        $location = preg_replace( '/#.*$/', '', (string) $location );

        return $location . '#' . $tab;
    }

    function cooked_settings_saved_admin_notice() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only Settings API query vars.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $settings_updated = isset( $_GET['settings-updated'] ) ? rest_sanitize_boolean( wp_unslash( $_GET['settings-updated'] ) ) : false;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( $settings_updated && $page === 'cooked_settings' ) {
            add_settings_error(
                'cooked_settings_group',
                'cooked_settings_updated',
                __( 'Cooked settings has been updated!', 'cooked' ),
                'updated'
            );
        }
    }

    function browse_page_missing_notice() {
        // Only show on admin pages, not on the Cooked settings page itself
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin page query var.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( $page === 'cooked_settings' ) {
            return;
        }

        // Get Cooked settings
        $_cooked_settings = self::get();

        // Check if browse page is set
        if ( empty($_cooked_settings['browse_page']) || !$_cooked_settings['browse_page'] ) {
            $class = 'notice notice-warning is-dismissible';
            $message = sprintf(
                '<strong>' . __( 'Cooked Plugin Setup', 'cooked' ) . '</strong> ' .
                /* translators: %s: Browse/Search Recipes Page link */
                __( 'To display your recipes properly, please set up your %s.', 'cooked' ),
                '<a href="' . trailingslashit( esc_url( admin_url() ) ) . 'admin.php?page=cooked_settings#recipe_settings">' . __( 'Browse/Search Recipes Page', 'cooked' ) . '</a>'
            );
            printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), wp_kses_post( $message ) );
        }
    }

    public static function reset() {
        global $_cooked_settings;
        $_cooked_settings = Cooked_Settings::get();
    }

    public static function get() {
        if ( ! self::$ready ) {
            return apply_filters( 'cooked_get_settings', self::build_settings() );
        }

        $blog_id = get_current_blog_id();

        if ( ! isset( self::$cache[ $blog_id ] ) ) {
            self::$cache[ $blog_id ] = self::build_settings();
        }

        return apply_filters( 'cooked_get_settings', self::$cache[ $blog_id ] );
    }

    /**
     * Merge saved settings with field defaults.
     *
     * Does not apply the cooked_get_settings filter.
     *
     * @return array
     */
    public static function build_settings() {
        $_cooked_settings = get_option( 'cooked_settings', [] );

        if ( ! is_array( $_cooked_settings ) ) {
            $_cooked_settings = [];
        }

        // Get defaults for fields that are not set yet.
        $cooked_tabs_fields = self::tabs_fields( false );

        if ( isset($cooked_tabs_fields) && !empty($cooked_tabs_fields) ) {
            foreach ( $cooked_tabs_fields as $tab ) {
                if ( isset($tab['fields']) && !empty($tab['fields']) ) {
                    foreach ( $tab['fields'] as $name => $field ) {
                        if ( $field['type'] == 'nonce' || $field['type'] == 'misc_button' ) continue;

                        if ( $field['type'] === 'checkboxes' ) {
                            $_cooked_settings[$name] = isset($_cooked_settings[$name]) ? $_cooked_settings[$name] : ( isset( $field['default'] ) ? $field['default'] : [] );
                        } else {
                            $_cooked_settings[$name] = isset($_cooked_settings[$name]) ? $_cooked_settings[$name] : ( isset( $field['default'] ) ? $field['default'] : false );
                        }
                    }
                }
            }
        }

        if ( isset( $_cooked_settings['dark_mode'] ) ) {
            $_cooked_settings['dark_mode'] = self::normalize_dark_mode( $_cooked_settings['dark_mode'] );
        }

        return $_cooked_settings;
    }

    /**
     * Normalize dark mode setting to off|enabled|auto.
     *
     * Accepts legacy checkbox arrays (e.g. ['enabled']) and the current select string.
     *
     * @param mixed $mode Raw dark_mode setting value.
     * @return string One of: off, enabled, auto.
     */
    public static function normalize_dark_mode( $mode ) {
        if ( is_array( $mode ) ) {
            if ( in_array( 'auto', $mode, true ) ) {
                return 'auto';
            }
            if ( in_array( 'enabled', $mode, true ) ) {
                return 'enabled';
            }
            return 'off';
        }

        $mode = is_string( $mode ) ? $mode : 'off';

        if ( in_array( $mode, [ 'off', 'enabled', 'auto' ], true ) ) {
            return $mode;
        }

        return 'off';
    }

    /**
     * Dark mode CSS scope for dynamic styles.
     *
     * @return string|false Empty string when dark mode is forced on; theme selector when auto; false when off.
     */
    public static function get_dark_mode_scope() {
        $settings = self::get();
        $mode     = self::normalize_dark_mode( isset( $settings['dark_mode'] ) ? $settings['dark_mode'] : 'off' );

        if ( 'auto' === $mode ) {
            $scope = apply_filters( 'cooked_dark_mode_auto_scope', '[data-theme="dark"]' );

            return $scope ? $scope : false;
        }

        if ( 'enabled' === $mode ) {
            return '';
        }

        return false;
    }

    /**
     * Prefix a comma-separated CSS selector list with the dark mode scope.
     *
     * @param string            $selectors Comma-separated CSS selectors.
     * @param string|false|null $scope     Dark mode scope. Null reads the current setting.
     * @return string|false Prefixed selectors, or false when dark mode is off.
     */
    public static function prefix_dark_mode_css( $selectors, $scope = null ) {
        if ( null === $scope ) {
            $scope = self::get_dark_mode_scope();
        }

        if ( false === $scope ) {
            return false;
        }

        if ( '' === $scope ) {
            return wp_kses( $selectors, [] );
        }

        $parts = array_map( 'trim', explode( ',', $selectors ) );
        $parts = array_map(
            function ( $part ) use ( $scope ) {
                return $scope . ' ' . $part;
            },
            $parts
        );

        return wp_kses( implode( ', ', $parts ), [] );
    }

    public static function tabs_fields( $include_options = true ) {
        $previous = self::$include_setting_options;
        self::$include_setting_options = (bool) $include_options;

        if ( $include_options ) {
            $pages_array = self::pages_array( __('Choose a page...','cooked'), __('No pages','cooked') );
            $categories_array = self::terms_array( 'cp_recipe_category', __('No default', 'cooked'), __('No categories', 'cooked') );
        } else {
            $pages_array = [];
            $categories_array = [];
        }
        $recipes_per_page_array = self::per_page_array();
        $recipe_archive_slug = sanitize_title_with_dashes( __( 'Recipe Archive', 'cooked' ) );
        $recipe_archive_url = home_url( '/' . $recipe_archive_slug . '/' );

        // Dynamically load roles.
        $role_options = [];
        if (is_user_logged_in()) {
            global $wp_roles;
            $roles = $wp_roles->roles;

            if (!empty($roles)) {
                foreach ( $roles as $role => $data ) {
                    $role_options[$role] = [
                        'label' => $data['name']
                    ];
                }
            }
        }

        $tabs = apply_filters('cooked_settings_tabs_fields', [
            'recipe_settings' => [
                'name' => __('General', 'cooked'),
                'icon' => 'gear',
                'fields' => [
                    'browse_page' => [
                        'title' => __('Browse/Search Recipes Page', 'cooked'),
                        /* translators: a description on how to add the [cooked-browse] shortcode to a page */
                        'desc' => sprintf(__('Create a page with the %s shortcode on it, then choose it from this dropdown.', 'cooked'), '<code>[cooked-browse]</code>') . '<br><em>' . __('<b>Note:</b> This setting is required for the plugin to function properly.', 'cooked') . '</em>',
                        'type' => 'select',
                        'default' => 0,
                        'options' => $pages_array
                    ],
                    'recipes_per_page' => [
                        'title' => __('Recipes Per Page', 'cooked'),
                        /* translators: a description on how to choose the default number of recipes per page. */
                        'desc' => sprintf(__('Choose the default (set via the %s panel) or choose a different number here.', 'cooked'), '<a href="' . trailingslashit( esc_url( get_admin_url() ) ) . 'options-reading.php">' . __('Settings > Reading', 'cooked') . '</a>'),
                        'type' => 'select',
                        'default' => 9,
                        'options' => $recipes_per_page_array
                    ],
                    'recipe_taxonomies' => [
                        'title' => __('Recipe Taxonomies', 'cooked'),
                        'desc' => __('Choose which taxonomies you want to enable for your recipes.', 'cooked'),
                        'type' => 'checkboxes',
                        'default' => ['cp_recipe_category'],
                        'options' => apply_filters(
                            'cooked_taxonomy_options',
                            [
                                'cp_recipe_category' => __('Categories', 'cooked')
                            ]
                        )
                    ],
                    'recipe_info_display_options' => [
                        'title' => __('Global Recipe Toggles', 'cooked'),
                        'desc' => __('You can quickly hide or show different recipe elements (site-wide) with these checkboxes.', 'cooked'),
                        'type' => 'checkboxes',
                        'default' => apply_filters(
                            'cooked_recipe_info_display_options_defaults',
                            [
                                'author',
                                'taxonomies',
                                'difficulty_level',
                                'excerpt',
                                'timing_prep',
                                'timing_rest',
                                'timing_cook',
                                'timing_total',
                                'servings'
                            ]
                        ),
                        'options' => apply_filters(
                            'cooked_recipe_info_display_options',
                            [
                                'author' => __('Author', 'cooked'),
                                'taxonomies' => __('Category', 'cooked'),
                                'difficulty_level' => __('Difficulty Level', 'cooked'),
                                'excerpt' => __('Excerpt', 'cooked'),
                                'notes' => __('Notes', 'cooked'),
                                'timing_prep' => __('Prep Time', 'cooked'),
                                'timing_rest' => __('Resting Time', 'cooked'),
                                'timing_cook' => __('Cook Time', 'cooked'),
                                'timing_total' => __('Total Time', 'cooked'),
                                'servings' => __('Servings', 'cooked')
                            ]
                        )
                    ],
                    'print_view_display_options' => [
                        'title' => __('Print View', 'cooked'),
                        'desc' => esc_html__('When enabled, the website logo will appear at the top of the recipe print screen.', 'cooked'),
                        'type' => 'checkboxes',
                        'default' => [],
                        'options' => apply_filters(
                            'cooked_print_view_display_options',
                            [
                                'site_logo' => __('Show Website Logo', 'cooked'),
                            ]
                        )
                    ],
                    'carb_format' => [
                        'title' => __('Carbs Format', 'cooked'),
                        'desc' => __('You can display carbs as "Total" or "Net".', 'cooked'),
                        'type' => 'select',
                        'default' => 'total',
                        'options' => apply_filters(
                            'cooked_settings_carb_formats',
                            [
                                'total' => __('Total Carbs', 'cooked'),
                                'net' => __('Net Carbs', 'cooked')
                            ]
                        )
                    ],
                    'author_name_format' => [
                        'title' => __('Author Name Format', 'cooked'),
                        'desc' => __('You can show the full author\'s name or just a part of it.', 'cooked'),
                        'type' => 'select',
                        'default' => 'full',
                        'options' => apply_filters(
                            'cooked_settings_author_formats',
                            [
                                'full' => __('Full name', 'cooked'),
                                'first_last_initial' => __('Full first name w/last name initial', 'cooked'),
                                'first_initial_last' => __('First name initial w/full last name', 'cooked'),
                                'first_only' => __('First name only', 'cooked')
                            ]
                        )
                    ],
                    'disable_author_links' => [
                        'title' => __('Author Links', 'cooked'),
                        'desc' => __('If you do not want the author names to link to the author recipe listings, you can disable them here.', 'cooked') . '<br><em>' . __('<b>Note:</b> Author links require the Browse/Search Recipes Page to be set up correctly to function properly.', 'cooked') . '</em>',
                        'type' => 'checkboxes',
                        'color' => 'red',
                        'default' => [],
                        'options' => apply_filters(
                            'cooked_author_link_options',
                            [
                                'disabled' => __('Disable Author Links', 'cooked'),
                            ]
                        )
                    ],
                    'browse_default_cp_recipe_category' => [
                        'title' => __('Default Category', 'cooked'),
                        /* translators: a description on how to set the default recipe category for the [cooked-browse] shortcode. */
                        'desc' => sprintf(__('Optionally set the default recipe category for your %s shortcode display.', 'cooked'), '<code>[cooked-browse]</code>'),
                        'type' => 'select',
                        'default' => 0,
                        'options' => $categories_array
                    ],
                    'browse_default_sort' => [
                        'title' => __('Default Sort Order', 'cooked'),
                        /* translators: a description on how to set the default sort order for the [cooked-browse] shortcode. */
                        'desc' => sprintf(__('Set the default sort order for your %s shortcode display.', 'cooked'), '<code>[cooked-browse]</code>'),
                        'type' => 'select',
                        'default' => 'date_desc',
                        'options' => apply_filters(
                            'cooked_settings_sort_options',
                            [
                                'date_desc' => __('Newest First', 'cooked'),
                                'date_asc' => __('Oldest First', 'cooked'),
                                'title_asc' => __('Alphabetical', 'cooked'),
                                'title_desc' => __('Alphabetical (reversed)', 'cooked'),
                            ]
                        )
                    ],
                    'section_heading_default_html_tag' => [
                        'title' => __('Section Heading Default HTML Tag', 'cooked'),
                        /* translators: a description on how to set the default sort order for the [cooked-browse] shortcode. */
                        'desc' => __('Set the default HTML tag for your section headings.', 'cooked'),
                        'type' => 'select',
                        'default' => 'div',
                        'options' => apply_filters(
                            'cooked_settings_section_heading_default_html_tag_options',
                            [
                                'div' => __('div', 'cooked'),
                                'h2' => __('h2', 'cooked'),
                                'h3' => __('h3', 'cooked'),
                                'h4' => __('h4', 'cooked'),
                                'h5' => __('h5', 'cooked'),
                                'h6' => __('h6', 'cooked'),
                            ]
                        )
                    ],
                    'recipe_wp_editor_roles' => [
                        'title' => __('WP Editor Roles', 'cooked'),
                        'desc' => __('Choose which user roles can use the WP Editor for the Excerpt, Directions & Notes fields.', 'cooked'),
                        'type' => 'checkboxes',
                        'default' => apply_filters('cooked_recipe_wp_editor_roles_defaults', ['administrator', 'editor', 'cooked_recipe_editor']),
                        'options' => $role_options
                    ],
                    'unit_conversion' => [
                        'title' => __('Unit Conversion', 'cooked'),
                        'desc' => __('Used when the measurement system switcher is turned on.', 'cooked'),
                        'type' => 'checkboxes',
                        'default' => [ 'keep_spoons', 'round_converted', 'density_cups' ],
                        'options' => [
                            'keep_spoons' => __('Keep teaspoons and tablespoons unchanged when switching systems.', 'cooked'),
                            'round_converted' => __('Round converted amounts to kitchen-friendly numbers.', 'cooked'),
                            'density_cups' => __('Convert cups of dry ingredients to grams using the ingredient table.', 'cooked'),
                        ],
                    ],
                    'advanced' => [
                        'title' => __('Advanced Settings', 'cooked'),
                        'desc' => '',
                        'type' => 'checkboxes',
                        'color' => 'red',
                        'class' => 'cooked-danger',
                        'default' => [],
                        'options' => apply_filters(
                            'cooked_advanced_options',
                            [
                                /* translators: an option to only show recipes with the [cooked-recipe] shortcode. */
                                'disable_public_recipes' => '<strong>' . __('Disable Public Recipes', 'cooked') . '</strong> &mdash; ' . sprintf(__('Only show recipes using the %s shortcode.', 'cooked'), '<code>[cooked-recipe]</code>'),
                                /* translators: an option to disable "meta" tags. */
                                'disable_meta_tags' => '<strong>' . sprintf(__('Disable %s Tags', 'cooked'), 'Cooked <code>&lt;meta&gt;</code>') . '</strong> &mdash; ' . __('Prevents duplicates when tags already exist.', 'cooked'),
                                'disable_servings_switcher' => '<strong>' . __('Disable "Servings Switcher"', 'cooked') . '</strong> &mdash; ' . __('Removes the servings dropdown on recipes.', 'cooked'),
                                'enable_measurement_switcher' => '<strong>' . __('Enable "Measurement System Switcher"', 'cooked') . '</strong> &mdash; ' . __('Shows the Metric/US Customary toggle on recipes.', 'cooked'),
                                'disable_schema_output' => '<strong>' . __('Disable Recipe Schema Output', 'cooked') . '</strong> &mdash; ' . __('You should only do this if you\'re using something else to output schema information.', 'cooked'),
                                'disable_cp_recipe_archive' => '<strong>' . __( 'Disable Recipe Archive Page', 'cooked' ) . '</strong> &mdash; ' . sprintf(
                                    /* translators: %s: recipe archive URL, e.g. https://example.com/recipe-archive/ */
                                    __( 'Prevents the recipe archive from being displayed at %s.', 'cooked' ),
                                    '<code>' . esc_html( untrailingslashit( $recipe_archive_url ) ) . '/</code>'
                                ),
                                'delete_cooked_data_on_uninstall' => '<strong>' . __( 'Delete Cooked Data on Uninstall', 'cooked' ) . '</strong> &mdash; ' . __( 'Removes recipes, settings, user profiles, and uploaded files when Cooked is deleted.', 'cooked' ),
                            ]
                        )
                    ],
                ]
            ],
            'design' => [
                'name' => __('Design', 'cooked'),
                'icon' => 'pencil',
                'fields' => [
                    'dark_mode' => [
                        'title' => __('Dark Mode', 'cooked'),
                        'desc' => apply_filters(
                            'cooked_dark_mode_field_desc',
                            __( 'Use <strong>Auto</strong> if your theme has a visitor dark mode toggle. Cooked will then match that choice. Otherwise leave this Off.', 'cooked' )
                        ),
                        'type' => 'select',
                        'default' => 'off',
                        'options' => apply_filters(
                            'cooked_dark_mode_options',
                            [
                                'off'     => __('Off', 'cooked'),
                                'enabled' => __('On', 'cooked'),
                                'auto'    => __('Auto (match theme dark mode)', 'cooked'),
                            ]
                        )
                    ],
                    'hide_author_avatars' => [
                        'title' => __('Author Images', 'cooked'),
                        'desc' => __('If you do not want to display the author images (avatars), you can disable them here.', 'cooked'),
                        'type' => 'checkboxes',
                        'color' => 'red',
                        'default' => [],
                        'options' => apply_filters(
                            'cooked_author_image_options',
                            [
                                'hidden' => __('Hide Author Images', 'cooked'),
                            ]
                        )
                    ],
                    'default_recipe_image' => [
                        'title' => __( 'Default Recipe Image', 'cooked' ),
                        'desc' => __( 'Used as the featured image for recipes that do not have one set.', 'cooked' ),
                        'type' => 'image_field',
                        'default' => 0,
                    ],
                    'main_color' => [
                        'title' => __('Main Color', 'cooked'),
                        'desc' => __('Used on buttons, cooking timer, etc.', 'cooked'),
                        'type' => 'color_field',
                        'default' => '#16a780',
                        'options' => '#16a780'
                    ],
                    'main_color_hover' => [
                        'title' => __('Main Color (on hover)', 'cooked'),
                        'desc' => __('Used when hovering over buttons.', 'cooked'),
                        'type' => 'color_field',
                        'default' => '#1b9371',
                        'options' => '#1b9371'
                    ],
                    'responsive_breakpoint_1' => [
                        'title' => __('First Responsive Breakpoint', 'cooked'),
                        'desc' => __('Set the first responsive breakpoint. Best for large tablets.', 'cooked'),
                        'type' => 'number_field',
                        'default' => '1000',
                        'options' => ''
                    ],
                    'responsive_breakpoint_2' => [
                        'title' => __('Second Responsive Breakpoint', 'cooked'),
                        'desc' => __('Set the second responsive breakpoint. Best for small tablets.', 'cooked'),
                        'type' => 'number_field',
                        'default' => '750',
                        'options' => ''
                    ],
                    'responsive_breakpoint_3' => [
                        'title' => __('Third Responsive Breakpoint', 'cooked'),
                        'desc' => __('Set the third responsive breakpoint. Best for phones and other small devices.', 'cooked'),
                        'type' => 'number_field',
                        'default' => '520',
                        'options' => ''
                    ]
                ]
            ],
            'permalinks' => [
                'name' => __('Permalinks', 'cooked'),
                'icon' => 'link-lt',
                'fields' => [
                    'recipe_permalink' => [
                        'title' => __('Recipe Permalink', 'cooked'),
                        'desc' => '',
                        'type' => 'permalink_field',
                        'options' => __('recipe-name', 'cooked'),
                        'default' => 'recipes'
                    ],
                    'recipe_author_permalink' => [
                        'title' => __('Recipe Author Permalink', 'cooked'),
                        'desc' => '',
                        'type' => 'permalink_field',
                        'options' => __('author-name', 'cooked'),
                        'default' => 'recipe-author'
                    ],
                    'recipe_category_permalink' => [
                        'title' => __('Recipe Category Permalink', 'cooked'),
                        'desc' => '',
                        'type' => 'permalink_field',
                        'options' => __('recipe-category-name', 'cooked'),
                        'default' => 'recipe-category'
                    ]
                ]
            ]
        ], $pages_array, $categories_array );

        try {
            return $tabs;
        } finally {
            self::$include_setting_options = $previous;
        }
    }

    public static function per_page_array() {
        $counter = 0;
        /* translators: posts_per_page default */
        $per_page_array[] = sprintf( __('WordPress Default %s','cooked'), '(' . get_option( 'posts_per_page' ) . ')' );
        do {
            $counter++;
            $per_page_array[$counter] = $counter;
        } while ( $counter < 50 );
        $per_page_array['-1'] = __('Show All (no pagination)','cooked');

        return apply_filters( 'cooked_per_page_options', $per_page_array );
    }

    public static function pages_array( $choose_text, $none_text = false ) {
        $blog_id = get_current_blog_id();

        if ( ! isset( self::$pages[ $blog_id ] ) ) {
            self::$pages[ $blog_id ] = get_posts([
                'post_type'              => 'page',
                'posts_per_page'         => -1,
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
        }

        $pages = self::$pages[ $blog_id ];
        $page_array = [];

        if( !empty($pages) ) {
            $page_array[0] = $choose_text;
            foreach ($pages as $_page) {
                $page_array[$_page->ID] = $_page->post_title . ' (ID:' . $_page->ID . ')';
            }
        } elseif ( $none_text ) {
            $page_array[0] = $none_text;
        }

        return apply_filters( 'cooked_settings_pages_array', $page_array );
    }

    public static function terms_array( $term, $choose_text, $none_text = false, $hide_empty = false, $parents_only = false, $child_of = false ) {
        $terms_array = [];

        $args = [
            'taxonomy' => $term,
            'hide_empty' => $hide_empty
        ];

        if ( $parents_only ) {
            $args['parent'] = '0';
        } elseif ( $child_of ) {
            $_term = is_numeric($child_of) ? $child_of : get_term_by( 'slug', $child_of, $term );
            $term_id = is_object( $_term ) ? $_term->term_id : $_term;
            $args['parent'] = $term_id;
        }

        $terms = get_terms( $args );

        if ( !empty($terms) ) {
            if ($choose_text) {
                $terms_array[0] = $choose_text;
            }

            foreach ($terms as $_term) {
                if ( !is_array($_term) ) {
                    $terms_array[$_term->term_id] = $_term->name;
                }
            }
        } elseif ( $none_text ) {
            $terms_array[0] = $none_text;
        }

        return apply_filters( 'cooked_settings_' . $term . '_array', $terms_array );
    }

    /**
     * Load one taxonomy and group it the way the browse columns do.
     *
     * Parents are top-level terms. Children are included only when their parent
     * is in that parent list. Both lists pass through cooked_settings_{taxonomy}_array.
     *
     * @param string     $taxonomy   Taxonomy name.
     * @param bool       $hide_empty Whether to hide empty terms.
     * @param string|false $none_text Label used when there are no parent terms.
     * @return array
     */
    public static function terms_by_parent( $taxonomy, $hide_empty = true, $none_text = false ) {
        $terms = get_terms( [
            'taxonomy'   => $taxonomy,
            'hide_empty' => $hide_empty,
            'pad_counts' => (bool) $hide_empty,
        ] );

        if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
            $terms = [];
        }

        $objects = [];
        $parent_objects = [];
        $child_objects = [];

        foreach ( $terms as $term ) {
            if ( ! is_object( $term ) || empty( $term->term_id ) ) {
                continue;
            }

            $term_id = (int) $term->term_id;
            $parent_id = isset( $term->parent ) ? (int) $term->parent : 0;
            $objects[ $term_id ] = $term;

            if ( 0 === $parent_id ) {
                $parent_objects[ $term_id ] = $term;
            } else {
                if ( ! isset( $child_objects[ $parent_id ] ) ) {
                    $child_objects[ $parent_id ] = [];
                }
                $child_objects[ $parent_id ][ $term_id ] = $term;
            }
        }

        if ( empty( $parent_objects ) && $none_text ) {
            $parents = apply_filters( 'cooked_settings_' . $taxonomy . '_array', [ 0 => $none_text ] );
        } else {
            $parents = self::filter_term_name_list( $taxonomy, $parent_objects );
        }
        $children = [];

        foreach ( $child_objects as $parent_id => $group ) {
            if ( ! isset( $parents[ $parent_id ] ) ) {
                continue;
            }
            $children[ $parent_id ] = self::filter_term_name_list( $taxonomy, $group );
        }

        return [
            'parents'  => $parents,
            'children' => $children,
            'objects'  => $objects,
        ];
    }

    /**
     * @param string $taxonomy Taxonomy name.
     * @param array  $terms    Term objects keyed by term ID.
     * @return array
     */
    private static function filter_term_name_list( $taxonomy, $terms ) {
        $list = [];

        foreach ( $terms as $term_id => $term ) {
            $list[ $term_id ] = $term->name;
        }

        return apply_filters( 'cooked_settings_' . $taxonomy . '_array', $list );
    }

    /**
     * Term object for a browse column, including IDs a filter added to the name list.
     *
     * @param array $grouped Result from terms_by_parent().
     * @param int   $term_id Term ID.
     * @return object|null
     */
    public static function browse_term( $grouped, $term_id ) {
        $term_id = (int) $term_id;

        if ( isset( $grouped['objects'][ $term_id ] ) && is_object( $grouped['objects'][ $term_id ] ) ) {
            return $grouped['objects'][ $term_id ];
        }

        $term = get_term( $term_id );

        if ( ! $term || is_wp_error( $term ) ) {
            return null;
        }

        return $term;
    }

    public static function field_radio( $field_name, $options ) {
        global $_cooked_settings, $conditions;

        $counter = 1;

        echo '<p class="cooked-padded">';
            foreach ( $options as $value => $name) {
                $is_disabled = '';
                $conditional_value = '';
                $conditional_requirement = '';

                if ( is_array($name) ):
                    if ( isset($name['read_only']) && $name['read_only'] ):
                        $is_disabled = ' disabled';
                    endif;

                    if ( isset($name['conditional_value']) && $name['conditional_value'] ):
                        $conditional_value = ' v-model="' . esc_attr($name['conditional_value']) . '"';
                        if ( !in_array( $name['conditional_value'], $conditions ) ):
                            $conditions[$value] = esc_attr($name['conditional_requirement']);
                        endif;
                    endif;

                    if ( isset($name['conditional_requirement']) && $name['conditional_requirement'] ):
                        if ( is_array($name['conditional_requirement']) ):
                            $conditional_requirement = ' v-show="' . implode( ' && ', $name['conditional_requirement'] ) . '"';
                        else:
                            $conditional_requirement = ' v-show="' . esc_attr($name['conditional_requirement']) . '"';
                        endif;
                    endif;

                    $name = $name['label'];
                endif;

                $combined_extras = $is_disabled . $conditional_value;

                if ( $conditional_requirement ): echo '<transition name="fade"><span class="conditional-requirement"' . wp_kses( $conditional_requirement, [] ) . '>'; endif;
                echo '<input' . wp_kses( $combined_extras, array() ) . ' type="radio" id="radio-group-' . esc_attr( $field_name ) . '-' . esc_attr( $value ) . '" name="cooked_settings[' . esc_attr( $field_name ) . ']" value="' . esc_attr( $value ) . '"' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] == $value || isset( $_cooked_settings[$field_name][0] ) && $_cooked_settings[$field_name][0] == $value ? ' checked' : '' ) . '/>';
                echo '&nbsp;<label for="radio-group-' . esc_attr( $field_name ) . '-' . esc_attr( $value ) . '">' . wp_kses_post( $name ) . '</label>';
                echo '<br>';
                if ( $conditional_requirement ): echo '</span></transition>'; endif;

                $counter++;
            }
        echo '</p>';
    }

    public static function field_select( $field_name, $options, $color = false, $field = []) {
        global $_cooked_settings;

        $is_disabled = '';

        if ( isset($field['read_only']) && $field['read_only'] ) {
            $is_disabled = ' disabled';
        }

        echo '<p>';
            echo '<select' . esc_attr( $is_disabled ) . ' name="cooked_settings[' . esc_attr( $field_name ) . ']">';
            foreach ( $options as $value => $name) {
                echo '<option value="' . esc_attr( $value ) . '"' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] == $value ? ' selected' : '' ) . '>' . esc_attr( $name ) . '</option>';
            }
            echo '</select>';
        echo '</p>';
    }

    public static function field_nonce( $field_name, $options ) {
        wp_nonce_field( $field_name, $field_name );
    }

    // Kept here for backwards compatibility only. Removed used in Cooked Pro 1.0.1
    public static function field_misc_button( $field_name, $title ) {
        echo '<p>';
            echo '<input type="submit" class="button-secondary" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $title ) . '">';
        echo '</p>';
    }
    // END

    public static function field_migrate_button( $field_name, $title ) {
        $old_recipes = get_transient('cooked_classic_recipes');

        if ($old_recipes != 'complete') {
            $total = count($old_recipes);

            if ($total > 0) {
                echo '<p>';
                    echo '<input id="cooked-migration-button" type="button" class="button-secondary" name="begin_cooked_migration" value="' . esc_attr__( 'Begin Migration', 'cooked' ) . '">';
                echo '</p>';
                echo '<p>';
                    echo '<span id="cooked-migration-progress" class="cooked-progress"><span class="cooked-progress-bar"></span></span><span id="cooked-migration-progress-text" class="cooked-progress-text">0 / ' . esc_html( $total ) . '</span>';
                echo '</p>';
                echo '<p id="cooked-migration-completed"><strong>Migration Complete!</strong> You can now <a href="' . esc_url( add_query_arg(['page' => 'cooked_settings'], esc_url( admin_url( 'admin.php' ) ) ) ) . '">' . esc_html__( 'reload', 'cooked' ) . '</a> the settings screen.</p>';
            }
        }
    }

    public static function field_text($field_name, $placeholder) {
        global $_cooked_settings;

        echo '<p>';
            echo '<input id="cooked_field--' . esc_attr( $field_name ) . '" type="text"' . ( $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . ' name="cooked_settings[' . esc_attr( $field_name ) . ']" value="' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] ? esc_attr( $_cooked_settings[$field_name] ) : '' ) . '">';
        echo '</p>';
    }

    public static function field_password($field_name, $placeholder) {
        global $_cooked_settings;

        echo '<p>';
            echo '<input type="password"' . ( $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . ' name="cooked_settings[' . esc_attr( $field_name ) . ']" value="' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] ? esc_attr( $_cooked_settings[$field_name] ) : '' ) . '">';
        echo '</p>';
    }

    public static function field_html($field_name, $html) {
        echo wp_kses_post($html);
    }

    public static function field_permalink_field($field_name, $end_of_url) {
        global $_cooked_settings;

        $browse_page_id = $_cooked_settings['browse_page'];
        $browse_page_url = '';

        if (!empty($browse_page_id) && $field_name !== 'recipe_permalink') {
            $browse_page_url = get_permalink( $browse_page_id );
        }

        if (empty($browse_page_url)) {
            $browse_page_url = get_home_url();
        }

        if (substr($browse_page_url, -1) !== '/') {
            $browse_page_url .= '/';
        }

        echo '<p class="cooked-permalink-field-wrapper">';
            echo '<span>' . esc_url( $browse_page_url ) . '</span><input type="text" class="cooked-permalink-field" name="cooked_settings[' . esc_attr( $field_name ) . ']" value="' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] ? esc_attr( $_cooked_settings[$field_name] ) : '' ) . '"><span>/' . esc_html( $end_of_url ) . '/</span>';
        echo '</p>';
    }

    public static function field_number_field( $field_name, $options ) {
        global $_cooked_settings;

        echo '<p>';
            echo '<input type="number" step="any" name="cooked_settings[' . esc_attr( $field_name ) . ']" value="' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] ? esc_attr( $_cooked_settings[$field_name] ) : '' ) . '">';
        echo '</p>';
    }

    public static function field_color_field( $field_name, $default ) {
        global $_cooked_settings;

        echo '<p>';
            echo '<input class="cooked-color-field" type="text"' . ( $default ? ' data-default-color="' . esc_attr( $default ) . '"' : '' ) . ' name="cooked_settings[' . esc_attr( $field_name ) . ']" value="' . ( isset( $_cooked_settings[$field_name] ) && $_cooked_settings[$field_name] ? esc_attr( $_cooked_settings[$field_name] ) : '' ) . '">';
        echo '</p>';
    }

    public static function field_image_field( $field_name, $default ) {
        global $_cooked_settings;

        $attachment_id = isset( $_cooked_settings[ $field_name ] ) ? absint( $_cooked_settings[ $field_name ] ) : 0;
        $has_image = $attachment_id && wp_attachment_is_image( $attachment_id );
        $preview_id = 'cooked-settings-image-' . esc_attr( $field_name ) . '-src';

        echo '<div class="cooked-settings-image-field' . ( $has_image ? ' cooked-has-image' : '' ) . '">';
            echo '<input type="hidden" class="cooked-settings-image-input" name="cooked_settings[' . esc_attr( $field_name ) . ']" id="cooked-settings-image-' . esc_attr( $field_name ) . '" value="' . esc_attr( $attachment_id ) . '" />';
            echo '<input type="button" class="button cooked-settings-image-button" value="' . esc_attr( $has_image ? esc_html__( 'Change Image', 'cooked' ) : esc_html__( 'Add Image', 'cooked' ) ) . '" />';

            if ( $has_image ) {
                echo wp_get_attachment_image( $attachment_id, 'thumbnail', false, [
                    'class' => 'cooked-settings-image-preview-img',
                    'id' => $preview_id,
                ] );
            } else {
                echo '<img class="cooked-settings-image-preview-img" id="' . esc_attr( $preview_id ) . '" src="" alt="" />';
            }

            echo '<a href="#" class="cooked-settings-image-remove"><i class="cooked-icon cooked-icon-times"></i></a>';
        echo '</div>';
    }

    public static function field_checkboxes($field_name, $options, $color = false, $field = []) {
        global $_cooked_settings, $conditions;

        echo '<p class="cooked-padded">';
            foreach ($options as $value => $name) {
                $is_disabled = '';
                $conditional_value = '';
                $conditional_requirement = '';

                if (is_array($name)) {
                    if (isset($name['read_only']) && $name['read_only']):
                        $is_disabled = ' disabled';
                    endif;

                    if (isset($name['conditional_value']) && $name['conditional_value']):
                        $conditional_value = ' v-model="' . esc_attr($name['conditional_value']) . '"';
                        if ( !in_array( $name['conditional_value'], $conditions ) ):
                            $conditions[$field_name][$name['conditional_value']] = $value;
                        endif;
                    endif;

                    if (isset($name['conditional_requirement']) && $name['conditional_requirement']):
                        if (is_array($name['conditional_requirement'])):
                            $conditional_requirement = ' v-show="' . implode( ' && ', $name['conditional_requirement'] ) . '"';
                        else:
                            $conditional_requirement = ' v-show="' . esc_attr($name['conditional_requirement']) . '"';
                        endif;
                    endif;

                    $name = $name['label'];
                }

                $combined_extras = $is_disabled . $conditional_value;

                if ($conditional_requirement) {
                    echo '<transition name="fade"><span class="conditional-requirement"' . esc_attr($conditional_requirement) . '>';
                }

                // Check if the setting exists at all
                $setting_exists = isset($_cooked_settings[$field_name]) && is_array($_cooked_settings[$field_name]);

                // Only use default if setting doesn't exist
                $use_default = !$setting_exists && isset($field['default']);

                // Determine if checkbox should be checked
                $is_checked = ($setting_exists && in_array($value, $_cooked_settings[$field_name])) ||
                              ($use_default && in_array($value, (array)$field['default'])) ||
                              $is_disabled;

                if ($is_disabled) {
                    echo '<input type="hidden" name="cooked_settings[' . esc_attr($field_name) . '][]" value="' . esc_attr($value) . '">';
                    echo '<input' . wp_kses( $combined_extras, array() ) . ' class="cooked-switch' . ($color ? '-' . esc_attr($color) : '') .
                         '" type="checkbox" id="checkbox-group-' . esc_attr($field_name) . '-' . esc_attr($value) .
                         '"' . ($is_checked ? ' checked' : '') . '/>';
                } else {
                    echo '<input' . wp_kses( $combined_extras, array() ) . ' class="cooked-switch' . ($color ? '-' . esc_attr($color) : '') .
                         '" type="checkbox" id="checkbox-group-' . esc_attr($field_name) . '-' . esc_attr($value) .
                         '" name="cooked_settings[' . esc_attr($field_name) . '][]" value="' . esc_attr($value) .
                         '"' . ($is_checked ? ' checked' : '') . '/>';
                }

                echo '&nbsp;<label for="checkbox-group-' . esc_attr($field_name) . '-' . esc_attr($value) . '">' .
                     wp_kses_post($name) . '</label>';
                echo '<br>';

                if ($conditional_requirement) {
                    echo '</span></transition>';
                }
            }
        echo '</p>';
    }

}
