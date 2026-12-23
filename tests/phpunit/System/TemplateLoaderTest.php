<?php
/**
 * Tests for template copies in a theme.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\System\TemplateLoader;

class TemplateLoaderTest extends FilterTestCase {

    /** @var string */
    private $root;

    protected function setUp(): void {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/cooked-templates-' . uniqid();
        mkdir( $this->root . '/child/cooked', 0777, true );
        mkdir( $this->root . '/parent/cooked', 0777, true );
        $GLOBALS['_cooked_test_theme_dirs'] = [ $this->root . '/child', $this->root . '/parent' ];
    }

    protected function tearDown(): void {
        foreach ( [ '/*/cooked/*', '/*/*.php', '/*/cooked', '/*', '' ] as $pattern ) {
            foreach ( glob( $this->root . $pattern ) as $path ) {
                is_dir( $path ) ? rmdir( $path ) : unlink( $path );
            }
        }
        unset( $GLOBALS['_cooked_test_theme_dirs'], $GLOBALS['recipe_settings'] );
        parent::tearDown();
    }

    private function add_copy( $path, $content = '' ) {
        file_put_contents( $this->root . '/' . $path, $content );
        return $this->root . '/' . $path;
    }

    private function locate( $name ) {
        return TemplateLoader::locate( $name, COOKED_DIR . 'templates/front/' . $name );
    }

    public function test_the_child_theme_wins_over_the_parent_and_the_plugin() {
        $this->assertSame( COOKED_DIR . 'templates/front/recipe.php', $this->locate( 'recipe.php' ) );

        $parent = $this->add_copy( 'parent/cooked/recipe.php' );
        $this->assertSame( $parent, $this->locate( 'recipe.php' ) );

        $child = $this->add_copy( 'child/cooked/recipe.php' );
        $this->assertSame( $child, $this->locate( 'recipe.php' ) );
    }

    public function test_an_old_copy_in_the_root_folder_loads_after_the_new_folder() {
        $old = $this->add_copy( 'child/recipe-list.php' );
        $this->assertSame( $old, $this->locate( 'recipe-list.php' ) );

        $new = $this->add_copy( 'parent/cooked/recipe-list.php' );
        $this->assertSame( $new, $this->locate( 'recipe-list.php' ) );
    }

    /**
     * @dataProvider templates_new_to_themes
     */
    public function test_a_theme_file_with_the_same_name_is_not_a_copy( $name ) {
        $this->add_copy( 'child/' . $name );
        $this->add_copy( 'parent/' . $name );

        $this->assertSame( COOKED_DIR . 'templates/front/' . $name, $this->locate( $name ) );
    }

    public static function templates_new_to_themes() {
        $cases = [];
        foreach ( glob( dirname( __DIR__, 3 ) . '/templates/front/*.php' ) as $file ) {
            if ( 'recipe-list.php' !== basename( $file ) ) {
                $cases[ basename( $file ) ] = [ basename( $file ) ];
            }
        }
        return $cases;
    }

    public function test_the_filter_can_choose_another_file() {
        $copy  = $this->add_copy( 'child/cooked/recipe.php' );
        $other = $this->add_copy( 'parent/other.php' );
        $args  = [];

        $file = $this->with_filter(
            'cooked_locate_template',
            function ( ...$passed ) use ( $other, &$args ) {
                $args = $passed;
                return $other;
            },
            function () {
                return $this->locate( 'recipe.php' );
            }
        );

        $this->assertSame( $other, $file );
        $this->assertSame( [ $copy, 'recipe.php', COOKED_DIR . 'templates/front/recipe.php' ], $args );
    }

    public function test_a_filtered_file_that_does_not_exist_is_ignored() {
        foreach ( [ $this->root . '/missing.php', '', false, null ] as $value ) {
            $file = $this->with_filter(
                'cooked_locate_template',
                function () use ( $value ) {
                    return $value;
                },
                function () {
                    return $this->locate( 'recipe.php' );
                }
            );
            $this->assertSame( COOKED_DIR . 'templates/front/recipe.php', $file );
        }
    }

    public function test_the_label_inside_the_nutrition_tiles_can_be_a_copy() {
        $this->add_copy( 'child/cooked/nutrition-label.php', '<p>Copy with <?php echo esc_html( $nutrition_label["headline"][0]["value"] ); ?></p>' );
        $GLOBALS['recipe_settings'] = [ 'nutrition' => [ 'calories' => '851' ] ];
        $shortcodes                 = new Cooked_Shortcodes();

        $this->assertSame( '<p>Copy with 851</p>', $shortcodes->cooked_nutrition_shortcode( [] ) );

        $tiles = $shortcodes->cooked_nutrition_shortcode( [ 'style' => 'tiles' ] );
        $this->assertStringContainsString( 'cooked-nutrition-tiles', $tiles );
        $this->assertStringContainsString( '<p>Copy with 851</p>', $tiles );
    }

    public function test_a_copied_card_gets_the_list_attributes() {
        $this->add_copy( 'child/cooked/recipe-single.php', '<?php echo esc_html( $args["hide_excerpt"] );' );

        $card = $this->capture_output(
            function () {
                Cooked_Recipes::list_style_grid( [ 'hide_excerpt' => 'yes' ] );
            }
        );
        $this->assertSame( 'yes', $card );
    }
}
