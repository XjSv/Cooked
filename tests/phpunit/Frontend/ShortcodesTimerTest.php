<?php

use PHPUnit\Framework\TestCase;


class ShortcodesTimerTest extends TestCase {

    protected $shortcodes;

    protected function setUp(): void {
        parent::setUp();
        $this->shortcodes = new Cooked_Shortcodes();
        $GLOBALS['cooked_timer_identifier'] = 0;
    }

    protected function tearDown(): void {
        unset( $GLOBALS['cooked_timer_identifier'], $GLOBALS['recipe_settings'] );
        parent::tearDown();
    }

    public function test_numeric_minutes_sets_seconds() {
        $output = $this->timer_without_warning( [ 'minutes' => '5' ], '5 Minutes' );
        $this->assertStringContainsString( 'data-seconds="300"', $output );
        $this->assertStringContainsString( '5 Minutes', $output );
    }

    public function test_fractional_minutes_are_preserved() {
        $output = $this->timer_without_warning( [ 'minutes' => '5.5' ], '5.5 Minutes' );
        $this->assertStringContainsString( 'data-seconds="330"', $output );
    }

    public function test_length_is_used_when_minutes_empty() {
        $output = $this->timer_without_warning( [ 'length' => '2' ], '2 Minutes' );
        $this->assertStringContainsString( 'data-seconds="120"', $output );
    }

    public function test_curly_quoted_minutes_does_not_warn() {
        $output = $this->timer_without_warning( [ 'minutes' => '”5″' ], '5 Minutes' );
        $this->assertStringContainsString( 'data-seconds="0"', $output );
        $this->assertStringContainsString( '5 Minutes', $output );
    }

    public function test_non_numeric_hours_and_seconds_do_not_warn() {
        $output = $this->timer_without_warning(
            [
                'seconds' => 'ten',
                'hours'   => '“1”',
            ],
            'Wait'
        );
        $this->assertStringContainsString( 'data-seconds="0"', $output );
    }

    public function test_inner_content_quote_cannot_break_out_of_data_desc() {
        $payload = '" onmouseover=alert("WFPROOFa1b2c3d4")//';
        $output = $this->timer_without_warning( [], $payload );

        $this->assertStringContainsString( 'data-desc="&quot; onmouseover=alert(&quot;WFPROOFa1b2c3d4&quot;)//"', $output );
        $this->assertStringNotContainsString( 'data-desc="' . $payload . '"', $output );
    }

    public function test_timer_link_is_keyboard_accessible() {
        $output = $this->timer_without_warning( [ 'minutes' => '5' ], '5 Minutes' );

        $this->assertStringContainsString( 'role="button"', $output );
        $this->assertStringContainsString( 'tabindex="0"', $output );
    }

    public function test_the_same_timer_in_two_recipes_has_its_own_id() {
        $ids = [];
        foreach ( [ 41, 42 ] as $recipe_id ) {
            $GLOBALS['recipe_settings']         = [ 'id' => $recipe_id ];
            $GLOBALS['cooked_timer_identifier'] = 0;

            preg_match( '/data-timer-id="([^"]+)"/', $this->timer_without_warning( [ 'minutes' => '5' ], '5 Minutes' ), $match );
            $ids[] = $match[1];
        }

        $this->assertNotSame( $ids[0], $ids[1] );
    }

    /**
     * @param array<string, mixed> $atts
     */
    private function timer_without_warning( $atts, $content ) {
        $warnings = [];
        set_error_handler(
            function ( $errno, $errstr ) use ( &$warnings ) {
                $warnings[] = $errstr;
                return true;
            }
        );

        try {
            $output = $this->shortcodes->cooked_timer( $atts, $content );
        } finally {
            restore_error_handler();
        }

        $this->assertSame( [], $warnings, implode( '; ', $warnings ) );

        return $output;
    }
}
