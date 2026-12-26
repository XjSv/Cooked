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

    /**
     * Imports an ingredients column and returns one line per ingredient: "amount/measurement/name",
     * with " + " before each substitute, or "#heading".
     */
    private static function imported_ingredients( $column ) {
        Cooked_CSV_Import::import_recipe( [ 'title' => 'Parser', 'ingredients' => $column ] );
        $line = function ( $item ) {
            return html_entity_decode( $item['amount'] ) . '/' . $item['measurement'] . '/' . $item['name'];
        };

        return array_map(
            function ( $ingredient ) use ( $line ) {
                if ( isset( $ingredient['section_heading_name'] ) ) {
                    return '#' . $ingredient['section_heading_name'];
                }
                $substitutions = isset( $ingredient['substitutions'] ) ? $ingredient['substitutions'] : [];
                return implode( ' + ', array_map( $line, array_merge( [ $ingredient ], $substitutions ) ) );
            },
            array_values( $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings']['ingredients'] )
        );
    }

    /**
     * @dataProvider ingredient_columns
     */
    public function test_ingredients_column( $column, $expected ) {
        $this->assertSame( $expected, self::imported_ingredients( $column ) );
    }

    public function ingredient_columns() {
        return [
            'full ingredients'                   => [ '1|cup|Flour|1 1/2|tsp|Salt', [ '1/cup/Flour', '1 1/2/tsp/Salt' ] ],
            'unknown measurement'                => [ '2|large|Eggs|1|cup|Milk', [ '2//large Eggs', '1/cup/Milk' ] ],
            'unknown substitute measurement'     => [ '1|cup|Egg whites||2|large|Eggs', [ '1/cup/Egg whites + 2//large Eggs' ] ],
            'full substitute'                    => [ '1|cup|Butter||1|cup|Margarine|1|tsp|Salt', [ '1/cup/Butter + 1/cup/Margarine', '1/tsp/Salt' ] ],
            'name at the start'                  => [ 'Salt|2|cup|Sugar', [ '//Salt', '2/cup/Sugar' ] ],
            'name in the middle'                 => [ '1|cup|Flour|Salt|2|cup|Sugar', [ '1/cup/Flour', '//Salt', '2/cup/Sugar' ] ],
            'names at the end'                   => [ '1|cup|Flour|Salt|Pepper|Parsley', [ '1/cup/Flour', '//Salt', '//Pepper', '//Parsley' ] ],
            'name before a heading'              => [ 'Salt|#Sauce|1|cup|Milk', [ '//Salt', '#Sauce', '1/cup/Milk' ] ],
            'names that start with a number'     => [ '2% Milk|7 Up|1|cup|Sugar', [ '//2% Milk', '//7 Up', '1/cup/Sugar' ] ],
            'names that end with a number'       => [ '100|g|Mehl Type 405|Mehl Type 550|1|cup|Sugar', [ '100/g/Mehl Type 405', '//Mehl Type 550', '1/cup/Sugar' ] ],
            'blank measurement'                  => [ '2||Eggs|1|cup|Milk', [ '2//Eggs', '1/cup/Milk' ] ],
            'amount and name'                    => [ '2|Eggs|1|cup|Milk', [ '2//Eggs', '1/cup/Milk' ] ],
            'blank measurement before a name'    => [ '4||Eggs|Salt and Pepper', [ '4//Eggs', '//Salt and Pepper' ] ],
            'amount and name before a name'      => [ '4|Eggs|Salt and Pepper', [ '4//Eggs Salt and Pepper' ] ],
            'blank amount and measurement'       => [ '1|cup|Flour|||Salt|2|cup|Sugar', [ '1/cup/Flour', '//Salt', '2/cup/Sugar' ] ],
            'fraction, range and written amount' => [ '½|cup|Oil|2-3|tbsp|Water|1 to 2|tsp|Salt|about 2|cups|Milk|half|cup|Sugar', [ '½/cup/Oil', '2-3/tbsp/Water', '1 to 2/tsp/Salt', 'about 2/cup/Milk', 'half/cup/Sugar' ] ],
            'name-only substitute'               => [ '1|cup|Flour||Almond flour|2|cup|Sugar', [ '1/cup/Flour + //Almond flour', '2/cup/Sugar' ] ],
            'amount and name substitute'         => [ '1|cup|Milk||2|Oat drinks|2|cup|Sugar', [ '1/cup/Milk + 2//Oat drinks', '2/cup/Sugar' ] ],
            'substitute with blank measurement'  => [ '1|cup|Egg whites||2||Eggs|2|cup|Sugar', [ '1/cup/Egg whites + 2//Eggs', '2/cup/Sugar' ] ],
            'several substitutes'                => [ '1|cup|Flour||Almond flour||2|cup|Oat flour||Rice flour|Salt', [ '1/cup/Flour + //Almond flour + 2/cup/Oat flour + //Rice flour', '//Salt' ] ],
            'substitute of a name'               => [ 'Butter||Margarine|1|cup|Milk', [ '//Butter + //Margarine', '1/cup/Milk' ] ],
            'substitute at the end'              => [ '1|cup|Flour||Almond flour', [ '1/cup/Flour + //Almond flour' ] ],
            'substitute with blank amount'       => [ '1|cup|Flour||||Almond flour|2|cup|Sugar', [ '1/cup/Flour + //Almond flour', '2/cup/Sugar' ] ],
            'blank ingredient'                   => [ '1|cup|Flour||||2|cup|Sugar', [ '1/cup/Flour', '2/cup/Sugar' ] ],
            'blank ingredient before a name'     => [ '1|cup|Flour||||||Salt', [ '1/cup/Flour', '//Salt' ] ],
            'blank substitute'                   => [ '1|cup|Flour|||||2|cup|Sugar', [ '1/cup/Flour', '2/cup/Sugar' ] ],
            'trailing separators'                => [ '1|cup|Flour|||', [ '1/cup/Flour' ] ],
        ];
    }

    public function test_sample_files_keep_every_ingredient() {
        $names = [];
        foreach ( [ 'small', 'medium', 'large' ] as $size ) {
            $handle = fopen( COOKED_DIR . 'sample-data/recipes-' . $size . '.csv', 'r' );
            $column = array_search( 'ingredients', fgetcsv( $handle, 0, ',', '"', '\\' ), true );
            while ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) {
                $names[ $row[0] ] = self::imported_ingredients( $row[ $column ] );
            }
            fclose( $handle );
        }

        $this->assertCount( 14, $names );
        $this->assertSame(
            [ '4//large Eggs + 4//large Egg Replacer', '2/tbsp/Milk + 2/tbsp/Almond Milk', '1/tbsp/Butter', '//Salt and Pepper', '//Fresh Chives' ],
            $names['Simple Scrambled Eggs']
        );
        $this->assertSame( [ '//Salt and Pepper', '//Egg Noodles', '//Fresh Parsley' ], array_slice( $names['Beef Stroganoff'], -3 ) );
        $this->assertSame( [ '1/tsp/Baking Soda', '//Pinch of Salt', '1 1/2/cup/All-Purpose Flour' ], array_slice( $names['Banana Bread'], -3 ) );
        $this->assertCount( 9, $names['Chocolate Chip Cookies'] );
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

    public function test_imported_recipe_follows_the_site_template() {
        try {
            Cooked_CSV_Import::import_recipe( [ 'title' => 'Soup' ], 2 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( 'modern', $saved[ \Cooked\Recipe\Templates::META_KEY ] );
        $this->assertArrayNotHasKey( 'content', $saved['_recipe_settings'] );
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

    public function test_import_removes_a_recipe_whose_data_could_not_be_saved() {
        $GLOBALS['_cooked_test_update_post_meta_fails'] = true;
        $GLOBALS['_cooked_test_deleted_posts']          = [];

        try {
            $result = Cooked_CSV_Import::import_recipe( [ 'title' => 'Soup' ], 2 );
        } finally {
            unset( $GLOBALS['_cooked_test_update_post_meta_fails'] );
        }

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'Row 2: The recipe could not be saved.', $result['error'] );
        $this->assertSame( [ 1 ], $GLOBALS['_cooked_test_deleted_posts'] );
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

    public function test_import_keeps_backslashes() {
        $GLOBALS['_cooked_test_inserted_posts'] = [];

        try {
            Cooked_CSV_Import::import_recipe( [ 'title' => 'Soup \o/', 'excerpt' => 'C:\temp' ], 2 );

            $this->assertSame( 'Soup \o/', $GLOBALS['_cooked_test_inserted_posts'][0]['post_title'] );
            $this->assertSame( 'C:\temp', $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings']['excerpt'] );
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }
    }

    public function test_import_reports_the_rows_with_a_range_as_amount() {
        $path = tempnam( sys_get_temp_dir(), 'cooked' );
        file_put_contents( $path, "title,ingredients\nPlain,2|cup|Flour\nSoup & Bread,2-3|cloves|garlic|1|cup|Milk||1–2|cup|Cream\n" );

        try {
            $results = Cooked_CSV_Import::import_from_file( $path );
            $saved   = $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings']['ingredients'];
        } finally {
            unlink( $path );
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( 2, $results['success'] );
        $this->assertSame( [], $results['errors'] );
        $this->assertSame( [ 'Row 3: Soup & Bread: 2-3 garlic, 1–2 Cream' ], $results['warnings'] );
        $this->assertSame( '2-3', reset( $saved )['amount'] );
    }

    /**
     * @dataProvider files_with_a_byte_order_mark
     */
    public function test_import_reads_a_file_with_a_byte_order_mark( $header ) {
        $path = tempnam( sys_get_temp_dir(), 'cooked' );
        file_put_contents( $path, "\xEF\xBB\xBF" . $header . "\nCrème brûlée,Sweet\n" );
        $GLOBALS['_cooked_test_inserted_posts'] = [];

        try {
            $results = Cooked_CSV_Import::import_from_file( $path );
        } finally {
            unlink( $path );
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( [], $results['errors'] );
        $this->assertSame( 1, $results['success'] );
        $this->assertSame( 'Crème brûlée', $GLOBALS['_cooked_test_inserted_posts'][0]['post_title'] );
    }

    public function files_with_a_byte_order_mark() {
        return [
            'plain header'  => [ 'title,excerpt' ],
            'quoted header' => [ '"title","excerpt"' ],
        ];
    }
}
