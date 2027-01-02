<?php

use PHPUnit\Framework\TestCase;

class RolesTest extends TestCase {

    protected function tearDown(): void {
        unset(
            $GLOBALS['_cooked_test_roles'],
            $GLOBALS['_cooked_test_userdata'],
            $GLOBALS['_cooked_test_super_admins'],
            $GLOBALS['_cooked_test_logged_in'],
            $GLOBALS['_cooked_test_filters']['cooked_recipe_editor_caps'],
            $GLOBALS['_cooked_test_filters']['cooked_recipe_editor_post_types']
        );
        $GLOBALS['_cooked_test_posts'] = [];
        parent::tearDown();
    }

    /**
     * An existing role (Recipe Editor by default) with the given capabilities.
     */
    private function existing_role( array $capabilities, $name = 'cooked_recipe_editor' ) {
        $role = new class( $capabilities ) {
            public $capabilities;

            public function __construct( $capabilities ) {
                $this->capabilities = $capabilities;
            }

            public function has_cap( $cap ) {
                return ! empty( $this->capabilities[ $cap ] );
            }

            public function add_cap( $cap, $grant = true ) {
                $this->capabilities[ $cap ] = $grant;
            }

            public function remove_cap( $cap ) {
                unset( $this->capabilities[ $cap ] );
            }
        };

        $GLOBALS['_cooked_test_roles'][ $name ] = $role;
        return $role;
    }

    private function filter_unfiltered_html( $grant ) {
        add_filter(
            'cooked_recipe_editor_caps',
            function ( $caps ) use ( $grant ) {
                $caps['unfiltered_html'] = $grant;
                return $caps;
            }
        );
    }

    public function test_filter_grants_unfiltered_html_to_an_existing_role() {
        $role = $this->existing_role( [ 'upload_files' => true ] );
        $this->filter_unfiltered_html( true );

        Cooked_Roles::add_roles();

        $this->assertSame( [ 'upload_files' => true, 'unfiltered_html' => true ], $role->capabilities );
    }

    public function test_filter_keeps_unfiltered_html_on_an_existing_role() {
        $role = $this->existing_role( [ 'unfiltered_html' => true ] );
        $this->filter_unfiltered_html( true );

        Cooked_Roles::add_roles();

        $this->assertSame( [ 'unfiltered_html' => true ], $role->capabilities );
    }

    public function test_unfiltered_html_is_removed_without_the_filter() {
        $role = $this->existing_role( [ 'upload_files' => true, 'unfiltered_html' => true ] );

        Cooked_Roles::add_roles();

        $this->assertSame( [ 'upload_files' => true ], $role->capabilities );
    }

    public function test_filter_returning_false_removes_unfiltered_html() {
        $role = $this->existing_role( [ 'unfiltered_html' => true ] );
        $this->filter_unfiltered_html( false );

        Cooked_Roles::add_roles();

        $this->assertSame( [], $role->capabilities );
    }

    public function test_a_new_role_can_edit_recipes() {
        Cooked_Roles::add_roles();

        $caps = $GLOBALS['_cooked_test_registered_roles']['cooked_recipe_editor']['caps'];
        foreach ( [ 'read', 'upload_files', 'edit_posts', 'edit_others_posts', 'publish_posts', 'delete_others_posts' ] as $cap ) {
            $this->assertNotEmpty( $caps[ $cap ], $cap );
        }
        $this->assertArrayNotHasKey( 'unfiltered_html', $caps );
    }

    public function test_the_update_repairs_a_role_that_cannot_edit_posts() {
        $role = $this->existing_role( [ 'upload_files' => true ] );

        $this->assertTrue( Cooked_Updates::run_tool( 'restore_recipe_editor_caps' ) );

        $this->assertSame( [ 'upload_files' => true ] + array_fill_keys( \Cooked\User\Roles::POST_CAPS, true ), $role->capabilities );
    }

    public function test_repairing_leaves_a_working_role_alone() {
        $role = $this->existing_role( [ 'edit_posts' => true ] );

        Cooked_Roles::restore_post_caps();

        $this->assertSame( [ 'edit_posts' => true ], $role->capabilities );
    }

    public function test_repairing_respects_the_filter() {
        $role   = $this->existing_role( [] );
        $denied = 'edit_others_posts';
        add_filter(
            'cooked_recipe_editor_caps',
            function ( $caps ) use ( &$denied ) {
                unset( $caps[ $denied ] );
                return $caps;
            }
        );

        Cooked_Roles::restore_post_caps();
        $this->assertTrue( $role->has_cap( 'edit_posts' ) );
        $this->assertFalse( $role->has_cap( 'edit_others_posts' ) );

        $role->capabilities = [];
        $denied             = 'edit_posts';
        Cooked_Roles::restore_post_caps();
        $this->assertSame( [], $role->capabilities );
    }

    /**
     * A user with these roles and capabilities.
     */
    private function user_with( $user_id, array $user_caps ) {
        $this->existing_role( array_fill_keys( \Cooked\User\Roles::POST_CAPS, true ) );
        $this->existing_role( [ 'edit_posts' => true ], 'author' );
        $this->existing_role( [ 'edit_others_posts' => true, 'delete_others_posts' => true, 'read_private_posts' => true ], 'editor' );

        $GLOBALS['_cooked_test_userdata'][ $user_id ] = (object) [
            'ID'    => $user_id,
            'roles' => array_values( array_intersect( [ 'cooked_recipe_editor', 'author', 'editor' ], $user_caps ) ),
            'caps'  => array_fill_keys( $user_caps, true ),
        ];
    }

