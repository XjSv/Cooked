<?php

class UsersMetaTest extends FilterTestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_blog_id'] );
        parent::tearDown();
    }

    public function test_update_meta_drops_session_keys() {
        $saved = Cooked_Users::update_meta(
            5,
            [
                'profile_photo_id'  => 9,
                'favorites'         => [ 2, 3 ],
                'bio'               => 'chef',
                'id'                => 5,
                'user_nicename'     => 'admin',
                'name'              => 'Admin',
                'profile_photo'     => '<img>',
                'profile_photo_src' => 'http://example.com/a.jpg',
                'raw'               => (object) [ 'user_pass' => 'hash' ],
                'recipes'           => [ 1 ],
            ]
        );

        $expected = [
            'profile_photo_id' => 9,
            'favorites'        => [ 2, 3 ],
            'bio'              => 'chef',
        ];

        $this->assertSame( $expected, $saved );
        $this->assertSame( $expected, get_user_meta( 5, 'cooked_user_meta', true ) );
    }

    public function test_the_first_site_keeps_the_original_key() {
        $this->assertSame( 'cooked_user_meta', Cooked_Users::meta_key() );
    }

    public function test_sites_keep_their_own_user_data() {
        Cooked_Users::update_meta( 5, [ 'favorites' => [ 1 ] ] );

        $GLOBALS['_cooked_test_blog_id'] = 2;
        $this->assertSame( 'wp_2_cooked_user_meta', Cooked_Users::meta_key() );
        $this->assertArrayNotHasKey( 'favorites', Cooked_Users::get( 5 ) );
        Cooked_Users::update_meta( 5, [ 'favorites' => [ 2 ] ] );
        $this->assertSame( [ 2 ], Cooked_Users::get( 5 )['favorites'] );

        $GLOBALS['_cooked_test_blog_id'] = 1;
        $this->assertSame( [ 1 ], Cooked_Users::get( 5 )['favorites'] );
    }

    public function profile_photo_files() {
        return [
            'photo'               => [ 'cooked/images/users/cooked_user_5.jpg', true ],
            'second photo'        => [ 'cooked/images/users/cooked_user_5-1.png', true ],
            'scaled photo'        => [ 'cooked/images/users/cooked_user_5-scaled.jpg', true ],
            'absolute path'       => [ '/var/www/uploads/cooked/images/users/cooked_user_5.jpg', true ],
            'another user'        => [ 'cooked/images/users/cooked_user_51.jpg', false ],
            'media library image' => [ '2026/12/cooked_user_5.jpg', false ],
            'similar folder'      => [ 'my-cooked/images/users/cooked_user_5.jpg', false ],
            'no attachment'       => [ null, false ],
        ];
    }

    /**
     * @dataProvider profile_photo_files
     */
    public function test_is_profile_photo_of( $file, $expected ) {
        if ( null !== $file ) {
            $GLOBALS['_cooked_test_post_meta'][9]['_wp_attached_file'] = $file;
        }

        $this->assertSame( $expected, Cooked_Users::is_profile_photo_of( 9, 5 ) );
    }
}
