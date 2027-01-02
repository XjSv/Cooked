<?php

use PHPUnit\Framework\TestCase;

class TemplateGuardTest extends TestCase {

    public static function template_provider() {
        return self::php_files( 'templates' );
    }

    public static function source_provider() {
        return self::php_files( 'src' );
    }

    private static function php_files( $directory ) {
        $root  = dirname( __DIR__, 3 ) . '/' . $directory;
        $files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
        $cases = [];

        foreach ( $files as $file ) {
            if ( 'php' === $file->getExtension() ) {
                $cases[ substr( $file->getPathname(), strlen( $root ) + 1 ) ] = [ $file->getPathname() ];
            }
        }

        ksort( $cases );
        return $cases;
    }

    /**
     * @dataProvider template_provider
     */
    public function test_template_exits_when_loaded_directly( $path ) {
        $code = '';

        foreach ( token_get_all( file_get_contents( $path ) ) as $token ) {
            if ( is_array( $token ) && in_array( $token[0], [ T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
                continue;
            }
            $code .= is_array( $token ) ? $token[1] : $token;
            if ( ';' === $token ) {
                break;
            }
        }

        $this->assertSame( "defined('ABSPATH')||exit;", $code, 'First statement must be the ABSPATH guard.' );
    }

    /**
     * @dataProvider source_provider
     */
    public function test_source_file_exits_when_loaded_directly( $path ) {
        $code = '';

        foreach ( token_get_all( file_get_contents( $path ) ) as $token ) {
            if ( is_array( $token ) && in_array( $token[0], [ T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
                continue;
            }
            $code .= is_array( $token ) ? $token[1] : $token;
        }

        $this->assertMatchesRegularExpression(
            "/^(namespace[^;]+;)?(use[^;]+;)*(if\(!defined\('ABSPATH'\)\)\{exit;\}|defined\('ABSPATH'\)\|\|exit;)/",
            $code,
            'The ABSPATH guard must come before any other code.'
        );
    }
}
