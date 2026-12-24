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

    public function test_unsaved_changes_are_never_written_to_the_post() {
        foreach ( require COOKED_DIR . 'assets/blocks/blocks-manifest.php' as $folder => $block ) {
            if ( isset( $block['attributes']['id'] ) ) {
                $this->assertSame( 'local', $block['attributes']['edits']['role'], $folder );
            }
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
            'ingredients'   => [ 'ingredients', [ 'checkboxes' => true, 'showHeading' => false ], '[cooked-ingredients checkboxes="true" show_header="false" id="41"]' ],
            'directions'    => [ 'directions', [ 'numbers' => false, 'showHeading' => true ], '[cooked-directions numbers="false" show_header="true" id="41"]' ],
            'details'       => [ 'details', [ 'details' => [ 'servings', 'prep_time' ] ], '[cooked-info include="servings,prep_time" id="41"]' ],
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
