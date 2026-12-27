<?php

class WidgetsTest extends FilterTestCase {

    private $args = [
        'before_widget' => '',
        'after_widget'  => '',
        'before_title'  => '',
        'after_title'   => '',
    ];

    protected function tearDown(): void {
        unset( $GLOBALS['shortcode_tags']['cooked-categories'], $GLOBALS['_cooked_test_wpdb_results'] );
        $GLOBALS['_cooked_test_transients'] = null;
        parent::tearDown();
    }

    private function render( $widget, $instance ) {
        ob_start();
        $widget->widget( $this->args, $instance );
        return ob_get_clean();
    }

    /**
     * @dataProvider card_styles
     */
    public function test_recipe_card_shows_every_style_the_widget_offers( $style, $expected ) {
        $GLOBALS['_cooked_settings']['recipe_info_display_options'] = [];
        $GLOBALS['_cooked_test_posts'][5]                           = (object) [
            'ID'           => 5,
            'post_title'   => 'Soup',
            'post_excerpt' => '',
            'post_content' => '',
            'post_author'  => 1,
            'post_status'  => 'publish',
            'post_type'    => 'cp_recipe',
        ];
        $GLOBALS['_cooked_test_post_meta'][5]['_recipe_settings']   = [ 'content' => '' ];
        $GLOBALS['_cooked_test_query_posts']                        = [ $GLOBALS['_cooked_test_posts'][5] ];

        $html = ( new Cooked_Shortcodes() )->cooked_recipe_card_shortcode(
            [
                'id'           => '5',
                'style'        => $style,
                'hide_excerpt' => 'true',
                'hide_author'  => 'true',
            ]
        );

        $this->assertStringContainsString( 'class="' . $expected . '"', $html );
    }

    public function card_styles() {
        return [
            'simple'          => [ '', 'cooked-recipe-card' ],
            'centered'        => [ 'centered', 'cooked-recipe-card cooked-recipe-card-centered' ],
            'modern'          => [ 'modern', 'cooked-recipe-card cooked-recipe-card-modern' ],
            'modern-centered' => [ 'modern-centered', 'cooked-recipe-card cooked-recipe-card-modern-centered' ],
            'unknown'         => [ 'other', 'cooked-recipe-card' ],
        ];
    }

    public function test_recipe_card_widget_without_settings_shows_an_empty_card() {
        $this->assertSame( '[cooked-recipe-card]', $this->render( new Cooked_Widget_Recipe_Card(), [] ) );
    }

    /**
     * @dataProvider recipe_list_changes
     */
    public function test_recipe_card_form_lists_recipes_again_after_a_change( $action ) {
        $GLOBALS['_cooked_test_transients']    = [];
        $GLOBALS['_cooked_test_wpdb_results'] = [ (object) [ 'ID' => '12', 'post_title' => 'Soup' ] ];
        new Cooked_Widgets();
        $widget = new Cooked_Widget_Recipe_Card();

        ob_start();
        $widget->form( [] );
        $GLOBALS['_cooked_test_wpdb_results'] = [ (object) [ 'ID' => '7', 'post_title' => 'Bread' ] ];
        do_action( $action, 7 );
        ob_clean();
        $widget->form( [] );
        $html = ob_get_clean();

        $this->assertStringContainsString( '>Bread</option>', $html );
        $this->assertStringNotContainsString( '>Soup</option>', $html );
    }

    public function recipe_list_changes() {
        return [ [ 'save_post_cp_recipe' ], [ 'deleted_post' ] ];
    }

    /**
     * @dataProvider hide_empty_values
     */
    public function test_recipe_categories_widget_always_passes_hide_empty( $instance, $expected ) {
        $seen = null;
        $GLOBALS['shortcode_tags']['cooked-categories'] = function ( $atts ) use ( &$seen ) {
            $seen = $atts;
            return '';
        };

        $this->render( new Cooked_Widget_Recipe_Categories(), $instance );

        $this->assertSame( $expected, $seen['hide_empty'] );
    }

    public function hide_empty_values() {
        return [
            'ticked'      => [ [ 'hide_empty' => '1' ], 'true' ],
            'unticked'    => [ [ 'hide_empty' => false ], 'false' ],
            'never saved' => [ [], 'false' ],
        ];
    }

    /**
     * @dataProvider chosen_recipes
     */
    public function test_recipe_list_widget_uses_only_recipe_ids( $recipes, $expected, $ids ) {
        $widget   = new Cooked_Widget_Recipe_List();
        $instance = [
            'orderby' => 'ids',
            'recipes' => $recipes,
        ];

        $this->assertStringContainsString( '[cooked-recipe-list' . $expected . ']', $this->render( $widget, $instance ) );
        $this->assertSame( $ids, $widget->update( $instance, [] )['recipes'] );
    }

    public function chosen_recipes() {
        return [
            'list'       => [ [ '12', '7' ], ' recipes="12,7"', [ 12, 7 ] ],
            'text'       => [ '12, 7', ' recipes="12,7"', [ 12, 7 ] ],
            'attribute'  => [ [ '12" recipes="7' ], ' recipes="12"', [ 12 ] ],
            'no recipes' => [ [ 'x' ], ' orderby="ids"', [] ],
        ];
    }

    public function test_recipe_list_form_selects_recipes_stored_as_text() {
        foreach ( [ 12, 7 ] as $id ) {
            $GLOBALS['_cooked_test_posts'][ $id ] = (object) [
                'ID'           => $id,
                'post_title'   => 'Recipe ' . $id,
                'post_excerpt' => '',
                'post_content' => '',
                'post_author'  => 1,
                'post_status'  => 'publish',
                'post_type'    => 'cp_recipe',
            ];
        }

        ob_start();
        ( new Cooked_Widget_Recipe_List() )->form(
            [
                'orderby' => 'ids',
                'recipes' => '12,7',
            ]
        );
        $this->assertSame( 2, substr_count( ob_get_clean(), '<option selected="selected"' ) );
    }
}
