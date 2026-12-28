<?php

use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase {

    public function test_sanitize_settings_cleans_each_field_type() {
        $clean = Cooked_Settings::sanitize_settings(
            [
                'main_color'              => 'red;}</style><script>',
                'recipe_permalink'        => 'My Recipes//Second Part',
                'carb_format'             => 'not-an-option',
                'author_name_format'      => 'first_only',
                'advanced'                => [ 'disable_meta_tags', 'not_an_option' ],
            ]
        );

        $this->assertSame( '#16a780', $clean['main_color'] ); // invalid colour -> default
        $this->assertSame( 'my-recipes/second-part', $clean['recipe_permalink'] ); // empty parts dropped
        $this->assertNotSame( 'not-an-option', $clean['carb_format'] );
        $this->assertSame( 'first_only', $clean['author_name_format'] );
        $this->assertSame( [ 'disable_meta_tags' ], $clean['advanced'] );
    }

    public function test_checkbox_settings_stored_as_text_use_the_default() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'advanced'          => '',
            'unit_conversion'   => '',
            'recipe_taxonomies' => [],
        ];

        try {
            $settings = Cooked_Settings::build_settings();

            $this->assertSame( [], $settings['advanced'] );
            $this->assertSame( [ 'keep_spoons', 'round_converted', 'density_cups' ], $settings['unit_conversion'] );
            $this->assertSame( [], $settings['recipe_taxonomies'], 'A saved empty list stays empty.' );
        } finally {
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
        }
    }

    public function test_an_empty_stored_permalink_uses_the_default() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $filters      = $GLOBALS['_cooked_test_filters'] ?? [];
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'recipe_permalink'          => 'food/recipes',
            'recipe_author_permalink'   => '',
            'recipe_category_permalink' => '',
            'recipe_cuisine_permalink'  => '',
        ];

        add_filter(
            'cooked_settings_tabs_fields',
            static function ( $tabs ) {
                $tabs['permalinks']['fields']['recipe_cuisine_permalink'] = [
                    'title'   => 'Recipe Cuisine Permalink',
                    'type'    => 'permalink_field',
                    'default' => 'cuisine',
                ];
                return $tabs;
            }
        );

        try {
            $settings = Cooked_Settings::build_settings();

            $this->assertSame( 'food/recipes', $settings['recipe_permalink'] );
            $this->assertSame( 'recipe-author', $settings['recipe_author_permalink'] );
            $this->assertSame( 'recipe-category', $settings['recipe_category_permalink'] );
            $this->assertSame( 'cuisine', $settings['recipe_cuisine_permalink'] );
        } finally {
            $GLOBALS['_cooked_test_filters'] = $filters;
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
        }
    }

    public function test_sanitize_settings_preserves_saved_pro_taxonomies_when_unavailable() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $taxonomies   = [
            'cp_recipe_category',
            'cp_recipe_cuisine',
            'cp_recipe_cooking_method',
            'cp_recipe_diet',
            'cp_recipe_tags',
        ];
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'recipe_taxonomies' => $taxonomies ];

        try {
            $clean = Cooked_Settings::sanitize_settings(
                [
                    'recipe_taxonomies' => [
                        'cp_recipe_category',
                        'not_a_recipe_taxonomy',
                    ],
                ]
            );

            $this->assertSame( $taxonomies, $clean['recipe_taxonomies'] );
        } finally {
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
        }
    }

    public function test_sanitize_settings_does_not_accept_unstored_pro_taxonomies_when_unavailable() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'recipe_taxonomies' => [ 'cp_recipe_category' ] ];

        try {
            $clean = Cooked_Settings::sanitize_settings(
                [
                    'recipe_taxonomies' => [
                        'cp_recipe_category',
                        'cp_recipe_cuisine',
                        'not_a_recipe_taxonomy',
                    ],
                ]
            );

            $this->assertSame( [ 'cp_recipe_category' ], $clean['recipe_taxonomies'] );
        } finally {
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
        }
    }

    public function test_sanitize_settings_removes_available_pro_taxonomies_when_unticked() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $add_cuisine  = function ( $options ) {
            $options['cp_recipe_cuisine'] = 'Cuisines';
            return $options;
        };
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'recipe_taxonomies' => [ 'cp_recipe_category', 'cp_recipe_cuisine' ],
        ];
        add_filter( 'cooked_taxonomy_options', $add_cuisine );

        try {
            $clean = Cooked_Settings::sanitize_settings(
                [
                    'recipe_taxonomies' => [ 'cp_recipe_category' ],
                ]
            );

            $this->assertSame( [ 'cp_recipe_category' ], $clean['recipe_taxonomies'] );
        } finally {
            remove_filter( 'cooked_taxonomy_options', $add_cuisine );
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
        }
    }

    public function test_sanitize_settings_preserves_pro_settings_when_their_fields_are_unavailable() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $had_option_page = array_key_exists( 'option_page', $_POST );
        $previous_option_page = $_POST['option_page'] ?? null;
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'pagination_style'                 => 'modern',
            'recaptcha_site_key'               => 'stored-site-key',
            'browse_default_cp_recipe_cuisine' => 'greek',
            'recipe_info_display_options'      => [ 'author', 'rating', 'favorite' ],
        ];
        $_POST['option_page'] = 'cooked_settings_group';

        try {
            $clean = Cooked_Settings::sanitize_settings(
                [
                    'recipe_info_display_options' => [ 'author', 'not_a_recipe_toggle' ],
                    'unregistered_setting'        => 'untrusted-input',
                ]
            );

            $this->assertSame( 'modern', $clean['pagination_style'] );
            $this->assertSame( 'stored-site-key', $clean['recaptcha_site_key'] );
            $this->assertSame( 'greek', $clean['browse_default_cp_recipe_cuisine'] );
            $this->assertSame( [ 'author', 'rating', 'favorite' ], $clean['recipe_info_display_options'] );
            $this->assertArrayNotHasKey( 'unregistered_setting', $clean );
        } finally {
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
            if ( $had_option_page ) {
                $_POST['option_page'] = $previous_option_page;
            } else {
                unset( $_POST['option_page'] );
            }
        }
    }

    /**
     * Sanitizes settings as a save of the Settings form, with the given settings stored.
     */
    private function save_form( $stored, $submitted ) {
        $previous_options = $GLOBALS['_cooked_test_options'];
        $previous_post    = $_POST;

        $GLOBALS['_cooked_test_options']['cooked_settings'] = $stored;
        $GLOBALS['_cooked_test_settings_errors']            = [];
        $_POST['option_page']                               = 'cooked_settings_group';

        try {
            return Cooked_Settings::sanitize_settings( $submitted );
        } finally {
            $GLOBALS['_cooked_test_options'] = $previous_options;
            $_POST                           = $previous_post;
        }
    }

    public function test_browse_defaults_share_one_group() {
        $add_field = static function ( $tabs ) {
            $tabs['recipe_settings']['fields']['browse_default_cp_recipe_cuisine'] = [ 'title' => 'Default Cuisine', 'type' => 'select' ];
            return $tabs;
        };
        add_filter( 'cooked_settings_tabs_fields', $add_field );

        try {
            $tab = Cooked_Settings::tabs_fields()['recipe_settings'];
        } finally {
            remove_filter( 'cooked_settings_tabs_fields', $add_field );
        }

        $grouped = array_column( $tab['fields'], 'group' );

        $this->assertArrayHasKey( 'browse_defaults', $tab['groups'] );
        $this->assertCount( 3, $grouped );
        $this->assertSame( 'browse_defaults', $tab['fields']['browse_default_cp_recipe_cuisine']['group'] );
        $this->assertSame( 'browse_defaults', $tab['fields']['browse_default_sort']['group'] );
        $this->assertArrayNotHasKey( 'group', $tab['fields']['section_heading_default_html_tag'] );
    }

    private function render_select( $stored, $options ) {
        global $_cooked_settings;
        $previous         = $_cooked_settings;
        $_cooked_settings = [ 'browse_default_sort' => $stored ];

        ob_start();
        Cooked_Settings::field_select( 'browse_default_sort', $options );
        $html = ob_get_clean();

        $_cooked_settings = $previous;
        return $html;
    }

    public function test_saving_keeps_a_stored_select_choice_missing_from_the_options() {
        $clean = $this->save_form( [ 'browse_default_sort' => 'rating_desc' ], [ 'browse_default_sort' => 'rating_desc' ] );

        $this->assertSame( 'rating_desc', $clean['browse_default_sort'] );
        $this->assertSame( [], Cooked_Settings::rejected_fields() );
    }

    public function test_saving_can_replace_a_stored_choice_missing_from_the_options() {
        $clean = $this->save_form( [ 'browse_default_sort' => 'rating_desc' ], [ 'browse_default_sort' => 'title_asc' ] );

        $this->assertSame( 'title_asc', $clean['browse_default_sort'] );
    }

    public function test_saving_still_rejects_an_unknown_choice_that_is_not_stored() {
        $clean = $this->save_form( [ 'browse_default_sort' => 'rating_desc' ], [ 'browse_default_sort' => 'made_up' ] );

        $this->assertSame( 'date_desc', $clean['browse_default_sort'] );
        $GLOBALS['_cooked_test_settings_errors'] = [];
    }

    public function test_saving_keeps_stored_choices_the_browser_did_not_submit() {
        $add_fields = function ( $tabs ) {
            $tabs['engagement']['fields'] = [
                'cooked_registration' => [
                    'type'      => 'select',
                    'read_only' => true,
                    'default'   => 'enabled',
                    'options'   => [ 'enabled' => 'Enabled', 'disabled' => 'Disabled' ],
                ],
                'sharing_style'       => [
                    'type'    => 'radio',
                    'default' => 'a',
                    'options' => [ 'a' => 'A' ],
                ],
            ];
            return $tabs;
        };
        add_filter( 'cooked_settings_tabs_fields', $add_fields );

        try {
            $clean = $this->save_form( [ 'cooked_registration' => 'disabled', 'sharing_style' => 'custom' ], [] );
        } finally {
            remove_filter( 'cooked_settings_tabs_fields', $add_fields );
        }

        $this->assertSame( 'disabled', $clean['cooked_registration'] );
        $this->assertSame( 'custom', $clean['sharing_style'] );
    }

    public function test_saving_replaces_a_stored_list_with_the_default_when_a_choice_is_not_submitted() {
        $clean = $this->save_form( [ 'browse_default_sort' => [ 'title_asc' ], 'carb_format' => [] ], [] );

        $this->assertSame( 'date_desc', $clean['browse_default_sort'] );
        $this->assertSame( 'total', $clean['carb_format'] );
    }

    public function test_saving_cleans_a_stored_choice_that_is_not_submitted() {
        $clean = $this->save_form( [ 'browse_default_sort' => '<b>custom</b>' ], [] );

        $this->assertSame( 'custom', $clean['browse_default_sort'] );
    }

    public function test_saving_keeps_a_legacy_dark_mode_list_that_is_not_submitted() {
        $this->assertSame( 'enabled', $this->save_form( [ 'dark_mode' => [ 'enabled' ] ], [] )['dark_mode'] );
    }

    public function test_select_lists_a_saved_choice_missing_from_the_options() {
        $html = $this->render_select( 'rating"desc', [ 'date_desc' => 'Newest First' ] );

        $this->assertStringContainsString( '<option value="rating&quot;desc" selected>rating&quot;desc (not available)</option>', $html );
        $this->assertSame( 1, substr_count( $html, ' selected' ) );
    }

    public function test_select_adds_no_option_for_a_listed_or_empty_choice() {
        $options = [ 'date_desc' => 'Newest First' ];

        foreach ( [ 'date_desc', '', 0, '0', false, null ] as $stored ) {
            $this->assertSame( 1, substr_count( $this->render_select( $stored, $options ), '<option' ) );
        }
    }

    public function test_sanitize_settings_keeps_default_content_from_direct_updates() {
        $had_previous = array_key_exists( 'cooked_settings', $GLOBALS['_cooked_test_options'] );
        $previous     = $GLOBALS['_cooked_test_options']['cooked_settings'] ?? null;
        $had_option_page = array_key_exists( 'option_page', $_POST );
        $previous_option_page = $_POST['option_page'] ?? null;
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'default_content' => 'Old template' ];
        unset( $_POST['option_page'] );

        try {
            $clean = Cooked_Settings::sanitize_settings( [ 'default_content' => 'New template' ] );

            $this->assertSame( 'New template', $clean['default_content'] );
        } finally {
            if ( $had_previous ) {
                $GLOBALS['_cooked_test_options']['cooked_settings'] = $previous;
            } else {
                unset( $GLOBALS['_cooked_test_options']['cooked_settings'] );
            }
            if ( $had_option_page ) {
                $_POST['option_page'] = $previous_option_page;
            } else {
                unset( $_POST['option_page'] );
            }
        }
    }

    public function test_tabs_fields_returns_array() {
        $tabs = Cooked_Settings::tabs_fields();
        $this->assertIsArray($tabs);
    }

    public function test_tabs_fields_has_recipe_settings_tab() {
        $tabs = Cooked_Settings::tabs_fields();
        $this->assertArrayHasKey('recipe_settings', $tabs);
    }

    public function test_tabs_fields_recipe_settings_has_fields() {
        $tabs = Cooked_Settings::tabs_fields();
        $this->assertArrayHasKey('fields', $tabs['recipe_settings']);
        $this->assertIsArray($tabs['recipe_settings']['fields']);
    }

    public function test_tabs_fields_recipe_settings_has_key_fields() {
        $tabs = Cooked_Settings::tabs_fields();
        $fields = $tabs['recipe_settings']['fields'];
        $this->assertArrayHasKey('browse_page', $fields);
        $this->assertArrayHasKey('recipes_per_page', $fields);
        $this->assertArrayHasKey('carb_format', $fields);
        $this->assertArrayHasKey('author_name_format', $fields);
    }

    public function test_tabs_fields_has_design_tab() {
        $tabs = Cooked_Settings::tabs_fields();
        $this->assertArrayHasKey('design', $tabs);
        $this->assertArrayHasKey('main_color', $tabs['design']['fields']);
    }

    public function test_tabs_fields_design_has_default_recipe_image() {
        $tabs = Cooked_Settings::tabs_fields();
        $field = $tabs['design']['fields']['default_recipe_image'];

        $this->assertSame('image_field', $field['type']);
        $this->assertSame(0, $field['default']);
    }

    public function test_tabs_fields_has_permalinks_tab() {
        $tabs = Cooked_Settings::tabs_fields();
        $this->assertArrayHasKey('permalinks', $tabs);
        $this->assertArrayHasKey('recipe_permalink', $tabs['permalinks']['fields']);
    }

    public function test_tabs_fields_default_values() {
        $tabs = Cooked_Settings::tabs_fields();
        $fields = $tabs['recipe_settings']['fields'];

        $this->assertSame(0, $fields['browse_page']['default']);
        $this->assertSame(9, $fields['recipes_per_page']['default']);
        $this->assertSame('total', $fields['carb_format']['default']);
        $this->assertSame('full', $fields['author_name_format']['default']);
    }

    public function test_unit_conversion_defaults_on() {
        $tabs = Cooked_Settings::tabs_fields();
        $field = $tabs['recipe_settings']['fields']['unit_conversion'];

        $this->assertSame('checkboxes', $field['type']);
        $this->assertSame(
            [ 'keep_spoons', 'round_converted', 'density_cups' ],
            $field['default']
        );
        $this->assertArrayHasKey('keep_spoons', $field['options']);
        $this->assertArrayHasKey('round_converted', $field['options']);
        $this->assertArrayHasKey('density_cups', $field['options']);
    }

    public function test_get_returns_array() {
        $settings = Cooked_Settings::get();
        $this->assertIsArray($settings);
    }

    public function test_admin_and_editor_dark_modes_are_separate_per_user_selects() {
        $tabs = Cooked_Settings::tabs_fields();

        foreach (['admin_dark_mode' => 'cooked_admin_dark_mode', 'editor_dark_mode' => 'cooked_editor_dark_mode'] as $name => $meta_key) {
            $field = $tabs['design']['fields'][$name];
            $this->assertSame('user_dark_mode', $field['type']);
            $this->assertSame($meta_key, $field['meta_key']);
            $this->assertSame(['off', 'enabled', 'auto'], array_keys($field['options']));
        }
    }

    public function test_dark_mode_options_include_auto() {
        $tabs = Cooked_Settings::tabs_fields();
        $field = $tabs['design']['fields']['dark_mode'];
        $options = $field['options'];

        $this->assertSame('select', $field['type']);
        $this->assertSame('off', $field['default']);
        $this->assertArrayHasKey('off', $options);
        $this->assertArrayHasKey('enabled', $options);
        $this->assertArrayHasKey('auto', $options);
    }

    public function test_normalize_dark_mode_accepts_legacy_arrays() {
        $this->assertSame('off', Cooked_Settings::normalize_dark_mode([]));
        $this->assertSame('enabled', Cooked_Settings::normalize_dark_mode(['enabled']));
        $this->assertSame('auto', Cooked_Settings::normalize_dark_mode(['auto']));
        $this->assertSame('auto', Cooked_Settings::normalize_dark_mode(['enabled', 'auto']));
    }

    public function test_is_rejected_value_by_field_type() {
        $number = [ 'type' => 'number_field' ];
        $color  = [ 'type' => 'color_field' ];
        $select = [ 'type' => 'select', 'options' => [ 'a' => 'A', 'b' => 'B' ] ];

        $this->assertFalse( Cooked_Settings::is_rejected_value( '', $number ), 'empty means default' );
        $this->assertFalse( Cooked_Settings::is_rejected_value( '750', $number ) );
        $this->assertTrue( Cooked_Settings::is_rejected_value( 'wide', $number ) );
        $this->assertTrue( Cooked_Settings::is_rejected_value( '-5', $number ) );
        $this->assertFalse( Cooked_Settings::is_rejected_value( '#16a780', $color ) );
        $this->assertTrue( Cooked_Settings::is_rejected_value( '#zzzzzz', $color ) );
        $this->assertFalse( Cooked_Settings::is_rejected_value( 'b', $select ) );
        $this->assertTrue( Cooked_Settings::is_rejected_value( 'c', $select ) );
        $this->assertFalse( Cooked_Settings::is_rejected_value( 'anything', [ 'type' => 'text' ] ) );
    }

    public function test_rejected_numbers_are_stored_as_the_default() {
        $sanitize = new ReflectionMethod( Cooked_Settings::class, 'sanitize_field_value' );
        $sanitize->setAccessible( true );
        $number = [ 'type' => 'number_field', 'default' => '12' ];

        $this->assertSame( '12', $sanitize->invoke( null, '-5', $number ) );
        $this->assertSame( '12', $sanitize->invoke( null, '-0.5', $number ) );
        $this->assertSame( '12', $sanitize->invoke( null, 'wide', $number ) );
        $this->assertSame( '5', $sanitize->invoke( null, '5', $number ) );
        $this->assertSame( '0', $sanitize->invoke( null, '0', $number ) );
        $this->assertSame( '2.5', $sanitize->invoke( null, '2.5', $number ), 'The input accepts decimals.' );
        $this->assertSame( '0.5', $sanitize->invoke( null, ' .50 ', $number ) );
        $this->assertSame( '750', $sanitize->invoke( null, ' 750 ', $number ) );
        $this->assertSame( '12', $sanitize->invoke( null, [ '5' ], $number ) );
    }

    public function test_padded_values_are_kept() {
        $clean = $this->save_form(
            [],
            [
                'carb_format' => ' net ',
                'main_color'  => ' #123456 ',
            ]
        );

        $this->assertSame( 'net', $clean['carb_format'] );
        $this->assertSame( '#123456', $clean['main_color'] );
        $this->assertSame( [], Cooked_Settings::rejected_fields() );
    }

    /**
     * Sanitizes settings as a direct update_option() call, with the given settings stored.
     */
    private function save_directly( $stored, $submitted ) {
        $previous_options = $GLOBALS['_cooked_test_options'];

        $GLOBALS['_cooked_test_options']['cooked_settings'] = $stored;

        try {
            return Cooked_Settings::sanitize_settings( $submitted );
        } finally {
            $GLOBALS['_cooked_test_options'] = $previous_options;
        }
    }

    public function test_a_partial_update_keeps_the_stored_settings() {
        $stored = [
            'unit_conversion'      => [ 'keep_spoons' ],
            'recipe_taxonomies'    => [ 'cp_recipe_category' ],
            'default_recipe_image' => 55,
            'carb_format'          => 'net',
            'main_color'           => '#123456',
        ];
        $clean  = $this->save_directly( $stored, [ 'author_name_format' => 'first_only' ] );

        $this->assertSame( 'first_only', $clean['author_name_format'] );
        foreach ( $stored as $name => $value ) {
            $this->assertSame( $value, $clean[ $name ], $name );
        }
        $this->assertArrayNotHasKey( 'advanced', $clean, 'A setting that was never saved keeps using its default.' );
    }

    public function test_a_partial_update_can_still_clear_a_list_and_an_image() {
        $clean = $this->save_directly(
            [ 'unit_conversion' => [ 'keep_spoons' ], 'default_recipe_image' => 55 ],
            [ 'unit_conversion' => [], 'default_recipe_image' => 0 ]
        );

        $this->assertSame( [], $clean['unit_conversion'] );
        $this->assertSame( 0, $clean['default_recipe_image'] );
    }

    public function test_a_partial_update_can_reset_a_setting_with_null() {
        $clean = $this->save_directly(
            [ 'carb_format' => 'net', 'main_color' => '#123456', 'unit_conversion' => [ 'keep_spoons' ] ],
            [ 'carb_format' => null, 'unit_conversion' => null ]
        );

        $this->assertNull( $clean['carb_format'] );
        $this->assertSame( [], $clean['unit_conversion'] );
        $this->assertSame( '#123456', $clean['main_color'] );
    }

    public function test_only_a_form_with_a_valid_nonce_clears_unticked_checkboxes() {
        $_POST['option_page']                = 'cooked_settings_group';
        $_POST['_wpnonce']                   = 'spoofed';
        $GLOBALS['_cooked_test_valid_nonce'] = 'valid';
        $stored                              = [ 'unit_conversion' => [ 'keep_spoons' ] ];

        try {
            $this->assertSame( [ 'keep_spoons' ], $this->save_directly( $stored, [ 'carb_format' => 'net' ] )['unit_conversion'] );

            $_POST['_wpnonce'] = 'valid';
            $this->assertSame( [], $this->save_directly( $stored, [ 'carb_format' => 'net' ] )['unit_conversion'] );
        } finally {
            unset( $_POST['option_page'], $_POST['_wpnonce'], $GLOBALS['_cooked_test_valid_nonce'] );
        }
    }

    public function test_the_form_still_clears_unticked_checkboxes() {
        $this->assertSame( [], $this->save_form( [ 'unit_conversion' => [ 'keep_spoons' ] ], [] )['unit_conversion'] );
    }

    /**
     * @dataProvider settings_that_are_not_a_list
     */
    public function test_settings_that_are_not_a_list_keep_the_stored_ones( $submitted ) {
        $stored = [ 'unit_conversion' => [ 'keep_spoons' ], 'main_color' => '#123456' ];

        $this->assertSame( $stored, $this->save_form( $stored, $submitted ) );
        $this->assertSame( [], $this->save_directly( 'broken', $submitted ) );
    }

    public function settings_that_are_not_a_list() {
        return [ [ 'text' ], [ '' ], [ null ], [ false ], [ 5 ] ];
    }

    public function test_nested_lists_are_not_saved_as_text() {
        $clean = $this->save_form(
            [ 'unit_conversion' => [ [ 'old' ], 'custom' ] ],
            [
                'unit_conversion'      => [ [ 'keep_spoons' ], 'density_cups' ],
                'carb_format'          => [ 'net' ],
                'main_color'           => [ '#123456' ],
                'default_recipe_image' => [ 55 ],
            ]
        );

        $this->assertSame( [ 'density_cups', 'custom' ], $clean['unit_conversion'] );
        $this->assertSame( 'total', $clean['carb_format'] );
        $this->assertSame( '#16a780', $clean['main_color'] );
        $this->assertSame( 0, $clean['default_recipe_image'] );
    }

    public function test_rejected_fields_reads_the_reported_settings_errors() {
        $GLOBALS['_cooked_test_settings_errors'] = [];
        add_settings_error( 'cooked_settings_group', 'cooked_settings_updated', 'Saved', 'updated' );
        add_settings_error( 'cooked_settings_group', 'cooked_invalid_main_color', 'Main Color: not valid', 'error' );
        add_settings_error( 'general', 'cooked_invalid_elsewhere', 'Another group', 'error' );

        $this->assertSame( [ 'main_color' ], Cooked_Settings::rejected_fields() );
        $GLOBALS['_cooked_test_settings_errors'] = [];
    }

    public function test_rejected_value_notice_escapes_the_entered_value() {
        $GLOBALS['_cooked_test_settings_errors'] = [];
        Cooked_Settings::sanitize_settings( [ 'main_color_hover' => '<img src=x onerror=alert(1)>' ] );

        $errors = get_settings_errors( 'cooked_settings_group' );
        $GLOBALS['_cooked_test_settings_errors'] = [];

        $this->assertCount( 1, $errors );
        $this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $errors[0]['message'] );
        $this->assertStringNotContainsString( '<img', $errors[0]['message'] );
    }

    public function test_redirect_keeps_the_saved_settings_tab() {
        $_POST['option_page']         = 'cooked_settings_group';
        $_POST['cooked_settings_tab'] = 'design';

        $location = Cooked_Settings::redirect_to_active_tab(
            'http://example.com/wp-admin/admin.php?page=cooked_settings&settings-updated=true'
        );

        unset( $_POST['option_page'], $_POST['cooked_settings_tab'] );

        $this->assertSame(
            'http://example.com/wp-admin/admin.php?page=cooked_settings&settings-updated=true#design',
            $location
        );
    }

    public function test_redirect_ignores_an_unknown_settings_tab() {
        $_POST['option_page']         = 'cooked_settings_group';
        $_POST['cooked_settings_tab'] = 'not-a-tab';

        $location = 'http://example.com/wp-admin/admin.php?page=cooked_settings&settings-updated=true';
        $result   = Cooked_Settings::redirect_to_active_tab( $location );

        unset( $_POST['option_page'], $_POST['cooked_settings_tab'] );

        $this->assertSame( $location, $result );
    }

    public function test_redirect_ignores_other_option_pages() {
        $_POST['option_page']         = 'general';
        $_POST['cooked_settings_tab'] = 'design';

        $location = 'http://example.com/wp-admin/options-general.php?settings-updated=true';
        $result   = Cooked_Settings::redirect_to_active_tab( $location );

        unset( $_POST['option_page'], $_POST['cooked_settings_tab'] );

        $this->assertSame( $location, $result );
    }
}
