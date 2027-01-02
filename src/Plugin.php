<?php
/**
 * Main plugin class
 *
 * @package     Cooked
 * @subpackage  Core
 * @since       1.0.0
 */

namespace Cooked;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin Class.
 *
 * @since 1.0.0
 */
final class Plugin {

    /**
     * The single plugin instance.
     *
     * @var \Cooked_Plugin|null
     * @since 1.0.0
     */
    private static $instance = null;

    /**
     * Cooked Roles Object.
     *
     * @var \Cooked_Roles
     * @since 1.0.0
     */
    public $roles;

    /**
     * Cooked Admin Menus Object.
     *
     * @var \Cooked_Admin_Menus
     * @since 1.0.0
     */
    public $admin_menus;

    /**
     * Cooked Admin Enqueues Object.
     *
     * @var \Cooked_Admin_Enqueues
     * @since 1.0.0
     */
    public $admin_enqueues;

    /**
     * Cooked Enqueues Object.
     *
     * @var \Cooked_Enqueues
     * @since 1.0.0
     */
    public $enqueues;

    /**
     * Cooked Settings Object.
     *
     * @var \Cooked_Settings
     * @since 1.0.0
     */
    public $admin_settings;

    /**
     * Cooked Migration Object.
     *
     * @var \Cooked_Migration
     * @since 1.0.0
     */
    public $migration;

    /**
     * Cooked Updates Object.
     *
     * @var \Cooked_Updates
     * @since 1.0.0
     */
    public $updates;

    /**
     * Cooked Post Types Object.
     *
     * @var \Cooked_Post_Types
     * @since 1.0.0
     */
    public $post_types;

    /**
     * Cooked Recipe Meta Object.
     *
     * @var \Cooked_Recipe_Meta
     * @since 1.0.0
     */
    public $recipe_meta;

    /**
     * Cooked Measurements Object.
     *
     * @var \Cooked_Measurements
     * @since 1.0.0
     */
    public $measurements;

    /**
     * Cooked Users Object.
     *
     * @var \Cooked_Users
     * @since 1.0.0
     */
    public $users;

    /**
     * Cooked Recipes Object.
     *
     * @var \Cooked_Recipes
     * @since 1.0.0
     */
    public $recipes;

    /**
     * Cooked Shortcodes Object.
     *
     * @var \Cooked_Shortcodes
     * @since 1.0.0
     */
    public $shortcodes;

    /**
     * Cooked Ajax Object.
     *
     * @var \Cooked_Ajax
     * @since 1.0.0
     */
    public $ajax;

    /**
     * Cooked Functions Object.
     *
     * @var \Cooked_Functions
     * @since 1.0.0
     */
    public $functions;

    /**
     * Cooked Widgets Object.
     *
     * @var \Cooked_Widgets
     * @since 1.0.0
     */
    public $widget;

    /**
     * Cooked Gutenberg Object.
     *
     * @var \Cooked_Gutenberg
     * @since 1.0.0
     */
    public $gutenberg;

    /**
     * Cooked Elementor Object.
     *
     * @var \Cooked_Elementor
     * @since 1.0.0
     */
    public $elementor;

    /**
     * Cooked Rank Math SEO Object.
     *
     * @var \Cooked_RankMathSEO
     * @since 1.8.9
     */
    public $rankmathseo;

    /**
     * Cooked Yoast SEO Object.
     *
     * @var \Cooked_YoastSEO
     * @since 1.8.9
     */
    public $yoastseo;

    /**
     * Cooked Multilingual Object.
     *
     * @var \Cooked_Multilingual
     * @since 1.12.0
     */
    public $multilingual;

    /**
     * Cooked Related Recipes Object.
     *
     * @var \Cooked_Related_Recipes
     * @since 1.12.0
     */
    public $related_recipes;

    /**
     * Cooked Extra Object.
     *
     * @var \Cooked_Plugin_Extra
     * @since 1.8.7
     */
    public $extra;

    /**
     * Cooked Pixwell Theme Support Object.
     *
     * @var \Cooked_Pixwell
     * @since 1.16.0
     */
    public $pixwell;

    /**
     * Cooked Pro version check Object.
     *
     * @var \Cooked\Admin\ProCompat
     * @since 2.0.0
     */
    public $pro_compat;

    /**
     * Site Health test Object.
     *
     * @var \Cooked\Admin\SiteHealth
     * @since 2.0.0
     */
    public $site_health;

