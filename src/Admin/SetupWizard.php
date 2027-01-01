<?php
/**
 * Setup wizard
 *
 * @package     Cooked
 * @subpackage  Setup Wizard
 * @since       2.0.0
 */

namespace Cooked\Admin;

use Cooked\Recipe\Templates;
use Cooked\System\Telemetry;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * SetupWizard Class
 *
 * Guides a new site through the settings it needs, one step per page load. It opens once after a
 * fresh install, and a notice links to it until it is finished or closed. Most steps list
 * settings that already exist, so their fields and sanitizing come from Cooked_Settings.
 *
 * @since 2.0.0
 */
class SetupWizard {

    /**
     * Page slug.
     */
    const PAGE = 'cooked_setup';

    /**
     * Capability to run the wizard.
     */
    const CAPABILITY = 'edit_cooked_settings';

    /**
     * Option with the wizard's status ("pending", "completed" or "dismissed") and the steps that
     * are "done" or "skipped". It does not exist on sites that never needed the wizard.
     */
    const OPTION = 'cooked_setup_wizard';

    /**
     * Transient that opens the wizard right after the activation.
     */
    const REDIRECT_TRANSIENT = 'cooked_setup_redirect';

    /**
     * Actions (admin-post.php). Their nonces also contain the step.
     */
    const SAVE_ACTION    = 'cooked_setup_save';
    const SKIP_ACTION    = 'cooked_setup_skip';
    const DISMISS_ACTION = 'cooked_setup_dismiss';

    /**
     * First and last step.
     */
    const FIRST_STEP = 'welcome';
    const LAST_STEP  = 'finish';

    /**
     * Registers the hooks.
     */
    public function __construct() {
        register_activation_hook( COOKED_PLUGIN_FILE, [ __CLASS__, 'activation' ] );

        add_action( 'admin_init', [ $this, 'maybe_redirect' ] );
        // After Menus, so the menu exists.
        add_action( 'admin_menu', [ $this, 'add_page' ], 11 );
        add_action( 'admin_head', [ $this, 'maybe_hide_menu_item' ] );
        add_action( 'admin_notices', [ $this, 'pending_notice' ] );
        add_filter( 'admin_title', [ $this, 'admin_title' ] );
        add_action( 'admin_post_' . self::SAVE_ACTION, [ $this, 'handle_save' ] );
        add_action( 'admin_post_' . self::SKIP_ACTION, [ $this, 'handle_skip' ] );
        add_action( 'admin_post_' . self::DISMISS_ACTION, [ $this, 'handle_dismiss' ] );
    }

