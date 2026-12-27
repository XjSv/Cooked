<?php
/**
 * Tests for how recipes and their shortcodes are rendered.
 *
 * @package Cooked
 * @subpackage Tests
 */

class RecipeRenderingTest extends FilterTestCase {

    private $shortcodes;

    protected function setUp(): void {
        parent::setUp();
        $this->shortcodes           = new Cooked_Shortcodes();
        $GLOBALS['_cooked_settings'] = [
            'recipe_info_display_options' => [ 'excerpt', 'author', 'servings' ],
            'recipe_taxonomies'           => [],
        ];
        $GLOBALS['recipe_settings'] = null;
        $GLOBALS['recipe']          = null;
    }

    protected function tearDown(): void {
        unset(
            $GLOBALS['recipe_settings'],
            $GLOBALS['recipe'],
            $GLOBALS['recipe_classes'],
            $GLOBALS['post'],
            $GLOBALS['_cooked_test_shortcode_tag'],
            $GLOBALS['_cooked_test_is_front_page'],
            $GLOBALS['_cooked_test_mime_types'],
            $GLOBALS['_cooked_test_get_col'],
            $GLOBALS['_cooked_test_is_singular'],
            $GLOBALS['_cooked_test_queried_object_id'],
            $GLOBALS['_cooked_test_members_only'],
            $GLOBALS['_cooked_test_password_required'],
            $GLOBALS['wp_embed']
        );
        parent::tearDown();
    }

    private function seed( $id, $settings = [], $post = [] ) {
        $GLOBALS['_cooked_test_titles'][ $id ]                        = 'Recipe ' . $id;
        $GLOBALS['_cooked_test_post_meta'][ $id ]['_recipe_settings'] = array_merge(
            [
                'cooked_version' => COOKED_VERSION,
                'excerpt'        => 'Excerpt ' . $id,
                'nutrition'      => [ 'servings' => 4 ],
            ],
            $settings
        );

        $recipe_post = new WP_Post();
        foreach ( array_merge( [ 'ID' => $id, 'post_title' => 'Recipe ' . $id, 'post_author' => 1, 'post_status' => 'publish', 'post_type' => 'cp_recipe', 'post_content' => 'Text of ' . $id ], $post ) as $key => $value ) {
            $recipe_post->$key = $value;
        }
        $GLOBALS['_cooked_test_posts'][ $id ] = $recipe_post;

        return $recipe_post;
    }

    // Runs a shortcode through the filter, as do_shortcode_tag() does.
    private function shortcode( $tag, $attr = [] ) {
        $GLOBALS['_cooked_test_shortcode_tag'] = function ( $m ) use ( $tag, $attr ) {
            $output = $this->shortcodes->preprocess_shortcode( false, $tag, $attr, $m );
            $method = str_replace( '-', '_', $tag ) . '_shortcode';

            return false !== $output ? $output : $this->shortcodes->$method( $attr );
        };

        return do_shortcode_tag( [ '', '', $tag, '', '', '', '' ] );
    }

    public function test_settings_without_a_version_are_kept() {
        $this->seed( 5 );
        unset( $GLOBALS['_cooked_test_post_meta'][5]['_recipe_settings']['cooked_version'] );

        $settings = Cooked_Recipes::get_settings( 5 );

        $this->assertSame( 'Excerpt 5', $settings['excerpt'] );
        $this->assertSame( 4, $settings['nutrition']['servings'] );
    }

    public function test_each_shortcode_shows_the_recipe_in_its_id() {
        $this->seed( 5 );
        $this->seed( 6 );
        $page            = $this->seed( 9, [], [ 'post_type' => 'page' ] );
        $GLOBALS['post'] = $page;

        $this->assertStringContainsString( 'Excerpt 5', $this->shortcode( 'cooked-excerpt', [ 'id' => '5' ] ) );
        $this->assertStringContainsString( 'Excerpt 6', $this->shortcode( 'cooked-excerpt', [ 'id' => '6' ] ) );
        $this->assertSame( 'Recipe 6', $this->shortcode( 'cooked-title', [ 'id' => '6' ] ) );
        $this->assertNull( $GLOBALS['recipe_settings'] );
        $this->assertSame( $page, $GLOBALS['post'] );

        $GLOBALS['recipe_settings'] = Cooked_Recipes::get_settings( 5 );
        $this->assertStringContainsString( 'Excerpt 6', $this->shortcode( 'cooked-excerpt', [ 'id' => '6' ] ) );
        $this->assertStringContainsString( 'Excerpt 5', $this->shortcode( 'cooked-excerpt' ) );
    }

