<?php
/**
 * Tests for the Cooked\Measurement\UnitConverter class.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Measurement\UnitConverter;
use PHPUnit\Framework\TestCase;

class UnitConverterTest extends TestCase {

    /** @dataProvider data_volume_conversions */
    public function test_volume_conversions( $amount, $from, $to, $expected, $tolerance ) {
        $result = UnitConverter::convert( $amount, $from, $to );
        $this->assertNotNull( $result );
        $this->assertSame( $to, $result['unit'] );
        $this->assertEqualsWithDelta( $expected, $result['amount'], $tolerance );
    }

    public static function data_volume_conversions() {
        return [
            'cup to ml'   => [ 1, 'cup', 'ml', 236.5882, 0.0001 ],
            'tsp to ml'   => [ 1, 'tsp', 'ml', 4.92892, 0.00001 ],
            'tbsp to ml'  => [ 1, 'tbsp', 'ml', 14.78676, 0.00001 ],
            'tbsp to tsp' => [ 1, 'tbsp', 'tsp', 3, 0.001 ],
            'floz to ml'  => [ 1, 'floz', 'ml', 29.57353, 0.00001 ],
            'gal to l'    => [ 1, 'gal', 'l', 3.78541, 0.00001 ],
            'pt to ml'    => [ 1, 'pt', 'ml', 473.17648, 0.0001 ],
            'qt to ml'    => [ 1, 'qt', 'ml', 946.35295, 0.0001 ],
            'dl to floz'  => [ 1, 'dl', 'floz', 3.3814, 0.0001 ],
            'l to cup'    => [ 1, 'l', 'cup', 4.22675, 0.0001 ],
        ];
    }

    /** @dataProvider data_weight_conversions */
    public function test_weight_conversions( $amount, $from, $to, $expected, $tolerance ) {
        $result = UnitConverter::convert( $amount, $from, $to );
        $this->assertNotNull( $result );
        $this->assertSame( $to, $result['unit'] );
        $this->assertEqualsWithDelta( $expected, $result['amount'], $tolerance );
    }

    public static function data_weight_conversions() {
        return [
            'oz to g'  => [ 1, 'oz', 'g', 28.34952, 0.0001 ],
            'g to oz'  => [ 1, 'g', 'oz', 0.035274, 0.000001 ],
            'lb to g'  => [ 1, 'lb', 'g', 453.59237, 0.0001 ],
            'kg to lb' => [ 1, 'kg', 'lb', 2.20462, 0.0001 ],
            'mg to g'  => [ 1, 'mg', 'g', 0.001, 0.0001 ],
            'g to kg'  => [ 1000, 'g', 'kg', 1, 0.0001 ],
            'oz to lb' => [ 16, 'oz', 'lb', 1, 0.001 ],
            'kg to g'  => [ 1, 'kg', 'g', 1000, 0.001 ],
            'lb to oz' => [ 1, 'lb', 'oz', 16, 0.001 ],
        ];
    }

    public function test_get_target_unit() {
        $this->assertSame( 'ml', UnitConverter::get_target_unit( 'cup' ) );
        $this->assertNull( UnitConverter::get_target_unit( 'tsp' ) );
        $this->assertNull( UnitConverter::get_target_unit( 'tbsp' ) );
        $this->assertSame( 'ml', UnitConverter::get_target_unit( 'floz' ) );
        $this->assertSame( 'l', UnitConverter::get_target_unit( 'gal' ) );
        $this->assertSame( 'ml', UnitConverter::get_target_unit( 'pt' ) );
        $this->assertSame( 'ml', UnitConverter::get_target_unit( 'qt' ) );
        $this->assertSame( 'floz', UnitConverter::get_target_unit( 'dl' ) );
        $this->assertSame( 'floz', UnitConverter::get_target_unit( 'ml' ) );
        $this->assertSame( 'cup', UnitConverter::get_target_unit( 'l' ) );
        $this->assertSame( 'g', UnitConverter::get_target_unit( 'oz' ) );
        $this->assertSame( 'g', UnitConverter::get_target_unit( 'lb' ) );
        $this->assertSame( 'oz', UnitConverter::get_target_unit( 'g' ) );
        $this->assertSame( 'lb', UnitConverter::get_target_unit( 'kg' ) );
        $this->assertSame( 'g', UnitConverter::get_target_unit( 'mg' ) );
    }

    public function test_neutral_units_return_null() {
        $neutral_units = [ 'stick', 'dash', 'drop', 'pinch', 'drizzle', 'clove', 'bunch', 'jar', 'can' ];
        foreach ( $neutral_units as $unit ) {
            $this->assertNull( UnitConverter::convert( 1, $unit, 'ml' ) );
            $this->assertNull( UnitConverter::get_target_unit( $unit ) );
        }
    }

    public function test_unknown_unit_returns_null() {
        $this->assertNull( UnitConverter::convert( 1, 'nonexistent', 'ml' ) );
        $this->assertNull( UnitConverter::get_target_unit( 'nonexistent' ) );
    }

    public function test_unknown_target_returns_null() {
        $this->assertNull( UnitConverter::convert( 1, 'cup', 'nonexistent' ) );
    }

    public function test_cross_type_conversion_returns_null() {
        // Density conversion lives in convert_for_ingredient(), not convert().
        $this->assertNull( UnitConverter::convert( 1, 'cup', 'g' ) );
        $this->assertNull( UnitConverter::convert( 1, 'oz', 'ml' ) );
        $this->assertNull( UnitConverter::convert( 1, 'cup', 'oz' ) );
        $this->assertNull( UnitConverter::convert( 1, 'g', 'tsp' ) );
    }

    public function test_convert_zero_amount() {
        $result = UnitConverter::convert( 0, 'cup', 'ml' );
        $this->assertNotNull( $result );
        $this->assertSame( 'ml', $result['unit'] );
        $this->assertEquals( 0, $result['amount'] );
    }

    public function test_convert_fractional_amount() {
        $result = UnitConverter::convert( 0.5, 'cup', 'ml' );
        $this->assertNotNull( $result );
        $this->assertSame( 'ml', $result['unit'] );
        $this->assertEqualsWithDelta( 118.2941, $result['amount'], 0.0001 );
    }

    public function test_convert_large_amount() {
        $result = UnitConverter::convert( 10, 'oz', 'g' );
        $this->assertNotNull( $result );
        $this->assertSame( 'g', $result['unit'] );
        $this->assertEqualsWithDelta( 283.4952, $result['amount'], 0.0001 );
    }

    /** @dataProvider data_resolve_target_unit */
    public function test_resolve_target_unit( $from, $amount, $name, $system, $expected ) {
        $this->assertSame(
            $expected,
            UnitConverter::resolve_target_unit( $from, $amount, $name, $system )
        );
    }

    public static function data_resolve_target_unit() {
        return [
            'tsp stays'              => [ 'tsp', 0.5, 'salt', 'metric', null ],
            'tbsp stays'             => [ 'tbsp', 2, 'olive oil', 'metric', null ],
            'cup without a name'     => [ 'cup', 1, null, 'metric', 'ml' ],
            'large cups step up'     => [ 'cup', 8, null, 'metric', 'l' ],
            'one pound stays grams'  => [ 'lb', 1, null, 'metric', 'g' ],
            'four pounds step up'    => [ 'lb', 4, null, 'metric', 'kg' ],
            'five ml is a teaspoon'  => [ 'ml', 5, null, 'imperial', 'tsp' ],
            'fifteen ml is a tablespoon' => [ 'ml', 15, null, 'imperial', 'tbsp' ],
            'thirty ml is tablespoons' => [ 'ml', 30, null, 'imperial', 'tbsp' ],
            'sixty ml is fluid ounces' => [ 'ml', 60, null, 'imperial', 'floz' ],
            'two hundred forty ml is a cup' => [ 'ml', 240, null, 'imperial', 'cup' ],
            'plain grams are ounces' => [ 'g', 100, null, 'imperial', 'oz' ],
            'just under a litre rounds up to litres' => [ 'cup', 4.22, null, 'metric', 'l' ],
            'just under a kilogram of flour rounds up to kilograms' => [ 'cup', 7.99, 'all-purpose flour', 'metric', 'kg' ],
            'just under eight fluid ounces rounds up to a cup' => [ 'ml', 230, null, 'imperial', 'cup' ],
            'just under a tablespoon rounds up to tablespoons' => [ 'ml', 14.5, null, 'imperial', 'tbsp' ],
            'unknown unit'           => [ 'nonexistent', 1, null, 'metric', null ],
        ];
    }

    /** @dataProvider data_round_converted_amount */
    public function test_round_converted_amount( $amount, $unit, $expected ) {
        $this->assertEqualsWithDelta(
            $expected,
            UnitConverter::round_converted_amount( $amount, $unit ),
            0.0001
        );
    }

    public static function data_round_converted_amount() {
        return [
            'under ten ml'           => [ 9.9, 'ml', 10 ],
            'twelve ml'              => [ 12, 'ml', 10 ],
            'thirteen ml'            => [ 13, 'ml', 15 ],
            'one cup in ml'          => [ 236.588, 'ml', 235 ],
            'eight cups in litres'   => [ 1.89271, 'l', 1.9 ],
            'four ounces in grams'   => [ 113.398, 'g', 115 ],
            'four pounds in kilograms' => [ 1.81437, 'kg', 1.8 ],
            'cup fraction stays'     => [ 1.25, 'cup', 1.25 ],
            'seven ounces'           => [ 7.05, 'oz', 7 ],
            'three and a half ounces' => [ 3.527, 'oz', 3.5 ],
            'eighth teaspoon'        => [ 0.101, 'tsp', 0.125 ],
        ];
    }

    public function test_step_up_compares_the_unrounded_amount_when_rounding_is_off() {
        $this->assertSame( 'ml', UnitConverter::resolve_target_unit( 'cup', 4.22, null, 'metric', [ 'round_converted' => false ] ) );
    }

    public function test_just_under_a_kilogram_converts_to_one_kilogram() {
        $result = UnitConverter::convert_for_ingredient( 7.99, 'cup', 'all-purpose flour', 'metric' );

        $this->assertSame( 'kg', $result['unit'] );
        $this->assertEqualsWithDelta( 1.0, $result['amount'], 0.0001 );
    }

    public function test_half_a_millilitre_is_an_eighth_teaspoon() {
        $result = UnitConverter::convert_for_ingredient( 0.5, 'ml', null, 'imperial' );

        $this->assertSame( 'tsp', $result['unit'] );
        $this->assertEqualsWithDelta( 0.125, $result['amount'], 0.0001 );
    }

    public function test_an_amount_that_rounds_to_zero_stays_as_written() {
        $this->assertNull( UnitConverter::convert_for_ingredient( 0.25, 'ml', null, 'imperial' ) );
        $this->assertNull( UnitConverter::convert_for_ingredient( 5, 'g', null, 'imperial' ) );
    }

    public function test_milligrams_stay_as_written() {
        foreach ( [ 100, 500, 1500 ] as $amount ) {
            $this->assertNull( UnitConverter::convert_for_ingredient( $amount, 'mg', null, 'imperial' ) );
            $this->assertNull( UnitConverter::convert_for_ingredient( $amount, 'mg', null, 'metric' ) );
        }
    }

    public function test_pre_2_0_class_name_still_works() {
        $this->assertTrue( class_exists( 'Cooked_Unit_Converter' ) );
        $this->assertSame( UnitConverter::class, get_class( new \Cooked_Unit_Converter() ) );
        $this->assertSame( 'ml', \Cooked_Unit_Converter::get_target_unit( 'cup' ) );
    }
}