    /**
     * Prepares the wizard on a fresh install. A network activation covers many sites, so it is left out.
     *
     * @param bool $network_wide Whether the plugin is activated for the whole network.
     * @return void
     */
    public static function activation( $network_wide = false ) {
        if ( $network_wide || ! self::is_fresh_install() ) {
            return;
        }

        self::save_state( 'pending', [] );

        if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            set_transient( self::REDIRECT_TRANSIENT, 1, MINUTE_IN_SECONDS );
        }
    }

    /**
     * Whether Cooked was never used on this site: no stored version, settings or recipes.
     *
     * @return bool
     */
    public static function is_fresh_install() {
        foreach ( [ self::OPTION, 'cooked_settings', 'cooked_settings_version', 'cooked_version' ] as $option ) {
            if ( false !== get_option( $option ) ) {
                return false;
            }
        }

        return ! get_posts(
            [
                'post_type'      => 'cp_recipe',
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
            ]
        );
    }

    /**
     * Opens the wizard once after the activation.
     *
     * @return void
     */
    public function maybe_redirect() {
        if ( self::should_redirect() ) {
            wp_safe_redirect( self::step_url() );
            exit;
        }
    }

    /**
     * Whether this request should open the wizard. Uses up the transient when it could.
     *
     * @return bool
     */
    public static function should_redirect() {
        global $pagenow;

        if ( ! self::is_pending() || wp_doing_ajax() || is_network_admin() || defined( 'IFRAME_REQUEST' ) || 'admin-post.php' === $pagenow ) {
            return false;
        }

        // Only page views: a redirect would lose a submitted form.
        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
            return false;
        }

        if ( ! current_user_can( self::CAPABILITY ) || ! get_transient( self::REDIRECT_TRANSIENT ) ) {
            return false;
        }

        delete_transient( self::REDIRECT_TRANSIENT );

        // Several plugins were activated at once: the notice is enough.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Query var of WordPress's own redirect.
        if ( isset( $_GET['activate-multi'] ) || self::is_wizard_screen() ) {
            return false;
        }

        /**
         * Filters whether the setup wizard opens after Cooked is activated on a new site.
         *
         * @since 2.0.0
         * @param bool $redirect Whether to open it.
         */
        return (bool) apply_filters( 'cooked_setup_wizard_redirect', true );
    }

    /**
     * Whether the wizard still has to be finished or closed.
     *
     * @return bool
     */
    public static function is_pending() {
        return 'pending' === self::state()['status'];
    }

    /**
     * Whether the current page is the wizard.
     *
     * @return bool
     */
    public static function is_wizard_screen() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin page query var.
        return isset( $_GET['page'] ) && self::PAGE === $_GET['page'];
    }

    /**
     * Whether the current admin screen belongs to Cooked: a recipe screen or a page of its menu.
     *
     * @return bool
     */
    public static function is_cooked_screen() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        return $screen && ( 'cp_recipe' === $screen->post_type || 'cooked_recipes_menu' === $screen->parent_base );
    }

    /**
     * Asks a site that has finished with the wizard, or never needed it, to go through the steps
     * that were added since. An unfinished wizard only opens the changed steps again. Used when
     * Cooked Pro is activated, before its own steps are registered.
     *
     * @param string[] $changed Existing steps to go through again, because they get new settings.
     * @return void
     */
    public static function reopen( $changed = [] ) {
        $state = self::state();
        $steps = $state['steps'];
        if ( 'pending' !== $state['status'] ) {
            $known  = array_diff_key( self::all_steps(), [ self::LAST_STEP => true ] );
            $steps += array_fill_keys( array_keys( $known ), 'skipped' );
        }

        self::save_state( 'pending', array_diff_key( $steps, array_flip( $changed ) ) );
    }

    /**
     * The steps the current user can take, in order.
     *
     * @return array<string, array<string, mixed>> Steps by ID.
     */
    public static function get_steps() {
        $steps = array_filter(
            self::all_steps(),
            static function ( $step ) {
                return empty( $step['capability'] ) || current_user_can( $step['capability'] );
            }
        );
        uasort(
            $steps,
            static function ( $a, $b ) {
                return $a['priority'] <=> $b['priority'];
            }
        );

        return $steps;
    }

    /**
     * The steps for all users, unordered.
     *
     * A step has a 'name', a 'priority' and a 'desc', and optionally:
     * - 'fields': keys of existing settings to show and save;
     * - 'view': callable that prints more of the form, before the fields;
     * - 'handler': callable that gets the submitted form (unslashed) after the fields are saved,
     *   and returns true or a WP_Error to stay on the step;
     * - 'capability': needed besides SetupWizard::CAPABILITY.
     *
     * @return array<string, array<string, mixed>> Steps by ID.
     */
    private static function all_steps() {
        $steps = [
            self::FIRST_STEP => [
                'name'     => __( 'Welcome', 'cooked' ),
                'priority' => 10,
                'desc'     => __( 'A few questions to get your recipe site ready. It takes about two minutes, every step can be skipped, and you can change everything later in the settings.', 'cooked' ),
            ],
            'recipes_page'   => [
                'name'     => __( 'Recipes Page', 'cooked' ),
                'priority' => 20,
                'desc'     => __( 'The page where visitors browse and search your recipes. Cooked needs it to work properly.', 'cooked' ),
                'view'     => static function () {
                    self::page_choice( 'browse_page', __( 'Recipes', 'cooked' ), '[cooked-browse]' );
                },
                'fields'   => [ 'recipes_per_page', 'browse_default_sort' ],
                'handler'  => static function ( $form ) {
                    return self::save_page_choice( 'browse_page', __( 'Recipes', 'cooked' ), '[cooked-browse]', $form );
                },
            ],
            'display'        => [
                'name'     => __( 'Recipe Details', 'cooked' ),
                'priority' => 30,
                'desc'     => __( 'Choose what is shown with your recipes.', 'cooked' ),
                'fields'   => [ 'recipe_info_display_options', 'author_name_format', 'hide_author_avatars', 'disable_author_links', 'carb_format' ],
            ],
            'template'       => [
                'name'       => __( 'Recipe Template', 'cooked' ),
                'priority'   => 40,
                'desc'       => __( 'The template is the layout of your recipe pages. New recipes start with the one you choose here.', 'cooked' ),
                'view'       => [ __CLASS__, 'template_choice' ],
                'handler'    => [ __CLASS__, 'save_template_choice' ],
                'capability' => TemplatesScreen::CAPABILITY,
            ],
            'design'         => [
                'name'     => __( 'Design', 'cooked' ),
                'priority' => 50,
                'desc'     => __( 'Match Cooked to your theme.', 'cooked' ),
                'fields'   => [ 'main_color', 'main_color_hover', 'dark_mode', 'default_recipe_image' ],
            ],
            'usage_data'     => [
                'name'     => __( 'Usage Data', 'cooked' ),
                'priority' => 900,
                'desc'     => __( 'This is optional, and nothing is sent unless you turn it on.', 'cooked' ),
                'fields'   => [ Telemetry::SETTING ],
                'handler'  => static function () {
                    Telemetry::mark_answered();
                    return true;
                },
            ],
            self::LAST_STEP  => [
                'name'     => __( 'Finish', 'cooked' ),
                'priority' => 1000,
                'desc'     => __( 'Cooked is ready. Here is what you can do next.', 'cooked' ),
            ],
        ];

        /**
         * Filters the steps of the setup wizard. See Cooked\Admin\SetupWizard::all_steps() for their format.
         *
         * @since 2.0.0
         * @param array<string, array<string, mixed>> $steps Steps by ID.
         */
        return (array) apply_filters( 'cooked_setup_wizard_steps', $steps );
    }

    /**
     * URL of a step.
     *
     * @param string $step Step ID, or empty for the first one that is still open.
     * @return string
     */
    public static function step_url( $step = '' ) {
        $args = [ 'page' => self::PAGE ];
        if ( '' !== $step ) {
            $args['step'] = $step;
        }

        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /**
     * The step to show: the requested one, or the first one that is still open.
     *
     * @return string
     */
    public static function current_step() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only query var.
        $step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';

        return isset( self::get_steps()[ $step ] ) ? $step : self::next_step();
    }

    /**
     * The first step after another that is neither done nor skipped.
     *
     * @param string $after Step ID, or empty to look at all steps.
     * @return string
     */
    private static function next_step( $after = '' ) {
        $ids  = array_keys( self::get_steps() );
        $done = self::state()['steps'];
        $ids  = '' === $after ? $ids : array_slice( $ids, (int) array_search( $after, $ids, true ) + 1 );

        foreach ( $ids as $id ) {
            if ( ! isset( $done[ $id ] ) ) {
                return $id;
            }
        }

        return self::LAST_STEP;
    }

    /**
     * Whether a step is neither done nor skipped, also one that only another user can take.
     *
     * @return bool
     */
    private static function has_open_steps() {
        foreach ( array_diff_key( self::all_steps(), self::state()['steps'], [ self::LAST_STEP => true ] ) as $step ) {
            if ( self::can_anyone_take( $step ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a user of the site can take a step.
     *
     * @param array<string, mixed> $step Step.
     * @return bool
     */
    private static function can_anyone_take( $step ) {
        // Super admins have every capability, but are not found by it.
        if ( empty( $step['capability'] ) || current_user_can( $step['capability'] ) || is_multisite() ) {
            return true;
        }

        // A query for both capabilities misses users who have them from the same role.
        foreach ( get_users( [ 'capability' => self::CAPABILITY ] ) as $user ) {
            if ( user_can( $user, $step['capability'] ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Saves a step.
     *
     * @param string               $step_id Step ID.
     * @param array<string, mixed> $form    Submitted form, unslashed.
     * @return string URL of the step to show next.
     */
    public static function process( $step_id, $form ) {
        $step = self::get_steps()[ $step_id ];

        self::save_fields( $step['fields'] ?? [], isset( $form['cooked_settings'] ) && is_array( $form['cooked_settings'] ) ? $form['cooked_settings'] : [] );

        $result = isset( $step['handler'] ) ? call_user_func( $step['handler'], $form ) : true;
        if ( is_wp_error( $result ) ) {
            add_settings_error( 'cooked_settings_group', 'cooked_setup', esc_html( $result->get_error_message() ) );
        }

        // Also the errors of values that were not kept. They travel as options.php sends them.
        if ( get_settings_errors( 'cooked_settings_group' ) ) {
            set_transient( 'settings_errors', get_settings_errors(), 30 );
            return add_query_arg( [ 'settings-updated' => 'true' ], self::step_url( $step_id ) );
        }

        return self::advance( $step_id, 'done' );
    }

    /**
     * Records a step and moves on.
     *
     * @param string $step_id Step ID.
     * @param string $result  "done" or "skipped".
     * @return string URL of the next step.
     */
    public static function advance( $step_id, $result ) {
        $state = self::state();
        // Starting again goes through every step the user can take.
        $steps = self::FIRST_STEP === $step_id ? array_diff_key( $state['steps'], self::get_steps() ) : $state['steps'];

        $steps[ $step_id ] = $result;
        self::save_state( $state['status'], $steps );

        $next = self::next_step( $step_id );
        // Earlier steps can still be open, e.g. after reopen().
        if ( self::LAST_STEP === $next ) {
            $next = self::next_step();
        }
        if ( ! self::has_open_steps() ) {
            self::save_state( 'completed', $steps );
        }

        return self::step_url( $next );
    }

    /**
     * Saves the settings of a step. Settings that are left out keep their value
     * (Settings::sanitize_settings()).
     *
     * @param string[]             $names  Setting keys.
     * @param array<string, mixed> $posted Submitted settings.
     * @return void
     */
    private static function save_fields( $names, $posted ) {
        $values = [];
        foreach ( self::fields( $names ) as $name => $field ) {
            if ( in_array( $field['type'], [ 'nonce', 'html' ], true ) ) {
                continue;
            }
            if ( isset( $posted[ $name ] ) ) {
                $values[ $name ] = $posted[ $name ];
            } elseif ( 'checkboxes' === $field['type'] ) {
                $values[ $name ] = [];
            }
        }

        if ( $values ) {
            update_option( 'cooked_settings', $values );
        }
    }

    /**
     * The definitions of settings, from any settings tab.
     *
     * @param string[] $names Setting keys. Unknown ones are left out.
     * @return array<string, array<string, mixed>>
     */
    public static function fields( $names ) {
        $fields = [];
        foreach ( \Cooked_Settings::tabs_fields() as $tab ) {
            $fields += $tab['fields'] ?? [];
        }

        // In the order of the step.
        return array_intersect_key( array_replace( array_flip( $names ), $fields ), array_flip( $names ), $fields );
    }

    /**
     * Prints the choice of a page that Cooked needs: create one, or use an existing page.
     *
     * @param string $setting   Key of the page setting.
     * @param string $title     Suggested title of a new page.
     * @param string $shortcode Shortcode the page needs.
     * @return void
     */
    public static function page_choice( $setting, $title, $shortcode ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Used by the template.
        $page_id    = absint( \Cooked_Settings::get()[ $setting ] ?? 0 );
        $field      = self::fields( [ $setting ] )[ $setting ] ?? [ 'options' => [] ];
        $pages      = array_diff_key( (array) $field['options'], [ 0 => true ] );
        $can_create = current_user_can( 'publish_pages' );
        $use_page   = isset( $pages[ $page_id ] ) || ! $can_create;

        include COOKED_DIR . 'templates/admin/parts/setup-page-choice.php';
    }

    /**
     * Saves the choice of page_choice().
     *
     * @param string               $setting   Key of the page setting.
     * @param string               $title     Title of a new page, when none was entered.
     * @param string               $shortcode Content of a new page.
     * @param array<string, mixed> $form      Submitted form, unslashed.
     * @return true|\WP_Error
     */
    public static function save_page_choice( $setting, $title, $shortcode, $form ) {
        $choice = isset( $form['cooked_setup_page'] ) && is_array( $form['cooked_setup_page'] ) ? array_filter( $form['cooked_setup_page'], 'is_string' ) : [];

        if ( 'create' === ( $choice['mode'] ?? '' ) && current_user_can( 'publish_pages' ) ) {
            $new_title = sanitize_text_field( $choice['title'] ?? '' );
            $page_id   = wp_insert_post(
                [
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_title'   => wp_slash( '' === $new_title ? $title : $new_title ),
                    'post_content' => "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->",
                ],
                true
            );
            if ( is_wp_error( $page_id ) ) {
                return $page_id;
            }
            // The list of pages was read before this one existed.
            \Cooked_Settings::flush_cache();
        } else {
            $page_id = absint( $choice['id'] ?? 0 );
            if ( ! $page_id ) {
                return new \WP_Error( 'cooked_setup_page', __( 'Choose a page, or skip this step.', 'cooked' ) );
            }
        }

        update_option( 'cooked_settings', [ $setting => (string) $page_id ] );

        return true;
    }

    /**
     * Prints the choice of the site template.
     *
     * @return void
     */
    public static function template_choice() {
        $names    = Templates::names();
        $site_key = Templates::site_template()['key'];

        include COOKED_DIR . 'templates/admin/parts/setup-template-choice.php';
    }

    /**
     * Saves the site template.
     *
     * @param array<string, mixed> $form Submitted form, unslashed.
     * @return true|\WP_Error
     */
    public static function save_template_choice( $form ) {
        $key      = isset( $form['cooked_setup_template'] ) && is_string( $form['cooked_setup_template'] ) ? $form['cooked_setup_template'] : '';
        $template = Templates::get( $key );
        if ( ! $template ) {
            return new \WP_Error( 'cooked_setup_template', __( 'That template no longer exists. Choose another one.', 'cooked' ) );
        }

        update_option( Templates::SITE_OPTION, $template['key'] );

        return true;
    }

    /**
     * Handles the form of a step.
     *
     * @return void
     */
    public function handle_save() {
        $step_id = $this->verified_step( self::SAVE_ACTION );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_step() checks it.
        wp_safe_redirect( self::process( $step_id, wp_unslash( $_POST ) ) );
        exit;
    }

    /**
     * Handles "Skip this step". A link, so nothing of the form is saved.
     *
     * @return void
     */
    public function handle_skip() {
        wp_safe_redirect( self::advance( $this->verified_step( self::SKIP_ACTION ), 'skipped' ) );
        exit;
    }

    /**
     * Handles "Exit setup" and the notice's "Dismiss".
     *
     * @return void
     */
    public function handle_dismiss() {
        \Cooked_Functions::drop_nonce_lists();
        check_admin_referer( self::DISMISS_ACTION );
        $this->require_capability();

        if ( self::is_pending() ) {
            self::save_state( 'dismissed', self::state()['steps'] );
        }

        wp_safe_redirect( admin_url( 'edit.php?post_type=cp_recipe' ) );
        exit;
    }

    /**
     * Checks a request for a step, and stops it when it is not allowed.
     *
     * @param string $action Action of the request.
     * @return string Step ID.
     */
    private function verified_step( $action ) {
        $step_id = isset( $_REQUEST['step'] ) ? sanitize_key( wp_unslash( $_REQUEST['step'] ) ) : '';
        \Cooked_Functions::drop_nonce_lists();
        check_admin_referer( $action . '_' . $step_id );
        $this->require_capability();

        if ( self::LAST_STEP === $step_id || ! isset( self::get_steps()[ $step_id ] ) ) {
            wp_safe_redirect( self::step_url() );
            exit;
        }

        return $step_id;
    }

    /**
     * Stops users who may not change the settings.
     *
     * @return void
     */
    private function require_capability() {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'cooked' ), '', [ 'response' => 403 ] );
        }
    }

    /**
     * URL that skips a step.
     *
     * @param string $step_id Step ID.
     * @return string
     */
    public static function skip_url( $step_id ) {
        return add_query_arg(
            [
                'action'   => self::SKIP_ACTION,
                'step'     => $step_id,
                '_wpnonce' => wp_create_nonce( self::SKIP_ACTION . '_' . $step_id ),
            ],
            admin_url( 'admin-post.php' )
        );
    }

    /**
     * URL that closes the wizard.
     *
     * @return string
     */
    public static function dismiss_url() {
        return add_query_arg(
            [
                'action'   => self::DISMISS_ACTION,
                '_wpnonce' => wp_create_nonce( self::DISMISS_ACTION ),
            ],
            admin_url( 'admin-post.php' )
        );
    }

    /**
     * Adds the wizard to the Recipes menu.
     *
     * @return void
     */
    public function add_page() {
        add_submenu_page( 'cooked_recipes_menu', __( 'Setup', 'cooked' ), __( 'Setup', 'cooked' ), self::CAPABILITY, self::PAGE, [ $this, 'render' ] );
    }

    /**
     * Leaves the wizard out of the menu once it is finished or closed. The page keeps working, for
     * the link on What's New.
     *
     * @return void
     */
    public function maybe_hide_menu_item() {
        if ( ! self::is_pending() ) {
            remove_submenu_page( 'cooked_recipes_menu', self::PAGE );
        }
    }

    /**
     * Prints the wizard.
     *
     * @return void
     */
    public function render() {
        $steps   = self::get_steps();
        $step_id = self::current_step();
        $done    = self::state()['steps'];

        // The last open steps can go away without being saved, e.g. when Cooked Pro is deactivated.
        if ( self::is_pending() && ! self::has_open_steps() ) {
            self::save_state( 'completed', $done );
        }

        include COOKED_DIR . 'templates/admin/setup.php';
    }

    /**
     * Puts the current step in the document title.
     *
     * @param string $title Document title.
     * @return string
     */
    public function admin_title( $title ) {
        return self::is_wizard_screen() ? self::step_label( self::current_step() ) . ' &lsaquo; ' . $title : $title;
    }

    /**
     * Names a step with its position, e.g. "Step 2 of 6: Design". The first and last steps have none.
     *
     * @param string $step_id Step ID.
     * @return string
     */
    public static function step_label( $step_id ) {
        $steps    = self::get_steps();
        $numbered = array_keys( array_diff_key( $steps, array_flip( [ self::FIRST_STEP, self::LAST_STEP ] ) ) );
        $position = array_search( $step_id, $numbered, true );
        if ( false === $position ) {
            return $steps[ $step_id ]['name'];
        }

        /* translators: 1: number of the step, 2: number of steps, 3: name of the step */
        return sprintf( __( 'Step %1$d of %2$d: %3$s', 'cooked' ), $position + 1, count( $numbered ), $steps[ $step_id ]['name'] );
    }

    /**
     * Links to the wizard until it is finished or closed.
     *
     * @return void
     */
    public function pending_notice() {
        $screen = get_current_screen();
        if ( ! self::is_pending() || self::is_wizard_screen() || ! current_user_can( self::CAPABILITY ) || ! $screen || ! ( self::is_cooked_screen() || in_array( $screen->id, [ 'dashboard', 'plugins' ], true ) ) ) {
            return;
        }

        // Only steps for other users are left.
        if ( self::LAST_STEP === self::next_step() && self::has_open_steps() ) {
            return;
        }
        ?>
        <div class="notice notice-info cooked-notice">
            <span class="cooked-notice-icon" aria-hidden="true"><i class="cooked-icon cooked-icon-cooked-icon"></i></span>
            <div class="cooked-notice-body">
                <p class="cooked-notice-title"><?php esc_html_e( 'Finish setting up Cooked', 'cooked' ); ?></p>
                <p class="cooked-notice-text"><?php esc_html_e( 'A few short steps get your recipe pages ready.', 'cooked' ); ?></p>
            </div>
            <a class="button cooked-notice-action" href="<?php echo esc_url( self::dismiss_url() ); ?>"><?php esc_html_e( 'Dismiss', 'cooked' ); ?></a>
            <a class="button button-primary cooked-notice-action" href="<?php echo esc_url( self::step_url() ); ?>"><?php esc_html_e( 'Continue setup', 'cooked' ); ?></a>
        </div>
        <?php
    }

    /**
     * The wizard's status and steps.
     *
     * @return array{status: string, steps: array<string, string>}
     */
    private static function state() {
        $state = get_option( self::OPTION );

        return [
            'status' => is_array( $state ) && isset( $state['status'] ) ? (string) $state['status'] : '',
            'steps'  => is_array( $state ) && isset( $state['steps'] ) && is_array( $state['steps'] ) ? $state['steps'] : [],
        ];
    }

    /**
     * Stores the wizard's status and steps.
     *
     * @param string                $status Status, empty when the wizard was never needed.
     * @param array<string, string> $steps  "done" or "skipped" by step ID.
     * @return void
     */
    private static function save_state( $status, $steps ) {
        update_option(
            self::OPTION,
            [
                'status' => $status,
                'steps'  => $steps,
            ]
        );
    }
}