    public function test_shortcodes_follow_the_post_in_a_loop() {
        foreach ( [ false, true ] as $front_page ) {
            $GLOBALS['_cooked_test_is_front_page'] = $front_page;
            foreach ( [ 5, 6 ] as $id ) {
                $GLOBALS['post'] = $this->seed( $id );
                $this->assertStringContainsString( 'Excerpt ' . $id, $this->shortcode( 'cooked-excerpt' ) );
                $this->assertSame( 'Recipe ' . $id, $this->shortcode( 'cooked-title' ) );
            }
        }
    }

    public function test_recipe_shortcodes_show_nothing_on_a_front_page_without_a_recipe() {
        $GLOBALS['post']                       = $this->seed( 9, [], [ 'post_type' => 'page' ] );
        $GLOBALS['_cooked_test_is_front_page'] = true;

        foreach ( [ 'title', 'image', 'info', 'excerpt' ] as $name ) {
            $this->assertSame( '', $this->shortcode( 'cooked-' . $name ), $name );
            $this->assertNull( $GLOBALS['recipe_settings'], $name );
        }

        $this->seed( 5 );
        $this->assertSame( 'Recipe 5', $this->shortcode( 'cooked-title', [ 'id' => '5' ] ) );
    }

    public function test_a_shortcode_id_does_not_show_a_hidden_recipe() {
        $GLOBALS['post'] = $this->seed( 9, [], [ 'post_type' => 'page' ] );
        $this->seed( 5, [], [ 'post_status' => 'draft' ] );
        $this->seed( 6 );

        $this->assertSame( '', $this->shortcode( 'cooked-excerpt', [ 'id' => '5' ] ) );
        $this->assertSame( '', $this->shortcode( 'cooked-title', [ 'id' => '5' ] ) );
        $this->assertSame( '', $this->shortcode( 'cooked-title', [ 'id' => '9' ] ) );

        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $GLOBALS['_cooked_test_members_only']     = [ 6 ];
        $this->assertSame( '', $this->shortcode( 'cooked-excerpt', [ 'id' => '6' ] ) );
    }

    public static function servings() {
        return [
            [ 4, 4 ],
            [ '4', 4 ],
            [ '1.5', 1.5 ],
            [ 'Serves 4', 4 ],
            [ '4-6 people', 4 ],
            [ '4,6,8', 4 ],
            [ 'Serves 4, 6 or 8', 4 ],
            [ 'approx.4', 4 ],
            [ 'Serves 4.', 4 ],
            [ '.5', 0.5 ],
            [ 'Serves .5', 0.5 ],
            [ '1,5', 1.5 ],
            [ 'Serves 2.5', 2.5 ],
            [ '1,000 people', 1000 ],
            [ '1e999', 1 ],
            [ str_repeat( '9', 400 ), 1 ],
            [ 'a few', 1 ],
            [ '0', 1 ],
            [ '-2', 1 ],
            [ '', 1 ],
            [ false, 1 ],
            [ [], 1 ],
        ];
    }

    /** @dataProvider servings */
    public function test_servings_number( $servings, $expected ) {
        $this->assertSame( $expected, Cooked_Measurements::servings_number( $servings ) );
    }

    public function test_servings_text_scales_the_ingredients() {
        $GLOBALS['recipe_settings']         = [ 'nutrition' => [ 'servings' => 'Serves 4' ] ];
        $GLOBALS['_cooked_test_query_vars'] = [ 'servings' => 2 ];

        $this->assertSame( '3 Eggs', Cooked_Recipes::single_ingredient( [ 'amount' => '6', 'name' => 'Eggs' ], false, true ) );

        $GLOBALS['recipe_settings'] = [ 'nutrition' => [ 'servings' => 'some' ] ];
        $this->assertSame( '12 Eggs', Cooked_Recipes::single_ingredient( [ 'amount' => '6', 'name' => 'Eggs' ], false, true ) );
    }

