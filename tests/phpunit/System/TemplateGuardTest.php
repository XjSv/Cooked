<?php

use PHPUnit\Framework\TestCase;

class TemplateGuardTest extends TestCase {

    public static function template_provider() {
        $root  = dirname( __DIR__, 3 ) . '/templates';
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
}
