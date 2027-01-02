<?php
/**
 * Tests for the update that moves recipe layouts to templates.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Recipe\Templates;

class TemplateMigrationTest extends FilterTestCase {

    const TOOL = 'move_recipe_layouts_to_templates';

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_posts']     = [];
        $GLOBALS['_cooked_test_post_meta'] = [];
        $GLOBALS['_cooked_test_get_posts'] = [];

        $GLOBALS['_cooked_test_get_col'] = function () {
            return array_map( 'strval', array_keys( array_filter(
                $GLOBALS['_cooked_test_posts'],
                function ( $post ) {
                    return 'cp_recipe' === $post->post_type && ! isset( $GLOBALS['_cooked_test_post_meta'][ $post->ID ][ Templates::META_KEY ] );
                }
            ) ) );
        };
        $GLOBALS['_cooked_test_on_insert_post'] = function ( $template ) {
            return $this->add_post( 900 + count( $GLOBALS['_cooked_test_get_posts'] ), Templates::POST_TYPE, $template['post_title'], $template['post_content'] );
        };
        $GLOBALS['_cooked_test_on_update_post'] = static function ( $template ) {
            $GLOBALS['_cooked_test_posts'][ $template['ID'] ]->post_content = $template['post_content'];
        };
    }

    protected function tearDown(): void {
        $GLOBALS['_cooked_test_posts']     = [];
        $GLOBALS['_cooked_test_post_meta'] = [];
        unset(
            $GLOBALS['_cooked_test_get_posts'],
            $GLOBALS['_cooked_test_get_col'],
            $GLOBALS['_cooked_test_on_insert_post'],
            $GLOBALS['_cooked_test_on_update_post'],
            $GLOBALS['_cooked_test_insert_post_fails'],
            $GLOBALS['_cooked_test_update_post_meta_fails'],
            $GLOBALS['_cooked_test_locked_options']
        );
        $GLOBALS['wpdb']->last_error = '';
        parent::tearDown();
    }

    private function add_post( $id, $type, $title, $content = '' ) {
        $post               = new WP_Post();
        $post->ID           = $id;
        $post->post_type    = $type;
        $post->post_status  = 'publish';
        $post->post_title   = $title;
        $post->post_name    = strtolower( str_replace( ' ', '-', $title ) );
        $post->post_content = $content;

        $GLOBALS['_cooked_test_posts'][ $id ] = $post;
        if ( Templates::POST_TYPE === $type ) {
            $GLOBALS['_cooked_test_get_posts'][] = $post;
        }

        return $id;
    }

    // Recipes by ID, each with its stored layout, or null for settings without one.
    private function add_recipes( $layouts ) {
        foreach ( $layouts as $id => $layout ) {
            $this->add_post( $id, 'cp_recipe', 'Recipe ' . $id );
            $GLOBALS['_cooked_test_post_meta'][ $id ]['_recipe_settings'] = [ 'cooked_version' => '1.18.1' ] + ( null === $layout ? [] : [ 'content' => $layout ] );
        }
    }

    private function migrate() {
        $this->assertTrue( Cooked_Updates::run_tool( self::TOOL ) );
    }

    private function followed() {
        return array_filter( array_map(
            function ( $meta ) {
                return $meta[ Templates::META_KEY ] ?? null;
            },
            $GLOBALS['_cooked_test_post_meta']
        ) );
    }

    private function saved_layouts() {
        return array_column( $GLOBALS['_cooked_test_get_posts'], 'post_content', 'post_name' );
    }

    public function test_every_recipe_follows_a_template_with_its_layout() {
        $this->add_recipes(
            [
                1 => '[cooked-image]',
                2 => '[cooked-notes]',
                3 => '[cooked-gallery]',
                4 => '[cooked-gallery]',
                5 => '[cooked-notes]',
                6 => '[cooked-notes]',
                7 => Cooked_Recipes::default_content(),
                8 => null,
                9 => '',
            ]
        );

        $this->migrate();

        $this->assertSame(
            [ 1 => 'recipe-1', 2 => 'layout-1', 3 => 'layout-2', 4 => 'layout-2', 5 => 'layout-1', 6 => 'layout-1', 7 => 'classic', 8 => 'classic', 9 => 'custom' ],
            $this->followed()
        );
        $this->assertSame( [ 'layout-1' => '[cooked-notes]', 'layout-2' => '[cooked-gallery]', 'recipe-1' => '[cooked-image]' ], $this->saved_layouts() );
        $this->assertSame( 'classic', get_option( Templates::SITE_OPTION ) );
        $this->assertSame( '[cooked-image]', get_post_meta( 1, '_recipe_settings', true )['content'] );
    }

    /**
     * @dataProvider defaults_before_2_0
     */
    public function test_recipes_with_the_default_layout_of_an_older_version_get_their_own_template( $layout ) {
        $this->add_recipes( [ 1 => $layout, 2 => $layout, 3 => '[cooked-image]' ] );

        $this->update_from_1_x( [] );

        $this->assertSame( [ 1 => 'layout-1', 2 => 'layout-1', 3 => 'recipe-3' ], $this->followed() );
        $with_rest_time = str_replace( 'prep_time,cook_time', 'prep_time,rest_time,cook_time', $layout );
        $this->assertSame( [ 'layout-1' => $with_rest_time, 'recipe-3' => '[cooked-image]' ], $this->saved_layouts() );
        $this->assertSame( 'classic', get_option( Templates::SITE_OPTION ) );
    }

    public function defaults_before_2_0() {
        $start = '<p>[cooked-info left="author,taxonomies,difficulty" right="print,fullscreen"]</p><p>[cooked-excerpt]</p><p>[cooked-image]</p><p>[cooked-info left="servings" right="prep_time,cook_time,total_time"]</p>';

        return [
            '1.7'  => [ $start . '<p>[cooked-ingredients]</p><p>[cooked-directions]</p><p>[cooked-gallery]</p>' ],
            '1.8'  => [ $start . '<p>[cooked-ingredients]</p><p>[cooked-directions]</p><p>[cooked-notes show_header=true]</p><p>[cooked-gallery]</p>' ],
            '1.18' => [ $start . '<p>[cooked-info left="allergens"]</p><p>[cooked-ingredients]</p><p>[cooked-directions]</p><p>[cooked-notes show_header=true]</p><p>[cooked-gallery]</p>' ],
            'Pro'  => [ '<p>[cooked-info left="author,print,fullscreen" right="rating,difficulty,favorite"]</p><p>[cooked-excerpt]</p><p>[cooked-sharing]</p><p>[cooked-image]</p><p>[cooked-info left="servings" right="prep_time,cook_time,total_time"]</p><p>[cooked-info left="allergens"]</p><p>[cooked-ingredients]</p><p>[cooked-directions]</p><p>[cooked-notes show_header=true]</p><p>[cooked-gallery]</p><p>[cooked-info include="taxonomies"]</p>' ],
        ];
    }

    /**
     * @dataProvider layout_pairs
     */
    public function test_which_layouts_are_the_same( $first, $second, $same ) {
        $this->add_recipes( [ 1 => $first, 2 => $second ] );

        $this->migrate();

        $this->assertCount( $same ? 1 : 2, $this->saved_layouts() );
    }

    public function layout_pairs() {
        return [
            'paragraph tags'      => [ '<p>[cooked-image]</p><p>[cooked-notes]</p>', "[cooked-image]\n\n[cooked-notes]", true ],
            'line endings'        => [ "One\r\nTwo", "One\nTwo", true ],
            'space between tags'  => [ '<h2>[cooked-image]</h2> [cooked-notes]', "<h2>[cooked-image]</h2>\n[cooked-notes]\n", true ],
            'paragraphs of text'  => [ '<p>One</p><p>Two</p>', "One\n\nTwo", true ],
            'text on one line'    => [ '<p>One</p><p>Two</p>', 'One Two', false ],
            'paragraph style'     => [ '<p style="color:red">[cooked-image]</p>', '<p>[cooked-image]</p>', false ],
            'shortcode option'    => [ '[cooked-notes show_header=true]', '[cooked-notes]', false ],
            'order of options'    => [ '[cooked-info left="servings,print"]', '[cooked-info left="print,servings"]', false ],
            'order of shortcodes' => [ '[cooked-image][cooked-notes]', '[cooked-notes][cooked-image]', false ],
        ];
    }

    public function test_the_most_used_variant_of_a_layout_becomes_the_template() {
        $this->add_recipes( [ 1 => '<p>[cooked-image]</p>', 2 => '[cooked-image]', 3 => '[cooked-image]' ] );

        $this->migrate();

        $this->assertSame( [ 'layout-1' => '[cooked-image]' ], $this->saved_layouts() );
    }

    public function test_the_saved_default_becomes_the_site_template() {
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'default_content' => '<p>[cooked-info left=\"print\"]</p>' ];
        $this->add_recipes( [ 1 => '[cooked-info left="print"]', 2 => null, 3 => Cooked_Recipes::default_content() ] );

        $this->migrate();

        $this->assertSame( [ 'my-default' => '<p>[cooked-info left="print"]</p>' ], $this->saved_layouts() );
        $this->assertSame( 'my-default', get_option( Templates::SITE_OPTION ) );
        $this->assertSame( [ 1 => 'my-default', 2 => 'my-default', 3 => 'classic' ], $this->followed() );
    }

    /**
     * @dataProvider defaults_that_are_classic
     */
    public function test_classic_stays_the_site_template( $default_content ) {
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'default_content' => $default_content ];

        $this->migrate();

        $this->assertSame( [], $this->saved_layouts() );
        $this->assertSame( 'classic', get_option( Templates::SITE_OPTION ) );
    }

    public function defaults_that_are_classic() {
        return [
            'the current default' => [ str_replace( [ '<p>', '</p>' ], [ '', "\r\n" ], Cooked_Recipes::default_content() ) ],
            'empty'               => [ ' ' ],
            'not a string'        => [ [ 'broken' ] ],
        ];
    }

    public function test_recipes_and_settings_that_are_left_alone() {
        $this->add_recipes( [ 1 => '[cooked-image]', 2 => '[cooked-image]', 3 => '[cooked-image]' ] );
        $GLOBALS['_cooked_test_post_meta'][1]                         = [ '_cooked_other' => 'x' ];
        $GLOBALS['_cooked_test_post_meta'][2][ Templates::META_KEY ] = 'custom';
        $GLOBALS['_cooked_test_post_meta'][3][ Templates::META_KEY ] = 'holiday';
        $GLOBALS['_cooked_test_options'][ Templates::SITE_OPTION ]   = 'holiday';
        $GLOBALS['_cooked_test_options']['cooked_settings']          = [ 'default_content' => '[cooked-notes]' ];

        $this->migrate();

        $this->assertSame( [ 2 => 'custom', 3 => 'holiday' ], $this->followed() );
        $this->assertSame( [], $this->saved_layouts() );
        $this->assertSame( 'holiday', get_option( Templates::SITE_OPTION ) );
    }

    public function test_running_it_again_reuses_the_templates_and_their_numbers() {
        $this->add_recipes( [ 1 => '[cooked-image]', 2 => '[cooked-image]' ] );
        $this->migrate();

        $this->add_recipes( [ 3 => '<p>[cooked-image]</p>', 4 => '[cooked-notes]', 5 => '[cooked-notes]' ] );
        $this->migrate();

        $this->assertSame( [ 1 => 'layout-1', 2 => 'layout-1', 3 => 'layout-1', 4 => 'layout-2', 5 => 'layout-2' ], $this->followed() );
        $this->assertSame( [ 'layout-1', 'layout-2' ], array_keys( $this->saved_layouts() ) );
    }

    public function test_imported_recipes_follow_a_template_too() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '2.0.0';
        $this->add_recipes( [ 1 => '[cooked-image]', 2 => '[cooked-image]', 3 => null ] );

        new Cooked_Updates();
        do_action( 'import_end' );

        $this->assertSame( [ 1 => 'layout-1', 2 => 'layout-1', 3 => 'modern' ], $this->followed() );
        // A new site starts with Modern, and an import does not change that.
        $this->assertSame( 'modern', Templates::site_template()['key'] );
        $this->assertFalse( get_option( Templates::SITE_OPTION ) );
    }

    public function test_imported_layouts_get_the_rest_time_and_share_one_template() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '2.0.0';
        // With the rest time, this layout is the same as Classic.
        $before = str_replace( 'rest_time,', '', Cooked_Recipes::default_content() );
        $this->assertNotSame( Cooked_Recipes::default_content(), $before );
        new Cooked_Updates();

        $this->add_recipes( [ 1 => $before, 2 => $before ] );
        do_action( 'import_end' );
        $this->add_recipes( [ 3 => $before ] );
        do_action( 'import_end' );

        $this->assertSame( [ 1 => 'layout-1', 2 => 'layout-1', 3 => 'layout-1' ], $this->followed() );
        $this->assertSame( [ 'layout-1' => Cooked_Recipes::default_content() ], $this->saved_layouts() );
    }

    public function test_imported_recipes_follow_a_template_without_the_rest_time_that_has_their_layout() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '2.0.0';
        $layout = '[cooked-info left="prep_time,cook_time"]';
        $this->add_post( 900, Templates::POST_TYPE, 'Without rest', $layout );
        $this->add_recipes( [ 1 => $layout ] );

        new Cooked_Updates();
        do_action( 'import_end' );

        $this->assertSame( [ 1 => 'without-rest' ], $this->followed() );
        $this->assertSame( [ 'without-rest' => $layout ], $this->saved_layouts() );
    }

    public function test_recipes_imported_after_the_update_keep_the_units_dropdown() {
        $layout  = '[cooked-info left="servings" right="prep_time,cook_time"]';
        $updated = '[cooked-info left="servings,units_dropdown" right="prep_time,rest_time,cook_time"]';
        $this->add_recipes( [ 1 => $layout, 2 => $layout ] );
        $this->update_from_1_x( [ 'enable_measurement_switcher' ] );
        $this->assertSame( [ 'layout-1' => $updated ], $this->saved_layouts() );

        new Cooked_Updates();
        $this->add_recipes( [ 3 => $layout, 4 => '[cooked-info left="servings"]' ] );
        do_action( 'import_end' );

        $this->assertSame( [ 1 => 'layout-1', 2 => 'layout-1', 3 => 'layout-1', 4 => 'recipe-4' ], $this->followed() );
        $this->assertSame( [ 'layout-1' => $updated, 'recipe-4' => '[cooked-info left="servings,units_dropdown"]' ], $this->saved_layouts() );
    }

    /**
     * @dataProvider failures
     */
    public function test_a_failure_is_reported_and_can_be_repeated( $global, $value, $works ) {
        $this->add_recipes( [ 1 => '[cooked-image]', 2 => '[cooked-image]' ] );
        $GLOBALS[ $global ] = $value;

        $this->assertInstanceOf( WP_Error::class, Cooked_Updates::run_tool( self::TOOL ) );
        $this->assertSame( [], $this->followed() );

        $GLOBALS[ $global ] = $works;
        $this->migrate();
        $this->assertSame( [ 1 => 'layout-1', 2 => 'layout-1' ], $this->followed() );
        $this->assertCount( 1, $this->saved_layouts() );
    }

    public function failures() {
        return [
            'template not saved' => [ '_cooked_test_insert_post_fails', true, false ],
            'recipe not saved'   => [ '_cooked_test_update_post_meta_fails', true, false ],
            'option not saved'   => [ '_cooked_test_locked_options', [ Templates::SITE_OPTION ], [] ],
        ];
    }

    public function test_a_failed_read_is_reported() {
        $GLOBALS['wpdb']->last_error = 'Lost connection';

        $this->assertInstanceOf( WP_Error::class, Cooked_Updates::run_tool( self::TOOL ) );
    }

    public function test_the_2_0_update_runs_it() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.15.0';
        $this->add_recipes( [ 1 => '[cooked-image]' ] );

        Cooked_Updates::init();

        $this->assertSame( [ 1 => 'recipe-1' ], $this->followed() );
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    private function update_from_1_x( $advanced, $settings = [] ) {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.15.0';
        $GLOBALS['_cooked_test_options']['cooked_settings']         = [ 'advanced' => $advanced ] + $settings;

        Cooked_Updates::init();
    }

    /**
     * @dataProvider layouts_with_servings
     */
    public function test_the_units_dropdown_stays_where_the_setting_was_on( $before, $after ) {
        $this->add_recipes( [ 1 => $before ] );

        $this->update_from_1_x( [ 'enable_measurement_switcher' ] );

        $this->assertSame( [ 'recipe-1' => $after ], $this->saved_layouts() );
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function layouts_with_servings() {
        return [
            'left and right'   => [ '<p>[cooked-info left="servings" right="author"]</p>', '<p>[cooked-info left="servings,units_dropdown" right="author"]</p>' ],
            'in a list'        => [ "[cooked-info include='author, servings, print']", "[cooked-info include='author, servings,units_dropdown, print']" ],
            'without quotes'   => [ '[cooked-info right=servings]', '[cooked-info right=servings,units_dropdown]' ],
            'units are there'  => [ '[cooked-info left="servings" right="units"]', '[cooked-info left="servings" right="units"]' ],
            'other items'      => [ '[cooked-info left="servings_toggle"]', '[cooked-info left="servings_toggle"]' ],
            'excluded'         => [ '[cooked-info exclude="servings"]', '[cooked-info exclude="servings"]' ],
            'no list'          => [ '<p>[cooked-info]</p>', '<p>[cooked-info include="author,difficulty,servings,units_dropdown,prep_time,rest_time,cook_time,total_time,taxonomies"]</p>' ],
            'modern'           => [ '[cooked-info style="modern" exclude="author,difficulty,taxonomies,prep_time,rest_time,cook_time"]', '[cooked-info style="modern" include="servings,units_dropdown,total_time"]' ],
            'without author'   => [ '[cooked-info exclude="author, taxonomies"]', '[cooked-info include="difficulty,servings,units_dropdown,prep_time,rest_time,cook_time,total_time"]' ],
            'other text'       => [ 'left="servings" [cooked-notes]', 'left="servings" [cooked-notes]' ],
        ];
    }

    public function test_layouts_stay_the_same_where_the_setting_was_off() {
        $this->add_recipes( [ 1 => '[cooked-info left="servings"]' ] );

        $this->update_from_1_x( [ 'disable_meta_tags' ] );

        $this->assertSame( [ 'recipe-1' => '[cooked-info left="servings"]' ], $this->saved_layouts() );
        $this->assertStringNotContainsString( 'units', Templates::site_template()['content'] );
    }

    public function test_layouts_stay_the_same_where_servings_were_hidden() {
        $this->add_recipes( [ 1 => '[cooked-info left="servings"]' ] );

        $this->update_from_1_x( [ 'enable_measurement_switcher' ], [ 'recipe_info_display_options' => [ 'author' ] ] );

        $this->assertSame( [ 'recipe-1' => '[cooked-info left="servings"]' ], $this->saved_layouts() );
        $this->assertStringNotContainsString( 'units', Templates::site_template()['content'] );
    }

    public function test_the_built_in_templates_keep_the_units_dropdown_and_still_change_with_the_plugins() {
        $this->update_from_1_x( [ 'enable_measurement_switcher' ], [ 'recipe_info_display_options' => [ 'author', 'servings' ] ] );

        $this->assertSame( 'classic', Templates::site_template()['key'] );
        $this->assertStringContainsString( 'servings,units_dropdown', Templates::site_template()['content'] );
        // It has the units buttons already.
        $this->assertStringNotContainsString( 'units_dropdown', Templates::get( 'modern' )['content'] );
        $this->assertSame( [], $this->saved_layouts() );

        // Cooked Pro is updated after Cooked and brings its own layout.
        $content = $this->with_filter(
            'cooked_default_content',
            function () {
                return '[cooked-info left="servings" right="favorite"]';
            },
            function () {
                return Templates::site_template()['content'];
            }
        );
        $this->assertSame( '[cooked-info left="servings,units_dropdown" right="favorite"]', $content );
    }

    public function test_the_update_is_repeated_when_the_units_option_was_not_saved() {
        $GLOBALS['_cooked_test_locked_options'] = [ Templates::UNITS_OPTION ];

        $this->update_from_1_x( [ 'enable_measurement_switcher' ] );

        $this->assertSame( '1.15.0', get_option( 'cooked_settings_version' ) );
    }

    public function test_a_recipe_with_its_own_layout_keeps_the_units_dropdown() {
        $this->add_recipes( [ 1 => '[cooked-info left="servings"]' ] );
        $GLOBALS['_cooked_test_post_meta'][1][ Templates::META_KEY ] = Templates::CUSTOM;
        $GLOBALS['_cooked_test_get_col']                             = function ( $query ) {
            return false !== strpos( $query, 'SELECT post_id' ) ? [ '1' ] : [];
        };

        $this->update_from_1_x( [ 'enable_measurement_switcher' ] );

        $this->assertSame( '[cooked-info left="servings,units_dropdown"]', get_post_meta( 1, '_recipe_settings', true )['content'] );
        $this->assertSame( [], $this->saved_layouts() );
    }

    /**
     * @dataProvider layouts_with_times
     */
    public function test_the_rest_time_is_added_next_to_the_other_times( $before, $after ) {
        $this->add_recipes( [ 1 => $before ] );

        $this->update_from_1_x( [] );

        $this->assertSame( [ 'recipe-1' => $after ], $this->saved_layouts() );
    }

    public function layouts_with_times() {
        return [
            'all times'      => [ '[cooked-info left="servings" right="prep_time,cook_time,total_time"]', '[cooked-info left="servings" right="prep_time,rest_time,cook_time,total_time"]' ],
            'two lists'      => [ '[cooked-info left="prep_time, author" right="cook_time"]', '[cooked-info left="prep_time,rest_time, author" right="cook_time"]' ],
            'two shortcodes' => [ '[cooked-info left="author"][cooked-info include=prep_time][cooked-info include=cook_time]', '[cooked-info left="author"][cooked-info include=prep_time,rest_time][cooked-info include=cook_time]' ],
            'cook time only' => [ "[cooked-info include='author, cook_time']", "[cooked-info include='author, rest_time,cook_time']" ],
            'total only'     => [ '[cooked-info left="total_time"]', '[cooked-info left="total_time"]' ],
            'no list'        => [ '[cooked-info]', '[cooked-info]' ],
            'excluded'       => [ '[cooked-info exclude="prep_time"]', '[cooked-info exclude="prep_time"]' ],
            'other text'     => [ 'left="prep_time" [cooked-info-other left="prep_time"]', 'left="prep_time" [cooked-info-other left="prep_time"]' ],
        ];
    }

    public function test_a_layout_that_was_edited_to_show_the_rest_time_stays_the_same() {
        $layout = '[cooked-info left="rest_time" right="prep_time,cook_time"]';

        $this->assertSame( $layout, Templates::with_rest_time( $layout ) );
    }

    /**
     * @dataProvider saved_toggles
     */
    public function test_the_rest_time_toggle_after_the_update( $shown, $expected ) {
        $this->update_from_1_x( [], [ 'recipe_info_display_options' => $shown ] );

        $this->assertSame( $expected, get_option( 'cooked_settings' )['recipe_info_display_options'] );
        $this->assertSame( COOKED_VERSION, get_option( 'cooked_settings_version' ) );
    }

    public function saved_toggles() {
        return [
            // Rating belongs to Cooked Pro, which is paused while an older version is active.
            'times are shown'      => [ [ 'author', 'timing_prep', 'timing_cook', 'rating' ], [ 'author', 'timing_prep', 'timing_cook', 'rating', 'timing_rest' ] ],
            'only the cook time'   => [ [ 'timing_cook' ], [ 'timing_cook', 'timing_rest' ] ],
            'both are hidden'      => [ [ 'author', 'timing_total' ], [ 'author', 'timing_total' ] ],
            'everything is hidden' => [ [], [] ],
            'already there'        => [ [ 'timing_rest', 'timing_prep' ], [ 'timing_rest', 'timing_prep' ] ],
        ];
    }

    public function test_settings_without_saved_toggles_keep_the_defaults() {
        $this->update_from_1_x( [] );

        $this->assertArrayNotHasKey( 'recipe_info_display_options', get_option( 'cooked_settings' ) );
        $this->assertContains( 'timing_rest', Cooked_Settings::build_settings()['recipe_info_display_options'] );
    }

    public function test_the_update_is_repeated_when_the_rest_time_toggle_was_not_saved() {
        $GLOBALS['_cooked_test_locked_options'] = [ 'cooked_settings' ];

        $this->update_from_1_x( [], [ 'recipe_info_display_options' => [ 'timing_prep' ] ] );

        $this->assertSame( '1.15.0', get_option( 'cooked_settings_version' ) );
    }
}
