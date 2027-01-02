<?php

class ProCompatTest extends FilterTestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_is_multisite'] );
        parent::tearDown();
    }

    public function test_the_update_link_opens_the_network_plugins_screen_on_a_network() {
        $notice = [ new \Cooked\Admin\ProCompat(), 'outdated_notice' ];

        $this->assertStringContainsString( 'http://example.com/wp-admin/plugins.php?plugin_status=upgrade', $this->capture_output( $notice ) );

        $GLOBALS['_cooked_test_is_multisite'] = true;
        $this->assertStringContainsString( 'http://example.com/wp-admin/network/plugins.php?plugin_status=upgrade', $this->capture_output( $notice ) );
    }
}
