<?php
/**
 * Tests for Cooked_Functions class.
 *
 * @package Cooked
 * @subpackage Tests
 */

use PHPUnit\Framework\TestCase;

class FunctionsTest extends TestCase {

    /**
     * Test drop_nonce_lists removes only nonces sent as a list.
     */
    public function test_drop_nonce_lists_keeps_single_nonces_and_other_fields() {
        $request  = $_REQUEST;
        $_REQUEST = [ 'nonce' => [ 'x' ], '_ajax_nonce' => [], '_wpnonce' => 'abc', 'items' => [ 'x' ] ];
        Cooked_Functions::drop_nonce_lists();
        $result   = $_REQUEST;
        $_REQUEST = $request;

        $this->assertSame( [ '_wpnonce' => 'abc', 'items' => [ 'x' ] ], $result );
    }

    /**
     * Test hex2rgb converts pure red.
     */
    public function test_hex2rgb_red() {
        $this->assertSame( '255,0,0', Cooked_Functions::hex2rgb( '#ff0000' ) );
    }

    /**
     * Test accessible_color darkens the default main colour until white text passes AA.
     */
    public function test_accessible_color_darkens_default_main_color() {
        $this->assertSame( '#128666', Cooked_Functions::accessible_color( '#16a780' ) );
    }

    /**
     * Test accessible_color keeps colours that already pass, and malformed values.
     */
    public function test_accessible_color_keeps_passing_and_malformed_colors() {
        $this->assertSame( '#1e3a8a', Cooked_Functions::accessible_color( '#1E3A8A' ) );
        $this->assertSame( '#000000', Cooked_Functions::accessible_color( '#000000' ) );
        $this->assertSame( 'red', Cooked_Functions::accessible_color( 'red' ) );
    }

    /**
     * Test accessible_color can reach black for white, the lightest input.
     */
    public function test_accessible_color_white_reaches_contrast() {
        $this->assertNotSame( '#ffffff', Cooked_Functions::accessible_color( '#ffffff' ) );
        $this->assertSame( '#000000', Cooked_Functions::accessible_color( '#ffffff', 21 ) );
    }

    /**
     * Test three-digit colours work like their six-digit form.
     */
    public function test_short_hex_colors_are_expanded() {
        $this->assertSame( '0,170,119', Cooked_Functions::hex2rgb( '#0a7' ) );
        $this->assertSame( Cooked_Functions::accessible_color( '#00aa77' ), Cooked_Functions::accessible_color( '#0a7' ) );
        $this->assertSame( Cooked_Functions::accessible_color( '#77cc44' ), Cooked_Functions::accessible_color( '#7C4' ) );
        $this->assertNotSame( '#ffffff', Cooked_Functions::accessible_color( '#fff' ) );
        $this->assertSame( '#000000', Cooked_Functions::accessible_color( '#000' ) );
        $this->assertSame( '#ab', Cooked_Functions::accessible_color( '#ab' ) );
    }

    /**
     * Test hex2rgb converts pure green.
     */
    public function test_hex2rgb_green() {
        $this->assertSame( '0,255,0', Cooked_Functions::hex2rgb( '#00ff00' ) );
    }

    /**
     * Test hex2rgb converts pure blue.
     */
    public function test_hex2rgb_blue() {
        $this->assertSame( '0,0,255', Cooked_Functions::hex2rgb( '#0000ff' ) );
    }

    /**
     * Test hex2rgb falls back to black for malformed colours instead of warning.
     */
    public function test_hex2rgb_malformed_falls_back_to_black() {
        $this->assertSame( '0,0,0', Cooked_Functions::hex2rgb( 'not-a-colour' ) );
        $this->assertSame( '0,0,0', Cooked_Functions::hex2rgb( '#ff' ) );
    }

    /**
     * Test hex2rgb converts black.
     */
    public function test_hex2rgb_black() {
        $this->assertSame( '0,0,0', Cooked_Functions::hex2rgb( '#000000' ) );
    }

    /**
     * Test hex2rgb converts white.
     */
    public function test_hex2rgb_white() {
        $this->assertSame( '255,255,255', Cooked_Functions::hex2rgb( '#ffffff' ) );
    }

    /**
     * Test hex2rgb converts mixed color.
     */
    public function test_hex2rgb_mixed() {
        $this->assertSame( '22,167,128', Cooked_Functions::hex2rgb( '#16a780' ) );
    }

    /**
     * Test array_splice_assoc splices by numeric offset.
     */
    public function test_array_splice_assoc_numeric_offset() {
        $input = [ 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4 ];
        Cooked_Functions::array_splice_assoc( $input, 1, 1 );

        $this->assertSame( [ 'a' => 1, 'c' => 3, 'd' => 4 ], $input );
    }

    /**
     * Test array_splice_assoc splices by string key (offset is position after the key).
     */
    public function test_array_splice_assoc_string_key() {
        $input = [ 'first' => 1, 'second' => 2, 'third' => 3 ];
        Cooked_Functions::array_splice_assoc( $input, 'first', 1 );

        $this->assertSame( [ 'first' => 1, 'third' => 3 ], $input );
    }

    /**
     * Test array_splice_assoc replaces with new elements.
     */
    public function test_array_splice_assoc_with_replacement() {
        $input = [ 'a' => 1, 'b' => 2, 'c' => 3 ];
        Cooked_Functions::array_splice_assoc( $input, 1, 1, [ 'x' => 99 ] );

        $this->assertSame( [ 'a' => 1, 'x' => 99, 'c' => 3 ], $input );
    }

    /**
     * Test array_splice_assoc handles empty replacement.
     */
    public function test_array_splice_assoc_empty_replacement() {
        $input = [ 'a' => 1, 'b' => 2, 'c' => 3 ];
        Cooked_Functions::array_splice_assoc( $input, 0, 1, [] );

        $this->assertSame( [ 'b' => 2, 'c' => 3 ], $input );
    }

    /**
     * Test array_splice_assoc does nothing on non-array input.
     */
    public function test_array_splice_assoc_non_array() {
        $input = 'not an array';
        Cooked_Functions::array_splice_assoc( $input, 0, 1 );

        $this->assertSame( 'not an array', $input );
    }

    /**
     * Test sanitize_text_field strips tags and slashes.
     */
    public function test_sanitize_text_field_strips_tags() {
        $result = Cooked_Functions::sanitize_text_field( '<script>alert(1)</script>' );

        $this->assertStringNotContainsString( '<script>', $result );
    }

    /** @dataProvider widths */
    public function test_css_width_allows_only_pixels_and_percent( $width, $expected ) {
        $this->assertSame( $expected, Cooked_Functions::css_width( $width ) );
    }

    public static function widths() {
        return [
            [ false, '100%' ],
            [ '300', '300px' ],
            [ 300, '300px' ],
            [ '300px', '300px' ],
            [ '33.5 %', '33.5%' ],
            [ '20em', '100%' ],
            [ '100%;position:fixed;z-index:9999;background:red', '100%' ],
            [ '100%;position:fixed;inset:0;background:red;/*x*/px', '100%' ],
        ];
    }
}
