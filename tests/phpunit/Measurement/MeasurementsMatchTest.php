<?php

use PHPUnit\Framework\TestCase;

class MeasurementsMatchTest extends TestCase {

    public static function units_provider(): array {
        return [
            'key'                  => [ 'cup', 'cup' ],
            'plural variation'     => [ 'cups', 'cup' ],
            'capitalised plural'   => [ 'Tablespoons', 'tbsp' ],
            'abbreviation and dot' => [ 'tbsp.', 'tbsp' ],
            'singular name'        => [ 'teaspoon', 'tsp' ],
            'upper case'           => [ 'CUP', 'cup' ],
            'surrounding spaces'   => [ '  g  ', 'g' ],
            'tablespoon letter'    => [ 'T', 'tbsp' ],
            'tablespoon and dot'   => [ 'T.', 'tbsp' ],
            'teaspoon letter'      => [ 't', 'tsp' ],
            'gallon letter'        => [ 'G', 'gal' ],
            'upper case and dot'   => [ 'TBSP.', 'tbsp' ],
            'capitalised short'    => [ 'Tsp', 'tsp' ],
            'litre letter'         => [ 'L', 'l' ],
            'millilitres'          => [ 'mL', 'ml' ],
            'upper case ML'        => [ 'ML', 'ml' ],
            'upper case kilos'     => [ 'KG', 'kg' ],
        ];
    }

    /** @dataProvider units_provider */
    public function test_match_maps_written_units_to_keys( string $unit, string $key ) {
        $this->assertSame( $key, Cooked_Measurements::match( $unit ) );
    }

    public function test_match_returns_false_for_unknown_or_empty_units() {
        $this->assertFalse( Cooked_Measurements::match( 'furlong' ) );
        $this->assertFalse( Cooked_Measurements::match( '' ) );
        $this->assertFalse( Cooked_Measurements::match( '.' ) );
    }

    public function test_import_parts_map_a_known_unit() {
        $this->assertSame(
            [ 'amount' => '1 1/2', 'measurement' => 'cup', 'name' => 'all-purpose flour' ],
            Cooked_Measurements::import_ingredient_parts( '1 1/2', 'cups', 'all-purpose flour' )
        );
    }

    public function test_import_parts_keep_an_unknown_unit_in_the_name() {
        $this->assertSame(
            [ 'amount' => '1', 'measurement' => '', 'name' => 'large egg' ],
            Cooked_Measurements::import_ingredient_parts( '1', 'large', 'egg' )
        );
    }

    public function test_import_parts_without_a_unit() {
        $this->assertSame(
            [ 'amount' => '3', 'measurement' => '', 'name' => 'ripe bananas' ],
            Cooked_Measurements::import_ingredient_parts( '3', '', ' ripe bananas ' )
        );
    }

    /**
     * @dataProvider amounts
     */
    public function test_ranges_are_recognized( $amount, $expected ) {
        $this->assertSame( $expected, Cooked_Measurements::is_range( $amount ) );
    }

    public function amounts() {
        return [
            'hyphen'                  => [ '2-3', true ],
            'spaces'                  => [ '2 - 3', true ],
            'en dash'                 => [ '2–3', true ],
            'em dash'                 => [ '2—3', true ],
            'encoded dash'            => [ '2&ndash;3', true ],
            'fractions'               => [ '1/2-1', true ],
            'fraction characters'     => [ '½–¾', true ],
            'after a word'            => [ 'about 2-3', true ],
            'one amount'              => [ '2', false ],
            'mixed number'            => [ '1 1/2', false ],
            'dash without a number'   => [ '2-', false ],
            'size in front of a word' => [ '14-ounce', false ],
            'empty'                   => [ '', false ],
            'no amount'               => [ null, false ],
            'not a text'              => [ [ '2-3' ], false ],
        ];
    }

    public function test_names_have_every_spelling_with_and_without_a_note() {
        $this->assertSame(
            [ 'tsp.', 'cuillère à café (5ml)', 'cuillère à café', 'c-à-c' ],
            Cooked_Measurements::names( [ 'variations' => [ 'tsp.' ], 'singular' => 'cuillère à café (5ml)', 'plural' => 'cuillère à café (5ml)', 'plural_abbr' => 'c-à-c' ] )
        );
        $this->assertSame( [], Cooked_Measurements::names( [] ) );
    }
}
