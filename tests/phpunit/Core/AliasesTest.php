<?php

use PHPUnit\Framework\TestCase;

class AliasesTest extends TestCase {

    public function test_old_names_exist_without_autoloading() {
        $this->assertTrue( class_exists( 'Cooked_Plugin', false ) );
        $this->assertTrue( class_exists( 'Cooked_Recipes', false ) );
    }

    public function test_an_old_name_that_is_already_declared_is_left_alone() {
        $code = 'define( "ABSPATH", "/" );'
            . 'class WP_Widget {}'
            . 'class Cooked_Widgets {}'
            . 'require ' . var_export( COOKED_DIR . 'vendor/autoload.php', true ) . ';'
            . 'require ' . var_export( COOKED_DIR . 'src/aliases.php', true ) . ';'
            . 'echo ( new ReflectionClass( "Cooked_Widgets" ) )->getName(), " ", ( new ReflectionClass( "Cooked_Plugin" ) )->getName();';

        exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d log_errors=0 -d error_reporting=-1 -r ' . escapeshellarg( $code ) . ' 2>&1', $output, $status );

        $this->assertSame( 'Cooked_Widgets Cooked\Plugin', implode( "\n", $output ) );
        $this->assertSame( 0, $status );
    }

    public function test_the_removed_title_search_method_is_a_deprecated_stub() {
        $GLOBALS['_cooked_test_deprecated_functions'] = [];

        Cooked_Recipes::cooked_pre_get_posts( new WP_Query() );

        $this->assertSame( [ [ 'Cooked_Recipes::cooked_pre_get_posts', '2.0.0', '' ] ], $GLOBALS['_cooked_test_deprecated_functions'] );
    }
}
