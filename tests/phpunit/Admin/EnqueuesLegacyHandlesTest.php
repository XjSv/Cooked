<?php

use PHPUnit\Framework\TestCase;

class EnqueuesLegacyHandlesTest extends TestCase {

    public function test_every_dependency_of_a_legacy_handle_is_registered() {
        $GLOBALS['_cooked_test_registered_styles']  = [];
        $GLOBALS['_cooked_test_registered_scripts'] = [];

        ( new Cooked_Admin_Enqueues() )->register_legacy_handles();

        foreach ( [ '_cooked_test_registered_styles', '_cooked_test_registered_scripts' ] as $list ) {
            $this->assertNotEmpty( $GLOBALS[ $list ] );
            foreach ( $GLOBALS[ $list ] as $handle => $asset ) {
                foreach ( $asset['deps'] as $dependency ) {
                    $this->assertArrayHasKey( $dependency, $GLOBALS[ $list ], "{$handle} needs {$dependency}." );
                }
            }
        }
    }

    public function test_admin_script_stays_off_other_plugins_screens() {
        $GLOBALS['_cooked_test_localized'] = [];

        foreach ( [ 'toplevel_page_cooked_settings_extra', 'recipes_page_cooked_products', 'plugins.php' ] as $hook ) {
            ( new Cooked_Admin_Enqueues() )->admin_enqueues( $hook );
        }

        $this->assertSame( [], $GLOBALS['_cooked_test_localized'] );
    }
}
