<?php

use Cooked\Import\PostEmbeds;
use PHPUnit\Framework\TestCase;

class PostEmbedsTest extends TestCase {

    private const RECIPES = [
        'wp_recipe_maker:5'   => [
            'id'     => 105,
            'public' => true,
        ],
        'wp_recipe_maker:6'   => [
            'id'     => 106,
            'public' => true,
        ],
        'wp_recipe_maker:7'   => [
            'id'     => 107,
            'public' => false,
        ],
        'delicious_recipes:5' => [
            'id'     => 205,
            'public' => true,
        ],
    ];

    /**
     * @dataProvider replacements
     */
    public function test_replaces_blocks_and_shortcodes( $content, $expected, $count = 1, $left = false ) {
        $result = PostEmbeds::replace( "<p>Before</p>\n" . $content . "\n<p>After</p>", self::RECIPES );

        $this->assertSame( "<p>Before</p>\n" . $expected . "\n<p>After</p>", $result['content'] );
        $this->assertSame( $count, $result['count'] );
        $this->assertSame( $left, $result['left'] );
        $this->assertSame( [], $result['unpublished'] );
    }

    public function replacements() {
        $recipe     = '<!-- wp:wp-recipe-maker/recipe {"id":5,"updated":1700000000000} -->[wprm-recipe id="5"]<!-- /wp:wp-recipe-maker/recipe -->';
        $new_recipe = '<!-- wp:cooked/recipe {"id":105} /-->';

        return [
            'recipe block'                  => [ $recipe, $new_recipe ],
            'recipe block without content'  => [ '<!-- wp:wp-recipe-maker/recipe {"id":5} /-->', $new_recipe ],
            'two recipe blocks'             => [ $recipe . '<p>And</p><!-- wp:wp-recipe-maker/recipe {"id":6} /-->', $new_recipe . '<p>And</p><!-- wp:cooked/recipe {"id":106} /-->', 2 ],
            'recipe shortcode'              => [ '[wprm-recipe id="5" template="chic"]', '[cooked-recipe id="105"]' ],
            'shortcode in a block'          => [ '<!-- wp:shortcode -->[wprm-recipe id="5"]<!-- /wp:shortcode -->', '<!-- wp:shortcode -->[cooked-recipe id="105"]<!-- /wp:shortcode -->' ],
            'classic editor recipe'         => [ '<!--WPRM Recipe 5--><div>Soup</div><!--End WPRM Recipe-->', '[cooked-recipe id="105"]' ],
            'jump block with text'          => [ '<!-- wp:wp-recipe-maker/jump-to-recipe {"id":5,"text":"Skip"} /-->', '<!-- wp:cooked/recipe-buttons {"id":105,"showPrint":false,"jumpText":"Skip"} /-->' ],
            'print block'                   => [ '<!-- wp:wp-recipe-maker/print-recipe {"id":5} /-->', '<!-- wp:cooked/recipe-buttons {"id":105,"showJump":false} /-->' ],
            'button block without an ID'    => [ '<!-- wp:wp-recipe-maker/recipe-snippet /-->' . $recipe, '<!-- wp:cooked/recipe-buttons {"id":105} /-->' . $new_recipe, 2 ],
            'button shortcodes'             => [ '[wprm-recipe-jump id="5" text="Skip"][wprm-recipe-print id="5"]', '[cooked-jump-to-recipe id="105" text="Skip"][cooked-print-recipe id="105"]', 2 ],
            'snippet shortcode'             => [ '[wprm-recipe-snippet id="5"]', '[cooked-jump-to-recipe id="105"] [cooked-print-recipe id="105"]' ],
            'nutrition'                     => [ '<!-- wp:wp-recipe-maker/nutrition-label {"id":5} /-->[wprm-nutrition-label id="5"]', '<!-- wp:cooked/recipe-nutrition {"id":105} /-->[cooked-nutrition id="105"]', 2 ],
            'roundup items in a row'        => [
                "<!-- wp:wp-recipe-maker/recipe-roundup-item {\"id\":5,\"summary\":\"Good\"} -->[wprm-recipe-roundup-item id=\"5\"]<!-- /wp:wp-recipe-maker/recipe-roundup-item -->\n\n<!-- wp:wp-recipe-maker/recipe-roundup-item {\"id\":6} /-->",
                '<!-- wp:cooked/roundup {"items":[{"id":105,"note":"Good"},{"id":106,"note":""}]} /-->',
                2,
            ],
            'roundup items with text between' => [
                '<!-- wp:wp-recipe-maker/recipe-roundup-item {"id":5} /--><p>And</p><!-- wp:wp-recipe-maker/recipe-roundup-item {"id":6} /-->',
                '<!-- wp:cooked/roundup {"items":[{"id":105,"note":""}],"numbers":false} /--><p>And</p><!-- wp:cooked/roundup {"items":[{"id":106,"note":""}],"numbers":false} /-->',
                2,
            ],
            'roundup shortcodes'            => [ '[wprm-recipe-roundup-item id="5" summary="So %22good%22 %5Bx%5D"] [wprm-recipe-roundup-item id="6"]', '[cooked-roundup][cooked-roundup-item id="105"]So &quot;good&quot; &#91;x&#93;[/cooked-roundup-item][cooked-roundup-item id="106"][/cooked-roundup-item][/cooked-roundup]', 2 ],
            'classic recipe without an end' => [ '<!--WPRM Recipe 6--><p>And</p><!--WPRM Recipe 5--><div>Soup</div><!--End WPRM Recipe-->', '<!--WPRM Recipe 6--><p>And</p>[cooked-recipe id="105"]' ],
            'recipe block without an end'   => [ '<!-- wp:wp-recipe-maker/recipe {"id":6} --><p>And</p>' . $recipe, '<!-- wp:wp-recipe-maker/recipe {"id":6} --><p>And</p>' . $new_recipe, 1, true ],
            'WP Delicious'                  => [ '<!-- wp:delicious-recipes/recipe-card {"Recipe":5,"title":"Soup"} /-->[recipe_card id="5"][recipe_page id=\'5\']', '<!-- wp:cooked/recipe {"id":205} /-->[cooked-recipe id="205"][cooked-recipe id="205"]', 3 ],
        ];
    }

