<?php
/**
 * Cooked SEO Functions
 *
 * @package     Cooked
 * @subpackage  SEO Functions
 * @since       1.0.0
 */

namespace Cooked\Recipe;

use Cooked\Blocks\PostRecipes;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seo Class
 *
 * This class outputs the recipe structured data.
 *
 * @since 1.0.0
 */
class Seo {

    /**
     * The recipe schema as a JSON-LD script tag.
     *
     * @param array<string, mixed>|false $recipe Recipe settings.
     * @return string
     */
    public static function json_ld( $recipe = false ) {
        global $_cooked_settings;

        if ( ! isset( $_cooked_settings['advanced'] ) || ( isset( $_cooked_settings['advanced'] ) && ! in_array( 'disable_schema_output', $_cooked_settings['advanced'], true ) ) ) {
            $schema_values = self::schema_values( $recipe );
            if ( empty( $schema_values ) ) {
                return '';
            }

            $schema_values_json = wp_json_encode( $schema_values, JSON_HEX_TAG );

            $schema_html      = '<script type="application/ld+json">';
                $schema_html .= $schema_values_json;
            $schema_html     .= '</script>';

            return apply_filters( 'cooked_schema_html', $schema_html, $recipe );
        } else {
            return '';
        }
    }

    /**
     * Prints the schema of the recipe a page is for, whatever template shows the recipe.
     *
     * @since 2.0.0
     * @return void
     */
    public static function print_page_schema() {
        $recipe_id = get_queried_object_id();

        if ( ! is_singular( 'cp_recipe' ) || post_password_required( $recipe_id ) || ! \Cooked_Recipes::visitor_can_view( $recipe_id ) ) {
            return;
        }

        self::print_schema( $recipe_id );
    }

