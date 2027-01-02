<?php

class Cooked_Filter_Template_List_Renderer {
    public static function list_style_sentinel( $atts ) {
        echo '<div class="sentinel-list-style"></div>';
    }
}

class TemplateFiltersTest extends FilterTestCase {

    protected function seed_recipe( $post_id = 1 ) {
        $GLOBALS['post'] = (object) [
            'ID'           => $post_id,
            'post_title'   => 'Test Recipe',
            'post_excerpt' => '',
            'post_author'  => 1,
            'post_status'  => 'publish',
            'post_type'    => 'cp_recipe',
        ];
        $GLOBALS['_cooked_test_posts'][ $post_id ] = $GLOBALS['post'];
        $GLOBALS['_cooked_test_post_meta'][ $post_id ]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'id'             => $post_id,
            'title'          => 'Test Recipe',
            'content'        => '<p>[cooked-ingredients]</p>Visible copy',
            'excerpt'        => 'A short excerpt',
            'nutrition'      => [ 'servings' => 4 ],
        ];
        $GLOBALS['_cooked_test_query_posts'] = [ $GLOBALS['post'] ];
        $GLOBALS['recipe'] = [
            'id'      => $post_id,
            'title'   => 'Test Recipe',
            'excerpt' => 'A short excerpt',
            'author'  => [ 'name' => 'Test Author' ],
        ];
        $GLOBALS['recipe_settings'] = $GLOBALS['_cooked_test_post_meta'][ $post_id ]['_recipe_settings'];
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'author', 'excerpt' ];
    }

    public function test_cooked_pre_recipe_content_and_recipe_content_on_nonsingular_path() {
        $this->seed_recipe();
        $GLOBALS['_cooked_test_is_singular'] = false;
        $GLOBALS['_cooked_test_is_feed']     = false;

        $html = $this->with_filter(
            'cooked_pre_recipe_content',
            function ( $content ) {
                return $content . '<p>PRE_FILTER</p>';
            },
            function () {
                return $this->with_filter(
                    'cooked_recipe_content',
                    function ( $content ) {
                        return $content . '<p>CONTENT_FILTER</p>';
                    },
                    function () {
                        return $this->capture_output(
                            function () {
                                $recipe_seo_content = '';
                                include COOKED_DIR . 'templates/front/recipe.php';
                            }
                        );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'PRE_FILTER', $html );
        $this->assertStringContainsString( 'CONTENT_FILTER', $html );
        $this->assertStringNotContainsString( '[cooked-ingredients]', $html );
    }

    public function test_cooked_author_template_override_replaces_author_heading() {
        $this->seed_recipe();
        $GLOBALS['recipes']             = [ [ 'id' => 1, 'title' => 'Test Recipe' ] ];
        $GLOBALS['recipe_args']         = [ 'author' => 1 ];
        $GLOBALS['current_recipe_page'] = 1;
        $GLOBALS['list_id_counter']     = 0;
        $GLOBALS['atts']                = $this->list_view_atts(
            [
                'search'     => false,
                'pagination' => false,
            ]
        );

        $html = $this->with_filter(
            'cooked_author_template_override',
            function () {
                return '<div class="author-override">Filtered Author</div>';
            },
            function () {
                return $this->capture_output(
                    function () {
                        include COOKED_DIR . 'templates/front/recipe-list.php';
                    }
                );
            }
        );

        $this->assertStringContainsString( 'Filtered Author', $html );
        $this->assertStringNotContainsString( 'Recipes by', $html );
    }

    public function test_cooked_recipe_list_style_changes_list_markup() {
        $this->seed_recipe();
        $GLOBALS['recipes']             = [ [ 'id' => 1, 'title' => 'Test Recipe' ] ];
        $GLOBALS['recipe_args']         = [];
        $GLOBALS['current_recipe_page'] = 1;
        $GLOBALS['list_id_counter']     = 0;
        $GLOBALS['atts']                = $this->list_view_atts(
            [
                'search'     => false,
                'pagination' => false,
                'layout'     => 'grid',
            ]
        );

        $html = $this->with_filter(
            'cooked_recipe_list_style',
            function () {
                return [ 'sentinel' => 'Cooked_Filter_Template_List_Renderer' ];
            },
            function () {
                return $this->capture_output(
                    function () {
                        include COOKED_DIR . 'templates/front/recipe-list.php';
                    }
                );
            }
        );

        $this->assertStringContainsString( 'sentinel-list-style', $html );
        $this->assertStringContainsString( 'cooked-recipe-sentinel', $html );
    }

    public function test_recipe_list_prints_the_count_of_the_page_and_the_total() {
        $this->seed_recipe();
        $query              = new WP_Query();
        $query->found_posts = 30;
        $recipe             = [ 'id' => 1, 'title' => 'Test Recipe' ];

        $this->assertStringContainsString( 'data-cooked-recipe-count="2" data-cooked-recipe-total="30"', $this->recipe_list_html( [ $recipe, $recipe, 'raw' => $query ], 'true' ) );
        $this->assertStringContainsString( 'data-cooked-recipe-count="2" data-cooked-recipe-total="2"', $this->recipe_list_html( [ $recipe, $recipe, 'raw' => $query ], 'false' ) );
        $this->assertStringContainsString( 'data-cooked-recipe-count="2" data-cooked-recipe-total="2"', $this->recipe_list_html( [ $recipe, $recipe ] ) );
        $this->assertStringContainsString( 'data-cooked-recipe-count="0" data-cooked-recipe-total="0"', $this->recipe_list_html( null ) );

        // A query that does not count its matches.
        $query->found_posts = 0;
        $this->assertStringContainsString( 'data-cooked-recipe-count="2" data-cooked-recipe-total="2"', $this->recipe_list_html( [ $recipe, $recipe, 'raw' => $query ], 'true' ) );
    }

    private function recipe_list_html( $recipes, $pagination = 'false' ) {
        $GLOBALS['recipes']             = $recipes;
        $GLOBALS['recipe_args']         = [];
        $GLOBALS['current_recipe_page'] = 1;
        $GLOBALS['list_id_counter']     = 0;
        $GLOBALS['atts']                = $this->list_view_atts(
            [
                'search'     => false,
                'pagination' => $pagination,
                'layout'     => 'grid',
            ]
        );

        return $this->capture_output(
            function () {
                include COOKED_DIR . 'templates/front/recipe-list.php';
            }
        );
    }

    public function test_cooked_single_recipe_classes_appear_on_card() {
        $this->seed_recipe();
        $GLOBALS['recipe_classes'] = false;

        $html = $this->with_filter(
            'cooked_single_recipe_classes',
            function ( $classes ) {
                $classes[] = 'filtered-recipe-class';
                return $classes;
            },
            function () {
                return $this->capture_output(
                    function () {
                        include COOKED_DIR . 'templates/front/recipe-single.php';
                    }
                );
            }
        );

        $this->assertStringContainsString( 'filtered-recipe-class', $html );
    }

    public function test_recipe_card_shows_the_author() {
        $this->seed_recipe();
        $GLOBALS['recipe_classes'] = false;

        $html = $this->capture_output(
            function () {
                include COOKED_DIR . 'templates/front/recipe-single.php';
            }
        );

        $this->assertStringContainsString( '<strong>Test Author</strong>', $html );
    }

    public function test_recipe_card_without_an_author_shows_no_byline() {
        $this->seed_recipe();
        $GLOBALS['recipe_classes']   = false;
        $GLOBALS['recipe']['author'] = false;

        $html = $this->capture_output(
            function () {
                include COOKED_DIR . 'templates/front/recipe-single.php';
            }
        );

        $this->assertStringNotContainsString( 'cooked-recipe-card-author', $html );
        $this->assertStringContainsString( 'Test Recipe', $html );
    }

    public function test_cooked_welcome_banner_img_changes_src() {
        $html = $this->with_filter(
            'cooked_welcome_banner_img',
            function () {
                return 'http://example.com/filtered-banner.png';
            },
            function () {
                return $this->capture_output(
                    function () {
                        include COOKED_DIR . 'templates/admin/frame/welcome.php';
                    }
                );
            }
        );

        $this->assertStringContainsString( 'http://example.com/filtered-banner.png', $html );
    }

    private function excerpt_outputs() {
        $GLOBALS['recipe_classes'] = false;

        return [
            'template' => $this->capture_output(
                function () {
                    $args = [ 'hide_excerpt' => false ];
                    include COOKED_DIR . 'templates/front/recipe-single.php';
                }
            ),
            'card'     => (string) Cooked_Recipes::card( 1 ),
            'meta'     => $this->capture_output( [ 'Cooked_Post_Types', 'cooked_meta_tags' ] ),
        ];
    }

    public function test_members_only_recipe_hides_its_excerpt() {
        $this->seed_recipe();
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];

        foreach ( $this->excerpt_outputs() as $name => $html ) {
            $this->assertStringContainsString( 'A short excerpt', $html, $name );
        }

        $GLOBALS['_cooked_test_members_only']     = [ 1 ];
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        foreach ( $this->excerpt_outputs() as $name => $html ) {
            $this->assertStringNotContainsString( 'A short excerpt', $html, $name );
            $this->assertStringContainsString( 'Test Recipe', $html, $name );
        }
    }

    public function test_list_without_a_hide_excerpt_attribute_shows_excerpts() {
        $this->seed_recipe();
        $GLOBALS['wp_query']       = (object) [ 'query' => [] ];
        $GLOBALS['recipe_classes'] = false;
        $atts                      = $this->list_view_atts(
            [
                'search'     => false,
                'pagination' => false,
            ]
        );
        $hidden                    = [ 'hide_excerpt' => 'true' ] + $atts;
        unset( $atts['hide_excerpt'] );

        $this->assertStringContainsString( 'A short excerpt', Cooked_Recipes::list_view( $atts ) );
        $this->assertStringNotContainsString( 'A short excerpt', Cooked_Recipes::list_view( $hidden ) );
    }

    /** The excerpts a copied list template can read, for each recipe of a list. */
    private function excerpts_in_list() {
        $excerpts = [];
        $collect  = function ( $recipe ) use ( &$excerpts ) {
            $excerpts[ $recipe['id'] ] = [
                'row'           => $recipe['excerpt'],
                'card_settings' => Cooked_Recipes::card_settings( $recipe )['excerpt'],
                'loaded by ID'  => Cooked_Recipes::get( $recipe['id'], true )['excerpt'],
            ];
        };

        add_action( 'cooked_recipe_grid_before_recipe', $collect );
        try {
            Cooked_Recipes::list_view(
                $this->list_view_atts(
                    [
                        'search'     => false,
                        'pagination' => false,
                    ]
                )
            );
        } finally {
            remove_action( 'cooked_recipe_grid_before_recipe', $collect );
        }

        return $excerpts;
    }

    /**
     * @dataProvider private_recipe_globals
     */
    public function test_copied_list_templates_get_no_private_excerpt( $restriction ) {
        $this->seed_recipe();
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];

        $this->assertSame( [ 'A short excerpt' ], array_values( array_unique( $this->excerpts_in_list()[1] ) ) );

        $GLOBALS[ $restriction ]                  = [ 1 ];
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $this->assertSame( [ '' ], array_values( array_unique( $this->excerpts_in_list()[1] ) ) );

        // Only while a list renders.
        $this->assertSame( 'A short excerpt', Cooked_Recipes::get( 1, true )['excerpt'] );

        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return true;
        };
        $this->assertSame( [ 'A short excerpt' ], array_values( array_unique( $this->excerpts_in_list()[1] ) ) );
    }

    public function private_recipe_globals() {
        return [
            'members only' => [ '_cooked_test_members_only' ],
            'password'     => [ '_cooked_test_password_required' ],
        ];
    }

    public function test_recipe_card_without_an_excerpt_leaves_it_out() {
        $this->seed_recipe();
        unset( $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings']['excerpt'] );

        $html = (string) Cooked_Recipes::card( 1 );

        $this->assertStringContainsString( 'Test Recipe', $html );
        $this->assertStringNotContainsString( 'cooked-recipe-card-excerpt', $html );
        $this->assertSame( 1, substr_count( $html, 'cooked-recipe-card-sep' ) );
    }

    public function test_members_only_recipe_hides_its_seo_description() {
        $this->seed_recipe();
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings']['seo_description'] = 'Search text';
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];

        $this->assertStringContainsString( 'Search text', $this->excerpt_outputs()['meta'] );

        $GLOBALS['_cooked_test_members_only']     = [ 1 ];
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $this->assertStringNotContainsString( 'Search text', $this->excerpt_outputs()['meta'] );
    }

    public static function category_meta_tags_provider() {
        return [
            'browse page'        => [ true, '', [], true ],
            'category archive'   => [ false, 'cp_recipe_category', [], true ],
            'another page'       => [ false, '', [], false ],
            'meta tags disabled' => [ true, '', [ 'disable_meta_tags' ], false ],
        ];
    }

    /** @dataProvider category_meta_tags_provider */
    public function test_category_names_the_page_only_where_it_is_shown( $is_browse_page, $archive, $advanced, $expected ) {
        $GLOBALS['_cooked_settings']['browse_page'] = 12;
        $GLOBALS['_cooked_settings']['advanced']    = $advanced;
        $GLOBALS['_cooked_test_is_page']            = $is_browse_page;
        $GLOBALS['_cooked_test_is_tax']             = $archive;
        $GLOBALS['wp_query']                        = (object) [ 'query' => [ 'cp_recipe_category' => 'soups' ] ];
        $GLOBALS['_cooked_test_terms']              = [
            (object) [
                'term_id'     => 3,
                'name'        => 'Soups',
                'slug'        => 'soups',
                'taxonomy'    => 'cp_recipe_category',
                'description' => '',
            ],
        ];

        $post_types       = ( new ReflectionClass( Cooked_Post_Types::class ) )->newInstanceWithoutConstructor();
        $page             = [ 'title' => 'Browse', 'page' => 'Page 2', 'site' => 'Test Site' ];
        $front_page       = [ 'title' => 'Test Site', 'tagline' => 'Good food' ];
        $page_title       = $post_types->category_document_title( $page );
        $front_page_title = $post_types->category_document_title( $front_page );
        $html             = $this->capture_output( [ 'Cooked_Post_Types', 'cooked_meta_tags' ] );
        unset( $GLOBALS['_cooked_test_is_tax'], $GLOBALS['_cooked_test_terms'], $GLOBALS['wp_query'] );

        $this->assertSame( $expected ? [ 'title' => 'Soups', 'page' => 'Page 2', 'site' => 'Test Site' ] : $page, $page_title );
        $this->assertSame( $expected ? [ 'title' => 'Soups', 'site' => 'Test Site' ] : $front_page, $front_page_title );
        $this->assertSame( $expected, false !== strpos( $html, 'content="Soups"' ) );
        $this->assertStringNotContainsString( '<title', $html );
    }

    public function test_unlinked_category_is_left_out_when_the_recipe_has_none() {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [ 'taxonomies' ];
        $GLOBALS['_cooked_settings']['recipe_taxonomies']           = [ 'cp_recipe_category' ];
        $GLOBALS['recipe_settings']                                 = [ 'id' => 1 ];
        $GLOBALS['_cooked_settings']['advanced']                    = [ 'disable_public_recipes' ];

        $shortcodes = ( new ReflectionClass( Cooked_Shortcodes::class ) )->newInstanceWithoutConstructor();
        $render     = function () use ( $shortcodes ) {
            $shortcodes->cooked_info_taxonomies();
        };
        $category   = function () use ( $shortcodes ) {
            $shortcodes->cooked_info_category( [ 'id' => 1 ] );
        };

        $empty = $this->capture_output( $render );
        $GLOBALS['_cooked_test_object_terms']['1:cp_recipe_category'] = [ (object) [ 'name' => 'Soups' ], (object) [ 'name' => 'Fish & Chips' ] ];
        $filled = $this->capture_output( $render );
        $alone  = $this->capture_output( $category );
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [];
        $hidden = $this->capture_output( $category );
        unset( $GLOBALS['_cooked_test_object_terms'], $GLOBALS['clickable'], $GLOBALS['recipe_settings'] );

        $this->assertSame( '', trim( $empty ) );
        $this->assertStringContainsString( '</strong>Soups, Fish &amp; Chips</span>', $filled );
        $this->assertSame( trim( $filled ), trim( $alone ) );
        $this->assertSame( '', $hidden );
    }
}
