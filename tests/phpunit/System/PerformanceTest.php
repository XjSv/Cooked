<?php

use PHPUnit\Framework\TestCase;

require_once COOKED_DIR . 'includes/class.cooked-migration.php';
require_once COOKED_DIR . 'includes/class.cooked-taxonomies.php';
require_once COOKED_DIR . 'includes/class.cooked-shortcodes.php';

class PerformanceTest extends TestCase {

    private function list_atts( $show ) {
        return [
            'layout' => '',
            'show' => $show,
            'category' => '',
            'orderby' => '',
            'order' => '',
            'author' => '',
            'search' => '',
            'pagination' => '',
        ];
    }

    public function test_complete_migration_transient_is_not_rewritten() {
        require_once COOKED_DIR . 'includes/class.cooked-migration.php';

        $GLOBALS['_cooked_test_transients'] = [
            'cooked_classic_recipes' => 'complete',
        ];
        $GLOBALS['_cooked_test_transient_sets'] = [];

        $this->assertSame( 'complete', Cooked_Migration::get_cooked_classic_recipes() );
        $this->assertSame( [], $GLOBALS['_cooked_test_transient_sets'] );

        $GLOBALS['_cooked_test_transients']['cooked_classic_recipes'] = [ 4, 9 ];
        $this->assertSame( [ 4, 9 ], Cooked_Migration::get_cooked_classic_recipes() );
        $this->assertSame( [], $GLOBALS['_cooked_test_transient_sets'] );
    }

    public function test_tabs_fields_skips_option_queries_until_the_settings_screen() {
        Cooked_Settings::flush_cache();
        $posts_before = isset( $GLOBALS['_cooked_test_get_posts_calls'] ) ? $GLOBALS['_cooked_test_get_posts_calls'] : 0;
        $terms_before = isset( $GLOBALS['_cooked_test_get_terms_calls'] ) ? $GLOBALS['_cooked_test_get_terms_calls'] : 0;

        $defaults = Cooked_Settings::tabs_fields( false );

        $this->assertArrayHasKey( 'recipe_settings', $defaults );
        $this->assertSame( $posts_before, isset( $GLOBALS['_cooked_test_get_posts_calls'] ) ? $GLOBALS['_cooked_test_get_posts_calls'] : 0 );
        $this->assertSame( $terms_before, isset( $GLOBALS['_cooked_test_get_terms_calls'] ) ? $GLOBALS['_cooked_test_get_terms_calls'] : 0 );

        Cooked_Settings::flush_cache();
        $posts_before = isset( $GLOBALS['_cooked_test_get_posts_calls'] ) ? $GLOBALS['_cooked_test_get_posts_calls'] : 0;
        $terms_before = isset( $GLOBALS['_cooked_test_get_terms_calls'] ) ? $GLOBALS['_cooked_test_get_terms_calls'] : 0;

        $screen = Cooked_Settings::tabs_fields( true );

        $this->assertArrayHasKey( 'recipe_settings', $screen );
        $this->assertGreaterThan( $posts_before, $GLOBALS['_cooked_test_get_posts_calls'] );
        $this->assertGreaterThan( $terms_before, $GLOBALS['_cooked_test_get_terms_calls'] );
        $this->assertTrue( Cooked_Settings::includes_setting_options() );
    }

    public function test_card_settings_reuses_a_full_recipe_row() {
        $row = [
            'id' => 9,
            'title' => 'Soup',
            'author' => [
                'id' => 2,
                'name' => 'Ada',
            ],
        ];
        $before = isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0;

        $this->assertSame( $row, Cooked_Recipes::card_settings( $row ) );
        $this->assertSame( $before, isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0 );

        $GLOBALS['_cooked_test_posts'][ 4 ] = (object) [
            'ID' => 4,
            'post_title' => 'Bread',
            'post_excerpt' => '',
            'post_author' => 1,
            'post_status' => 'publish',
            'post_type' => 'cp_recipe',
        ];
        $GLOBALS['_cooked_test_query_posts'] = [ $GLOBALS['_cooked_test_posts'][ 4 ] ];

        $loaded = Cooked_Recipes::card_settings( 4 );

        $this->assertGreaterThan( $before, $GLOBALS['_cooked_test_query_count'] );
        $this->assertSame( 4, $loaded['id'] );
        $this->assertArrayHasKey( 'author', $loaded );
    }

    public function test_list_view_suspends_cache_only_for_unbounded_lists() {
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];
        $GLOBALS['_cooked_settings'] = [
            'recipe_taxonomies' => [],
            'recipes_per_page' => 12,
            'recipe_info_display_options' => [],
        ];
        $GLOBALS['_cooked_test_query_posts'] = [];
        $GLOBALS['_cooked_test_suspend_cache'] = false;
        $GLOBALS['_cooked_test_suspend_cache_calls'] = [];

        Cooked_Recipes::list_view( $this->list_atts( 12 ) );

