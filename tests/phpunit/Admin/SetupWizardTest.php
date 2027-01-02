<?php

use Cooked\Admin\SetupWizard;
use Cooked\Admin\TemplatesScreen;
use Cooked\Recipe\Templates;
use Cooked\System\Telemetry;

class SetupWizardTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_transients']      = [];
        $GLOBALS['_cooked_test_settings_errors'] = [];
        $GLOBALS['pagenow']                      = 'index.php';
        add_filter( 'sanitize_option_cooked_settings', [ Cooked_Settings::class, 'sanitize_settings' ] );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_transients'], $GLOBALS['_cooked_test_is_network_admin'], $GLOBALS['_cooked_test_insert_post_fails'], $GLOBALS['_cooked_test_on_insert_post'], $GLOBALS['_cooked_test_screen'], $GLOBALS['_cooked_test_users'], $GLOBALS['_cooked_test_user_can'], $GLOBALS['pagenow'], $_SERVER['REQUEST_METHOD'] );
        $GLOBALS['_cooked_test_settings_errors'] = [];
        Cooked_Settings::flush_cache();
        parent::tearDown();
    }

    private function state() {
        return get_option( SetupWizard::OPTION );
    }

    public function test_a_fresh_install_opens_the_wizard_once() {
        SetupWizard::activation();

        $this->assertTrue( SetupWizard::is_pending() );
        $this->assertTrue( SetupWizard::should_redirect() );
        $this->assertFalse( SetupWizard::should_redirect() );
        $this->assertTrue( SetupWizard::is_pending() );
    }

    /** @dataProvider used_sites */
    public function test_a_site_that_used_cooked_does_not_get_the_wizard( $option, $recipes ) {
        if ( $option ) {
            update_option( $option, [ 'x' ] );
        }
        $GLOBALS['_cooked_test_get_posts'] = $recipes;

        SetupWizard::activation();

        $this->assertFalse( SetupWizard::is_pending() );
        $this->assertFalse( SetupWizard::should_redirect() );
    }

    public static function used_sites() {
        return [
            'settings'         => [ 'cooked_settings', [] ],
            'settings version' => [ 'cooked_settings_version', [] ],
            'plugin version'   => [ 'cooked_version', [] ],
            'closed wizard'    => [ SetupWizard::OPTION, [] ],
            'only recipes'     => [ '', [ 42 ] ],
        ];
    }

    public function test_a_network_activation_does_not_open_the_wizard() {
        SetupWizard::activation( true );

        $this->assertFalse( $this->state() );
        $this->assertFalse( SetupWizard::should_redirect() );
    }

    /** @dataProvider requests_without_redirect */
    public function test_other_requests_are_not_redirected( $change, $later ) {
        SetupWizard::activation();
        $change();
        $this->assertFalse( SetupWizard::should_redirect() );
        $this->assertSame( $later, (bool) get_transient( SetupWizard::REDIRECT_TRANSIENT ) );
    }

    public static function requests_without_redirect() {
        return [
            'network admin'         => [
                static function () {
                    $GLOBALS['_cooked_test_is_network_admin'] = true;
                },
                true,
            ],
            'form request'          => [
                static function () {
                    $_SERVER['REQUEST_METHOD'] = 'POST';
                },
                true,
            ],
            'admin-post.php'        => [
                static function () {
                    $GLOBALS['pagenow'] = 'admin-post.php';
                },
                true,
            ],
            'user without access'   => [
                static function () {
                    $GLOBALS['_cooked_test_current_user_can'] = static function () {
                        return false;
                    };
                },
                true,
            ],
            'several plugins'       => [
                static function () {
                    $_GET['activate-multi'] = 'true';
                },
                false,
            ],
            'already on the wizard' => [
                static function () {
                    $_GET['page'] = SetupWizard::PAGE;
                },
                false,
            ],
            'filter'                => [
                static function () {
                    add_filter(
                        'cooked_setup_wizard_redirect',
                        static function () {
                            return false;
                        }
                    );
                },
                false,
            ],
        ];
    }

    public function test_steps_are_ordered_and_can_be_added() {
        add_filter(
            'cooked_setup_wizard_steps',
            static function ( $steps ) {
                $steps['extra']  = [ 'name' => 'Extra', 'priority' => 45, 'desc' => '' ];
                $steps['hidden'] = [ 'name' => 'Hidden', 'priority' => 46, 'desc' => '', 'capability' => 'no_one' ];
                return $steps;
            }
        );
        $GLOBALS['_cooked_test_current_user_can'] = static function ( $capability ) {
            return 'no_one' !== $capability;
        };

        $this->assertSame( [ 'welcome', 'recipes_page', 'display', 'template', 'extra', 'design', 'usage_data', 'finish' ], array_keys( SetupWizard::get_steps() ) );
        $this->assertSame( 'Step 4 of 6: Extra', SetupWizard::step_label( 'extra' ) );
        $this->assertSame( 'Welcome', SetupWizard::step_label( 'welcome' ) );
    }

    public function test_every_field_of_a_step_is_an_existing_setting() {
        foreach ( SetupWizard::get_steps() as $step ) {
            $fields = $step['fields'] ?? [];
            $this->assertSame( $fields, array_keys( SetupWizard::fields( $fields ) ) );
        }
    }

    public function test_the_wizard_continues_at_the_first_open_step() {
        SetupWizard::activation();
        $this->assertSame( 'welcome', SetupWizard::current_step() );

        SetupWizard::advance( 'welcome', 'done' );
        SetupWizard::advance( 'recipes_page', 'skipped' );
        $this->assertSame( 'display', SetupWizard::current_step() );

        $_GET['step'] = 'recipes_page';
        $this->assertSame( 'recipes_page', SetupWizard::current_step() );
        $_GET['step'] = 'nonsense';
        $this->assertSame( 'display', SetupWizard::current_step() );
    }

    public function test_the_last_step_completes_the_wizard() {
        SetupWizard::activation();
        foreach ( [ 'welcome', 'recipes_page', 'display', 'template', 'design' ] as $step ) {
            SetupWizard::advance( $step, 'done' );
            $this->assertTrue( SetupWizard::is_pending() );
        }

        $this->assertStringEndsWith( 'step=finish', SetupWizard::advance( 'usage_data', 'skipped' ) );
        $this->assertSame( 'completed', $this->state()['status'] );
    }

    public function test_the_last_step_goes_back_to_earlier_open_steps() {
        update_option( SetupWizard::OPTION, [ 'status' => 'pending', 'steps' => array_fill_keys( [ 'welcome', 'display', 'template', 'usage_data' ], 'done' ) ] );

        $this->assertStringEndsWith( 'step=recipes_page', SetupWizard::advance( 'usage_data', 'done' ) );
        $this->assertTrue( SetupWizard::is_pending() );

        $this->assertStringEndsWith( 'step=design', SetupWizard::advance( 'recipes_page', 'done' ) );
        $this->assertStringEndsWith( 'step=finish', SetupWizard::advance( 'design', 'done' ) );
        $this->assertSame( 'completed', $this->state()['status'] );
    }

    /** @dataProvider states_without_a_save */
    public function test_showing_the_wizard_completes_it_when_no_step_is_open( $status, $steps, $expected ) {
        update_option( SetupWizard::OPTION, [ 'status' => $status, 'steps' => array_fill_keys( $steps, 'done' ) ] );
        $_GET['step'] = 'finish';
        $this->capture_output( [ new SetupWizard(), 'render' ] );

        $this->assertSame( $expected, $this->state()['status'] );
    }

    public static function states_without_a_save() {
        $all = [ 'welcome', 'recipes_page', 'display', 'template', 'design', 'usage_data' ];

        return [
            'no open steps' => [ 'pending', $all, 'completed' ],
            'open steps'    => [ 'pending', [ 'welcome', 'usage_data' ], 'pending' ],
            'dismissed'     => [ 'dismissed', $all, 'dismissed' ],
        ];
    }

    public function test_the_wizard_stays_open_for_steps_only_another_user_can_take() {
        $GLOBALS['_cooked_test_users']            = [ 1, 2 ];
        $GLOBALS['_cooked_test_user_can']         = static function ( $user ) {
            return 2 === $user;
        };
        $wizard                                   = new SetupWizard();
        $GLOBALS['_cooked_test_screen']           = (object) [ 'id' => 'edit-cp_recipe', 'post_type' => 'cp_recipe', 'parent_base' => 'edit' ];
        $GLOBALS['_cooked_test_current_user_can'] = static function ( $capability ) {
            return TemplatesScreen::CAPABILITY !== $capability;
        };
        update_option( SetupWizard::OPTION, [ 'status' => 'pending', 'steps' => array_fill_keys( [ 'welcome', 'recipes_page', 'display', 'design' ], 'done' ) ] );
        $this->assertStringContainsString( 'Continue setup', $this->capture_output( [ $wizard, 'pending_notice' ] ) );

        $this->assertStringEndsWith( 'step=finish', SetupWizard::advance( 'usage_data', 'done' ) );
        $this->capture_output( [ $wizard, 'render' ] );
        $this->assertTrue( SetupWizard::is_pending() );
        $this->assertSame( '', $this->capture_output( [ $wizard, 'pending_notice' ] ) );

        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $this->assertStringContainsString( 'Continue setup', $this->capture_output( [ $wizard, 'pending_notice' ] ) );
        $this->assertSame( 'template', SetupWizard::current_step() );
        $this->assertStringEndsWith( 'step=finish', SetupWizard::advance( 'template', 'done' ) );
        $this->assertSame( 'completed', $this->state()['status'] );
    }

    public function test_steps_that_no_user_can_take_do_not_keep_the_wizard_open() {
        $GLOBALS['_cooked_test_users']            = [ 1, 2 ];
        $GLOBALS['_cooked_test_current_user_can'] = static function ( $capability ) {
            return TemplatesScreen::CAPABILITY !== $capability;
        };
        update_option( SetupWizard::OPTION, [ 'status' => 'pending', 'steps' => array_fill_keys( [ 'welcome', 'recipes_page', 'display', 'design' ], 'done' ) ] );

        $this->assertStringEndsWith( 'step=finish', SetupWizard::advance( 'usage_data', 'done' ) );
        $this->assertSame( 'completed', $this->state()['status'] );
    }

    public function test_starting_again_keeps_steps_the_current_user_cannot_take() {
        $GLOBALS['_cooked_test_current_user_can'] = static function ( $capability ) {
            return TemplatesScreen::CAPABILITY !== $capability;
        };
        update_option( SetupWizard::OPTION, [ 'status' => 'pending', 'steps' => array_fill_keys( [ 'welcome', 'recipes_page', 'template' ], 'done' ) ] );
        SetupWizard::advance( 'welcome', 'done' );

        $this->assertSame( [ 'template' => 'done', 'welcome' => 'done' ], $this->state()['steps'] );
    }

    public function test_starting_again_goes_through_every_step() {
        update_option( SetupWizard::OPTION, [ 'status' => 'completed', 'steps' => array_fill_keys( [ 'welcome', 'recipes_page', 'display', 'template', 'design', 'usage_data' ], 'done' ) ] );

        $this->assertStringEndsWith( 'step=recipes_page', SetupWizard::advance( 'welcome', 'done' ) );
        $this->assertSame( [ 'welcome' => 'done' ], $this->state()['steps'] );
        $this->assertSame( 'completed', $this->state()['status'] );
    }

    public function test_a_step_only_changes_its_own_settings() {
        update_option( 'cooked_settings', [ 'main_color' => '#123456', 'carb_format' => 'net', 'hide_author_avatars' => [ 'hidden' ] ] );

        $url = SetupWizard::process( 'display', [ 'cooked_settings' => [ 'carb_format' => 'total', 'main_color' => '#ffffff' ] ] );

        $settings = get_option( 'cooked_settings' );
        $this->assertSame( 'total', $settings['carb_format'] );
        $this->assertSame( '#123456', $settings['main_color'] );
        $this->assertSame( [], $settings['hide_author_avatars'] );
        $this->assertStringEndsWith( 'step=template', $url );
    }

    public function test_the_recipes_page_is_created() {
        // The list of pages is read, and cached, before the page exists.
        Cooked_Settings::flush_cache();
        SetupWizard::fields( [ 'browse_page' ] );
        $GLOBALS['_cooked_test_on_insert_post'] = static function ( $post ) {
            $GLOBALS['_cooked_test_get_posts'] = [ (object) [ 'ID' => 77, 'post_title' => $post['post_title'] ] ];
            return 77;
        };

        SetupWizard::process( 'recipes_page', [ 'cooked_setup_page' => [ 'mode' => 'create', 'title' => 'Our Food' ] ] );

        $page = $GLOBALS['_cooked_test_inserted_posts'][0];
        $this->assertSame( [ 'page', 'publish', 'Our Food' ], [ $page['post_type'], $page['post_status'], $page['post_title'] ] );
        $this->assertStringContainsString( '[cooked-browse]', $page['post_content'] );
        $this->assertSame( 77, (int) get_option( 'cooked_settings' )['browse_page'] );
    }

    /** @dataProvider failed_page_choices */
    public function test_a_failed_page_choice_stays_on_the_step( $choice, $insert_fails ) {
        SetupWizard::activation();
        $GLOBALS['_cooked_test_insert_post_fails'] = $insert_fails;

        $url = SetupWizard::process( 'recipes_page', [ 'cooked_setup_page' => $choice ] );

        $this->assertStringContainsString( 'step=recipes_page', $url );
        $this->assertArrayNotHasKey( 'recipes_page', $this->state()['steps'] );
        $this->assertCount( 1, get_transient( 'settings_errors' ) );
    }

    public static function failed_page_choices() {
        return [
            'no page chosen'     => [ [ 'mode' => 'use', 'id' => '0' ], false ],
            'page not created'   => [ [ 'mode' => 'create', 'title' => 'Recipes' ], true ],
            'nothing was posted' => [ [], false ],
            'arrays'             => [ [ 'mode' => [ 'create' ], 'id' => [ '5' ] ], false ],
        ];
    }

    public function test_users_who_cannot_publish_pages_cannot_create_one() {
        $GLOBALS['_cooked_test_current_user_can'] = static function ( $capability ) {
            return 'publish_pages' !== $capability;
        };
        SetupWizard::process( 'recipes_page', [ 'cooked_setup_page' => [ 'mode' => 'create', 'title' => 'Recipes' ] ] );

        $this->assertSame( [], $GLOBALS['_cooked_test_inserted_posts'] );
    }

    public function test_the_template_of_cooked_pro_is_preselected_on_a_new_site() {
        $choice = static function () {
            ob_start();
            SetupWizard::template_choice();
            return ob_get_clean();
        };
        $this->assertMatchesRegularExpression( '/value="modern"\s+checked/', $choice() );

        $html = $this->with_filter(
            'cooked_built_in_templates',
            static function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            $choice
        );
        $this->assertMatchesRegularExpression( '/value="pro"\s+checked/', $html );
    }

    public function test_the_site_template_is_saved() {
        SetupWizard::process( 'template', [ 'cooked_setup_template' => 'classic' ] );
        $this->assertSame( 'classic', get_option( Templates::SITE_OPTION ) );

        SetupWizard::process( 'template', [ 'cooked_setup_template' => 'missing-template' ] );
        $this->assertSame( 'classic', get_option( Templates::SITE_OPTION ) );
        $this->assertNotEmpty( get_transient( 'settings_errors' ) );
    }

    public function test_usage_data_needs_the_checkbox() {
        SetupWizard::process( 'usage_data', [] );
        $this->assertFalse( Telemetry::has_consent() );
        $this->assertSame( 'answered', get_option( Telemetry::PROMPT_OPTION ) );

        SetupWizard::process( 'usage_data', [ 'cooked_settings' => [ 'usage_data' => [ 'enabled' ] ] ] );
        $this->assertTrue( Telemetry::has_consent() );
    }

    public function test_skipping_usage_data_leaves_the_question_open() {
        SetupWizard::advance( 'usage_data', 'skipped' );

        $this->assertFalse( Telemetry::has_consent() );
        $this->assertFalse( get_option( Telemetry::PROMPT_OPTION ) );
    }

    /** @dataProvider finished_states */
    public function test_reopening_asks_only_for_new_and_changed_steps( $state ) {
        if ( $state ) {
            update_option( SetupWizard::OPTION, $state );
        }
        SetupWizard::reopen( [ 'design' ] );
        add_filter(
            'cooked_setup_wizard_steps',
            static function ( $steps ) {
                $steps['license'] = [ 'name' => 'License', 'priority' => 15, 'desc' => '' ];
                return $steps;
            }
        );

        $this->assertTrue( SetupWizard::is_pending() );
        $this->assertSame( 'license', SetupWizard::current_step() );
        $this->assertStringEndsWith( 'step=design', SetupWizard::advance( 'license', 'done' ) );
        $this->assertStringEndsWith( 'step=finish', SetupWizard::advance( 'design', 'done' ) );
    }

    public static function finished_states() {
        return [
            'never needed' => [ false ],
            'dismissed'    => [ [ 'status' => 'dismissed', 'steps' => [ 'welcome' => 'done' ] ] ],
            'completed'    => [ [ 'status' => 'completed', 'steps' => array_fill_keys( [ 'welcome', 'recipes_page', 'display', 'template', 'design', 'usage_data' ], 'done' ) ] ],
        ];
    }

    /** @dataProvider finished_states */
    public function test_reopening_does_not_ask_for_steps_the_current_user_cannot_take( $state ) {
        if ( $state ) {
            update_option( SetupWizard::OPTION, $state );
        }
        $GLOBALS['_cooked_test_current_user_can'] = static function ( $capability ) {
            return TemplatesScreen::CAPABILITY !== $capability;
        };
        SetupWizard::reopen( [ 'design' ] );
        unset( $GLOBALS['_cooked_test_current_user_can'] );

        $this->assertArrayHasKey( 'template', SetupWizard::get_steps() );
        $this->assertArrayHasKey( 'template', $this->state()['steps'] );
        $this->assertSame( 'design', SetupWizard::current_step() );
    }

    public function test_reopening_an_open_wizard_only_opens_the_changed_steps() {
        SetupWizard::activation();
        SetupWizard::advance( 'welcome', 'done' );
        SetupWizard::advance( 'recipes_page', 'done' );
        SetupWizard::advance( 'display', 'skipped' );
        SetupWizard::reopen( [ 'recipes_page', 'design' ] );

        $this->assertSame( [ 'status' => 'pending', 'steps' => [ 'welcome' => 'done', 'display' => 'skipped' ] ], $this->state() );
        $this->assertSame( 'recipes_page', SetupWizard::current_step() );
        $this->assertStringEndsWith( 'step=template', SetupWizard::advance( 'recipes_page', 'done' ) );
    }

    public function test_the_notice_shows_on_cooked_screens_while_the_wizard_is_open() {
        $wizard                         = new SetupWizard();
        $GLOBALS['_cooked_test_screen'] = (object) [ 'id' => 'edit-cp_recipe', 'post_type' => 'cp_recipe', 'parent_base' => 'edit' ];
        $this->assertSame( '', $this->capture_output( [ $wizard, 'pending_notice' ] ) );

        SetupWizard::activation();
        $this->assertStringContainsString( 'Continue setup', $this->capture_output( [ $wizard, 'pending_notice' ] ) );

        $GLOBALS['_cooked_test_screen'] = (object) [ 'id' => 'edit-post', 'post_type' => 'post', 'parent_base' => 'edit' ];
        $this->assertSame( '', $this->capture_output( [ $wizard, 'pending_notice' ] ) );
    }
}
