<?php

class PluginTest extends FilterTestCase {

    /** @dataProvider active_plugin_lists */
    public function test_finds_plugins_active_on_the_site_or_the_network( $active, $network, $multisite, $expected ) {
        $GLOBALS['_cooked_test_options']['active_plugins']               = $active;
        $GLOBALS['_cooked_test_site_options']['active_sitewide_plugins'] = $network;
        $GLOBALS['_cooked_test_is_multisite']                            = $multisite;

        try {
            $method = new ReflectionMethod( \Cooked\Plugin::class, 'is_plugin_active' );
            if ( PHP_VERSION_ID < 80100 ) {
                $method->setAccessible( true );
            }

            $this->assertSame( $expected, $method->invoke( null, 'wordpress-seo/wp-seo.php' ) );
        } finally {
            unset( $GLOBALS['_cooked_test_options']['active_plugins'], $GLOBALS['_cooked_test_site_options'], $GLOBALS['_cooked_test_is_multisite'] );
        }
    }

    public static function active_plugin_lists() {
        $yoast = 'wordpress-seo/wp-seo.php';

        return [
            'active on the site'     => [ [ $yoast ], [], false, true ],
            'not active'             => [ [], [], false, false ],
            'list missing'           => [ null, [], false, false ],
            'list is text'           => [ 'broken', [], false, false ],
            'active for the network' => [ [], [ $yoast => 1 ], true, true ],
            'network list is text'   => [ [], 'broken', true, false ],
            'not a multisite'        => [ [], [ $yoast => 1 ], false, false ],
        ];
    }

    /** @dataProvider own_translations */
    public function test_a_sites_own_translation_follows_the_locale_filter( $locale, $has_bundled ) {
        $own = WP_LANG_DIR . '/plugins/cooked-' . $locale . '.mo';
        if ( ! is_dir( dirname( $own ) ) ) {
            mkdir( dirname( $own ), 0777, true );
        }
        touch( $own );
        $GLOBALS['_cooked_test_loaded_mofiles'] = [];
        add_filter(
            'plugin_locale',
            static function ( $current, $domain ) use ( $locale ) {
                return 'cooked' === $domain ? $locale : $current;
            },
            10,
            2
        );

        try {
            ( new ReflectionClass( \Cooked\Plugin::class ) )->newInstanceWithoutConstructor()->load_textdomain();
            $loaded = $GLOBALS['_cooked_test_loaded_mofiles'];
        } finally {
            unlink( $own );
            unset( $GLOBALS['_cooked_test_loaded_mofiles'] );
        }

        $this->assertSame( $has_bundled ? [ $own, COOKED_DIR . 'languages/cooked-' . $locale . '.mo' ] : [ $own ], $loaded );
    }

    public static function own_translations() {
        return [
            'also bundled' => [ 'de_DE', true ],
            'not bundled'  => [ 'es_ES', false ],
        ];
    }
}
