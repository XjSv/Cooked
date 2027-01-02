<?php

use Cooked\Blocks\Blocks;

require_once dirname( __DIR__ ) . '/framework/blocks-api.php';

class BlocksTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_block_collection']    = null;
        $GLOBALS['_cooked_test_script_translations'] = [];
        $GLOBALS['_cooked_test_blocks']              = [];
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp'], $GLOBALS['wp_embed'], $GLOBALS['_cooked_test_is_preview'], $GLOBALS['_cooked_test_do_shortcode'], $GLOBALS['shortcode_tags'] );
        parent::tearDown();
    }

    public function test_registers_the_compiled_blocks_with_the_bundled_translations() {
        Blocks::register();

        $path = COOKED_DIR . 'assets/blocks';
        $this->assertSame( [ $path, $path . '/blocks-manifest.php' ], $GLOBALS['_cooked_test_block_collection'] );
        $this->assertSame( [ 'cooked', COOKED_DIR . 'languages' ], $GLOBALS['_cooked_test_script_translations']['cooked-blocks'] );
    }

    public function test_every_compiled_block_has_a_render_method() {
        Blocks::register();

        $blocks = array_keys( require COOKED_DIR . 'assets/blocks/blocks-manifest.php' );
        $this->assertCount( count( $blocks ), $GLOBALS['_cooked_test_blocks'] );
        foreach ( $blocks as $block ) {
            $this->assertIsCallable( $GLOBALS['_cooked_test_blocks'][ COOKED_DIR . 'assets/blocks/' . $block ]['render_callback'] );
        }
    }

    public function test_the_recipe_block_without_a_recipe_shows_nothing() {
        $this->assertSame( '', Blocks::render_recipe( [] ) );
        $this->assertSame( '', Blocks::render_recipe( [ 'layout' => 'modern' ] ) );
    }

    public function test_the_recipe_block_shows_the_recipe_in_its_own_element() {
        $this->assertMatchesRegularExpression( '#^<div class="wp-block"><div id="cooked-recipe-embed-41".*</div></div>$#s', Blocks::render_recipe( [ 'id' => 41 ] ) );
    }

    public function test_shortcodes_in_the_text_of_a_recipe_stay_text() {
        add_filter(
            'cooked_recipe_shortcode_output',
            function () {
                return '<b>[gallery] [[x]]</b><script>a[0]</script>';
            }
        );

        $this->assertSame( '<div class="wp-block"><b>&#91;gallery] &#91;&#91;x]]</b><script>a[0]</script></div>', Blocks::render_recipe( [ 'id' => 41 ] ) );
    }

    /**
     * @dataProvider preview_requests
     */
    public function test_the_recipe_block_shows_a_draft_only_to_its_writer( $status, $is_preview, $route ) {
        $post = new WP_Post();
        foreach ( [ 'ID' => 41, 'post_type' => 'cp_recipe', 'post_status' => 'draft' ] as $field => $value ) {
            $post->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][41]  = $post;
        $GLOBALS['_cooked_test_is_preview'] = $is_preview;
        $GLOBALS['wp']                      = (object) [ 'query_vars' => $route ? [ 'rest_route' => $route ] : [] ];

        $GLOBALS['wp_embed']                   = new class() {
            public function autoembed( $content ) {
                return $content;
            }
        };

        Blocks::render_recipe( [ 'id' => 41 ] );

        $this->assertSame( $status, $GLOBALS['_cooked_test_last_query']['post_status'] );
    }

    public static function preview_requests() {
        return [
            'page'         => [ 'publish', false, '' ],
            'post in REST' => [ 'publish', false, '/wp/v2/posts/5' ],
            'post preview' => [ 'draft', true, '' ],
            'editor'       => [ 'draft', false, '/wp/v2/block-renderer/cooked/recipe' ],
        ];
    }

    public function test_the_editor_gets_the_templates_and_the_dark_mode_setting() {
        $GLOBALS['_cooked_test_inline_scripts'] = [];
        update_option( 'cooked_settings', [ 'dark_mode' => 'enabled' ] );

        Blocks::editor_data();

        $script = $GLOBALS['_cooked_test_inline_scripts'][0];
        $data   = json_decode( substr( $script['data'], strlen( 'window.cookedBlocks = ' ), -1 ), true );
        $this->assertSame( [ 'cooked-blocks', 'before' ], [ $script['handle'], $script['position'] ] );
        $this->assertSame( 'enabled', $data['darkMode'] );
        $this->assertContains( 'classic', array_column( $data['templates'], 'value' ) );
        $this->assertContains( [ 'value' => 'cup', 'label' => 'cups' ], $data['measurements'] );
        $this->assertSame( [ '1', '2', '3' ], array_column( $data['difficultyLevels'], 'value' ) );
    }

    public function test_another_plugin_can_add_data_for_the_block_scripts() {
        $GLOBALS['_cooked_test_inline_scripts'] = [];
        add_filter(
            'cooked_block_editor_data',
            function ( $data ) {
                $data['moreDetails'][] = [ 'value' => 'rating', 'label' => '</script>' ];

                return $data;
            }
        );

        Blocks::editor_data();

        $script = $GLOBALS['_cooked_test_inline_scripts'][0]['data'];
        $data   = json_decode( substr( $script, strlen( 'window.cookedBlocks = ' ), -1 ), true );
        $this->assertSame( [ [ 'value' => 'rating', 'label' => '</script>' ] ], $data['moreDetails'] );
        $this->assertStringNotContainsString( '</script>', $script );
    }

    public function test_another_plugin_can_change_what_the_browse_block_shows() {
        $received                  = null;
        $GLOBALS['shortcode_tags'] = [
            'cooked-browse' => function ( $atts ) use ( &$received ) {
                $received = $atts;

                return 'OUTPUT';
            },
        ];
        add_filter(
            'cooked_browse_block_atts',
            function ( $atts, $attributes ) {
                return [ 'layout' => $attributes['layout'] ] + $atts;
            },
            10,
            2
        );

        Blocks::render_browse( [ 'layout' => 'modern', 'columns' => 2 ] );

        $this->assertSame( [ 'modern', 2 ], [ $received['layout'], $received['columns'] ] );
    }

    public function test_unsaved_changes_are_never_written_to_the_post() {
        preg_match( '/BLOCKS = \[(.*?)\]/s', file_get_contents( COOKED_DIR . 'blocks-src/recipe-edits.js' ), $list );
        preg_match_all( "/'(.+?)'/", $list[1], $editable );

        foreach ( require COOKED_DIR . 'assets/blocks/blocks-manifest.php' as $folder => $block ) {
            $role = $block['attributes']['edits']['role'] ?? '';
            $this->assertSame( in_array( $block['name'], $editable[1], true ) ? 'local' : '', $role, $folder );
        }
    }

    /**
     * @dataProvider part_blocks
     */
    public function test_a_part_block_runs_its_shortcode_in_its_own_element( $block, $attributes, $shortcode ) {
        $this->seed_recipe();
        $GLOBALS['_cooked_test_do_shortcode'] = function ( $content ) use ( $shortcode ) {
            return $shortcode === $content ? 'PART' : $content;
        };

        $html = Blocks::{"render_recipe_$block"}( [ 'id' => 41 ] + $attributes );

        $this->assertSame( '<div id="cooked-recipe-41-' . $block . '" class="wp-block cooked-recipe-part">PART</div>', $html );
    }

    public static function part_blocks() {
        return [
            'modern details'     => [ 'details', [ 'details' => [ 'servings' ], 'look' => 'modern' ], '[cooked-info include="servings" style="modern" id="41"]' ],
            'step photos'        => [ 'directions', [ 'numbers' => true, 'media' => 'right', 'mediaToggle' => true, 'look' => 'modern' ], '[cooked-directions numbers="true" show_header="false" style="modern" media="right" media_toggle="true" id="41"]' ],
            'chosen tiles'       => [ 'nutrition', [ 'display' => 'tiles', 'tiles' => [ 'calories', 'sugars"]' ], 'fullLabel' => false ], '[cooked-nutrition style="tiles" show="calories,sugars" full_label="false" id="41"]' ],
            'tiles as text'      => [ 'nutrition', [ 'display' => 'tiles', 'tiles' => 'calories,sugars' ], '[cooked-nutrition style="tiles" show="calories,sugars" id="41"]' ],
            'no tiles'           => [ 'nutrition', [ 'display' => 'tiles', 'tiles' => [], 'fullLabel' => true ], '[cooked-nutrition style="tiles" show="none" id="41"]' ],
            'ingredients'   => [ 'ingredients', [ 'checkboxes' => true, 'showHeading' => false ], '[cooked-ingredients checkboxes="true" show_header="false" id="41"]' ],
            'directions'    => [ 'directions', [ 'numbers' => false, 'showHeading' => true ], '[cooked-directions numbers="false" show_header="true" id="41"]' ],
            'details'       => [ 'details', [ 'details' => [ 'servings', 'prep_time' ] ], '[cooked-info include="servings,prep_time" id="41"]' ],
            'details as text' => [ 'details', [ 'details' => 'servings,prep_time' ], '[cooked-info include="servings,prep_time" id="41"]' ],
            'nutrition'     => [ 'nutrition', [ 'display' => 'label' ], '[cooked-nutrition id="41"]' ],
            'tiles'         => [ 'nutrition', [ 'display' => 'tiles' ], '[cooked-nutrition style="tiles" id="41"]' ],
            'notes'         => [ 'notes', [ 'showHeading' => true ], '[cooked-notes show_header="true" id="41"]' ],
            'gallery'       => [ 'gallery', [ 'nav' => '', 'ratio' => '16/9', 'loop' => 'false' ], '[cooked-gallery ratio="16/9" loop="false" id="41"]' ],
            'unsafe option' => [ 'gallery', [ 'ratio' => '1/1"][x]' ], '[cooked-gallery ratio="1/1x" id="41"]' ],
        ];
    }

    public function test_a_part_block_with_nothing_to_show_leaves_no_element() {
        $this->seed_recipe();
        $GLOBALS['_cooked_test_do_shortcode'] = function () {
            return '';
        };

        $this->assertSame( '', Blocks::render_recipe_notes( [ 'id' => 41 ] ) );
        $this->assertSame( '', Blocks::render_recipe_notes( [] ) );
        // The shortcode would show every detail.
        $this->assertSame( '', Blocks::render_recipe_details( [ 'id' => 41, 'details' => [] ] ) );
    }

    public function test_the_timer_block_shows_its_label_or_its_length() {
        $GLOBALS['shortcode_tags'] = [ 'cooked-timer' => [ new Cooked_Shortcodes(), 'cooked_timer' ] ];

        $this->assertSame( '', Blocks::render_timer( [ 'label' => 'Boil' ] ) );

        $timer = Blocks::render_timer( [ 'label' => 'Boil <b>[x]</b>', 'minutes' => 1, 'seconds' => 30 ] );
        $this->assertStringContainsString( 'data-seconds="90"', $timer );
        $this->assertStringContainsString( 'Boil &lt;b&gt;&#91;x&#93;', $timer );
        $this->assertStringNotContainsString( '[x]', $timer );

        $this->assertStringContainsString( 'Timer: 05:00<', Blocks::render_timer( [ 'minutes' => 5 ] ) );
        $this->assertStringContainsString( 'Timer: 26:30:00<', Blocks::render_timer( [ 'hours' => 26, 'minutes' => 30 ] ) );
    }

    /**
     * @dataProvider shortcode_blocks
     */
    public function test_a_block_passes_its_options_to_its_shortcode( $block, $attributes, $tag, $expected ) {
        $received                  = null;
        $GLOBALS['shortcode_tags'] = [
            $tag => function ( $atts ) use ( &$received ) {
                $received = $atts;

                return 'OUTPUT';
            },
        ];
        $defaults                  = [];
        foreach ( ( require COOKED_DIR . 'assets/blocks/blocks-manifest.php' )[ $block ]['attributes'] as $name => $attribute ) {
            if ( isset( $attribute['default'] ) ) {
                $defaults[ $name ] = $attribute['default'];
            }
        }

        $html = Blocks::{'render_' . str_replace( '-', '_', $block )}( $attributes + $defaults );

        $this->assertSame( '<div class="wp-block">OUTPUT</div>', $html );
        ksort( $received );
        ksort( $expected );
        $this->assertSame( $expected, $received );
    }

    public static function shortcode_blocks() {
        $search = [ 'hide_browse' => 'false', 'hide_sorting' => 'false', 'inline_browse' => 'false', 'compact' => 'false' ];
        $browse = [ 'category' => 0, 'show' => 0, 'columns' => 3, 'search' => 'true', 'pagination' => 'true' ] + $search;

        return [
            'jump'            => [ 'recipe-buttons', [ 'showPrint' => false ], 'cooked-jump-to-recipe', [ 'text' => '' ] ],
            'print'           => [ 'recipe-buttons', [ 'id' => 41, 'showJump' => false, 'printText' => 'Say "print" [x]' ], 'cooked-print-recipe', [ 'id' => 41, 'text' => 'Say "print" [x]' ] ],
            'card'            => [ 'recipe-card', [ 'id' => 41, 'style' => 'modern', 'showExcerpt' => false ], 'cooked-recipe-card', [ 'id' => 41, 'style' => 'modern', 'width' => '', 'hide_excerpt' => 'true' ] ],
            'newest'          => [ 'recipe-list', [], 'cooked-recipe-list', [ 'recipes' => '', 'orderby' => 'date', 'show' => 5, 'width' => '' ] ],
            'chosen'          => [ 'recipe-list', [ 'recipes' => [ 42, 41 ], 'showAuthor' => false ], 'cooked-recipe-list', [ 'recipes' => '42,41', 'orderby' => 'date', 'show' => 5, 'width' => '', 'hide_author' => 'true' ] ],
            'chosen as text'  => [ 'recipe-list', [ 'recipes' => '42,41' ], 'cooked-recipe-list', [ 'recipes' => '42,41', 'orderby' => 'date', 'show' => 5, 'width' => '' ] ],
            'browse'          => [ 'browse', [], 'cooked-browse', $browse ],
            'browse in order' => [ 'browse', [ 'category' => 7, 'sort' => 'title_asc', 'showExcerpt' => false ], 'cooked-browse', [ 'category' => 7, 'orderby' => 'title', 'order' => 'asc', 'hide_sorting' => 'true', 'hide_excerpt' => 'true' ] + $browse ],
            'search'          => [ 'search', [ 'inlineFilters' => true ], 'cooked-search', [ 'inline_browse' => 'true' ] + $search ],
            'hidden filters'  => [ 'search', [ 'inlineFilters' => true, 'showFilters' => false ], 'cooked-search', [ 'hide_browse' => 'true' ] + $search ],
            'categories'      => [ 'categories', [ 'style' => 'list', 'childOf' => 7, 'showEmpty' => true ], 'cooked-categories', [ 'style' => 'list', 'child_of' => 7, 'hide_empty' => 'false' ] ],
            'related'         => [ 'related-recipes', [ 'id' => 41 ], 'cooked-related-recipes', [ 'id' => 41, 'include_ids' => '', 'limit' => 4, 'columns' => 2 ] ],
            'related options' => [ 'related-recipes', [ 'id' => 41, 'title' => '', 'include' => [ 42 ], 'match' => [ 'categories', 'tags', 'diets' ] ], 'cooked-related-recipes', [ 'id' => 41, 'title' => '', 'include_ids' => '42', 'limit' => 4, 'columns' => 2, 'match_cuisines' => 'false', 'match_cooking_methods' => 'false' ] ],
            'related as text' => [ 'related-recipes', [ 'id' => 41, 'include' => '42,43', 'match' => 'categories,tags,diets' ], 'cooked-related-recipes', [ 'id' => 41, 'include_ids' => '42,43', 'limit' => 4, 'columns' => 2, 'match_cuisines' => 'false', 'match_cooking_methods' => 'false' ] ],
        ];
    }

    public function test_a_shortcode_in_the_output_of_a_block_stays_text() {
        $output                    = '<b title="[x]">[x]</b><script>a[0]</script>';
        $GLOBALS['shortcode_tags'] = [
            'cooked-recipe-card' => function () use ( &$output ) {
                return $output;
            },
        ];

        $this->assertSame( '<div class="wp-block"><b title="&#91;x]">&#91;x]</b><script>a[0]</script></div>', Blocks::render_recipe_card( [ 'id' => 41 ] ) );

        $output = '';
        $this->assertSame( '', Blocks::render_recipe_card( [ 'id' => 41 ] ) );
    }

    public function test_related_recipes_need_a_recipe() {
        $previous                  = $GLOBALS['post'] ?? null;
        $GLOBALS['post']           = (object) [ 'ID' => 5, 'post_type' => 'page' ];
        $GLOBALS['shortcode_tags'] = [
            'cooked-related-recipes' => function () {
                return 'RELATED';
            },
        ];

        $on_page         = Blocks::render_related_recipes( [] );
        $GLOBALS['post'] = (object) [ 'ID' => 41, 'post_type' => 'cp_recipe' ];
        $on_recipe       = Blocks::render_related_recipes( [] );
        $GLOBALS['post'] = $previous;

        $this->assertSame( '', $on_page );
        $this->assertSame( '<div class="wp-block">RELATED</div>', $on_recipe );
    }

    private function seed_recipe() {
        $post = new WP_Post();
        foreach ( [ 'ID' => 41, 'post_type' => 'cp_recipe', 'post_status' => 'publish' ] as $field => $value ) {
            $post->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][41] = $post;
    }

    public function test_adds_its_category_after_the_existing_ones() {
        $categories = Blocks::add_category( [ [ 'slug' => 'text', 'title' => 'Text' ] ] );

        $this->assertSame( [ 'text', 'cooked' ], array_column( $categories, 'slug' ) );
    }

    /** Fails when a block's source changed and "bun run build" was not run. */
    public function test_the_compiled_blocks_match_their_source() {
        $manifest = require COOKED_DIR . 'assets/blocks/blocks-manifest.php';
        $sources  = [];
        foreach ( glob( COOKED_DIR . 'blocks-src/*/block.json' ) as $file ) {
            $sources[ basename( dirname( $file ) ) ] = json_decode( file_get_contents( $file ), true );
        }

        $this->assertNotEmpty( $sources );
        $this->assertEquals( $sources, $manifest );
    }

    public function test_every_block_follows_the_conventions() {
        foreach ( require COOKED_DIR . 'assets/blocks/blocks-manifest.php' as $folder => $block ) {
            $this->assertSame( 'cooked/' . $folder, $block['name'] );
            $this->assertSame( 3, $block['apiVersion'], $folder );
            $this->assertSame( Blocks::CATEGORY, $block['category'], $folder );
            $this->assertSame( 'cooked', $block['textdomain'], $folder );
            // Every block has to use the one script, because the blocks of a recipe share its unsaved changes.
            $this->assertSame( [ 'cooked-blocks', 'cooked-blocks-editor' ], [ $block['editorScript'], $block['editorStyle'] ], $folder );
        }
    }
}