    /**
     * @dataProvider kept
     */
    public function test_leaves_the_rest_as_it_is( $content, $left = true, $unpublished = [] ) {
        $this->assertSame(
            [
                'content'     => $content,
                'count'       => 0,
                'left'        => $left,
                'unpublished' => $unpublished,
            ],
            PostEmbeds::replace( $content, self::RECIPES )
        );
    }

    public function kept() {
        return [
            'recipe that was not imported'       => [ '<!-- wp:wp-recipe-maker/recipe {"id":9} -->[wprm-recipe id="9"]<!-- /wp:wp-recipe-maker/recipe -->' ],
            'latest recipe'                      => [ '[wprm-recipe id="latest"]' ],
            'link in a roundup'                  => [ '<!-- wp:wp-recipe-maker/recipe-roundup-item {"link":"https://example.com"} /-->' ],
            'block that Cooked has nothing for'  => [ '<!-- wp:wp-recipe-maker/jump-to-video {"id":5} /-->' ],
            'WP Delicious block with own data'   => [ '<!-- wp:delicious-recipes/dynamic-recipe-card {"id":"5"} --><div>[recipe_card id="5"]</div><!-- /wp:delicious-recipes/dynamic-recipe-card -->' ],
            'block with "-->" in its settings'   => [ '<!-- wp:wp-recipe-maker/jump-to-recipe {"id":5,"text":"Jump --> recipe"} /-->' ],
            'WP Delicious block with "-->"'      => [ '<!-- wp:delicious-recipes/recipe-card {"Recipe":5,"title":"A --> B"} /-->' ],
            'recipe block without an end'        => [ '<!-- wp:wp-recipe-maker/recipe {"id":5} --><p>And</p>' ],
            'end of a block without its start'   => [ '<p>And</p><!-- /wp:wp-recipe-maker/recipe -->', false ],
            'recipe that is not published'       => [ '<!-- wp:wp-recipe-maker/jump-to-recipe /-->[wprm-recipe id="7"]', false, [ 107 ] ],
            'shortcode in a block\'s attributes' => [ '<!-- wp:acme/text {"text":"[wprm-recipe id=\"5\"]"} /-->', false ],
            'shortcode shown as text'            => [ '[[wprm-recipe id="5"]]', false ],
            'another shortcode'                  => [ '[wprm-recipe-collections id="5"][cooked-recipe id="5"]', false ],
        ];
    }

    /**
     * @dataProvider long_recipes
     */
    public function test_replaces_a_long_recipe( $start, $end, $expected ) {
        $text = str_repeat( '<li>1 cup of flour - {sifted}</li>', 6000 );

        $result = PostEmbeds::replace( '<p>Before</p>' . $start . $text . $end . '[wprm-recipe id="6"]', self::RECIPES );

        $this->assertSame( '<p>Before</p>' . $expected . '[cooked-recipe id="106"]', $result['content'] );
        $this->assertSame( 2, $result['count'] );
    }

    public function long_recipes() {
        return [
            'classic editor recipe' => [ '<!--WPRM Recipe 5-->', '<!--End WPRM Recipe-->', '[cooked-recipe id="105"]' ],
            'block with content'    => [ '<!-- wp:wp-recipe-maker/recipe {"id":5} -->', '<!-- /wp:wp-recipe-maker/recipe -->', '<!-- wp:cooked/recipe {"id":105} /-->' ],
            'block with attributes' => [ '<!-- wp:delicious-recipes/recipe-card {"Recipe":5,"text":"', '"} /-->', '<!-- wp:cooked/recipe {"id":205} /-->' ],
        ];
    }

    public function test_a_post_past_the_regex_limits_is_not_left_out() {
        $content = '<!--WPRM Recipe 5-->' . str_repeat( '<li>Flour</li>', 5000 ) . '<!--End WPRM Recipe-->';
        $limit   = ini_set( 'pcre.backtrack_limit', '100' );

        try {
            $result = PostEmbeds::replace( $content, self::RECIPES );
        } finally {
            ini_set( 'pcre.backtrack_limit', $limit );
        }

        $this->assertSame( $content, $result['content'] );
        $this->assertSame( 0, $result['count'] );
        $this->assertTrue( $result['left'] );
    }

    public function test_a_button_without_an_id_waits_for_the_first_recipe() {
        $result = PostEmbeds::replace( '[wprm-recipe-jump][wprm-recipe id="7"][wprm-recipe id="5"]', self::RECIPES );

        $this->assertSame( '[wprm-recipe-jump][wprm-recipe id="7"][cooked-recipe id="105"]', $result['content'] );
        $this->assertSame( [ 107 ], $result['unpublished'] );
    }
}
