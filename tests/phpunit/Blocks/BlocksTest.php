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
        unset( $GLOBALS['wp'], $GLOBALS['wp_embed'], $GLOBALS['_cooked_test_is_preview'] );
        parent::tearDown();
    }

    public function test_registers_the_compiled_blocks_with_the_bundled_translations() {
        Blocks::register();

        $path = COOKED_DIR . 'assets/blocks';
        $this->assertSame( [ $path, $path . '/blocks-manifest.php' ], $GLOBALS['_cooked_test_block_collection'] );
        $this->assertSame( [ 'cooked', COOKED_DIR . 'languages' ], $GLOBALS['_cooked_test_script_translations']['cooked-recipe-editor-script'] );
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
        $this->assertSame( [ 'cooked-recipe-editor-script', 'before' ], [ $script['handle'], $script['position'] ] );
        $this->assertSame( 'enabled', $data['darkMode'] );
        $this->assertContains( 'classic', array_column( $data['templates'], 'value' ) );
        $this->assertContains( [ 'value' => 'cup', 'label' => 'cups' ], $data['measurements'] );
        $this->assertSame( [ '1', '2', '3' ], array_column( $data['difficultyLevels'], 'value' ) );
    }

    public function test_unsaved_changes_are_never_written_to_the_post() {
        $manifest = require COOKED_DIR . 'assets/blocks/blocks-manifest.php';

        $this->assertSame( 'local', $manifest['recipe']['attributes']['edits']['role'] );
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
        }
    }
}
