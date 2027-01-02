<?php

use PHPUnit\Framework\TestCase;

class SEOTest extends TestCase {

    private $ob_level;

    protected function setUp(): void {
        $this->ob_level = ob_get_level();
        $GLOBALS['post'] = (object) [
            'ID' => 1,
            'post_title' => 'Test Recipe',
            'post_excerpt' => '',
            'post_author' => 1,
            'post_status' => 'publish',
            'post_type' => 'cp_recipe',
        ];
        $GLOBALS['recipe_settings'] = [
            'nutrition' => ['servings' => 4],
        ];
    }

    protected function tearDown(): void {
        while ( ob_get_level() > $this->ob_level ) {
            ob_end_clean();
        }
        unset( $GLOBALS['post'] );
        unset( $GLOBALS['recipe_settings'] );
    }

    public function test_json_ld_returns_empty_when_disabled() {
        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_schema_output' ];
        $result = Cooked_SEO::json_ld( false );
        $this->assertSame( '', $result );
        $GLOBALS['_cooked_settings']['advanced'] = [];
    }

    public function test_json_ld_returns_string_when_enabled() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $result = Cooked_SEO::json_ld( false );
        $this->assertIsString( $result );
        $this->assertStringContainsString( 'application/ld+json', $result );
    }

    public function test_page_schema_is_printed_only_for_a_recipe_the_visitor_can_view() {
        $GLOBALS['_cooked_settings']['advanced']            = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies']   = [];
        $GLOBALS['_cooked_test_queried_object_id']          = 1;
        $GLOBALS['_cooked_test_posts'][1]                   = $GLOBALS['post'];
        $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'] = [
            'cooked_version' => '2.0.0',
            'ingredients'    => [ [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'Flour' ] ],
            'nutrition'      => [ 'servings' => 2 ],
        ];
        $page_schema = function () {
            ob_start();
            Cooked_SEO::print_page_schema();
            return ob_get_clean();
        };

        $GLOBALS['_cooked_test_is_singular'] = false;
        $this->assertSame( '', $page_schema() );

        $GLOBALS['_cooked_test_is_singular'] = true;
        $this->assertSame( 1, substr_count( $page_schema(), '"@type":"Recipe"' ) );
        $this->assertStringContainsString( 'Flour', $page_schema() );
        $this->assertSame( [ 'nutrition' => [ 'servings' => 4 ] ], $GLOBALS['recipe_settings'] );

        $GLOBALS['_cooked_test_password_required'] = true;
        $this->assertSame( '', $page_schema() );

        unset( $GLOBALS['_cooked_test_is_singular'], $GLOBALS['_cooked_test_password_required'], $GLOBALS['_cooked_test_queried_object_id'], $GLOBALS['_cooked_test_posts'][1], $GLOBALS['_cooked_test_post_meta'][1] );
    }

    public function test_schema_values_returns_array() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id' => 1,
            'title' => 'Test Recipe',
            'ingredients' => [
                [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'Flour' ],
            ],
            'directions' => [
                [ 'content' => 'Mix well' ],
            ],
            'nutrition' => [
                'servings' => 4,
                'calories' => 200,
            ],
        ];
        $result = Cooked_SEO::schema_values( $recipe );
        $this->assertIsArray( $result );
        $this->assertSame( 'Recipe', $result['@type'] );
        $this->assertSame( 'Test Recipe', $result['name'] );
    }

    public function test_schema_values_has_required_schema_keys() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id' => 1,
            'title' => 'Test Recipe',
            'ingredients' => [],
            'directions' => [],
            'nutrition' => [],
        ];
        $result = Cooked_SEO::schema_values( $recipe );
        $this->assertArrayHasKey( '@context', $result );
        $this->assertArrayHasKey( '@type', $result );
        $this->assertArrayHasKey( 'name', $result );
        $this->assertArrayHasKey( 'recipeIngredient', $result );
        $this->assertArrayHasKey( 'recipeInstructions', $result );
    }

    public function test_schema_values_uses_unencoded_seo_description() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id' => 1,
            'title' => 'Test Recipe',
            'seo_description' => 'you\'ll love this "recipe"',
            'ingredients' => [],
            'directions' => [],
            'nutrition' => [],
        ];
        $result = Cooked_SEO::schema_values( $recipe );
        $this->assertSame( 'you\'ll love this "recipe"', $result['description'] );
        $this->assertStringNotContainsString( '&quot;', $result['description'] );
        $this->assertStringNotContainsString( '&#039;', $result['description'] );
    }

    public function test_schema_values_decodes_encoded_seo_description() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id' => 1,
            'title' => 'Test Recipe',
            'seo_description' => 'you&#039;ll love this &quot;recipe&quot;',
            'ingredients' => [],
            'directions' => [],
            'nutrition' => [],
        ];
        $result = Cooked_SEO::schema_values( $recipe );
        $this->assertSame( 'you\'ll love this "recipe"', $result['description'] );
    }

    public function test_schema_values_normalizes_string_cook_times() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id' => 1,
            'title' => 'Test Recipe',
            'cook_time' => '5 minutes',
            'prep_time' => 15,
            'ingredients' => [],
            'directions' => [],
            'nutrition' => [ 'servings' => 4 ],
        ];
        $result = Cooked_SEO::schema_values( $recipe );
        $this->assertSame( 'PT0H5M', $result['cookTime'] );
        $this->assertSame( 'PT0H15M', $result['prepTime'] );
        $this->assertSame( 'PT0H20M', $result['totalTime'] );
    }

    public function test_schema_values_adds_rest_time_to_total_time_only() {
        $GLOBALS['_cooked_settings']['advanced'] = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id' => 1,
            'title' => 'Test Recipe',
            'prep_time' => 15,
            'rest_time' => '60 minutes',
            'cook_time' => 30,
            'ingredients' => [],
            'directions' => [],
            'nutrition' => [ 'servings' => 4 ],
        ];
        $result = Cooked_SEO::schema_values( $recipe );
        $this->assertSame( 'PT0H15M', $result['prepTime'] );
        $this->assertSame( 'PT0H30M', $result['cookTime'] );
        $this->assertSame( 'PT1H45M', $result['totalTime'] );
        $this->assertArrayNotHasKey( 'restTime', $result );
    }

    public function test_schema_values_uses_the_total_time_of_the_recipe() {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [ 'cp_recipe_category' ];
        $recipe = [
            'id'         => 1,
            'title'      => 'Test Recipe',
            'prep_time'  => 10,
            'cook_time'  => 20,
            'total_time' => 480,
            'nutrition'  => [ 'servings' => 4 ],
        ];
        $this->assertSame( 'PT8H0M', Cooked_SEO::schema_values( $recipe )['totalTime'] );

        foreach ( [ 0, '' ] as $empty ) {
            $this->assertSame( 'PT0H30M', Cooked_SEO::schema_values( [ 'total_time' => $empty ] + $recipe )['totalTime'] );
        }

        unset( $recipe['prep_time'], $recipe['cook_time'] );
        $this->assertSame( 'PT8H0M', Cooked_SEO::schema_values( $recipe )['totalTime'] );
    }

    /**
     * @dataProvider unsaturated_fats
     */
    public function test_schema_values_adds_unsaturated_fats_stored_as_text( $mono, $poly, $expected ) {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $result = Cooked_SEO::schema_values(
            [
                'id'        => 1,
                'nutrition' => [ 'monounsaturated_fat' => $mono, 'polyunsaturated_fat' => $poly ],
            ]
        );

        $this->assertSame( $expected, $result['nutrition']['unsaturatedFatContent'] ?? '' );
    }

    public function unsaturated_fats() {
        return [
            'numbers'       => [ '1.5', '2', '3.5 g' ],
            'decimal comma' => [ '1,5', '2', '3.5 g' ],
            'with a unit'   => [ '0.5g', '', '0.5 g' ],
            'less than'     => [ '<1', '2', '3 g' ],
            'only text'     => [ 'trace', 'n/a', '' ],
            'empty'         => [ '', false, '' ],
        ];
    }

    public function test_schema_values_uses_plain_text_and_decimal_points_for_nutrition() {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $nutrition = Cooked_SEO::schema_values(
            [
                'id'        => 1,
                'nutrition' => [
                    'calories'     => '1,250',
                    'fat'          => '1,5',
                    'carbs'        => '&lt;1',
                    'protein'      => '1 1/2',
                    'sodium'       => 20,
                    'serving_size' => '1,5 cups',
                ],
            ]
        )['nutrition'];

        $this->assertSame( '1250 Calories', $nutrition['calories'] );
        $this->assertSame( '1.5 g', $nutrition['fatContent'] );
        $this->assertSame( '<1 g', $nutrition['carbohydrateContent'] );
        $this->assertSame( '1 1/2 g', $nutrition['proteinContent'] );
        $this->assertSame( '20 mg', $nutrition['sodiumContent'] );
        $this->assertSame( '1,5 cups', $nutrition['servingSize'] );
        $this->assertArrayNotHasKey( 'sugarContent', $nutrition );
    }

    /**
     * @dataProvider recipe_yields
     */
    public function test_schema_values_keeps_the_servings_as_entered_in_the_yield( $servings, $expected ) {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $result = Cooked_SEO::schema_values(
            [
                'id'        => 1,
                'nutrition' => [ 'servings' => $servings ],
            ]
        );

        $this->assertSame( $expected, $result['recipeYield'] );
    }

    public function recipe_yields() {
        return [
            'one'           => [ '1', '1 Serving' ],
            'several'       => [ 4, '4 Servings' ],
            'decimal'       => [ '4.5', '4.5 Servings' ],
            'decimal comma' => [ '1,5', '1.5 Servings' ],
            'half'          => [ '0.5', '0.5 Serving' ],
            'empty'         => [ '', '1 Serving' ],
        ];
    }

    /**
     * @dataProvider nutrition_without_values
     */
    public function test_schema_values_has_no_nutrition_without_values( $nutrition ) {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $this->assertArrayNotHasKey( 'nutrition', Cooked_SEO::schema_values( [ 'id' => 1, 'nutrition' => $nutrition ] ) );
    }

    public static function nutrition_without_values() {
        return [
            'nothing'           => [ [] ],
            'empty fields'      => [ [ 'servings' => '4', 'calories' => '', 'fat' => '', 'sodium' => false ] ],
            'serving size only' => [ [ 'servings' => '4', 'serving_size' => '1 cup', 'calories' => '' ] ],
        ];
    }

    public function test_schema_values_leaves_out_calories_when_only_other_values_are_filled_in() {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $result = Cooked_SEO::schema_values( [ 'id' => 1, 'nutrition' => [ 'calories' => '', 'fat' => '5' ] ] );

        $this->assertSame( [ '@type' => 'NutritionInformation', 'fatContent' => '5 g' ], $result['nutrition'] );
    }

    public function test_schema_values_has_no_image_for_a_step_without_a_photo() {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $result = Cooked_SEO::schema_values( [ 'id' => 1, 'directions' => [ [ 'content' => 'Mix well' ] ] ] );

        $this->assertArrayNotHasKey( 'image', $result['recipeInstructions'][0] );
    }

    public function test_schema_values_has_an_image_only_for_a_recipe_with_a_featured_image() {
        $GLOBALS['_cooked_settings']['advanced']          = [];
        $GLOBALS['_cooked_settings']['recipe_taxonomies'] = [];

        $this->assertArrayNotHasKey( 'image', Cooked_SEO::schema_values( [ 'id' => 1 ] ) );

        $GLOBALS['_cooked_test_thumbnails'] = [ 1 => 42 ];
        $result                             = Cooked_SEO::schema_values( [ 'id' => 1 ] );
        unset( $GLOBALS['_cooked_test_thumbnails'] );

        $this->assertSame( 'http://example.com/thumbnail.jpg', $result['image'] );
    }
}
