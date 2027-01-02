<?php


class PluginApiFiltersTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_settings']['recipe_taxonomies']            = [ 'cp_recipe_category' ];
        $GLOBALS['_cooked_settings']['recipe_info_display_options']  = [ 'author' ];
        $GLOBALS['_cooked_settings']['advanced']                     = [];
        $GLOBALS['_cooked_settings']['recipe_permalink']             = 'recipes';
        $GLOBALS['_cooked_settings']['recipe_author_permalink']      = 'recipe-author';
        $GLOBALS['_cooked_settings']['recipe_category_permalink']    = 'recipe-category';
        $GLOBALS['_cooked_settings']['recipe_category_permalink']    = 'recipe-category';
        $GLOBALS['post'] = (object) [
            'ID'           => 1,
            'post_title'   => 'Test Recipe',
            'post_excerpt' => '',
            'post_author'  => 1,
            'post_status'  => 'publish',
            'post_type'    => 'cp_recipe',
        ];
    }

    public function test_cooked_schema_html_can_replace_json_ld() {
        $html = $this->with_filter(
            'cooked_schema_html',
            function () {
                return '<script type="application/ld+json">{"filtered":true}</script>';
            },
            function () {
                return Cooked_SEO::json_ld(
                    [
                        'id'         => 1,
                        'title'      => 'Test Recipe',
                        'ingredients' => [],
                        'directions'  => [],
                        'nutrition'   => [ 'servings' => 1 ],
                    ]
                );
            }
        );

        $this->assertStringContainsString( '{"filtered":true}', $html );
    }

    public function test_cooked_schema_array_can_add_a_key() {
        $schema = $this->with_filter(
            'cooked_schema_array',
            function ( $value ) {
                $value['filtered'] = 'yes';
                return $value;
            },
            function () {
                return Cooked_SEO::schema_values(
                    [
                        'id'          => 1,
                        'title'       => 'Test Recipe',
                        'ingredients' => [],
                        'directions'  => [],
                        'nutrition'   => [ 'servings' => 1 ],
                    ]
                );
            }
        );

        $this->assertSame( 'yes', $schema['filtered'] );
        $this->assertSame( 'Recipe', $schema['@type'] );
    }

    public function test_cooked_format_author_name_can_replace_name() {
        $name = $this->with_filter(
            'cooked_format_author_name',
            function () {
                return 'Filtered Author';
            },
            function () {
                return Cooked_Users::format_author_name( 'John Doe', 'full' );
            }
        );

        $this->assertSame( 'Filtered Author', $name );
    }

    public function test_cooked_format_author_name_safe_array_skips_escaping() {
        $name = $this->with_filter(
            'cooked_format_author_name',
            function () {
                return [ '<em>Safe</em>', true ];
            },
            function () {
                return Cooked_Users::format_author_name( 'John Doe', 'full' );
            }
        );

        $this->assertSame( '<em>Safe</em>', $name );
    }

    public function test_cooked_recipe_editor_caps_reach_add_role() {
        $this->with_filter(
            'cooked_recipe_editor_caps',
            function ( $caps ) {
                $caps['filtered_cap'] = 1;
                return $caps;
            },
            function () {
                Cooked_Roles::add_roles();
            }
        );

        $this->assertSame(
            1,
            $GLOBALS['_cooked_test_registered_roles']['cooked_recipe_editor']['caps']['filtered_cap']
        );
    }

    public function test_cooked_taxonomy_settings_can_change_slug() {
        $taxonomies = $this->with_filter(
            'cooked_taxonomy_settings',
            function ( $value ) {
                $value['cp_recipe_category'] = 'filtered-category';
                return $value;
            },
            function () {
                return Cooked_Taxonomies::get();
            }
        );

        $this->assertSame( 'filtered-category', $taxonomies['cp_recipe_category']['rewrite']['slug'] );
    }

    public function test_cooked_taxonomies_can_add_a_taxonomy() {
        $taxonomies = $this->with_filter(
            'cooked_taxonomies',
            function ( $value ) {
                $value['cp_recipe_sentinel'] = [ 'labels' => [ 'name' => 'Sentinel' ] ];
                return $value;
            },
            function () {
                return Cooked_Taxonomies::get();
            }
        );

        $this->assertArrayHasKey( 'cp_recipe_sentinel', $taxonomies );
    }

    public function test_cooked_taxonomy_settings_update_writes_filtered_permalink() {
        $GLOBALS['_cooked_test_is_admin'] = true;
        $_GET['settings-updated']         = 'true';
        $_GET['page']                     = 'cooked_settings';
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'recipe_permalink'          => 'recipes',
            'recipe_author_permalink'   => 'recipe-author',
            'recipe_category_permalink' => 'recipe-category',
        ];

        $this->with_filter(
            'cooked_taxonomy_settings_update',
            function ( $value ) {
                $value['recipe_permalink'] = 'filtered-recipes';
                return $value;
            },
            function () {
                Cooked_Post_Types::init();
            }
        );

        $this->assertSame(
            'filtered-recipes',
            $GLOBALS['_cooked_test_options']['cooked_settings']['recipe_permalink']
        );
    }

    public function test_cooked_post_types_can_add_a_type() {
        $types = $this->with_filter(
            'cooked_post_types',
            function ( $value ) {
                $value['cp_recipe_extra'] = [ 'labels' => [ 'name' => 'Extra' ] ];
                return $value;
            },
            function () {
                return Cooked_Post_Types::get();
            }
        );

        $this->assertArrayHasKey( 'cp_recipe_extra', $types );
    }

    public function test_cooked_widgets_can_add_a_widget() {
        $widgets = new Cooked_Widgets();
        $this->with_filter(
            'cooked_widgets',
            function ( $value ) {
                $value[] = 'Cooked_Widget_Sentinel';
                return $value;
            },
            function () use ( $widgets ) {
                $widgets->register_widgets();
            }
        );

        $this->assertContains( 'Cooked_Widget_Sentinel', $GLOBALS['_cooked_test_registered_widgets'] );
    }

    public function test_cooked_can_show_recipe_hides_card_widget() {
        $widget = new Cooked_Widget_Recipe_Card();
        $args   = [
            'before_widget' => '<div class="widget">',
            'after_widget'  => '</div>',
            'before_title'  => '<h2>',
            'after_title'   => '</h2>',
        ];

        $hidden = $this->with_filter(
            'cooked_can_show_recipe',
            function () {
                return false;
            },
            function () use ( $widget, $args ) {
                return $this->capture_output(
                    function () use ( $widget, $args ) {
                        $widget->widget( $args, [ 'recipe_id' => 1, 'title' => 'Card' ] );
                    }
                );
            }
        );

        $this->assertSame( '', $hidden );

        $shown = $this->capture_output(
            function () use ( $widget, $args ) {
                $widget->widget( $args, [ 'recipe_id' => 1, 'title' => 'Card' ] );
            }
        );

        $this->assertStringContainsString( '<div class="widget">', $shown );
    }

    public function test_cooked_allergens_can_add_an_allergen() {
        $allergens = $this->with_filter(
            'cooked_allergens',
            function ( $value ) {
                $value['sentinel'] = [
                    'label' => 'Sentinel Allergen',
                    'icon'  => 'allergen-sentinel',
                ];
                return $value;
            },
            function () {
                return Cooked_Allergens::get_allergens();
            }
        );

        $this->assertArrayHasKey( 'sentinel', $allergens );
        $this->assertSame( 'Sentinel Allergen', $allergens['sentinel']['label'] );
    }

    public function test_cooked_recipe_card_allergen_hooks_can_add_a_hook() {
        $hooks = $this->with_filter(
            'cooked_recipe_card_allergen_hooks',
            function ( $value ) {
                $value[] = 'cooked_sentinel_allergen_hook';
                return $value;
            },
            function () {
                return Cooked_Allergens::get_recipe_card_hooks();
            }
        );

        $this->assertContains( 'cooked_sentinel_allergen_hook', $hooks );
    }

    public function test_cooked_import_tabs_fields_can_add_a_tab() {
        $tabs = $this->with_filter(
            'cooked_import_tabs_fields',
            function ( $value ) {
                $value['sentinel'] = [ 'name' => 'Sentinel Import' ];
                return $value;
            },
            function () {
                return Cooked_Import::tabs_fields();
            }
        );

        $this->assertArrayHasKey( 'sentinel', $tabs );
        $this->assertSame( 'Sentinel Import', $tabs['sentinel']['name'] );
    }

    public function test_cp_recipe_metabox_post_types_registers_meta_box() {
        $meta = new Cooked_Recipe_Meta();

        $this->with_filter(
            'cp_recipe_metabox_post_types',
            function () {
                return [ 'cp_recipe', 'page' ];
            },
            function () use ( $meta ) {
                $meta->add_recipe_meta_box( 'page' );
            }
        );

        $screens = array_column( $GLOBALS['_cooked_test_meta_boxes'], 'screen' );
        $this->assertContains( 'page', $screens );
    }

    public function test_cooked_recipe_metabox_post_types_registers_meta_box() {
        $meta = new Cooked_Recipe_Meta();

        $this->with_filter(
            'cooked_recipe_metabox_post_types',
            function () {
                return [ 'cp_recipe', 'page' ];
            },
            function () use ( $meta ) {
                $meta->add_recipe_meta_box( 'page' );
            }
        );

        $screens = array_column( $GLOBALS['_cooked_test_meta_boxes'], 'screen' );
        $this->assertContains( 'page', $screens );
    }

    public function test_cooked_recipe_admin_tabs_can_add_a_tab() {
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'ingredients'    => [],
        ];

        $html = $this->with_filter(
            'cooked_recipe_admin_tabs',
            function ( $tabs ) {
                $tabs['sentinel'] = [
                    'icon'        => 'star',
                    'name'        => 'Sentinel Tab',
                    'conditional' => false,
                    'value'       => false,
                ];
                return $tabs;
            },
            function () {
                return $this->capture_output(
                    function () {
                        cooked_render_recipe_fields( 1 );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'Sentinel Tab', $html );
    }

    private function editor_tabs( $interface ) {
        $settings_before                                          = $GLOBALS['_cooked_settings'] ?? null;
        $GLOBALS['_cooked_settings']['admin_interface']           = $interface;
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [ 'cooked_version' => COOKED_VERSION ];

        try {
            $html = $this->with_filter(
                'cooked_recipe_admin_tabs',
                function ( $tabs ) {
                    $tabs['sentinel'] = [ 'icon' => 'star', 'name' => 'Sentinel', 'conditional' => false, 'value' => false ];
                    return $tabs;
                },
                function () {
                    return $this->capture_output(
                        function () {
                            cooked_render_recipe_fields( 1 );
                        }
                    );
                }
            );
        } finally {
            $GLOBALS['_cooked_settings'] = $settings_before;
        }

        preg_match_all( "/<li id='cooked-recipe-tab-([a-z]+)'/", $html, $tabs );
        foreach ( array_diff( $tabs[1], [ 'sentinel' ] ) as $tab ) {
            $this->assertStringContainsString( 'id="cooked-recipe-tab-content-' . $tab . '"', $html );
        }
        $this->assertSame( 1, substr_count( $html, 'name="_cooked_template"' ) );

        return $tabs[1];
    }

    public function test_layout_is_the_last_editor_tab_after_add_on_tabs() {
        $this->assertSame( [ 'details', 'ingredients', 'directions', 'nutrition', 'gallery', 'sentinel', 'content' ], $this->editor_tabs( [] ) );
    }

    public function test_the_classic_interface_keeps_its_editor_tabs() {
        $this->assertSame( [ 'content', 'ingredients', 'directions', 'nutrition', 'gallery', 'shortcodes', 'sentinel' ], $this->editor_tabs( [ 'classic' ] ) );
    }

    public function test_cooked_ingredient_field_classes_appear_in_meta() {
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'ingredients'    => [
                [ 'amount' => '1', 'measurement' => 'cup', 'name' => 'Flour' ],
            ],
        ];

        $html = $this->with_filter(
            'cooked_ingredient_field_classes',
            function ( $classes ) {
                return $classes . ' filtered-ingredient';
            },
            function () {
                return $this->capture_output(
                    function () {
                        cooked_render_recipe_fields( 1 );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'filtered-ingredient', $html );
    }

    public function test_cooked_available_info_vars_appear_in_shortcodes_tab() {
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
        ];

        $html = $this->with_filter(
            'cooked_available_info_vars',
            function ( $vars ) {
                $vars['sentinel'] = 'Sentinel Var';
                return $vars;
            },
            function () {
                return $this->capture_output(
                    function () {
                        cooked_render_recipe_fields( 1 );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'sentinel', $html );
        $this->assertStringContainsString( 'Sentinel Var', $html );
    }

    public function test_cooked_seo_recipe_content_and_should_update_on_meta_save() {
        $_POST['cooked_recipe_custom_box_nonce'] = 'test_nonce';
        $_POST['_recipe_settings']               = [
            'excerpt' => 'Saved excerpt',
            'title'   => 'Saved',
        ];

        $meta = new Cooked_Recipe_Meta();

        $this->with_filter(
            'cooked_seo_recipe_content',
            function () {
                return 'FILTERED_SEO_CONTENT';
            },
            function () use ( $meta ) {
                $this->with_filter(
                    'cooked_should_update_post_content',
                    function () {
                        return true;
                    },
                    function () use ( $meta ) {
                        $meta->save_recipe_meta_box( 7 );
                    }
                );
            }
        );

        $last = end( $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertSame( 'FILTERED_SEO_CONTENT', $last['post_content'] );
        $this->assertSame( 7, $last['ID'] );

        $GLOBALS['_cooked_test_updated_posts'] = [];
        $this->with_filter(
            'cooked_should_update_post_content',
            function () {
                return false;
            },
            function () use ( $meta ) {
                $meta->save_recipe_meta_box( 8 );
            }
        );

        $last = end( $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertArrayNotHasKey( 'post_content', $last );
        $this->assertSame( 8, $last['ID'] );
    }

    private function run_text_shortcodes() {
        $GLOBALS['shortcode_tags'] = [
            'poc'                => '__return_empty_string',
            'cooked-directions'  => '__return_empty_string',
            'cooked-timer'       => 'cooked_timer',
        ];
        $GLOBALS['_cooked_test_do_shortcode'] = function ( $content ) {
            $directions = array_column( (array) $GLOBALS['recipe_settings']['directions'], 'content' );
            return str_replace( '[poc]', 'EXECUTED', $content . implode( '|', $directions ) . ( $GLOBALS['recipe_settings']['excerpt'] ?? '' ) );
        };
    }

    private function stop_text_shortcodes() {
        unset( $GLOBALS['shortcode_tags'], $GLOBALS['_cooked_test_do_shortcode'], $GLOBALS['recipe_settings'] );
    }

    public function test_shortcodes_in_recipe_text_do_not_run_on_save() {
        $_POST['cooked_recipe_custom_box_nonce'] = 'test_nonce';
        $_POST['_recipe_settings']               = [
            'excerpt'    => 'Tasty [poc]',
            'directions' => [ [ 'content' => 'Boil [poc]pasta[/poc] [cooked-timer minutes=5]5 min[/cooked-timer]' ] ],
        ];
        $this->run_text_shortcodes();

        try {
            ( new Cooked_Recipe_Meta() )->save_recipe_meta_box( 7 );
            $content = end( $GLOBALS['_cooked_test_updated_posts'] )['post_content'];
        } finally {
            $this->stop_text_shortcodes();
        }

        $this->assertStringNotContainsString( 'EXECUTED', $content );
        $this->assertStringContainsString( 'Boil pasta [cooked-timer minutes=5]5 min[/cooked-timer]', $content );
        $this->assertStringContainsString( '[poc]pasta[/poc]', $GLOBALS['_cooked_test_post_meta'][7]['_recipe_settings']['directions'][0]['content'] );
    }

    public function test_shortcodes_in_recipe_text_do_not_run_on_csv_import() {
        $this->run_text_shortcodes();

        try {
            Cooked_CSV_Import::import_recipe(
                [
                    'title'      => 'Imported Recipe',
                    'excerpt'    => 'Tasty [poc]',
                    'directions' => 'Boil [poc]',
                ]
            );
            $content = end( $GLOBALS['_cooked_test_updated_posts'] )['post_content'];
        } finally {
            $this->stop_text_shortcodes();
        }

        $this->assertStringNotContainsString( 'EXECUTED', $content );
        $this->assertStringContainsString( 'Boil', $content );
    }

    public function test_without_shortcodes_also_removes_hidden_ones() {
        $GLOBALS['shortcode_tags'] = [ 'poc' => '__return_empty_string' ];

        try {
            foreach ( [ 'a[po[poc]c]', 'a&#91;poc&#93;', 'a&#091;poc]', 'a&#x5B;poc&#x05d;', "a[po\x01c]" ] as $text ) {
                $this->assertSame( 'a', Cooked_Recipe_Meta::without_shortcodes( $text ) );
            }
            // A plugin may register these names later.
            $this->assertSame( 'a (optional) (pocket)', Cooked_Recipe_Meta::without_shortcodes( 'a [optional] &#091;pocket]' ) );
            $this->assertSame( 'a [ ] [cooked-timer minutes=5](late)[/cooked-timer]', Cooked_Recipe_Meta::without_shortcodes( 'a [ ] [cooked-timer minutes=5][late][/cooked-timer]' ) );

            $GLOBALS['shortcode_tags'] = [];
            $this->assertSame( '(late)', Cooked_Recipe_Meta::without_shortcodes( '[late]' ) );
        } finally {
            unset( $GLOBALS['shortcode_tags'] );
        }
    }

    public function test_save_recipe_meta_box_skips_non_recipe_posts() {
        $GLOBALS['_cooked_test_posts'][9] = (object) [
            'ID'           => 9,
            'post_type'    => 'post',
            'post_title'   => 'Blog',
            'post_content' => 'ORIGINAL',
            'post_excerpt' => '',
            'post_status'  => 'draft',
            'post_author'  => 2,
        ];
        $_POST['cooked_recipe_custom_box_nonce'] = 'test_nonce';
        $_POST['_recipe_settings']               = [
            'excerpt' => 'PWNED',
            'content' => 'injected',
        ];

        $meta = new Cooked_Recipe_Meta();
        $meta->save_recipe_meta_box( 9 );

        $this->assertArrayNotHasKey( 9, $GLOBALS['_cooked_test_post_meta'] );
        $updated_ids = array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' );
        $this->assertNotContains( 9, $updated_ids );
    }

    public function test_cooked_seo_recipe_content_and_should_update_on_csv_import() {
        $this->with_filter(
            'cooked_seo_recipe_content',
            function () {
                return 'CSV_FILTERED_SEO';
            },
            function () {
                Cooked_CSV_Import::import_recipe(
                    [
                        'title'   => 'Imported Recipe',
                        'excerpt' => 'Imported excerpt',
                    ]
                );
            }
        );

        $last = end( $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertSame( 'CSV_FILTERED_SEO', $last['post_content'] );

        $GLOBALS['_cooked_test_updated_posts'] = [];
        $this->with_filter(
            'cooked_should_update_post_content',
            function () {
                return false;
            },
            function () {
                Cooked_CSV_Import::import_recipe(
                    [
                        'title'   => 'Imported Recipe Two',
                        'excerpt' => 'Excerpt',
                    ]
                );
            }
        );

        $last = end( $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertArrayNotHasKey( 'post_content', $last );
    }

    public function test_cooked_timer_sound_mp3_is_localized() {
        $enqueues = new Cooked_Enqueues();
        $this->with_filter(
            'cooked_timer_sound_mp3',
            function () {
                return 'http://example.com/filtered-ding.mp3';
            },
            function () use ( $enqueues ) {
                $enqueues->enqueues( '' );
            }
        );

        $found = false;
        foreach ( $GLOBALS['_cooked_test_inline_scripts'] as $script ) {
            if ( false !== strpos( $script['data'], 'filtered-ding.mp3' ) ) {
                $found = true;
                break;
            }
        }
        $this->assertTrue( $found );
    }

    public function test_cooked_whats_new_title_appears_in_changelog() {
        $html = $this->with_filter(
            'cooked_whats_new_title',
            function () {
                return 'Filtered Whats New';
            },
            function () {
                return Cooked_Functions::parse_readme_changelog();
            }
        );

        $this->assertStringContainsString( 'Filtered Whats New', $html );
    }

    public function test_cooked_default_print_options_check_a_box() {
        $html = $this->with_filter(
            'cooked_default_print_options',
            function ( $value ) {
                $value['print_options_info'] = 'checked';
                return $value;
            },
            function () {
                return $this->capture_output(
                    function () {
                        Cooked_Functions::print_options();
                    }
                );
            }
        );

        $this->assertMatchesRegularExpression(
            '/id="print_options_info"[^>]*checked/',
            $html
        );
    }

    public function test_cooked_version_updates_adds_a_runnable_tool() {
        $tools = $this->with_filter(
            'cooked_version_updates',
            function ( $updates ) {
                $updates['99.0.0'] = [ 'sentinel_tool' ];
                return $updates;
            },
            function () {
                return Cooked_Updates::get_runnable_tools();
            }
        );

        $ids = array_column( $tools, 'id' );
        $this->assertContains( 'sentinel_tool', $ids );
    }

    public function test_empty_third_party_gallery_keeps_the_stored_id_in_the_editor() {
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'gallery'        => [
                'type'          => 'empty_gallery',
                'empty_gallery' => 77,
                'empty_slider'  => 'home-slider',
            ],
        ];

        $html = $this->with_filter(
            'cooked_gallery_types',
            function ( $types ) {
                $types['empty_gallery'] = [
                    'title'          => 'Empty Gallery',
                    'required_class' => 'Cooked_Test_Empty_Gallery_Plugin',
                ];
                $types['empty_slider'] = [
                    'title'          => 'Empty Slider',
                    'required_class' => 'Cooked_Test_Empty_Gallery_Plugin',
                ];
                return $types;
            },
            function () {
                return $this->capture_output(
                    function () {
                        cooked_render_recipe_fields( 1 );
                    }
                );
            }
        );

        $this->assertStringContainsString( 'Nothing to choose yet. Create one in Empty Gallery', $html );
        $this->assertStringContainsString( 'name="_recipe_settings[gallery][empty_gallery]"', $html );
        $this->assertStringContainsString( 'value="77"', $html );
        $this->assertStringContainsString( 'name="_recipe_settings[gallery][empty_slider]"', $html );
        $this->assertStringContainsString( 'value="home-slider"', $html );
        $this->assertDoesNotMatchRegularExpression(
            '/<select[^>]*name="_recipe_settings\[gallery\]\[(empty_gallery|empty_slider)\]"/',
            $html
        );
    }
}

class Cooked_Test_Empty_Gallery_Plugin {}
