<?php

use PHPUnit\Framework\TestCase;

class UsersTest extends TestCase {

    public function test_format_author_name_returns_false_for_empty() {
        $this->assertFalse(Cooked_Users::format_author_name(''));
    }

    public function test_format_author_name_full() {
        $result = Cooked_Users::format_author_name('John Doe');
        $this->assertSame('John Doe', $result);
    }

    public function test_format_author_name_first_only() {
        $result = Cooked_Users::format_author_name('John Doe', 'first_only');
        $this->assertSame('John', $result);
    }

    public function test_format_author_name_first_last_initial() {
        $result = Cooked_Users::format_author_name('John Doe', 'first_last_initial');
        $this->assertSame('John D.', $result);
    }

    public function test_format_author_name_first_initial_last() {
        $result = Cooked_Users::format_author_name('John Doe', 'first_initial_last');
        $this->assertSame('J. Doe', $result);
    }

    public function test_format_author_name_single_name_first_only() {
        $result = Cooked_Users::format_author_name('Madonna', 'first_only');
        $this->assertSame('Madonna', $result);
    }

    public function test_format_author_name_single_name_first_last_initial() {
        $result = Cooked_Users::format_author_name('Madonna', 'first_last_initial');
        $this->assertSame('Madonna', $result);
    }

    public function test_format_author_name_escapes_every_format() {
        foreach ( [ 'full', 'first_only', 'first_last_initial', 'first_initial_last' ] as $format ) {
            $result = Cooked_Users::format_author_name( '<b>Jo</b> <i>Doe</i>', $format );
            $this->assertStringNotContainsString( '<', $result, $format );
        }
    }

    public function test_format_author_name_initial_is_multibyte_safe() {
        $this->assertSame( 'Élodie D.', Cooked_Users::format_author_name( 'Élodie Doe', 'first_last_initial' ) );
        $this->assertSame( 'É. Doe', Cooked_Users::format_author_name( 'Élodie Doe', 'first_initial_last' ) );
    }

    private function author_rules() {
        // The permalink of page 10 is /recipe/10/, the path of a child page.
        $GLOBALS['_cooked_settings']['browse_page']             = 10;
        $GLOBALS['_cooked_settings']['recipe_author_permalink'] = 'recipe-author';
        $GLOBALS['_cooked_test_rewrite_rules']                  = [];

        Cooked_Users::recipe_author_rewrite();

        $rules = $GLOBALS['_cooked_test_rewrite_rules'];
        unset( $GLOBALS['_cooked_settings']['browse_page'], $GLOBALS['_cooked_test_rewrite_rules'] );

        return $rules;
    }

    public function test_author_rules_use_the_full_path_of_the_browse_page() {
        $this->assertSame(
            [
                '^recipe/10/recipe-author/([^/]*)/page/([^/]*)/?' => 'index.php?page_id=10&paged=$matches[2]&recipe_author=$matches[1]',
                '^recipe/10/recipe-author/([^/]*)/?'              => 'index.php?page_id=10&recipe_author=$matches[1]',
            ],
            $this->author_rules()
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_author_rules_also_match_without_the_language_folder_on_wpml() {
        $this->activate_wpml();
        $GLOBALS['_cooked_test_permalinks'] = [
            10 => 'http://example.com/food/recipes/',
            11 => 'http://example.com/fr/food/recettes/',
        ];

        $rules = $this->author_rules();
        $this->assertArrayHasKey( '^food/recipes/recipe-author/([^/]*)/?', $rules );
        $this->assertArrayHasKey( '^fr/food/recettes/recipe-author/([^/]*)/?', $rules );
        $this->assertArrayHasKey( '^food/recettes/recipe-author/([^/]*)/?', $rules );
        $this->assertCount( 6, $rules );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @dataProvider wpml_urls_without_a_folder
     */
    public function test_author_rules_match_the_path_when_wpml_uses_a_parameter_or_a_domain( $permalink ) {
        $this->activate_wpml();
        $GLOBALS['_cooked_test_permalinks'] = [ 11 => $permalink ];

        $rules = $this->author_rules();
        $this->assertSame( 'index.php?page_id=11&recipe_author=$matches[1]', $rules['^recettes/recipe-author/([^/]*)/?'] );
        foreach ( array_keys( $rules ) as $regex ) {
            $this->assertSame( 0, preg_match( "#^$regex#", 'no-match' ) );
        }
    }

    public static function wpml_urls_without_a_folder() {
        return [
            'parameter' => [ 'http://example.com/recettes/?lang=fr' ],
            'domain'    => [ 'http://example.fr/recettes/' ],
        ];
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @testWith ["browse_page"]
     *           ["profile_page"]
     */
    public function test_a_page_request_opens_the_page_of_the_current_wpml_language( $setting ) {
        $this->activate_wpml();
        $GLOBALS['_cooked_settings'][ $setting ] = 10;
        $multilingual                            = new Cooked_Multilingual();

        $this->assertSame( 10, $multilingual->request_browse_page_language( [ 'page_id' => '11' ] )['page_id'] );

        $GLOBALS['test_wpml_language'] = 'fr';
        $this->assertSame( 11, $multilingual->request_browse_page_language( [ 'page_id' => '10' ] )['page_id'] );
        $this->assertSame( '7', $multilingual->request_browse_page_language( [ 'page_id' => '7' ] )['page_id'] );
    }

    public function test_a_draft_browse_page_has_no_author_rules() {
        $GLOBALS['_cooked_test_permalinks'] = [ 10 => 'http://example.com/?page_id=10' ];
        $rules                              = $this->author_rules();
        unset( $GLOBALS['_cooked_test_permalinks'] );

        $this->assertSame( [], $rules );
    }

    // Page 10 is English, its French translation is page 11.
    private function activate_wpml() {
        define( 'ICL_SITEPRESS_VERSION', '4.6' );
        eval( 'function icl_object_id( $id, $type, $original = false, $lang = null ) {
            $lang = $lang ?? $GLOBALS["test_wpml_language"] ?? "en";
            return in_array( (int) $id, [ 10, 11 ], true ) ? ( "fr" === $lang ? 11 : 10 ) : ( $original ? $id : null );
        }' );
        add_filter( 'wpml_active_languages', function () {
            return [ 'en' => [], 'fr' => [] ];
        } );
    }

    /** @dataProvider sort_orders */
    public function test_sort_by_recipes_counts_as_the_column_and_has_a_fixed_order( $order, $expected ) {
        global $wpdb;

        $GLOBALS['_cooked_test_is_admin'] = true;
        $GLOBALS['current_screen']        = (object) [ 'id' => 'users' ];

        $query = (object) [
            'query_vars'    => [ 'orderby' => 'cooked_recipe_count', 'order' => $order ],
            'query_orderby' => '',
        ];

        ( new ReflectionClass( Cooked_Users::class ) )->newInstanceWithoutConstructor()->pre_user_query( $query );

        unset( $GLOBALS['_cooked_test_is_admin'], $GLOBALS['current_screen'] );

        $this->assertStringContainsString( get_posts_by_author_sql( 'cp_recipe' ) . ' AND post_author = ', $query->query_orderby );
        $this->assertStringEndsWith( ") {$expected}, {$wpdb->users}.ID {$expected}", $query->query_orderby );
    }

    public static function sort_orders() {
        return [
            [ 'asc', 'ASC' ],
            [ 'desc', 'DESC' ],
        ];
    }
}
