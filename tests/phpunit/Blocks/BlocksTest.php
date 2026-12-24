<?php

use Cooked\Blocks\Blocks;

require_once dirname( __DIR__ ) . '/framework/blocks-api.php';

class BlocksTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_block_collection']    = null;
        $GLOBALS['_cooked_test_script_translations'] = [];
    }

    public function test_registers_the_compiled_blocks_with_the_bundled_translations() {
        Blocks::register();

        $path = COOKED_DIR . 'assets/blocks';
        $this->assertSame( [ $path, $path . '/blocks-manifest.php' ], $GLOBALS['_cooked_test_block_collection'] );
        $this->assertSame( [ 'cooked', COOKED_DIR . 'languages' ], $GLOBALS['_cooked_test_script_translations']['cooked-recipe-editor-script'] );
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
