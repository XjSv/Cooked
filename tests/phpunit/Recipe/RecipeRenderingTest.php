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
            $GLOBALS['wp_current_filter'],
            $GLOBALS['_cooked_test_shortcode_tag'],
            $GLOBALS['_cooked_test_is_front_page'],
            $GLOBALS['_cooked_test_mime_types'],
            $GLOBALS['_cooked_test_get_col'],
            $GLOBALS['_cooked_test_is_singular'],
            $GLOBALS['_cooked_test_in_the_loop'],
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
            $this->assertStringContainsString( 'id="cooked-single-direction-step-1"', $html );
            $this->assertStringContainsString( 'id="cooked-single-direction-step-2"', $html );
        }
    }

    public function test_nutrition_parts_show_without_their_total() {
        $label = Cooked_Shortcodes::nutrition_label_data( [ 'fiber' => '7', 'sat_fat' => '3' ] );

        $this->assertSame( [ 'sat_fat', 'fiber' ], array_column( $label['groups'][0], 'slug' ) );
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

    public function test_shortcode_example_uses_real_details() {
        $this->assertStringNotContainsString( 'author,difficulty_level', file_get_contents( COOKED_DIR . 'templates/admin/frame/recipe-shortcodes.php' ) );
    }

    // WP-CLI reads one alias per command: list_tools is the name used before 2.0.
    public function test_cli_has_the_documented_list_command() {
        $this->assertMatchesRegularExpression( '/@subcommand list\n\s*\* @alias list_tools\n(?:(?!\*\/).)*\*\/\s*public function list_tools/s', file_get_contents( COOKED_DIR . 'src/System/Cli.php' ) );
    }

    public function test_text_of_another_page_is_not_replaced_on_a_members_only_recipe() {
        $GLOBALS['post'] = $this->seed( 5 );
        $this->seed( 9, [], [ 'post_type' => 'page' ] );
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $GLOBALS['_cooked_test_members_only']     = [ 5 ];
        $GLOBALS['_cooked_test_get_col']          = function ( $query ) {
            return false !== strpos( $query, "post_content = 'Text of 9'" ) ? [ '9' ] : [];
        };
        $recipes                                  = new Cooked_Recipes();

        foreach ( [ false, true ] as $singular ) {
            $GLOBALS['_cooked_test_is_singular'] = $singular;
            $this->assertSame( 'Text of 9', $recipes->recipe_template( Cooked_Recipes::find_content_owners( 'Text of 9' ) ) );
        }

        $GLOBALS['_cooked_test_is_singular'] = false;
        $this->assertStringContainsString( 'members only', $recipes->recipe_template( Cooked_Recipes::find_content_owners( 'Text of 5' ) ) );
    }

    public function test_an_unfinished_content_filter_does_not_affect_the_next_text() {
        $GLOBALS['post']                 = $this->seed( 5 );
        $GLOBALS['_cooked_test_get_col'] = function () {
            return [ '9' ];
        };
        $this->seed( 9, [], [ 'post_type' => 'page' ] );
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $GLOBALS['_cooked_test_members_only']     = [ 5 ];

        Cooked_Recipes::find_content_owners( 'Text of 5' );
        $GLOBALS['wp_current_filter'] = [ 'the_content', 'the_content' ];
        Cooked_Recipes::find_content_owners( 'Interrupted text of 9' );
        unset( $GLOBALS['wp_current_filter'] );

        $this->assertStringContainsString( 'members only', ( new Cooked_Recipes() )->recipe_template( 'Text of 5' ) );
    }

    // Finds the seeded posts by their content, as the database does.
    private function search_seeded_posts() {
        $GLOBALS['wpdb']->queries        = [];
        $GLOBALS['_cooked_test_get_col'] = function ( $query ) {
            $ids = [];
            foreach ( $GLOBALS['_cooked_test_posts'] as $id => $post ) {
                $is_type = 'cp_recipe' === $post->post_type ? false === strpos( $query, 'NOT IN' ) : false === strpos( $query, "post_type = 'cp_recipe'" );
                $matches = preg_match( "/LIKE BINARY '%(.*)%'$/s", $query, $match )
                    ? false !== strpos( $post->post_content, stripslashes( $match[1] ) )
                    : false !== strpos( $query, "post_content = '" . $post->post_content . "'" );
                if ( $is_type && $matches ) {
                    $ids[] = (string) $id;
                }
            }
            return $ids;
        };
    }

    private function render_text( $text ) {
        return ( new Cooked_Recipes() )->recipe_template( Cooked_Recipes::find_content_owners( $text ) );
    }

    private function as_visitor( $members_only ) {
        $GLOBALS['_cooked_test_members_only']     = $members_only;
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $this->search_seeded_posts();
    }

    public function test_a_part_of_a_recipe_text_follows_its_own_recipe() {
        $parts   = [ '<p>The first part of recipe 61, 100% free.</p>', '<p>The second part of recipe 61, for members.</p>' ];
        $trimmed = 'The first part of&hellip;';
        $this->seed( 61, [], [ 'post_content' => implode( "\n<!--more-->\n", $parts ) ] );
        $current = $this->seed( 62, [], [ 'post_content' => '<p>Something else that is long enough.</p>' ] );
        Cooked_Recipes::remember_trimmed_text( $trimmed, 4, '&hellip;', implode( "\n<!--more-->\n", $parts ) );

        foreach ( [ $current, $this->seed( 63, [], [ 'post_type' => 'page' ] ), null ] as $post ) {
            $GLOBALS['post'] = $post;
            $this->as_visitor( [ 61 ] );
            foreach ( [ $parts[0], "\n" . $parts[1], $trimmed ] as $text ) {
                $this->assertStringContainsString( 'members only', $this->render_text( $text ) );
            }
        }

        // The other way around: an open recipe's text on a members-only recipe.
        $GLOBALS['post'] = $current;
        $this->as_visitor( [ 62 ] );
        foreach ( [ $parts[0], $parts[1], $trimmed ] as $text ) {
            $this->assertSame( $text, $this->render_text( $text ) );
        }
    }

    public function test_a_few_words_are_not_taken_for_a_part_of_a_recipe() {
        $GLOBALS['post'] = $this->seed( 64, [], [ 'post_type' => 'page' ] );
        $this->seed( 65, [], [ 'post_content' => '<h3 class="cooked-heading">Ingredients</h3><p>Salt</p>' ] );
        $this->as_visitor( [ 65 ] );

        $this->assertSame( '<h3 class="cooked-heading">Ingredients</h3>', $this->render_text( '<h3 class="cooked-heading">Ingredients</h3>' ) );
    }

    public function test_the_text_of_the_current_post_needs_no_lookup() {
        $GLOBALS['post'] = $this->seed( 66, [], [ 'post_type' => 'post', 'post_content' => "<p>A teaser of the post.</p>\n<!--more-->\n<p>The rest.</p>" ] );
        $this->as_visitor( [ 65 ] );

        $this->assertSame( '<p>A teaser of the post.</p>', $this->render_text( '<p>A teaser of the post.</p>' ) );
        $this->assertSame( [], $GLOBALS['wpdb']->queries );

        // Outside a recipe, only recipes are searched.
        $this->render_text( 'Text that no post has at all.' );
        $this->assertCount( 1, $GLOBALS['wpdb']->queries );
        $this->assertStringContainsString( "post_type = 'cp_recipe' AND", $GLOBALS['wpdb']->queries[0] );
    }

    public function test_an_unpublished_copy_does_not_hide_a_published_recipe() {
        $text            = 'The same text in two different recipes.';
        $GLOBALS['post'] = $this->seed( 67, [], [ 'post_type' => 'page' ] );
        $this->seed( 68, [], [ 'post_content' => $text ] );

        foreach ( [ 'draft', 'trash' ] as $status ) {
            $this->seed( 69, [], [ 'post_content' => $text, 'post_status' => $status ] );
            $this->as_visitor( [ 69 ] );
            $this->assertSame( $text, $this->render_text( $text ) );
            $this->as_visitor( [ 68 ] );
            $this->assertStringContainsString( 'members only', $this->render_text( $text ) );
        }
    }

    public function test_text_of_a_password_protected_recipe_asks_for_the_password() {
        $text            = 'The text of a recipe with a password.';
        $GLOBALS['post'] = $this->seed( 70, [], [ 'post_type' => 'page' ] );
        $this->seed( 71, [], [ 'post_content' => $text ] );
        $this->as_visitor( [] );
        $GLOBALS['_cooked_test_password_required'] = [ 71 ];

        $this->assertStringContainsString( 'post-password-form', $this->render_text( $text ) );

        $GLOBALS['_cooked_test_password_required'] = [];
        $this->assertSame( $text, $this->render_text( $text ) );
    }

    public function test_text_of_another_recipe_is_not_replaced_by_the_recipe_page() {
        $text            = 'The text of the other recipe.';
        $GLOBALS['post'] = $this->seed( 72, [], [ 'post_content' => 'The text of the recipe on the page.' ] );
        $this->seed( 73, [], [ 'post_content' => $text ] );
        $this->on_recipe_page( 72 );

        $this->as_visitor( [] );
        $this->assertSame( $text, $this->render_text( $text ) );
        $this->assertStringNotContainsString( 'The text of the recipe on the page.', $this->render_text( 'The text of the recipe on the page.' ) );

        $this->as_visitor( [ 73 ] );
        $this->assertStringContainsString( 'members only', $this->render_text( $text ) );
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

    public function test_only_the_recipe_text_is_replaced_on_a_recipe_page() {
        $own             = 'The text of the recipe on the page.';
        $page            = 'The text of a page shown in the footer.';
        $other           = 'The text of another recipe in a list.';
        $GLOBALS['post'] = $this->seed( 74, [], [ 'post_content' => $own ] );
        $this->seed( 75, [], [ 'post_type' => 'page', 'post_content' => $page ] );
        $this->seed( 76, [], [ 'post_content' => $other ] );
        $this->on_recipe_page( 74 );
        $this->as_visitor( [] );

        foreach ( [ true, false ] as $in_the_loop ) {
            $GLOBALS['_cooked_test_in_the_loop'] = $in_the_loop;
            $this->assertSame( $page, $this->render_text( $page ) );
            $this->assertSame( $other, $this->render_text( $other ) );
            $this->assertStringNotContainsString( $own, $this->render_text( $own ) );
        }

        // Outside the loop, a text that no post has is not the recipe's either.
        $this->assertSame( 'Popup text', $this->render_text( 'Popup text' ) );
        $this->assertSame( '', $this->render_text( '' ) );

        // In the loop, a changed or empty text still gives the recipe.
        $GLOBALS['_cooked_test_in_the_loop'] = true;
        $this->assertNotSame( 'Changed text', $this->render_text( 'Changed text' ) );
        $this->assertNotSame( '', $this->render_text( '' ) );

        // A second loop on the page.
        $GLOBALS['post'] = $GLOBALS['_cooked_test_posts'][76];
        $this->assertSame( $other, $this->render_text( $other ) );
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
