<?php

use PHPUnit\Framework\TestCase;

class CSVImportTest extends TestCase {

    private static function call_private_method( $name, $args = [] ) {
        $ref = new ReflectionMethod( Cooked_CSV_Import::class, $name );
        $ref->setAccessible( true );
        return $ref->invoke( null, ...$args );
    }

    public function test_parse_ingredient_parts_returns_false_for_empty() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'parse_ingredient_parts', [ [], $measurements ] );
        $this->assertFalse( $result );
    }

    public function test_parse_ingredient_parts_with_three_parts() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'parse_ingredient_parts', [ [ '2', 'cups', 'Flour' ], $measurements ] );
        $this->assertIsArray( $result );
        $this->assertSame( '2', $result['amount'] );
        $this->assertSame( 'Flour', $result['name'] );
    }

    public function test_parse_ingredient_parts_with_two_parts() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'parse_ingredient_parts', [ [ '3', 'Eggs' ], $measurements ] );
        $this->assertIsArray( $result );
        $this->assertSame( '3', $result['amount'] );
        $this->assertSame( 'Eggs', $result['name'] );
        $this->assertSame( '', $result['measurement'] );
    }

    public function test_parse_ingredient_parts_with_one_part() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'parse_ingredient_parts', [ [ 'Salt' ], $measurements ] );
        $this->assertIsArray( $result );
        $this->assertSame( 'Salt', $result['name'] );
        $this->assertSame( '', $result['amount'] );
    }

    public function test_match_measurement_exact_key() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'match_measurement', [ 'cup', $measurements ] );
        $this->assertSame( 'cup', $result );
    }

    public function test_match_measurement_singular() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'match_measurement', [ 'teaspoon', $measurements ] );
        $this->assertSame( 'tsp', $result );
    }

    public function test_match_measurement_plural() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'match_measurement', [ 'teaspoons', $measurements ] );
        $this->assertSame( 'tsp', $result );
    }

    public function test_match_measurement_case_insensitive() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'match_measurement', [ 'CUP', $measurements ] );
        $this->assertSame( 'cup', $result );
    }

    public function test_match_measurement_returns_false_for_unknown() {
        $measurements = Cooked_Measurements::get();
        $result = self::call_private_method( 'match_measurement', [ 'furlong', $measurements ] );
        $this->assertFalse( $result );
    }

    public function test_import_renders_content_from_the_imported_recipe() {
        $GLOBALS['_cooked_test_updated_posts'] = [];
        $GLOBALS['recipe_settings']            = [ 'id' => 99, 'ingredients' => [ [ 'name' => 'Other recipe' ] ] ];
        $GLOBALS['_cooked_test_do_shortcode']  = function () {
            return implode( ',', array_column( $GLOBALS['recipe_settings']['ingredients'], 'name' ) )
                . ';' . implode( ',', array_column( $GLOBALS['recipe_settings']['directions'], 'content' ) );
        };

        try {
            foreach ( [ 'Flour' => 'Mix', 'Sugar' => 'Stir' ] as $ingredient => $direction ) {
                Cooked_CSV_Import::import_recipe(
                    [
                        'title'       => $ingredient . ' recipe',
                        'ingredients' => '2|cups|' . $ingredient,
                        'directions'  => $direction,
                    ]
                );
            }

            $this->assertSame( [ 'Flour;Mix', 'Sugar;Stir' ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'post_content' ) );
            $this->assertSame( 99, $GLOBALS['recipe_settings']['id'] );
        } finally {
            unset( $GLOBALS['_cooked_test_do_shortcode'], $GLOBALS['recipe_settings'] );
        }
    }

    public function test_import_reports_a_recipe_that_could_not_be_created() {
        $GLOBALS['_cooked_test_insert_post_fails'] = true;

        try {
            $result = Cooked_CSV_Import::import_recipe( [ 'title' => 'Soup' ], 2 );
        } finally {
            unset( $GLOBALS['_cooked_test_insert_post_fails'] );
        }

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'Row 2: Could not insert post.', $result['error'] );
    }

    public function test_ingredient_without_recipe_servings_raises_no_warning() {
        $GLOBALS['recipe_settings'] = [ 'ingredients' => [] ];
        $errors                     = [];
        set_error_handler(
            function ( $errno, $message ) use ( &$errors ) {
                $errors[] = $message;
                return true;
            }
        );

        ob_start();
        try {
            Cooked_Recipes::single_ingredient( [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'Flour' ], false );
        } finally {
            $html = ob_get_clean();
            restore_error_handler();
            unset( $GLOBALS['recipe_settings'] );
        }

        $this->assertSame( [], $errors );
        $this->assertStringContainsString( 'Flour', $html );
    }
}
