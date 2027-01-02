<?php


class Cooked_Filter_Info_Helper {
    public static function cooked_info_sentinel( $recipe ) {
        echo '<span class="cooked-sentinel">SENTINEL</span>';
    }
}

class ShortcodesFiltersTest extends FilterTestCase {

    protected $shortcodes;

    protected function setUp(): void {
        parent::setUp();
        $this->shortcodes = new Cooked_Shortcodes();
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];
        $GLOBALS['recipe_settings'] = [
            'id'        => 1,
            'title'     => 'Test Recipe',
            'nutrition' => [ 'servings' => 4 ],
        ];
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [
            'author',
            'difficulty_level',
            'servings',
        ];
        $GLOBALS['_cooked_settings']['browse_page'] = 10;
        unset( $GLOBALS['_cooked_settings']['direction_checkboxes'] );
        $GLOBALS['_cooked_settings']['recipe_author_permalink'] = 'recipe-author';
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '/%postname%/';
        $GLOBALS['_cooked_test_options']['page_on_front'] = 0;
    }

    public function test_cook_mode_view_is_printed_once_for_each_recipe_with_a_button() {
        foreach ( [ 501, 502 ] as $id ) {
            $GLOBALS['_cooked_test_posts'][ $id ] = (object) [ 'ID' => $id, 'post_type' => 'cp_recipe', 'post_title' => "Recipe $id", 'post_author' => 1, 'post_status' => 'publish' ];
        }

        ob_start();
        foreach ( [ 501, 502, 501 ] as $id ) {
            $GLOBALS['recipe_settings'] = [ 'id' => $id ];
            Cooked_Shortcodes::cooked_info_cook_mode();
        }
        ob_end_clean();

        ob_start();
        Cooked_Shortcodes::print_cook_mode();
        $html = ob_get_clean();

        $this->assertSame( 1, substr_count( $html, '<template id="cooked-fsm-template-501">' ) );
        $this->assertSame( 1, substr_count( $html, '<template id="cooked-fsm-template-502">' ) );
        $this->assertSame( [ 'id' => 501 ], $GLOBALS['recipe_settings'] );
    }

    public function test_cooked_browse_shortcode_default_attributes_reach_query() {
        $this->with_filter(
            'cooked_browse_shortcode_default_attributes',
            function ( $atts ) {
                $atts['show'] = 7;
                return $atts;
            },
            function () {
                $this->shortcodes->cooked_browse_shortcode( [] );
            }
        );

        $this->assertSame( 7, (int) $GLOBALS['_cooked_test_last_query']['posts_per_page'] );
    }

    public function test_cooked_recipe_shortcode_output_can_replace_not_found_html() {
        $output = $this->with_filter(
            'cooked_recipe_shortcode_output',
            function () {
                return '<div class="filtered-recipe">X</div>';
            },
            function () {
                return $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 99 ] );
            }
        );

        $this->assertSame( '<div class="filtered-recipe">X</div>', $output );
    }

    public function test_cooked_recipe_shortcode_asks_for_the_password_of_a_protected_recipe() {
        $this->seed_related_recipe( 41 );
        $GLOBALS['_cooked_test_post_meta'][41]['_recipe_settings']['content']     = '[cooked-ingredients]';
        $GLOBALS['_cooked_test_post_meta'][41]['_recipe_settings']['ingredients'] = [ 'a' => [ 'name' => 'SECRET_INGREDIENT' ] ];
        $GLOBALS['_cooked_test_password_required']                                = true;

        $output = $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 41 ] );

        $this->assertStringContainsString( 'post-password-form', $output );
        $this->assertStringNotContainsString( 'SECRET_INGREDIENT', $output );
        $this->assertStringContainsString( 'id="cooked-recipe-embed-41"', $output );
    }

    public function test_recipe_shortcodes_follow_the_recipe_password() {
        $GLOBALS['_cooked_test_password_required'] = true;
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $GLOBALS['recipe'] = null;

        foreach ( [ 'ingredients', 'directions', 'excerpt', 'notes', 'gallery', 'image', 'info', 'nutrition' ] as $name ) {
            $this->assertSame( '', $this->shortcodes->preprocess_shortcode( false, 'cooked-' . $name, [], [] ), $name );
        }

        $this->assertFalse( $this->shortcodes->preprocess_shortcode( false, 'cooked-title', [], [] ) );

        $GLOBALS['recipe'] = [ 'id' => 1 ];
        $this->assertFalse( $this->shortcodes->preprocess_shortcode( false, 'cooked-info', [], [] ), 'Recipe cards keep their info bar.' );
        $this->assertSame( '', $this->shortcodes->preprocess_shortcode( false, 'cooked-ingredients', [], [] ) );

        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return true;
        };
        $this->assertFalse( $this->shortcodes->preprocess_shortcode( false, 'cooked-ingredients', [], [] ), 'Users who can edit the recipe see it.' );

        unset( $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['recipe'] );
    }

    public function test_cooked_recipe_embed_blocked_message_can_replace_text() {
        $property = new ReflectionProperty( \Cooked\Frontend\RecipeEmbed::class, 'stack' );
        if ( PHP_VERSION_ID < 80100 ) {
            $property->setAccessible( true );
        }
        $property->setValue( null, [ 5 ] );

        $output = $this->with_filter(
            'cooked_recipe_embed_blocked_message',
            function () {
                return 'BLOCKED_BY_FILTER';
            },
            function () {
                return $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 5 ] );
            }
        );

        $property->setValue( null, [] );
        $this->assertStringContainsString( 'BLOCKED_BY_FILTER', $output );
    }

    public function test_cooked_recipe_gallery_options_appear_in_markup() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'cooked',
            'items'     => [ 11 ],
            'video_url' => '',
        ];

        $html = $this->with_filter(
            'cooked_recipe_gallery_options',
            function ( $options ) {
                $options['data-fit'] = 'contain';
                return $options;
            },
            function () {
                return $this->shortcodes->cooked_gallery_shortcode( [] );
            }
        );

        $this->assertStringContainsString( '--cooked-gallery-fit:contain', $html );
    }

    public function test_gallery_shortcode_drops_attribute_breakout() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'cooked',
            'video_url' => 'https://www.youtube.com/watch?v=abc123',
        ];

        $html = $this->shortcodes->cooked_gallery_shortcode( [
            'fit' => 'cover" data-data="&#91;{&quot;html&quot;:&quot;&lt;img src=x onerror=alert(document.domain)&gt;&quot;}&#93;" data-ck="g1',
        ] );

        $this->assertStringContainsString( '--cooked-gallery-fit:cover', $html );
        $this->assertStringNotContainsString( 'data-data', $html );
        $this->assertStringNotContainsString( 'onerror', $html );
    }

    public function test_gallery_shortcode_keeps_documented_overrides() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'cooked',
            'video_url' => 'https://www.youtube.com/watch?v=abc123',
        ];

        $html = $this->shortcodes->cooked_gallery_shortcode( [
            'nav'             => 'thumbs',
            'width'           => '350px',
            'ratio'           => '500/500',
            'allowfullscreen' => 'false',
        ] );

        $this->assertStringContainsString( 'data-nav="thumbs"', $html );
        $this->assertStringContainsString( 'max-width:350px', $html );
        $this->assertStringContainsString( '--cooked-gallery-ratio:500 / 500', $html );
        $this->assertStringContainsString( 'data-allowfullscreen="false"', $html );

        $percent = $this->shortcodes->cooked_gallery_shortcode( [
            'width' => '80%',
        ] );
        $this->assertStringContainsString( 'max-width:80%', $percent );
    }

    public function test_gallery_option_quotes_are_escaped() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'cooked',
            'video_url' => 'https://www.youtube.com/watch?v=abc123',
        ];

        $html = $this->with_filter(
            'cooked_recipe_gallery_options',
            function ( $options ) {
                $options['data-fit'] = 'cover" onclick="alert(1)';
                return $options;
            },
            function () {
                return $this->shortcodes->cooked_gallery_shortcode( [] );
            }
        );

        $this->assertStringContainsString( '--cooked-gallery-fit:cover', $html );
        $this->assertStringNotContainsString( 'onclick', $html );
    }

    public function test_cooked_gallery_video_last_option_moves_video() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'cooked',
            'items'     => [ 11 ],
            'video_url' => 'https://vimeo.com/123456789',
        ];

        $html = $this->with_filter(
            'cooked_gallery_video_last_option',
            function () {
                return true;
            },
            function () {
                return $this->shortcodes->cooked_gallery_shortcode( [] );
            }
        );

        $video_pos = strpos( $html, 'https://player.vimeo.com/video/123456789' );
        $image_pos = strpos( $html, 'img-11.jpg' );
        $this->assertNotFalse( $video_pos );
        $this->assertNotFalse( $image_pos );
        $this->assertGreaterThan( $image_pos, $video_pos );
    }

    public function test_cooked_gallery_items_output_can_replace_items() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'cooked',
            'items'     => [ 11 ],
            'video_url' => '',
        ];

        $html = $this->with_filter(
            'cooked_gallery_items_output',
            function () {
                return [ 22 ];
            },
            function () {
                return $this->shortcodes->cooked_gallery_shortcode( [] );
            }
        );

        $this->assertStringContainsString( 'img-22.jpg', $html );
        $this->assertStringNotContainsString( 'img-11.jpg', $html );
    }

    public function test_cooked_default_info_array_and_methods_render_custom_field() {
        $html = $this->with_filter(
            'cooked_default_info_array',
            function ( $value ) {
                $value['sentinel'] = 'Sentinel';
                return $value;
            },
            function () {
                return $this->with_filter(
                    'cooked_available_info_shortcode_methods',
                    function ( $methods ) {
                        $methods['cooked_info_sentinel'] = 'Cooked_Filter_Info_Helper';
                        return $methods;
                    },
                    function () {
                        return $this->shortcodes->cooked_info_shortcode( [ 'include' => 'sentinel' ] );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'SENTINEL', $html );
    }

    public function test_cooked_info_shortcode_output_can_replace_html() {
        $html = $this->with_filter(
            'cooked_info_shortcode_output',
            function () {
                return '<div class="filtered-info">INFO</div>';
            },
            function () {
                return $this->shortcodes->cooked_info_shortcode( [ 'include' => 'servings' ] );
            }
        );

        $this->assertSame( '<div class="filtered-info">INFO</div>', $html );
    }

    public function test_measurement_switcher_is_its_own_info_item() {
        $servings = $this->shortcodes->cooked_info_shortcode( [ 'include' => 'servings' ] );
        $toggle   = $this->shortcodes->cooked_info_shortcode( [ 'include' => 'units' ] );
        $dropdown = $this->shortcodes->cooked_info_shortcode( [ 'include' => 'units_dropdown' ] );

        $this->assertStringNotContainsString( 'cooked-measurement-system', $servings );
        $this->assertStringContainsString( 'cooked-measurement-system-toggle', $toggle );
        $this->assertStringContainsString( '<select', $dropdown );
        $this->assertStringContainsString( 'cooked-measurement-system-changer', $dropdown );
        $this->assertStringNotContainsString( 'cooked-servings', $dropdown );
    }

    public function test_cooked_info_style_is_classic_unless_modern_is_asked_for() {
        $GLOBALS['recipe_settings'] = [ 'id' => 41, 'nutrition' => [ 'servings' => 4 ] ];

        foreach ( [ [], [ 'style' => 'classic' ], [ 'style' => 'other' ] ] as $atts ) {
            $html = $this->shortcodes->cooked_info_shortcode( [ 'left' => 'servings', 'right' => 'fullscreen' ] + $atts );
            $this->assertStringStartsWith( '<div class="cooked-recipe-info cooked-clearfix">', $html );
            $this->assertStringContainsString( '<select', $html );
        }

        $html = $this->shortcodes->cooked_info_shortcode( [ 'left' => 'servings', 'right' => 'fullscreen', 'style' => 'modern' ] );
        $this->assertStringStartsWith( '<div class="cooked-recipe-info cooked-recipe-info-modern cooked-clearfix">', $html );
        $this->assertStringContainsString( 'cooked-servings-stepper', $html );
    }

    public function test_fullscreen_and_cook_mode_have_their_own_icon_and_name() {
        $GLOBALS['recipe_settings'] = [ 'id' => 41 ];

        $fullscreen = $this->shortcodes->cooked_info_shortcode( [ 'include' => 'fullscreen' ] );
        $cook_mode  = $this->shortcodes->cooked_info_shortcode( [ 'include' => 'cook_mode' ] );

        $this->assertStringContainsString( 'cooked-icon-fullscreen', $fullscreen );
        $this->assertStringContainsString( '>Fullscreen</span>', $fullscreen );
        $this->assertStringContainsString( 'cooked-icon-cooked-icon', $cook_mode );
        $this->assertStringContainsString( '>Cook Mode</span>', $cook_mode );
    }

    public function test_info_items_of_other_plugins_get_the_style() {
        $handler = new class() {
            public static $style = '';

            public static function cooked_info_sentinel( $recipe, $style = '' ) {
                self::$style = $style;
                echo '<span>sentinel</span>';
            }
        };

        $this->with_filter(
            'cooked_available_info_shortcode_methods',
            function ( $methods ) use ( $handler ) {
                return $methods + [ 'cooked_info_sentinel' => get_class( $handler ) ];
            },
            function () {
                return $this->shortcodes->cooked_info_shortcode( [ 'include' => 'sentinel', 'style' => 'modern' ] );
            }
        );

        $this->assertSame( 'modern', $handler::$style );
    }

    public function test_cooked_info_shortcode_removes_kses_allowlist_filter() {
        $this->assertStringContainsString( '<select', $this->shortcodes->cooked_info_shortcode( [ 'include' => 'servings' ] ) );
        $this->assertStringContainsString( '<input type="number"', $this->shortcodes->cooked_info_shortcode( [ 'include' => 'servings', 'style' => 'modern' ] ) );

        $callbacks = [];
        if ( ! empty( $GLOBALS['_cooked_test_filters']['wp_kses_allowed_html'] ) ) {
            foreach ( $GLOBALS['_cooked_test_filters']['wp_kses_allowed_html'] as $priority_callbacks ) {
                foreach ( $priority_callbacks as $callback ) {
                    $callbacks[] = $callback;
                }
            }
        }

        foreach ( $callbacks as $callback ) {
            $is_shortcode_callback = is_array( $callback ) && isset( $callback[0] ) && $callback[0] instanceof Cooked_Shortcodes;
            $this->assertFalse( $is_shortcode_callback );
        }
    }

    public function test_cooked_author_permalink_appears_in_author_info() {
        $GLOBALS['recipe_settings']['author'] = [
            'id'            => 3,
            'user_nicename' => 'chef',
            'name'          => 'Chef',
            'profile_photo' => '',
        ];

        $html = $this->with_filter(
            'cooked_author_permalink',
            function () {
                return 'http://example.com/filtered-author/';
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Shortcodes::cooked_info_author();
                    }
                );
            }
        );

        $this->assertStringContainsString( 'http://example.com/filtered-author/', $html );
    }

    public function test_print_link_keeps_the_selected_measurement_system() {
        $print_link = function ( $system ) {
            $GLOBALS['_cooked_test_query_vars']['measurement_system'] = $system;
            return $this->capture_output( [ 'Cooked_Shortcodes', 'cooked_info_print' ] );
        };

        $this->assertStringContainsString( 'measurement_system=imperial', $print_link( 'imperial' ) );
        $this->assertStringContainsString( 'measurement_system=metric', $print_link( 'metric' ) );
        $this->assertStringNotContainsString( 'measurement_system', $print_link( '' ) );
        $this->assertStringNotContainsString( 'measurement_system', $print_link( 'other' ) );
    }

    public function test_cooked_show_difficulty_level_can_replace_html() {
        $html = $this->with_filter(
            'cooked_show_difficulty_level',
            function () {
                return '<span class="filtered-difficulty">Hard</span>';
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Shortcodes::cooked_info_difficulty(
                            [ 'difficulty_level' => 3 ]
                        );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'filtered-difficulty', $html );
        $this->assertStringContainsString( 'Hard', $html );
    }

    public function test_cooked_directions_shortcode_atts_can_add_amp() {
        $GLOBALS['recipe_settings']['directions'] = [
            [ 'content' => 'Mix well', 'image' => 15 ],
        ];

        $html = $this->with_filter(
            'cooked_directions_shortcode_atts',
            function ( $atts ) {
                $atts['amp'] = true;
                return $atts;
            },
            function () {
                return $this->with_filter(
                    'cooked_direction_image_html',
                    function ( $image, $atts ) {
                        return ! empty( $atts['amp'] ) ? '<amp-img></amp-img>' : $image;
                    },
                    function () {
                        return $this->shortcodes->cooked_directions_shortcode( [] );
                    },
                    2
                );
            }
        );

        $this->assertStringContainsString( '<amp-img></amp-img>', $html );
    }

    public function test_direction_checkboxes_are_off_by_default() {
        $GLOBALS['recipe_settings']['directions'] = [
            [ 'content' => 'Mix well' ],
        ];

        $html = $this->shortcodes->cooked_directions_shortcode( [] );

        $this->assertStringNotContainsString( 'cooked-directions-checkable', $html );
        $this->assertStringNotContainsString( 'cooked-directions-progress', $html );
        $this->assertStringNotContainsString( 'role="checkbox"', $html );
    }

    public function test_direction_checkboxes_render_counter_and_checkable_numbers() {
        $GLOBALS['_cooked_settings']['direction_checkboxes'] = [ 'enabled' ];
        $GLOBALS['recipe_settings']['directions'] = [
            [ 'section_heading_name' => 'Prep' ],
            [ 'content' => 'Mix well' ],
            [ 'content' => '' ],
            [ 'content' => 'Bake' ],
        ];

        $html = $this->shortcodes->cooked_directions_shortcode( [] );

        $this->assertStringContainsString( 'cooked-recipe-directions cooked-directions-checkable', $html );
        $this->assertStringContainsString( '<span class="cooked-directions-done-count">0</span>', $html );
        $this->assertStringContainsString( '<span class="cooked-directions-total-count">2</span>', $html );
        $this->assertSame( 2, substr_count( $html, 'role="checkbox"' ) );
    }

    public function test_direction_checkboxes_skip_numberless_and_amp_output() {
        $GLOBALS['_cooked_settings']['direction_checkboxes'] = [ 'enabled' ];
        $GLOBALS['recipe_settings']['directions'] = [
            [ 'content' => 'Mix well' ],
        ];

        $numberless = $this->shortcodes->cooked_directions_shortcode( [ 'numbers' => 'false' ] );
        $with_amp   = function ( $amp ) {
            return $this->with_filter(
                'cooked_directions_shortcode_atts',
                function ( $atts ) {
                    $atts['amp'] = false;
                    return $atts;
                },
                function () use ( $amp ) {
                    return $this->shortcodes->cooked_directions_shortcode( [ 'amp' => $amp ] );
                }
            );
        };

        $this->assertStringNotContainsString( 'cooked-directions-progress', $numberless );
        $this->assertStringNotContainsString( 'cooked-directions-progress', $with_amp( 'true' ) );
        $this->assertStringContainsString( 'cooked-directions-progress', $with_amp( 'false' ) );
    }

    /** A recipe whose ingredients and steps can both be ticked. */
    private function seed_tickable_recipe() {
        $GLOBALS['_cooked_settings']['direction_checkboxes'] = [ 'enabled' ];
        $GLOBALS['recipe_settings']['ingredients'] = [
            'h1' => [ 'section_heading_name' => 'Dough' ],
            'a7' => [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'flour' ],
        ];
        $GLOBALS['recipe_settings']['directions'] = [
            'h2' => [ 'section_heading_name' => 'Prep' ],
            'b9' => [ 'content' => 'Mix well' ],
        ];
    }

    private function assert_no_progress_markup( $html ) {
        $this->assertStringNotContainsString( 'data-recipe-id', $html );
        $this->assertStringNotContainsString( 'data-key', $html );
        $this->assertStringNotContainsString( 'cooked-progress-clear', $html );
    }

    public function test_tickable_lists_carry_the_recipe_and_item_keys() {
        $this->seed_tickable_recipe();

        $ingredients = $this->shortcodes->cooked_ingredients_shortcode( [] );
        $directions  = $this->shortcodes->cooked_directions_shortcode( [] );

        foreach ( [ 'a7' => $ingredients, 'b9' => $directions ] as $key => $html ) {
            $this->assertStringContainsString( 'data-recipe-id="1"', $html );
            $this->assertStringContainsString( 'data-key="' . $key . '"', $html );
            $this->assertSame( 1, substr_count( $html, 'data-key=' ) );
            $this->assertSame( 1, preg_match_all( '/<button[^>]*cooked-progress-clear[^>]* hidden>/', $html ) );
        }
    }

    public function test_the_remember_progress_filter_keeps_the_boxes() {
        $this->seed_tickable_recipe();

        $html = $this->with_filter(
            'cooked_remember_progress',
            static fn( $remember, $recipe_id ) => 1 !== $recipe_id,
            fn() => $this->shortcodes->cooked_ingredients_shortcode( [] ) . $this->shortcodes->cooked_directions_shortcode( [] )
        );

        $this->assert_no_progress_markup( $html );
        $this->assertStringContainsString( 'cooked-ingredient-checkbox', $html );
        $this->assertStringContainsString( 'role="checkbox"', $html );
    }

    public function test_lists_that_cannot_be_ticked_have_no_progress_markup() {
        $this->seed_tickable_recipe();

        $this->assert_no_progress_markup( $this->shortcodes->cooked_ingredients_shortcode( [ 'checkboxes' => 'false' ] ) );
        $this->assert_no_progress_markup( $this->shortcodes->cooked_directions_shortcode( [ 'numbers' => 'false' ] ) );

        unset( $GLOBALS['_cooked_settings']['direction_checkboxes'] );
        $this->assert_no_progress_markup( $this->shortcodes->cooked_directions_shortcode( [] ) );
    }

    public function test_print_view_and_feeds_have_no_progress_markup() {
        $this->seed_tickable_recipe();

        $_GET['print'] = '1';
        $GLOBALS['_cooked_test_is_singular'] = true;
        $print = $this->shortcodes->cooked_ingredients_shortcode( [] ) . $this->shortcodes->cooked_directions_shortcode( [] );
        unset( $_GET['print'], $GLOBALS['_cooked_test_is_singular'] );

        $GLOBALS['_cooked_test_is_feed'] = true;
        $feed = $this->shortcodes->cooked_ingredients_shortcode( [] ) . $this->shortcodes->cooked_directions_shortcode( [] );
        unset( $GLOBALS['_cooked_test_is_feed'] );

        $this->assert_no_progress_markup( $print );
        $this->assert_no_progress_markup( $feed );
    }

    protected function seed_related_recipe( $post_id ) {
        $post = (object) [
            'ID'           => $post_id,
            'post_title'   => 'Recipe ' . $post_id,
            'post_excerpt' => 'Excerpt ' . $post_id,
            'post_author'  => 1,
            'post_status'  => 'publish',
            'post_type'    => 'cp_recipe',
        ];
        $GLOBALS['_cooked_test_posts'][ $post_id ]  = $post;
        $GLOBALS['_cooked_test_titles'][ $post_id ] = 'Recipe ' . $post_id;
        $GLOBALS['_cooked_test_post_meta'][ $post_id ]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'title'          => 'Recipe ' . $post_id,
            'excerpt'        => 'Excerpt ' . $post_id,
            'nutrition'      => [ 'servings' => 1 ],
        ];
    }

    public function test_cooked_recipe_shortcode_restores_the_surrounding_recipe() {
        $this->seed_related_recipe( 41 );
        $host              = $GLOBALS['recipe_settings'];
        $GLOBALS['recipe'] = (object) [ 'ID' => 1 ];
        $inside            = null;

        $this->with_filter(
            'cooked_recipe_shortcode_output',
            function ( $output ) use ( &$inside ) {
                $inside = $GLOBALS['recipe_settings']['id'];
                return $output;
            },
            function () {
                $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 41 ] );
            }
        );

        $this->assertSame( 41, $inside );
        $this->assertSame( $host, $GLOBALS['recipe_settings'] );
        $this->assertSame( 1, $GLOBALS['recipe']->ID );

        // A recipe that does not exist.
        $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 99 ] );
        $this->assertSame( $host, $GLOBALS['recipe_settings'] );
    }

    public function test_cooked_recipe_shortcode_shows_the_recipe_with_another_template() {
        $this->seed_related_recipe( 41 );
        $GLOBALS['_cooked_test_post_meta'][41]['_recipe_settings']['content'] = 'OWN';

        $template = new WP_Post();
        foreach ( [ 'ID' => 900, 'post_title' => 'My Holiday', 'post_name' => 'my-holiday', 'post_type' => 'cp_recipe_template', 'post_status' => 'publish', 'post_content' => 'HOLIDAY' ] as $field => $value ) {
            $template->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][900] = $template;

        $layouts = [];
        $this->with_filter(
            'cooked_pre_recipe_content',
            function ( $content ) use ( &$layouts ) {
                $layouts[] = $content;
                return $content;
            },
            function () {
                foreach ( [ 'my-holiday', 'My Holiday', 'classic', 'gone', 'custom', '' ] as $layout ) {
                    $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 41, 'layout' => $layout ] );
                }
                $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 41 ] );
            }
        );

        $this->assertSame( [ 'HOLIDAY', 'HOLIDAY', Cooked_Recipes::default_content(), 'OWN', 'OWN', 'OWN', 'OWN' ], $layouts );
        $this->assertSame( 'OWN', Cooked_Recipes::get_settings( 41 )['content'] );
    }

    public function test_cooked_recipe_shortcode_restores_the_surrounding_recipe_after_an_exception() {
        $this->seed_related_recipe( 41 );
        $host  = $GLOBALS['recipe_settings'];
        $level = ob_get_level();

        try {
            $this->with_filter(
                'cooked_pre_recipe_content',
                function () {
                    throw new RuntimeException( 'embed failed' );
                },
                function () {
                    $this->shortcodes->cooked_recipe_shortcode( [ 'id' => 41, 'layout' => 'classic' ] );
                }
            );
            $this->fail( 'The exception was swallowed.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'embed failed', $e->getMessage() );
        } finally {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
        }

        $this->assertSame( $host, $GLOBALS['recipe_settings'] );
        $this->assertArrayNotHasKey( 'content', Cooked_Recipes::get_settings( 41 ), 'The template of the embed is gone.' );
    }

    public function test_cooked_nutrition_shortcode_with_an_id_keeps_the_surrounding_recipe() {
        $this->seed_related_recipe( 41 );
        $host = $GLOBALS['recipe_settings'];

        $this->assertNotSame( '', $this->shortcodes->cooked_nutrition_shortcode( [ 'id' => 41 ] ) );
        $this->assertSame( $host, $GLOBALS['recipe_settings'] );
    }

    public function test_cooked_browse_shortcode_restores_the_surrounding_recipe() {
        $this->seed_related_recipe( 41 );
        $GLOBALS['_cooked_test_query_posts'] = [ $GLOBALS['_cooked_test_posts'][41] ];
        $GLOBALS['recipe']                   = (object) [ 'ID' => 1 ];
        $host                                = $GLOBALS['recipe_settings'];

        $html = $this->shortcodes->cooked_browse_shortcode( [ 'search' => 'false', 'pagination' => 'false' ] );

        $this->assertStringContainsString( 'Recipe 41', $html );
        $this->assertSame( $host, $GLOBALS['recipe_settings'] );
        $this->assertSame( 1, $GLOBALS['recipe']->ID );
    }

    /**
     * @dataProvider shortcodes_in_a_loop
     */
    public function test_a_shortcode_leaves_the_post_of_the_loop_around_it( $run ) {
        $this->seed_related_recipe( 1 );
        $this->seed_related_recipe( 41 );
        $GLOBALS['_cooked_test_object_terms']['41:cp_recipe_category'] = [ 3 ];
        $GLOBALS['_cooked_test_query_posts']                           = [ $GLOBALS['_cooked_test_posts'][41] ];

        $main     = new WP_Post();
        $main->ID = 7;
        $item     = new WP_Post();
        $item->ID = 8;

        $GLOBALS['wp_query']       = new WP_Query();
        $GLOBALS['wp_query']->post = $main;
        $GLOBALS['post']           = $item;
        $GLOBALS['id']             = 8;

        try {
            $this->capture_output(
                function () use ( $run ) {
                    $run( $this->shortcodes );
                }
            );
            $this->assertSame( $item, $GLOBALS['post'] );
            $this->assertSame( 8, $GLOBALS['id'] );
        } finally {
            unset( $GLOBALS['post'], $GLOBALS['id'] );
        }
    }

    /**
     * @dataProvider recipes_without_a_post
     */
    public function test_recipes_keep_the_author_of_an_archive_without_posts( $run ) {
        $this->seed_related_recipe( 41 );
        $GLOBALS['_cooked_test_query_posts'] = [ $GLOBALS['_cooked_test_posts'][41] ];

        $author = (object) [ 'ID' => 5 ];

        $GLOBALS['wp_query']   = new WP_Query();
        $GLOBALS['authordata'] = $author;
        unset( $GLOBALS['post'], $GLOBALS['id'] );

        try {
            $this->capture_output(
                function () use ( $run ) {
                    $run( $this->shortcodes );
                }
            );
            $this->assertNull( $GLOBALS['post'] );
            $this->assertNull( $GLOBALS['id'] );
            $this->assertSame( $author, $GLOBALS['authordata'] );
        } finally {
            unset( $GLOBALS['post'], $GLOBALS['id'], $GLOBALS['authordata'] );
        }
    }

    public static function recipes_without_a_post() {
        return [
            'browse' => [ fn( $shortcodes ) => $shortcodes->cooked_browse_shortcode( [ 'search' => 'false', 'pagination' => 'false' ] ) ],
            'query'  => [ fn() => Cooked_Recipes::get( [ 'post_type' => 'cp_recipe' ] ) ],
            'embed'  => [ fn() => \Cooked\Frontend\RecipeEmbed::render( 41 ) ],
        ];
    }

    public static function shortcodes_in_a_loop() {
        return [
            'image'           => [ fn( $shortcodes ) => $shortcodes->cooked_image_shortcode() ],
            'author'          => [ fn() => Cooked_Shortcodes::cooked_info_author() ],
            'nutrition'       => [ fn( $shortcodes ) => $shortcodes->cooked_nutrition_shortcode( [ 'id' => 41 ] ) ],
            'related recipes' => [ fn( $shortcodes ) => $shortcodes->cooked_related_recipes_shortcode( [ 'id' => 41 ] ) ],
            'browse'          => [ fn( $shortcodes ) => $shortcodes->cooked_browse_shortcode( [ 'search' => 'false', 'pagination' => 'false' ] ) ],
            'no recipes'      => [ fn() => Cooked_Recipes::get( [ 'post_type' => 'cp_recipe', 'post__in' => [ 999 ] ] ) ],
        ];
    }

    public function test_cooked_related_recipes_display_ids_and_output() {
        $GLOBALS['_cooked_test_object_terms']['1:cp_recipe_category'] = [ 3 ];
        $this->seed_related_recipe( 1 );
        $this->seed_related_recipe( 8 );

        $output = $this->with_filter(
            'cooked_related_recipes_result',
            function () {
                return [ [ 'id' => 8 ] ];
            },
            function () {
                return $this->with_filter(
                    'cooked_related_recipes_output',
                    function () {
                        return '<div class="filtered-related">R</div>';
                    },
                    function () {
                        return $this->shortcodes->cooked_related_recipes_shortcode(
                            [
                                'id'           => 1,
                                'hide_excerpt' => true,
                                'hide_author'  => true,
                            ]
                        );
                    }
                );
            }
        );

        $this->assertSame( '<div class="filtered-related">R</div>', $output );
    }

    public function test_cooked_related_recipes_display_ids_changes_ids_passed_to_output() {
        $GLOBALS['_cooked_test_object_terms']['1:cp_recipe_category'] = [ 3 ];
        $this->seed_related_recipe( 1 );
        $this->seed_related_recipe( 99 );

        $seen_ids = null;
        $this->with_filter(
            'cooked_related_recipes_result',
            function () {
                return [ [ 'id' => 8 ] ];
            },
            function () use ( &$seen_ids ) {
                return $this->with_filter(
                    'cooked_related_recipes_display_ids',
                    function () {
                        return [ 99 ];
                    },
                    function () use ( &$seen_ids ) {
                        return $this->with_filter(
                            'cooked_related_recipes_output',
                            function ( $output, $recipe_ids ) use ( &$seen_ids ) {
                                $seen_ids = $recipe_ids;
                                return '<div>ok</div>';
                            },
                            function () {
                                return $this->shortcodes->cooked_related_recipes_shortcode(
                                    [
                                        'id'           => 1,
                                        'hide_excerpt' => true,
                                        'hide_author'  => true,
                                    ]
                                );
                            },
                            2
                        );
                    }
                );
            }
        );

        $this->assertSame( [ 99 ], $seen_ids );
    }

    public function test_related_recipes_uses_recipe_settings_when_embedded() {
        $this->seed_related_recipe( 1 );
        $this->seed_related_recipe( 8 );
        $this->seed_related_recipe( 3587 );

        $GLOBALS['post'] = (object) [
            'ID'        => 1,
            'post_type' => 'cp_recipe',
        ];
        $GLOBALS['recipe_settings']['id'] = 3587;

        $seen_id = null;
        $this->with_filter(
            'cooked_related_recipes_result',
            function ( $result, $source_recipe ) use ( &$seen_id ) {
                $seen_id = (int) $source_recipe['id'];
                return $result;
            },
            function () {
                return $this->shortcodes->cooked_related_recipes_shortcode(
                    [ 'include_ids' => '8' ]
                );
            },
            3
        );

        $this->assertSame( 3587, $seen_id );
    }

    private function seed_hidden_post( $post_id, $type, $status ) {
        $this->seed_related_recipe( $post_id );
        $GLOBALS['_cooked_test_posts'][ $post_id ]->post_type   = $type;
        $GLOBALS['_cooked_test_posts'][ $post_id ]->post_status = $status;
    }

    public function test_recipe_card_of_a_post_that_is_not_a_published_recipe_is_empty() {
        // The stub query has no status, so leave the post out of it like WordPress does.
        $GLOBALS['_cooked_test_posts'] = [];

        $this->assertSame( '', $this->shortcodes->cooked_recipe_card_shortcode( [ 'id' => '77' ] ) );
    }

    public function test_related_recipes_include_only_published_recipes() {
        $this->seed_related_recipe( 1 );
        $this->seed_related_recipe( 8 );
        $this->seed_hidden_post( 9, 'page', 'private' );
        $this->seed_hidden_post( 10, 'cp_recipe', 'draft' );
        $this->seed_hidden_post( 11, 'page', 'publish' );

        $result = Cooked_Related_Recipes::get_related_recipes( 1, [ 'include_ids' => '9,10,8,11', 'limit' => 1 ] );

        $this->assertSame( [ [ 'id' => 8 ] ], $result );
    }

    public function test_related_recipes_of_an_unpublished_recipe_only_for_its_readers() {
        $statuses = [];

        foreach ( [ true, false ] as $can_read ) {
            $GLOBALS['_cooked_test_current_user_can'] = function () use ( $can_read ) {
                return $can_read;
            };
            Cooked_Related_Recipes::get_related_recipes( 12, [] );
            $statuses[] = $GLOBALS['_cooked_test_last_query']['post_status'];
        }

        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $this->assertSame( [ 'any', 'publish' ], $statuses );
    }

    public function test_related_recipes_error_does_not_reveal_a_hidden_post() {
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $this->seed_hidden_post( 9, 'page', 'private' );
        $statuses = [];
        $html     = $this->shortcodes->cooked_related_recipes_shortcode( [ 'id' => '9' ] );
        $statuses[] = $GLOBALS['_cooked_test_last_query']['post_status'];

        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $this->shortcodes->cooked_related_recipes_shortcode( [ 'id' => '12' ] );
        $statuses[] = $GLOBALS['_cooked_test_last_query']['post_status'];

        $this->assertSame( [ 'publish', 'any' ], $statuses );
        $this->assertStringNotContainsString( 'is not a recipe', $html );
    }

    public function test_slider_alias_cannot_start_another_shortcode() {
        $GLOBALS['_cooked_test_shortcodes']              = [ 'sr7' => true ];
        $GLOBALS['recipe_settings']['gallery']['type']      = 'revslider';
        $GLOBALS['recipe_settings']['gallery']['revslider'] = 'x][cooked-recipe id=5]';
        $this->assertSame( '', $this->shortcodes->cooked_gallery_shortcode( [] ) );

        $GLOBALS['recipe_settings']['gallery']['revslider'] = 'home-slider_2';
        $this->assertStringContainsString( '[sr7 alias="home-slider_2"]', $this->shortcodes->cooked_gallery_shortcode( [] ) );
    }

    public function test_related_recipes_errors_without_recipe_context() {
        $GLOBALS['post'] = (object) [
            'ID'        => 50,
            'post_type' => 'page',
        ];
        $GLOBALS['_cooked_test_posts'][50] = $GLOBALS['post'];
        $GLOBALS['recipe_settings'] = [];

        $output = $this->shortcodes->cooked_related_recipes_shortcode( [] );

        $this->assertStringContainsString( 'cooked-related-recipes-error', $output );
    }

    public function test_cooked_info_cook_time_accepts_string_minutes() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_cook' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_cook_time( [ 'cook_time' => '5 minutes' ] );
            }
        );

        $this->assertStringContainsString( 'cooked-cook-time', $html );
        $this->assertStringContainsString( '5 mins', $html );
    }

    public function test_cooked_info_total_time_adds_string_minutes() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_total' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_total_time( [
                    'prep_time' => '15 mins',
                    'cook_time' => '5 minutes',
                ] );
            }
        );

        $this->assertStringContainsString( 'cooked-total-time', $html );
        $this->assertStringContainsString( '20 mins', $html );
    }

    public function test_cooked_info_rest_time_renders_when_set() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_rest' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_rest_time( [ 'rest_time' => '30' ] );
            }
        );

        $this->assertStringContainsString( 'cooked-rest-time', $html );
        $this->assertStringContainsString( 'Rest Time', $html );
        $this->assertStringContainsString( '30 mins', $html );
    }

    public function test_cooked_info_rest_time_hidden_when_empty() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_rest' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_rest_time( [ 'rest_time' => '' ] );
                Cooked_Shortcodes::cooked_info_rest_time( [] );
            }
        );

        $this->assertSame( '', $html );
    }

    public function test_cooked_info_rest_time_hidden_when_display_option_off() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_prep', 'timing_cook' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_rest_time( [ 'rest_time' => 30 ] );
            }
        );

        $this->assertSame( '', $html );
    }

    public function test_cooked_info_total_time_fallback_includes_rest_time() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_total' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_total_time( [
                    'prep_time' => 15,
                    'rest_time' => 30,
                    'cook_time' => 5,
                ] );
            }
        );

        $this->assertStringContainsString( 'cooked-total-time', $html );
        $this->assertStringContainsString( '50 mins', $html );
    }

    /**
     * @dataProvider single_time_fields
     */
    public function test_cooked_info_total_time_fallback_needs_only_one_time( $field ) {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_total' ];

        $html = $this->capture_output(
            function () use ( $field ) {
                Cooked_Shortcodes::cooked_info_total_time( [
                    'total_time' => '',
                    $field       => 25,
                ] );
            }
        );

        $this->assertStringContainsString( 'cooked-total-time', $html );
        $this->assertStringContainsString( '25 mins', $html );
    }

    public static function single_time_fields() {
        return [ [ 'prep_time' ], [ 'rest_time' ], [ 'cook_time' ] ];
    }

    public function test_cooked_info_total_time_hidden_without_times() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'timing_total' ];

        $html = $this->capture_output(
            function () {
                Cooked_Shortcodes::cooked_info_total_time( [ 'total_time' => '' ] );
            }
        );

        $this->assertSame( '', $html );
    }

    public function test_cooked_info_default_set_renders_difficulty() {
        $GLOBALS['recipe_settings']['difficulty_level'] = 2;

        $html = $this->shortcodes->cooked_info_shortcode( [] );

        $this->assertStringContainsString( 'cooked-difficulty-level', $html );
    }

    public function test_cooked_info_exclude_difficulty_removes_default_difficulty() {
        $GLOBALS['recipe_settings']['difficulty_level'] = 2;

        $html = $this->shortcodes->cooked_info_shortcode( [ 'exclude' => 'difficulty' ] );

        $this->assertStringNotContainsString( 'cooked-difficulty-level', $html );
    }

    public function test_revslider_alias_is_not_cast_to_int() {
        $GLOBALS['_cooked_test_shortcodes']['rev_slider'] = true;
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'revslider',
            'revslider' => 'test-slider',
        ];

        $output = $this->shortcodes->cooked_gallery_shortcode( [] );

        $this->assertStringContainsString( '[rev_slider alias="test-slider"]', $output );
        $this->assertStringNotContainsString( 'alias="0"', $output );
    }

    public function test_revslider_uses_sr7_shortcode_when_registered() {
        $GLOBALS['_cooked_test_shortcodes']['sr7'] = true;
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'revslider',
            'revslider' => 'test-slider',
        ];

        $output = $this->shortcodes->cooked_gallery_shortcode( [] );

        $this->assertStringContainsString( '[sr7 alias="test-slider"]', $output );
        $this->assertStringNotContainsString( '[rev_slider', $output );
    }

    public function test_third_party_gallery_renders_empty_without_shortcode() {
        $GLOBALS['recipe_settings']['gallery'] = [
            'type'   => 'envira',
            'envira' => 12,
        ];
        $this->assertSame( '', $this->shortcodes->cooked_gallery_shortcode( [] ) );

        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'soliloquy',
            'soliloquy' => 13,
        ];
        $this->assertSame( '', $this->shortcodes->cooked_gallery_shortcode( [] ) );

        $GLOBALS['recipe_settings']['gallery'] = [
            'type'      => 'revslider',
            'revslider' => 'test-slider',
        ];
        $this->assertSame( '', $this->shortcodes->cooked_gallery_shortcode( [] ) );
    }

    public function test_category_card_can_hide_the_recipe_count() {
        $GLOBALS['_cooked_test_terms'] = [
            (object) [
                'term_id'  => 3,
                'name'     => 'Dinner',
                'slug'     => 'dinner',
                'taxonomy' => 'cp_recipe_category',
                'parent'   => 0,
            ],
        ];

        $hidden = $this->shortcodes->cooked_recipe_card_shortcode( [ 'category' => '3', 'hide_total' => 'true' ] );
        $shown  = $this->shortcodes->cooked_recipe_card_shortcode( [ 'category' => '3', 'hide_total' => 'false' ] );

        $this->assertStringContainsString( 'Dinner', $hidden );
        $this->assertStringNotContainsString( 'cooked-recipe-card-author', $hidden );
        $this->assertStringNotContainsString( 'cooked-recipe-card-sep', $hidden );
        $this->assertStringContainsString( 'cooked-recipe-card-sep', $shown );
        $this->assertMatchesRegularExpression( '/cooked-recipe-card-author">\d+ Recipe/', $shown );
    }
}
