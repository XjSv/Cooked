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
}
