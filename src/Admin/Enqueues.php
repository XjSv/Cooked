<?php
/**
 * Admin Enqueues
 *
 * @package     Cooked
 * @subpackage  Admin Enqueues
 * @since       1.0.0
 */

namespace Cooked\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cooked_Post_Types Class
 *
 * This class handles the post type creation.
 *
 * @since 1.0.0
 */
class Enqueues {

    /**
     * Admin color scheme colors.
     *
     * @var mixed
     */
    public static $admin_colors;

    /**
     * Admin screens that render inside the admin frame, keyed by page slug. Only those the
     * current user may open.
     *
     * Every screen is rendered on each of their pages (see Menus::cooked_app_page()),
     * so the frame switches between them without a page load.
     *
     * @since 2.0.0
     * @return array<string, array{title: string, template: string, classic_template: string, canSave: bool}>
     */
    public static function app_screens() {
        $screens = [];
        if ( current_user_can( TemplatesScreen::CAPABILITY ) ) {
            $screens[ TemplatesScreen::PAGE ] = [
                'title'            => __( 'Templates', 'cooked' ),
                'template'         => 'parts/templates.php',
                'classic_template' => 'classic/templates.php',
                'canSave'          => false,
            ];
        }
        if ( ! current_user_can( 'edit_cooked_settings' ) ) {
            return $screens;
        }

        $screens += [
            'cooked_settings' => [
                'title'            => __( 'Settings', 'cooked' ),
                'template'         => 'frame/settings.php',
                // The settings form is shared: the classic layout shows its own header and tabs.
                'classic_template' => 'classic/settings.php',
                'canSave'          => true,
            ],
            'cooked_import'   => [
                'title'            => __( 'Import', 'cooked' ),
                'template'         => 'frame/import.php',
                'classic_template' => 'classic/import.php',
                'canSave'          => false,
            ],
            'cooked_welcome'  => [
                'title'            => __( 'What\'s New?', 'cooked' ),
                'template'         => 'frame/welcome.php',
                'classic_template' => 'classic/welcome.php',
                'canSave'          => false,
            ],
        ];
        if ( ! class_exists( 'Cooked_Pro_Plugin' ) ) {
            $screens['cooked_pro'] = [
                'title'            => __( 'Upgrade to Pro', 'cooked' ),
                'template'         => 'frame/pro.php',
                'classic_template' => 'classic/pro.php',
                'canSave'          => false,
            ];
        }
        return $screens;
    }

    /**
     * CSS for inside the recipe editor's TinyMCE iframes (the page styles cannot reach them):
     * the admin font instead of the default serif, the user's recipe editor dark mode, and for the
     * template editor, each top-level element (usually one shortcode per line) as a block.
     *
     * No double quotes: WordPress prints TinyMCE settings inside a double-quoted JavaScript string.
     *
     * @since 2.0.0
     * @param bool        $template  Whether this is the Recipe Template editor.
     * @param string|null $dark_mode Dark mode of the screen, or null for the recipe editor's.
     * @return string
     */
    public static function recipe_editor_content_style( $template = false, $dark_mode = null ) {
        $css = 'body{margin:12px 14px;color:#1e1e1e;font:14px/1.6 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Oxygen-Sans,Ubuntu,Cantarell,\'Helvetica Neue\',sans-serif}p{margin:0 0 10px}a{color:#007a55}';
        // Cooked's thin green scrollbar (as in the frame's modals and menus), when the text overflows.
        $css .= '::-webkit-scrollbar{width:6px;height:6px;background:transparent}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{border-radius:6px;background:rgba(0,192,134,.45)}::-webkit-scrollbar-thumb:hover{background:#00c086}@supports not selector(::-webkit-scrollbar){html{scrollbar-width:thin;scrollbar-color:rgba(0,192,134,.45) transparent}}';
        if ( $template ) {
            $css .= 'body{margin:12px}body>*{margin:0 0 8px;padding:8px 12px;border:1px solid #e3e5e8;border-radius:6px;background:#f6f7f8;color:#1e1e1e;font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}body>ul,body>ol{padding-left:32px}';
            // Headings keep their box but read as headings.
            $css .= 'body>h1,body>h2,body>h3,body>h4,body>h5,body>h6{font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Oxygen-Sans,Ubuntu,Cantarell,\'Helvetica Neue\',sans-serif;font-weight:600;line-height:1.3}body>h1{font-size:22px}body>h2{font-size:19px}body>h3{font-size:17px}body>h4{font-size:15px}body>h5{font-size:14px}body>h6{font-size:13px}';
        }

        $dark = 'body{background:#1f2328;color:#e4e6e8}a{color:#3dd6a3}';
        if ( $template ) {
            $dark .= 'body>*{border-color:#3a3f45;background:#262b31;color:#e4e6e8}';
        }

        $dark_mode = $dark_mode ?? \Cooked_Settings::editor_dark_mode();
        if ( 'enabled' === $dark_mode ) {
            $css .= $dark;
        } elseif ( 'auto' === $dark_mode ) {
            $css .= '@media (prefers-color-scheme:dark){' . $dark . '}';
        }

        return $css;
    }

