<?php
/**
 * Usage data (telemetry)
 *
 * @package     Cooked
 * @subpackage  Telemetry
 * @since       2.0.0
 */

namespace Cooked\System;

use Cooked\Admin\SetupWizard;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Telemetry Class
 *
 * Sends an anonymous report once a week, only while the "Usage Data" setting is on. The setting
 * is the consent: it is off by default, and every site of a network has its own.
 *
 * @since 2.0.0
 */
class Telemetry {

    /**
     * Where the reports go.
     */
    const ENDPOINT = 'https://telemetry.cooked.pro/';

    /**
     * Explains what is collected.
     */
    const PRIVACY_URL = 'https://cooked.pro/privacy-policy/';

    /**
     * Key of the consent in cooked_settings.
     */
    const SETTING = 'usage_data';

    /**
     * Option with the site's random ID and the time of its last report. Only exists while the setting is on.
     */
    const OPTION = 'cooked_telemetry';

    /**
     * Option that is set once the site has answered, so it is not asked again.
     */
    const PROMPT_OPTION = 'cooked_telemetry_prompt';

    /**
     * WP-Cron event that sends the report.
     */
    const EVENT = 'cooked_send_telemetry';

    /**
     * Action (admin-post.php) and nonce of the prompt's form.
     */
    const ACTION = 'cooked_telemetry_answer';

