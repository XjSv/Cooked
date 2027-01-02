<?php

use Cooked\Recipe\Checklist;

class ChecklistTest extends FilterTestCase {

    private const RECIPE = 77;

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_thumbnails'], $GLOBALS['_cooked_test_theme_support'] );
        parent::tearDown();
    }

    private function save( $settings ) {
        $GLOBALS['_cooked_test_post_meta'][ self::RECIPE ]['_recipe_settings'] = array_merge( [ 'cooked_version' => '2.0.0' ], $settings );
    }

    /** The keys whose item has the given flag set. */
    private function keys( $flag ) {
        return array_keys( array_filter( Checklist::items( self::RECIPE ), fn( $item ) => $item[ $flag ] ) );
    }

    private function html() {
        return $this->capture_output(
            function () {
                Checklist::render_meta_box( (object) [ 'ID' => self::RECIPE ] );
            }
        );
    }

    public function test_a_new_recipe_misses_everything() {
        $this->assertSame( [ 'image', 'prep_time', 'cook_time', 'ingredients', 'directions', 'calories' ], array_keys( Checklist::items( self::RECIPE ) ) );
        $this->assertSame( [], $this->keys( 'done' ) );
        $this->assertSame( [], $this->keys( 'optional' ) );
        $this->assertSame( 6, substr_count( $this->html(), 'is-missing' ) );
        $this->assertStringContainsString( 'cooked-checklist-complete" hidden', $this->html() );
    }

    /** @dataProvider single_items */
    public function test_each_item( $key, $settings, $done ) {
        $this->save( $settings );
        $this->assertSame( $done, Checklist::items( self::RECIPE )[ $key ]['done'] );
    }

    public static function single_items() {
        return [
            'prep time'                => [ 'prep_time', [ 'prep_time' => 10 ], true ],
            'prep time of zero'        => [ 'prep_time', [ 'prep_time' => '0' ], false ],
            'cook time'                => [ 'cook_time', [ 'cook_time' => '0.5' ], true ],
            'ingredient'               => [ 'ingredients', [ 'ingredients' => [ 'a' => [ 'name' => 'Salt' ] ] ], true ],
            'ingredient without name'  => [ 'ingredients', [ 'ingredients' => [ 'a' => [ 'amount' => '1', 'name' => ' ' ] ] ], false ],
            'ingredient heading only'  => [ 'ingredients', [ 'ingredients' => [ 'a' => [ 'section_heading_name' => 'Dough' ] ] ], false ],
            'step'                     => [ 'directions', [ 'directions' => [ 'a' => [ 'section_heading_name' => 'Bake' ], 'b' => [ 'content' => '<p>Mix.</p>' ] ] ], true ],
            'step with empty markup'   => [ 'directions', [ 'directions' => [ 'a' => [ 'content' => '<p>&nbsp;</p>' ] ] ], false ],
            'step heading only'        => [ 'directions', [ 'directions' => [ 'a' => [ 'section_heading_name' => 'Bake' ] ] ], false ],
            'calories'                 => [ 'calories', [ 'nutrition' => [ 'calories' => '320' ] ], true ],
            'zero calories'            => [ 'calories', [ 'nutrition' => [ 'calories' => '0' ] ], true ],
            'other nutrition values'   => [ 'calories', [ 'nutrition' => [ 'servings' => '4', 'calories' => '' ] ], false ],
        ];
    }

    public function test_one_time_makes_the_other_optional() {
        $this->save( [ 'prep_time' => 10 ] );
        $this->assertSame( [ 'cook_time' ], $this->keys( 'optional' ) );
        $this->assertStringContainsString( 'is-optional" data-key="cook_time"', $this->html() );

        $this->save( [ 'cook_time' => 10 ] );
        $this->assertSame( [ 'prep_time' ], $this->keys( 'optional' ) );
    }

    public function test_a_no_cook_recipe_can_be_complete() {
        $GLOBALS['_cooked_test_thumbnails'] = [ self::RECIPE => 5 ];
        $this->save(
            [
                'prep_time'   => 10,
                'ingredients' => [ 'a' => [ 'name' => 'Lettuce' ] ],
                'directions'  => [ 'a' => [ 'content' => 'Toss.' ] ],
                'nutrition'   => [ 'calories' => '50' ],
            ]
        );

        $this->assertStringNotContainsString( 'is-missing', $this->html() );
        $this->assertStringContainsString( 'cooked-checklist-complete">', $this->html() );
    }

    public function test_no_image_item_when_the_user_or_theme_has_no_image_box() {
        $GLOBALS['_cooked_test_current_user_can'] = fn( $capability ) => 'upload_files' !== $capability;
        $this->assertArrayNotHasKey( 'image', Checklist::items( self::RECIPE ) );

        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $GLOBALS['_cooked_test_theme_support'] = false;
        $this->assertArrayNotHasKey( 'image', Checklist::items( self::RECIPE ) );
    }

    public function test_the_times_are_on_the_layout_tab_in_the_classic_layout() {
        $this->assertSame( 'details', Checklist::items( self::RECIPE )['prep_time']['tab'] );
        $GLOBALS['_cooked_settings'] = [ 'admin_interface' => [ 'classic' ] ];
        $this->assertSame( 'content', Checklist::items( self::RECIPE )['prep_time']['tab'] );
    }

    public function test_cooked_recipe_checklist_filter() {
        $html = $this->with_filter(
            'cooked_recipe_checklist',
            function ( $items, $post_id ) {
                unset( $items['calories'] );
                $items['video'] = [
                    'label' => 'Video <b>' . $post_id,
                    'done'  => false,
                ];
                return $items;
            },
            fn() => $this->html()
        );

        $this->assertStringNotContainsString( 'data-key="calories"', $html );
        $this->assertStringContainsString( 'is-missing" data-key="video"', $html );
        $this->assertStringContainsString( 'Video &lt;b&gt;77', $html );
    }

    public function test_an_added_item_can_follow_its_field() {
        $html = $this->with_filter(
            'cooked_recipe_checklist',
            static function ( $items ) {
                $item = [ 'label' => 'Video', 'field' => 'video-url', 'done' => false ];
                return [
                    'fixed'    => $item,
                    'live'     => $item + [ 'live' => true ],
                    'optional' => $item + [ 'live' => true, 'optional' => true ],
                ];
            },
            fn() => $this->html()
        );

        $this->assertSame( 2, substr_count( $html, 'data-live=' ) );
        $this->assertMatchesRegularExpression( '/is-missing" data-key="live"[^>]*data-field="video-url"[^>]*data-live="missing"/', $html );
        $this->assertMatchesRegularExpression( '/is-optional" data-key="optional"[^>]*data-live="optional"/', $html );
    }

    public function test_the_box_is_only_on_recipe_post_types() {
        Checklist::register_meta_box( 'post' );
        $this->assertSame( [], $GLOBALS['_cooked_test_meta_boxes'] );

        Checklist::register_meta_box( 'cp_recipe' );
        $this->assertSame( 'cooked_recipe_checklist', $GLOBALS['_cooked_test_meta_boxes'][0]['id'] );
    }

    /** @dataProvider box_orders */
    public function test_the_box_follows_the_publish_box( $order, $expected ) {
        $this->assertSame( $expected, Checklist::place_after_publish_box( $order ) );
    }

    public static function box_orders() {
        $moved      = [ 'side' => 'submitdiv,postimagediv,cooked_recipe_checklist' ];
        $other      = [ 'side' => 'submitdiv', 'normal' => 'cooked_recipe_checklist' ];
        $no_publish = [ 'side' => 'postimagediv', 'normal' => 'submitdiv' ];

        return [
            'nothing saved'            => [ false, [ 'side' => 'submitdiv,cooked_recipe_checklist' ] ],
            'saved before the box'     => [ [ 'side' => 'postimagediv,submitdiv,tagsdiv', 'normal' => 'slugdiv' ], [ 'side' => 'postimagediv,submitdiv,cooked_recipe_checklist,tagsdiv', 'normal' => 'slugdiv' ] ],
            'moved by the user'        => [ $moved, $moved ],
            'moved to another column'  => [ $other, $other ],
            'publish not in the side'  => [ $no_publish, $no_publish ],
        ];
    }
}
