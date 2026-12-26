<?php

class UpdatesTest extends FilterTestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_get_var'], $GLOBALS['_cooked_test_is_multisite'], $GLOBALS['_cooked_test_sites'], $GLOBALS['_cooked_test_blog_options'], $GLOBALS['_cooked_test_locked_options'], $GLOBALS['_cooked_test_locked_users'], $GLOBALS['_cooked_test_update_post_meta_fails'], $GLOBALS['_cooked_test_users'], $GLOBALS['_cooked_test_user_meta'][5], $GLOBALS['_cooked_test_user_meta'][6], $GLOBALS['_cooked_test_post_meta'][7], $GLOBALS['_cooked_test_blog_id'], $GLOBALS['_cooked_test_network_options'], $GLOBALS['_cooked_test_wpdb_results'] );
        $GLOBALS['wpdb']->last_error = '';
        parent::tearDown();
    }

    public function test_get_runnable_tools_returns_array() {
        $tools = Cooked_Updates::get_runnable_tools();
        $this->assertIsArray($tools);
    }

    public function test_get_runnable_tools_has_tools() {
        $tools = Cooked_Updates::get_runnable_tools();
        $this->assertNotEmpty($tools);
    }

    public function test_get_runnable_tools_tool_has_required_keys() {
        $tools = Cooked_Updates::get_runnable_tools();
        foreach ($tools as $tool) {
            $this->assertArrayHasKey('id', $tool);
            $this->assertArrayHasKey('name', $tool);
        }
    }

    public function test_run_tool_returns_error_for_empty_tool_name() {
        $result = Cooked_Updates::run_tool('');
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_run_tool_returns_error_for_unknown_tool() {
        $result = Cooked_Updates::run_tool('nonexistent_tool');
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_first_run_keeps_changes_made_during_the_request() {
        // The option changed during this request (e.g. WP-CLI or an import); the copy loaded at
        // the start of the request is stale and must not be written back.
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = COOKED_VERSION;
        $GLOBALS['_cooked_test_options']['cooked_settings']         = [ 'browse_page' => '8' ];
        $GLOBALS['_cooked_settings']                                 = [ 'browse_page' => '0' ];

        Cooked_Updates::init();
        Cooked_Updates::maybe_backfill_settings();

        $this->assertSame( '8', get_option( 'cooked_settings' )['browse_page'] );
        $this->assertTrue( (bool) get_option( 'cooked_settings_saved' ) );
        unset( $GLOBALS['_cooked_settings'] );
    }

    public function test_version_bump_flushes_rewrite_rules() {
        $GLOBALS['_cooked_test_options']['cooked_settings_saved']   = true;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.15.0';

        Cooked_Updates::init();

        $this->assertSame( 1, $GLOBALS['_cooked_test_flush_rewrite_count'] );
        $this->assertContains( false, $GLOBALS['_cooked_test_flush_rewrite_hard'] );
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function test_matching_version_does_not_flush_rewrite_rules() {
        $GLOBALS['_cooked_test_options']['cooked_settings_saved']   = true;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = COOKED_VERSION;

        Cooked_Updates::init();

        $this->assertSame( 0, $GLOBALS['_cooked_test_flush_rewrite_count'] );
    }

    public function test_missing_registered_rewrite_rules_queue_a_flush() {
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '/%postname%/';
        $GLOBALS['wp_rewrite'] = (object) [
            'extra_rules_top' => [
                'recipes/recipe-category/([^/]*)/?' => 'index.php?page_id=66&cp_recipe_category=$matches[1]',
                'profile/([^/]*)/?' => 'index.php?page_id=10&cooked_author=$matches[1]',
            ],
            'extra_rules' => [],
        ];
        $GLOBALS['_cooked_test_options']['rewrite_rules'] = [
            'recipes/recipe-category/([^/]*)/?' => 'index.php?page_id=66&cp_recipe_category=$matches[1]',
        ];

        $this->assertTrue( Cooked_Updates::registered_rewrite_rules_missing() );

        Cooked_Updates::maybe_queue_rewrite_flush();
        $this->assertSame( '1', get_option( 'cooked_flush_rewrite_rules' ) );

        Cooked_Updates::maybe_flush_queued_rewrite_rules();
        $this->assertSame( 1, $GLOBALS['_cooked_test_flush_rewrite_count'] );
        $this->assertFalse( get_option( 'cooked_flush_rewrite_rules' ) );
    }

    public function test_present_registered_rewrite_rules_do_not_queue_a_flush() {
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '/%postname%/';
        $GLOBALS['wp_rewrite'] = (object) [
            'extra_rules_top' => [
                'recipes/recipe-category/([^/]*)/?' => 'index.php?page_id=66&cp_recipe_category=$matches[1]',
                'profile/([^/]*)/?' => 'index.php?page_id=10&cooked_author=$matches[1]',
            ],
            'extra_rules' => [],
        ];
        $GLOBALS['_cooked_test_options']['rewrite_rules'] = [
            'recipes/recipe-category/([^/]*)/?' => 'index.php?page_id=66&cp_recipe_category=$matches[1]',
            'profile/([^/]*)/?' => 'index.php?page_id=10&cooked_author=$matches[1]',
        ];

        $this->assertFalse( Cooked_Updates::registered_rewrite_rules_missing() );

        Cooked_Updates::maybe_queue_rewrite_flush();
        $this->assertFalse( get_option( 'cooked_flush_rewrite_rules' ) );
    }

    public function test_plain_permalinks_do_not_queue_a_flush() {
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '';
        $GLOBALS['wp_rewrite'] = (object) [
            'extra_rules_top' => [
                'profile/([^/]*)/?' => 'index.php?page_id=10&cooked_author=$matches[1]',
            ],
            'extra_rules' => [],
        ];

        $this->assertFalse( Cooked_Updates::registered_rewrite_rules_missing() );
        Cooked_Updates::maybe_queue_rewrite_flush();
        $this->assertFalse( get_option( 'cooked_flush_rewrite_rules' ) );
    }

    public function test_no_registered_rewrite_rules_do_not_queue_a_flush() {
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '/%postname%/';
        $GLOBALS['wp_rewrite'] = (object) [
            'extra_rules_top' => [],
            'extra_rules' => [],
        ];

        $this->assertFalse( Cooked_Updates::registered_rewrite_rules_missing() );
    }

    public function test_heal_flushes_when_registered_rewrite_rules_are_missing() {
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '/%postname%/';
        $GLOBALS['wp_rewrite'] = (object) [
            'extra_rules_top' => [
                'profile/([^/]*)/?' => 'index.php?page_id=10&cooked_author=$matches[1]',
            ],
            'extra_rules' => [],
        ];
        $GLOBALS['_cooked_test_options']['rewrite_rules'] = [
            'foo/([^/]+)/?$' => 'index.php?name=$matches[1]',
        ];

        Cooked_Updates::maybe_heal_rewrite_rules();

        $this->assertSame( 1, $GLOBALS['_cooked_test_flush_rewrite_count'] );
        $this->assertContains( false, $GLOBALS['_cooked_test_flush_rewrite_hard'] );
    }

    public function test_updates_heals_rewrite_rules_late_on_init() {
        $GLOBALS['_cooked_test_actions'] = [];

        new Cooked_Updates();

        $this->assertNotEmpty( $GLOBALS['_cooked_test_actions']['init'][99] );
    }

    public function test_core_activation_flushes_rewrite_rules() {

        unset( $GLOBALS['wp_roles'] );

        Cooked_Post_Types::activation();

        $this->assertSame( 1, $GLOBALS['_cooked_test_flush_rewrite_count'] );
    }

    public function test_core_deactivation_deletes_rewrite_rules() {
        $GLOBALS['_cooked_test_options']['rewrite_rules'] = [ 'keep' => 'me' ];

        Cooked_Post_Types::deactivation();

        $this->assertFalse( get_option( 'rewrite_rules' ) );
    }

    public function test_core_deactivation_clears_every_site_only_when_network_wide() {
        $GLOBALS['_cooked_test_is_multisite']              = true;
        $GLOBALS['_cooked_test_sites']                     = [ 1, 2 ];
        $GLOBALS['_cooked_test_options']['rewrite_rules'] = [ 'a' => 'b' ];
        $rules                                             = [
            1 => [ 'rewrite_rules' => [ 'a' => 'b' ] ],
            2 => [ 'rewrite_rules' => [ 'a' => 'b' ] ],
        ];
        $GLOBALS['_cooked_test_blog_options']              = $rules;

        Cooked_Post_Types::deactivation( false );
        $this->assertFalse( get_option( 'rewrite_rules' ) );
        $this->assertSame( $rules, $GLOBALS['_cooked_test_blog_options'] );

        Cooked_Post_Types::deactivation( true );
        $this->assertSame( [ 1 => [], 2 => [] ], $GLOBALS['_cooked_test_blog_options'] );
        $this->assertSame( 0, $GLOBALS['_cooked_test_get_sites_args']['number'] );
    }

    public function test_a_new_site_gets_its_roles_and_version_without_old_updates() {
        $GLOBALS['_cooked_test_registered_roles']                  = [];
        $GLOBALS['_cooked_test_options']['cooked_related_version'] = '5';

        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertArrayHasKey( 'cooked_recipe_editor', $GLOBALS['_cooked_test_registered_roles'] );
        $this->assertSame( 1, $GLOBALS['_cooked_test_flush_rewrite_count'] );
        // The 1.13.0 update deletes this option.
        $this->assertSame( '5', get_option( 'cooked_related_version' ) );
    }

    /** @dataProvider network_plugin_lists */
    public function test_a_created_site_gets_its_roles_only_when_active_for_its_network( $network_options, $expected ) {
        $GLOBALS['_cooked_test_network_options'] = $network_options;
        $blog_ids                                = [];
        add_filter(
            'cooked_recipe_editor_caps',
            function ( $caps ) use ( &$blog_ids ) {
                $blog_ids[] = get_current_blog_id();
                return $caps;
            }
        );

        Cooked_Post_Types::init_new_site_roles( (object) [ 'id' => 7, 'network_id' => 2 ] );

        $this->assertSame( $expected, $blog_ids );
        $this->assertSame( 1, get_current_blog_id() );
    }

    public static function network_plugin_lists() {
        $active = [ 'active_sitewide_plugins' => [ 'cooked/cooked.php' => 1 ] ];

        return [
            'active for its network'      => [ [ 2 => $active ], [ 7 ] ],
            'active for another network'  => [ [ 1 => $active ], [] ],
            'not active for the network'  => [ [], [] ],
            'network list is text'        => [ [ 2 => [ 'active_sitewide_plugins' => 'broken' ] ], [] ],
        ];
    }

    public function test_a_site_with_recipes_and_no_stored_version_runs_the_updates() {
        $GLOBALS['_cooked_test_get_var']                           = '7';
        $GLOBALS['_cooked_test_options']['cooked_related_version'] = '5';

        Cooked_Updates::init();

        $this->assertFalse( get_option( 'cooked_related_version' ) );
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function test_a_failed_recipe_query_does_not_skip_the_updates() {
        $GLOBALS['wpdb']->last_error                               = 'Lost connection';
        $GLOBALS['_cooked_test_options']['cooked_related_version'] = '5';

        Cooked_Updates::init();

        $this->assertFalse( get_option( 'cooked_related_version' ) );
    }

    public function test_missing_saved_flag_does_not_rewrite_existing_settings() {
        $stored = [ 'browse_page' => 42 ];
        $GLOBALS['_cooked_test_options']['cooked_settings'] = $stored;
        $GLOBALS['_cooked_test_options']['cooked_settings_saved'] = false;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = COOKED_VERSION;

        Cooked_Updates::maybe_backfill_settings();

        $this->assertSame( $stored, get_option( 'cooked_settings' ) );
        $this->assertTrue( get_option( 'cooked_settings_saved' ) );
    }

    public function test_missing_settings_are_backfilled_without_filter_values() {
        $GLOBALS['_cooked_test_options']['cooked_settings_saved'] = false;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = COOKED_VERSION;

        add_filter( 'cooked_get_settings', function ( $settings ) {
            $settings['injected'] = 'nope';
            return $settings;
        } );

        Cooked_Updates::maybe_backfill_settings();

        $stored = get_option( 'cooked_settings' );
        $this->assertIsArray( $stored );
        $this->assertArrayHasKey( 'browse_page', $stored );
        $this->assertArrayNotHasKey( 'injected', $stored );
        $this->assertTrue( get_option( 'cooked_settings_saved' ) );
    }

    public function test_core_registers_activation_and_deactivation_hooks() {

        $GLOBALS['_cooked_test_activation_hooks']   = [];
        $GLOBALS['_cooked_test_deactivation_hooks'] = [];

        new Cooked_Post_Types();

        $this->assertContains( COOKED_PLUGIN_FILE, $GLOBALS['_cooked_test_activation_hooks'] );
        $this->assertContains( COOKED_PLUGIN_FILE, $GLOBALS['_cooked_test_deactivation_hooks'] );
    }

    private function failing_updates( $method = 'fix_recipe_line_endings' ) {
        $GLOBALS['_cooked_test_options']['cooked_settings_saved']   = true;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.0.0';
        add_filter(
            'cooked_version_updates',
            function () use ( $method ) {
                return [ '1.11.2' => [ $method ] ];
            }
        );
        // get_post_meta() is not reached: the recipe ID itself cannot be used as an array key.
        $GLOBALS['_cooked_test_get_posts'] = [ new stdClass() ];
    }

    private function let_an_hour_pass() {
        $attempts          = get_option( 'cooked_update_attempts' );
        $attempts['last'] -= HOUR_IN_SECONDS;
        update_option( 'cooked_update_attempts', $attempts );
    }

    public function test_failed_update_keeps_the_stored_version_and_retries_hourly() {
        $this->failing_updates();

        Cooked_Updates::init();
        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
        $this->assertSame( 1, get_option( 'cooked_update_attempts' )['count'] );

        // Within the hour nothing runs.
        Cooked_Updates::init();
        $this->assertSame( 1, get_option( 'cooked_update_attempts' )['count'] );

        $this->let_an_hour_pass();
        Cooked_Updates::init();
        $this->assertSame( 2, get_option( 'cooked_update_attempts' )['count'] );

        $GLOBALS['_cooked_test_get_posts'] = [];
        $this->let_an_hour_pass();
        Cooked_Updates::init();
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertFalse( get_option( 'cooked_update_attempts' ) );
    }

    private function failing_and_working_updates() {
        $this->failing_updates();
        add_filter(
            'cooked_version_updates',
            function () {
                return [
                    '1.11.2' => [ 'fix_recipe_line_endings' ],
                    '1.13.0' => [ 'purge_legacy_related_recipes_cache' ],
                ];
            },
            20
        );
    }

    public function test_a_retry_runs_only_the_methods_that_failed() {
        $this->failing_and_working_updates();

        Cooked_Updates::init();
        $this->assertSame( [ 'purge_legacy_related_recipes_cache' ], get_option( 'cooked_update_attempts' )['done'] );

        // The purge deletes this option, so it stays only if the purge does not run again.
        update_option( 'cooked_related_version', '5' );
        $this->let_an_hour_pass();
        Cooked_Updates::init();

        $this->assertSame( '5', get_option( 'cooked_related_version' ) );
        $this->assertSame( 2, get_option( 'cooked_update_attempts' )['tries']['fix_recipe_line_endings'] );
    }

    private function fail_until_retries_stop() {
        for ( $i = 0; $i < Cooked_Updates::MAX_TRIES; $i++ ) {
            Cooked_Updates::init();
            $this->let_an_hour_pass();
        }
    }

    public function test_retries_stop_after_the_limit() {
        $this->failing_updates();
        $this->fail_until_retries_stop();
        $GLOBALS['_cooked_test_suspend_cache_calls'] = [];

        Cooked_Updates::init();

        $this->assertSame( [], $GLOBALS['_cooked_test_suspend_cache_calls'] );
        $this->assertSame( Cooked_Updates::MAX_TRIES, get_option( 'cooked_update_attempts' )['count'] );
        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
        $this->assertStringContainsString( 'notice-error', $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] ) );
    }

    public function test_a_method_that_always_ends_in_a_fatal_error_does_not_block_the_others() {
        $this->failing_and_working_updates();
        $GLOBALS['_cooked_test_options']['cooked_related_version'] = '5';
        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = [
            'target' => COOKED_VERSION . '|' . ( defined( 'COOKED_PRO_VERSION' ) ? COOKED_PRO_VERSION : '' ),
            'count'  => Cooked_Updates::MAX_TRIES,
            'last'   => 0,
            'done'   => [],
            'tries'  => [ 'fix_recipe_line_endings' => Cooked_Updates::MAX_TRIES ],
        ];

        Cooked_Updates::init();

        $this->assertFalse( get_option( 'cooked_related_version' ) );
        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
    }

    public function test_running_the_failed_tool_finishes_the_update() {
        $this->failing_updates();
        $this->fail_until_retries_stop();

        $this->assertInstanceOf( WP_Error::class, Cooked_Updates::run_tool( 'fix_recipe_line_endings' ) );

        $GLOBALS['_cooked_test_get_posts'] = [];
        $this->assertTrue( Cooked_Updates::run_tool( 'fix_recipe_line_endings' ) );
        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertFalse( get_option( 'cooked_update_attempts' ) );
    }

    public function test_a_tool_that_is_already_done_does_not_change_the_attempts() {
        $this->failing_and_working_updates();
        Cooked_Updates::init();
        $attempts = get_option( 'cooked_update_attempts' );

        $this->assertTrue( Cooked_Updates::run_tool( 'purge_legacy_related_recipes_cache' ) );
        $this->assertTrue( Cooked_Updates::run_tool( 'purge_legacy_related_recipes_cache' ) );

        $this->assertSame( [ 'purge_legacy_related_recipes_cache' ], $attempts['done'] );
        $this->assertSame( $attempts, get_option( 'cooked_update_attempts' ) );
    }

    public function test_a_tool_does_not_speed_up_the_retries_of_other_methods() {
        $this->failing_and_working_updates();
        Cooked_Updates::init();
        $attempts         = get_option( 'cooked_update_attempts' );
        $attempts['done'] = [];
        update_option( 'cooked_update_attempts', $attempts );

        $this->assertTrue( Cooked_Updates::run_tool( 'purge_legacy_related_recipes_cache' ) );
        Cooked_Updates::init();

        $stored = get_option( 'cooked_update_attempts' );
        $this->assertSame( [ 'purge_legacy_related_recipes_cache' ], $stored['done'] );
        $this->assertSame( $attempts['last'], $stored['last'] );
        $this->assertSame( 1, $stored['tries']['fix_recipe_line_endings'] );
    }

    public function test_activating_again_retries_a_stopped_update() {
        $this->failing_updates();
        $this->fail_until_retries_stop();
        $GLOBALS['_cooked_test_get_posts'] = [];
        unset( $GLOBALS['wp_roles'] );

        Cooked_Post_Types::activation();
        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function test_attempts_at_another_version_do_not_delay_an_update() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.0.0';
        $GLOBALS['_cooked_test_options']['cooked_update_attempts']  = [
            'target' => '1.15.0|',
            'count'  => 5,
            'last'   => time(),
        ];

        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function test_notice_shows_only_after_repeated_failures() {
        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = [ 'count' => 2 ];
        $this->assertSame( '', $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] ) );

        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = [ 'count' => 3 ];
        $this->assertStringContainsString( 'notice-error', $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] ) );
    }

    public function test_line_endings_fix_restores_cache_addition_after_an_error() {
        $this->failing_updates();
        wp_suspend_cache_addition( false );

        Cooked_Updates::init();

        $this->assertContains( true, $GLOBALS['_cooked_test_suspend_cache_calls'] );
        $this->assertFalse( wp_suspend_cache_addition() );
    }

    private function working_purge_update() {
        $GLOBALS['_cooked_test_options']['cooked_settings_saved']   = true;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.0.0';
        $GLOBALS['_cooked_test_options']['cooked_related_version']  = '5';
        add_filter(
            'cooked_version_updates',
            function () {
                return [ '1.13.0' => [ 'purge_legacy_related_recipes_cache' ] ];
            }
        );
    }

    public function test_done_methods_do_not_run_again_for_a_new_release() {
        $this->failing_and_working_updates();
        $this->fail_until_retries_stop();

        $GLOBALS['_cooked_test_options']['cooked_related_version'] = '5';
        $attempts                                                  = get_option( 'cooked_update_attempts' );
        $attempts['target']                                        = '1.15.0|';
        update_option( 'cooked_update_attempts', $attempts );

        Cooked_Updates::init();

        $this->assertSame( '5', get_option( 'cooked_related_version' ) );
        $this->assertSame( 1, get_option( 'cooked_update_attempts' )['tries']['fix_recipe_line_endings'] );
    }

    public function test_updates_wait_while_another_request_holds_the_lock() {
        $this->working_purge_update();
        $GLOBALS['_cooked_test_options']['cooked_update.lock'] = time();

        Cooked_Updates::init();

        $this->assertSame( '5', get_option( 'cooked_related_version' ) );
        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
    }

    public function test_a_stale_lock_does_not_block_the_updates() {
        $this->working_purge_update();
        $GLOBALS['_cooked_test_options']['cooked_update.lock'] = time() - Cooked_Updates::LOCK_EXPIRY - 1;

        Cooked_Updates::init();

        $this->assertFalse( get_option( 'cooked_related_version' ) );
        $this->assertFalse( get_option( 'cooked_update.lock' ) );
    }

    public function test_a_tool_does_not_run_while_another_request_holds_the_lock() {
        $this->working_purge_update();
        $attempts = [ 'count' => 1, 'last' => 5, 'done' => [] ];
        $lock     = time();
        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = $attempts;
        $GLOBALS['_cooked_test_options']['cooked_update.lock']     = $lock;

        $result = Cooked_Updates::run_tool( 'purge_legacy_related_recipes_cache' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( '5', get_option( 'cooked_related_version' ) );
        $this->assertSame( $attempts, get_option( 'cooked_update_attempts' ) );
        $this->assertSame( $lock, get_option( 'cooked_update.lock' ) );
    }

    public function test_a_lock_held_by_another_request_is_not_a_failed_attempt() {
        $this->working_purge_update();
        $GLOBALS['_cooked_test_options']['cooked_update.lock'] = time();

        Cooked_Updates::init();

        $this->assertFalse( get_option( 'cooked_update_attempts' ) );
        $this->assertSame( 'cooked_tool_locked', Cooked_Updates::run_tool( 'purge_legacy_related_recipes_cache' )->get_error_code() );
    }

    public function test_a_tool_releases_the_lock() {
        $this->failing_updates();
        $this->assertInstanceOf( WP_Error::class, Cooked_Updates::run_tool( 'fix_recipe_line_endings' ) );
        $this->assertFalse( get_option( 'cooked_update.lock' ) );

        $GLOBALS['_cooked_test_get_posts'] = [];
        $this->assertTrue( Cooked_Updates::run_tool( 'fix_recipe_line_endings' ) );
        $this->assertFalse( get_option( 'cooked_update.lock' ) );
    }

    public function test_notice_says_it_retries_while_a_method_was_never_tried() {
        $this->failing_and_working_updates();
        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = [
            'count' => Cooked_Updates::MAX_TRIES,
            'tries' => [ 'fix_recipe_line_endings' => Cooked_Updates::MAX_TRIES ],
        ];

        $notice = $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] );

        $this->assertStringContainsString( 'It tries again once an hour, up to 5 times', $notice );
    }

    public function test_notice_says_it_stopped_once_every_method_used_its_tries() {
        $this->failing_updates();
        $this->fail_until_retries_stop();

        $notice = $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] );

        $this->assertStringContainsString( 'It stopped after 5 tries', $notice );
        $this->assertStringNotContainsString( 'tries again', $notice );
    }

    public function test_notice_says_it_retries_while_a_method_has_tries_left() {
        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = [
            'count' => Cooked_Updates::ATTEMPTS_BEFORE_NOTICE,
            'tries' => [ 'fix_recipe_line_endings' => 2 ],
        ];

        $notice = $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] );

        $this->assertStringContainsString( 'It tries again once an hour, up to 5 times', $notice );
    }

    public function malformed_attempts() {
        return [
            'done is a string'       => [ [ 'done' => 'purge_legacy_related_recipes_cache' ] ],
            'tries is a string'      => [ [ 'tries' => 'many' ] ],
            'tries hold an array'    => [ [ 'tries' => [ 'purge_legacy_related_recipes_cache' => [] ] ] ],
            'count is an array'      => [ [ 'count' => [] ] ],
            'last is a string'       => [ [ 'last' => 'soon' ] ],
            'target is not a string' => [ [ 'target' => 5 ] ],
        ];
    }

    /**
     * @dataProvider malformed_attempts
     */
    public function test_malformed_attempts_do_not_break_the_update( $attempts ) {
        $this->working_purge_update();
        $GLOBALS['_cooked_test_options']['cooked_update_attempts'] = array_merge(
            [
                'target' => COOKED_VERSION . '|' . ( defined( 'COOKED_PRO_VERSION' ) ? COOKED_PRO_VERSION : '' ),
                'count'  => 0,
                'last'   => 0,
                'done'   => [],
                'tries'  => [],
            ],
            $attempts
        );

        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    private function update_with( $method ) {
        $GLOBALS['_cooked_test_options']['cooked_settings_saved']   = true;
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.0.0';
        add_filter(
            'cooked_version_updates',
            function () use ( $method ) {
                return [ '1.17.0' => [ $method ] ];
            }
        );
    }

    private function assert_update_is_retried_until_saved( $method, $unlock ) {
        $this->update_with( $method );

        Cooked_Updates::init();
        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
        $this->assertSame( [], get_option( 'cooked_update_attempts' )['done'] );
        $this->assertInstanceOf( WP_Error::class, Cooked_Updates::run_tool( $method ) );

        $unlock();
        $this->let_an_hour_pass();
        Cooked_Updates::init();
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function test_a_recipe_that_is_not_saved_is_retried() {
        $GLOBALS['_cooked_test_get_posts']                         = [ 7 ];
        $GLOBALS['_cooked_test_post_meta'][7]['_recipe_settings'] = [ 'content' => "a\r\nb" ];
        $GLOBALS['_cooked_test_update_post_meta_fails']            = true;

        $this->assert_update_is_retried_until_saved(
            'fix_recipe_line_endings',
            function () {
                $GLOBALS['_cooked_test_update_post_meta_fails'] = false;
            }
        );
        $this->assertSame( "a\nb", get_post_meta( 7, '_recipe_settings', true )['content'] );
    }

    public function user_meta_updates() {
        return [
            [ 'remove_recipes_from_cooked_user_meta' ],
            [ 'remove_session_keys_from_cooked_user_meta' ],
        ];
    }

    /**
     * @dataProvider user_meta_updates
     */
    public function test_a_user_that_is_not_saved_is_retried( $method ) {
        $GLOBALS['_cooked_test_users']        = [ 5, 6 ];
        $GLOBALS['_cooked_test_locked_users'] = [ 5 ];
        foreach ( [ 5, 6 ] as $user_id ) {
            $GLOBALS['_cooked_test_user_meta'][ $user_id ]['cooked_user_meta'] = [ 'recipes' => [ 1 ], 'favorites' => [ 2 ] ];
        }

        $this->assert_update_is_retried_until_saved(
            $method,
            function () {
                // The user after the one that failed was still saved.
                $this->assertSame( [ 'favorites' => [ 2 ] ], get_user_meta( 6, 'cooked_user_meta', true ) );
                $GLOBALS['_cooked_test_locked_users'] = [];
            }
        );
        $this->assertSame( [ 'favorites' => [ 2 ] ], get_user_meta( 5, 'cooked_user_meta', true ) );
    }

    public function test_a_version_that_is_not_saved_is_retried_hourly() {
        $this->working_purge_update();
        $GLOBALS['_cooked_test_locked_options'] = [ 'cooked_settings_version' ];

        Cooked_Updates::init();
        Cooked_Updates::init();
        $this->assertSame( 1, get_option( 'cooked_update_attempts' )['count'] );

        $GLOBALS['_cooked_test_locked_options'] = [];
        $this->let_an_hour_pass();
        Cooked_Updates::init();
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertFalse( get_option( 'cooked_update_attempts' ) );
    }

    public function test_updates_do_not_run_when_the_attempt_cannot_be_saved() {
        $this->working_purge_update();
        $GLOBALS['_cooked_test_locked_options'] = [ 'cooked_update_attempts' ];

        Cooked_Updates::init();

        $this->assertSame( '5', get_option( 'cooked_related_version' ) );
        $this->assertFalse( get_option( 'cooked_update.lock' ) );
    }

    public function test_no_notice_once_the_versions_are_stored() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version']     = COOKED_VERSION;
        $GLOBALS['_cooked_test_options']['cooked_pro_settings_version'] = defined( 'COOKED_PRO_VERSION' ) ? COOKED_PRO_VERSION : '';
        $GLOBALS['_cooked_test_options']['cooked_update_attempts']      = [ 'count' => 3 ];

        $this->assertSame( '', $this->capture_output( [ 'Cooked_Updates', 'failed_updates_notice' ] ) );
    }

    // Rows that all sites of a network shared, for a subsite with the recipes 10 to 12.
    private function shared_rows_on_a_subsite( $shared ) {
        $GLOBALS['_cooked_test_blog_id'] = 2;
        $GLOBALS['_cooked_test_get_col'] = function () {
            return [ '10', '11', '12' ];
        };

        $rows = [];
        foreach ( $shared as $user_id => $meta ) {
            $rows[] = (object) [ 'umeta_id' => (string) ( $user_id + 100 ), 'user_id' => (string) $user_id, 'meta_value' => serialize( $meta ) ];
        }
        $GLOBALS['_cooked_test_wpdb_results'] = function ( $query ) use ( $rows ) {
            preg_match( '/umeta_id > (\d+) .* LIMIT (\d+)$/', $query, $matches );
            $left = array_filter(
                $rows,
                function ( $row ) use ( $matches ) {
                    return $row->umeta_id > $matches[1];
                }
            );
            return array_slice( $left, 0, (int) $matches[2] );
        };
    }

    private function site_meta( $user_id ) {
        return get_user_meta( $user_id, 'wp_2_cooked_user_meta', true );
    }

    public function test_a_subsite_copies_only_its_own_favorites_and_photos() {
        $this->shared_rows_on_a_subsite(
            [
                5 => [ 'favorites' => [ 3, '10', 12 ], 'profile_photo_id' => 70, 'raw' => 'x' ],
                6 => [ 'favorites' => [ 3 ], 'profile_photo_id' => 70 ],
                7 => 'broken',
            ]
        );
        $GLOBALS['_cooked_test_users']                              = [];
        $GLOBALS['_cooked_test_post_meta'][70]['_wp_attached_file'] = 'cooked/images/users/cooked_user_5.jpg';
        $this->update_with( 'copy_shared_user_meta_to_site' );

        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertSame( [ 'favorites' => [ 10, 12 ], 'profile_photo_id' => 70 ], $this->site_meta( 5 ) );
        $this->assertSame( '', $this->site_meta( 6 ) );
        $this->assertSame( '', $this->site_meta( 7 ) );
        $this->assertArrayNotHasKey( 'cooked_user_meta', $GLOBALS['_cooked_test_user_meta'][5] );
    }

    public function test_copied_user_data_is_added_to_what_the_site_already_saved() {
        $this->shared_rows_on_a_subsite(
            [
                5 => [ 'favorites' => [ 10, 11 ], 'profile_photo_id' => 70 ],
                6 => [ 'favorites' => [ 10 ], 'profile_photo_id' => 71 ],
            ]
        );
        $GLOBALS['_cooked_test_post_meta'][70]['_wp_attached_file']     = 'cooked/images/users/cooked_user_5.jpg';
        $GLOBALS['_cooked_test_post_meta'][71]['_wp_attached_file']     = 'cooked/images/users/cooked_user_6.jpg';
        $GLOBALS['_cooked_test_user_meta'][5]['wp_2_cooked_user_meta'] = [ 'favorites' => [ 11, 12 ], 'profile_photo_id' => 80 ];
        $GLOBALS['_cooked_test_user_meta'][6]['wp_2_cooked_user_meta'] = [ 'profile_photo_id' => false ];
        $this->update_with( 'copy_shared_user_meta_to_site' );

        Cooked_Updates::init();

        $this->assertSame( [ 'favorites' => [ 10, 11, 12 ], 'profile_photo_id' => 80 ], $this->site_meta( 5 ) );
        $this->assertSame( [ 'profile_photo_id' => false, 'favorites' => [ 10 ] ], $this->site_meta( 6 ) );
    }

    public function test_shared_user_data_is_copied_in_batches() {
        $this->shared_rows_on_a_subsite( array_fill( 1, 1001, [ 'favorites' => [ 10 ] ] ) );
        $this->update_with( 'copy_shared_user_meta_to_site' );

        Cooked_Updates::init();

        foreach ( [ 1, 500, 501, 1001 ] as $user_id ) {
            $this->assertSame( [ 'favorites' => [ 10 ] ], $this->site_meta( $user_id ) );
        }
    }

    public function test_the_first_site_does_not_copy_user_data() {
        $this->update_with( 'copy_shared_user_meta_to_site' );
        $GLOBALS['wpdb']->queries = [];

        Cooked_Updates::init();

        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertSame( [], preg_grep( '/wp_usermeta/', $GLOBALS['wpdb']->queries ) );
    }

    public function test_shared_user_data_that_is_not_copied_is_retried() {
        $this->shared_rows_on_a_subsite( [ 5 => [ 'favorites' => [ 10 ] ], 6 => [ 'favorites' => [ 11 ] ] ] );
        $GLOBALS['_cooked_test_locked_users'] = [ 5 ];
        $this->update_with( 'copy_shared_user_meta_to_site' );

        Cooked_Updates::init();
        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
        $this->assertSame( [ 'favorites' => [ 11 ] ], $this->site_meta( 6 ) );

        $GLOBALS['_cooked_test_locked_users'] = [];
        $this->let_an_hour_pass();
        Cooked_Updates::init();
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
        $this->assertSame( [ 'favorites' => [ 10 ] ], $this->site_meta( 5 ) );
    }

    public function test_a_failed_read_of_the_shared_user_data_is_retried() {
        $this->shared_rows_on_a_subsite( [ 5 => [ 'favorites' => [ 10 ] ] ] );
        $GLOBALS['wpdb']->last_error = 'Lost connection';
        $this->update_with( 'copy_shared_user_meta_to_site' );

        Cooked_Updates::init();

        $this->assertSame( '1.0.0', get_option( 'cooked_settings_version' ) );
    }

    public function test_adding_the_units_dropdown_is_not_a_tool() {
        $this->assertNotContains( 'add_units_dropdown_to_layouts', array_column( Cooked_Updates::get_runnable_tools(), 'id' ) );
    }

    public function test_showing_the_rest_time_is_not_a_tool() {
        $this->assertNotContains( 'show_rest_time', array_column( Cooked_Updates::get_runnable_tools(), 'id' ) );
    }

    public function test_copying_shared_user_data_is_not_a_tool() {
        $this->assertNotContains( 'copy_shared_user_meta_to_site', array_column( Cooked_Updates::get_runnable_tools(), 'id' ) );
        $this->assertSame( 'cooked_tool_invalid', Cooked_Updates::run_tool( 'copy_shared_user_meta_to_site' )->get_error_code() );
    }
}