    /**
     * Registers the hooks.
     */
    public function __construct() {
        register_deactivation_hook( COOKED_PLUGIN_FILE, [ __CLASS__, 'deactivation' ] );

        add_action( 'add_option_cooked_settings', [ __CLASS__, 'sync' ] );
        add_action( 'update_option_cooked_settings', [ __CLASS__, 'sync' ] );
        add_action( 'delete_option_cooked_settings', [ __CLASS__, 'sync' ] );
        add_action( 'admin_init', [ __CLASS__, 'resume' ] );
        add_action( self::EVENT, [ __CLASS__, 'send' ] );

        add_action( 'admin_notices', [ __CLASS__, 'prompt' ] );
        add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'handle_answer' ] );
    }

    /**
     * Whether the site has opted in. Reads the saved option, so a filter on the settings cannot opt a site in.
     *
     * @return bool
     */
    public static function has_consent() {
        $settings = get_option( 'cooked_settings' );

        return is_array( $settings ) && isset( $settings[ self::SETTING ] ) && in_array( 'enabled', (array) $settings[ self::SETTING ], true );
    }

    /**
     * Follows the setting: creates the ID and schedules the report, or removes both.
     *
     * @return void
     */
    public static function sync() {
        if ( ! self::has_consent() ) {
            wp_clear_scheduled_hook( self::EVENT );
            delete_option( self::OPTION );
            return;
        }

        $state = self::state();
        if ( '' === $state['id'] ) {
            $state = [
                'id'        => wp_generate_uuid4(),
                'last_sent' => 0,
            ];
            update_option( self::OPTION, $state, false );
        }

        self::mark_answered();

        if ( ! wp_next_scheduled( self::EVENT ) ) {
            // The first hour leaves time to change one's mind.
            wp_schedule_event( max( time() + HOUR_IN_SECONDS, $state['last_sent'] + WEEK_IN_SECONDS ), 'weekly', self::EVENT );
        }
    }

    /**
     * Schedules the report again after the plugin was deactivated.
     *
     * @return void
     */
    public static function resume() {
        if ( self::has_consent() ) {
            self::sync();
        }
    }

    /**
     * Clears the scheduled report on deactivation.
     *
     * @param bool $network_wide Whether the plugin is deactivated for the whole network.
     * @return void
     */
    public static function deactivation( $network_wide = false ) {
        if ( ! is_multisite() || ! $network_wide ) {
            wp_clear_scheduled_hook( self::EVENT );
            return;
        }

        $site_ids = get_sites(
            [
                'fields' => 'ids',
                'number' => 0,
            ]
        );
        foreach ( $site_ids as $site_id ) {
            switch_to_blog( $site_id );
            wp_clear_scheduled_hook( self::EVENT );
            restore_current_blog();
        }
    }

    /**
     * Sends the report, at most once a week and only from a production site. The answer is not waited for, and a failure is ignored.
     *
     * @return void
     */
    public static function send() {
        if ( ! self::has_consent() ) {
            self::sync();
            return;
        }

        // A staging copy has the live site's ID, and its report would replace the live one.
        if ( ! self::is_production() ) {
            return;
        }

        $state = self::state();
        // WP-Cron can run an event a little early or late.
        if ( '' === $state['id'] || time() - $state['last_sent'] < WEEK_IN_SECONDS - HOUR_IN_SECONDS ) {
            return;
        }

        $state['last_sent'] = time();
        update_option( self::OPTION, $state, false );

        wp_remote_post(
            self::ENDPOINT,
            [
                'blocking'    => false,
                'timeout'     => 3,
                'redirection' => 0,
                // WordPress's own user agent contains the site's URL.
                'user-agent'  => 'Cooked/' . COOKED_VERSION,
                'headers'     => [ 'Content-Type' => 'application/json' ],
                'body'        => (string) wp_json_encode( self::payload() ),
            ]
        );
    }

    /**
     * The report, exactly as it is sent.
     *
     * @return array<string, mixed>
     */
    public static function payload() {
        $fields = [
            'cooked_version' => COOKED_VERSION,
            'pro_version'    => '',
            'pro_features'   => [],
            'wp_version'     => self::major_version( get_bloginfo( 'version' ) ),
            'php_version'    => self::major_version( PHP_VERSION ),
            // The name of any other theme could identify the site.
            'theme'          => 'Basil' === wp_get_theme( get_template() )->get( 'Name' ) ? 'basil' : 'other',
            'elementor'      => defined( 'ELEMENTOR_VERSION' ),
            'locale'         => get_locale(),
            'recipes'        => self::recipe_bucket( self::count_recipes( [ 'publish' ] ) ),
            'multisite'      => is_multisite(),
            'activation'     => self::is_network_active() ? 'network' : 'site',
            'server'         => self::server_type(),
        ];

        /**
         * Filters the usage data report. Cooked Pro adds its version and the features that are on.
         *
         * Only the listed fields are sent; others are dropped.
         *
         * @since 2.0.0
         * @param array<string, mixed> $fields Report fields.
         */
        $filtered = (array) apply_filters( 'cooked_telemetry_payload', $fields );

        return [ 'id' => self::state()['id'] ] + array_intersect_key( $filtered, $fields );
    }

    /**
     * Prints the report under the setting ("This is what we send").
     *
     * @return void
     */
    public static function preview() {
        $payload = self::payload();
        if ( '' === $payload['id'] ) {
            $payload['id'] = __( '(a random ID, created when you turn this on)', 'cooked' );
        }
        ?>
        <details class="cooked-telemetry-preview">
            <summary><?php esc_html_e( 'This is what we send', 'cooked' ); ?></summary>
            <pre tabindex="0"><?php echo esc_html( (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
        </details>
        <?php
    }

    /**
     * Describes the setting: what is sent, where, and what is not.
     *
     * @return string HTML.
     */
    public static function description() {
        $description = sprintf(
            /* translators: 1: address the reports are sent to, 2: privacy policy link */
            __( 'Help us decide what to work on next. Once a week, Cooked sends an anonymous report to %1$s: software versions, whether you use Basil, Elementor and multisite, site language, server type, a rough number of recipes, which Cooked Pro features are on, and a random ID. It never contains your site address, email, recipes or license key. Off unless you turn it on, and you can turn it off at any time. %2$s', 'cooked' ),
            (string) wp_parse_url( self::ENDPOINT, PHP_URL_HOST ),
            '<a href="' . esc_url( self::PRIVACY_URL ) . '" target="_blank" rel="noopener noreferrer">' . __( 'Privacy policy', 'cooked' ) . '</a>'
        );
        if ( ! self::is_production() ) {
            /* translators: %s: WordPress environment type, e.g. "staging" */
            $description .= '<br>' . sprintf( __( 'This site is not live (its environment type is "%s"), so nothing is sent from it now.', 'cooked' ), wp_get_environment_type() );
        }

        return $description;
    }

    /**
     * Remembers that the site has answered, whatever the answer was.
     *
     * @return void
     */
    public static function mark_answered() {
        if ( ! get_option( self::PROMPT_OPTION ) ) {
            update_option( self::PROMPT_OPTION, 'answered', false );
        }
    }

    /**
     * Whether to ask: once there is a recipe, on Cooked's screens of a production site, until the site has answered.
     *
     * @return bool
     */
    public static function should_prompt() {
        return self::is_production()
            && current_user_can( 'edit_cooked_settings' )
            && SetupWizard::is_cooked_screen()
            // The setup wizard asks too.
            && ! SetupWizard::is_pending()
            && ! SetupWizard::is_wizard_screen()
            && ! self::has_consent()
            && ! get_option( self::PROMPT_OPTION )
            && self::count_recipes( [ 'publish', 'future', 'draft', 'pending', 'private' ] ) > 0;
    }

    /**
     * Asks for consent once.
     *
     * @return void
     */
    public static function prompt() {
        if ( ! self::should_prompt() ) {
            return;
        }
        ?>
        <div class="notice notice-info cooked-notice cooked-telemetry-prompt">
            <span class="cooked-notice-icon" aria-hidden="true"><i class="cooked-icon cooked-icon-cooked-icon"></i></span>
            <form class="cooked-notice-body" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
                <?php // Not wp_nonce_field(): its ID would hide the post editor's own nonce from autosave. ?>
                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>">
                <?php wp_referer_field(); ?>
                <p class="cooked-notice-title"><?php esc_html_e( 'Share anonymous usage data with Cooked?', 'cooked' ); ?></p>
                <p class="cooked-notice-text"><?php echo wp_kses_post( self::description() ); ?></p>
                <?php self::preview(); ?>
                <button type="submit" name="answer" value="yes" class="button"><?php esc_html_e( 'Yes, share usage data', 'cooked' ); ?></button>
                <button type="submit" name="answer" value="no" class="button"><?php esc_html_e( 'No, thanks', 'cooked' ); ?></button>
            </form>
        </div>
        <?php
    }

    /**
     * Handles the prompt's form.
     *
     * @return void
     */
    public static function handle_answer() {
        \Cooked_Functions::drop_nonce_lists();
        check_admin_referer( self::ACTION );
        if ( ! current_user_can( 'edit_cooked_settings' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'cooked' ), '', [ 'response' => 403 ] );
        }

        self::answer( isset( $_POST['answer'] ) && 'yes' === $_POST['answer'] );

        $referer = wp_get_referer();
        wp_safe_redirect( $referer ? $referer : admin_url( 'edit.php?post_type=cp_recipe' ) );
        exit;
    }

    /**
     * Saves the answer to the prompt.
     *
     * @param bool $consent Whether usage data may be sent.
     * @return void
     */
    public static function answer( $consent ) {
        if ( $consent ) {
            // Settings that are left out keep their value (Settings::sanitize_settings()).
            update_option( 'cooked_settings', [ self::SETTING => [ 'enabled' ] ] );
        }
        self::mark_answered();
    }

    /**
     * Whether this is a live site, not a staging, development or local one.
     *
     * @return bool
     */
    private static function is_production() {
        return 'production' === wp_get_environment_type();
    }

    /**
     * The site's ID and the time of its last report.
     *
     * @return array{id: string, last_sent: int}
     */
    private static function state() {
        $state = get_option( self::OPTION );

        return [
            'id'        => is_array( $state ) && isset( $state['id'] ) ? (string) $state['id'] : '',
            'last_sent' => is_array( $state ) && isset( $state['last_sent'] ) ? (int) $state['last_sent'] : 0,
        ];
    }

    /**
     * The first two numbers of a version, e.g. "8.2".
     *
     * @param string $version Version.
     * @return string
     */
    private static function major_version( $version ) {
        return preg_match( '/^\d+\.\d+/', $version, $matches ) ? $matches[0] : '';
    }

    /**
     * Counts the recipes with any of the given statuses.
     *
     * @param string[] $statuses Post statuses.
     * @return int
     */
    private static function count_recipes( $statuses ) {
        return (int) array_sum( array_intersect_key( (array) wp_count_posts( 'cp_recipe' ), array_flip( $statuses ) ) );
    }

    /**
     * Groups a number of recipes.
     *
     * @param int $count Number of recipes.
     * @return string
     */
    private static function recipe_bucket( $count ) {
        if ( $count < 1 ) {
            return '0';
        }
        if ( $count <= 10 ) {
            return '1-10';
        }

        return $count <= 100 ? '11-100' : '100+';
    }

    /**
     * Whether Cooked is active for the whole network.
     *
     * @return bool
     */
    private static function is_network_active() {
        $network_active = is_multisite() ? get_site_option( 'active_sitewide_plugins', [] ) : [];

        return is_array( $network_active ) && isset( $network_active[ plugin_basename( COOKED_PLUGIN_FILE ) ] );
    }

    /**
     * The web server's type. Its version and any other details are left out.
     *
     * @return string "apache", "nginx", "litespeed", "other", or empty when it is not known (e.g. in WP-CLI).
     */
    private static function server_type() {
        $software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
        if ( '' === $software ) {
            return '';
        }

        foreach ( [ 'litespeed', 'nginx', 'apache' ] as $type ) {
            if ( false !== strpos( $software, $type ) ) {
                return $type;
            }
        }

        return 'other';
    }
}