    /**
     * What the limit makes of a check on another user's post, for a user with these roles and capabilities.
     */
    private function limited( array $user_caps, $post_type, $cap = 'edit_post', $needed = [ 'edit_others_posts', 'edit_published_posts' ] ) {
        $this->user_with( 7, $user_caps );
        $GLOBALS['_cooked_test_posts'] = [
            50 => (object) [ 'ID' => 50, 'post_type' => $post_type, 'post_parent' => 0 ],
            51 => (object) [ 'ID' => 51, 'post_type' => 'revision', 'post_parent' => 50 ],
        ];

        $caps = Cooked_Roles::limit_recipe_editor( $needed, $cap, 7, [ 50 ] );
        $this->assertSame( $caps, Cooked_Roles::limit_recipe_editor( $needed, $cap, 7, [ 51 ] ), 'revision' );
        return $caps;
    }

    public function test_a_recipe_editor_cannot_touch_the_posts_of_others() {
        $this->assertSame( [ 'do_not_allow' ], $this->limited( [ 'cooked_recipe_editor' ], 'post' ) );
        $this->assertSame( [ 'do_not_allow' ], $this->limited( [ 'cooked_recipe_editor', 'author' ], 'post' ) );
        $this->assertSame( [ 'do_not_allow' ], $this->limited( [ 'cooked_recipe_editor' ], 'post', 'delete_post', [ 'delete_others_posts' ] ) );
        $this->assertSame( [ 'do_not_allow' ], $this->limited( [ 'cooked_recipe_editor' ], 'post', 'read_post', [ 'read_private_posts' ] ) );
        $this->assertSame( [ 'do_not_allow' ], $this->limited( [ 'cooked_recipe_editor' ], 'wp_block' ) );
    }

    public function test_a_recipe_editor_keeps_recipes_media_and_own_posts() {
        $needed = [ 'edit_others_posts', 'edit_published_posts' ];
        $this->assertSame( $needed, $this->limited( [ 'cooked_recipe_editor' ], 'cp_recipe' ) );
        $this->assertSame( $needed, $this->limited( [ 'cooked_recipe_editor' ], 'attachment' ) );
        $this->assertSame( [ 'edit_published_posts' ], $this->limited( [ 'cooked_recipe_editor' ], 'post', 'edit_post', [ 'edit_published_posts' ] ) );
    }

    public function test_access_from_elsewhere_is_not_limited() {
        $needed = [ 'edit_others_posts', 'edit_published_posts' ];
        $this->assertSame( $needed, $this->limited( [ 'editor' ], 'post' ) );
        $this->assertSame( $needed, $this->limited( [ 'cooked_recipe_editor', 'editor' ], 'post' ) );
        $this->assertSame( $needed, $this->limited( [ 'cooked_recipe_editor', 'edit_others_posts' ], 'post' ) );

        $GLOBALS['_cooked_test_super_admins'] = [ 7 ];
        $this->assertSame( $needed, $this->limited( [ 'cooked_recipe_editor' ], 'post' ) );
    }

    public function test_a_filter_can_allow_more_post_types() {
        add_filter(
            'cooked_recipe_editor_post_types',
            function ( $post_types ) {
                $post_types[] = 'post';
                return $post_types;
            }
        );

        $this->assertSame( [ 'edit_others_posts', 'edit_published_posts' ], $this->limited( [ 'cooked_recipe_editor' ], 'post' ) );
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor' ], 'post' ) );
    }

    /**
     * The author stored when the current user, who has ID 1, saves a post as user 9.
     */
    private function saved_author( array $user_caps, $post_type, $post_id = 0 ) {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_test_posts']     = [
            50 => (object) [ 'ID' => 50, 'post_type' => $post_type, 'post_author' => '1' ],
            51 => (object) [ 'ID' => 51, 'post_type' => $post_type, 'post_author' => '9' ],
        ];
        $this->user_with( 1, $user_caps );

        $data  = [ 'post_type' => $post_type, 'post_author' => 9, 'post_title' => 'Title' ];
        $saved = Cooked_Roles::limit_post_author( $data, [ 'ID' => $post_id ] );
        $this->assertSame( 'Title', $saved['post_title'] );
        return $saved['post_author'];
    }

    public function test_a_recipe_editor_cannot_save_posts_under_another_name() {
        $this->assertSame( 1, $this->saved_author( [ 'cooked_recipe_editor' ], 'post' ) );
        $this->assertSame( 1, $this->saved_author( [ 'cooked_recipe_editor', 'author' ], 'post' ) );
        $this->assertSame( 1, $this->saved_author( [ 'cooked_recipe_editor' ], 'post', 50 ) );
    }

    public function test_other_saves_keep_the_requested_author() {
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor' ], 'cp_recipe' ) );
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor' ], 'cp_recipe', 50 ) );
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor' ], 'post', 51 ), 'author not changed' );
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor' ], 'page' ), 'own capabilities' );
        $this->assertSame( 9, $this->saved_author( [ 'author' ], 'post' ) );
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor', 'editor' ], 'post' ) );
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor', 'edit_others_posts' ], 'post' ) );

        $GLOBALS['_cooked_test_super_admins'] = [ 1 ];
        $this->assertSame( 9, $this->saved_author( [ 'cooked_recipe_editor' ], 'post' ) );
    }
}
