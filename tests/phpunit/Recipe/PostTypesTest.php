<?php
/**
 * Tests for Cooked_Post_Types visibility flags.
 *
 * @package Cooked
 * @subpackage Tests
 */

use PHPUnit\Framework\TestCase;

class PostTypesTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        unset( $GLOBALS['_cooked_test_filters']['cooked_post_types'] );
    }

    protected function tearDown(): void {
        unset( $_GET['print'], $GLOBALS['_cooked_settings'], $GLOBALS['_cooked_test_current_user_can'] );
        unset( $GLOBALS['_cooked_test_is_tax'], $GLOBALS['_cooked_test_is_post_type_archive'], $GLOBALS['_cooked_test_is_search'], $GLOBALS['_cooked_test_is_feed'] );
        unset( $GLOBALS['_cooked_test_queried_object_id'], $GLOBALS['_cooked_test_posts'][50] );
        parent::tearDown();
    }

    /**
     * Cooked's single-value query variables ignore array values; the category filter keeps them.
     */
    public function test_array_query_vars_are_dropped() {
        $request = Cooked_Post_Types::drop_array_query_vars(
            [
                'cooked_search_s'        => [ 'x' ],
                'cooked_browse_sort_by'  => 'title_asc',
                'cp_recipe_category'     => [ 'soup' ],
                'servings'               => [ '2' ],
                'cooked_category_filter' => [ '3', '4' ],
                'post_type'              => [ 'post', 'page' ],
            ]
        );

        $this->assertSame(
            [
                'cooked_browse_sort_by'  => 'title_asc',
                'cooked_category_filter' => [ '3', '4' ],
                'post_type'              => [ 'post', 'page' ],
            ],
            $request
        );
    }

    /**
     * A print query must not publish recipes that are disabled.
     */
    public function test_print_query_keeps_recipes_non_public() {
        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_public_recipes' ];
        $_GET['print'] = '1';

        $types = Cooked_Post_Types::get();

        $this->assertFalse( $types['cp_recipe']['public'] );
        $this->assertTrue( $types['cp_recipe']['show_in_rest'] );
    }

    /**
     * Recipes stay public when the setting is absent.
     */
    public function test_recipes_are_public_when_setting_is_absent() {
        unset( $GLOBALS['_cooked_settings'] );

        $types = Cooked_Post_Types::get();

        $this->assertTrue( $types['cp_recipe']['public'] );
        $this->assertTrue( $types['cp_recipe']['show_in_rest'] );
    }

    /**
     * The REST block also covers routes in another letter case, which WordPress still
     * dispatches to the recipe controller.
     */
    public function test_rest_block_ignores_route_case() {
        $GLOBALS['_cooked_settings']['advanced']  = [ 'disable_public_recipes' ];
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };

        $post_types = new ReflectionClass( 'Cooked_Post_Types' );
        $instance   = $post_types->newInstanceWithoutConstructor();

        foreach ( [ '/wp/v2/cooked_recipe', '/wp/v2/Cooked_Recipe', '/wp/v2/COOKED_RECIPE/12' ] as $route ) {
            $request = new class( $route ) {
                private $route;
                public function __construct( $route ) {
                    $this->route = $route;
                }
                public function get_route() {
                    return $this->route;
                }
            };

            $this->assertInstanceOf( WP_Error::class, $instance->restrict_recipe_rest( null, null, $request ), $route );
        }

        $other = new class() {
            public function get_route() {
                return '/wp/v2/posts';
            }
        };
        $this->assertNull( $instance->restrict_recipe_rest( null, null, $other ) );
    }

    /**
     * @dataProvider archive_redirects
     * @param string[]     $advanced Options that are on.
     * @param string       $archive  category, recipe or none.
     * @param string|false $expected Redirect URL.
     */
    public function test_archives_redirect_to_the_browse_page( $advanced, $archive, $expected ) {
        $this->set_up_archive( $advanced, $archive );

        $this->assertSame( $expected, Cooked_Post_Types::archive_redirect_url() );
    }

    public static function archive_redirects() {
        $browse   = 'http://example.com/recipe/50/';
        $category = 'http://example.com/term/7/';

        return [
            'recipe archive, off'              => [ [], 'recipe', false ],
            'recipe archive, on'               => [ [ 'redirect_cp_recipe_archive' ], 'recipe', $browse ],
            'recipe archive, disabled'         => [ [ 'redirect_cp_recipe_archive', 'disable_cp_recipe_archive' ], 'recipe', false ],
            'recipe archive, category option'  => [ [ 'redirect_cp_recipe_category_archive' ], 'recipe', false ],
            'category archive, off'            => [ [], 'category', false ],
            'category archive, on'             => [ [ 'redirect_cp_recipe_category_archive' ], 'category', $category ],
            'category archive, disabled'       => [ [ 'redirect_cp_recipe_category_archive', 'disable_cp_recipe_category_archive' ], 'category', false ],
            'category archive, archive option' => [ [ 'redirect_cp_recipe_archive' ], 'category', false ],
            'another page'                     => [ [ 'redirect_cp_recipe_archive', 'redirect_cp_recipe_category_archive' ], 'none', false ],
        ];
    }

    /**
     * @dataProvider archives_not_redirected
     * @param string $flag Test global to set.
     */
    public function test_searches_and_feeds_are_not_redirected( $flag ) {
        $this->set_up_archive( [ 'redirect_cp_recipe_archive' ], 'recipe' );
        $GLOBALS[ $flag ] = true;

        $this->assertFalse( Cooked_Post_Types::archive_redirect_url() );
    }

    public static function archives_not_redirected() {
        return [
            'search' => [ '_cooked_test_is_search' ],
            'feed'   => [ '_cooked_test_is_feed' ],
        ];
    }

    public function test_archives_are_not_redirected_without_a_published_browse_page() {
        $this->set_up_archive( [ 'redirect_cp_recipe_archive' ], 'recipe' );

        $GLOBALS['_cooked_test_posts'][50] = (object) [
            'ID'          => 50,
            'post_status' => 'draft',
        ];
        $this->assertFalse( Cooked_Post_Types::archive_redirect_url() );

        unset( $GLOBALS['_cooked_settings']['browse_page'] );
        $this->assertFalse( Cooked_Post_Types::archive_redirect_url() );
    }

    public function test_category_archive_can_be_disabled() {
        $this->set_up_archive( [], 'category' );
        $this->assertFalse( Cooked_Post_Types::is_disabled_category_archive() );

        $this->set_up_archive( [ 'disable_cp_recipe_category_archive' ], 'category' );
        $this->assertTrue( Cooked_Post_Types::is_disabled_category_archive() );

        // The Browse page filtered by a category is a page, not a category archive.
        $this->set_up_archive( [ 'disable_cp_recipe_category_archive' ], 'none' );
        $this->assertFalse( Cooked_Post_Types::is_disabled_category_archive() );
    }

    public function test_browse_page_title_changes_only_outside_menus() {
        $saved = $GLOBALS['_cooked_test_filters'] ?? [];

        $GLOBALS['_cooked_test_filters'] = [];
        $GLOBALS['_cooked_settings']     = [ 'browse_page' => 50 ];
        $GLOBALS['_cooked_test_is_page'] = true;
        $GLOBALS['_cooked_test_terms']   = [
            (object) [
                'term_id'  => 3,
                'slug'     => 'soup',
                'name'     => 'Soup',
                'taxonomy' => 'cp_recipe_category',
            ],
        ];
        $GLOBALS['wp_query']             = (object) [ 'query' => [ 'cp_recipe_category' => 'soup' ] ];

        new Cooked_Post_Types();

        // An empty menu location stops here, without the hooks for the menu's items.
        apply_filters( 'pre_wp_nav_menu', null, (object) [] );
        $this->assertSame( 'Soup', apply_filters( 'the_title', 'Recipes', 50 ) );

        $pairs = [
            'pre_wp_setup_nav_menu_item' => 'wp_setup_nav_menu_item',
            'wp_nav_menu_objects'        => 'wp_nav_menu_items',
            'wp_list_pages_excludes'     => 'wp_list_pages',
        ];

        foreach ( $pairs as $start => $end ) {
            $this->assertSame( [ 'value' ], apply_filters( $start, [ 'value' ] ) );
            $this->assertSame( 'Recipes', apply_filters( 'the_title', 'Recipes', 50 ), $start );

            $this->assertSame( 'value', apply_filters( $end, 'value' ) );
            $this->assertSame( 'Soup', apply_filters( 'the_title', 'Recipes', 50 ), $end );
        }

        $GLOBALS['_cooked_test_filters'] = $saved;
        unset( $GLOBALS['_cooked_test_is_page'], $GLOBALS['_cooked_test_terms'], $GLOBALS['wp_query'] );
    }

    /**
     * @param string[] $advanced Options that are on.
     * @param string   $archive  category, recipe or none.
     */
    private function set_up_archive( $advanced, $archive ) {
        $GLOBALS['_cooked_settings'] = [
            'advanced'    => $advanced,
            'browse_page' => 50,
        ];

        $GLOBALS['_cooked_test_is_tax']               = 'category' === $archive ? 'cp_recipe_category' : null;
        $GLOBALS['_cooked_test_is_post_type_archive'] = 'recipe' === $archive ? 'cp_recipe' : null;
        $GLOBALS['_cooked_test_queried_object_id']    = 'category' === $archive ? 7 : 0;
    }
}
