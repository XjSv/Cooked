<?php

class RecipesFiltersTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];
        unset( $GLOBALS['shortcode_tags'] );
        $GLOBALS['recipe_settings'] = [
            'id'        => 1,
            'title'     => 'Test Recipe',
            'nutrition' => [ 'servings' => 4 ],
        ];
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'title'          => 'Test Recipe',
            'nutrition'      => [ 'servings' => 4 ],
        ];
    }

    public function test_cooked_single_recipe_settings_can_add_a_key() {
        $settings = $this->with_filter(
            'cooked_single_recipe_settings',
            function ( $value, $post_id ) {
                $value['filtered'] = 'yes-' . $post_id;
                return $value;
            },
            function () {
                return Cooked_Recipes::get_settings( 1 );
            },
            2
        );

        $this->assertSame( 'yes-1', $settings['filtered'] );
        $this->assertSame( 1, $settings['id'] );
    }

    public function test_cooked_default_content_can_replace_layout() {
        $content = $this->with_filter(
            'cooked_default_content',
            function () {
                return '[cooked-filtered]';
            },
            function () {
                return Cooked_Recipes::default_content();
            }
        );

        $this->assertSame( '[cooked-filtered]', $content );
    }

    public function test_cooked_print_content_can_replace_layout() {
        $content = $this->with_filter(
            'cooked_print_content',
            function () {
                return '[cooked-print-filtered]';
            },
            function () {
                return Cooked_Recipes::print_content();
            }
        );

        $this->assertSame( '[cooked-print-filtered]', $content );
    }

    public function test_cooked_fsm_content_can_replace_layout() {
        $content = $this->with_filter(
            'cooked_fsm_content',
            function () {
                return '[cooked-fsm-filtered]';
            },
            function () {
                return Cooked_Recipes::fsm_content();
            }
        );

        $this->assertSame( '[cooked-fsm-filtered]', $content );
    }

    public function test_cooked_difficulty_levels_can_add_a_level() {
        $levels = $this->with_filter(
            'cooked_difficulty_levels',
            function ( $value ) {
                $value[4] = 'Expert';
                return $value;
            },
            function () {
                return Cooked_Recipes::difficulty_levels();
            }
        );

        $this->assertSame( 'Expert', $levels[4] );
    }

    public function test_cooked_gallery_types_can_add_a_type() {
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [
                'ID'         => 50,
                'post_title' => 'Custom Gallery Post',
            ],
        ];
        $GLOBALS['_cooked_test_titles'][50] = 'Custom Gallery Post';

        $types = $this->with_filter(
            'cooked_gallery_types',
            function ( $value ) {
                $value['custom'] = [
                    'title'          => 'Custom Gallery',
                    'required_class' => 'Cooked_Filter_Custom_Gallery',
                ];
                return $value;
            },
            function () {
                return Cooked_Recipes::gallery_types();
            }
        );

        $this->assertArrayHasKey( 'custom', $types );
        $this->assertSame( 'Custom Gallery', $types['custom']['title'] );
        $this->assertSame( 'Custom Gallery Post', $types['custom']['posts'][50] );
    }

    public function test_cooked_gallery_type_query_changes_wp_query_args() {
        $this->with_filter(
            'cooked_gallery_type_envira_query',
            function ( $args ) {
                $args['meta_key'] = 'filtered_gallery';
                return $args;
            },
            function () {
                Cooked_Recipes::gallery_types();
            }
        );

        $this->assertSame( 'filtered_gallery', $GLOBALS['_cooked_test_last_query']['meta_key'] );
    }

    public function test_cooked_gallery_types_accepts_a_class_list() {
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [
                'ID'         => 51,
                'post_title' => 'Lite Gallery Post',
            ],
        ];
        $GLOBALS['_cooked_test_titles'][51] = 'Lite Gallery Post';

        $types = $this->with_filter(
            'cooked_gallery_types',
            function ( $value ) {
                $value['lite_gallery'] = [
                    'title'          => 'Lite Gallery',
                    'required_class' => [ 'Cooked_Test_Missing_Gallery', 'Cooked_Test_Lite_Gallery' ],
                ];
                $value['missing_gallery'] = [
                    'title'          => 'Missing Gallery',
                    'required_class' => 'Cooked_Test_Missing_Gallery',
                ];
                return $value;
            },
            function () {
                return Cooked_Recipes::gallery_types();
            }
        );

        $this->assertArrayHasKey( 'lite_gallery', $types );
        $this->assertSame( 'Lite Gallery Post', $types['lite_gallery']['posts'][51] );
        $this->assertArrayNotHasKey( 'missing_gallery', $types );
    }

    public function test_gallery_types_keeps_a_detected_plugin_with_no_items() {
        $types = Cooked_Recipes::gallery_types();

        $this->assertArrayHasKey( 'envira', $types );
        $this->assertArrayNotHasKey( 'posts', $types['envira'] );
    }

    public function test_gallery_types_skips_revslider_without_legacy_api() {
        $types = Cooked_Recipes::gallery_types();

        $this->assertArrayNotHasKey( 'revslider', $types );
    }

    public function test_gallery_types_restores_global_post_after_inner_query() {
        $main_post = (object) [
            'ID'         => 10,
            'post_title' => 'Recipe Being Edited',
        ];
        $GLOBALS['post']     = $main_post;
        $GLOBALS['wp_query'] = (object) [
            'query' => [],
            'post'  => $main_post,
        ];
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [
                'ID'         => 50,
                'post_title' => 'Envira Gallery 50',
            ],
        ];
        $GLOBALS['_cooked_test_titles'][50] = 'Envira Gallery 50';

        Cooked_Recipes::gallery_types();

        $this->assertSame( 10, (int) $GLOBALS['post']->ID );
    }

    public function test_gallery_types_keeps_the_edited_recipe_as_the_current_post() {
        $recipe = (object) [
            'ID'         => 10,
            'post_title' => 'Recipe Being Edited',
        ];
        // The recipe editor sets $post without a post in the main query.
        $GLOBALS['post']                     = $recipe;
        $GLOBALS['wp_query']                 = new WP_Query();
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [
                'ID'         => 50,
                'post_title' => 'Envira Gallery 50',
            ],
        ];

        $types = Cooked_Recipes::gallery_types();

        $this->assertSame( [ 50 => 'Envira Gallery 50' ], $types['envira']['posts'] );
        $this->assertSame( $recipe, $GLOBALS['post'] );
    }

    public function test_servings_switcher_options_filter_adds_to_the_dropdown() {
        $html = $this->with_filter(
            'cooked_servings_switcher_options',
            function ( $value ) {
                $value['dozen'] = [ 'name' => 'Dozen Servings', 'value' => 12 ];
                return $value;
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Recipes::serving_size_switcher( 4 );
                    }
                );
            }
        );

        $this->assertStringContainsString( '<option value="12">Dozen Servings</option>', $html );
    }

    public function test_servings_dropdown_is_the_default_and_selects_the_current_servings() {
        $html = $this->capture_output(
            function () {
                Cooked_Recipes::serving_size_switcher( 4 );
            }
        );

        $this->assertStringNotContainsString( 'cooked-servings-stepper', $html );
        $this->assertMatchesRegularExpression( '/<select id="cooked-servings-changer(?:-\d+)?" name="servings" class="cooked-servings-changer">/', $html );
        $this->assertSame( 5, substr_count( $html, '<option ' ) );
        $this->assertStringContainsString( '<option value="4" selected>Default (4)</option>', $html );
    }

    public function test_servings_dropdown_lists_other_servings_from_the_address() {
        $GLOBALS['_cooked_test_query_vars']['servings'] = '7';

        $html = $this->capture_output(
            function () {
                Cooked_Recipes::serving_size_switcher( 4 );
            }
        );

        $this->assertStringContainsString( '<option value="7" selected>7</option>', $html );
        $this->assertSame( 1, substr_count( $html, ' selected' ) );
    }

    public function test_servings_below_zero_in_the_address_show_the_default() {
        $GLOBALS['_cooked_test_query_vars']['servings'] = '-2';

        foreach ( [ 'classic' => '<option value="4" selected>Default (4)</option>', 'modern' => 'value="4" min="1"' ] as $style => $expected ) {
            $html = $this->capture_output(
                function () use ( $style ) {
                    Cooked_Recipes::serving_size_switcher( 4, $style );
                }
            );

            $this->assertStringContainsString( $expected, $html );
            $this->assertStringNotContainsString( '>-2<', $html );
        }
    }

    public function test_servings_stepper_uses_servings_query_var() {
        $GLOBALS['_cooked_test_query_vars']['servings'] = '7';

        $html = $this->capture_output(
            function () {
                Cooked_Recipes::serving_size_switcher( 4, 'modern' );
            }
        );

        $this->assertStringContainsString( 'class="cooked-servings-stepper"', $html );
        $this->assertMatchesRegularExpression( '/<input type="number" id="cooked-servings-changer(?:-\d+)?" name="servings" class="cooked-servings-changer" value="7" min="1" step="1"/', $html );
        $this->assertStringContainsString( 'data-step="-1"', $html );
        $this->assertStringContainsString( 'data-step="1"', $html );
        $this->assertStringContainsString( 'Servings', $html );
        $this->assertStringNotContainsString( ' disabled', $html );
    }

    public function test_servings_stepper_disables_decrease_at_one() {
        $html = $this->capture_output(
            function () {
                Cooked_Recipes::serving_size_switcher( 1, 'modern' );
            }
        );

        $this->assertMatchesRegularExpression( '/data-step="-1"[^>]* disabled>/', $html );
        $this->assertStringContainsString( 'value="1"', $html );
    }

    public function test_servings_stepper_hidden_when_switcher_disabled() {
        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_servings_switcher' ];

        $html = $this->capture_output(
            function () {
                Cooked_Recipes::serving_size_switcher( 4, 'modern' );
            }
        );

        $this->assertStringNotContainsString( 'cooked-servings-stepper', $html );
        $this->assertStringContainsString( '<span>4</span>', $html );
    }

    public function test_modern_servings_use_the_people_icon() {
        $html = $this->capture_output(
            function () {
                Cooked_Recipes::serving_size_switcher( 4, 'modern' );
            }
        );

        $this->assertStringContainsString( 'cooked-icon-people', $html );
    }

    public function test_servings_toggle_offers_multipliers_and_checks_default() {
        $html = $this->capture_output(
            function () {
                Cooked_Recipes::servings_toggle( 4 );
            }
        );

        $this->assertStringContainsString( 'class="cooked-servings-toggle"', $html );
        $this->assertStringContainsString( '½×', $html );
        $this->assertStringContainsString( '3×', $html );
        $this->assertStringContainsString( 'value="2"', $html );
        $this->assertStringContainsString( 'value="12"', $html );
        $this->assertMatchesRegularExpression( '/value="" aria-label="4 Servings" checked="checked"/', $html );
        $this->assertSame( 1, substr_count( $html, 'checked="checked"' ) );
    }

    public function test_servings_toggle_checks_query_var_match() {
        $GLOBALS['_cooked_test_query_vars']['servings'] = '8';

        $html = $this->capture_output(
            function () {
                Cooked_Recipes::servings_toggle( 4 );
            }
        );

        $this->assertMatchesRegularExpression( '/value="8" aria-label="8 Servings" checked="checked"/', $html );
        $this->assertSame( 1, substr_count( $html, 'checked="checked"' ) );
    }

    public function test_servings_toggle_hidden_when_switcher_disabled() {
        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_servings_switcher' ];

        $html = $this->capture_output(
            function () {
                Cooked_Recipes::servings_toggle( 4 );
            }
        );

        $this->assertSame( '', $html );
    }

    public function test_cooked_ingredient_name_appears_in_html() {
        $html = $this->with_filter(
            'cooked_ingredient_name',
            function () {
                return 'Filtered Flour';
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Recipes::single_ingredient(
                            [
                                'name'        => 'Flour',
                                'amount'      => '1',
                                'measurement' => 'cup',
                            ]
                        );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'Filtered Flour', $html );
        $this->assertStringNotContainsString( '>Flour<', $html );
    }

    public function test_cooked_single_ingredient_html_can_replace_markup() {
        $html = $this->with_filter(
            'cooked_single_ingredient_html',
            function () {
                return '<div class="filtered-ingredient">X</div>';
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Recipes::single_ingredient(
                            [
                                'name'        => 'Flour',
                                'amount'      => '1',
                                'measurement' => 'cup',
                            ]
                        );
                    }
                );
            }
        );

        $this->assertSame( '<div class="filtered-ingredient">X</div>', $html );
    }

    public function test_cooked_direction_image_size_is_passed_to_attachment() {
        $this->with_filter(
            'cooked_direction_image_size',
            function () {
                return 'medium';
            },
            function () {
                $this->capture_output(
                    function () {
                        Cooked_Recipes::single_direction(
                            [
                                'content' => 'Mix',
                                'image'   => 15,
                            ],
                            1,
                            false,
                            1,
                            []
                        );
                    }
                );
            }
        );

        $this->assertSame( 'medium', $GLOBALS['_cooked_test_attachment_image_calls'][0]['size'] );
    }

    public function test_cooked_direction_image_html_can_rewrite_image() {
        $GLOBALS['_cooked_test_attachment_image_html'] = '<img src="orig.jpg">';

        $html = $this->with_filter(
            'cooked_direction_image_html',
            function () {
                return '<amp-img src="orig.jpg">';
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Recipes::single_direction(
                            [
                                'content' => 'Mix',
                                'image'   => 15,
                            ],
                            1,
                            false,
                            1,
                            [ 'amp' => true ]
                        );
                    }
                );
            }
        );

        $this->assertStringContainsString( '<amp-img src="orig.jpg">', $html );
        $this->assertStringNotContainsString( '<img src="orig.jpg">', $html );
    }

    public function test_cooked_sync_c2_recipe_settings_can_add_a_key() {
        $settings = $this->with_filter(
            'cooked_sync_c2_recipe_settings',
            function ( $value ) {
                $value['filtered'] = true;
                return $value;
            },
            function () {
                return Cooked_Recipes::sync_c2_recipe_settings( [], 1 );
            }
        );

        $this->assertTrue( $settings['filtered'] );
    }

    public function test_sort_value_without_an_order_sorts_descending() {
        $GLOBALS['_cooked_test_query_vars']['cooked_browse_sort_by'] = 'date';

        try {
            Cooked_Recipes::list_view( $this->list_view_atts() );
            $this->assertSame( 'date', $GLOBALS['recipe_args']['orderby'] );
            $this->assertSame( 'desc', $GLOBALS['recipe_args']['order'] );
        } finally {
            unset( $GLOBALS['_cooked_test_query_vars']['cooked_browse_sort_by'] );
        }
    }

    public function test_long_search_is_limited_to_ten_words() {
        $words = array_map(
            function ( $n ) {
                return 'word' . $n;
            },
            range( 1, 60 )
        );
        $GLOBALS['_cooked_test_query_vars']['cooked_search_s'] = implode( ' ', $words );

        Cooked_Recipes::list_view( $this->list_view_atts() );
        $args = $GLOBALS['recipe_args'];

        $this->assertCount( 10, array_filter( $args['meta_query'], 'is_array' ) );
        $this->assertSame( implode( ' ', array_slice( $words, 0, 10 ) ), $args['s'] );
        $this->assertSame( $args['s'], $args['_cooked_title'] );
    }

    /**
     * @dataProvider searched_texts
     */
    public function test_search_uses_the_text_as_typed( $typed, $text, $words ) {
        $GLOBALS['_cooked_test_query_vars']['cooked_search_s'] = $typed;

        Cooked_Recipes::list_view( $this->list_view_atts() );
        $args = $GLOBALS['recipe_args'];

        $this->assertSame( $text, $args['s'] );
        $this->assertSame( $text, $args['_cooked_title'] );
        $this->assertSame( $words, array_column( array_filter( $args['meta_query'], 'is_array' ), 'value' ) );
    }

    public function searched_texts() {
        return [
            'pretty URL'     => [ "shepherd's pie", "shepherd's pie", [ "shepherd's", 'pie' ] ],
            'encoded'        => [ 'shepherd%27s+pie', "shepherd's pie", [ "shepherd's", 'pie' ] ],
            'query string'   => [ "s\\'mores", "s'mores", [ "s'mores" ] ],
            'double quotes'  => [ '12" "deep" pizza', '12 deep pizza', [ '12', 'deep', 'pizza' ] ],
            'angle brackets' => [ '<30 minutes > fast', '30 minutes fast', [ '30', 'minutes', 'fast' ] ],
            'ampersand'      => [ 'mac & cheese', 'mac & cheese', [ 'mac', '&', 'cheese' ] ],
        ];
    }

    public function test_search_without_any_words_is_no_search() {
        $GLOBALS['_cooked_test_query_vars']['cooked_search_s'] = ' "+" ';

        Cooked_Recipes::list_view( $this->list_view_atts() );

        $this->assertArrayNotHasKey( 's', $GLOBALS['recipe_args'] );
        $this->assertArrayNotHasKey( 'meta_query', $GLOBALS['recipe_args'] );
    }

    public function test_repeated_search_words_are_looked_up_once() {
        $GLOBALS['_cooked_test_query_vars']['cooked_search_s'] = ' sweet and sweet chili ';

        Cooked_Recipes::list_view( $this->list_view_atts() );
        $args = $GLOBALS['recipe_args'];

        $this->assertSame( [ 'sweet', 'and', 'chili' ], array_column( array_filter( $args['meta_query'], 'is_array' ), 'value' ) );
        $this->assertSame( 'sweet and sweet chili', $args['_cooked_title'] );
    }

    public function test_filter_terms_are_found_with_at_most_two_queries() {
        foreach ( [ 5 => 'soup', 6 => '2024', 7 => 'salad' ] as $id => $slug ) {
            $GLOBALS['_cooked_test_terms'][] = (object) [
                'term_id'  => $id,
                'name'     => $slug,
                'slug'     => $slug,
                'taxonomy' => 'cp_recipe_category',
            ];
        }
        $GLOBALS['_cooked_test_get_terms_calls'] = 0;

        $ids = Cooked_Recipes::existing_term_ids( 'cp_recipe_category', 'salad, 2024,5,unknown,soup,' . implode( ',', range( 1000, 2500 ) ) );

        $this->assertSame( [ 7, 6, 5 ], $ids );
        $this->assertSame( 2, $GLOBALS['_cooked_test_get_terms_calls'] );
        $this->assertSame( [], Cooked_Recipes::existing_term_ids( 'cp_recipe_category', implode( ',', range( 1000, 1099 ) ) . ',soup' ) );
    }

    public function test_cooked_browse_sorting_types_appear_in_search_box() {
        $html = $this->with_filter(
            'cooked_browse_sorting_types',
            function ( $value ) {
                $value['rating_desc'] = [
                    'slug' => 'rating_desc',
                    'name' => 'Highest Rated',
                ];
                return $value;
            },
            function () {
                $GLOBALS['recipe_args'] = [ 'orderby' => 'date', 'order' => 'desc' ];
                return $this->capture_output(
                    function () {
                        echo Cooked_Recipes::recipe_search_box(
                            [
                                'hide_sorting' => false,
                                'hide_browse'  => true,
                                'compact'      => false,
                            ]
                        );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'Highest Rated', $html );
        $this->assertStringContainsString( 'rating_desc', $html );
    }

    public function test_cooked_recipe_query_args_changes_wp_query() {
        $this->with_filter(
            'cooked_recipe_query_args',
            function ( $args ) {
                $args['meta_key'] = 'filtered_key';
                return $args;
            },
            function () {
                Cooked_Recipes::list_view( $this->list_view_atts() );
            }
        );

        $this->assertSame( 'filtered_key', $GLOBALS['_cooked_test_last_query']['meta_key'] );
    }

    public function test_cooked_recipe_public_query_filters_changes_wp_query() {
        $this->with_filter(
            'cooked_recipe_public_query_filters',
            function ( $args ) {
                $args['post_status'] = 'private';
                return $args;
            },
            function () {
                Cooked_Recipes::list_view( $this->list_view_atts() );
            }
        );

        $this->assertSame( 'private', $GLOBALS['_cooked_test_last_query']['post_status'] );
    }

    public function test_cooked_tax_query_filter_is_applied_to_query() {
        $this->with_filter(
            'cooked_tax_query_filter',
            function ( $tax_query ) {
                $tax_query[] = [
                    'taxonomy' => 'cp_recipe_category',
                    'field'    => 'slug',
                    'terms'    => [ 'filtered-cat' ],
                ];
                return $tax_query;
            },
            function () {
                Cooked_Recipes::list_view( $this->list_view_atts() );
            }
        );

        $this->assertSame( 'filtered-cat', $GLOBALS['_cooked_test_last_query']['tax_query'][0]['terms'][0] );
    }

    public function test_cooked_recipe_list_style_receives_layout_and_sets_style() {
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [
                'ID'           => 1,
                'post_title'   => 'Test Recipe',
                'post_excerpt' => 'A short excerpt',
                'post_author'  => 1,
                'post_status'  => 'publish',
                'post_type'    => 'cp_recipe',
            ],
        ];

        $received = null;
        $html     = $this->with_filter(
            'cooked_recipe_list_style',
            function ( $style, $layout ) use ( &$received ) {
                $received = $layout;
                return [ 'sentinel' => 'Cooked_Filter_List_Renderer' ];
            },
            function () {
                return Cooked_Recipes::list_view(
                    $this->list_view_atts(
                        [
                            'layout'     => 'custom-layout',
                            'search'     => false,
                            'pagination' => false,
                        ]
                    )
                );
            },
            2
        );

        $this->assertSame( 'custom-layout', $received );
        $this->assertStringContainsString( 'sentinel-list-style', $html );
        $this->assertStringContainsString( 'cooked-recipe-sentinel', $html );
    }

    public function test_cooked_active_taxonomies_rewrites_numeric_term_to_slug() {
        $GLOBALS['pagenow'] = 'edit.php';
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 9,
            'name'     => 'Soup',
            'slug'     => 'soup',
            'taxonomy' => 'cp_recipe_tag',
            'ID'       => 9,
        ];

        $query = new WP_Query();
        $query->query_vars['post_type'] = 'cp_recipe';
        $query->query_vars['cp_recipe_tag'] = 9;

        $this->with_filter(
            'cooked_active_taxonomies',
            function () {
                return [ 'cp_recipe_tag' ];
            },
            function () use ( $query ) {
                $recipes = new Cooked_Recipes();
                $recipes->custom_taxonomy_in_query( $query );
            }
        );

        $this->assertSame( 'soup', $query->query_vars['cp_recipe_tag'] );
    }

    public function test_cooked_pagination_style_and_args_change_output() {
        $GLOBALS['current_recipe_page'] = 1;
        $GLOBALS['atts'] = [];
        $query = new WP_Query();
        $query->max_num_pages = 4;

        $html = $this->with_filter(
            'cooked_pagination_args',
            function ( $args ) {
                $args['prev_text'] = 'FILTER_PREV';
                return $args;
            },
            function () use ( $query ) {
                return Cooked_Recipes::pagination( $query, [] );
            }
        );

        $this->assertSame( 'FILTER_PREV', $GLOBALS['_cooked_test_paginate_args']['prev_text'] );
        $this->assertStringContainsString( 'page-numbers', $html );
    }

    public function test_cooked_pagination_style_can_swap_renderer() {
        $GLOBALS['current_recipe_page'] = 1;
        $GLOBALS['atts'] = [];
        $query = new WP_Query();
        $query->max_num_pages = 4;

        $html = $this->with_filter(
            'cooked_pagination_style',
            function () {
                return [ 'numbered_pagination' => 'Cooked_Recipes' ];
            },
            function () use ( $query ) {
                return Cooked_Recipes::pagination( $query, [] );
            }
        );

        $this->assertStringContainsString( 'cooked-pagination-numbered', $html );
    }

    private function title_search_where( $query ) {
        new Cooked_Recipes();

        $sql = apply_filters( 'get_meta_sql', [ 'where' => ' AND extra_clause' ], [], 'post', 'wp_posts', 'ID', $query );

        return $sql['where'];
    }

    public function test_cooked_query_where_filter_changes_meta_sql() {
        $where = $this->with_filter(
            'cooked_query_where_filter',
            function () {
                return "wp_posts.post_title like '%FILTERED%'";
            },
            function () {
                return $this->title_search_where( new WP_Query( [ '_cooked_title' => 'pasta', 'meta_query' => [ 'settings' ] ] ) );
            }
        );

        $this->assertStringContainsString( 'FILTERED', $where );
    }

    public function test_title_search_without_other_conditions_is_valid_sql() {
        new Cooked_Recipes();
        $query = new WP_Query( [ '_cooked_title' => 'pasta', 'meta_query' => [ 'settings' ] ] );
        $sql   = apply_filters( 'get_meta_sql', [ 'where' => '' ], [], 'post', 'wp_posts', 'ID', $query );

        $this->assertSame( " AND ( wp_posts.post_title LIKE '%pasta%' ) ", $sql['where'] );
    }

    public function test_title_search_uses_like_placeholder_with_esc_like() {
        $where = $this->title_search_where( new WP_Query( [ '_cooked_title' => 'pasta_bowl%', 'meta_query' => [ 'settings' ] ] ) );

        $this->assertStringNotContainsString( '%%%s%%', $where );
        $this->assertStringContainsString( "LIKE '%pasta\\_bowl\\%%'", $where );
        $this->assertStringContainsString( 'extra_clause', $where );
    }

    public function test_every_title_search_in_a_request_matches_titles() {
        $soup  = $this->title_search_where( new WP_Query( [ '_cooked_title' => 'soup', 'meta_query' => [ 'settings' ] ] ) );
        $pasta = $this->title_search_where( new WP_Query( [ '_cooked_title' => 'pasta', 'meta_query' => [ 'settings' ] ] ) );

        $this->assertStringContainsString( "LIKE '%soup%'", $soup );
        $this->assertStringContainsString( "LIKE '%pasta%'", $pasta );
        $this->assertStringNotContainsString( 'soup', $pasta );
    }

    public function test_title_search_leaves_other_meta_queries_alone() {
        $this->title_search_where( new WP_Query( [ '_cooked_title' => 'soup', 'meta_query' => [ 'settings' ] ] ) );

        $this->assertSame( ' AND extra_clause', $this->title_search_where( new WP_Query( [ 'meta_query' => [ 'other' ] ] ) ) );
        $this->assertSame( ' AND extra_clause', $this->title_search_where( new WP_Query( [ '_cooked_title' => 'soup', 'post__in' => [ 1 ], 'meta_key' => '_views' ] ) ) );
        $this->assertSame( ' AND extra_clause', $this->title_search_where( null ) );
    }

    public function test_cooked_recipe_content_filter_changes_singular_content() {
        $GLOBALS['_cooked_content_unfiltered'] = false;
        $GLOBALS['_cooked_test_is_singular'] = true;
        $GLOBALS['_cooked_test_queried_object_id'] = 22;
        $this->recipe_post();
        $GLOBALS['wp_embed'] = new class {
            public function autoembed( $content ) {
                return $content;
            }
        };
        $GLOBALS['_cooked_test_post_meta'][22]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'title'          => 'Test Recipe',
            'content'        => '[cooked-ingredients]',
            'nutrition'      => [ 'servings' => 1 ],
        ];

        $recipes = new Cooked_Recipes();
        $filtered = $this->with_filter(
            'cooked_recipe_content_filter',
            function () {
                return 'FILTERED_RECIPE_CONTENT';
            },
            function () use ( $recipes ) {
                return $recipes->recipe_template( 'original' );
            }
        );

        $this->assertSame( 'FILTERED_RECIPE_CONTENT', $filtered );
    }

    public function test_cooked_term_name_appears_in_taxonomy_list() {
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 5,
            'name'     => 'Desserts',
            'slug'     => 'desserts',
            'taxonomy' => 'cp_recipe_category',
        ];

        $html = $this->with_filter(
            'cooked_term_name',
            function () {
                return 'Filtered Desserts';
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Taxonomies::single_taxonomy_block( 5, 'list' );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'Filtered Desserts', $html );
        $this->assertStringNotContainsString( '>Desserts<', $html );
    }

    public function test_print_view_keeps_a_password_protected_recipe_closed() {
        $GLOBALS['_cooked_test_is_singular']       = true;
        $GLOBALS['_cooked_test_password_required'] = true;
        $GLOBALS['_cooked_test_queried_object_id'] = 12;
        $_GET['print']                             = '1';

        $recipes = ( new ReflectionClass( Cooked_Recipes::class ) )->newInstanceWithoutConstructor();

        ob_start();
        $result = $recipes->print_recipe_template();
        $output = ob_get_clean();

        // It returns to the normal page (which asks for the password) instead of printing and exiting.
        $this->assertNull( $result );
        $this->assertSame( '', $output );
    }

    public function test_browse_query_drops_shortcode_injection_term() {
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $GLOBALS['wp_query'] = (object) [
            'query' => [
                'cp_recipe_category' => 'x][caption id="1"]text[/caption]',
            ],
        ];
        $GLOBALS['shortcode_tags']['cooked-categories'] = function () {
            throw new \RuntimeException( 'Shortcode callback should not run for an unknown term.' );
        };

        $html = Cooked_Recipes::list_view(
            $this->list_view_atts(
                [
                    'search'     => false,
                    'pagination' => false,
                ]
            )
        );

        $this->assertArrayNotHasKey( 'tax_query', $GLOBALS['_cooked_test_last_query'] );
        $this->assertStringNotContainsString( '[caption', $html );
        $this->assertStringNotContainsString( 'child_of', $html );
    }

    public function test_browse_query_keeps_existing_slug_and_id_as_term_id() {
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 5,
            'name'     => 'Desserts',
            'slug'     => 'desserts',
            'taxonomy' => 'cp_recipe_category',
        ];
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 7,
            'name'     => 'Soups',
            'slug'     => 'soups',
            'taxonomy' => 'cp_recipe_category',
        ];
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 4,
            'name'     => 'Year',
            'slug'     => '2024',
            'taxonomy' => 'cp_recipe_category',
        ];

        $GLOBALS['wp_query'] = (object) [
            'query' => [ 'cp_recipe_category' => 'desserts' ],
        ];
        Cooked_Recipes::list_view(
            $this->list_view_atts(
                [
                    'search'     => false,
                    'pagination' => false,
                ]
            )
        );
        $this->assertSame( 'term_id', $GLOBALS['_cooked_test_last_query']['tax_query'][0]['field'] );
        $this->assertSame( [ 5 ], $GLOBALS['_cooked_test_last_query']['tax_query'][0]['terms'] );

        $GLOBALS['wp_query'] = (object) [
            'query' => [ 'cp_recipe_category' => '7' ],
        ];
        Cooked_Recipes::list_view(
            $this->list_view_atts(
                [
                    'search'     => false,
                    'pagination' => false,
                ]
            )
        );
        $this->assertSame( 'term_id', $GLOBALS['_cooked_test_last_query']['tax_query'][0]['field'] );
        $this->assertSame( [ 7 ], $GLOBALS['_cooked_test_last_query']['tax_query'][0]['terms'] );

        $GLOBALS['wp_query'] = (object) [
            'query' => [ 'cp_recipe_category' => '2024' ],
        ];
        Cooked_Recipes::list_view(
            $this->list_view_atts(
                [
                    'search'     => false,
                    'pagination' => false,
                ]
            )
        );
        $this->assertSame( [ 4 ], $GLOBALS['_cooked_test_last_query']['tax_query'][0]['terms'] );
    }

    public function test_browse_query_keeps_only_existing_terms_from_a_list() {
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 5,
            'name'     => 'Desserts',
            'slug'     => 'desserts',
            'taxonomy' => 'cp_recipe_category',
        ];
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 8,
            'name'     => 'Soups',
            'slug'     => 'soups',
            'taxonomy' => 'cp_recipe_category',
        ];
        $GLOBALS['wp_query'] = (object) [
            'query' => [ 'cp_recipe_category' => 'desserts,missing,soups' ],
        ];

        Cooked_Recipes::list_view(
            $this->list_view_atts(
                [
                    'search'     => false,
                    'pagination' => false,
                ]
            )
        );

        $this->assertSame( 'term_id', $GLOBALS['_cooked_test_last_query']['tax_query'][0]['field'] );
        $this->assertSame( [ 5, 8 ], $GLOBALS['_cooked_test_last_query']['tax_query'][0]['terms'] );
    }

    public function test_browse_child_terms_call_shortcode_callback_with_term_id() {
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $GLOBALS['_cooked_test_terms'][] = (object) [
            'term_id'  => 5,
            'name'     => 'Desserts',
            'slug'     => 'desserts',
            'taxonomy' => 'cp_recipe_category',
        ];
        $received = null;
        $GLOBALS['shortcode_tags']['cooked-categories'] = function ( $atts ) use ( &$received ) {
            $received = $atts['child_of'];
            return 'CHILD_TERMS';
        };
        $GLOBALS['wp_query'] = (object) [
            'query' => [ 'cp_recipe_category' => 'desserts' ],
        ];

        $html = Cooked_Recipes::list_view(
            $this->list_view_atts(
                [
                    'search'     => false,
                    'pagination' => false,
                ]
            )
        );

        $this->assertSame( 5, $received );
        $this->assertStringContainsString( 'CHILD_TERMS', $html );
        $this->assertStringNotContainsString( 'child_of=', $html );
    }

    public function test_search_form_keeps_the_author_filter() {
        $form = function () {
            echo Cooked_Recipes::recipe_search_box( [ 'hide_browse' => true ] );
        };
        $this->assertStringNotContainsString( 'name="recipe_author"', $this->capture_output( $form ) );

        $GLOBALS['_cooked_test_query_vars']['recipe_author'] = 'jane';
        $this->assertStringContainsString( '<input type="hidden" name="recipe_author" value="jane">', $this->capture_output( $form ) );
    }

    public function test_search_keeps_a_sort_by_a_named_meta_clause() {
        $GLOBALS['_cooked_test_query_posts'] = [ (object) [ 'ID' => 8, 'post_title' => 'Soup' ] ];
        $rating                              = [
            'relation'      => 'OR',
            'rating_exists' => [ 'key' => '_recipe_rating', 'compare' => 'EXISTS' ],
            'rating'        => [ 'key' => '_recipe_rating', 'compare' => 'NOT EXISTS' ],
        ];
        $search = [
            'relation' => 'AND',
            [ 'key' => '_recipe_settings', 'value' => 'soup', 'compare' => 'LIKE' ],
        ];
        $args   = [
            'post_type'     => 'cp_recipe',
            's'             => 'soup',
            '_cooked_title' => 'soup',
            'meta_query'    => [ 'relation' => 'AND', $search, $rating ],
            'orderby'       => [ 'rating' => 'desc' ],
        ];

        Cooked_Recipes::get( $args );
        $query = $GLOBALS['_cooked_test_last_query'];
        $this->assertSame( [ 8 ], $query['post__in'] );
        $this->assertSame( $rating, $query['meta_query'] );
        $this->assertArrayNotHasKey( '_cooked_title', $query );

        // The search conditions are left out when they share a group with the sort clause.
        $args['meta_query'] = [ 'relation' => 'AND', 'rating' => $rating['rating_exists'], $search[0] ];
        Cooked_Recipes::get( $args );
        $this->assertSame( [ 'relation' => 'AND', 'rating' => $rating['rating_exists'] ], $GLOBALS['_cooked_test_last_query']['meta_query'] );

        $args['orderby'] = 'date';
        Cooked_Recipes::get( $args );
        $this->assertArrayNotHasKey( 'meta_query', $GLOBALS['_cooked_test_last_query'] );
    }

    private function search_posts( $search, $caps = [], $meta_query = null, $extra = [] ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $cap ) use ( $caps ) {
            return in_array( $cap, $caps, true );
        };
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [ 'ID' => 21, 'post_title' => 'Tomato soup', 'post_type' => 'cp_recipe', 'post_password' => '', 'post_author' => '2' ],
            (object) [ 'ID' => 22, 'post_title' => 'Beef stew', 'post_type' => 'cp_recipe', 'post_password' => '', 'post_author' => '2' ],
        ];
        $GLOBALS['_cooked_test_query_posts'] = array_merge( $GLOBALS['_cooked_test_query_posts'], $extra );
        foreach ( $GLOBALS['_cooked_test_query_posts'] as $post ) {
            $GLOBALS['_cooked_test_posts'][ $post->ID ] = $post;
        }

        Cooked_Recipes::get(
            [
                'post_type'     => 'cp_recipe',
                's'             => $search,
                '_cooked_title' => $search,
                'meta_query'    => $meta_query ?? [ [ 'key' => '_recipe_settings', 'value' => $search, 'compare' => 'LIKE' ] ],
            ],
            false,
            true
        );

        return $GLOBALS['_cooked_test_last_query'];
    }

    public function test_search_finds_protected_recipes_for_recipe_editors() {
        $this->assertFalse( $this->search_posts( 'soup' )['has_password'] );
        $this->assertArrayNotHasKey( 'has_password', $this->search_posts( 'soup', [ 'edit_cooked_recipes', 'approve_cooked_recipes' ] ) );
        $this->assertArrayNotHasKey( 'has_password', $this->search_posts( 'soup', [ 'edit_others_posts' ] ) );
    }

    public function test_search_finds_only_your_own_protected_recipes() {
        $protected = [
            (object) [ 'ID' => 23, 'post_title' => 'Mine', 'post_type' => 'cp_recipe', 'post_password' => 'x', 'post_author' => '1' ],
            (object) [ 'ID' => 24, 'post_title' => 'Theirs', 'post_type' => 'cp_recipe', 'post_password' => 'x', 'post_author' => '2' ],
        ];

        $GLOBALS['_cooked_test_logged_in'] = true;

        $author = $this->search_posts( 'soup', [ 'edit_cooked_recipes' ], null, $protected );
        $this->assertArrayNotHasKey( 'has_password', $author );
        $this->assertSame( [ 21, 22, 23 ], $author['post__in'] );

        $editor = $this->search_posts( 'soup', [ 'edit_others_posts' ], null, $protected );
        $this->assertSame( [ 21, 22, 23, 24 ], $editor['post__in'] );
    }

    public function test_search_without_settings_conditions_skips_the_settings_search() {
        foreach ( [ [], [ 'relation' => 'AND' ] ] as $meta_query ) {
            $GLOBALS['_cooked_test_query_count'] = 0;
            $this->search_posts( 'soup', [], $meta_query );
            $this->assertSame( 2, $GLOBALS['_cooked_test_query_count'] );
        }

        $GLOBALS['_cooked_test_query_count'] = 0;
        $this->search_posts( 'soup' );
        $this->assertSame( 3, $GLOBALS['_cooked_test_query_count'] );
    }

    public function test_guest_recipe_search_uses_the_title_filter() {
        global $wpdb;
        $wpdb->queries = [];

        $this->with_filter(
            'cooked_query_where_filter',
            function ( $where ) {
                return $where . " OR wp_posts.post_name = 'filtered'";
            },
            function () {
                return $this->search_posts( 'soup' );
            }
        );

        $this->assertStringContainsString( "( wp_posts.post_title LIKE '%soup%' OR wp_posts.post_name = 'filtered' ) AS title_match", implode( "\n", $wpdb->queries ) );
    }

    public function test_search_leaves_out_members_only_recipes() {
        $GLOBALS['_cooked_test_members_only'] = [ 22 ];
        $this->assertSame( [ 21 ], $this->search_posts( 'paprika' )['post__in'] );

        $GLOBALS['_cooked_test_logged_in'] = true;
        $this->assertSame( [ 21 ], $this->search_posts( 'paprika' )['post__in'] );
    }

    public function test_membership_filter_restricts_a_recipe() {
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $seen = [];

        $this->with_filter(
            'cooked_membership_restricted',
            function ( $restricted, $post, $user_id ) use ( &$seen ) {
                $seen[] = [ $restricted, $post->ID, $user_id ];
                return 22 === $post->ID && 5 !== $user_id;
            },
            function () {
                $this->assertSame( [ 21 ], $this->search_posts( 'paprika' )['post__in'] );
                $this->assertFalse( Cooked_Recipes::visitor_can_view( 22 ) );
                $this->assertFalse( Cooked_Recipes::membership_restricted( 22, 5 ) );
            }
        );

        $this->assertContains( [ false, 22, 0 ], $seen );
        $this->assertContains( [ false, 22, 5 ], $seen );
        $this->assertTrue( Cooked_Recipes::visitor_can_view( 22 ) );
    }

    public function test_membership_filter_can_open_a_restricted_recipe() {
        $GLOBALS['_cooked_test_members_only'] = [ 22 ];

        $this->with_filter(
            'cooked_membership_restricted',
            function () {
                return false;
            },
            function () {
                $this->assertFalse( Cooked_Recipes::membership_restricted( 22 ) );
            }
        );
        $this->assertTrue( Cooked_Recipes::membership_restricted( 22 ) );
    }

    /**
     * @dataProvider recipe_statuses
     */
    public function test_recipe_status_is_readable( $status, $can_read, $expected ) {
        $checks = [];

        $GLOBALS['_cooked_test_posts'][22]              = clone get_post( 22 );
        $GLOBALS['_cooked_test_posts'][22]->post_status = $status;
        $GLOBALS['_cooked_test_current_user_can']       = function ( ...$check ) use ( &$checks, $can_read ) {
            $checks[] = $check;
            return $can_read;
        };

        $this->assertSame( $expected, Cooked_Recipes::status_is_readable( 22 ) );
        $this->assertSame( $expected, Cooked_Recipes::status_is_readable( get_post( 22 ), 5 ) );
        $this->assertSame( 'publish' === $status ? [] : [ [ 'read_post', 22 ], [ 'read_post', 22 ] ], $checks );
    }

    public function recipe_statuses() {
        return [
            'published for a guest'      => [ 'publish', false, true ],
            'private for a guest'        => [ 'private', false, false ],
            'private for an editor'      => [ 'private', true, true ],
            'draft for a guest'          => [ 'draft', false, false ],
            'unknown status for a guest' => [ 'missing', false, false ],
        ];
    }

    public function test_membership_message_works_without_woocommerce_memberships() {
        $this->assertStringContainsString( 'members only', Cooked_Recipes::membership_message( 22 ) );

        $this->with_filter(
            'cooked_membership_message',
            function ( $message, $post ) {
                return 'Join to see recipe ' . $post->ID;
            },
            function () {
                $this->assertSame( 'Join to see recipe 22', Cooked_Recipes::membership_message( 22 ) );
            }
        );
    }

    public function test_search_finds_members_only_recipes_by_title() {
        $GLOBALS['_cooked_test_members_only'] = [ 22 ];
        $GLOBALS['_cooked_test_get_col']      = function ( $query ) {
            return false !== strpos( $query, 'post_title LIKE' ) ? [ '22' ] : [];
        };
        $GLOBALS['wpdb']->queries = [];

        $this->assertSame( [ 21, 22 ], $this->search_posts( 'STEW  beef' )['post__in'] );
        $this->assertStringContainsString( "post_title LIKE '%STEW%' AND post_title LIKE '%beef%'", end( $GLOBALS['wpdb']->queries ) );
    }

    public function test_search_checks_a_limited_number_of_recipes_for_membership() {
        $checked = [];
        add_filter(
            'cooked_membership_search_limit',
            function () {
                return 1;
            }
        );

        $this->with_filter(
            'cooked_membership_restricted',
            function ( $restricted, $post ) use ( &$checked ) {
                $checked[] = $post->ID;
                return false;
            },
            function () {
                $this->assertSame( [ 21 ], $this->search_posts( 'paprika' )['post__in'] );
            }
        );

        $this->assertSame( [ 21 ], $checked );
    }

    private function use_membership_rules( $rules ) {
        $GLOBALS['_cooked_test_wc_memberships'] = new class( $rules ) {
            private $rules;

            public function __construct( $rules ) {
                $this->rules = $rules;
            }

            public function get_rules_instance() {
                return $this;
            }

            public function get_rules( $args ) {
                return [ 'rule_type' => 'content_restriction' ] === $args ? $this->rules : false;
            }
        };
    }

    private function membership_rule( $type, $name ) {
        return new class( $type, $name ) {
            private $type;
            private $name;

            public function __construct( $type, $name ) {
                $this->type = $type;
                $this->name = $name;
            }

            public function get_content_type() {
                return $this->type;
            }

            public function get_content_type_name() {
                return $this->name;
            }
        };
    }

    public function test_search_finds_every_recipe_when_no_membership_rule_covers_recipes() {
        $extra = [];
        foreach ( range( 101, 1300 ) as $id ) {
            $extra[] = (object) [ 'ID' => $id, 'post_title' => 'Recipe', 'post_type' => 'cp_recipe', 'post_password' => '', 'post_author' => '2' ];
        }

        foreach ( [ [], [ $this->membership_rule( 'post_type', 'post' ) ] ] as $rules ) {
            $this->use_membership_rules( $rules );
            $this->assertCount( 1202, $this->search_posts( 'paprika', [], null, $extra )['post__in'] );
            $this->assertSame( ' AND x', Cooked_Recipes::hide_restricted_matches( ' AND x', new WP_Query( [ 's' => 'paprika', 'post_type' => 'cp_recipe' ] ) ) );
        }

        $this->use_membership_rules( [ $this->membership_rule( 'post_type', 'cp_recipe' ) ] );
        $this->assertCount( 1000, $this->search_posts( 'paprika', [], null, $extra )['post__in'] );
    }

    public function test_search_checks_recipes_when_a_membership_rule_may_cover_them() {
        $GLOBALS['_cooked_test_members_only'] = [ 22 ];

        $may_cover = [
            'no answer'      => false,
            'unknown rule'   => [ (object) [] ],
            'recipe rule'    => [ $this->membership_rule( 'post_type', 'post' ), $this->membership_rule( 'post_type', 'cp_recipe' ) ],
            'taxonomy rule'  => [ $this->membership_rule( 'taxonomy', 'cp_recipe_category' ) ],
        ];
        foreach ( $may_cover as $name => $rules ) {
            $this->use_membership_rules( $rules );
            $this->assertSame( [ 21 ], $this->search_posts( 'paprika' )['post__in'], $name );
        }

        // Another plugin can restrict recipes without any rule.
        $this->use_membership_rules( [] );
        $this->restrict_all(
            function () {
                $this->assertSame( [ 0 ], $this->search_posts( 'paprika' )['post__in'] );
            }
        );
    }

    public function test_search_drops_settings_matches_when_the_guest_query_fails() {
        $GLOBALS['wpdb']->last_error = "Unknown column 'mt1.meta_value'";
        try {
            $method = new ReflectionMethod( 'Cooked\\Recipe\\Recipes', 'without_guest_matches' );
            $method->setAccessible( true );
            $args = [ 'meta_query' => [ [ 'key' => '_recipe_settings', 'value' => 'ana@example.com', 'compare' => 'LIKE' ] ] ];

            $this->assertSame( [], $method->invoke( null, [ 21, 22 ], $args ) );
            $GLOBALS['wpdb']->last_error = '';
            $this->assertSame( [ 21, 22 ], $method->invoke( null, [ 21, 22 ], $args ) );
        } finally {
            $GLOBALS['wpdb']->last_error = '';
        }
    }

    private function restrict_all( $run ) {
        $this->with_filter(
            'cooked_membership_restricted',
            function () {
                return true;
            },
            $run
        );
    }

    private function recipe_post( $type = 'cp_recipe' ) {
        $post            = new WP_Post();
        $post->ID        = 22;
        $post->post_type = $type;
        $GLOBALS['post'] = $post;

        return $post;
    }

    public function test_members_only_recipe_text_is_hidden_outside_the_recipe_page() {
        $post                                     = $this->recipe_post();
        $recipes                                  = new Cooked_Recipes();
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };

        $this->assertSame( 'Mix it', $recipes->recipe_template( 'Mix it' ) );
        $this->assertSame( 'Tasty', Cooked_Recipes::hide_restricted_excerpt( 'Tasty', $post ) );

        $this->restrict_all(
            function () use ( $recipes, $post ) {
                $this->assertStringContainsString( 'members only', $recipes->recipe_template( 'Mix it' ) );
                $this->assertStringNotContainsString( 'Mix it', $recipes->recipe_template( 'Mix it' ) );
                $this->assertSame( '', Cooked_Recipes::hide_restricted_excerpt( 'Tasty', $post ) );

                $page = $this->recipe_post( 'page' );
                $this->assertSame( 'Mix it', $recipes->recipe_template( 'Mix it' ) );
                $this->assertSame( 'Tasty', Cooked_Recipes::hide_restricted_excerpt( 'Tasty', $page ) );
            }
        );
        unset( $GLOBALS['post'] );
    }

    private function restrict_recipe( $recipe_id, $run ) {
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $this->with_filter(
            'cooked_membership_restricted',
            function ( $restricted, $post ) use ( $recipe_id ) {
                return $recipe_id === $post->ID;
            },
            $run
        );
    }

    private function core_search( $vars ) {
        $GLOBALS['_cooked_test_query_posts'] = [ 21, 22 ];

        return Cooked_Recipes::hide_restricted_matches( ' AND (words) ', new WP_Query( $vars ) );
    }

    public function test_wordpress_search_leaves_out_members_only_recipes() {
        $this->assertSame( ' AND (words) ', $this->core_search( [ 's' => 'paprika', 'post_type' => 'cp_recipe' ] ) );

        $this->restrict_recipe(
            22,
            function () {
                $this->assertStringEndsWith( "post_type <> 'cp_recipe' OR wp_posts.ID IN ( 21 ) ) ", $this->core_search( [ 's' => 'paprika', 'post_type' => [ 'post', 'cp_recipe' ] ] ) );
                $this->assertStringContainsString( 'IN ( 21 )', $this->core_search( [ 's' => 'paprika', 'post_type' => 'any' ] ) );
                $this->assertSame( ' AND (words) ', $this->core_search( [ 's' => 'paprika', 'post_type' => 'post' ] ) );
                $this->assertSame( ' AND (words) ', $this->core_search( [ 's' => 'paprika', 'post_type' => 'cp_recipe', 'cooked_membership_checked' => true ] ) );

                $GLOBALS['_cooked_test_get_col'] = function ( $query ) {
                    return false !== strpos( $query, 'post_title LIKE' ) ? [ '22' ] : [];
                };
                $this->assertStringContainsString( 'IN ( 21,22 )', $this->core_search( [ 's' => 'stew', 'post_type' => 'cp_recipe' ] ) );
                $this->assertStringContainsString( 'IN ( 21 )', $this->core_search( [ 's' => 'stew beef', 'sentence' => '1', 'post_type' => 'cp_recipe' ] ) );
            }
        );
    }

    public function test_wordpress_search_by_column_keeps_title_matches() {
        $this->restrict_recipe(
            22,
            function () {
                $GLOBALS['_cooked_test_get_col'] = function ( $query ) {
                    return false !== strpos( $query, "post_title LIKE '%stew%'" ) ? [ '22' ] : [];
                };
                $search = function ( $text, $columns, $vars = [] ) {
                    return $this->core_search( array_merge( [ 's' => $text, 'search_columns' => $columns, 'post_type' => 'cp_recipe' ], $vars ) );
                };

                $this->assertStringContainsString( 'IN ( 21,22 )', $search( 'stew', [ 'post_title' ] ) );
                $this->assertStringContainsString( 'IN ( 21,22 )', $search( 'stew', 'post_title' ) );
                $this->assertStringContainsString( 'IN ( 21,22 )', $search( 'stew', [ 'post_title', 'post_content' ] ) );
                $this->assertStringContainsString( 'IN ( 21 )', $search( 'paprika', [ 'post_title', 'post_content' ] ) );
                $this->assertStringContainsString( 'IN ( 21 )', $search( 'stew', [ 'post_content' ] ) );
                $this->assertStringContainsString( 'IN ( 21 )', $search( 'stew', [ 'post_title' ], [ 'exact' => true ] ) );
            }
        );
    }

    public function test_wordpress_search_check_keeps_the_query_arguments() {
        $this->restrict_recipe(
            22,
            function () {
                $this->core_search(
                    [
                        's'              => 'paprika',
                        'post_type'      => 'any',
                        'post_status'    => 'publish',
                        'lang'           => 'fr',
                        'feed'           => 'rss2',
                        'nopaging'       => false,
                        'posts_per_page' => 10,
                        'paged'          => 2,
                    ]
                );
                $args = $GLOBALS['_cooked_test_last_query'];

                $this->assertSame( 'fr', $args['lang'] );
                $this->assertSame( 'publish', $args['post_status'] );
                $this->assertSame( 'cp_recipe', $args['post_type'] );
                $this->assertSame( -1, $args['posts_per_page'] );
                $this->assertTrue( $args['nopaging'] );
                $this->assertSame( '', $args['feed'] );
                $this->assertTrue( $args['cooked_membership_checked'] );
            }
        );
    }

    public function test_editors_search_members_only_recipes() {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) {
            return 'edit_others_posts' === $capability;
        };
        $this->restrict_all(
            function () {
                $this->assertSame( ' AND (words) ', $this->core_search( [ 's' => 'paprika', 'post_type' => 'cp_recipe' ] ) );
            }
        );
    }

    public function test_users_who_can_edit_a_recipe_are_never_restricted() {
        $GLOBALS['_cooked_test_logged_in']        = true;
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability, ...$args ) {
            return 'edit_post' === $capability && 22 === $args[0];
        };

        $this->restrict_all(
            function () {
                $this->assertFalse( Cooked_Recipes::membership_restricted( 22 ) );
                $this->assertTrue( Cooked_Recipes::membership_restricted( 21 ) );
                $this->assertTrue( Cooked_Recipes::membership_restricted( 22, 0 ) );
            }
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_memberships_message_is_used_only_when_memberships_restricts() {
        eval( 'class WC_Memberships_User_Messages { public static function get_message_html( $code, $args ) { return "content_delayed" === $code ? "Starts " . $args["access_time"] : "Buy a plan"; } }' );

        $this->assertStringContainsString( 'members only', Cooked_Recipes::membership_message( 22 ) );
        $GLOBALS['_cooked_test_members_only'] = [ 22 ];
        $this->assertSame( 'Buy a plan', Cooked_Recipes::membership_message( 22 ) );

        $start                                = time() + 1000;
        $GLOBALS['_cooked_test_logged_in']    = true;
        $GLOBALS['_cooked_test_access_start'] = $start;
        $this->assertSame( 'Starts ' . $start, Cooked_Recipes::membership_message( 22 ) );
    }

    public function test_users_without_a_membership_see_unrestricted_recipes() {
        $GLOBALS['_cooked_test_members_only']     = [ 22 ];
        $GLOBALS['_cooked_test_members']          = [ 5 ];
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };

        $this->assertFalse( Cooked_Recipes::membership_restricted( 21, 4 ) );
        $this->assertTrue( Cooked_Recipes::membership_restricted( 22, 4 ) );
        $this->assertFalse( Cooked_Recipes::membership_restricted( 22, 5 ) );
        $this->assertFalse( Cooked_Recipes::membership_restricted( 21, 0 ) );
        $this->assertTrue( Cooked_Recipes::membership_restricted( 22, 0 ) );
    }

    public function test_elementor_recipe_keeps_the_members_only_message() {
        $GLOBALS['_cooked_test_post_meta'][22]['_elementor_edit_mode'] = 'builder';
        $GLOBALS['_cooked_test_current_user_can']                      = function () {
            return false;
        };
        $elementor = new Cooked\Integrations\Elementor();

        $this->assertSame( 'Layout', $elementor->elementor_filter( 'Message', 'Layout', 22, '' ) );
        $this->restrict_all(
            function () use ( $elementor ) {
                $this->assertSame( 'Message', $elementor->elementor_filter( 'Message', 'Layout', 22, '' ) );
            }
        );
    }

    public function test_direction_video_url_needs_a_video() {
        $GLOBALS['_cooked_test_videos'] = [ 20 ];

        $this->assertNotSame( '', Cooked_Recipes::direction_video_url( '20' ) );
        $this->assertSame( '', Cooked_Recipes::direction_video_url( 21 ) );
        $this->assertSame( '', Cooked_Recipes::direction_video_url( [ 20 ] ) );
    }

    public function test_search_with_only_members_only_matches_finds_nothing() {
        $GLOBALS['_cooked_test_members_only'] = [ 21, 22 ];
        $query                                = $this->search_posts( 'paprika' );

        $this->assertSame( [ 0 ], $query['post__in'] );
        $this->assertArrayNotHasKey( 's', $query );
        $this->assertArrayNotHasKey( 'meta_query', $query );
    }

    private function filter_markup( $query, $taxonomy = 'cp_recipe_category' ) {
        $GLOBALS['_cooked_test_terms'] = [ (object) [ 'term_id' => 5, 'name' => 'Desserts', 'slug' => 'desserts', 'taxonomy' => $taxonomy, 'parent' => 0 ] ];
        $GLOBALS['wp_query']           = (object) [ 'query' => $query ];
        $GLOBALS['recipe_args']        = [
            'tax_query' => [
                'relation' => 'AND',
                [ 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => [ 5 ] ],
            ],
        ];

        $markup = [
            'chips' => Cooked_Recipes::filter_chips( $GLOBALS['recipe_args'], [ 'search' => 'true' ] ),
            'form'  => Cooked_Recipes::recipe_search_box( [ 'hide_browse' => true ] ),
            'boxes' => Cooked_Recipes::recipe_search_box( [] ),
        ];
        unset( $GLOBALS['recipe_args'] );

        return $markup;
    }

    public function test_default_filters_can_be_turned_off() {
        $GLOBALS['_cooked_settings'] = [
            'recipe_taxonomies'                 => [ 'cp_recipe_category' ],
            'browse_page'                       => 1,
            'browse_default_cp_recipe_category' => 5,
        ];

        $default = $this->filter_markup( [] );
        $this->assertStringContainsString( 'cooked_show_all=1', $default['chips'] );
        $this->assertStringContainsString( 'data-term="desserts"', $default['chips'] );
        $this->assertStringNotContainsString( 'data-cooked-filter-chip', $default['chips'] );
        $this->assertStringNotContainsString( 'name="cp_recipe_category"', $default['form'] );
        $this->assertStringNotContainsString( 'name="cooked_show_all"', $default['form'] );
        $this->assertStringContainsString( 'value="desserts">', $default['boxes'] );
        $this->assertStringContainsString( 'cooked-filter-all-hidden', $default['boxes'] );
        $this->assertStringContainsString( '<span class="cooked-field-title">Desserts</span>', $default['boxes'] );

        $chosen = $this->filter_markup( [ 'cooked_category_filter' => [ 'desserts' ] ] );
        $this->assertStringContainsString( 'data-cooked-filter-chip data-taxonomy="cp_recipe_category"', $chosen['chips'] );
        $this->assertStringNotContainsString( 'cooked_show_all', $chosen['chips'] );
        $this->assertStringContainsString( 'name="cp_recipe_category" value="5"', $chosen['form'] );
        $this->assertStringContainsString( 'value="desserts" checked', $chosen['boxes'] );
        $this->assertStringNotContainsString( 'cooked-filter-all-hidden', $chosen['boxes'] );

        $_GET['cooked_show_all'] = '1';
        try {
            $cleared = $this->filter_markup( [ 'cooked_category_filter' => [ 'desserts' ] ] );
            $this->assertStringContainsString( 'cooked_show_all=1', $cleared['chips'] );
            $this->assertStringContainsString( 'name="cooked_show_all" value="1"', $cleared['form'] );
        } finally {
            unset( $_GET['cooked_show_all'] );
        }
    }

    public function test_default_category_is_skipped_once_the_visitor_removed_it() {
        $GLOBALS['_cooked_settings'] = [ 'browse_default_cp_recipe_category' => 5 ];
        $recipes                     = ( new ReflectionClass( 'Cooked_Recipes' ) )->newInstanceWithoutConstructor();

        $GLOBALS['recipe_query'] = [];
        $recipes->check_recipe_query();
        $this->assertSame( 5, $GLOBALS['recipe_query']['cp_recipe_category'] );

        $_GET['cooked_show_all'] = '1';
        try {
            $GLOBALS['recipe_query'] = [];
            $recipes->check_recipe_query();
            $this->assertFalse( $GLOBALS['recipe_query']['cp_recipe_category'] );
        } finally {
            unset( $_GET['cooked_show_all'], $GLOBALS['recipe_query'] );
        }
    }

    public function test_a_cuisine_chip_names_the_term_of_the_hidden_field() {
        $GLOBALS['_cooked_settings'] = [ 'recipe_taxonomies' => [ 'cp_recipe_cuisine' ], 'browse_page' => 1 ];
        $GLOBALS['_cooked_test_queried_object_id'] = 1;

        $markup = $this->filter_markup( [ 'cp_recipe_cuisine' => 'desserts' ], 'cp_recipe_cuisine' );

        $this->assertStringContainsString( '<input type="hidden" name="cp_recipe_cuisine" value="5">', $markup['form'] );
        $this->assertStringContainsString( 'data-term-id="5"', $markup['chips'] );
    }

    public function test_a_chip_link_keeps_the_searched_text() {
        $GLOBALS['_cooked_settings'] = [ 'recipe_taxonomies' => [ 'cp_recipe_category' ], 'browse_page' => 1 ];

        $GLOBALS['_cooked_test_query_vars']['cooked_search_s'] = "mom\\'s mac & cheese";

        $chips = $this->filter_markup( [ 'cooked_category_filter' => [ 'desserts' ] ] )['chips'];
        $this->assertStringContainsString( 'cooked_search_s=mom%27s%20mac%20%26%20cheese"', $chips );
    }

    public function test_shortcode_filters_are_not_offered_for_removal() {
        $GLOBALS['_cooked_settings'] = [ 'recipe_taxonomies' => [ 'cp_recipe_cuisine' ], 'browse_page' => 1 ];

        $GLOBALS['_cooked_test_queried_object_id'] = 1;
        $this->assertSame( '', $this->filter_markup( [], 'cp_recipe_cuisine' )['chips'] );
        $this->assertStringContainsString( 'data-term="desserts"', $this->filter_markup( [ 'cp_recipe_cuisine' => 'desserts' ], 'cp_recipe_cuisine' )['chips'] );

        $GLOBALS['_cooked_test_queried_object_id'] = 2;
        $this->assertSame( '', $this->filter_markup( [], 'cp_recipe_cuisine' )['chips'] );
        $this->assertStringContainsString( 'data-term="desserts"', $this->filter_markup( [ 'cp_recipe_cuisine' => 'desserts' ], 'cp_recipe_cuisine' )['chips'] );
    }

    public function test_a_chip_link_keeps_the_filter_of_the_list_itself() {
        $GLOBALS['_cooked_test_queried_object_id'] = 2;
        $this->list_filters( [ 'category' => 'desserts' ], [ 'cp_recipe_cuisine' => 'italian' ] );

        $this->assertSame( 1, substr_count( $this->list_html, 'class="cooked-filter-chip"' ) );
        $this->assertMatchesRegularExpression( '/class="cooked-filter-chip" href="[^"]*cooked_category_filter=desserts[^>]*data-term="italian"/', $this->list_html );
    }

    /**
     * The terms each taxonomy of a recipe list is filtered by. Mains (5) is the default category.
     */
    private function list_filters( $atts, $requested = [], $callback = null ) {
        $term = function ( $id, $slug, $taxonomy ) {
            return (object) [ 'term_id' => $id, 'name' => ucfirst( $slug ), 'slug' => $slug, 'taxonomy' => $taxonomy, 'parent' => 0 ];
        };
        $GLOBALS['_cooked_test_terms'] = [
            $term( 5, 'mains', 'cp_recipe_category' ),
            $term( 6, 'desserts', 'cp_recipe_category' ),
            $term( 7, 'italian', 'cp_recipe_cuisine' ),
        ];
        $GLOBALS['_cooked_settings']   = [
            'recipe_taxonomies'                 => [ 'cp_recipe_category', 'cp_recipe_cuisine' ],
            'browse_page'                       => 1,
            'browse_default_cp_recipe_category' => 5,
        ];
        $GLOBALS['wp_query']           = (object) [ 'query' => $requested ];

        $recipes = ( new ReflectionClass( 'Cooked_Recipes' ) )->newInstanceWithoutConstructor();
        add_action( 'cooked_check_recipe_query', [ $recipes, 'check_recipe_query' ] );
        $list = function () use ( $atts ) {
            return Cooked_Recipes::list_view( $this->list_view_atts( $atts ) );
        };

        try {
            $this->list_html = $callback ? $this->with_filter( 'cooked_tax_query_filter', $callback, $list ) : $list();
        } finally {
            remove_action( 'cooked_check_recipe_query', [ $recipes, 'check_recipe_query' ] );
        }

        return $GLOBALS['recipe_args']['tax_query'] ?? [];
    }

    private $list_html = '';

    public function test_a_list_category_replaces_the_default_and_stays_with_chosen_filters() {
        $terms = function ( $tax_query ) {
            return array_column( $tax_query, 'terms', 'taxonomy' );
        };

        $this->assertSame( [ 'cp_recipe_category' => [ 5 ] ], $terms( $this->list_filters( [] ) ) );

        $this->assertSame( [ 'cp_recipe_category' => [ 'desserts' ] ], $terms( $this->list_filters( [ 'category' => 'desserts' ] ) ) );
        $this->assertStringNotContainsString( 'cooked_show_all', $this->list_html );

        $both = $this->list_filters( [ 'category' => 'desserts' ], [ 'cp_recipe_cuisine' => 'italian' ] );
        $this->assertSame( 'AND', $both['relation'] );
        $this->assertEquals( [ 'cp_recipe_category' => [ 'desserts' ], 'cp_recipe_cuisine' => [ 7 ] ], $terms( $both ) );

        // The links of other categories still open them on the browse page.
        $this->assertSame( [ 'cp_recipe_category' => [ 5 ] ], $terms( $this->list_filters( [ 'category' => 'desserts' ], [ 'cp_recipe_category' => 'mains' ] ) ) );

        $this->assertSame( [ 'cp_recipe_category' => [ 'desserts' ] ], $terms( $this->list_filters( [ 'category' => 'desserts' ], [ 'cp_recipe_category' => 'unknown' ] ) ) );
    }

    public function test_only_chosen_and_default_filters_are_removable() {
        $removable = function ( $atts, $requested = [] ) {
            $this->list_filters( $atts, $requested );
            // The list reloads the settings once it is rendered.
            $GLOBALS['_cooked_settings']['browse_default_cp_recipe_category'] = 5;

            return array_values( array_filter( [ 'cp_recipe_category', 'cp_recipe_cuisine' ], [ 'Cooked_Recipes', 'is_removable_filter' ] ) );
        };

        $this->assertSame( [ 'cp_recipe_category' ], $removable( [] ) );
        $this->assertSame( [], $removable( [ 'category' => 'desserts' ] ) );
        $this->assertSame( [ 'cp_recipe_category', 'cp_recipe_cuisine' ], $removable( [ 'category' => 'desserts' ], [ 'cp_recipe_category' => 'mains', 'cp_recipe_cuisine' => 'italian' ] ) );
    }

    public function test_a_lists_own_filter_sent_back_by_its_form_is_not_removable() {
        $chips = function ( $atts, $requested, $callback = null ) {
            $this->list_filters( $atts, $requested, $callback );
            preg_match_all( '/class="cooked-filter-chip"[^>]*data-term="([^"]+)"/', $this->list_html, $found );

            return $found[1];
        };
        $own   = [ 'category' => 'desserts' ];

        $this->assertSame( [], $chips( $own, [ 'cooked_category_filter' => [ 'desserts' ] ] ) );
        $this->assertSame( [], $chips( $own, [ 'cp_recipe_category' => '6' ] ) );
        $this->assertSame( [ 'italian' ], $chips( $own, [ 'cooked_category_filter' => [ 'desserts' ], 'cp_recipe_cuisine' => 'italian' ] ) );
        $this->assertSame( [], $chips( [ 'category' => 'mains,desserts' ], [ 'cooked_category_filter' => [ 'desserts', 'mains' ] ] ) );

        // These choices change the list, so they can be removed.
        $this->assertSame( [ 'mains' ], $chips( $own, [ 'cooked_category_filter' => [ 'mains' ] ] ) );
        $this->assertSame( [ 'mains', 'desserts' ], $chips( $own, [ 'cooked_category_filter' => [ 'mains', 'desserts' ] ] ) );
        $this->assertSame( [ 'desserts' ], $chips( [ 'category' => 'mains,desserts' ], [ 'cooked_category_filter' => [ 'desserts' ] ] ) );

        $either = function () {
            return [
                'relation' => 'OR',
                [ 'taxonomy' => 'cp_recipe_category', 'field' => 'slug', 'terms' => [ 'desserts' ] ],
                [ 'taxonomy' => 'cp_recipe_cuisine', 'field' => 'slug', 'terms' => [ 'italian' ] ],
            ];
        };
        $this->assertSame( [ 'desserts' ], $chips( [], [ 'cooked_category_filter' => [ 'desserts' ] ], $either ) );
    }

    public function test_a_lists_only_own_category_is_ticked_but_cannot_be_unticked() {
        $GLOBALS['_cooked_test_do_shortcode'] = static function () {
            return Cooked_Recipes::recipe_search_box();
        };
        $GLOBALS['_cooked_test_queried_object_id'] = 2;

        // The ticked and the locked categories, and whether "Clear filters" shows.
        $state = function ( $atts, $requested = [], $is_singular = true ) {
            $GLOBALS['_cooked_test_is_singular'] = $is_singular;
            $this->list_filters( $atts, $requested );
            preg_match_all( '/value="([^"]+)" checked/', $this->list_html, $ticked );
            preg_match_all( '/value="([^"]+)"[^>]* aria-disabled="true"/', $this->list_html, $locked );
            $this->assertStringContainsString( 'cooked-filter-all', $this->list_html );

            return [ $ticked[1], $locked[1], false === strpos( $this->list_html, 'cooked-filter-all-hidden' ) ];
        };
        $own   = [ 'category' => 'desserts' ];

        $this->assertSame( [ [ 'desserts' ], [ 'desserts' ], false ], $state( $own ) );
        $this->assertSame( [ [ 'desserts' ], [ 'desserts' ], false ], $state( $own, [ 'cooked_category_filter' => [ 'desserts' ] ] ) );

        // With another category, unticking the list's own changes the list.
        $this->assertSame( [ [ 'mains', 'desserts' ], [], true ], $state( $own, [ 'cooked_category_filter' => [ 'mains', 'desserts' ] ] ) );
        $this->assertSame( [ [ 'mains' ], [], true ], $state( $own, [ 'cooked_category_filter' => [ 'mains' ] ] ) );

        // Unticking one of several own categories narrows the list.
        $this->assertSame( [ [ 'mains', 'desserts' ], [], false ], $state( [ 'category' => 'mains,desserts' ] ) );

        // These forms open the Browse page, where the category can be removed.
        $this->assertSame( [ [ 'desserts' ], [], true ], $state( $own, [], false ) );
        $GLOBALS['_cooked_test_is_singular'] = true;
        $this->assertSame( 0, Cooked_Recipes::locked_term_id( 'cp_recipe_category' ) );

        $GLOBALS['_cooked_test_queried_object_id'] = 1;
        $this->assertSame( [ [], [], false ], $state( $own ) );
        $this->assertSame( [ [ 'desserts' ], [], true ], $state( $own, [ 'cooked_category_filter' => [ 'desserts' ] ] ) );

        unset( $GLOBALS['_cooked_test_do_shortcode'] );
    }

    public function test_a_list_prints_the_default_filters_it_uses() {
        $this->list_filters( [ 'search' => 'false' ] );
        $this->assertStringContainsString( ' data-cooked-default-filters="' . esc_attr( '{"cp_recipe_category":"mains"}' ) . '"', $this->list_html );
        $this->assertStringNotContainsString( 'cooked-filter-chip', $this->list_html );

        $without = [
            [ [ 'category' => 'desserts' ], [] ],
            [ [ 'browse_defaults' => false ], [] ],
            [ [], [ 'cp_recipe_category' => 'mains' ] ],
        ];
        foreach ( $without as list( $atts, $requested ) ) {
            $this->list_filters( $atts, $requested );
            $this->assertStringContainsString( 'data-cooked-results', $this->list_html );
            $this->assertStringNotContainsString( 'data-cooked-default-filters', $this->list_html );
        }
    }

    public function test_a_list_gives_its_filters_to_a_search_form_printed_before_it() {
        $printed = new ReflectionProperty( 'Cooked_Recipes', 'search_box_printed' );
        $printed->setAccessible( true );
        $state = function ( $is_printed, $page_id, $search = 'false' ) use ( $printed ) {
            $printed->setValue( null, $is_printed );
            $GLOBALS['_cooked_test_queried_object_id'] = $page_id;
            $this->list_filters( [ 'search' => $search ], [ 'cp_recipe_cuisine' => 'italian' ] );

            return preg_match( '/<template data-cooked-search-state>.*<\/template>/s', $this->list_html, $match ) ? $match[0] : '';
        };

        try {
            $this->assertStringContainsString( '<input type="hidden" name="cp_recipe_cuisine" value="7">', $state( true, 1 ) );
            $this->assertSame( '', $state( false, 1 ) );
            $this->assertSame( '', $state( true, 2 ) );
            $this->assertSame( '', $state( true, 1, 'true' ) );
        } finally {
            $printed->setValue( null, false );
        }
    }

    public function test_a_list_can_be_shown_without_the_browse_defaults() {
        $this->assertSame( [], $this->list_filters( [ 'browse_defaults' => false ] ) );
    }

    public function test_filters_added_by_code_stay_with_chosen_filters() {
        $exclusion = [ 'taxonomy' => 'cp_recipe_category', 'terms' => [ 6 ], 'operator' => 'NOT IN' ];
        $tax_query = $this->list_filters(
            [],
            [ 'cp_recipe_category' => 'mains' ],
            function ( $tax_query ) use ( $exclusion ) {
                $tax_query[] = $exclusion;
                return $tax_query;
            }
        );
        $this->assertSame( [ 5 ], $tax_query[0]['terms'] );
        $this->assertSame( $exclusion, $tax_query[1] );

        $either    = [
            'relation' => 'OR',
            [ 'taxonomy' => 'cp_recipe_category', 'terms' => [ 6 ] ],
            [ 'taxonomy' => 'cp_recipe_diet', 'terms' => [ 8 ] ],
        ];
        $tax_query = $this->list_filters(
            [],
            [ 'cp_recipe_cuisine' => 'italian' ],
            function () use ( $either ) {
                return $either;
            }
        );
        $this->assertSame( 'AND', $tax_query['relation'] );
        $this->assertSame( [ 7 ], $tax_query[0]['terms'] );
        $this->assertSame( $either, $tax_query[1] );
    }

    public function test_a_nested_filter_added_by_code_replaces_the_default() {
        $either = [
            'relation' => 'OR',
            [ 'taxonomy' => 'cp_recipe_category', 'terms' => [ 6 ] ],
            [ 'taxonomy' => 'cp_recipe_cuisine', 'terms' => [ 7 ] ],
        ];
        $add    = function ( $clause ) {
            return function ( $tax_query ) use ( $clause ) {
                $tax_query[] = $clause;
                return $tax_query;
            };
        };

        $this->assertSame( [ $either ], $this->list_filters( [], [], $add( $either ) ) );

        $chosen = $this->list_filters( [], [ 'cp_recipe_category' => 'mains' ], $add( $either ) );
        $this->assertSame( [ 5 ], $chosen[0]['terms'] );
        $this->assertSame( $either, $chosen[1] );

        // A group that only leaves recipes out keeps the default.
        $exclusion = [ [ 'taxonomy' => 'cp_recipe_category', 'terms' => [ 6 ], 'operator' => 'NOT IN' ] ];
        $tax_query = $this->list_filters( [], [], $add( $exclusion ) );
        $this->assertSame( [ 5 ], $tax_query[0]['terms'] );
        $this->assertSame( $exclusion, $tax_query[1] );
    }

    public function test_the_single_direction_html_filter() {
        $output = $this->with_filter(
            'cooked_single_direction_html',
            static fn( $html, $dir, $number ) => '<li data-number="' . $number . '">' . $html . '</li>',
            fn() => $this->capture_output(
                static function () {
                    Cooked_Recipes::single_direction( [ 'content' => 'Mix well' ], 3 );
                }
            )
        );

        $this->assertStringStartsWith( '<li data-number="3"><div', $output );
        $this->assertStringContainsString( 'Mix well', $output );
        $this->assertStringEndsWith( '</div></li>', $output );
    }

    public function test_search_options_set_to_false_are_off() {
        $shortcodes = ( new ReflectionClass( 'Cooked_Shortcodes' ) )->newInstanceWithoutConstructor();
        $off        = $shortcodes->cooked_search_shortcode( [ 'compact' => 'false', 'hide_browse' => 'false', 'hide_sorting' => 'false', 'inline_browse' => 'false' ] );
        $on         = $shortcodes->cooked_search_shortcode( [ 'compact' => 'true', 'hide_browse' => 'true', 'hide_sorting' => 'true' ] );
        $default    = $shortcodes->cooked_search_shortcode( [] );

        foreach ( [ 'cooked-search-compact', 'cooked-search-no-browse', 'cooked-search-no-sorting' ] as $class ) {
            $this->assertStringNotContainsString( $class, $off );
            $this->assertStringNotContainsString( $class, $default );
            $this->assertStringContainsString( $class, $on );
        }
    }
}

class Envira_Gallery {}

class Cooked_Test_Lite_Gallery {}

class RevSlider {}

class Cooked_Filter_Custom_Gallery {}

class Cooked_Filter_List_Renderer {
    public static function list_style_sentinel( $atts ) {
        echo '<div class="sentinel-list-style"></div>';
    }
}
