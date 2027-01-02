<?php

use PHPUnit\Framework\TestCase;

class RecipeMetaTest extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_logged_in'] );
        unset( $GLOBALS['_cooked_settings'] );
        unset( $GLOBALS['_cooked_test_filters']['cooked_recipe_settings_keys'] );
        parent::tearDown();
    }

    public function test_meta_cleanup_empty_input() {
        $result = Cooked_Recipe_Meta::meta_cleanup([]);
        $this->assertSame([], $result);
    }

    public function test_meta_cleanup_simple_field() {
        $input = ['guest_name' => 'My Recipe'];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertArrayHasKey('guest_name', $result);
    }

    public function test_meta_cleanup_strips_tags_from_non_content() {
        $input = ['guest_name' => '<script>alert("xss")</script>My Recipe'];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertStringNotContainsString('<script>', $result['guest_name']);
    }

    public function test_meta_cleanup_processes_nested_directions() {
        $input = [
            'directions' => [
                ['content' => 'Mix ingredients'],
                ['section_heading_name' => 'Step 1'],
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertArrayHasKey('directions', $result);
    }

    public function test_meta_cleanup_processes_deeply_nested_arrays() {
        $input = [
            'ingredients' => [
                'rand1' => [
                    'amount' => '2',
                    'measurement' => 'cups',
                    'name' => 'Flour',
                ]
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertArrayHasKey('ingredients', $result);
    }

    public function test_meta_cleanup_preserves_direction_video_field() {
        $input = [
            'directions' => [
                ['content' => 'Mix ingredients', 'video' => '42'],
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertSame('42', $result['directions'][0]['video']);
    }

    public function test_meta_cleanup_sanitizes_direction_video_field() {
        $input = [
            'directions' => [
                ['content' => 'Mix', 'video' => '<script>alert(1)</script>'],
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertStringNotContainsString('<script>', $result['directions'][0]['video']);
    }

    public function test_meta_cleanup_encodes_plain_fields_once() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'guest_name' => 'a & b',
        ] );

        $this->assertSame( 'a &amp; b', $result['guest_name'] );
        $this->assertStringNotContainsString( '&amp;amp;', $result['guest_name'] );
    }

    public function test_meta_cleanup_twice_double_encodes_plain_fields() {
        $once = Cooked_Recipe_Meta::meta_cleanup( [
            'guest_name' => 'a & b',
        ] );
        $twice = Cooked_Recipe_Meta::meta_cleanup( $once );

        $this->assertSame( 'a &amp;amp; b', $twice['guest_name'] );
    }

    public function test_meta_cleanup_normalizes_string_times() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'cook_time'  => '5 minutes',
            'prep_time'  => '15',
            'total_time' => '',
        ] );

        $this->assertSame( 5, $result['cook_time'] );
        $this->assertSame( 15, $result['prep_time'] );
        $this->assertSame( '', $result['total_time'] );
    }

    public function test_meta_cleanup_normalizes_rest_time() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'rest_time' => '120 minutes',
        ] );

        $this->assertSame( 120, $result['rest_time'] );

        $empty = Cooked_Recipe_Meta::meta_cleanup( [
            'rest_time' => '',
        ] );

        $this->assertSame( '', $empty['rest_time'] );
    }

    public function test_meta_cleanup_strips_excerpt_html_without_editor_role() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '<b>Yum</b> & more',
        ] );

        $this->assertSame( 'Yum & more', $result['excerpt'] );
        $this->assertStringNotContainsString( '<b>', $result['excerpt'] );
        $this->assertStringNotContainsString( '&amp;', $result['excerpt'] );
    }

    public function test_meta_cleanup_keeps_excerpt_html_for_editor_role() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_settings']       = [
            'recipe_wp_editor_roles' => [ 'administrator' ],
        ];

        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '<b>Yum</b>',
        ] );

        $this->assertSame( '<b>Yum</b>', $result['excerpt'] );
    }

    public function test_meta_cleanup_post_title_does_not_htmlentities() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'post_title' => 'Grandma\'s "Pie"',
        ] );

        $this->assertSame( 'Grandma\'s "Pie"', $result['post_title'] );
        $this->assertStringNotContainsString( '&quot;', $result['post_title'] );
        $this->assertStringNotContainsString( '&amp;', $result['post_title'] );
    }

    public function test_meta_cleanup_seo_description_does_not_htmlentities() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'seo_description' => 'you\'ll love this "recipe"',
        ] );

        $this->assertSame( 'you\'ll love this "recipe"', $result['seo_description'] );
        $this->assertStringNotContainsString( '&quot;', $result['seo_description'] );
        $this->assertStringNotContainsString( '&#039;', $result['seo_description'] );
        $this->assertStringNotContainsString( '&amp;', $result['seo_description'] );
    }

    public function test_meta_cleanup_seo_description_decodes_existing_entities() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'seo_description' => 'you&#039;ll love this &quot;recipe&quot;',
        ] );

        $this->assertSame( 'you\'ll love this "recipe"', $result['seo_description'] );
    }

    public function test_meta_cleanup_seo_description_strips_tags() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'seo_description' => '<b>Yum</b> & more',
        ] );

        $this->assertSame( 'Yum & more', $result['seo_description'] );
        $this->assertStringNotContainsString( '<b>', $result['seo_description'] );
    }

    public function test_meta_cleanup_drops_values_of_the_wrong_type() {
        $result = Cooked_Recipe_Meta::meta_cleanup(
            [
                'excerpt'     => [ 'x' ],
                'prep_time'   => [ 'x' ],
                'directions'  => 'x',
                'gallery'     => 'x',
                'allergens'   => [ 'milk', [ 'x' ] ],
                'nutrition'   => [ 'servings' => '4', 'calories' => [ 'x' ] ],
                'ingredients' => [
                    'a' => 'x',
                    'b' => [ 'name' => [ 'x' ], 'amount' => '2' ],
                    'c' => [ 'name' => 'Oats', 'substitutions' => [ [ 'name' => 'Rice' ] ] ],
                ],
            ]
        );

        $this->assertSame(
            [
                'allergens'   => [ 'milk' ],
                'nutrition'   => [ 'servings' => '4' ],
                'ingredients' => [
                    'b' => [ 'amount' => '2' ],
                    'c' => [ 'name' => 'Oats', 'substitutions' => [ [ 'name' => 'Rice' ] ] ],
                ],
            ],
            $result
        );
    }

    /**
     * @dataProvider settings_that_are_not_a_list
     */
    public function test_with_valid_types_returns_a_list_for_anything_else( $settings ) {
        $this->assertSame( [], Cooked_Recipe_Meta::with_valid_types( $settings ) );
    }

    public static function settings_that_are_not_a_list() {
        return [ [ '' ], [ 'text' ], [ null ], [ false ] ];
    }

    public function test_with_valid_types_keeps_an_add_ons_own_fields() {
        $settings = [
            'products'    => [ 1, 2 ],
            'ingredients' => [ 'a' => [ 'name' => 'Oats', 'brands' => [ 'x' ] ] ],
        ];
        $this->assertSame( $settings, Cooked_Recipe_Meta::with_valid_types( $settings ) );
    }

    public function test_meta_cleanup_drops_unknown_top_level_keys() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt'  => 'Kept',
            'whatever' => 'Dropped',
            'nested'   => [ 'a' => 'b' ],
        ] );

        $this->assertSame( [ 'excerpt' ], array_keys( $result ) );
    }

    public function test_meta_cleanup_keeps_keys_added_through_the_filter() {
        add_filter( 'cooked_recipe_settings_keys', function ( $keys ) {
            $keys[] = 'my_addon_field';
            return $keys;
        } );

        $result = Cooked_Recipe_Meta::meta_cleanup( [ 'my_addon_field' => 'Kept' ] );

        $this->assertSame( 'Kept', $result['my_addon_field'] );
    }

    public function test_meta_cleanup_sanitizes_nested_keys() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'nutrition' => [ 'Calories<b>' => '200' ],
        ] );

        $this->assertSame( [ 'caloriesb' ], array_keys( $result['nutrition'] ) );
    }

    public function test_meta_cleanup_strips_double_encoded_html_without_editor_role() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'notes'      => '&amp;lt;a href="https://example.com"&amp;gt;link&amp;lt;/a&amp;gt;',
            'directions' => [
                [ 'content' => '&amp;amp;lt;img src=x&amp;amp;gt;Mix' ],
            ],
        ] );

        // Rendering decodes once more before KSES (Cooked_Recipes::format_content()): nothing
        // may come back as a tag.
        $this->assertStringNotContainsString( '<', html_entity_decode( $result['notes'] ) );
        $this->assertSame( 'link', $result['notes'] );
        $this->assertSame( 'Mix', $result['directions'][0]['content'] );
    }

    public function test_strip_all_html_keeps_plain_text() {
        $this->assertSame( 'Salt & pepper, 2 > 1', Cooked_Recipe_Meta::strip_all_html( 'Salt &amp; pepper, 2 &gt; 1' ) );
    }

    public function test_meta_cleanup_strips_double_encoded_script_from_excerpt() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '&amp;lt;script type=&amp;quot;text/javascript&amp;quot;&amp;gt;alert(1)&amp;lt;/script&amp;gt;',
        ] );

        $this->assertSame( 'alert(1)', $result['excerpt'] );
        $this->assertStringNotContainsString( '<script', $result['excerpt'] );
        $this->assertStringNotContainsString( '&lt;script', $result['excerpt'] );
    }

    public function test_meta_cleanup_strips_double_encoded_script_from_direction() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'directions' => [
                [
                    'content' => '&amp;lt;script type=&amp;quot;text/javascript&amp;quot;&amp;gt;alert(1)&amp;lt;/script&amp;gt;',
                ],
            ],
        ] );

        $this->assertSame( 'alert(1)', $result['directions'][0]['content'] );
        $this->assertStringNotContainsString( '<script', $result['directions'][0]['content'] );
        $this->assertStringNotContainsString( '&lt;script', $result['directions'][0]['content'] );
    }

    public function test_save_skips_post_types_without_the_box() {
        $_POST['cooked_recipe_custom_box_nonce'] = 'test_nonce';
        $_POST['_recipe_settings']               = [ 'excerpt' => 'Should not save' ];
        $GLOBALS['_cooked_test_posts'][901]      = (object) [ 'ID' => 901, 'post_type' => 'post' ];

        ( new Cooked_Recipe_Meta() )->save_recipe_meta_box( 901 );

        $this->assertArrayNotHasKey( 901, $GLOBALS['_cooked_test_post_meta'] );
        unset( $GLOBALS['_cooked_test_posts'][901], $_POST['cooked_recipe_custom_box_nonce'], $_POST['_recipe_settings'] );
    }

    public function test_save_checks_edit_post_for_the_post() {
        $_POST['cooked_recipe_custom_box_nonce']  = 'test_nonce';
        $_POST['_recipe_settings']                = [ 'excerpt' => 'Should not save' ];
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability, ...$args ) {
            return ! ( 'edit_post' === $capability && 902 === ( $args[0] ?? null ) );
        };

        ( new Cooked_Recipe_Meta() )->save_recipe_meta_box( 902 );

        $this->assertArrayNotHasKey( 902, $GLOBALS['_cooked_test_post_meta'] );
        unset( $GLOBALS['_cooked_test_current_user_can'], $_POST['cooked_recipe_custom_box_nonce'], $_POST['_recipe_settings'] );
    }

    public function test_save_handler_stays_hooked_when_another_callback_throws() {
        $saved_actions = $GLOBALS['_cooked_test_actions']['save_post'] ?? null;
        unset( $GLOBALS['_cooked_test_actions']['save_post'] );

        $_POST['cooked_recipe_custom_box_nonce'] = 'test_nonce';
        $_POST['_recipe_settings']               = [ 'excerpt' => 'Saved' ];
        $GLOBALS['_cooked_test_posts'][903]      = (object) [ 'ID' => 903, 'post_type' => 'cp_recipe', 'post_title' => 'First' ];
        $GLOBALS['_cooked_test_posts'][904]      = (object) [ 'ID' => 904, 'post_type' => 'cp_recipe', 'post_title' => 'Second' ];

        $nested_updates = 0;
        $GLOBALS['_cooked_test_on_update_post'] = function ( $postarr ) use ( &$nested_updates ) {
            ++$nested_updates;
            do_action( 'save_post', $postarr['ID'] );
            if ( 903 === $postarr['ID'] ) {
                throw new RuntimeException( 'Another plugin failed.' );
            }
        };

        new Cooked_Recipe_Meta();
        $message = '';

        try {
            try {
                do_action( 'save_post', 903 );
            } catch ( RuntimeException $e ) {
                $message = $e->getMessage();
            }
            do_action( 'save_post', 904 );

            $this->assertSame( 'Another plugin failed.', $message );
            $this->assertSame( 'Saved', $GLOBALS['_cooked_test_post_meta'][904]['_recipe_settings']['excerpt'] ?? null );
            $this->assertSame( 2, $nested_updates, 'Each save updates the post once.' );
            $this->assertCount( 1, $GLOBALS['_cooked_test_actions']['save_post'][10] );
        } finally {
            unset(
                $GLOBALS['_cooked_test_on_update_post'],
                $GLOBALS['_cooked_test_posts'][903],
                $GLOBALS['_cooked_test_posts'][904],
                $GLOBALS['_cooked_test_post_meta'][903],
                $GLOBALS['_cooked_test_post_meta'][904],
                $GLOBALS['_cooked_test_actions']['save_post'],
                $_POST['cooked_recipe_custom_box_nonce'],
                $_POST['_recipe_settings']
            );
            if ( null !== $saved_actions ) {
                $GLOBALS['_cooked_test_actions']['save_post'] = $saved_actions;
            }
        }
    }

    public function test_a_shortcode_that_throws_does_not_stop_the_save() {
        $saved_updates                          = $GLOBALS['_cooked_test_updated_posts'] ?? [];
        $GLOBALS['_cooked_test_updated_posts']  = [];
        $GLOBALS['_cooked_test_do_shortcode']   = function () {
            throw new TypeError( 'Broken shortcode' );
        };

        try {
            $saved = $this->save_settings( [ 'excerpt' => 'Old' ], [ 'excerpt' => 'New' ], [] );

            $this->assertSame( 'New', $saved['excerpt'] );
            $this->assertSame( [ [ 'ID' => 905, 'post_excerpt' => 'New' ] ], $GLOBALS['_cooked_test_updated_posts'] );
        } finally {
            unset( $GLOBALS['_cooked_test_do_shortcode'] );
            $GLOBALS['_cooked_test_updated_posts'] = $saved_updates;
        }
    }

    public function test_meta_cleanup_strips_double_encoded_img_from_excerpt() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '&amp;lt;img src=&amp;quot;https://evil.example/px.gif&amp;quot;&amp;gt;',
        ] );

        $this->assertStringNotContainsString( '<img', $result['excerpt'] );
        $this->assertStringNotContainsString( '&lt;img', $result['excerpt'] );
    }

    public function test_meta_cleanup_strips_double_encoded_img_from_direction() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'directions' => [
                [
                    'content' => '&amp;lt;img src=&amp;quot;https://evil.example/px.gif&amp;quot;&amp;gt;',
                ],
            ],
        ] );

        $this->assertStringNotContainsString( '<img', $result['directions'][0]['content'] );
        $this->assertStringNotContainsString( '&lt;img', $result['directions'][0]['content'] );
    }

    private function save_settings( $stored, $submitted, $denied ) {
        $_POST['cooked_recipe_custom_box_nonce']                    = 'test_nonce';
        $_POST['_recipe_settings']                                  = $submitted;
        $GLOBALS['_cooked_test_posts'][905]                         = (object) [ 'ID' => 905, 'post_type' => 'cp_recipe', 'post_title' => 'Soup' ];
        $GLOBALS['_cooked_test_post_meta'][905]['_recipe_settings'] = $stored;
        $GLOBALS['_cooked_test_non_images']                         = [ 13 ];
        $GLOBALS['_cooked_test_current_user_can']                   = function ( $capability, ...$args ) use ( $denied ) {
            return ! in_array( $args ? $capability . ':' . $args[0] : $capability, $denied, true );
        };

        try {
            ( new Cooked_Recipe_Meta() )->save_recipe_meta_box( 905 );
            return $GLOBALS['_cooked_test_post_meta'][905]['_recipe_settings'];
        } finally {
            unset(
                $GLOBALS['_cooked_test_current_user_can'],
                $GLOBALS['_cooked_test_non_images'],
                $GLOBALS['_cooked_test_posts'][905],
                $GLOBALS['_cooked_test_post_meta'][905],
                $_POST['cooked_recipe_custom_box_nonce'],
                $_POST['_recipe_settings']
            );
        }
    }

    public function test_save_keeps_only_images_the_user_can_read_or_already_used() {
        $saved = $this->save_settings(
            [
                'gallery'    => [ 'items' => [ '10' ] ],
                'directions' => [ 'a' => [ 'image' => 14, 'content' => 'Mix' ] ],
            ],
            [
                'gallery'    => [ 'type' => 'cooked', 'items' => [ '10', '11', '12', '13' ] ],
                'directions' => [
                    'a' => [ 'image' => '14', 'content' => 'Mix' ],
                    'b' => [ 'image' => '11', 'content' => 'Bake' ],
                    'c' => [ 'image' => '12', 'content' => 'Serve' ],
                ],
            ],
            [ 'read_post:10', 'read_post:11', 'read_post:14' ]
        );

        $this->assertSame( [ '10', '12' ], $saved['gallery']['items'] );
        $this->assertSame( [ '14', '', '12' ], array_column( $saved['directions'], 'image' ) );
        $this->assertSame( 'Bake', $saved['directions']['b']['content'] );
    }

    public function test_save_keeps_only_videos_the_user_can_read_or_already_used() {
        $GLOBALS['_cooked_test_videos'] = [ 20, 21, 22 ];

        $saved = $this->save_settings(
            [ 'directions' => [ 'a' => [ 'video' => 20, 'image' => 30, 'content' => 'Mix' ] ] ],
            [
                'directions' => [
                    'a' => [ 'video' => '20', 'content' => 'Mix' ],
                    'b' => [ 'video' => '21', 'content' => 'Bake' ],
                    'c' => [ 'video' => '22', 'content' => 'Serve' ],
                    'd' => [ 'video' => '30', 'content' => 'Eat' ],
                ],
            ],
            [ 'read_post:20', 'read_post:21' ]
        );
        unset( $GLOBALS['_cooked_test_videos'] );

        $this->assertSame( [ '20', '', '22', '' ], array_column( $saved['directions'], 'video' ) );
    }

    public function test_save_ignores_stored_values_that_are_not_ids() {
        $saved = $this->save_settings(
            [ 'gallery' => [ 'items' => [ [ 99 ] ] ], 'directions' => [ 'a' => [ 'image' => [ 5 ], 'content' => 'Mix' ] ] ],
            [
                'gallery'    => [ 'type' => 'cooked', 'items' => [ '1' ] ],
                'directions' => [ 'a' => [ 'image' => '1', 'content' => 'Mix' ] ],
            ],
            [ 'read_post:1' ]
        );

        $this->assertEmpty( $saved['gallery']['items'] );
        $this->assertSame( '', $saved['directions']['a']['image'] );
    }

    public function test_save_keeps_the_guest_author_for_users_who_edit_only_their_own_posts() {
        $stored    = [ 'guest_name' => 'Ana' ];
        $submitted = [ 'guest_name' => 'Famous Chef', 'guest_email' => 'chef@example.com' ];

        $saved = $this->save_settings( $stored, $submitted, [ 'edit_others_posts' ] );
        $this->assertSame( 'Ana', $saved['guest_name'] );
        $this->assertArrayNotHasKey( 'guest_email', $saved );

        $saved = $this->save_settings( $stored, $submitted, [] );
        $this->assertSame( 'Famous Chef', $saved['guest_name'] );
        $this->assertSame( 'chef@example.com', $saved['guest_email'] );
    }

    public function test_save_keeps_stored_fields_the_editor_did_not_show() {
        $stored = [ 'guest_name' => 'Ana', 'guest_email' => 'ana@example.com', 'seo_description' => 'A warm soup' ];

        foreach ( [ [], [ 'edit_others_posts' ] ] as $denied ) {
            $saved = $this->save_settings( $stored, [ 'notes' => 'Stir' ], $denied );
            $this->assertSame( 'Stir', $saved['notes'] );
            $this->assertSame( $stored, array_intersect_key( $saved, $stored ) );
        }
    }

    public function test_save_lets_editors_clear_the_fields_they_submit() {
        $cleared = [ 'guest_name' => '', 'guest_email' => '', 'seo_description' => '' ];
        $saved   = $this->save_settings( [ 'guest_name' => 'Ana', 'guest_email' => 'ana@example.com', 'seo_description' => 'A warm soup' ], $cleared, [] );

        $this->assertSame( $cleared, array_intersect_key( $saved, $cleared ) );
    }

    public function test_save_keeps_backslashes() {
        $GLOBALS['_cooked_test_updated_posts'] = [];

        $saved = $this->save_settings( [], wp_slash( [ 'excerpt' => 'C:\temp', 'directions' => [ 'a' => [ 'content' => 'Mix \o/' ] ] ] ), [] );

        $this->assertSame( 'C:\temp', $saved['excerpt'] );
        $this->assertSame( 'Mix \o/', $saved['directions']['a']['content'] );
        $post = end( $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertSame( 'C:\temp', $post['post_excerpt'] );
        $this->assertStringContainsString( 'C:\temp', $post['post_content'] );
    }

    private function with_shortcodes( $tags, $run ) {
        $previous                  = $GLOBALS['shortcode_tags'] ?? null;
        $GLOBALS['shortcode_tags'] = $tags;

        try {
            $run();
        } finally {
            $GLOBALS['shortcode_tags'] = $previous;
        }
    }

    /** @dataProvider shortcode_texts */
    public function test_shortcodes_are_removed_from_text( $text, $expected ) {
        $this->with_shortcodes(
            array_fill_keys( [ 'caption', 'gallery', 'timer', 'cooked-timer' ], '__return_empty_string' ),
            function () use ( $text, $expected ) {
                $this->assertSame( $expected, Cooked_Recipe_Meta::without_shortcodes( $text ) );
                $this->assertSame( [ 'a' => [ $expected ] ], Cooked_Recipe_Meta::without_shortcodes( [ 'a' => [ $text ] ] ) );
            }
        );
    }

    public function shortcode_texts() {
        return [
            'plain text'              => [ 'Salt [ ] & pepper', 'Salt [ ] & pepper' ],
            'number'                  => [ 5, 5 ],
            'enclosed text'           => [ '[caption id=1]Soup[/caption]', 'Soup' ],
            'self closing'            => [ 'a[gallery/]b', 'ab' ],
            'escaped'                 => [ '[[gallery]]', '[]' ],
            'nested'                  => [ 'a[gal[gallery]lery ids=1]b', 'ab' ],
            'after a less-than sign'  => [ '3 < [gallery ids=1] 5', '3 <  5' ],
            'inside an HTML tag'      => [ '<a title="[gallery]">x</a>', '<a title="">x</a>' ],
            'bracket entities'        => [ '&#91;gallery&#93;', '' ],
            'padded entities'         => [ '&#091;gallery&#0093;', '' ],
            'hexadecimal entities'    => [ '&#x5b;gallery&#X05D;', '' ],
            'entities, not registered' => [ '&#091;late id=1&#093; &#x5B;late]', '(late id=1) (late)' ],
            'control character'       => [ "[gal\x01lery]", '' ],
            'nested too deep'         => [ str_repeat( '[gal', 12 ) . '[gallery]' . str_repeat( 'lery]', 12 ), '(gal(gal(gallery]lery]lery]' ],
            'timer holding a gallery' => [ '[timer minutes=5][gallery][/timer]', '[timer minutes=5][/timer]' ],
            'longer name'             => [ '[gallery-notes]', '(gallery-notes)' ],
            'not registered yet'      => [ 'Salt [optional] [late id=1]x[/late]', 'Salt (optional) (late id=1)x(/late)' ],
            'bracket in an attribute' => [ '[late a=[b] c]', '(late a=(b) c)' ],
            'brackets in brackets'    => [ '[a [b [c] d] [e]] f]', '(a (b (c) d) (e)) f]' ],
            'timer in brackets'       => [ '[rest [timer minutes=5]5 minutes[/timer] first]', '(rest [timer minutes=5]5 minutes[/timer] first)' ],
            'bracket never closed'    => [ '[late [timer minutes=5]5[/timer]', '(late [timer minutes=5]5[/timer]' ],
            'inside a timer'          => [ '[timer minutes=5][late][/timer]', '[timer minutes=5](late)[/timer]' ],
            'name like a timer'       => [ '[timer2]', '(timer2)' ],
        ];
    }

    public function test_timer_shortcode_of_another_plugin_is_removed() {
        $this->with_shortcodes(
            [
                'cooked-timer' => '__return_empty_string',
                'timer'        => '__return_true',
            ],
            function () {
                $this->assertSame( 'a[cooked-timer seconds=5]', Cooked_Recipe_Meta::without_shortcodes( 'a[timer x=1][cooked-timer seconds=5]' ) );
            }
        );
    }

    public function test_text_survives_thousands_of_registered_shortcodes() {
        $previous                  = $GLOBALS['shortcode_tags'] ?? null;
        $GLOBALS['shortcode_tags'] = [];
        for ( $i = 0; $i < 6000; $i++ ) {
            $GLOBALS['shortcode_tags'][ 'some_plugin_shortcode_' . $i ] = '__return_empty_string';
        }

        try {
            $this->assertSame( 'Mix well', Cooked_Recipe_Meta::without_shortcodes( 'Mix [some_plugin_shortcode_5999 a=1]well[some_plugin_shortcode_0]' ) );
        } finally {
            $GLOBALS['shortcode_tags'] = $previous;
        }
    }
}
