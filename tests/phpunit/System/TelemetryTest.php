<?php

use Cooked\Admin\SetupWizard;
use Cooked\System\Telemetry;

class TelemetryTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_cron']          = [];
        $GLOBALS['_cooked_test_http_requests'] = [];
        $GLOBALS['_cooked_test_count_posts']   = [ 'publish' => 5 ];
        $GLOBALS['_cooked_test_screen']        = (object) [
            'id'          => 'edit-cp_recipe',
            'post_type'   => 'cp_recipe',
            'parent_base' => 'edit',
        ];

        add_filter( 'sanitize_option_cooked_settings', [ Cooked_Settings::class, 'sanitize_settings' ] );
        new Telemetry();
    }

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_count_posts'], $GLOBALS['_cooked_test_screen'], $GLOBALS['_cooked_test_template'], $GLOBALS['_cooked_test_is_multisite'], $GLOBALS['_cooked_test_site_options'], $GLOBALS['_cooked_test_sites'], $GLOBALS['_cooked_test_blog_id'], $GLOBALS['_cooked_test_blog_options'], $GLOBALS['_cooked_test_blog_stack'], $GLOBALS['_cooked_test_environment_type'], $_SERVER['SERVER_SOFTWARE'] );
        parent::tearDown();
    }

    private function opt_in() {
        update_option( 'cooked_settings', [ 'usage_data' => [ 'enabled' ] ] );
    }

    private function sent() {
        return $GLOBALS['_cooked_test_http_requests'];
    }

    private function run_event() {
        do_action( Telemetry::EVENT );
    }

    public function test_the_setting_is_off_by_default() {
        $this->assertSame( [], SetupWizard::fields( [ 'usage_data' ] )['usage_data']['default'] );
        $this->assertFalse( Telemetry::has_consent() );
    }

    /** @dataProvider settings_without_consent */
    public function test_nothing_is_sent_or_scheduled_without_consent( $settings ) {
        if ( null !== $settings ) {
            update_option( 'cooked_settings', $settings );
        }
        do_action( 'admin_init' );
        $this->run_event();

        $this->assertSame( [], $this->sent() );
        $this->assertFalse( wp_next_scheduled( Telemetry::EVENT ) );
        $this->assertFalse( get_option( Telemetry::OPTION ) );
    }

    public static function settings_without_consent() {
        return [
            'no settings yet' => [ null ],
            'other settings'  => [ [ 'carb_format' => 'net' ] ],
            'switched off'    => [ [ 'usage_data' => [] ] ],
            'unknown value'   => [ [ 'usage_data' => [ 'other' ] ] ],
        ];
    }

    public function test_a_filter_on_the_settings_cannot_opt_a_site_in() {
        $GLOBALS['_cooked_settings'] = [ 'usage_data' => [ 'enabled' ] ];

        $this->assertFalse( Telemetry::has_consent() );
    }

    public function test_opting_in_creates_a_random_id_and_schedules_a_weekly_report() {
        $this->opt_in();

        $this->assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', get_option( Telemetry::OPTION )['id'] );
        list( $time, $recurrence ) = $GLOBALS['_cooked_test_cron'][1][ Telemetry::EVENT ];
        $this->assertSame( 'weekly', $recurrence );
        $this->assertGreaterThan( time() + HOUR_IN_SECONDS - 10, $time );
        $this->assertSame( [], $this->sent() );
    }

    public function test_saving_other_settings_keeps_the_consent_and_the_id() {
        $this->opt_in();
        $id = get_option( Telemetry::OPTION )['id'];

        update_option( 'cooked_settings', [ 'carb_format' => 'net' ] );

        $this->assertTrue( Telemetry::has_consent() );
        $this->assertSame( $id, get_option( Telemetry::OPTION )['id'] );
    }

    public function test_a_report_is_sent_at_most_once_a_week_and_does_not_wait() {
        $this->opt_in();
        $this->run_event();
        $this->run_event();

        $this->assertCount( 1, $this->sent() );
        list( $url, $args ) = $this->sent()[0];
        $this->assertSame( Telemetry::ENDPOINT, $url );
        $this->assertFalse( $args['blocking'] );
        $this->assertSame( Telemetry::payload(), json_decode( $args['body'], true ) );

        $state              = get_option( Telemetry::OPTION );
        $state['last_sent'] = time() - WEEK_IN_SECONDS;
        update_option( Telemetry::OPTION, $state );
        $this->run_event();
        $this->assertCount( 2, $this->sent() );
    }

    /** @dataProvider other_environments */
    public function test_only_a_production_site_sends_a_report( $environment ) {
        $this->opt_in();
        $state = get_option( Telemetry::OPTION );

        $GLOBALS['_cooked_test_environment_type'] = $environment;
        $this->run_event();
        $this->assertSame( [], $this->sent() );
        $this->assertSame( $state, get_option( Telemetry::OPTION ) );

        $GLOBALS['_cooked_test_environment_type'] = 'production';
        $this->run_event();
        $this->assertCount( 1, $this->sent() );
    }

    public static function other_environments() {
        return [ [ 'local' ], [ 'development' ], [ 'staging' ] ];
    }

    public function test_opting_out_stops_sending_and_forgets_the_id() {
        $this->opt_in();
        $id = get_option( Telemetry::OPTION )['id'];

        update_option( 'cooked_settings', [ 'usage_data' => [] ] );
        $this->run_event();

        $this->assertSame( [], $this->sent() );
        $this->assertFalse( wp_next_scheduled( Telemetry::EVENT ) );
        $this->assertFalse( get_option( Telemetry::OPTION ) );

        $this->opt_in();
        $this->assertNotSame( $id, get_option( Telemetry::OPTION )['id'] );
    }

    public function test_deleting_the_settings_opts_out() {
        $this->opt_in();
        delete_option( 'cooked_settings' );

        $this->assertFalse( wp_next_scheduled( Telemetry::EVENT ) );
        $this->assertFalse( get_option( Telemetry::OPTION ) );
    }

    public function test_a_left_over_event_sends_nothing_and_removes_itself() {
        wp_schedule_event( time(), 'weekly', Telemetry::EVENT );
        $this->run_event();

        $this->assertSame( [], $this->sent() );
        $this->assertFalse( wp_next_scheduled( Telemetry::EVENT ) );
    }

    public function test_the_request_does_not_identify_the_site() {
        $GLOBALS['_cooked_test_options']['admin_email']            = 'owner@example.com';
        $GLOBALS['_cooked_test_options']['cooked_pro_license_key'] = 'secret-key';
        $_SERVER['SERVER_SOFTWARE']                                = 'nginx/1.25.1 (internal-host)';
        $this->opt_in();
        $this->run_event();

        list( , $args ) = $this->sent()[0];
        $request        = strtolower( (string) wp_json_encode( $args ) );
        foreach ( [ 'example.com', 'owner', 'secret', 'test site', '1.25', 'internal' ] as $private ) {
            $this->assertStringNotContainsString( $private, $request );
        }
        $this->assertSame( 'Cooked/' . COOKED_VERSION, $args['user-agent'] );
        $this->assertSame( 'nginx', json_decode( $args['body'], true )['server'] );
    }

    public function test_the_payload_has_exactly_the_documented_fields() {
        $this->assertSame(
            [ 'id', 'cooked_version', 'pro_version', 'pro_features', 'wp_version', 'php_version', 'theme', 'elementor', 'locale', 'recipes', 'multisite', 'activation', 'server' ],
            array_keys( Telemetry::payload() )
        );
    }

    public function test_the_filter_changes_fields_but_cannot_add_any() {
        $payload = $this->with_filter(
            'cooked_telemetry_payload',
            static function ( $fields ) {
                self::assertArrayNotHasKey( 'id', $fields );
                $fields['pro_version'] = '2.0.0';
                $fields['site_url']    = 'https://example.com';
                $fields['id']          = 'mine';
                return $fields;
            },
            static function () {
                return Telemetry::payload();
            }
        );

        $this->assertSame( '2.0.0', $payload['pro_version'] );
        $this->assertArrayNotHasKey( 'site_url', $payload );
        $this->assertNotSame( 'mine', $payload['id'] );
    }

    /** @dataProvider recipe_counts */
    public function test_the_number_of_recipes_is_rough( $count, $bucket ) {
        $GLOBALS['_cooked_test_count_posts'] = [
            'publish' => $count,
            'draft'   => 500,
        ];

        $this->assertSame( $bucket, Telemetry::payload()['recipes'] );
    }

    public static function recipe_counts() {
        return [ [ 0, '0' ], [ 1, '1-10' ], [ 10, '1-10' ], [ 11, '11-100' ], [ 100, '11-100' ], [ 101, '100+' ] ];
    }

    public function test_only_basil_is_named() {
        $this->assertSame( 'other', Telemetry::payload()['theme'] );
        $GLOBALS['_cooked_test_template'] = 'basil';
        $this->assertSame( 'basil', Telemetry::payload()['theme'] );
    }

    public function test_the_preview_shows_what_is_sent() {
        $this->opt_in();
        $preview = $this->capture_output( [ Telemetry::class, 'preview' ] );

        $this->assertStringContainsString( esc_html( json_encode( Telemetry::payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ), $preview );
        $this->assertSame( [], $this->sent() );
    }

    public function test_each_site_of_a_network_has_its_own_consent_and_event() {
        $GLOBALS['_cooked_test_is_multisite'] = true;
        $GLOBALS['_cooked_test_sites']        = [ 1, 2, 3 ];

        $this->opt_in();
        $first = get_option( Telemetry::OPTION )['id'];
        switch_to_blog( 2 );
        $this->assertFalse( Telemetry::has_consent() );
        $this->opt_in();
        $this->assertNotSame( $first, get_option( Telemetry::OPTION )['id'] );
        restore_current_blog();

        Telemetry::deactivation( false );
        $this->assertArrayNotHasKey( Telemetry::EVENT, $GLOBALS['_cooked_test_cron'][1] );
        $this->assertArrayHasKey( Telemetry::EVENT, $GLOBALS['_cooked_test_cron'][2] );

        Telemetry::deactivation( true );
        $this->assertArrayNotHasKey( Telemetry::EVENT, $GLOBALS['_cooked_test_cron'][2] );
        $this->assertSame( 1, get_current_blog_id() );
    }

    public function test_the_activation_type_of_a_network() {
        $GLOBALS['_cooked_test_is_multisite'] = true;
        $this->assertSame( 'site', Telemetry::payload()['activation'] );

        $GLOBALS['_cooked_test_site_options'] = [ 'active_sitewide_plugins' => [ plugin_basename( COOKED_PLUGIN_FILE ) => 1 ] ];
        $this->assertSame( 'network', Telemetry::payload()['activation'] );
        $this->assertTrue( Telemetry::payload()['multisite'] );
    }

    public function test_reactivation_resumes_with_the_same_id() {
        $this->opt_in();
        $id = get_option( Telemetry::OPTION )['id'];
        Telemetry::deactivation();
        $this->assertFalse( wp_next_scheduled( Telemetry::EVENT ) );

        do_action( 'admin_init' );
        $this->assertNotFalse( wp_next_scheduled( Telemetry::EVENT ) );
        $this->assertSame( $id, get_option( Telemetry::OPTION )['id'] );
    }

    public function test_the_prompt_asks_once_after_the_first_recipe() {
        $this->assertTrue( Telemetry::should_prompt() );

        Telemetry::answer( false );
        $this->assertFalse( Telemetry::should_prompt() );
        $this->assertFalse( Telemetry::has_consent() );
        $this->assertFalse( wp_next_scheduled( Telemetry::EVENT ) );
    }

    public function test_the_prompt_leaves_the_post_editors_nonce_alone() {
        $prompt = $this->capture_output( [ Telemetry::class, 'prompt' ] );

        $this->assertStringContainsString( 'name="_wpnonce" value="test_nonce"', $prompt );
        $this->assertStringNotContainsString( 'id="_wpnonce"', $prompt );
    }

    /** @dataProvider other_environments */
    public function test_only_a_production_site_is_asked( $environment ) {
        $live = Telemetry::description();

        $GLOBALS['_cooked_test_environment_type'] = $environment;
        $this->assertFalse( Telemetry::should_prompt() );
        $this->assertStringContainsString( $environment, substr( Telemetry::description(), strlen( $live ) ) );

        $GLOBALS['_cooked_test_environment_type'] = 'production';
        $this->assertTrue( Telemetry::should_prompt() );
        $this->assertSame( $live, Telemetry::description() );
    }

    public function test_saying_yes_to_the_prompt_opts_in() {
        update_option( 'cooked_settings', [ 'carb_format' => 'net' ] );
        Telemetry::answer( true );

        $this->assertTrue( Telemetry::has_consent() );
        $this->assertNotFalse( wp_next_scheduled( Telemetry::EVENT ) );
        $this->assertSame( 'net', get_option( 'cooked_settings' )['carb_format'] );
        $this->assertFalse( Telemetry::should_prompt() );
    }

    public function test_opting_out_later_does_not_bring_the_prompt_back() {
        $this->opt_in();
        update_option( 'cooked_settings', [ 'usage_data' => [] ] );

        $this->assertFalse( Telemetry::should_prompt() );
    }

    /** @dataProvider reasons_not_to_prompt */
    public function test_the_prompt_stays_away( $change ) {
        $change();
        $this->assertFalse( Telemetry::should_prompt() );
        $this->assertSame( '', $this->capture_output( [ Telemetry::class, 'prompt' ] ) );
    }

    public static function reasons_not_to_prompt() {
        return [
            'no recipe'             => [
                static function () {
                    $GLOBALS['_cooked_test_count_posts'] = [ 'auto-draft' => 1, 'trash' => 2 ];
                },
            ],
            'not a Cooked screen'   => [
                static function () {
                    $GLOBALS['_cooked_test_screen'] = (object) [ 'id' => 'dashboard', 'post_type' => '', 'parent_base' => 'index' ];
                },
            ],
            'the user may not save' => [
                static function () {
                    $GLOBALS['_cooked_test_current_user_can'] = static function () {
                        return false;
                    };
                },
            ],
            'the wizard will ask'   => [
                static function () {
                    update_option( SetupWizard::OPTION, [ 'status' => 'pending', 'steps' => [] ] );
                },
            ],
        ];
    }
}