    /**
     * Whether the classic (pre-2.0) admin screens are selected in Settings > General.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function use_classic_ui() {
        global $_cooked_settings;
        return ! empty( $_cooked_settings['admin_interface'] ) && in_array( 'classic', (array) $_cooked_settings['admin_interface'], true );
    }

    /**
     * Section menu entries (slug, name, icon) for a set of settings-style tabs.
     *
     * @since 2.0.0
     * @param array<string, array<string, mixed>> $tabs Tabs keyed by slug, each with 'name' and 'icon'.
     * @return array<int, array{slug: string, name: string, icon: string}>
     */
    private static function tab_sections( $tabs ) {
        $sections = [];
        foreach ( $tabs as $slug => $tab ) {
            $sections[] = [
                'slug' => $slug,
                'name' => $tab['name'],
                'icon' => $tab['icon'],
            ];
        }
        return $sections;
    }

    /**
     * Returns the frame screen slug for an admin page hook, or false.
     *
     * Matches on the `_page_{slug}` suffix: the prefix comes from the translated
     * "Recipes" menu title, so it differs per site language.
     *
     * @since 2.0.0
     * @param string $hook Admin page hook or screen ID.
     * @return string|false
     */
    private static function app_screen_for( $hook ) {
        if ( self::use_classic_ui() ) {
            return false;
        }
        foreach ( array_keys( self::app_screens() ) as $slug ) {
            $suffix = '_page_' . $slug;
            if ( substr( $hook, -strlen( $suffix ) ) === $suffix ) {
                return $slug;
            }
        }
        return false;
    }

    /**
     * Registers the admin asset hooks.
     */
    public function __construct() {
        add_action( 'admin_enqueue_scripts', [ &$this, 'admin_enqueues' ], 10, 1 );
        add_action( 'admin_enqueue_scripts', [ &$this, 'widget_enqueues' ], 11, 1 );
        add_action( 'admin_enqueue_scripts', [ &$this, 'admin_app_enqueues' ], 20, 1 );
        add_action( 'customize_controls_enqueue_scripts', [ &$this, 'enqueue_widgets' ], 10, 1 );
        add_action( 'admin_enqueue_scripts', [ &$this, 'register_legacy_handles' ] );
        add_action( 'customize_controls_enqueue_scripts', [ &$this, 'register_legacy_handles' ] );
        add_filter( 'admin_body_class', [ &$this, 'admin_body_class' ] );
    }

    /**
     * Adds a dedicated body class on the Cooked screens that use the admin frame.
     *
     * @since 2.0.0
     * @param string $classes Space-separated list of admin body classes.
     * @return string
     */
    public function admin_body_class( $classes ) {
        $screen = get_current_screen();
        if ( ! $screen ) {
            return $classes;
        }

        // The recipe editor's new layout (templates/admin/frame/recipe-layout.php).
        $is_recipe_editor = 'cp_recipe' === $screen->post_type && 'post' === $screen->base && ! self::use_classic_ui();
        if ( $is_recipe_editor ) {
            $classes .= ' cooked-recipe-editor';
        }

        $is_frame_screen = self::app_screen_for( $screen->id ) || SetupWizard::is_wizard_screen();
        if ( $is_frame_screen ) {
            $classes .= ' cooked-admin-page';
        }

        if ( $is_frame_screen || $is_recipe_editor ) {
            // The user's own dark mode (Settings > Design): Admin Dark Mode for the frame screens,
            // Recipe Editor Dark Mode for the editor.
            $dark_mode = $is_recipe_editor ? \Cooked_Settings::editor_dark_mode() : \Cooked_Settings::admin_dark_mode();
            if ( 'enabled' === $dark_mode ) {
                $classes .= ' cooked-admin-dark';
            } elseif ( 'auto' === $dark_mode ) {
                $classes .= ' cooked-admin-dark-auto';
            }
        }
        return $classes;
    }