    public function test_servings_below_zero_in_the_address_keep_the_amounts() {
        $GLOBALS['recipe_settings']         = [ 'nutrition' => [ 'servings' => 4 ] ];
        $GLOBALS['_cooked_test_query_vars'] = [ 'servings' => '-2' ];

        $this->assertSame( '6 Eggs', Cooked_Recipes::single_ingredient( [ 'amount' => '6', 'name' => 'Eggs' ], false, true ) );
    }

    public function test_csv_import_stores_servings_as_a_number() {
        foreach ( [ 'Serves 4' => '4', '6' => '6', 'a few' => null ] as $servings => $expected ) {
            $GLOBALS['_cooked_test_post_meta'] = [];
            Cooked_CSV_Import::import_recipe( [ 'title' => 'Soup', 'servings' => (string) $servings ], 2 );
            $stored = reset( $GLOBALS['_cooked_test_post_meta'] )['_recipe_settings'];

            $this->assertSame( $expected, $stored['nutrition']['servings'] ?? null, $servings );
        }
    }

    public function test_steps_without_numbers_keep_their_anchors() {
        $GLOBALS['recipe_settings'] = [
            'id'         => 5,
            'directions' => [
                [ 'content' => 'Mix' ],
                [ 'section_heading_name' => 'Later' ],
                [ 'content' => 'Bake' ],
            ],
        ];

        foreach ( [ 'true', 'false' ] as $numbers ) {
            $html = $this->shortcodes->cooked_directions_shortcode( [ 'numbers' => $numbers ] );
            $this->assertStringContainsString( 'id="cooked-recipe-5-step-1"', $html );
            $this->assertStringContainsString( 'id="cooked-recipe-5-step-2"', $html );
        }
    }

    public function test_nutrition_parts_show_without_their_total() {
        $label = Cooked_Shortcodes::nutrition_label_data( [ 'fiber' => '7', 'sat_fat' => '3' ] );

        $this->assertSame( [ 'sat_fat', 'fiber' ], array_column( $label['groups'][0], 'slug' ) );
    }

    public function test_nutrition_tiles_are_rounded_key_numbers() {
        $label = Cooked_Shortcodes::nutrition_label_data( [ 'calories' => '851', 'protein' => '27.83', 'fiber' => '2.13', 'fat' => '0', 'carbs' => '3.0', 'sodium' => 'low', 'iron' => '5' ] );

        $this->assertSame(
            [
                'calories' => '851',
                'protein'  => '28 g',
                'carbs'    => '3 g',
                'fat'      => '0 g',
                'fiber'    => '2.1 g',
                'sodium'   => 'low mg',
            ],
            array_map(
                function ( $tile ) {
                    return $tile['value'];
                },
                Cooked_Shortcodes::nutrition_tiles( $label )
            )
        );
    }

    public function test_nutrition_tiles_can_be_chosen() {
        $GLOBALS['recipe_settings'] = [ 'nutrition' => [ 'calories' => '851', 'trans_fat' => '1.04', 'added_sugars' => '12.6', 'iron' => '' ] ];

        $html = $this->shortcodes->cooked_nutrition_shortcode( [ 'style' => 'tiles', 'show' => 'added_sugars, unknown,iron,trans_fat,calories', 'full_label' => 'false' ] );
        preg_match_all( '#<dt>(.*?)</dt><dd>(.*?)</dd>#', $html, $tiles );
        $this->assertSame( [ 'Added Sugars', 'Trans Fat', 'Calories' ], $tiles[1] );
        $this->assertSame( [ '13 g', '1 g', '851' ], $tiles[2] );
        $this->assertStringNotContainsString( 'cooked-nutrition-label', $html );

        $this->assertSame( '', $this->shortcodes->cooked_nutrition_shortcode( [ 'style' => 'tiles', 'show' => 'iron', 'full_label' => 'false' ] ) );
    }