        $suspended = array_values( array_filter(
            $GLOBALS['_cooked_test_suspend_cache_calls'],
            function ( $call ) {
                return true === $call;
            }
        ) );
        $this->assertSame( [], $suspended );

        $GLOBALS['_cooked_test_suspend_cache_calls'] = [];
        Cooked_Recipes::list_view( $this->list_atts( -1 ) );
        $this->assertContains( true, $GLOBALS['_cooked_test_suspend_cache_calls'] );
        $this->assertFalse( wp_suspend_cache_addition() );

        $keep = function () {
            return false;
        };
        add_filter( 'cooked_suspend_cache_during_list', $keep );
        $GLOBALS['_cooked_test_suspend_cache_calls'] = [];
        Cooked_Recipes::list_view( $this->list_atts( -1 ) );
        remove_filter( 'cooked_suspend_cache_during_list', $keep );

        $suspended = array_values( array_filter(
            $GLOBALS['_cooked_test_suspend_cache_calls'],
            function ( $call ) {
                return true === $call;
            }
        ) );
        $this->assertSame( [], $suspended );
    }

    public function test_taxonomy_card_uses_one_limited_query() {
        $GLOBALS['_cooked_test_terms'] = [
            (object) [
                'term_id' => 3,
                'name' => 'Dinner',
                'slug' => 'dinner',
                'taxonomy' => 'cp_recipe_category',
                'parent' => 0,
            ],
        ];
        $GLOBALS['_cooked_test_query_posts'] = [];

        $warnings = [];
        set_error_handler( function ( $errno, $errstr ) use ( &$warnings ) {
            $warnings[] = $errstr;
            return true;
        } );
        $empty = Cooked_Taxonomies::card( 3 );
        restore_error_handler();

        $this->assertSame( [], $warnings );
        $this->assertIsString( $empty );
        $this->assertSame( 1, $GLOBALS['_cooked_test_last_query']['posts_per_page'] );
        $this->assertStringContainsString( '0 Recipe', $empty );

        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [ 'ID' => 8, 'post_title' => 'A' ],
            (object) [ 'ID' => 9, 'post_title' => 'B' ],
        ];
        $filled = Cooked_Taxonomies::card( 3 );

        $this->assertSame( 1, $GLOBALS['_cooked_test_last_query']['posts_per_page'] );
        $this->assertStringContainsString( '2 Recipes', $filled );
    }

    public function test_taxonomy_card_count_uses_the_sites_number_format() {
        $GLOBALS['_cooked_test_terms'] = [
            (object) [
                'term_id'  => 3,
                'name'     => 'Dinner',
                'slug'     => 'dinner',
                'taxonomy' => 'cp_recipe_category',
                'parent'   => 0,
            ],
        ];
        $GLOBALS['wp_locale'] = (object) [ 'number_format' => [ 'decimal_point' => ',', 'thousands_sep' => '.' ] ];
        $count                = function () {
            return 1234;
        };
        add_filter( 'cooked_taxonomy_card_count', $count );

        try {
            $html = Cooked_Taxonomies::card( 3 );
        } finally {
            remove_filter( 'cooked_taxonomy_card_count', $count );
            unset( $GLOBALS['wp_locale'] );
        }

        $this->assertStringContainsString( '1.234 Recipes', $html );
    }

    public function test_recipe_card_template_does_not_reload_a_full_row() {
        $GLOBALS['_cooked_settings'] = [
            'recipe_info_display_options' => [ 'author' ],
            'recipe_taxonomies' => [],
        ];
        $recipe = [
            'id' => 9,
            'title' => 'Soup',
            'excerpt' => '',
            'author' => [
                'id' => 2,
                'name' => 'Ada',
            ],
        ];
        $GLOBALS['recipe'] = $recipe;
        $GLOBALS['recipe_classes'] = [];
        $GLOBALS['recipe_settings'] = [];
        $before = isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0;

        ob_start();
        include COOKED_DIR . 'templates/front/recipe-single.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( 'Soup', $html );
        $this->assertSame( $before, isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0 );
    }

    public function test_taxonomy_shortcodes_do_not_load_a_sample_recipe() {
        $shortcodes = ( new ReflectionClass( 'Cooked_Shortcodes' ) )->newInstanceWithoutConstructor();
        $before = isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0;

        $result = $shortcodes->preprocess_shortcode( 'kept', 'cooked-categories', [], [] );

        $this->assertSame( 'kept', $result );
        $this->assertSame( $before, isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0 );
    }

    public function test_list_view_keeps_an_outer_cache_suspension() {
        $GLOBALS['wp_query'] = (object) [ 'query' => [] ];
        $GLOBALS['_cooked_settings'] = [
            'recipe_taxonomies' => [],
            'recipes_per_page' => 12,
            'recipe_info_display_options' => [],
        ];
        $GLOBALS['_cooked_test_query_posts'] = [];

        wp_suspend_cache_addition( true );
        Cooked_Recipes::list_view( $this->list_atts( -1 ) );
        $suspended = wp_suspend_cache_addition();
        wp_suspend_cache_addition( false );

        $this->assertTrue( $suspended );
    }

    public function test_ids_only_query_with_args_fetches_ids_only() {
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [ 'ID' => 8, 'post_title' => 'A' ],
            (object) [ 'ID' => 9, 'post_title' => 'B' ],
        ];

        $ids = Cooked_Recipes::get( [ 'post_type' => 'cp_recipe', 'posts_per_page' => -1 ], false, true );

        $this->assertSame( [ 8, 9 ], $ids );
        $this->assertSame( 'ids', $GLOBALS['_cooked_test_last_query']['fields'] );
        $this->assertTrue( $GLOBALS['_cooked_test_last_query']['no_found_rows'] );
    }

    public function test_ids_and_titles_query_with_args_skips_meta_and_term_caches() {
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [ 'ID' => 8, 'post_title' => 'A' ],
        ];

        $recipes = Cooked_Recipes::get( [ 'post_type' => 'cp_recipe', 'posts_per_page' => -1 ], false, false, false, true );

        $this->assertSame( 'A', $recipes[0]['title'] );
        $this->assertFalse( $GLOBALS['_cooked_test_last_query']['update_post_meta_cache'] );
        $this->assertFalse( $GLOBALS['_cooked_test_last_query']['update_post_term_cache'] );
        $this->assertTrue( $GLOBALS['_cooked_test_last_query']['no_found_rows'] );
    }

    public function test_default_ids_and_titles_query_returns_ids_and_titles() {
        $GLOBALS['_cooked_test_query_posts'] = [
            (object) [ 'ID' => 8, 'post_title' => 'A' ],
            (object) [ 'ID' => 9, 'post_title' => 'B' ],
        ];

        $default  = Cooked_Recipes::get( false, false, false, false, true );
        $explicit = Cooked_Recipes::get( [ 'post_type' => 'cp_recipe', 'posts_per_page' => -1 ], false, false, false, true );
        unset( $default['raw'], $explicit['raw'] );

        $this->assertSame( [ [ 'id' => 8, 'title' => 'A' ], [ 'id' => 9, 'title' => 'B' ] ], $default );
        $this->assertSame( $explicit, $default );
        $this->assertSame( [ 8, 9 ], Cooked_Recipes::get( false, false, true ) );
    }

    public function test_user_data_does_not_query_recipes() {
        $before = isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0;

        $user = Cooked_Users::get( 1 );

        $this->assertSame( $before, isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0 );
        $this->assertArrayNotHasKey( 'recipes', $user );
        $this->assertArrayHasKey( 'raw', $user );
    }

    public function test_line_endings_fix_loads_ids_and_restores_cache_addition() {
        $GLOBALS['_cooked_test_get_posts'] = [ 31 ];
        $GLOBALS['_cooked_test_post_meta'][31]['_recipe_settings'] = [ 'content' => "One\r\nTwo" ];
        wp_suspend_cache_addition( false );

        $result = Cooked_Updates::run_tool( 'fix_recipe_line_endings' );

        $this->assertTrue( $result );
        $this->assertSame( 'ids', $GLOBALS['_cooked_test_get_posts_args']['fields'] );
        $this->assertSame( "One\nTwo", $GLOBALS['_cooked_test_post_meta'][31]['_recipe_settings']['content'] );
        $this->assertContains( true, $GLOBALS['_cooked_test_suspend_cache_calls'] );
        $this->assertFalse( wp_suspend_cache_addition() );

        unset( $GLOBALS['_cooked_test_get_posts'] );
    }

    public function test_recipe_card_form_lists_recipes_without_wp_query() {
        $GLOBALS['_cooked_test_transients'] = [];
        $GLOBALS['_cooked_test_wpdb_results'] = [
            (object) [ 'ID' => '12', 'post_title' => 'Soup' ],
            (object) [ 'ID' => '7', 'post_title' => 'Bread' ],
        ];
        $before = isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0;

        $widget = ( new ReflectionClass( 'Cooked_Widget_Recipe_Card' ) )->newInstanceWithoutConstructor();
        $widget->id_base = 'cooked_recipe_card';
        ob_start();
        $widget->form( [ 'recipe_id' => 7 ] );
        $html = ob_get_clean();

        $this->assertSame( $before, isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] : 0 );
        $this->assertStringContainsString( '<option value="12">Soup</option>', $html );
        $this->assertStringContainsString( '<option value="7" selected>Bread</option>', $html );
        $this->assertSame( [ 12 => 'Soup', 7 => 'Bread' ], $GLOBALS['_cooked_test_transients']['cooked_widget_recipes_list'] );

        unset( $GLOBALS['_cooked_test_wpdb_results'] );
        $GLOBALS['_cooked_test_transients'] = null;
    }
}