    /**
     * Prints the schema of a recipe.
     *
     * @since 2.0.0
     * @param int $recipe_id Recipe ID.
     * @return void
     */
    public static function print_schema( $recipe_id ) {
        global $recipe_settings;

        // Ingredient amounts depend on this global.
        $previous_settings = $recipe_settings;
        $recipe_settings   = (array) \Cooked_Recipes::get_settings( $recipe_id );

        echo self::json_ld( $recipe_settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD from wp_json_encode.

        $recipe_settings = $previous_settings;
    }

    /**
     * Recipe text without shortcodes, HTML tags and entities.
     *
     * @since 2.0.0
     * @param string $text Text.
     * @return string
     */
    public static function plain_text( $text ) {
        return self::decode( wp_strip_all_tags( (string) preg_replace( '~(?:\[/?)[^/\]]+/?\]~s', '', $text ) ) );
    }

    /**
     * Turns HTML entities into characters: search engines read the schema as plain text.
     *
     * @since 2.0.0
     * @param string $text Text.
     * @return string
     */
    private static function decode( $text ) {
        return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /**
     * The recipe schema (schema.org Recipe) as an array.
     *
     * @param array<string, mixed>|false $recipe Recipe settings.
     * @return array<string, mixed>
     */
    public static function schema_values( $recipe = false ) {
        global $_cooked_settings;

        if ( ! $recipe ) :
            global $post;
            $recipe = \Cooked_Recipes::get_settings( $post->ID );
            $rpost  = get_post( $post->ID );
        else :
            $rpost = get_post( $recipe['id'] );
        endif;

        if ( ! $rpost || ! is_array( $recipe ) ) {
            return [];
        }

        $_nutrition_facts = \Cooked_Measurements::nutrition_facts();

        $recipe_thumbnail = has_post_thumbnail( $rpost ) ? get_the_post_thumbnail_url( $rpost, 'cooked-medium' ) : '';
        $recipe_author    = \Cooked_Users::format_author_name( get_the_author_meta( 'display_name', (int) $rpost->post_author ) );
        if ( ! $recipe_author ) :
            $recipe_author = '';
        endif;

        $ingredients = [];
        if ( isset( $recipe['ingredients'] ) && ! empty( $recipe['ingredients'] ) ) :
            foreach ( $recipe['ingredients'] as $ing ) :
                if ( isset( $ing['section_heading_name'] ) ) :
					continue;
endif;
                $ingredient = \Cooked_Recipes::single_ingredient( $ing, false, true );
                if ( ! empty( $ingredient ) ) :
                    $ingredients[] = self::plain_text( $ingredient );
                endif;
            endforeach;
        endif;

        $steps_url  = PostRecipes::steps_url( $rpost->ID );
        $recipe_url = $steps_url ? $steps_url : get_permalink( $rpost );
        $directions = [];
        if ( isset( $recipe['directions'] ) && ! empty( $recipe['directions'] ) ) :
            $number = 1;

            foreach ( $recipe['directions'] as $dir ) :
                if ( isset( $dir['section_heading_name'] ) ) :
                    continue;
                endif;

                $direction = \Cooked_Recipes::single_direction( $dir, false, true );
                if ( ! empty( $direction ) ) :
                    $image_id = isset( $dir['image'] ) ? $dir['image'] : false;

                    $image = '';
                    if ( $image_id ) :
                        $image = wp_get_attachment_image_src( $image_id, 'full' );
                        $image = $image ? $image[0] : '';
                    endif;

                    $step = [
                        '@type' => 'HowToStep',
                        /* translators: %d: step number */
                        'name'  => sprintf( __( 'Step %d', 'cooked' ), $number ),
                        'text'  => self::plain_text( $direction ),
                        'url'   => $recipe_url . '#' . PostRecipes::step_anchor( $rpost->ID, $number, ! $steps_url ),
                    ];
                    if ( $image ) :
                        $step['image'] = $image;
                    endif;
                    $directions[] = $step;
                endif;
                ++$number;

            endforeach;
        endif;

        $category_name = '';
        if ( in_array( 'cp_recipe_category', (array) $_cooked_settings['recipe_taxonomies'], true ) ) :
            $categories = get_the_terms( $rpost->ID, 'cp_recipe_category' );
            if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) :
                $category      = $categories[0];
                $category_name = self::decode( $category->name );
            endif;
        endif;

        $cook_time  = isset( $recipe['cook_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['cook_time'] ) : 0;
        $prep_time  = isset( $recipe['prep_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['prep_time'] ) : 0;
        $rest_time  = isset( $recipe['rest_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['rest_time'] ) : 0;
        $total_time = isset( $recipe['total_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['total_time'] ) : 0;
        if ( ! $total_time ) {
            $total_time = $cook_time + $prep_time + $rest_time;
        }

        $measurements         = new \Cooked_Measurements();
        $unsaturatedFatAmount = (float) $measurements->cleanup_amount( $recipe['nutrition']['monounsaturated_fat'] ?? '' ) + (float) $measurements->cleanup_amount( $recipe['nutrition']['polyunsaturated_fat'] ?? '' );

        if ( $unsaturatedFatAmount ) :
            $unsaturatedFatContent = $unsaturatedFatAmount . ' ' . $_nutrition_facts['main']['fat']['subs']['monounsaturated_fat']['measurement'];
        else :
            $unsaturatedFatContent = '';
        endif;

        // schema.org wants a decimal point. The serving size is free text.
        $nutrition = isset( $recipe['nutrition'] ) && is_array( $recipe['nutrition'] ) ? $recipe['nutrition'] : [];
        foreach ( $nutrition as $key => $value ) :
            if ( is_string( $value ) ) :
                $value             = self::decode( $value );
                $nutrition[ $key ] = 'serving_size' === $key ? $value : $measurements->locale_formatted( $value );
            endif;
        endforeach;

        $description = '';
        if ( ! empty( $recipe['seo_description'] ) ) :
            $description = self::plain_text( wp_specialchars_decode( $recipe['seo_description'], ENT_QUOTES ) );
        elseif ( ! empty( $recipe['excerpt'] ) ) :
            $description = self::plain_text( $recipe['excerpt'] );
        elseif ( ! empty( $recipe['title'] ) ) :
            $description = self::decode( $recipe['title'] );
        endif;

        $servings = \Cooked_Measurements::servings_number( $recipe['nutrition']['servings'] ?? 1 );
        /* translators: singular and plural "serving" sizes */
        $recipe_yield = sprintf( _n( '%s Serving', '%s Servings', (int) ceil( $servings ), 'cooked' ), $servings );

        $nutrition_values = array_filter(
            [
                'calories'              => ( isset( $nutrition['calories'] ) && $nutrition['calories'] ? $nutrition['calories'] . ' ' . $_nutrition_facts['mid']['calories']['name'] : '' ),
                'carbohydrateContent'   => ( isset( $nutrition['carbs'] ) && $nutrition['carbs'] ? $nutrition['carbs'] . ' ' . $_nutrition_facts['main']['carbs']['measurement'] : '' ),
                'cholesterolContent'    => ( isset( $nutrition['cholesterol'] ) && $nutrition['cholesterol'] ? $nutrition['cholesterol'] . ' ' . $_nutrition_facts['main']['cholesterol']['measurement'] : '' ),
                'fatContent'            => ( isset( $nutrition['fat'] ) && $nutrition['fat'] ? $nutrition['fat'] . ' ' . $_nutrition_facts['main']['fat']['measurement'] : '' ),
                'fiberContent'          => ( isset( $nutrition['fiber'] ) && $nutrition['fiber'] ? $nutrition['fiber'] . ' ' . $_nutrition_facts['main']['carbs']['subs']['fiber']['measurement'] : '' ),
                'proteinContent'        => ( isset( $nutrition['protein'] ) && $nutrition['protein'] ? $nutrition['protein'] . ' ' . $_nutrition_facts['main']['protein']['measurement'] : '' ),
                'saturatedFatContent'   => ( isset( $nutrition['sat_fat'] ) && $nutrition['sat_fat'] ? $nutrition['sat_fat'] . ' ' . $_nutrition_facts['main']['fat']['subs']['sat_fat']['measurement'] : '' ),
                'servingSize'           => ( isset( $nutrition['serving_size'] ) && $nutrition['serving_size'] ? $nutrition['serving_size'] : '' ),
                'sodiumContent'         => ( isset( $nutrition['sodium'] ) && $nutrition['sodium'] ? $nutrition['sodium'] . ' ' . $_nutrition_facts['main']['sodium']['measurement'] : '' ),
                'sugarContent'          => ( isset( $nutrition['sugars'] ) && $nutrition['sugars'] ? $nutrition['sugars'] . ' ' . $_nutrition_facts['main']['carbs']['subs']['sugars']['measurement'] : '' ),
                'transFatContent'       => ( isset( $nutrition['trans_fat'] ) && $nutrition['trans_fat'] ? $nutrition['trans_fat'] . ' ' . $_nutrition_facts['main']['fat']['subs']['trans_fat']['measurement'] : '' ),
                'unsaturatedFatContent' => $unsaturatedFatContent,
            ]
        );

        $schema_array = false;
        $schema_data  = [
            '@context'           => 'http://schema.org',
            '@type'              => 'Recipe',
            'author'             => [
                '@type' => 'Person',
                'name'  => self::decode( $recipe_author ),
            ],
            'datePublished'      => get_the_date( 'Y-m-d', $rpost ),
            'name'               => ( isset( $recipe['title'] ) ? self::decode( $recipe['title'] ) : '' ),
            'description'        => $description,
            'recipeIngredient'   => $ingredients,
            'recipeCategory'     => $category_name,
            'recipeYield'        => $recipe_yield,
            'cookTime'           => \Cooked_Measurements::time_format( $cook_time, 'iso' ),
            'prepTime'           => \Cooked_Measurements::time_format( $prep_time, 'iso' ),
            'totalTime'          => \Cooked_Measurements::time_format( $total_time, 'iso' ),
            'recipeInstructions' => $directions,
        ];

        if ( $recipe_thumbnail ) :
            $schema_data['image'] = $recipe_thumbnail;
        endif;

        // A serving size alone says nothing about the nutrition.
        if ( array_diff_key( $nutrition_values, [ 'servingSize' => '' ] ) ) :
            $schema_data['nutrition'] = [ '@type' => 'NutritionInformation' ] + $nutrition_values;
        endif;

        $schema_array = apply_filters( 'cooked_schema_array', $schema_data, $rpost, $recipe );

        return $schema_array;
    }
}
