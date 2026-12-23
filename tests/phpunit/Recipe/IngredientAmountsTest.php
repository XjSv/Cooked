<?php
/**
 * Tests for the amounts shown with ingredients and their substitutes.
 *
 * @package Cooked
 * @subpackage Tests
 */

class IngredientAmountsTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['recipe_settings'] = [ 'nutrition' => [ 'servings' => 4 ] ];
    }

    protected function tearDown(): void {
        unset( $GLOBALS['recipe_settings'] );
        parent::tearDown();
    }

    // Ingredient, servings and system asked for, then the amount, decimal and unit shown.
    public static function amounts() {
        return [
            'whole number'             => [ [ '2', 'cup', 'milk' ], [], [ '2', '2', 'cups' ] ],
            'one uses the singular'    => [ [ '1', 'cup', 'milk' ], [], [ '1', '1', 'cup' ] ],
            'fraction'                 => [ [ '1/2', 'tsp', 'salt' ], [], [ '&#189;', '0.5', 'tsp' ] ],
            'mixed fraction'           => [ [ '1 1/2', 'cup', 'milk' ], [], [ '1 &#189;', '1.5', 'cups' ] ],
            'fraction character'       => [ [ '1½', 'cup', 'milk' ], [], [ '1 &#189;', '1.5', 'cups' ] ],
            'sixteenth'                => [ [ '1/16', 'tsp', 'salt' ], [], [ '1/16', '0.0625', 'tsp' ] ],
            'decimal'                  => [ [ '0.5', 'cup', 'milk' ], [], [ '0.50', '0.5', 'cup' ] ],
            'decimal comma'            => [ [ '1,5', 'cup', 'milk' ], [], [ '1.50', '1.5', 'cups' ] ],
            'no unit'                  => [ [ '3', '', 'eggs' ], [], [ '3', '3', '' ] ],
            'unknown unit'             => [ [ '3', 'nope', 'eggs' ], [], [ '3', '3', '' ] ],
            'no amount'                => [ [ '', 'cup', 'milk' ], [], null ],
            'zero'                     => [ [ '0', 'cup', 'milk' ], [], null ],
            'words'                    => [ [ 'a pinch', '', 'salt' ], [], null ],
            'same servings'            => [ [ '2', 'cup', 'milk' ], [ 'servings' => 4 ], [ '2', '2', 'cups' ] ],
            'doubled'                  => [ [ '2', 'cup', 'milk' ], [ 'servings' => 8 ], [ '4', '4', 'cups' ] ],
            'halved to a fraction'     => [ [ '1', 'cup', 'milk' ], [ 'servings' => 2 ], [ '&#189;', '0.5', 'cup' ] ],
            'scaled decimal'           => [ [ '0.5', 'cup', 'milk' ], [ 'servings' => 6 ], [ '0.75', '0.75', 'cup' ] ],
            'scaled fraction'          => [ [ '1/4', 'cup', 'milk' ], [ 'servings' => 12 ], [ '&#190;', '0.75', 'cup' ] ],
            'scaled without an amount' => [ [ '', 'cup', 'milk' ], [ 'servings' => 8 ], null ],
            'scaled zero'              => [ [ '0', 'cup', 'milk' ], [ 'servings' => 8 ], null ],
            'to metric'                => [ [ '1', 'lb', 'beef' ], [ 'measurement_system' => 'metric' ], [ '455', '455', 'g' ] ],
            'to metric by weight'      => [ [ '1', 'cup', 'flour' ], [ 'measurement_system' => 'metric' ], [ '125', '125', 'g' ] ],
            'to imperial'              => [ [ '500', 'g', 'beef' ], [ 'measurement_system' => 'imperial' ], [ '1 &#8539;', '1.1023113109244', 'lbs' ] ],
            'scaled, then converted'   => [ [ '1', 'lb', 'beef' ], [ 'servings' => 8, 'measurement_system' => 'metric' ], [ '905', '905', 'g' ] ],
            'already in the system'    => [ [ '2', 'cup', 'milk' ], [ 'measurement_system' => 'imperial' ], [ '2', '2', 'cups' ] ],
            'unit without a system'    => [ [ '2', 'can', 'beans' ], [ 'measurement_system' => 'metric' ], [ '2', '2', 'cans' ] ],
            'converted without a unit' => [ [ '3', '', 'eggs' ], [ 'measurement_system' => 'metric' ], [ '3', '3', '' ] ],
        ];
    }

    /** @dataProvider amounts */
    public function test_ingredients_and_substitutes_show_the_same_amount( $item, $query, $expected ) {
        $GLOBALS['_cooked_test_query_vars'] = $query;

        $item          = array_combine( [ 'amount', 'measurement', 'name' ], $item );
        $ing           = $item + [ 'substitutions' => [ $item ] ];
        $expected_html = $expected ? '<span class="cooked-ing-amount" data-decimal="' . $expected[1] . '">' . $expected[0] . '</span> <span class="cooked-ing-measurement">' . $expected[2] . '</span> ' : '';
        $expected_html .= '<span class="cooked-ing-name">' . $item['name'] . '</span>';

        $html = $this->capture_output(
            function () use ( $ing ) {
                Cooked_Recipes::single_ingredient( $ing );
            }
        );
        $this->assertSame(
            '<div itemprop="recipeIngredient" class="cooked-single-ingredient cooked-ingredient"><span class="cooked-ingredient-checkbox"></span>'
            . $expected_html
            . '<span class="cooked-ingredient-substitution"> <span class="cooked-ing-sub-label">or</span> ' . $expected_html . '</span></div>',
            $html
        );

        $expected_text = ( $expected ? $expected[0] . ' ' . ( $expected[2] ? $expected[2] . ' ' : '' ) : '' ) . $item['name'];
        $this->assertSame( $expected_text . ' (or ' . $expected_text . ')', Cooked_Recipes::single_ingredient( $ing, false, true ) );
    }

    public function test_display_amount_returns_the_parts() {
        $GLOBALS['_cooked_test_query_vars'] = [ 'servings' => 8 ];

        $this->assertSame(
            [
                'amount'  => '1 &#189;',
                'decimal' => 1.5,
                'unit'    => 'cups',
            ],
            Cooked_Recipes::display_amount( [ 'amount' => '3/4', 'measurement' => 'cup', 'name' => 'milk' ] )
        );
        $this->assertSame( '', Cooked_Recipes::display_amount( [ 'name' => 'salt' ] )['unit'] );
        $this->assertEmpty( Cooked_Recipes::display_amount( [ 'name' => 'salt' ] )['amount'] );
    }

    public function test_the_display_amount_filter_reaches_the_ingredient_list() {
        $html = $this->with_filter(
            'cooked_display_amount',
            static fn( $display, $item ) => 'salt' === $item['name'] ? [ 'amount' => 'some' ] + $display : [],
            fn() => $this->capture_output(
                static function () {
                    Cooked_Recipes::single_ingredient( [ 'amount' => '2', 'measurement' => 'tsp', 'name' => 'salt' ] );
                    Cooked_Recipes::single_ingredient( [ 'amount' => '3', 'measurement' => 'cup', 'name' => 'flour' ] );
                }
            )
        );

        $this->assertStringContainsString( '<span class="cooked-ing-amount" data-decimal="2">some</span> <span class="cooked-ing-measurement">tsp</span>', $html );
        $this->assertSame( 1, substr_count( $html, 'cooked-ing-amount' ) );
    }
}