    public function test_content_of_the_ingredients_is_shown_between_the_heading_and_the_list() {
        $GLOBALS['recipe_settings'] = [ 'ingredients' => [ [ 'section_heading_name' => 'Dough' ] ] ];

        $html = $this->shortcodes->cooked_ingredients_shortcode( [ 'show_header' => 'true', 'style' => 'modern' ], '</p><p>SERVINGS</p><p>' );
        $this->assertMatchesRegularExpression( '#^<div class="cooked-recipe-ingredients cooked-recipe-ingredients-modern"[^>]*><h2 class="cooked-block-title">Ingredients</h2><p>SERVINGS</p>.*Dough#s', $html );
        $this->assertStringStartsWith( '<div class="cooked-recipe-ingredients">', $this->shortcodes->cooked_ingredients_shortcode( [] ) );
    }

    public function test_step_photos_go_to_the_right_with_a_switch_only_when_asked() {
        $GLOBALS['recipe_settings'] = [ 'directions' => [ [ 'content' => 'Mix', 'image' => 12 ], [ 'content' => 'Bake' ] ] ];

        $default = $this->shortcodes->cooked_directions_shortcode( [] );
        $this->assertStringStartsWith( '<div class="cooked-recipe-directions">', $default );
        foreach ( [ 'cooked-dir-media', 'cooked-dir-text', 'cooked-step-photos', 'cooked-directions-head' ] as $class ) {
            $this->assertStringNotContainsString( $class, $default );
        }

        $right = $this->shortcodes->cooked_directions_shortcode( [ 'media' => 'right', 'media_toggle' => 'true', 'style' => 'modern' ] );
        $this->assertStringContainsString( 'cooked-recipe-directions cooked-recipe-directions-modern cooked-directions-media-right', $right );
        $this->assertSame( 1, substr_count( $right, 'class="cooked-dir-media"' ) );
        $this->assertSame( 1, substr_count( $right, 'role="switch"' ) );

        // Nothing to hide, and no script in the AMP view.
        $GLOBALS['recipe_settings']['directions'][0]['image'] = 0;
        $this->assertStringNotContainsString( 'role="switch"', $this->shortcodes->cooked_directions_shortcode( [ 'media_toggle' => 'true' ] ) );
    }

    public function test_nutrition_tiles_come_with_the_label() {
        $GLOBALS['recipe_settings'] = [ 'nutrition' => [ 'calories' => '851', 'protein' => '27.83' ] ];

        $html = $this->shortcodes->cooked_nutrition_shortcode( [ 'style' => 'tiles' ] );
        $this->assertStringContainsString( '<dt>Protein</dt><dd>28 g</dd>', $html );
        $this->assertStringContainsString( '27.83g', substr( $html, (int) strpos( $html, '<details' ) ) );
        $this->assertStringNotContainsString( 'cooked-nutrition-tiles', $this->shortcodes->cooked_nutrition_shortcode( [] ) );

        // Without a key number, the label is not hidden behind a button.
        $GLOBALS['recipe_settings'] = [ 'nutrition' => [ 'iron' => '5' ] ];
        $html                       = $this->shortcodes->cooked_nutrition_shortcode( [ 'style' => 'tiles' ] );
        $this->assertStringContainsString( 'cooked-nutrition-label', $html );
        $this->assertStringNotContainsString( '<details', $html );
    }

    public function test_ingredients_and_directions_have_a_heading_only_when_asked() {
        $GLOBALS['recipe_settings'] = [
            'ingredients' => [ [ 'section_heading_name' => 'Dough' ] ],
            'directions'  => [ [ 'content' => 'Mix' ] ],
        ];

        foreach ( [ 'Ingredients', 'Directions' ] as $title ) {
            $shortcode = 'cooked_' . strtolower( $title ) . '_shortcode';
            $heading   = '<h2 class="cooked-block-title">' . $title . '</h2>';
            $this->assertStringContainsString( $heading, $this->shortcodes->$shortcode( [ 'show_header' => 'true' ] ) );
            $this->assertStringNotContainsString( $heading, $this->shortcodes->$shortcode( [ 'show_header' => 'false' ] ) );
            $this->assertStringNotContainsString( $heading, $this->shortcodes->$shortcode( [] ) );
        }

        $GLOBALS['recipe_settings'] = [];
        $this->assertSame( '', $this->shortcodes->cooked_ingredients_shortcode( [ 'show_header' => 'true' ] ) );
        $this->assertSame( '', $this->shortcodes->cooked_directions_shortcode( [ 'show_header' => 'true' ] ) );
    }

