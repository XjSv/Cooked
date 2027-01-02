<?php

class UninstallTest extends FilterTestCase {

    private $temp_dirs = [];

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wpdb']->queries = [];
        $GLOBALS['_cooked_test_deleted_posts'] = [];
        $GLOBALS['_cooked_test_deleted_metadata'] = [];
        $GLOBALS['_cooked_test_get_posts'] = [];
        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', 'cooked/cooked.php' );
        }
    }

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_upload_dir'], $GLOBALS['_cooked_test_delete_post_throws'], $GLOBALS['_cooked_test_is_multisite'], $GLOBALS['_cooked_test_sites'], $GLOBALS['_cooked_test_get_sites_args'], $GLOBALS['_cooked_test_blog_id'], $GLOBALS['_cooked_test_blog_options'], $GLOBALS['_cooked_test_blog_stack'] );
        foreach ( $this->temp_dirs as $dir ) {
            $this->remove_dir( $dir );
        }
        parent::tearDown();
    }

    public function test_advanced_settings_include_delete_cooked_data_option() {
        $tabs    = Cooked_Settings::tabs_fields();
        $options = $tabs['recipe_settings']['fields']['advanced']['options'];

        $this->assertArrayHasKey( 'delete_cooked_data_on_uninstall', $options );
        $this->assertStringContainsString( 'Delete Cooked Data on Uninstall', $options['delete_cooked_data_on_uninstall'] );
    }

    public function test_uninstall_keeps_data_unless_asked() {
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'advanced' => [ 'disable_public_recipes' ],
        ];
        $GLOBALS['_cooked_test_options']['cooked_pro_license_status'] = 'valid';
        $GLOBALS['_cooked_test_get_posts'] = [ 42 ];
        $this->use_temp_upload();
        $upload = $GLOBALS['_cooked_test_upload_dir']['basedir'];
        mkdir( $upload . '/cooked/images', 0777, true );
        file_put_contents( $upload . '/cooked/images/photo.jpg', 'img' );

        include COOKED_DIR . 'uninstall.php';

        $this->assertArrayHasKey( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $this->assertSame( 'valid', $GLOBALS['_cooked_test_options']['cooked_pro_license_status'] );
        $this->assertSame( [], $GLOBALS['_cooked_test_deleted_posts'] );
        $this->assertSame( [], $GLOBALS['_cooked_test_deleted_metadata'] );
        $this->assertFileExists( $upload . '/cooked/images/photo.jpg' );
        $this->assertGreaterThan( 0, $GLOBALS['_cooked_test_flush_rewrite_count'] );
    }

    public function test_uninstall_deletes_cooked_data_when_asked() {
        $GLOBALS['_cooked_test_options']['blogname'] = 'Mimis';
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'advanced' => [ 'delete_cooked_data_on_uninstall' ],
        ];
        $GLOBALS['_cooked_test_options']['cooked_pro_license_status'] = 'valid';
        $GLOBALS['_cooked_test_options']['cooked_pro_diet_terms_version'] = 'abc';
        $GLOBALS['_cooked_test_options']['cooked_site_template'] = 'holiday';
        $GLOBALS['_cooked_test_options']['cooked_units_dropdown'] = '1';
        $GLOBALS['_cooked_test_options']['cooked_template_switch'] = [ 'to' => 'holiday' ];
        $GLOBALS['_cooked_test_options']['cooked_modern_notice'] = 'hidden';
        $GLOBALS['_cooked_test_get_posts'] = [ 42, 43 ];
        $this->use_temp_upload();
        $upload = $GLOBALS['_cooked_test_upload_dir']['basedir'];
        mkdir( $upload . '/cooked/images/recipes', 0777, true );
        file_put_contents( $upload . '/cooked/images/recipes/photo.jpg', 'img' );

        include COOKED_DIR . 'uninstall.php';

        $this->assertArrayNotHasKey( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $this->assertArrayNotHasKey( 'cooked_pro_license_status', $GLOBALS['_cooked_test_options'] );
        $this->assertArrayNotHasKey( 'cooked_pro_diet_terms_version', $GLOBALS['_cooked_test_options'] );
        $this->assertArrayNotHasKey( 'cooked_site_template', $GLOBALS['_cooked_test_options'] );
        $this->assertArrayNotHasKey( 'cooked_units_dropdown', $GLOBALS['_cooked_test_options'] );
        $this->assertArrayNotHasKey( 'cooked_template_switch', $GLOBALS['_cooked_test_options'] );
        $this->assertArrayNotHasKey( 'cooked_modern_notice', $GLOBALS['_cooked_test_options'] );
        $this->assertContains( \Cooked\Recipe\Templates::POST_TYPE, $GLOBALS['_cooked_test_get_posts_args']['post_type'] );
        $this->assertSame( [ 'any', 'trash', 'auto-draft' ], $GLOBALS['_cooked_test_get_posts_args']['post_status'] );
        $this->assertSame( 'Mimis', $GLOBALS['_cooked_test_options']['blogname'] );
        $this->assertSame( [ 42, 43 ], $GLOBALS['_cooked_test_deleted_posts'] );
        $this->assertFileDoesNotExist( $upload . '/cooked/images/recipes/photo.jpg' );
        $this->assertDirectoryDoesNotExist( $upload . '/cooked' );

        $sql = implode( "\n", $GLOBALS['wpdb']->queries );
        $this->assertStringContainsString( "'cp_recipe_category'", $sql );
        $this->assertStringContainsString( "'cp_recipe_cuisine'", $sql );
        $this->assertStringContainsString( "'cp_recipe_cooking_method'", $sql );
        $this->assertStringContainsString( "'cp_recipe_diet'", $sql );
        $this->assertStringContainsString( "'cp_recipe_tags'", $sql );

        $deleted = $GLOBALS['_cooked_test_deleted_metadata'][0];
        $this->assertSame( 'user', $deleted['meta_type'] );
        $this->assertSame( 'cooked_user_meta', $deleted['meta_key'] );
        $this->assertTrue( $deleted['delete_all'] );
    }

    /**
     * @dataProvider usage_data_choices
     */
    public function test_usage_data_never_outlives_the_plugin( $advanced ) {
        update_option( 'cooked_settings', [ 'advanced' => $advanced, 'usage_data' => [ 'enabled' ], 'carb_format' => 'net' ] );
        update_option( 'cooked_telemetry', [ 'id' => 'uuid', 'last_sent' => 1 ] );
        update_option( 'cooked_telemetry_prompt', 'answered' );
        update_option( 'cooked_setup_wizard', [ 'status' => 'completed', 'steps' => [] ] );
        wp_schedule_event( time(), 'weekly', 'cooked_send_telemetry' );
        $this->use_temp_upload();

        include COOKED_DIR . 'uninstall.php';

        $this->assertFalse( get_option( 'cooked_telemetry' ) );
        $this->assertFalse( get_option( 'cooked_telemetry_prompt' ) );
        $this->assertFalse( wp_next_scheduled( 'cooked_send_telemetry' ) );
        $this->assertFalse( \Cooked\System\Telemetry::has_consent() );
        $this->assertSame( [] === $advanced, false !== get_option( 'cooked_setup_wizard' ) );
        if ( [] === $advanced ) {
            $this->assertSame( 'net', get_option( 'cooked_settings' )['carb_format'] );
        }
    }

    public static function usage_data_choices() {
        return [
            'data kept'    => [ [] ],
            'data deleted' => [ [ 'delete_cooked_data_on_uninstall' ] ],
        ];
    }

    /**
     * @dataProvider pro_choices
     */
    public function test_pro_user_data_goes_with_the_settings_only_when_asked( $advanced, $blog_id, $deleted_meta_keys ) {
        $GLOBALS['_cooked_test_blog_id'] = $blog_id;
        $GLOBALS['_cooked_test_options']['cooked_settings']                   = [ 'advanced' => $advanced ];
        $GLOBALS['_cooked_test_options']['cooked_pro_status_migration_tries'] = [ 42 => 1 ];
        $this->use_temp_upload();

        include COOKED_DIR . 'uninstall.php';

        $keys = array_column( $GLOBALS['_cooked_test_deleted_metadata'], 'meta_key' );
        $this->assertSame( $deleted_meta_keys, array_values( preg_grep( '/_cooked_pro_/', $keys ) ) );
        $this->assertSame( ! in_array( 'delete_cooked_data_on_uninstall', $advanced, true ), isset( $GLOBALS['_cooked_test_options']['cooked_pro_status_migration_tries'] ) );
    }

    public static function pro_choices() {
        $both = [ 'delete_cooked_data_on_uninstall', 'delete_data_on_uninstall' ];

        return [
            'both plugins'      => [ $both, 1, [ 'wp__cooked_pro_shopping_list', 'wp__cooked_pro_aisle_overrides', 'wp__cooked_pro_meal_plan' ] ],
            'both on a subsite' => [ $both, 2, [ 'wp_2__cooked_pro_shopping_list', 'wp_2__cooked_pro_aisle_overrides', 'wp_2__cooked_pro_meal_plan' ] ],
            'only Cooked'       => [ [ 'delete_cooked_data_on_uninstall' ], 1, [] ],
            'only Pro'          => [ [ 'delete_data_on_uninstall' ], 1, [] ],
        ];
    }

    public function test_an_interrupted_uninstall_can_run_again() {
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'advanced' => [ 'delete_cooked_data_on_uninstall' ],
        ];
        $GLOBALS['_cooked_test_get_posts']           = [ 42 ];
        $GLOBALS['_cooked_test_delete_post_throws'] = true;
        $this->use_temp_upload();

        try {
            include COOKED_DIR . 'uninstall.php';
            $this->fail( 'The uninstall was not interrupted.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'Interrupted', $e->getMessage() );
        }

        $GLOBALS['_cooked_test_delete_post_throws'] = false;
        include COOKED_DIR . 'uninstall.php';

        $this->assertSame( [ 42 ], $GLOBALS['_cooked_test_deleted_posts'] );
        $this->assertArrayNotHasKey( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
    }

    /**
     * @dataProvider network_choices
     */
    public function test_each_site_of_a_network_decides_about_its_own_data( $sites, $deleted_meta_keys ) {
        $GLOBALS['_cooked_test_is_multisite'] = true;
        $GLOBALS['_cooked_test_sites']        = array_keys( $sites );
        $this->use_temp_upload();

        foreach ( $sites as $site_id => $choice ) {
            switch_to_blog( $site_id );
            update_option( 'rewrite_rules', [ 'a' => 'b' ] );
            if ( 'unused' !== $choice ) {
                update_option( 'cooked_settings_version', 'keep, not updated' === $choice ? '1.18.1' : '2.0.0' );
                update_option( 'cooked_settings', [ 'advanced' => 'delete' === $choice ? [ 'delete_cooked_data_on_uninstall' ] : [] ] );
            }
            restore_current_blog();
        }

        include COOKED_DIR . 'uninstall.php';

        $this->assertSame( 1, get_current_blog_id() );
        $this->assertSame( 0, $GLOBALS['_cooked_test_get_sites_args']['number'] );
        $this->assertSame( $deleted_meta_keys, array_column( $GLOBALS['_cooked_test_deleted_metadata'], 'meta_key' ) );
        foreach ( $sites as $site_id => $choice ) {
            switch_to_blog( $site_id );
            $kept = 0 === strpos( $choice, 'keep' );
            $this->assertSame( $kept, false !== get_option( 'cooked_settings' ) );
            $this->assertSame( $kept, false !== get_option( 'cooked_settings_version' ) );
            if ( 1 !== $site_id ) {
                $this->assertFalse( get_option( 'rewrite_rules' ) );
            }
            restore_current_blog();
        }
    }

    public static function network_choices() {
        $dark_mode = [ 'cooked_admin_dark_mode', 'cooked_editor_dark_mode' ];

        return [
            'one site keeps its data'     => [ [ 1 => 'keep', 2 => 'delete', 3 => 'delete' ], [ 'wp_3_cooked_user_meta', 'wp_2_cooked_user_meta' ] ],
            'only the first site deletes'   => [ [ 1 => 'delete', 2 => 'keep' ], [ 'cooked_user_meta' ] ],
            'every site deletes'          => [ [ 1 => 'delete', 2 => 'delete' ], array_merge( [ 'wp_2_cooked_user_meta', 'cooked_user_meta' ], $dark_mode ) ],
            'a kept site was not updated' => [ [ 1 => 'delete', 2 => 'keep, not updated', 3 => 'delete' ], [ 'wp_3_cooked_user_meta' ] ],
            'a site never used Cooked'    => [ [ 1 => 'unused', 2 => 'delete' ], array_merge( [ 'wp_2_cooked_user_meta' ], $dark_mode ) ],
            'no site deletes'             => [ [ 1 => 'keep', 2 => 'keep' ], [] ],
        ];
    }

    private function use_temp_upload() {
        $dir = sys_get_temp_dir() . '/cooked-uninstall-' . uniqid( '', true );
        mkdir( $dir, 0777, true );
        $this->temp_dirs[] = $dir;
        $GLOBALS['_cooked_test_upload_dir'] = [
            'basedir' => $dir,
            'baseurl' => 'http://example.com/uploads',
            'error'   => false,
        ];
    }

    private function remove_dir( $dir ) {
        if ( ! is_dir( $dir ) ) {
            return;
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ( $files as $file ) {
            if ( $file->isDir() ) {
                rmdir( $file->getRealPath() );
            } else {
                unlink( $file->getRealPath() );
            }
        }
        rmdir( $dir );
    }
}
