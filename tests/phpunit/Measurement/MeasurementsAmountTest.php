<?php

use PHPUnit\Framework\TestCase;

class MeasurementsAmountTest extends TestCase {

    private $measurements;
    private $wp_locale;

    protected function setUp(): void {
        $this->measurements = new Cooked_Measurements();
        $this->wp_locale    = $GLOBALS['wp_locale'] ?? null;
    }

    protected function tearDown(): void {
        $GLOBALS['wp_locale'] = $this->wp_locale;
    }

    private function use_locale( string $decimal_point, string $thousands_sep ): void {
        $GLOBALS['wp_locale'] = (object) [
            'number_format' => [
                'decimal_point' => $decimal_point,
                'thousands_sep' => $thousands_sep,
            ],
        ];
    }

    public static function locale_amounts_provider(): array {
        $german  = [ ',', '.' ];
        $english = [ '.', ',' ];
        $french  = [ ',', '&nbsp;' ];

        return [
            'de 0.5'          => [ $german, '0.5', 0.5 ],
            'de 1.5'          => [ $german, '1.5', 1.5 ],
            'de 1,5'          => [ $german, '1,5', 1.5 ],
            'de 0.125'        => [ $german, '0.125', 0.125 ],
            'de 1.250'        => [ $german, '1.250', 1250.0 ],
            'de 1,250'        => [ $german, '1,250', 1.25 ],
            'de 1.234,56'     => [ $german, '1.234,56', 1234.56 ],
            'de 1.234.567'    => [ $german, '1.234.567', 1234567.0 ],
            'de 1.234.567,8'  => [ $german, '1.234.567,8', 1234567.8 ],
            'de 1 1/2'        => [ $german, '1 1/2', 1.5 ],
            'en 1.5'          => [ $english, '1.5', 1.5 ],
            'en 1,5'          => [ $english, '1,5', 1.5 ],
            'en 1.250'        => [ $english, '1.250', 1.25 ],
            'en 1,250'        => [ $english, '1,250', 1250.0 ],
            'en 1,234.56'     => [ $english, '1,234.56', 1234.56 ],
            'en 2,'           => [ $english, '2,', 2.0 ],
            'fr 1,5'          => [ $french, '1,5', 1.5 ],
            'fr 1.250'        => [ $french, '1.250', 1.25 ],
            'fr 1 250'        => [ $french, '1 250', 1250.0 ],
            'fr 1 250 g'      => [ $french, '1 250 g', 1250.0 ],
            'fr 1 250,5'      => [ $french, '1 250,5', 1250.5 ],
            'fr 1 234 567'    => [ $french, '1 234 567', 1234567.0 ],
            'fr 1 250 1/2'    => [ $french, '1 250 1/2', 1250.5 ],
            'fr nbsp'         => [ $french, "1\u{00A0}250,5", 1250.5 ],
            'fr narrow nbsp'  => [ $french, "1\u{202F}250,5", 1250.5 ],
            'fr nbsp entity'  => [ $french, '1&nbsp;250,5', 1250.5 ],
            'en 1 250.5'      => [ $english, '1 250.5', 1250.5 ],
            'en 1 100/3'      => [ $english, '1 100/3', 1 + 100 / 3 ],
            'en nbsp 1 1/2'   => [ $english, "1\u{00A0}1/2", 1.5 ],
            'en entity 1 1/2' => [ $english, '1&nbsp;1/2', 1.5 ],
        ];
    }

    /** @dataProvider locale_amounts_provider */
    public function test_amounts_are_read_with_either_decimal_separator( array $separators, string $amount, float $expected ) {
        $this->use_locale( ...$separators );

        $clean = $this->measurements->cleanup_amount( $amount );

        $this->assertEqualsWithDelta( $expected, $this->measurements->calculate( $clean ), 0.000001 );
    }

    public function test_a_trailing_separator_is_not_a_decimal() {
        $this->use_locale( '.', ',' );

        $this->assertSame( '2', $this->measurements->cleanup_amount( '2,' ) );
        $this->assertSame( '2', $this->measurements->cleanup_amount( '2.' ) );
        $this->assertSame( '', $this->measurements->cleanup_amount( '.' ) );
    }

    public function test_a_space_between_thousands_is_removed_from_a_text_with_a_number() {
        $this->use_locale( ',', '&nbsp;' );

        $this->assertSame( '1250 mg', $this->measurements->locale_formatted( '1 250 mg' ) );
        $this->assertSame( '1250.5', $this->measurements->locale_formatted( "1\u{00A0}250,5" ) );
        $this->assertSame( '1250.5', $this->measurements->locale_formatted( "1\u{202F}250,5" ) );
        $this->assertSame( '1 25', $this->measurements->locale_formatted( '1 25' ) );
    }

    public static function typed_fractions_provider(): array {
        return [
            [ '3/8', '&#8540;' ],
            [ '5/8', '&#8541;' ],
            [ '2/5', '&#8534;' ],
            [ '3/5', '&#8535;' ],
            [ '4/5', '&#8536;' ],
            [ '5/6', '&#8538;' ],
            [ '1 1/2', '1 &#189;' ],
            [ '1 3/8', '1 &#8540;' ],
            [ '5/16', '5/16' ],
            [ '1/16', '1/16' ],
            [ '1/10', '1/10' ],
            [ '2 11/12', '2 11/12' ],
            [ '33/100', '&#8531;' ],
            [ '1½', '1 &#189;' ],
            [ '1 ½', '1 &#189;' ],
            [ '1&frac12;', '1 &#189;' ],
            [ '⅜', '&#8540;' ],
            [ '2 ⅘', '2 &#8536;' ],
        ];
    }

    /** @dataProvider typed_fractions_provider */
    public function test_a_typed_fraction_is_shown_as_typed( string $typed, string $expected ) {
        $amount = $this->measurements->calculate( $this->measurements->cleanup_amount( $typed ) );

        $this->assertSame( $expected, $this->measurements->format_amount( $amount, 'fraction', true ) );
    }

    public static function calculated_amounts_provider(): array {
        return [
            [ 0.375, '&#8540;' ],
            [ 0.625, '&#8541;' ],
            [ 1.4, '1 &#8534;' ],
            [ 5 / 6, '&#8538;' ],
            [ 3 / 14, '&#8533;' ],
            [ 15 / 16, '&#8542;' ],
            [ 2.95, '3' ],
            [ 0.95, '1' ],
            [ 1.999999, '2' ],
            [ 2.05, '2' ],
            [ 0, '0' ],
        ];
    }

    /** @dataProvider calculated_amounts_provider */
    public function test_a_calculated_amount_is_rounded_to_a_kitchen_fraction( $amount, string $expected ) {
        $this->assertSame( $expected, $this->measurements->format_amount( $amount ) );
    }
}
