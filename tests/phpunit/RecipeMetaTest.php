<?php

use PHPUnit\Framework\TestCase;

class RecipeMetaTest extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_logged_in'] );
        unset( $GLOBALS['_cooked_settings'] );
        parent::tearDown();
    }

    public function test_meta_cleanup_empty_input() {
        $result = Cooked_Recipe_Meta::meta_cleanup([]);
        $this->assertSame([], $result);
    }

    public function test_meta_cleanup_simple_field() {
        $input = ['title' => 'My Recipe'];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertArrayHasKey('title', $result);
    }

    public function test_meta_cleanup_strips_tags_from_non_content() {
        $input = ['title' => '<script>alert("xss")</script>My Recipe'];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertStringNotContainsString('<script>', $result['title']);
    }

    public function test_meta_cleanup_processes_nested_directions() {
        $input = [
            'directions' => [
                ['content' => 'Mix ingredients'],
                ['section_heading_name' => 'Step 1'],
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertArrayHasKey('directions', $result);
    }

    public function test_meta_cleanup_processes_deeply_nested_arrays() {
        $input = [
            'ingredients' => [
                'rand1' => [
                    'amount' => '2',
                    'measurement' => 'cups',
                    'name' => 'Flour',
                ]
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertArrayHasKey('ingredients', $result);
    }

    public function test_meta_cleanup_preserves_direction_video_field() {
        $input = [
            'directions' => [
                ['content' => 'Mix ingredients', 'video' => '42'],
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertSame('42', $result['directions'][0]['video']);
    }

    public function test_meta_cleanup_sanitizes_direction_video_field() {
        $input = [
            'directions' => [
                ['content' => 'Mix', 'video' => '<script>alert(1)</script>'],
            ]
        ];
        $result = Cooked_Recipe_Meta::meta_cleanup($input);
        $this->assertStringNotContainsString('<script>', $result['directions'][0]['video']);
    }

    public function test_meta_cleanup_encodes_plain_fields_once() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'title' => 'a & b',
        ] );

        $this->assertSame( 'a &amp; b', $result['title'] );
        $this->assertStringNotContainsString( '&amp;amp;', $result['title'] );
    }

    public function test_meta_cleanup_twice_double_encodes_plain_fields() {
        $once = Cooked_Recipe_Meta::meta_cleanup( [
            'title' => 'a & b',
        ] );
        $twice = Cooked_Recipe_Meta::meta_cleanup( $once );

        $this->assertSame( 'a &amp;amp; b', $twice['title'] );
    }

    public function test_meta_cleanup_normalizes_string_times() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'cook_time'  => '5 minutes',
            'prep_time'  => '15',
            'total_time' => '',
        ] );

        $this->assertSame( 5, $result['cook_time'] );
        $this->assertSame( 15, $result['prep_time'] );
        $this->assertSame( '', $result['total_time'] );
    }

    public function test_meta_cleanup_normalizes_rest_time() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'rest_time' => '120 minutes',
        ] );

        $this->assertSame( 120, $result['rest_time'] );

        $empty = Cooked_Recipe_Meta::meta_cleanup( [
            'rest_time' => '',
        ] );

        $this->assertSame( '', $empty['rest_time'] );
    }

    public function test_meta_cleanup_strips_excerpt_html_without_editor_role() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '<b>Yum</b> & more',
        ] );

        $this->assertSame( 'Yum & more', $result['excerpt'] );
        $this->assertStringNotContainsString( '<b>', $result['excerpt'] );
        $this->assertStringNotContainsString( '&amp;', $result['excerpt'] );
    }

    public function test_meta_cleanup_keeps_excerpt_html_for_editor_role() {
        $GLOBALS['_cooked_test_logged_in'] = true;
        $GLOBALS['_cooked_settings']       = [
            'recipe_wp_editor_roles' => [ 'administrator' ],
        ];

        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '<b>Yum</b>',
        ] );

        $this->assertSame( '<b>Yum</b>', $result['excerpt'] );
    }

    public function test_meta_cleanup_post_title_does_not_htmlentities() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'post_title' => 'Grandma\'s "Pie"',
        ] );

        $this->assertSame( 'Grandma\'s "Pie"', $result['post_title'] );
        $this->assertStringNotContainsString( '&quot;', $result['post_title'] );
        $this->assertStringNotContainsString( '&amp;', $result['post_title'] );
    }

    public function test_meta_cleanup_seo_description_does_not_htmlentities() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'seo_description' => 'you\'ll love this "recipe"',
        ] );

        $this->assertSame( 'you\'ll love this "recipe"', $result['seo_description'] );
        $this->assertStringNotContainsString( '&quot;', $result['seo_description'] );
        $this->assertStringNotContainsString( '&#039;', $result['seo_description'] );
        $this->assertStringNotContainsString( '&amp;', $result['seo_description'] );
    }

    public function test_meta_cleanup_seo_description_decodes_existing_entities() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'seo_description' => 'you&#039;ll love this &quot;recipe&quot;',
        ] );

        $this->assertSame( 'you\'ll love this "recipe"', $result['seo_description'] );
    }

    public function test_meta_cleanup_seo_description_strips_tags() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'seo_description' => '<b>Yum</b> & more',
        ] );

        $this->assertSame( 'Yum & more', $result['seo_description'] );
        $this->assertStringNotContainsString( '<b>', $result['seo_description'] );
    }

    public function test_meta_cleanup_strips_double_encoded_script_from_excerpt() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '&amp;lt;script type=&amp;quot;text/javascript&amp;quot;&amp;gt;alert(1)&amp;lt;/script&amp;gt;',
        ] );

        $this->assertSame( 'alert(1)', $result['excerpt'] );
        $this->assertStringNotContainsString( '<script', $result['excerpt'] );
        $this->assertStringNotContainsString( '&lt;script', $result['excerpt'] );
    }

    public function test_meta_cleanup_strips_double_encoded_script_from_direction() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'directions' => [
                [
                    'content' => '&amp;lt;script type=&amp;quot;text/javascript&amp;quot;&amp;gt;alert(1)&amp;lt;/script&amp;gt;',
                ],
            ],
        ] );

        $this->assertSame( 'alert(1)', $result['directions'][0]['content'] );
        $this->assertStringNotContainsString( '<script', $result['directions'][0]['content'] );
        $this->assertStringNotContainsString( '&lt;script', $result['directions'][0]['content'] );
    }

    public function test_meta_cleanup_strips_double_encoded_img_from_excerpt() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'excerpt' => '&amp;lt;img src=&amp;quot;https://evil.example/px.gif&amp;quot;&amp;gt;',
        ] );

        $this->assertStringNotContainsString( '<img', $result['excerpt'] );
        $this->assertStringNotContainsString( '&lt;img', $result['excerpt'] );
    }

    public function test_meta_cleanup_strips_double_encoded_img_from_direction() {
        $result = Cooked_Recipe_Meta::meta_cleanup( [
            'directions' => [
                [
                    'content' => '&amp;lt;img src=&amp;quot;https://evil.example/px.gif&amp;quot;&amp;gt;',
                ],
            ],
        ] );

        $this->assertStringNotContainsString( '<img', $result['directions'][0]['content'] );
        $this->assertStringNotContainsString( '&lt;img', $result['directions'][0]['content'] );
    }
}
