<?php

use PHPUnit\Framework\TestCase;

class RolesTest extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_roles'], $GLOBALS['_cooked_test_filters']['cooked_recipe_editor_caps'] );
        parent::tearDown();
    }

    /**
     * An existing Recipe Editor role with the given capabilities.
     */
    private function existing_role( array $capabilities ) {
        $role = new class( $capabilities ) {
            public $capabilities;

            public function __construct( $capabilities ) {
                $this->capabilities = $capabilities;
            }

            public function has_cap( $cap ) {
                return ! empty( $this->capabilities[ $cap ] );
            }

            public function add_cap( $cap, $grant = true ) {
                $this->capabilities[ $cap ] = $grant;
            }

            public function remove_cap( $cap ) {
                unset( $this->capabilities[ $cap ] );
            }
        };

        $GLOBALS['_cooked_test_roles']['cooked_recipe_editor'] = $role;
        return $role;
    }

    private function filter_unfiltered_html( $grant ) {
        add_filter(
            'cooked_recipe_editor_caps',
            function ( $caps ) use ( $grant ) {
                $caps['unfiltered_html'] = $grant;
                return $caps;
            }
        );
    }

    public function test_filter_grants_unfiltered_html_to_an_existing_role() {
        $role = $this->existing_role( [ 'upload_files' => true ] );
        $this->filter_unfiltered_html( true );

        Cooked_Roles::add_roles();

        $this->assertSame( [ 'upload_files' => true, 'unfiltered_html' => true ], $role->capabilities );
    }

    public function test_filter_keeps_unfiltered_html_on_an_existing_role() {
        $role = $this->existing_role( [ 'unfiltered_html' => true ] );
        $this->filter_unfiltered_html( true );

        Cooked_Roles::add_roles();

        $this->assertSame( [ 'unfiltered_html' => true ], $role->capabilities );
    }

    public function test_unfiltered_html_is_removed_without_the_filter() {
        $role = $this->existing_role( [ 'upload_files' => true, 'unfiltered_html' => true ] );

        Cooked_Roles::add_roles();

        $this->assertSame( [ 'upload_files' => true ], $role->capabilities );
    }

    public function test_filter_returning_false_removes_unfiltered_html() {
        $role = $this->existing_role( [ 'unfiltered_html' => true ] );
        $this->filter_unfiltered_html( false );

        Cooked_Roles::add_roles();

        $this->assertSame( [], $role->capabilities );
    }
}