    public function test_changelog_without_a_heading_and_with_asterisks() {
        $file = tempnam( sys_get_temp_dir(), 'cooked' ) . '.txt';
        file_put_contents( $file, "* **FIX:** Multiply 2 * 3 * 4\n* An *italic* word, a = b = c\n" );
        $html = Cooked_Functions::parse_readme_changelog( $file );
        $full = Cooked_Functions::parse_readme_full_changelog( $file );
        unlink( $file );

        foreach ( [ $html, $full ] as $output ) {
            $this->assertStringContainsString( 'Multiply 2 * 3 * 4</li>', $output );
            $this->assertStringContainsString( '<li class="cooked-change-fix">', $output );
            $this->assertStringContainsString( '<li> An <em>italic</em> word, a = b = c</li>', $output );
            $this->assertSame( 1, substr_count( $output, '<ul' ) );
        }
        $this->assertStringContainsString( COOKED_VERSION, $html );
    }

    public function test_hide_excerpt_accepts_every_true_value() {
        $GLOBALS['recipe'] = [
            'id'      => 5,
            'title'   => 'Recipe 5',
            'excerpt' => 'Excerpt 5',
            'author'  => [ 'name' => 'Ann' ],
        ];
        $this->seed( 5 );

        foreach ( [ [ 'true', false ], [ '1', false ], [ true, false ], [ 'false', true ], [ false, true ] ] as list( $hide, $shown ) ) {
            $GLOBALS['recipe_classes'] = false;
            $html                      = $this->capture_output(
                function () use ( $hide ) {
                    $args = [ 'hide_excerpt' => $hide ];
                    include COOKED_DIR . 'templates/front/recipe-single.php';
                }
            );

            $this->assertSame( $shown, false !== strpos( $html, 'Excerpt 5' ) );
            $this->assertSame( 1, substr_count( $html, 'cooked-recipe-card-sep' ) );
            $this->assertSame( $shown, strpos( $html, 'cooked-recipe-card-sep' ) > strpos( $html, 'cooked-recipe-card-author' ), 'The separator is between two texts.' );
        }
    }

    // WP-CLI reads one alias per command: list_tools is the name used before 2.0.
    public function test_cli_has_the_documented_list_command() {
        $this->assertMatchesRegularExpression( '/@subcommand list\n\s*\* @alias list_tools\n(?:(?!\*\/).)*\*\/\s*public function list_tools/s', file_get_contents( COOKED_DIR . 'src/System/Cli.php' ) );
    }

    private function on_recipe_page( $recipe_id ) {
        $GLOBALS['_cooked_test_is_singular']       = true;
        $GLOBALS['_cooked_test_queried_object_id'] = $recipe_id;
        $GLOBALS['wp_embed']                       = new class() {
            public function autoembed( $content ) {
                return $content;
            }

            public function run_shortcode( $content ) {
                return $content;
            }
        };
    }

    private function as_visitor( $members_only ) {
        $GLOBALS['_cooked_test_members_only']     = $members_only;
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
    }

    public function test_only_the_recipe_of_the_page_becomes_the_template() {
        $recipes = new Cooked_Recipes();
        $own     = $this->seed( 74 );
        $page    = $this->seed( 75, [], [ 'post_type' => 'page' ] );
        $other   = $this->seed( 76 );
        $this->on_recipe_page( 74 );
        $this->as_visitor( [ 77 ] );

        $GLOBALS['post'] = $own;
        $this->assertNotSame( 'Recipe text', $recipes->recipe_template( 'Recipe text' ) );
        $this->assertNotSame( '', $recipes->recipe_template( '' ) );

        foreach ( [ $page, $other, null ] as $post ) {
            $GLOBALS['post'] = $post;
            $this->assertSame( 'Other text', $recipes->recipe_template( 'Other text' ) );
        }

        // Another recipe listed on the page follows its own membership.
        $GLOBALS['post'] = $this->seed( 77 );
        $this->assertStringContainsString( 'members only', $recipes->recipe_template( 'Other text' ) );
    }

