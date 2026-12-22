<?php
/**
 * Tests for the layout editor: its blocks, and the shortcodes on the Layout tab.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Admin\LayoutEditor;

class LayoutEditorTest extends FilterTestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_shortcodes'] );
        parent::tearDown();
    }

    private function render( $content ) {
        return $this->capture_output(
            function () use ( $content ) {
                LayoutEditor::render( $content, 'layout_id', 'layout_name' );
            }
        );
    }

    private function rendered_blocks( $html ) {
        $this->assertSame( 1, preg_match( '/data-blocks="([^"]*)"/', $html, $match ) );
        return json_decode( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ), true );
    }

    public function test_a_recipe_gets_its_own_shortcodes_once_it_is_saved() {
        $this->assertSame( [ 'template', 'directions' ], array_keys( LayoutEditor::shortcodes() ) );

        $groups = LayoutEditor::shortcodes( 128 );
        $this->assertSame( [ 'template', 'recipe', 'directions' ], array_keys( $groups ) );
        $this->assertSame( '[cooked-recipe id="128"]', $groups['recipe']['items']['cooked-recipe']['code'] );
        $this->assertSame( 'modern, classic', $groups['recipe']['items']['cooked-recipe']['options']['layout'][1] );
    }

    public function test_pro_shortcodes_are_blocks_when_they_exist() {
        $this->assertArrayNotHasKey( 'cooked-sharing', LayoutEditor::shortcodes()['template']['items'] );

        $GLOBALS['_cooked_test_shortcodes'] = [
            'cooked-sharing'       => true,
            'cooked-next-previous' => true,
        ];
        $blocks                             = LayoutEditor::shortcodes()['template']['items'];
        $this->assertArrayHasKey( 'cooked-sharing', $blocks );
        $this->assertArrayHasKey( 'cooked-next-previous', $blocks );
        $this->assertSame( [ 'true', 'false' ], array_keys( $blocks['cooked-next-previous']['options']['show_image'][1] ) );
    }

    public function test_every_shortcode_of_the_built_in_templates_is_a_block() {
        preg_match_all( '/\[([\w-]+)/', Cooked_Recipes::default_content() . Cooked_Recipes::modern_content(), $tags );
        $this->assertNotEmpty( $tags[1] );
        $this->assertSame( [], array_diff( $tags[1], array_keys( LayoutEditor::shortcodes()['template']['items'] ) ) );
    }

    public function test_added_blocks_reach_the_editor_unchanged() {
        $item = [
            'title' => 'A "B" &amp; <b>c</b> \'d\'',
            'desc'  => 'Ünïcode',
            'code'  => '[e2e title="&quot;x&quot;"]',
        ];
        add_filter(
            'cooked_recipe_editor_shortcodes',
            function ( $groups ) use ( $item ) {
                $groups['template']['items']['e2e'] = $item;
                return $groups;
            }
        );

        $this->assertSame( $item, $this->rendered_blocks( $this->render( '' ) )['e2e'] );
    }

    public function test_a_filter_that_removes_the_blocks_breaks_nothing() {
        add_filter(
            'cooked_recipe_editor_shortcodes',
            function () {
                return [];
            }
        );
        $this->assertSame( [], $this->rendered_blocks( $this->render( '[cooked-image]' ) ) );
    }

    public function test_the_text_field_has_the_layout() {
        $this->assertStringContainsString( '<textarea id="layout_id">[cooked-image]</textarea>', $this->render( '[cooked-image]' ) );
    }
}
