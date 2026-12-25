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
        define( 'ICL_SITEPRESS_VERSION', '4.6' );
        $rules = $this->author_rules();
        $this->assertArrayHasKey( '^recipe/10/recipe-author/([^/]*)/?', $rules );
        $this->assertArrayHasKey( '^10/recipe-author/([^/]*)/?', $rules );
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