    /**
     * AI agent abilities Object.
     *
     * @var \Cooked\Abilities\Abilities
     * @since 2.0.0
     */
    public $abilities;

    /**
     * Editor blocks Object.
     *
     * @var \Cooked\Blocks\Blocks
     * @since 2.0.0
     */
    public $blocks;

    /**
     * Recipe templates Object.
     *
     * @var \Cooked\Recipe\Templates
     * @since 2.0.0
     */
    public $templates;

    /**
     * Template preview Object.
     *
     * @var \Cooked\Recipe\TemplatePreview
     * @since 2.0.0
     */
    public $template_preview;

    /**
     * Templates screen Object.
     *
     * @var \Cooked\Admin\TemplatesScreen
     * @since 2.0.0
     */
    public $templates_screen;

    /**
     * Setup wizard Object.
     *
     * @var \Cooked\Admin\SetupWizard
     * @since 2.0.0
     */
    public $setup_wizard;

    /**
     * Usage data Object.
     *
     * @var \Cooked\System\Telemetry
     * @since 2.0.0
     */
    public $telemetry;

    /**
     * Main Cooked_Plugin Instance.
     *
     * Insures that only one instance of Cooked_Plugin exists in memory at any one
     * time. Also prevents needing to define globals everywhere.
     *
     * @since 1.0.0
     * @static
     * @staticvar array $instance
     * @uses Cooked_Plugin::setup_constants() Setup the constants needed.
     * @uses Cooked_Plugin::includes() Include the required files.
     * @uses Cooked_Plugin::load_textdomain() load the language files.
     * @see Cooked()
     * @return \Cooked_Plugin
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new \Cooked_Plugin();
            self::$instance->setup_constants();

            add_action( 'init', [ self::$instance, 'load_textdomain' ] );
            add_action( 'change_locale', [ self::$instance, 'load_textdomain' ] );
            add_action( 'plugins_loaded', [ self::$instance, 'check_plugin_update' ] );

            if ( COOKED_DEV ) {
                add_filter( 'style_loader_src', [ self::class, 'dev_asset_version' ] );
                add_filter( 'script_loader_src', [ self::class, 'dev_asset_version' ] );
            }

            self::$instance->includes();
            self::$instance->roles       = new \Cooked_Roles();
            self::$instance->admin_menus = new \Cooked_Admin_Menus();

            if ( is_admin() ) {
                self::$instance->admin_enqueues = new \Cooked_Admin_Enqueues();
            } else {
                self::$instance->enqueues = new \Cooked_Enqueues();
            }

            self::$instance->admin_settings  = new \Cooked_Settings();
            self::$instance->migration       = new \Cooked_Migration();
            self::$instance->related_recipes = new \Cooked_Related_Recipes();
            self::$instance->updates         = new \Cooked_Updates();
            self::$instance->post_types      = new \Cooked_Post_Types();
            self::$instance->recipe_meta     = new \Cooked_Recipe_Meta();
            self::$instance->templates       = new \Cooked\Recipe\Templates();
            self::$instance->measurements    = new \Cooked_Measurements();
            self::$instance->users           = new \Cooked_Users();
            self::$instance->recipes         = $GLOBALS['Cooked_Recipes'];
            self::$instance->shortcodes      = new \Cooked_Shortcodes();
            self::$instance->ajax            = new \Cooked_Ajax();
            self::$instance->functions       = new \Cooked_Functions();
            self::$instance->widget          = new \Cooked_Widgets();
            self::$instance->gutenberg       = new \Cooked_Gutenberg();
            self::$instance->elementor       = new \Cooked_Elementor();
            self::$instance->extra           = new \Cooked_Plugin_Extra();
            self::$instance->multilingual    = new \Cooked_Multilingual();
            self::$instance->pixwell         = new \Cooked_Pixwell();
            self::$instance->pro_compat      = new \Cooked\Admin\ProCompat();
            self::$instance->site_health     = new \Cooked\Admin\SiteHealth();
            self::$instance->abilities       = new \Cooked\Abilities\Abilities();
            self::$instance->blocks          = new \Cooked\Blocks\Blocks();
            self::$instance->setup_wizard    = new \Cooked\Admin\SetupWizard();
            self::$instance->telemetry       = new \Cooked\System\Telemetry();

            if ( is_admin() ) {
                self::$instance->templates_screen = new \Cooked\Admin\TemplatesScreen();
            } else {
                self::$instance->template_preview = new \Cooked\Recipe\TemplatePreview();
            }

            self::$instance->module_setup();

            add_action( 'init', [ self::$instance, 'initialize_plugin_support' ], 10 );

            do_action( 'cooked_loaded' );
        }

        return self::$instance;
    }

    /**
     * Initialize module support.
     *
     * @since 1.0.0
     * @return void
     */
    private function module_setup() {
        // Look for Cooked Modules.
        $modules = file_exists( COOKED_DIR . 'modules' ) ? scandir( COOKED_DIR . 'modules' ) : false;
        if ( $modules ) :
            foreach ( $modules as $module_name ) :
                if ( '.' !== $module_name && '..' !== $module_name ) :
                    if ( file_exists( COOKED_DIR . 'modules/' . esc_attr( $module_name ) . '/' . esc_attr( $module_name ) . '.php' ) ) :
                        require_once COOKED_DIR . 'modules/' . esc_attr( $module_name ) . '/' . esc_attr( $module_name ) . '.php';
                    endif;
                endif;
            endforeach;
        endif;

        // Look for Cooked Modules in Parent Theme.
        $parent_theme_folder = trailingslashit( get_template_directory() );
        $modules             = file_exists( $parent_theme_folder . 'cooked-modules' ) ? scandir( $parent_theme_folder . 'cooked-modules' ) : false;
        if ( $modules ) :
            foreach ( $modules as $module_name ) :
                if ( '.' !== $module_name && '..' !== $module_name ) :
                    if ( file_exists( $parent_theme_folder . 'cooked-modules/' . esc_attr( $module_name ) . '/' . esc_attr( $module_name ) . '.php' ) ) :
                        require_once $parent_theme_folder . 'cooked-modules/' . esc_attr( $module_name ) . '/' . esc_attr( $module_name ) . '.php';
                    endif;
                endif;
            endforeach;
        endif;

        // Look for Cooked Modules in Child Theme (if one is active).
        $child_theme_folder = trailingslashit( get_stylesheet_directory() );
        if ( $child_theme_folder !== $parent_theme_folder ) :
            $modules = file_exists( $child_theme_folder . 'cooked-modules' ) ? scandir( $child_theme_folder . 'cooked-modules' ) : false;
            if ( $modules ) :
                foreach ( $modules as $module_name ) :
                    if ( '.' !== $module_name && '..' !== $module_name ) :
                        if ( file_exists( $child_theme_folder . 'cooked-modules/' . esc_attr( $module_name ) . '/' . esc_attr( $module_name ) . '.php' ) ) :
                            require_once $child_theme_folder . 'cooked-modules/' . esc_attr( $module_name ) . '/' . esc_attr( $module_name ) . '.php';
                        endif;
                    endif;
                endforeach;
            endif;
        endif;
    }

