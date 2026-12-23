<?php
/**
 * Tests for the Site Health test of template copies.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Admin\SiteHealth;

class SiteHealthTest extends FilterTestCase {

    /** @var string */
    private $root;

    protected function setUp(): void {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/cooked-health-' . uniqid();
        mkdir( $this->root . '/child/cooked', 0777, true );
        $GLOBALS['_cooked_test_theme_dirs'] = [ $this->root . '/child' ];
    }

    protected function tearDown(): void {
        foreach ( [ '/child/cooked/*', '/child/*.php', '/child/cooked', '/*', '' ] as $pattern ) {
            foreach ( glob( $this->root . $pattern ) as $path ) {
                is_dir( $path ) ? rmdir( $path ) : unlink( $path );
            }
        }
        unset( $GLOBALS['_cooked_test_theme_dirs'] );
        parent::tearDown();
    }

    private function add_copy( $path, $version_line ) {
        file_put_contents( $this->root . '/child/' . $path, "<?php\n/**\n * A copy\n *\n$version_line\n */\n" );
    }

    private function result() {
        return ( new SiteHealth() )->test_templates();
    }

    public function test_the_test_is_added_next_to_the_others() {
        $tests = ( new SiteHealth() )->add_test( [ 'direct' => [ 'other' => [] ], 'async' => [] ] );

        $this->assertSame( [ 'other', 'cooked_templates' ], array_keys( $tests['direct'] ) );
        $this->assertTrue( is_callable( $tests['direct']['cooked_templates']['test'] ) );
    }

    public function test_every_template_has_a_version() {
        foreach ( glob( COOKED_DIR . 'templates/front/*.php' ) as $file ) {
            $this->assertMatchesRegularExpression( '/^ \* @version +\d+\.\d+\.\d+$/m', file_get_contents( $file, false, null, 0, 8192 ), basename( $file ) );
        }
    }

    public function test_a_theme_without_copies_passes() {
        $this->assertSame( 'good', $this->result()['status'] );
    }

    /**
     * @dataProvider current_versions
     */
    public function test_a_current_copy_passes( $version_line ) {
        $this->add_copy( 'cooked/recipe.php', $version_line );
        $this->assertSame( 'good', $this->result()['status'] );
    }

    public static function current_versions() {
        return [
            'equal'         => [ ' * @version     2.0.0' ],
            'newer'         => [ ' * @version 2.1.0' ],
            'windows lines' => [ " * @version 2.0.0\r" ],
        ];
    }

    /**
     * @dataProvider outdated_versions
     */
    public function test_an_outdated_copy_is_listed( $version_line, $expected ) {
        $this->add_copy( 'cooked/recipe.php', $version_line );
        $result = $this->result();

        $this->assertSame( 'recommended', $result['status'] );
        $this->assertStringContainsString( '<code>child/cooked/recipe.php</code> ' . $expected, $result['description'] );
        $this->assertSame( 1, substr_count( $result['description'], '<li>' ) );
    }

    public static function outdated_versions() {
        return [
            'older'        => [ ' * @version 1.9.10', 'has version 1.9.10.' ],
            'pre-release'  => [ ' * @version 2.0.0-beta1', 'has version 2.0.0-beta1.' ],
            'missing'      => [ ' * @since 2.0.0', 'has no version.' ],
            'not a number' => [ ' * @version latest', 'has no version.' ],
        ];
    }

    public function test_an_old_copy_in_the_root_folder_is_listed_only_while_it_is_used() {
        $this->add_copy( 'recipe-list.php', '' );
        $this->assertStringContainsString( '<code>child/recipe-list.php</code> has no version.', $this->result()['description'] );

        $this->add_copy( 'cooked/recipe-list.php', ' * @version 2.0.0' );
        $this->assertSame( 'good', $this->result()['status'] );
    }

    public function test_the_filter_adds_templates() {
        $this->add_copy( 'cooked/extra.php', ' * @version 1.0.0' );
        $this->assertSame( 'good', $this->result()['status'] );

        $result = $this->with_filter(
            'cooked_overridable_templates',
            function ( $templates ) {
                $templates['extra.php'] = COOKED_DIR . 'templates/front/recipe.php';
                return $templates;
            },
            function () {
                return $this->result();
            }
        );
        $this->assertStringContainsString( '<code>child/cooked/extra.php</code> has version 1.0.0.', $result['description'] );
    }
}