    /**
     * Loads the admin frame (header, page tabs, section menu) on Cooked's admin screens.
     *
     * @since 2.0.0
     * @param string $hook The current admin page hook.
     * @return void
     */
    public function admin_app_enqueues( $hook ) {
        $current = self::app_screen_for( $hook );
        if ( ! $current ) {
            return;
        }

        $app_screens = self::app_screens();

        // Section menus: one entry per tab of the screen's fields (Settings, Import).
        $sections = [];
        if ( isset( $app_screens['cooked_settings'] ) ) {
            $sections['cooked_settings'] = self::tab_sections( \Cooked_Settings::tabs_fields() );
            $sections['cooked_import']   = self::tab_sections( \Cooked_Import::tabs_fields() );
        }
        if ( COOKED_DEV && $sections ) {
            $sections['cooked_settings'][] = [
				'slug' => 'developer',
				'name' => __( 'Developer', 'cooked' ),
				'icon' => 'code',
			];
        }

        $screens = [];
        foreach ( $app_screens as $slug => $screen ) {
            $screens[ $slug ] = [
                'title'    => $screen['title'],
                'url'      => admin_url( 'admin.php?page=' . $slug ),
                'canSave'  => $screen['canSave'],
                'sections' => isset( $sections[ $slug ] ) ? $sections[ $slug ] : [],
            ];
        }

        // The frame keeps the address on the screen's URL, so a reload opens the same template again.
        $edited_template = TemplatesScreen::PAGE === $current ? TemplatesScreen::edited_template() : null;
        if ( $edited_template ) {
            $screens[ TemplatesScreen::PAGE ]['url'] = TemplatesScreen::url( '' === $edited_template['key'] ? [ 'add' => '1' ] : [ 'template' => $edited_template['key'] ] );
        }

        $pages = [
            [
				'slug'  => 'cooked_settings',
				'label' => __( 'Settings', 'cooked' ),
			],
            [
				'slug'  => TemplatesScreen::PAGE,
				'label' => __( 'Templates', 'cooked' ),
			],
            [
				'slug'  => 'cooked_import',
				'label' => __( 'Import', 'cooked' ),
			],
            [
				'slug'  => 'cooked_welcome',
				'label' => __( 'What\'s New?', 'cooked' ),
			],
        ];
        if ( ! class_exists( 'Cooked_Pro_Plugin' ) ) {
            $pages[] = [
				'slug'      => 'cooked_pro',
				'label'     => __( 'Upgrade to Pro', 'cooked' ),
				'highlight' => true,
			];
        }
        $pages = array_values( array_filter( $pages, static fn( $page ) => isset( $screens[ $page['slug'] ] ) ) );
        foreach ( $pages as &$page ) {
            $page['url'] = admin_url( 'admin.php?page=' . $page['slug'] );
        }
        unset( $page );

        wp_enqueue_style( 'wp-components' );
        self::register_tom_select();
        wp_enqueue_style( 'cooked-tom-select' );
        wp_enqueue_script( 'cooked-admin-app', COOKED_URL . 'assets/js/cooked-admin-app.js', [ 'wp-element', 'wp-components', 'wp-a11y', 'cooked-admin-functions', 'cooked-tom-select' ], COOKED_VERSION, true );
        wp_localize_script(
            'cooked-admin-app',
            'cooked_admin_app_js_vars',
            [
				'version' => COOKED_VERSION,
				'isPro'   => class_exists( 'Cooked_Pro_Plugin' ),
				'docsUrl' => 'https://docs.cooked.pro/',
				'current' => $current,
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonces'  => [
					'fullChangelog' => wp_create_nonce( 'cooked_full_changelog' ),
				],
				'screens' => $screens,
				'pages'   => $pages,
				'i18n'    => [
					'title'               => class_exists( 'Cooked_Pro_Plugin' ) ? __( 'Cooked Pro', 'cooked' ) : __( 'Cooked', 'cooked' ),
					'documentation'       => __( 'Documentation', 'cooked' ),
					'save'                => __( 'Update Settings', 'cooked' ),
					'pages'               => __( 'Cooked pages', 'cooked' ),
					'sections'            => __( 'Sections', 'cooked' ),
					'sectionsScrollLeft'  => __( 'Scroll sections left', 'cooked' ),
					'sectionsScrollRight' => __( 'Scroll sections right', 'cooked' ),
					'skipToContent'       => __( 'Skip to content', 'cooked' ),
					/* translators: 1: Cooked screen, e.g. "Settings", 2: section, e.g. "General" */
					'shownSection'        => __( '%1$s: %2$s', 'cooked' ),
					'version'             => __( 'Version:', 'cooked' ),
					'changelog'           => __( 'Changelog', 'cooked' ),
					'changelogError'      => __( 'The changelog could not be loaded. Please try again.', 'cooked' ),
					/* translators: %s: a sample CSV file's name, e.g. "Small (1 recipe)" */
					'csvPreview'          => __( 'Sample CSV: %s', 'cooked' ),
					'csvError'            => __( 'The sample file could not be loaded. Please try again.', 'cooked' ),
					'csvImportError'      => __( 'This browser could not start the import. Download the file and upload it instead.', 'cooked' ),
					'download'            => __( 'Download', 'cooked' ),
					'importNow'           => __( 'Import Now', 'cooked' ),
					'searchLabel'         => __( 'Search settings', 'cooked' ),
					'searchPlaceholder'   => __( 'Search settings…', 'cooked' ),
					'searchEmpty'         => __( 'No settings found.', 'cooked' ),
					/* translators: %d: number of matching settings */
					'searchCount'         => __( '%d settings found. Use the up and down arrows to choose one.', 'cooked' ),
				],
			]
        );
    }

    /**
     * Registers Tom Select (searchable and styled select fields), used by the widgets'
     * recipe finder and the admin frame's settings selects.
     *
     * @since 2.0.0
     * @return void
     */
    private static function register_tom_select() {
        $min = COOKED_DEV ? '' : '.min';
        wp_register_style( 'cooked-tom-select', COOKED_URL . 'assets/vendor/tom-select/tom-select.default' . $min . '.css', [], '2.6.2' );
        wp_register_script( 'cooked-tom-select', COOKED_URL . 'assets/vendor/tom-select/tom-select.complete' . $min . '.js', [], '2.6.2', true );
    }

    /**
     * Registers the 1.x admin handles as aliases, so assets that list them as a dependency
     * still load. They do not provide the old libraries' APIs: Selectize maps to Tom Select,
     * and Switchery, Microplugin and Vue are empty.
     *
     * @since 2.0.0
     * @deprecated 2.0.0 Depend on cooked-essentials or cooked-tom-select instead.
     * @return void
     */
    public function register_legacy_handles() {
        self::register_tom_select();
        // The Customizer does not run admin_enqueues().
        wp_register_style( 'cooked-essentials', COOKED_URL . 'assets/css/essentials.min.css', [], COOKED_VERSION );
        wp_register_style( 'cooked-icons', false, [ 'cooked-essentials' ], COOKED_VERSION );
        wp_register_style( 'cooked-selectize', false, [ 'cooked-tom-select' ], COOKED_VERSION );
        wp_register_style( 'cooked-selectize-custom', false, [ 'cooked-selectize' ], COOKED_VERSION );
        wp_register_script( 'cooked-selectize', false, [ 'cooked-tom-select' ], COOKED_VERSION, true );
        wp_register_script( 'cooked-microplugin', false, [], COOKED_VERSION, true );
        wp_register_style( 'cooked-switchery', false, [], COOKED_VERSION );
        wp_register_script( 'cooked-switchery', false, [], COOKED_VERSION, true );
        wp_register_script( 'cooked-vue', false, [], COOKED_VERSION, false );
    }

    /**
     * Loads the recipe finder assets (Tom Select) for the widget forms.
     *
     * @return void
     */
    public static function enqueue_widgets() {
        $cooked_js_vars = [
            'rest_url'   => esc_url( get_rest_url() ),
            'rest_nonce' => wp_create_nonce( 'wp_rest' ),
        ];

        wp_enqueue_script( 'jquery' );

        // Tom Select (searchable select fields).
        self::register_tom_select();
        wp_enqueue_style( 'cooked-tom-select' );
        wp_enqueue_style( 'cooked-admin', COOKED_URL . 'assets/css/admin.min.css', [ 'cooked-tom-select' ], COOKED_VERSION );

        // Cooked Widgets JS.
        wp_register_script( 'cooked-widgets', COOKED_URL . 'assets/js/cooked-widgets.js', [ 'jquery', 'cooked-tom-select' ], COOKED_VERSION, true );
        wp_localize_script( 'cooked-widgets', 'cooked_widgets_js_vars', $cooked_js_vars );
        wp_enqueue_script( 'cooked-widgets' );
    }

    /**
     * Loads the widget form assets on the Widgets screen.
     *
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function widget_enqueues( $hook ) {
        if ( 'widgets.php' === $hook ) {
            self::enqueue_widgets();
        }
    }

    /**
     * Loads Cooked's admin styles and scripts on its own screens and the recipe editor.
     *
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function admin_enqueues( $hook ) {
        global $_cooked_settings;

        $cooked_admin_hooks = [
            'index.php',
            'post-new.php',
            'post.php',
            'edit.php',
            'cooked_templates',
            'cooked_settings',
            'cooked_import',
            'cooked_welcome',
            'cooked_pending',
            'cooked_pro',
            SetupWizard::PAGE,
        ];

        $min = COOKED_DEV ? '' : '.min';

        // Required Assets for Entire Admin (icon font, admin menu icon).
        wp_enqueue_style( 'cooked-essentials', COOKED_URL . 'assets/css/essentials.min.css', [], COOKED_VERSION );

        $load_cooked_admin_assets = false;

        foreach ( $cooked_admin_hooks as $hook_slug ) {
            // A menu page's hook is its parent's name, "_page_" and its slug.
            if ( $hook_slug === $hook || substr( $hook, -strlen( '_page_' . $hook_slug ) ) === '_page_' . $hook_slug ) {
                $load_cooked_admin_assets = true;
            }
        }

        if ( $load_cooked_admin_assets ) {

            if ( function_exists( 'get_current_screen' ) ) :

                $screen    = get_current_screen();
                $post_type = $screen ? $screen->post_type : '';

                if ( ( 'post-new.php' !== $hook && 'post.php' !== $hook && 'index.php' !== $hook && 'edit.php' !== $hook ) || ( 'post-new.php' === $hook && 'cp_recipe' === $post_type ) || ( 'post.php' === $hook && 'cp_recipe' === $post_type ) || ( 'edit.php' === $hook && 'cp_recipe' === $post_type ) ) : // widgets.php is covered by the first clause.
                    $enqueue = true;
                    add_thickbox();
                else :
                    $enqueue = false;
                endif;
            else :
                $enqueue = true;
            endif;

            if ( $enqueue ) :

                $old_recipes = get_transient( 'cooked_classic_recipes' );
                if ( $old_recipes && 'complete' !== $old_recipes && is_array( $old_recipes ) ) :
                    $total_old_recipes = count( $old_recipes );
                else :
                    $total_old_recipes = 0;
                endif;

                // The recipe editor uses the media library and the WordPress editor.
                wp_enqueue_media();
                wp_enqueue_editor();
                wp_enqueue_script( 'jquery' );
                wp_enqueue_script( 'wp-color-picker' );
                wp_enqueue_script( 'jquery-ui-core' );
                wp_enqueue_script( 'jquery-ui-draggable' );
                wp_enqueue_script( 'jquery-ui-resizable' );
                wp_enqueue_script( 'jquery-ui-sortable' );
                wp_enqueue_script( 'jquery-ui-slider' );

                wp_enqueue_script( 'cooked-conditions', COOKED_URL . 'assets/js/cooked-conditions.js', [ 'jquery', 'backbone' ], COOKED_VERSION, true );

                $wp_editor_roles_allowed = false;
                if ( is_user_logged_in() ) {
                    $user                    = wp_get_current_user();
                    $user_roles              = $user->roles;
                    $wp_editor_roles_allowed = isset( $_cooked_settings['recipe_wp_editor_roles'] ) && ! empty( array_intersect( $user_roles, $_cooked_settings['recipe_wp_editor_roles'] ) ) ? true : false;
                }

                $cooked_js_vars = [
                    'ajax_url'                       => admin_url( 'admin-ajax.php' ),
                    'cooked_plugin_url'              => COOKED_URL,
                    'time_format'                    => get_option( 'time_format', 'g:ia' ),
                    'i18n_remaining'                 => __( 'remaining', 'cooked' ),
                    'i18n_image_title'               => __( 'Add Image', 'cooked' ),
                    'i18n_image_change'              => __( 'Change Image', 'cooked' ),
                    'i18n_image_button'              => __( 'Use this Image', 'cooked' ),
                    'i18n_video_title'               => __( 'Add Video', 'cooked' ),
                    'i18n_video_change'              => __( 'Change Video', 'cooked' ),
                    'i18n_video_button'              => __( 'Use this Video', 'cooked' ),
                    'i18n_gallery_image_title'       => __( 'Add to Gallery', 'cooked' ),
                    'i18n_edit_image_title'          => __( 'Edit Gallery Item', 'cooked' ),
                    'i18n_edit_image_button'         => __( 'Update Gallery Item', 'cooked' ),
                    'i18n_change_image'              => __( 'Change image', 'cooked' ),
                    'i18n_remove_image'              => __( 'Remove image', 'cooked' ),
                    'i18n_copied'                    => __( 'Copied', 'cooked' ),
                    /* translators: %s: name of a recipe template. */
                    'i18n_uses_site_template'        => __( 'Uses the site template: %s', 'cooked' ),
                    /* translators: %s: name of a recipe template. */
                    'i18n_uses_template'             => __( 'Uses the %s template', 'cooked' ),
                    /* translators: %s: name of a recipe template. */
                    'i18n_follows_template'          => __( 'This recipe follows the %s template. Nothing to do here unless this one recipe needs a different layout.', 'cooked' ),
                    /* translators: %s: name of a recipe template. */
                    'i18n_go_back_to_template'       => __( 'Go back to %s', 'cooked' ),
                    'i18n_get_template_failed'       => __( 'The template could not be loaded. Nothing was changed, so it is safe to try again.', 'cooked' ),
                    /* translators: %s: name of a recipe template. */
                    'i18n_saved_as_template'         => __( 'Saved as the %s template. Update the recipe to let it follow the new template.', 'cooked' ),
                    'i18n_save_as_template_failed'   => __( 'The template could not be saved. Nothing was changed, so it is safe to try again.', 'cooked' ),
                    'i18n_layout_shortcodes'         => __( 'Shortcodes', 'cooked' ),
                    'i18n_layout_html'               => __( 'HTML', 'cooked' ),
                    'i18n_layout_default'            => __( 'Default', 'cooked' ),
                    'i18n_layout_options'            => __( 'Options', 'cooked' ),
                    /* translators: %s: name of a layout block, e.g. "Ingredients". */
                    'i18n_layout_options_for'        => __( 'Options: %s', 'cooked' ),
                    'i18n_layout_show'               => __( 'Show', 'cooked' ),
                    /* translators: %s: name of a layout block, e.g. "Ingredients". */
                    'i18n_layout_show_block'         => __( 'Show %s', 'cooked' ),
                    'i18n_layout_hide'               => __( 'Hide', 'cooked' ),
                    /* translators: %s: name of a layout block, e.g. "Ingredients". */
                    'i18n_layout_hide_block'         => __( 'Hide %s', 'cooked' ),
                    /* translators: %s: name of a layout block, e.g. "Ingredients". */
                    'i18n_layout_move_up'            => __( 'Move %s up', 'cooked' ),
                    /* translators: %s: name of a layout block, e.g. "Ingredients". */
                    'i18n_layout_move_down'          => __( 'Move %s down', 'cooked' ),
                    /* translators: 1: name of a layout block, e.g. "Ingredients", 2: its new position, 3: number of blocks. */
                    'i18n_layout_moved'              => __( '%1$s moved to position %2$d of %3$d.', 'cooked' ),
                    /* translators: %s: name of a layout block, e.g. "Ingredients". */
                    'i18n_layout_added'              => __( '%s added at the end.', 'cooked' ),
                    'i18n_confirm_clear_nutrition'   => __( 'Clear every nutrition value for this recipe? Nothing is saved until you update the recipe.', 'cooked' ),
                    /* translators: confirmation for migrating all ### recipes, where ### displays the total number for the migration. */
                    'i18n_confirm_migrate_recipes'   => sprintf( __( 'Please confirm that you are ready to migrate all %s recipes.', 'cooked' ), number_format( $total_old_recipes ) ),
                    'i18n_confirm_import_recipes'    => __( 'Please confirm that you are ready to import all recipes.', 'cooked' ),
                    'i18n_recipe_list_failed'        => __( 'The list of recipes could not be loaded. Nothing was changed, so it is safe to try again.', 'cooked' ),
                    /* translators: 1: number of recipes processed, 2: total number of recipes. */
                    'i18n_migration_stopped'         => __( 'The migration stopped after %1$s of %2$s recipes. It is safe to run it again: recipes that were already migrated are skipped.', 'cooked' ),
                    /* translators: 1: number of recipes that failed, 2: total number of recipes. */
                    'i18n_migration_incomplete'      => __( '%1$s of %2$s recipes could not be migrated. Make sure you are allowed to edit them, then run the migration again.', 'cooked' ),
                    /* translators: 1: number of recipes processed, 2: total number of recipes. */
                    'i18n_import_stopped'            => __( 'The import stopped after %1$s of %2$s recipes, and a few more may have been imported. Running it again imports every recipe again, so check your draft recipes for duplicates.', 'cooked' ),
                    /* translators: 1: number of recipes that failed, 2: total number of recipes. */
                    'i18n_import_incomplete'         => __( '%1$s of %2$s recipes could not be imported. Running the import again imports every recipe again, so check your draft recipes for duplicates.', 'cooked' ),
                    'i18n_confirm_csv_import'        => __( 'Are you sure you want to import recipes from this CSV file?', 'cooked' ),
                    'i18n_csv_no_file'               => __( 'Please select a CSV file.', 'cooked' ),
                    'i18n_csv_invalid_file'          => __( 'Please select a valid CSV file.', 'cooked' ),
                    'i18n_uploading'                 => __( 'Uploading...', 'cooked' ),
                    'i18n_processing'                => __( 'Processing...', 'cooked' ),
                    'i18n_recipes_imported'          => __( 'recipes imported', 'cooked' ),
                    'i18n_errors'                    => __( 'Errors:', 'cooked' ),
                    'i18n_import_ranges'             => __( 'Amounts with a range, such as 2-3, are not supported and show as a wrong number. Edit these recipes, enter one amount (e.g. 2) and put the range in the item name:', 'cooked' ),
                    'i18n_posts_searching'           => __( 'Looking for posts...', 'cooked' ),
                    'i18n_posts_none'                => __( 'No posts show recipes from another plugin.', 'cooked' ),
                    /* translators: %s: number of posts. */
                    'i18n_posts_found'               => __( 'Posts with recipes from another plugin: %s', 'cooked' ),
                    'i18n_posts_failed'              => __( 'The posts could not be loaded. Nothing was changed, so it is safe to try again.', 'cooked' ),
                    /* translators: %s: number of blocks and shortcodes in a post. */
                    'i18n_posts_to_replace'          => __( '%s to replace', 'cooked' ),
                    'i18n_posts_unchanged'           => __( 'Stays as it is', 'cooked' ),
                    'i18n_posts_select'              => __( 'Select at least one post.', 'cooked' ),
                    /* translators: 1: number of posts done, 2: number of posts selected. */
                    'i18n_posts_progress'            => __( 'Posts updated: %1$s of %2$s', 'cooked' ),
                    /* translators: 1: number of posts done, 2: number of posts selected. */
                    'i18n_posts_stopped'             => __( 'Stopped. Posts updated: %1$s of %2$s. It is safe to try again.', 'cooked' ),
                    'i18n_edit'                      => __( 'Edit', 'cooked' ),
                    /* translators: %s: title of a post. */
                    'i18n_edit_post'                 => __( 'Edit %s', 'cooked' ),
                    'i18n_posts_replaced'            => __( 'Replaced', 'cooked' ),
                    'i18n_import_failed'             => __( 'Import failed.', 'cooked' ),
                    'i18n_failed_process_csv'        => __( 'Failed to process CSV file.', 'cooked' ),
                    'i18n_failed_upload_csv'         => __( 'Failed to upload CSV file.', 'cooked' ),
                    'i18n_file_upload_failed'        => __( 'File upload failed.', 'cooked' ),
                    'i18n_hrs'                       => __( 'hrs', 'cooked' ),
                    'i18n_mins'                      => __( 'mins', 'cooked' ),
                    'i18n_confirm_calculate_related' => __( 'Pre-calculate related recipes for all published recipes? This may take a while on large sites.', 'cooked' ),
                    /* translators: 1: date and time, 2: number of recipes */
                    'i18n_last_calculated'           => __( 'Last: %1$s · %2$s recipes', 'cooked' ),
                    'i18n_needs_attention'           => __( 'Needs attention', 'cooked' ),
                    'checklist_states'               => \Cooked\Recipe\Checklist::states(),
                    /* translators: %s: a time found in a step, e.g. "30 minutes". */
                    'i18n_add_timer'                 => __( 'Add timer: %s', 'cooked' ),
                    'timer_words'                    => self::timer_words(),
                    'wp_editor_roles_allowed'        => $wp_editor_roles_allowed ? '1' : '',
                    'cooked_import_nonce'            => wp_create_nonce( 'cooked_admin_import' ),
                    'cooked_migrate_nonce'           => wp_create_nonce( 'cooked_migrate_recipes' ),
                    'cooked_import_recipes_nonce'    => wp_create_nonce( 'cooked_import_recipes' ),
                    'cooked_get_template_nonce'      => wp_create_nonce( 'cooked_get_template' ),
                    'cooked_save_as_template_nonce'  => wp_create_nonce( 'cooked_save_as_template' ),
                    'cooked_gallery_preview_nonce'   => wp_create_nonce( 'cooked_gallery_preview' ),
                ];

                // Cooked Admin Style Assets
                // Tooltips (Floating UI, vendored — see assets/vendor/floating-ui/README.md).
                wp_register_script( 'cooked-floating-ui-core', COOKED_URL . 'assets/vendor/floating-ui/floating-ui.core.umd.min.js', [], '1.8.0', true );
                wp_register_script( 'cooked-floating-ui-dom', COOKED_URL . 'assets/vendor/floating-ui/floating-ui.dom.umd.min.js', [ 'cooked-floating-ui-core' ], '1.8.0', true );

                // Tom Select, for the frame screens and the recipe editor's new layout.
                self::register_tom_select();
                \Cooked_Recipe_Meta::register_bulk_add_script();
                wp_register_script( 'cooked-admin-functions', COOKED_URL . 'assets/js/cooked-admin-functions' . $min . '.js', [ 'jquery', 'cooked-floating-ui-dom', 'cooked-tom-select', 'cooked-bulk-add' ], COOKED_VERSION, true );
                wp_enqueue_style( 'cooked-tom-select' );
                wp_enqueue_style( 'cooked-admin', COOKED_URL . 'assets/css/admin.min.css', [ 'cooked-tom-select' ], COOKED_VERSION );
                wp_enqueue_style( 'wp-color-picker' );

                // Styles inside the direction step editors that the script creates (new layout).
                $cooked_js_vars['editor_content_style'] = self::use_classic_ui() ? '' : self::recipe_editor_content_style();

                // Cooked Admin Script.
                wp_localize_script( 'cooked-admin-functions', 'cooked_admin_functions_js_vars', $cooked_js_vars );
                wp_enqueue_script( 'cooked-admin-functions' );

                // The minified admin bundle already includes these scripts.
                if ( COOKED_DEV ) {
                    wp_enqueue_script( 'cooked-layout-editor', COOKED_URL . 'assets/js/cooked-layout-editor.js', [ 'cooked-admin-functions' ], COOKED_VERSION, true );
                    wp_enqueue_script( 'cooked-template-switch', COOKED_URL . 'assets/js/cooked-template-switch.js', [ 'cooked-admin-functions' ], COOKED_VERSION, true );
                    wp_enqueue_script( 'cooked-migration', COOKED_URL . 'assets/js/cooked-migration.js', [ 'cooked-admin-functions' ], COOKED_VERSION, true );
                    wp_enqueue_script( 'cooked-recipe-assistant', COOKED_URL . 'assets/js/cooked-recipe-assistant.js', [ 'cooked-admin-functions' ], COOKED_VERSION, true );
                }
            endif;
        }
    }

    /**
     * The words that name times in a step's text, for the timer suggestions: in the user's language
     * and in the recipe's. The script always knows the English words too.
     *
     * @since 2.0.0
     * @return array<string, string> Comma-separated words.
     */
    private static function timer_words() {
        global $post;

        $post_id = $post instanceof \WP_Post ? $post->ID : 0;
        $locale  = \Cooked_Multilingual::get_post_locale( $post_id );
        $words   = self::translated_timer_words();

        // False when it is the user's language too, or not installed.
        if ( switch_to_locale( $locale ) ) {
            foreach ( self::translated_timer_words() as $key => $list ) {
                $words[ $key ] .= ', ' . $list;
            }
            restore_previous_locale();
        }

        /**
         * Filters the words that name times in a step's text, for the timer suggestions.
         *
         * @since 2.0.0
         * @param array<string, string> $words   Comma-separated words: 'hours', 'minutes', 'seconds', 'and'
         *                                       ("1 hour and 15 minutes") and 'range' ("25 to 30 minutes").
         * @param int                   $post_id Recipe ID, or 0.
         * @param string                $locale  Locale of the recipe.
         */
        return (array) apply_filters( 'cooked_timer_words', $words, $post_id, $locale );
    }

    /**
     * The timer words in the current language.
     *
     * @return array<string, string>
     */
    private static function translated_timer_words() {
        return [
            /* translators: comma-separated words and abbreviations for hours, used to find times in a step's text. */
            'hours'   => __( 'hours, hour, hrs, hr, h', 'cooked' ),
            /* translators: comma-separated words and abbreviations for minutes, used to find times in a step's text. */
            'minutes' => __( 'minutes, minute, mins, min', 'cooked' ),
            /* translators: comma-separated words and abbreviations for seconds, used to find times in a step's text. */
            'seconds' => __( 'seconds, second, secs, sec', 'cooked' ),
            /* translators: comma-separated words between the parts of a time, as in "1 hour and 15 minutes". */
            'and'     => _x( 'and', 'between the parts of a time', 'cooked' ),
            /* translators: comma-separated words between the two numbers of a range, as in "25 to 30 minutes". */
            'range'   => _x( 'to, or', 'between the numbers of a range', 'cooked' ),
        ];
    }
}