    /**
     * Initialize plugin support.
     *
     * @since 1.0.0
     * @return void
     */
    public function initialize_plugin_support() {
        if ( self::is_plugin_active( 'wordpress-seo/wp-seo.php' ) ) {
            $this->yoastseo = new \Cooked_YoastSEO();
        }

        if ( self::is_plugin_active( 'seo-by-rank-math/rank-math.php' ) ) {
            $this->rankmathseo = new \Cooked_RankMathSEO();
        }
    }

    /**
     * Whether a plugin is active on this site or for the whole network.
     *
     * @param string $plugin Plugin file, relative to the plugins folder.
     * @return bool
     */
    private static function is_plugin_active( $plugin ) {
        $active = apply_filters( 'active_plugins', get_option( 'active_plugins', [] ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
        if ( is_array( $active ) && in_array( $plugin, $active, true ) ) {
            return true;
        }

        $network_active = is_multisite() ? get_site_option( 'active_sitewide_plugins', [] ) : [];

        return is_array( $network_active ) && isset( $network_active[ $plugin ] );
    }

    /**
     * Stores the current version after an update.
     *
     * @since 1.10.0
     * @return void
     */
    public function check_plugin_update() {
        $current_version = get_option( 'cooked_version', '0' );

        if ( version_compare( $current_version, COOKED_VERSION, '<' ) ) {
            update_option( 'cooked_version', COOKED_VERSION );
        }
    }

    /**
     * Throw error on object clone.
     *
     * The whole idea of the singleton design pattern is that there is a single
     * object therefore, we don't want the object to be cloned.
     *
     * @since 1.0.0
     * @access protected
     * @return void
     */
    public function __clone() {
        // Cooked is a singleton, so it cannot be cloned.
    }

    /**
     * Disable unserializing of the class.
     *
     * @since 1.0.0
     * @access protected
     * @return void
     */
    public function __wakeup() {
        // Cooked is a singleton, so it cannot be unserialized.
    }

    /**
     * The main plugin file (cooked.php), which the path and URL constants are based on.
     *
     * @since 2.0.0
     * @return string
     */
    private static function main_file() {
        return dirname( __DIR__ ) . '/cooked.php';
    }

    /**
     * Setup plugin constants.
     *
     * @access private
     * @since 1.0.0
     * @return void
     */
    private function setup_constants() {
        // Plugin Folder Path.
        if ( ! defined( 'COOKED_DIR' ) ) {
            define( 'COOKED_DIR', plugin_dir_path( self::main_file() ) );
        }

        // Plugin Folder Name.
        if ( ! defined( 'COOKED_FOLDER' ) ) {
            $foldername = untrailingslashit( str_replace( 'cooked.php', '', plugin_basename( self::main_file() ) ) );
            define( 'COOKED_FOLDER', $foldername );
        }

        // Plugin Root File.
        if ( ! defined( 'COOKED_PLUGIN_FILE' ) ) {
            define( 'COOKED_PLUGIN_FILE', self::main_file() );
        }

        // Plugin Folder URL.
        if ( ! defined( 'COOKED_URL' ) ) {
            define( 'COOKED_URL', plugin_dir_url( self::main_file() ) );
        }

        // WordPress Ajax URL.
        if ( ! defined( 'COOKED_AJAX_URL' ) ) {
            define( 'COOKED_AJAX_URL', admin_url( 'admin-ajax.php' ) );
        }

        // Make sure CAL_GREGORIAN is defined.
        if ( ! defined( 'CAL_GREGORIAN' ) ) {
            define( 'CAL_GREGORIAN', 1 );
        }

        // Time Format.
        if ( ! defined( 'COOKED_TIME_FORMAT' ) ) {
            define( 'COOKED_TIME_FORMAT', get_option( 'time_format', 'g:ia' ) );
        }

        // Date Format.
        if ( ! defined( 'COOKED_DATE_FORMAT' ) ) {
            define( 'COOKED_DATE_FORMAT', get_option( 'date_format', 'F j, Y' ) );
        }
    }

    /**
     * Include required files.
     *
     * @access private
     * @since 1.0.0
     * @return void
     */
    private function includes() {
        global $Cooked_Recipes;
        $Cooked_Recipes = new \Cooked_Recipes();
        require_once COOKED_DIR . 'src/functions.php';
        add_action( 'init', [ 'Cooked_Allergens', 'init' ] );
        add_action( 'init', [ \Cooked\Recipe\Checklist::class, 'init' ] );

        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            \WP_CLI::add_command( 'cooked tools', 'Cooked_CLI_Tools_Command' );
        }
    }

    /**
     * With COOKED_DEV on, version Cooked's own CSS and JS by their modification time so the
     * browser picks up every rebuild instead of a cached copy.
     *
     * @since 2.0.0
     * @param string $src Asset URL.
     * @return string
     */
    public static function dev_asset_version( $src ) {
        if ( ! is_string( $src ) || 0 !== strpos( $src, COOKED_URL ) ) {
            return $src;
        }

        $path = COOKED_DIR . strtok( substr( $src, strlen( COOKED_URL ) ), '?' );

        return file_exists( $path ) ? add_query_arg( 'ver', filemtime( $path ), $src ) : $src;
    }

    /**
     * Loads the plugin language files.
     *
     * @access public
     * @since 1.0.0
     * @return void
     */
    public function load_textdomain() {
        // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Bundled translations.
        load_plugin_textdomain( 'cooked', false, COOKED_FOLDER . '/languages' );

        // WordPress does not apply this filter itself.
        $locale = apply_filters( 'plugin_locale', determine_locale(), 'cooked' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
        $mofile = '/cooked-' . $locale . '.mo';

        // WordPress reads a file in wp-content/languages/plugins instead of the bundled one. Texts it leaves out come from the bundled one.
        if ( is_readable( WP_LANG_DIR . '/plugins' . $mofile ) ) {
            load_textdomain( 'cooked', WP_LANG_DIR . '/plugins' . $mofile );
            if ( is_readable( COOKED_DIR . 'languages' . $mofile ) ) {
                load_textdomain( 'cooked', COOKED_DIR . 'languages' . $mofile );
            }
        }
    }
}
