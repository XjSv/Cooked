<?php
/**
 * Ability that merges ingredients
 *
 * @package     Cooked
 * @subpackage  Abilities
 * @since       2.0.0
 */

namespace Cooked\Abilities;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ShoppingList Class
 *
 * @since 2.0.0
 */
class ShoppingList {

    /**
     * Runs the cooked/get-shopping-list ability.
     *
     * @param array<string, mixed> $input Input.
     * @return array<string, mixed>|\WP_Error
     */
    public static function get( $input ) {
        $rows        = [];
        $recipes     = [];
        $unavailable = [];

        foreach ( (array) ( $input['recipes'] ?? [] ) as $wanted ) {
            $wanted = (array) $wanted;
            $post   = RecipeReader::readable( $wanted['id'] ?? 0 );
            if ( ! $post ) {
                $unavailable[] = absint( $wanted['id'] ?? 0 );
                continue;
            }

            $settings  = (array) \Cooked_Recipes::get_settings( $post->ID );
            $original  = \Cooked_Measurements::servings_number( $settings['nutrition']['servings'] ?? 1 );
            $servings  = isset( $wanted['servings'] ) ? (float) $wanted['servings'] : $original;
            $recipes[] = [
                'id'       => $post->ID,
                'title'    => RecipeReader::title( $post ),
                'servings' => $servings,
            ];

            foreach ( RecipeReader::items( $settings, 'ingredients' ) as $ingredient ) {
                self::add( $rows, $ingredient, $servings / $original, $post->ID );
            }
        }

        if ( ! $recipes ) {
            return RecipeReader::not_found();
        }

        $system = RecipeReader::system( $input );
        $items  = [];
        foreach ( $rows as $row ) {
            $row['amounts'] = self::amounts( $row['amounts'], $row['name'], $system );
            $row['recipes'] = array_values( array_unique( $row['recipes'] ) );
            $items[]        = $row;
        }

        return [
            'items'       => $items,
            'recipes'     => $recipes,
            'unavailable' => $unavailable,
        ];
    }

    /**
     * Adds an ingredient to the list.
     *
     * @param array<string, array<string, mixed>> $rows       List by ingredient name, by reference.
     * @param array<string, mixed>                $ingredient Ingredient.
     * @param float|int                           $scale      Servings multiplier.
     * @param int                                 $recipe_id  Recipe ID.
     * @return void
     */
    private static function add( &$rows, $ingredient, $scale, $recipe_id ) {
        $name = trim( (string) preg_replace( '/\s+/u', ' ', \Cooked_SEO::plain_text( (string) ( $ingredient['name'] ?? '' ) ) ) );
        if ( '' === $name || ! empty( $ingredient['section_heading_name'] ) ) {
            return;
        }

        $key = \Cooked_Functions::lowercase( $name );
        if ( ! isset( $rows[ $key ] ) ) {
            $rows[ $key ] = [
                'name'           => $name,
                'amounts'        => [],
                'without_amount' => false,
                'recipes'        => [],
            ];
        }
        $rows[ $key ]['recipes'][] = $recipe_id;

        $measurements = new \Cooked_Measurements();
        $amount       = (string) $measurements->cleanup_amount( $ingredient['amount'] ?? '' );
        $number       = (float) $measurements->calculate( $amount ) * $scale;
        if ( $number <= 0 ) {
            $rows[ $key ]['without_amount'] = true;
            return;
        }

        $unit  = (string) ( $ingredient['measurement'] ?? '' );
        $total = $rows[ $key ]['amounts'][ $unit ] ?? [
            'number'  => 0,
            'decimal' => false,
        ];

        $rows[ $key ]['amounts'][ $unit ] = [
            'number'  => $total['number'] + $number,
            // As on the recipe page, an amount typed with a decimal point is not shown as a fraction.
            'decimal' => $total['decimal'] || ( false === strpos( $amount, '/' ) && false !== strpos( $amount, '.' ) ),
        ];
    }

    /**
     * The amounts of one ingredient, converted if asked for and ready to show.
     *
     * @param array<string, array{number: float, decimal: bool}> $totals Totals by unit.
     * @param string                                             $name   Ingredient name.
     * @param string                                             $system metric, imperial, or '' to keep the units.
     * @return array<int, array{amount: string, decimal: float, unit: string}>
     */
    private static function amounts( $totals, $name, $system ) {
        $units     = \Cooked_Measurements::get();
        $options   = \Cooked_Recipes::unit_conversion_options();
        $converted = [];

        foreach ( $totals as $unit => $total ) {
            $source = $units[ $unit ]['system'] ?? '';
            $result = $system && $source && $source !== $system
                ? \Cooked_Unit_Converter::convert_for_ingredient( $total['number'], $unit, $name, $system, $options )
                : null;
            if ( $result && ! isset( $units[ $result['unit'] ] ) ) {
                $result = null;
            }

            $key      = $result ? $result['unit'] : $unit;
            $previous = $converted[ $key ] ?? [
                'number'    => 0,
                'decimal'   => false,
                'converted' => false,
            ];

            $converted[ $key ] = [
                'number'    => $previous['number'] + ( $result ? $result['amount'] : $total['number'] ),
                'decimal'   => $previous['decimal'] || $total['decimal'],
                'converted' => $previous['converted'] || $result,
            ];
        }

        $measurements = new \Cooked_Measurements();
        $amounts      = [];
        foreach ( $converted as $unit => $total ) {
            $amount = $total['converted']
                ? \Cooked_Unit_Converter::format_converted_amount( $total['number'], $unit, $options['round_converted'] )
                : $measurements->format_amount( $total['number'], $total['decimal'] ? 'decimal' : 'fraction', true );

            $amounts[] = [
                'amount'  => RecipeReader::decode( $amount ),
                'decimal' => round( $total['number'], 4 ),
                'unit'    => isset( $units[ $unit ] ) ? RecipeReader::decode( \Cooked_Measurements::singular_plural( $units[ $unit ]['singular_abbr'], $units[ $unit ]['plural_abbr'], $total['number'] ) ) : '',
            ];
        }

        return $amounts;
    }
}