    public function test_password_form_is_not_replaced_by_the_template() {
        $GLOBALS['post'] = $this->seed( 78 );
        $this->on_recipe_page( 78 );
        $this->as_visitor( [] );
        $GLOBALS['_cooked_test_password_required'] = [ 78 ];

        $this->assertSame( 'Password form', ( new Cooked_Recipes() )->recipe_template( 'Password form' ) );
    }

    public function test_schema_has_characters_instead_of_entities() {
        $this->seed( 5 );
        $recipe = [
            'id'          => 5,
            'title'       => 'Mom&#8217;s soup',
            'excerpt'     => 'Salt &amp; pepper',
            'ingredients' => [ [ 'amount' => '1 1/2', 'measurement' => 'cup', 'name' => 'flour' ] ],
            'directions'  => [ [ 'content' => 'Bake &lt;/script&gt;&lt;!--&lt;script&gt; &amp; serve' ] ],
        ];

        $schema = Cooked_SEO::schema_values( $recipe );
        $this->assertStringStartsWith( '1 ½ ', $schema['recipeIngredient'][0] );
        $this->assertSame( 'Mom’s soup', $schema['name'] );
        $this->assertSame( 'Salt & pepper', $schema['description'] );
        $this->assertSame( 'Bake </script><!--<script> & serve', trim( $schema['recipeInstructions'][0]['text'] ) );

        $html = Cooked_SEO::json_ld( $recipe );
        $this->assertSame( 2, substr_count( $html, '<' ), 'Text cannot open or close a tag.' );
    }

    public function test_draft_source_recipe_has_related_recipes() {
        $source = $this->seed( 5, [], [ 'post_status' => 'draft' ] );
        $this->seed( 6 );
        $GLOBALS['_cooked_test_query_posts'] = [ $source ];
        $queries                             = [];

        // WordPress leaves the draft out when only published recipes are asked for.
        $GLOBALS['_cooked_test_query_count'] = 0;
        $html                                = $this->with_filter(
            'cooked_related_recipes_display_ids',
            function ( $ids ) use ( &$queries ) {
                $queries[] = $GLOBALS['_cooked_test_last_query']['post_status'];
                return $ids;
            },
            function () {
                return $this->shortcodes->cooked_related_recipes_shortcode( [ 'id' => '5', 'include_ids' => '6', 'limit' => 1 ] );
            }
        );

        $this->assertStringContainsString( 'cooked-related-recipes-grid', $html );
        $this->assertSame( [ 'any' ], $queries, 'The recipe is not loaded again as published only.' );
    }

    public function test_gallery_shows_an_svg_but_not_a_document() {
        $GLOBALS['_cooked_test_non_images'] = [ 7, 8 ];
        $GLOBALS['_cooked_test_mime_types'] = [ 7 => 'image/svg+xml' ];
        $GLOBALS['recipe_settings']         = [
            'id'      => 5,
            'gallery' => [
                'type'  => 'cooked',
                'items' => [ 6, 7, 8 ],
            ],
        ];

        $html = $this->shortcodes->cooked_gallery_shortcode( [ 'nav' => 'thumbs' ] );

        $this->assertSame( 2, substr_count( $html, 'class="cooked-gallery-slide ' ) );
        $this->assertSame( 4, substr_count( $html, '<img' ) );
        $this->assertStringContainsString( 'file-7', $html );
        $this->assertStringNotContainsString( 'file-8', $html );
        $this->assertStringNotContainsString( 'data-pswp-width="0"', $html );
    }

    public function test_saving_keeps_an_svg_in_the_gallery() {
        $GLOBALS['_cooked_test_non_images'] = [ 7, 8 ];
        $GLOBALS['_cooked_test_mime_types'] = [ 7 => 'image/svg+xml' ];
        $method                             = new ReflectionMethod( Cooked_Recipe_Meta::class, 'keep_permitted_values' );
        if ( PHP_VERSION_ID < 80100 ) {
            $method->setAccessible( true );
        }

        $saved = $method->invoke( null, [ 'gallery' => [ 'items' => [ '7', '8' ] ] ], [] );

        $this->assertSame( [ '7' ], $saved['gallery']['items'] );
    }
}
