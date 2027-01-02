<?php

use PHPUnit\Framework\TestCase;

class AjaxTest extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_posts'], $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['_cooked_test_logged_in'], $GLOBALS['_cooked_test_transients'], $GLOBALS['_cooked_test_transient_sets'], $GLOBALS['_cooked_test_set_transient_fails'] );
        parent::tearDown();
    }

    private static function call_private_method( $name, $args = [] ) {
        $ref = new ReflectionMethod( Cooked_Ajax::class, $name );
        $ref->setAccessible( true );
        return $ref->invoke( null, ...$args );
    }

    public function test_recipe_ids_from_json_returns_empty_for_invalid() {
        $this->assertSame( [], self::call_private_method( 'recipe_ids_from_json', [ '' ] ) );
        $this->assertSame( [], self::call_private_method( 'recipe_ids_from_json', [ 'not-json' ] ) );
        $this->assertSame( [], self::call_private_method( 'recipe_ids_from_json', [ '{}' ] ) );
        $this->assertSame( [], self::call_private_method( 'recipe_ids_from_json', [ '[]' ] ) );
    }

    public function test_recipe_ids_from_json_absint_and_drops_zero() {
        $this->assertSame(
            [ 11, 12 ],
            self::call_private_method( 'recipe_ids_from_json', [ '[11, 0, "12", "abc"]' ] )
        );
    }

    public function test_user_can_edit_post_of_type_allows_matching_recipe() {
        $this->assertTrue( self::call_private_method( 'user_can_edit_post_of_type', [ 5, 'cp_recipe' ] ) );
    }

    public function test_user_can_edit_post_of_type_rejects_page() {
        $GLOBALS['_cooked_test_posts'][11] = (object) [
            'ID' => 11,
            'post_type' => 'page',
            'post_title' => 'Victim Page',
            'post_excerpt' => 'excerpt',
            'post_author' => 1,
            'post_status' => 'publish',
            'post_name' => 'victim-page',
            'post_content' => 'body',
        ];

        $this->assertFalse( self::call_private_method( 'user_can_edit_post_of_type', [ 11, 'cp_recipe' ] ) );
    }

    public function test_user_can_edit_post_of_type_rejects_wrong_import_source() {
        $GLOBALS['_cooked_test_posts'][22] = (object) [
            'ID' => 22,
            'post_type' => 'page',
            'post_title' => 'Private Page',
            'post_excerpt' => 'secret',
            'post_author' => 1,
            'post_status' => 'private',
            'post_name' => 'private-page',
            'post_content' => 'secret body',
        ];

        $this->assertFalse( self::call_private_method( 'user_can_edit_post_of_type', [ 22, 'recipe' ] ) );
        $this->assertFalse( self::call_private_method( 'user_can_edit_post_of_type', [ 22, 'wprm_recipe' ] ) );
    }

    public function test_user_can_edit_post_of_type_allows_matching_import_source() {
        $GLOBALS['_cooked_test_posts'][33] = (object) [
            'ID' => 33,
            'post_type' => 'recipe',
            'post_title' => 'Delicious Recipe',
            'post_excerpt' => '',
            'post_author' => 1,
            'post_status' => 'publish',
            'post_name' => 'delicious-recipe',
            'post_content' => '',
        ];

        $this->assertTrue( self::call_private_method( 'user_can_edit_post_of_type', [ 33, 'recipe' ] ) );
    }

    public function test_user_can_edit_post_of_type_rejects_when_cannot_edit_post() {
        $GLOBALS['_cooked_test_current_user_can'] = function( $capability, ...$args ) {
            if ( 'edit_post' === $capability ) {
                return false;
            }
            return true;
        };

        $this->assertFalse( self::call_private_method( 'user_can_edit_post_of_type', [ 5, 'cp_recipe' ] ) );
    }

    public function test_user_can_edit_post_of_type_rejects_empty_type() {
        $this->assertFalse( self::call_private_method( 'user_can_edit_post_of_type', [ 5, '' ] ) );
    }

    public function test_csv_import_transient_key_accepts_this_users_key() {
        $this->assertTrue( self::call_private_method( 'is_csv_import_transient_key', [ 'cooked_csv_import_4_1710000000_aB3dE5gH7jK9', 4 ] ) );
    }

    public function test_csv_import_transient_key_rejects_foreign_and_malformed_keys() {
        $this->assertFalse( self::call_private_method( 'is_csv_import_transient_key', [ 'some_other_plugin_cached_path', 4 ] ) );
        $this->assertFalse( self::call_private_method( 'is_csv_import_transient_key', [ 'cooked_csv_import_4_', 4 ] ) );
        $this->assertFalse( self::call_private_method( 'is_csv_import_transient_key', [ 'cooked_csv_import_9_1710000000_aB3dE5gH7jK9', 4 ] ) );
        $this->assertFalse( self::call_private_method( 'is_csv_import_transient_key', [ 'cooked_csv_import_4_1710000000_aB3dE5gH7jK9/../x', 4 ] ) );
    }

    public function test_csv_import_file_path_allows_temp_file_with_cooked_prefix() {
        $temp_dir = sys_get_temp_dir();
        $path = rtrim( $temp_dir, '/\\' ) . '/cooked-csv-phpunit-' . uniqid() . '.tmp';
        file_put_contents( $path, 'title' );

        try {
            $allowed = self::call_private_method( 'csv_import_file_path', [ $path, $temp_dir ] );
            $this->assertSame( str_replace( '\\', '/', realpath( $path ) ), $allowed );
        } finally {
            if ( file_exists( $path ) ) {
                unlink( $path );
            }
        }
    }

    public function test_csv_import_file_path_rejects_uploads_and_other_prefixes() {
        $temp_dir = sys_get_temp_dir();
        $other = rtrim( $temp_dir, '/\\' ) . '/other-prefix-' . uniqid() . '.tmp';
        file_put_contents( $other, 'title' );

        try {
            $this->assertFalse( self::call_private_method( 'csv_import_file_path', [ '/cooked-uploads-basedir/import.csv', $temp_dir ] ) );
            $this->assertFalse( self::call_private_method( 'csv_import_file_path', [ $other, $temp_dir ] ) );
            $this->assertFalse( self::call_private_method( 'csv_import_file_path', [ [ 'not-a-string' ], $temp_dir ] ) );
        } finally {
            if ( file_exists( $other ) ) {
                unlink( $other );
            }
        }
    }

    private static function temp_csv() {
        $path = rtrim( sys_get_temp_dir(), '/\\' ) . '/cooked-csv-phpunit-' . uniqid() . '.tmp';
        file_put_contents( $path, 'title' );
        return $path;
    }

    public function test_csv_imports_stored_in_the_same_second_keep_their_own_files() {
        $GLOBALS['_cooked_test_logged_in']  = true;
        $GLOBALS['_cooked_test_transients'] = [];

        $first  = self::call_private_method( 'store_csv_import', [ '/tmp/cooked-csv-a' ] );
        $second = self::call_private_method( 'store_csv_import', [ '/tmp/cooked-csv-b' ] );

        $this->assertSame( '/tmp/cooked-csv-a', get_transient( $first ) );
        $this->assertSame( '/tmp/cooked-csv-b', get_transient( $second ) );
        $this->assertTrue( self::call_private_method( 'is_csv_import_transient_key', [ $first, 1 ] ) );
    }

    public function test_csv_import_that_cannot_be_stored_fails_and_deletes_the_file() {
        $GLOBALS['_cooked_test_set_transient_fails'] = true;
        $path                                        = self::temp_csv();

        $this->assertFalse( self::call_private_method( 'store_csv_import', [ $path ] ) );
        $this->assertFileDoesNotExist( $path );
    }

    public function test_csv_import_can_only_be_claimed_once() {
        $path    = self::temp_csv();
        $claimed = self::call_private_method( 'claim_csv_import', [ $path ] );

        try {
            $this->assertSame( 'title', file_get_contents( $claimed ) );
            $this->assertStringStartsWith( 'cooked-csv-', basename( $claimed ) );
            $this->assertFalse( self::call_private_method( 'claim_csv_import', [ $path ] ) );
        } finally {
            wp_delete_file( $claimed );
        }
    }

    public function test_bulk_ingredient_parse_allows_logged_in_users_and_not_anonymous_without_guest_mode() {
        $this->assertFalse( self::call_private_method( 'current_user_can_parse_bulk_ingredients' ) );

        $GLOBALS['_cooked_test_logged_in'] = true;
        $this->assertTrue( self::call_private_method( 'current_user_can_parse_bulk_ingredients' ) );
    }

    public function test_gallery_preview_items_drops_attachments_the_user_cannot_read() {
        // Attachment 22 is on another user's private post.
        $GLOBALS['_cooked_test_current_user_can'] = function( $capability, ...$args ) {
            return ! ( 'read_post' === $capability && 22 === ( $args[0] ?? null ) );
        };

        $this->assertSame( [ 21, 23 ], self::call_private_method( 'gallery_preview_items', [ '21,22,0,abc,23' ] ) );
    }

    public function test_gallery_preview_items_caps_at_fifty() {
        $this->assertCount( 50, self::call_private_method( 'gallery_preview_items', [ implode( ',', range( 1, 60 ) ) ] ) );
    }

    public function test_bulk_ingredient_lines_cap_count_and_length() {
        $long = str_repeat( 'a', 600 );
        $limited = self::call_private_method( 'limit_bulk_ingredient_lines', [ [ $long ] ] );

        $this->assertSame( 500, strlen( $limited[0] ) );
        $this->assertFalse( self::call_private_method( 'limit_bulk_ingredient_lines', [ array_fill( 0, 301, '1 cup flour' ) ] ) );
    }

    public function test_bulk_ingredients_tell_units_that_differ_only_in_case_apart() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_json']      = [];
        $_POST = [ 'nonce' => 'x', 'lines' => [ '2 T sugar', '1 t salt', '1 G milk', '5 g yeast', '2 TBSP. oil', '3 Cups flour', '2 eggs' ] ];

        ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->parse_bulk_ingredients();
        $parsed = $GLOBALS['_cooked_test_json'][0]['data']['parsed'];
        $_POST  = [];
        unset( $GLOBALS['_cooked_test_json'] );

        $this->assertSame( [ 'tbsp', 'tsp', 'gal', 'g', 'tbsp', 'cup', '' ], array_column( $parsed, 'measurement' ) );
        $this->assertSame( [ 'sugar', 'salt', 'milk', 'yeast', 'oil', 'flour', 'eggs' ], array_column( $parsed, 'name' ) );
    }

    public function test_bulk_ingredients_know_the_translated_units() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_json']      = [];
        $_POST = [ 'nonce' => 'x', 'lines' => [ '2 cuillères à soupe huile', '1 Κουταλιά αλάτι', '2 tbsp beurre' ] ];
        $units = static function ( $measurements ) {
            $measurements['tbsp']['plural'] = 'cuillères à soupe (15ml)';
            $measurements['tsp']['singular'] = 'κουταλιά';
            return $measurements;
        };

        add_filter( 'cooked_measurements', $units );
        ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->parse_bulk_ingredients();
        remove_filter( 'cooked_measurements', $units );
        $parsed = $GLOBALS['_cooked_test_json'][0]['data']['parsed'];
        $_POST  = [];
        unset( $GLOBALS['_cooked_test_json'] );

        $this->assertSame( [ 'tbsp', 'tsp', 'tbsp' ], array_column( $parsed, 'measurement' ) );
        $this->assertSame( [ 'huile', 'αλάτι', 'beurre' ], array_column( $parsed, 'name' ) );
    }

    public function test_gallery_preview_items_that_are_left_out_do_not_count_towards_the_limit() {
        $GLOBALS['_cooked_test_current_user_can'] = function( $capability, ...$args ) {
            return 'read_post' !== $capability || $args[0] > 60;
        };

        $this->assertSame( [ 61, 62 ], self::call_private_method( 'gallery_preview_items', [ implode( ',', range( 1, 62 ) ) ] ) );
    }

    public function test_bulk_ingredients_find_a_unit_before_punctuation() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_json']      = [];
        $_POST = [ 'nonce' => 'x', 'lines' => [ '2 cups, flour', '3 tbsp., sugar', '1 cup: milk', '2 cups , rice', '2 cloves, minced', '2 cloves garlic', '1 bunch, chopped', '2 bunches parsley', '2 cups,' ] ];

        ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->parse_bulk_ingredients();
        $parsed = $GLOBALS['_cooked_test_json'][0]['data']['parsed'];
        $_POST  = [];
        unset( $GLOBALS['_cooked_test_json'] );

        $this->assertSame( [ 'cup', 'tbsp', 'cup', 'cup', '', 'clove', '', 'bunch', '' ], array_column( $parsed, 'measurement' ) );
        $this->assertSame( [ 'flour', 'sugar', 'milk', 'rice', 'cloves, minced', 'garlic', 'bunch, chopped', 'parsley', '2 cups,' ], array_column( $parsed, 'name' ) );
    }

    public function test_csv_import_continues_after_a_row_throws_and_deletes_the_file() {
        $path = self::temp_csv();
        file_put_contents( $path, "title\nBad\nGood\n" );
        $key = 'cooked_csv_import_1_' . time() . '_abcdefghijkl';
        $GLOBALS['_cooked_test_logged_in']     = true;
        $GLOBALS['_cooked_test_transients']    = [ $key => $path ];
        $GLOBALS['_cooked_test_json']          = [];
        $GLOBALS['_cooked_test_deleted_posts'] = [];
        $rendered                              = 0;
        $GLOBALS['_cooked_test_do_shortcode']  = function ( $content ) use ( &$rendered ) {
            if ( 1 === ++$rendered ) {
                ob_start();
                echo 'half a recipe';
                throw new TypeError( 'Malformed recipe' );
            }
            return $content;
        };
        $level = ob_get_level();
        $files = glob( dirname( $path ) . '/cooked-csv-processing-*' );
        $_POST = [ 'nonce' => 'x', 'transient_key' => $key ];

        try {
            ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->process_csv();
            $data = $GLOBALS['_cooked_test_json'][0]['data'];

            $this->assertSame( $level, ob_get_level() );
            $this->assertSame( 1, $data['success'] );
            $this->assertSame( [ 'Row 2: Malformed recipe' ], $data['errors'] );
            $this->assertSame( [ 1 ], $GLOBALS['_cooked_test_deleted_posts'] );
            $this->assertFileDoesNotExist( $path );
            $this->assertSame( $files, glob( dirname( $path ) . '/cooked-csv-processing-*' ) );
        } finally {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
            foreach ( array_diff( glob( dirname( $path ) . '/cooked-csv-processing-*' ), $files ) as $left ) {
                unlink( $left );
            }
            $_POST = [];
            unset( $GLOBALS['_cooked_test_do_shortcode'], $GLOBALS['_cooked_test_json'], $GLOBALS['_cooked_test_deleted_posts'], $GLOBALS['_cooked_test_post_meta'][1] );
        }
    }

    public function test_bulk_ingredients_keep_a_range_in_the_name() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_json']      = [];
        $_POST = [ 'nonce' => 'x', 'lines' => [ '2-3 cloves garlic', '2–3 cups flour', '½ - 1 tsp salt', '2 cloves garlic', '2-3' ] ];

        ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->parse_bulk_ingredients();
        $parsed = $GLOBALS['_cooked_test_json'][0]['data']['parsed'];
        $_POST  = [];
        unset( $GLOBALS['_cooked_test_json'] );

        $this->assertSame( [ '', '', '', '2', '' ], array_column( $parsed, 'amount' ) );
        $this->assertSame( [ '', '', '', 'clove', '' ], array_column( $parsed, 'measurement' ) );
        $this->assertSame( [ '2-3 cloves garlic', '2–3 cups flour', '½ - 1 tsp salt', 'garlic', '2-3' ], array_column( $parsed, 'name' ) );
        $this->assertSame( [ true, true, true, false, true ], array_map( function ( $row ) {
            return ! empty( $row['range'] );
        }, $parsed ) );
    }

    public function test_bulk_ingredients_recognize_a_range_in_words() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_json']      = [];
        $_POST = [ 'nonce' => 'x', 'lines' => [ '2 to 3 cloves garlic', '1 or 2 eggs', '2 tortillas', '1 orange', 'salt to taste' ] ];

        ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->parse_bulk_ingredients();
        $parsed = $GLOBALS['_cooked_test_json'][0]['data']['parsed'];
        $_POST  = [];
        unset( $GLOBALS['_cooked_test_json'] );

        $this->assertSame( [ '', '', '2', '1', '' ], array_column( $parsed, 'amount' ) );
        $this->assertSame( [ '2 to 3 cloves garlic', '1 or 2 eggs', 'tortillas', 'orange', 'salt to taste' ], array_column( $parsed, 'name' ) );
        $this->assertSame( [ true, true, false, false, false ], array_map( function ( $row ) {
            return ! empty( $row['range'] );
        }, $parsed ) );
    }

    public function test_bulk_ingredients_read_every_fraction_symbol() {
        $fractions = [ '¼' => '1/4', '½' => '1/2', '¾' => '3/4', '⅓' => '1/3', '⅔' => '2/3', '⅕' => '1/5', '⅖' => '2/5', '⅗' => '3/5', '⅘' => '4/5', '⅙' => '1/6', '⅚' => '5/6', '⅛' => '1/8', '⅜' => '3/8', '⅝' => '5/8', '⅞' => '7/8' ];
        $lines     = [];
        $expected  = [];
        foreach ( $fractions as $symbol => $fraction ) {
            array_push( $lines, $symbol . ' cup milk', '1' . $symbol . ' cups milk' );
            array_push( $expected, $fraction, '1 ' . $fraction );
        }
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_json']      = [];
        $_POST                             = [ 'nonce' => 'x', 'lines' => $lines ];

        ( new ReflectionClass( Cooked_Ajax::class ) )->newInstanceWithoutConstructor()->parse_bulk_ingredients();
        $parsed = $GLOBALS['_cooked_test_json'][0]['data']['parsed'];
        $_POST  = [];
        unset( $GLOBALS['_cooked_test_json'] );

        $this->assertSame( $expected, array_column( $parsed, 'amount' ) );
    }
}
