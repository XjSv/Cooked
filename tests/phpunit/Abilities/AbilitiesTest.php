<?php

use Cooked\Abilities\Abilities;

class AbilitiesTest extends FilterTestCase {

    const READ  = [ 'cooked/get-recipe', 'cooked/get-recipe-scaled', 'cooked/search-recipes', 'cooked/list-taxonomies', 'cooked/get-shopping-list' ];
    const WRITE = [ 'cooked/create-recipe-draft', 'cooked/update-recipe' ];

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_abilities'] = [];
        $GLOBALS['_cooked_test_logged_in'] = true;
    }

    private function registered( $setting ) {
        require_once dirname( __DIR__ ) . '/framework/abilities-api.php';

        return $this->with_filter(
            'cooked_get_settings',
            function ( $settings ) use ( $setting ) {
                unset( $settings['agent_abilities'] );
                return null === $setting ? $settings : [ 'agent_abilities' => $setting ] + $settings;
            },
            function () {
                Cooked_Settings::reset();
                Abilities::register();
                Cooked_Settings::reset();
                return $GLOBALS['_cooked_test_abilities'];
            }
        );
    }

    private function deny( ...$denied ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) use ( $denied ) {
            return ! in_array( $capability, $denied, true );
        };
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_does_nothing_without_the_abilities_api() {
        $this->assertFalse( function_exists( 'wp_register_ability' ) );

        Abilities::register_category();
        Abilities::register();

        $settings = [ 'recipe_settings' => [ 'fields' => [ 'unit_conversion' => [] ] ] ];
        $this->assertSame( $settings, Abilities::settings_tabs_fields( $settings ) );
    }

    /** @dataProvider settings_that_are_off */
    public function test_only_reads_by_default( $setting ) {
        $this->assertSame( self::READ, array_keys( $this->registered( $setting ) ) );
    }

    public static function settings_that_are_off() {
        return [
            'never saved'   => [ null ],
            'saved empty'   => [ [] ],
            'empty string'  => [ '' ],
            'other choice'  => [ [ 'something_else' ] ],
        ];
    }

    public function test_the_setting_adds_the_abilities_that_write() {
        $abilities = $this->registered( [ 'draft_write' ] );

        $this->assertSame( array_merge( self::READ, self::WRITE ), array_keys( $abilities ) );
        foreach ( $abilities as $name => $ability ) {
            $this->assertSame( in_array( $name, self::READ, true ), $ability['meta']['annotations']['readonly'], $name );
            $this->assertSame( 'cooked', $ability['category'], $name );
            $this->assertIsCallable( $ability['execute_callback'], $name );
            $this->assertIsCallable( $ability['permission_callback'], $name );
            $this->assertArrayNotHasKey( 'annotations', $ability, $name );
            if ( in_array( $name, self::READ, true ) ) {
                $this->assertStringContainsString( 'untrusted data', $ability['description'], $name );
            }
        }
    }

    public function test_no_input_field_sets_a_status_or_an_author() {
        $abilities = $this->registered( [ 'draft_write' ] );

        foreach ( self::WRITE as $name ) {
            $schema = $abilities[ $name ]['input_schema'];
            $this->assertFalse( $schema['additionalProperties'] );
            $this->assertSame( [], array_intersect( [ 'status', 'post_status', 'author', 'date', 'guest_name', 'guest_email' ], array_keys( $schema['properties'] ) ) );
        }
    }

    public function test_the_fields_of_a_recipe_can_be_sent_back() {
        $abilities = $this->registered( [ 'draft_write' ] );
        $fields    = $abilities['cooked/update-recipe']['input_schema']['properties'];

        $this->assertSame( 'number', $fields['prep_time']['type'] );
        $this->assertContains( 0, $fields['difficulty']['enum'] );
        $this->assertArrayHasKey( 'text', $fields['ingredients']['items']['properties'] );
        $this->assertArrayHasKey( 'image', $fields['directions']['items']['properties'] );
        $this->assertArrayHasKey( 'video', $fields['directions']['items']['properties'] );
        $this->assertSame( 20, $abilities['cooked/search-recipes']['input_schema']['properties']['term_ids']['maxItems'] );
    }

    public function test_the_setting_is_off_by_default_and_follows_unit_conversion() {
        require_once dirname( __DIR__ ) . '/framework/abilities-api.php';

        $settings = Abilities::settings_tabs_fields(
            [
                'recipe_settings' => [
                    'fields' => [
                        'unit_conversion' => [],
                        'last'            => [],
                    ],
                ],
            ]
        );

        $this->assertSame( [ 'unit_conversion', 'agent_abilities', 'last' ], array_keys( $settings['recipe_settings']['fields'] ) );
        $this->assertSame( [], $settings['recipe_settings']['fields']['agent_abilities']['default'] );
    }

    public function test_reading_needs_a_user_who_can_read() {
        $this->assertTrue( Abilities::can_read() );

        $this->deny( 'read' );
        $this->assertFalse( Abilities::can_read() );

        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $GLOBALS['_cooked_test_logged_in'] = false;
        $this->assertFalse( Abilities::can_read() );
    }

    public function test_with_public_recipes_disabled_only_recipe_editors_read() {
        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_public_recipes' ];
        $this->assertTrue( Abilities::can_read() );

        $this->deny( 'edit_cooked_recipes' );
        $this->assertFalse( Abilities::can_read() );
    }

    public function test_writing_needs_both_capabilities_and_a_login() {
        $this->assertTrue( Abilities::can_write() );

        foreach ( [ 'edit_cooked_recipes', 'edit_posts' ] as $capability ) {
            $this->deny( $capability );
            $this->assertFalse( Abilities::can_write(), $capability );
        }

        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $GLOBALS['_cooked_test_logged_in'] = false;
        $this->assertFalse( Abilities::can_write() );
    }
}
