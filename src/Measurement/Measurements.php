<?php
/**
 * Cooked Measurement Functions
 *
 * @package     Cooked
 * @subpackage  Measurement Functions
 * @since       1.0.0
 */

namespace Cooked\Measurement;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use NXP\MathExecutor;

/**
 * Measurements Class
 *
 * This class handles the Cooked Measurements.
 *
 * @since 1.0.0
 */
class Measurements {

    /**
     * Matches a unit as written ("cups", "Tbsp.", "teaspoon") to a measurement key.
     *
     * Checks the key, its variations, singular and plural names and abbreviations, without a
     * trailing full stop. The case as written comes first ("T" is a tablespoon, "t" a teaspoon),
     * then any case. Importers use it to map other plugins' free-text units.
     *
     * @since 2.0.0
     * @param string                                   $unit         Unit as written.
     * @param array<string, array<string, mixed>>|null $measurements Measurements (default: get()).
     * @return string|false Measurement key, or false when nothing matches.
     */
    public static function match( $unit, $measurements = null ) {
        $unit = rtrim( trim( (string) $unit ), '.' );
        if ( '' === $unit ) {
            return false;
        }

        $measurements = null === $measurements ? self::get() : $measurements;

        if ( isset( $measurements[ $unit ] ) ) {
            return $unit;
        }

        $unit_lower  = \Cooked_Functions::lowercase( $unit );
        $lower_match = isset( $measurements[ $unit_lower ] ) ? $unit_lower : false;

        foreach ( $measurements as $key => $measurement ) {
            foreach ( self::names( $measurement ) as $name ) {
                $name = rtrim( $name, '.' );
                if ( $name === $unit ) {
                    return $key;
                }
                if ( false === $lower_match && \Cooked_Functions::lowercase( $name ) === $unit_lower ) {
                    $lower_match = $key;
                }
            }
        }

        return $lower_match;
    }

    /**
     * Every way a unit is written: its variations, and its names and abbreviations in the current
     * language.
     *
     * @since 2.0.0
     * @param array<string, mixed> $measurement One measurement from get().
     * @return string[]
     */
    public static function names( $measurement ) {
        $names = isset( $measurement['variations'] ) && is_array( $measurement['variations'] ) ? $measurement['variations'] : [];

        foreach ( [ 'singular', 'plural', 'singular_abbr', 'plural_abbr' ] as $field ) {
            if ( isset( $measurement[ $field ] ) ) {
                $names[] = $measurement[ $field ];
                // Some translations add a note, as in "cuillère à café (5ml)".
                $names[] = preg_replace( '/\s*\([^)]*\)/', '', (string) $measurement[ $field ] );
            }
        }

        return array_values( array_unique( array_filter( array_map( 'strval', $names ) ) ) );
    }

    /**
     * Maps an imported ingredient's amount, unit and name to Cooked's fields. A unit Cooked
     * does not know ("large", "cloves", "can") stays as words at the start of the name, so
     * "1 large egg" still reads that way instead of losing the word.
     *
     * @since 2.0.0
     * @param string                                   $amount       Amount as written.
     * @param string                                   $unit         Unit as written.
     * @param string                                   $name         Ingredient name.
     * @param array<string, array<string, mixed>>|null $measurements Measurements (default: get()).
     * @return array{amount: string, measurement: string, name: string}
     */
    public static function import_ingredient_parts( $amount, $unit, $name, $measurements = null ) {
        $unit = trim( (string) $unit );
        $name = trim( (string) $name );
        $key  = self::match( $unit, $measurements );

        if ( ! $key && '' !== $unit ) {
            $name = trim( $unit . ' ' . $name );
        }

        return [
            'amount'      => trim( (string) $amount ),
            'measurement' => $key ? $key : '',
            'name'        => $name,
        ];
    }

    /**
     * Whether an amount is a range such as "2-3", which Cooked does not support.
     *
     * @since 2.0.0
     * @param mixed $amount Amount as entered.
     * @return bool
     */
    public static function is_range( $amount ) {
        $number = '[\d\x{00BC}-\x{00BE}\x{2150}-\x{215E}]';
        $amount = is_scalar( $amount ) ? html_entity_decode( (string) $amount, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';

        return 1 === preg_match( '/' . $number . '\s*[-\x{2013}\x{2014}]\s*' . $number . '/u', $amount );
    }

    /**
     * Describes the ingredients and substitutes of an imported recipe that have a range as amount.
     *
     * @since 2.0.0
     * @param string                           $title       Recipe title.
     * @param array<int, array<string, mixed>> $ingredients Ingredients.
     * @return string The title and those ingredients, or '' without any.
     */
    public static function range_report( $title, $ingredients ) {
        $ranges = [];
        foreach ( $ingredients as $ingredient ) {
            foreach ( array_merge( [ $ingredient ], \Cooked_Recipes::ingredient_substitutions( $ingredient ) ) as $item ) {
                if ( isset( $item['amount'] ) && self::is_range( $item['amount'] ) ) {
                    $ranges[] = trim( $item['amount'] . ' ' . ( isset( $item['name'] ) ? $item['name'] : '' ) );
                }
            }
        }

        return $ranges ? html_entity_decode( $title . ': ' . implode( ', ', $ranges ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
    }

    /**
     * The measurement units (filterable).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get() {

        // Use the "cooked_measurements" filter to add your own measurements.
        $measurements = apply_filters(
            'cooked_measurements',
            [
				'g'       => [
					'singular_abbr' => _x( 'g', 'Grams Abbreviation (Singular)', 'cooked' ),
					'plural_abbr'   => _x( 'g', 'Grams Abbreviation (Plural)', 'cooked' ),
					'singular'      => __( 'gram', 'cooked' ),
					'plural'        => __( 'grams', 'cooked' ),
					'system'        => 'metric',
					'variations'    => [ 'g', 'g.', 'gram', 'grams' ],
				],
				'kg'      => [
					'singular_abbr' => _x( 'kg', 'Kilograms Abbreviation (Singular)', 'cooked' ),
					'plural_abbr'   => _x( 'kg', 'Kilograms Abbreviation (Plural)', 'cooked' ),
					'singular'      => __( 'kilogram', 'cooked' ),
					'plural'        => __( 'kilograms', 'cooked' ),
					'system'        => 'metric',
					'variations'    => [ 'kg', 'kg.', 'kilogram', 'kilograms' ],
				],
				'mg'      => [
					'singular_abbr' => __( 'mg', 'cooked' ),
					'plural_abbr'   => __( 'mg', 'cooked' ),
					'singular'      => __( 'milligram', 'cooked' ),
					'plural'        => __( 'milligrams', 'cooked' ),
					'system'        => 'metric',
					'variations'    => [ 'mg', 'mg.', 'milligram', 'milligrams' ],
				],
				'oz'      => [
					'singular_abbr' => __( 'oz', 'cooked' ),
					'plural_abbr'   => __( 'oz', 'cooked' ),
					'singular'      => __( 'ounce', 'cooked' ),
					'plural'        => __( 'ounces', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'oz', 'oz.', 'ounce', 'ounces' ],
				],
				'floz'    => [
					'singular_abbr' => __( 'fl oz', 'cooked' ),
					'plural_abbr'   => __( 'fl oz', 'cooked' ),
					'singular'      => __( 'fluid ounce', 'cooked' ),
					'plural'        => __( 'fluid ounces', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'fl oz', 'fl oz.', 'fl. oz.', 'fluid ounce', 'fluid ounces' ],
				],
				'cup'     => [
					'singular_abbr' => __( 'cup', 'cooked' ),
					'plural_abbr'   => __( 'cups', 'cooked' ),
					'singular'      => __( 'cup', 'cooked' ),
					'plural'        => __( 'cups', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'c', 'c.', 'cup', 'cups' ],
				],
				'tsp'     => [
					'singular_abbr' => __( 'tsp', 'cooked' ),
					'plural_abbr'   => __( 'tsp', 'cooked' ),
					'singular'      => __( 'teaspoon', 'cooked' ),
					'plural'        => __( 'teaspoons', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 't', 'tsp.', 'tsp', 'teaspoon', 'teaspoons' ],
				],
				'tbsp'    => [
					'singular_abbr' => __( 'tbsp', 'cooked' ),
					'plural_abbr'   => __( 'tbsp', 'cooked' ),
					'singular'      => __( 'tablespoon', 'cooked' ),
					'plural'        => __( 'tablespoons', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'T', 'tbl.', 'tbl', 'tbs.', 'tbs', 'tbsp.', 'tbsp', 'tablespoon', 'tablespoons' ],
				],
				'dl'      => [
					'singular_abbr' => __( 'dl', 'cooked' ),
					'plural_abbr'   => __( 'dl', 'cooked' ),
					'singular'      => __( 'deciliter', 'cooked' ),
					'plural'        => __( 'deciliters', 'cooked' ),
					'system'        => 'metric',
					'variations'    => [ 'dl', 'dl.', 'deciliter', 'deciliters' ],
				],
				'ml'      => [
					'singular_abbr' => __( 'ml', 'cooked' ),
					'plural_abbr'   => __( 'ml', 'cooked' ),
					'singular'      => __( 'milliliter', 'cooked' ),
					'plural'        => __( 'milliliters', 'cooked' ),
					'system'        => 'metric',
					'variations'    => [ 'ml', 'ml.', 'mL', 'mL.', 'cc', 'milliliter', 'milliliters', 'millilitre', 'millilitres' ],
				],
				'l'       => [
					'singular_abbr' => __( 'l', 'cooked' ),
					'plural_abbr'   => __( 'l', 'cooked' ),
					'singular'      => __( 'liter', 'cooked' ),
					'plural'        => __( 'liters', 'cooked' ),
					'system'        => 'metric',
					'variations'    => [ 'l', 'l.', 'L', 'L.', 'liter', 'liters', 'litre', 'litres' ],
				],
				'stick'   => [
					'singular_abbr' => __( 'stick', 'cooked' ),
					'plural_abbr'   => __( 'sticks', 'cooked' ),
					'singular'      => __( 'stick', 'cooked' ),
					'plural'        => __( 'sticks', 'cooked' ),
					'variations'    => [ 'stick', 'sticks' ],
				],
				'lb'      => [
					'singular_abbr' => __( 'lb', 'cooked' ),
					'plural_abbr'   => __( 'lbs', 'cooked' ),
					'singular'      => __( 'pound', 'cooked' ),
					'plural'        => __( 'pounds', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'lb', 'lbs', 'lb.', 'lbs.', 'pound', 'pounds' ],
				],
				'dash'    => [
					'singular_abbr' => __( 'dash', 'cooked' ),
					'plural_abbr'   => __( 'dashes', 'cooked' ),
					'singular'      => __( 'dash', 'cooked' ),
					'plural'        => __( 'dashes', 'cooked' ),
					'variations'    => [ 'dash', 'dashes' ],
				],
				'drop'    => [
					'singular_abbr' => __( 'drop', 'cooked' ),
					'plural_abbr'   => __( 'drops', 'cooked' ),
					'singular'      => __( 'drop', 'cooked' ),
					'plural'        => __( 'drops', 'cooked' ),
					'variations'    => [ 'drop', 'drops' ],
				],
				'gal'     => [
					'singular_abbr' => __( 'gal', 'cooked' ),
					'plural_abbr'   => __( 'gals', 'cooked' ),
					'singular'      => __( 'gallon', 'cooked' ),
					'plural'        => __( 'gallons', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'G', 'G.', 'gal', 'gal.', 'gallon', 'gallons' ],
				],
				'pinch'   => [
					'singular_abbr' => __( 'pinch', 'cooked' ),
					'plural_abbr'   => __( 'pinches', 'cooked' ),
					'singular'      => __( 'pinch', 'cooked' ),
					'plural'        => __( 'pinches', 'cooked' ),
					'variations'    => [ 'pinch', 'pinches' ],
				],
				'pt'      => [
					'singular_abbr' => __( 'pt', 'cooked' ),
					'plural_abbr'   => __( 'pt', 'cooked' ),
					'singular'      => __( 'pint', 'cooked' ),
					'plural'        => __( 'pints', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'p', 'p.', 'pt', 'pt.', 'pts', 'pts.', 'fl pt', 'fl. pt.', 'pint', 'pints' ],
				],
				'qt'      => [
					'singular_abbr' => __( 'qt', 'cooked' ),
					'plural_abbr'   => __( 'qts', 'cooked' ),
					'singular'      => __( 'quart', 'cooked' ),
					'plural'        => __( 'quarts', 'cooked' ),
					'system'        => 'imperial',
					'variations'    => [ 'q', 'q.', 'qt', 'qt.', 'qts', 'qts.', 'fl qt', 'fl. qt.', 'quart', 'quarts' ],
				],
				'drizzle' => [
					'singular_abbr' => __( 'drizzle', 'cooked' ),
					'plural_abbr'   => __( 'drizzle', 'cooked' ),
					'singular'      => __( 'Drizzle', 'cooked' ),
					'plural'        => __( 'Drizzle', 'cooked' ),
					'variations'    => [ 'drizzle' ],
				],
				'clove'   => [
					'singular_abbr' => __( 'clove', 'cooked' ),
					'plural_abbr'   => __( 'cloves', 'cooked' ),
					'singular'      => __( 'clove', 'cooked' ),
					'plural'        => __( 'cloves', 'cooked' ),
					'variations'    => [ 'clove', 'cloves' ],
				],
				'bunch'   => [
					'singular_abbr' => __( 'bunch', 'cooked' ),
					'plural_abbr'   => __( 'bunches', 'cooked' ),
					'singular'      => __( 'bunch', 'cooked' ),
					'plural'        => __( 'bunches', 'cooked' ),
					'variations'    => [ 'bunch', 'bunches' ],
				],
				'jar'     => [
					'singular_abbr' => __( 'jar', 'cooked' ),
					'plural_abbr'   => __( 'jars', 'cooked' ),
					'singular'      => __( 'jar', 'cooked' ),
					'plural'        => __( 'jars', 'cooked' ),
					'variations'    => [ 'jar', 'jars' ],
				],
				'can'     => [
					'singular_abbr' => __( 'can', 'cooked' ),
					'plural_abbr'   => __( 'cans', 'cooked' ),
					'singular'      => __( 'can', 'cooked' ),
					'plural'        => __( 'cans', 'cooked' ),
					'variations'    => [ 'can', 'cans' ],
				],
			]
        );

        return $measurements;
    }

    /**
     * The names of the nutrients, without the servings and serving size.
     *
     * @since 2.0.0
     * @return array<string, string> Names by slug.
     */
    public static function nutrient_names() {
        $names = [];
        foreach ( array_diff_key( self::nutrition_facts(), [ 'top' => true ] ) as $fields ) {
            foreach ( (array) $fields as $slug => $field ) {
                $names[ $slug ] = $field['name'];
                foreach ( $field['subs'] ?? [] as $sub_slug => $sub_field ) {
                    $names[ $sub_slug ] = $sub_field['name'];
                }
            }
        }

        return $names;
    }

    /**
     * The nutrition facts fields, grouped as on the label (filterable).
     *
     * @return array<string, mixed>
     */
    public static function nutrition_facts() {
        global $_cooked_settings;

        // Use the "cooked_nutrition_facts" filter to add your own nutrition facts.
        // Reference: https://www.fda.gov/food/nutrition-facts-label/daily-value-nutrition-and-supplement-facts-labels.
        $unit_g   = __( 'g', 'cooked' );
        $unit_mg  = __( 'mg', 'cooked' );
        $unit_mcg = __( 'mcg', 'cooked' );

        $nutrition_facts = apply_filters(
            'cooked_nutrition_facts',
            [
				'top'    => [
					'servings'     => [
						'name' => __( 'Servings', 'cooked' ),
						'type' => 'number',
					],
					'serving_size' => [
						'name' => __( 'Serving size', 'cooked' ),
						'type' => 'text',
					],
				],

				'mid'    => [
					'calories' => [
						'name' => __( 'Calories', 'cooked' ),
						'type' => 'number',
					],
				],

				'main'   => [
					'fat'         => [
						'name'        => __( 'Total Fat', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_g,
						'pdv'         => apply_filters( 'cooked_pdv_fat', 78 ),
						'subs'        => [
							'sat_fat'             => [
								'name'        => __( 'Saturated Fat', 'cooked' ),
								'type'        => 'number',
								'measurement' => $unit_g,
								'pdv'         => apply_filters( 'cooked_pdv_satfat', 20 ),
							],
							'trans_fat'           => [
								'name'                => __( 'Trans Fat', 'cooked' ),
								'nutrition_info_name' => __( '<i>Trans</i> Fat', 'cooked' ),
								'type'                => 'number',
								'measurement'         => $unit_g,
							],
							'monounsaturated_fat' => [
								'name'        => __( 'Monounsaturated Fat', 'cooked' ),
								'type'        => 'number',
								'measurement' => $unit_g,
							],
							'polyunsaturated_fat' => [
								'name'        => __( 'Polyunsaturated Fat', 'cooked' ),
								'type'        => 'number',
								'measurement' => $unit_g,
							],
						],
					],
					'cholesterol' => [
						'name'        => __( 'Cholesterol', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_cholesterol', 300 ),
					],
					'sodium'      => [
						'name'        => __( 'Sodium', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_sodium', 2300 ),
					],
					'carbs'       => [
						'name'        => ( isset( $_cooked_settings['carb_format'] ) && 'total' === $_cooked_settings['carb_format'] ? __( 'Total Carbohydrate', 'cooked' ) : __( 'Net Carbohydrate', 'cooked' ) ),
						'type'        => 'number',
						'measurement' => $unit_g,
						'pdv'         => apply_filters( 'cooked_pdv_carbs', 275 ),
						'subs'        => [
							'fiber'        => [
								'name'        => __( 'Dietary Fiber', 'cooked' ),
								'type'        => 'number',
								'measurement' => $unit_g,
								'pdv'         => apply_filters( 'cooked_pdv_fiber', 28 ),
							],
							'sugars'       => [
								'name'        => __( 'Total Sugars', 'cooked' ),
								'type'        => 'number',
								'measurement' => $unit_g,
								// No % Daily Value for total sugars.
							],
							'added_sugars' => [
								'name'        => __( 'Added Sugars', 'cooked' ),
								'type'        => 'number',
								'measurement' => $unit_g,
								'pdv'         => apply_filters( 'cooked_pdv_added_sugars', 50 ),
							],
						],
					],
					'protein'     => [
						'name'        => __( 'Protein', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_g,
						// No % Daily Value for protein.
					],
				],

				'bottom' => [
					'vitamin_a'        => [
						'name'        => __( 'Vitamin A', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_a', 900 ),
					],
					'vitamin_c'        => [
						'name'        => __( 'Vitamin C', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_c', 90 ),
					],
					'calcium'          => [
						'name'        => __( 'Calcium', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_calcium', 1300 ),
					],
					'iron'             => [
						'name'        => __( 'Iron', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_iron', 18 ),
					],
					'potassium'        => [
						'name'        => __( 'Potassium', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_potassium', 4700 ),
					],
					'vitamin_d'        => [
						'name'        => __( 'Vitamin D', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_d', 20 ),
					],
					'vitamin_e'        => [
						'name'        => __( 'Vitamin E', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_e', 15 ),
					],
					'vitamin_k'        => [
						'name'        => __( 'Vitamin K', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_k', 120 ),
					],
					'thiamin'          => [
						'name'        => __( 'Thiamin', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_thiamin', 1.2 ),
					],
					'riboflavin'       => [
						'name'        => __( 'Riboflavin', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_riboflavin', 1.3 ),
					],
					'niacin'           => [
						'name'        => __( 'Niacin', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_niacin', 16 ),
					],
					'vitamin_b6'       => [
						'name'        => __( 'Vitamin B6', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_b6', 1.7 ),
					],
					'folate'           => [
						'name'        => __( 'Folate', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_folate', 400 ),
					],
					'vitamin_b12'      => [
						'name'        => __( 'Vitamin B12', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_vitamin_b12', 2.4 ),
					],
					'biotin'           => [
						'name'        => __( 'Biotin', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_biotin', 30 ),
					],
					'pantothenic_acid' => [
						'name'        => __( 'Pantothenic Acid', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_pantothenic_acid', 5 ),
					],
					'phosphorus'       => [
						'name'        => __( 'Phosphorus', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_phosphorus', 1250 ),
					],
					'iodine'           => [
						'name'        => __( 'Iodine', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_iodine', 150 ),
					],
					'magnesium'        => [
						'name'        => __( 'Magnesium', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_magnesium', 420 ),
					],
					'zinc'             => [
						'name'        => __( 'Zinc', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_zinc', 11 ),
					],
					'selenium'         => [
						'name'        => __( 'Selenium', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_selenium', 55 ),
					],
					'copper'           => [
						'name'        => __( 'Copper', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_copper', 0.9 ),
					],
					'manganese'        => [
						'name'        => __( 'Manganese', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_manganese', 2.3 ),
					],
					'chromium'         => [
						'name'        => __( 'Chromium', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_chromium', 35 ),
					],
					'molybdenum'       => [
						'name'        => __( 'Molybdenum', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mcg,
						'pdv'         => apply_filters( 'cooked_pdv_molybdenum', 45 ),
					],
					'chloride'         => [
						'name'        => __( 'Chloride', 'cooked' ),
						'type'        => 'number',
						'measurement' => $unit_mg,
						'pdv'         => apply_filters( 'cooked_pdv_chloride', 2300 ),
					],
				],
			]
        );

        return $nutrition_facts;
    }

    /**
     * Picks the singular or plural text for a count.
     *
     * @param string    $singular_text Singular form.
     * @param string    $plural_text   Plural form.
     * @param float|int $count         Count.
     * @return string
     */
    public static function singular_plural( $singular_text, $plural_text, $count ) {
        if ( $count <= 1 ) :
            return $singular_text;
        else :
            return $plural_text;
        endif;
    }

    /**
     * Normalises an ingredient amount (fractions, unicode fractions, decimals).
     *
     * @param mixed $amount Amount as entered.
     * @return float|int|string
     */
    public function cleanup_amount( $amount ) {
        $fractions = self::get_fraction_array();

        foreach ( $fractions['fractions_a'] as $key => $f ) :
            $amount = str_replace( $f, ' ' . $fractions['fractions_b'][ $key ], $amount );
        endforeach;
        $amount = self::join_digit_groups( trim( (string) preg_replace( '/(?: |&nbsp;|\xC2\xA0|\xE2\x80\xAF)+/', ' ', $amount ) ) );

        $amount_parts = explode( ' ', $amount );
        if ( isset( $amount_parts[1] ) ) :
            $amount_parts[0] = preg_replace( '/[^0-9\/\.\,]/', '', $amount_parts[0] );
            $amount_parts[1] = preg_replace( '/[^0-9\/\.\,]/', '', $amount_parts[1] );
            $amount          = $amount_parts[0] . ' ' . $amount_parts[1];
        else :
            $amount = preg_replace( '/[^0-9\/\.\,]/', '', $amount );
        endif;

        $amount = self::locale_formatted( $amount );

        return $amount;
    }

    /**
     * Turns the numbers in an amount into plain decimals, e.g. 1.250,5 into 1250.5.
     *
     * The site's thousands separator only counts as one when it groups three digits.
     *
     * @param mixed $amount Amount.
     * @return string
     */
    public function locale_formatted( $amount ) {
        global $wp_locale;

        $thousands = isset( $wp_locale ) ? $wp_locale->number_format['thousands_sep'] : ',';

        return (string) preg_replace_callback(
            '/[\d.,]+/',
            static function ( $matches ) use ( $thousands ) {
                $number = rtrim( $matches[0], '.,' );
                $last   = max( (int) strrpos( $number, '.' ), (int) strrpos( $number, ',' ) );
                if ( ! strpbrk( $number, '.,' ) ) {
                    return $number;
                }

                $separator = $number[ $last ];
                $repeated  = substr_count( $number, $separator ) > 1;
                $grouped   = $separator === $thousands && preg_match( '/^[1-9]\d{0,2}[.,]\d{3}$/', $number );
                if ( $repeated || $grouped ) {
                    return str_replace( [ '.', ',' ], '', $number );
                }

                return str_replace( [ '.', ',' ], '', substr( $number, 0, $last ) ) . '.' . substr( $number, $last + 1 );
            },
            self::join_digit_groups( (string) $amount )
        );
    }

    /**
     * Removes the spaces that group thousands, e.g. 1 250 g into 1250 g. Leaves mixed numbers such as 1 100/3.
     *
     * @param string $text Text with numbers.
     * @return string
     */
    private static function join_digit_groups( $text ) {
        return (string) preg_replace_callback(
            '/(?<![\d.,\/])[1-9]\d{0,2}(?:(?: |\xC2\xA0|\xE2\x80\xAF)\d{3})+(?![\d\/])/',
            static function ( $matches ) {
                return (string) preg_replace( '/\D/', '', $matches[0] );
            },
            $text
        );
    }

    /**
     * The number of servings as a number above 0. Uses the first number in a text such as "Serves 4" or "Serves 1,5".
     *
     * @since 2.0.0
     * @param mixed $servings Servings as stored.
     * @return float|int Number of servings, 1 when there is none.
     */
    public static function servings_number( $servings ) {
        if ( ! is_numeric( $servings ) ) {
            $servings = is_string( $servings ) && preg_match( '/\d+(?:[.,]\d+(?![.,]?\d))?|(?<![^\s(])[.,]\d+/', $servings, $matches ) ? ( new self() )->locale_formatted( $matches[0] ) : 1;
        }

        $number = (float) $servings;
        if ( $number <= 0 || $number >= PHP_INT_MAX ) {
            return 1;
        }

        return floor( $number ) === $number ? (int) $number : $number;
    }

    /**
     * Formats an amount as a fraction or a decimal.
     *
     * @param float|int|string $float_amount Amount.
     * @param string           $format       fraction or decimal.
     * @param bool             $exact        Keep fractions with a denominator up to 16, for amounts shown as typed.
     * @return float|int|string|null
     */
    public function format_amount( $float_amount = 0, $format = 'fraction', $exact = false ) {
        if ( 'decimal' === $format ) :
            $amount = $float_amount ? number_format_i18n( floatval( $float_amount ), 2 ) : 0;
        else :
            $float_parts = explode( '.', (string) $float_amount );
            if ( isset( $float_parts[1] ) ) :
                $float_parts[0] = (string) preg_replace( '/[^0-9\/\.]/', '', $float_parts[0] );
                $float_parts[1] = (string) preg_replace( '/[^0-9\/\.]/', '', $float_parts[1] );
                $decimal_part   = (float) $float_amount - (float) $float_parts[0];
                $fraction       = $exact ? self::exact_fraction( $decimal_part ) : '';
                if ( ! $fraction && $decimal_part > 0.075 ) :
                    $fraction = self::fraction_cleaner( self::float2rat( $decimal_part ) );
                endif;
                if ( '1' === $fraction ) :
                    $amount = (string) ( (int) $float_parts[0] + 1 );
                elseif ( $fraction ) :
                    $allowed_fractions = self::get_fraction_array();
                    $key               = array_search( $fraction, $allowed_fractions['fractions_b'], true );
                    $fraction          = false !== $key ? $allowed_fractions['fractions_c'][ $key ] : $fraction;
                    $amount            = ( $float_parts[0] ? $float_parts[0] . ' ' . $fraction : $fraction );
                else :
                    $amount = preg_replace( '/[^0-9\/\.]/', '', $float_parts[0] );
                endif;
            else :
                $amount = preg_replace( '/[^0-9\/\.]/', '', $float_parts[0] );
            endif;
        endif;

        return $amount;
    }

    /**
     * Evaluates a simple arithmetic expression (e.g. 1/2).
     *
     * @param mixed $expression Expression to evaluate.
     * @return float|int|string|null
     */
    public function math( $expression = false ) {
        if ( $expression ) {
            $expression = (string) preg_replace( '/[^0-9\+\-\*\/\(\)\.\,]/', '', esc_html( (string) $expression ) );

            $invalid = '/' === substr( $expression, -1 ) ? true : false; // More checks can be done here if needed.

            if ( ! $invalid ) {
                try {
                    $mathExecutor = new MathExecutor();
                    return $mathExecutor->execute( $expression );
                } catch ( \Exception $e ) {
                    return 0;
                }
            } else {
                return 0;
            }
        } else {
            return 0;
        }
    }

    /**
     * Converts an amount to a decimal or a fraction.
     *
     * @param float|int|string $amount Amount.
     * @param string           $type   decimal or fraction.
     * @return float|int|string
     */
    public function calculate( $amount, $type = 'decimal' ) {
        if ( 'decimal' === $type ) {
            $amount_parts = explode( ' ', (string) $amount );
            $total_parts  = count( $amount_parts );

            if ( 1 === $total_parts ) {
                $amount = self::math( $amount );
                $amount = floatval( $amount );
            } elseif ( 2 === $total_parts ) {
                $full_part       = floatval( $amount_parts[0] );
                $fractional_part = floatval( self::math( $amount_parts[1] ) );
                $amount          = $full_part + $fractional_part;
                $amount          = floatval( $amount );
            } else {
                $amount = floatval( $amount );
            }
        } else {
            $amount_parts = explode( '.', (string) $amount );
            $total_parts  = count( $amount_parts );

            if ( 2 === $total_parts ) {
                $full_part       = intval( $amount_parts[0] );
                $fractional_part = self::float2rat( (float) $amount - $full_part );
                if ( 0 === $full_part && $fractional_part ) {
                    $amount = $fractional_part;
                } elseif ( $fractional_part ) {
                    $amount = ( '1' === (string) $fractional_part ) ? $full_part + 1 : "$full_part $fractional_part";
                } else {
                    $amount = $full_part;
                }
            } elseif ( 1 !== $total_parts ) {
                    $amount = self::float2rat( $amount );
            }
		}

        return $amount;
    }

    /**
     * The fraction for a decimal below 1, when its denominator is 16 or less.
     *
     * @param float $decimal Decimal.
     * @return string The fraction in its lowest terms, or ''.
     */
    private function exact_fraction( $decimal ) {
        for ( $denominator = 2; $denominator <= 16; $denominator++ ) {
            $numerator = (int) round( $decimal * $denominator );
            if ( $numerator > 0 && $numerator < $denominator && abs( $decimal - $numerator / $denominator ) < 1.e-6 ) {
                return "$numerator/$denominator";
            }
        }

        return '';
    }

    /**
     * Rounds a fraction to the nearest common kitchen fraction, or to 1.
     *
     * @param string $fraction Fraction, e.g. 33/100.
     * @return float|int|string
     */
    public function fraction_cleaner( $fraction ) {
        $fraction_parts = explode( '/', (string) $fraction );
        if ( 2 !== count( $fraction_parts ) || ! (float) $fraction_parts[1] ) {
            return $fraction;
        }
        $decimal = (float) $fraction_parts[0] / (float) $fraction_parts[1];

        if ( $decimal < 1 ) :
            $fractions = [
                '1/8' => 0.125,
                '1/6' => 1 / 6,
                '1/5' => 0.2,
                '1/4' => 0.25,
                '1/3' => 1 / 3,
                '3/8' => 0.375,
                '2/5' => 0.4,
                '1/2' => 0.5,
                '3/5' => 0.6,
                '5/8' => 0.625,
                '2/3' => 2 / 3,
                '3/4' => 0.75,
                '4/5' => 0.8,
                '5/6' => 5 / 6,
                '7/8' => 0.875,
                '1'   => 1,
            ];

            return (string) array_search( self::get_closest_decimal( $decimal, $fractions ), $fractions, true );
        else :
            return self::calculate( $decimal, 'fraction' );
        endif;
    }

    /**
     * The value in a list closest to a number.
     *
     * @param float|int                    $search Number to match.
     * @param array<int|string, float|int> $arr    Candidates.
     * @return float|int|null
     */
    public function get_closest_decimal( $search, $arr ) {
        $closest = null;
        foreach ( $arr as $item ) {
            if ( null === $closest || abs( $search - $closest ) > abs( $item - $search ) ) {
                $closest = $item;
			}
		}
            return $closest;
    }

    /**
     * Converts a decimal to a fraction, e.g. 0.5 to 1/2.
     *
     * @param float|int|string $n         Decimal.
     * @param float            $tolerance Allowed error.
     * @return string The fraction, or '' when $n is not positive.
     */
    public function float2rat( $n, $tolerance = 1.e-6 ) {
        $n = (float) $n;
        if ( $n <= 0 ) {
            return '';
        }

        $h1 = 1;
		$h2 = 0;
        $k1 = 0;
		$k2 = 1;
        $b  = 1 / $n;
        do {
            $b   = 1 / $b;
            $a   = floor( $b );
            $aux = $h1;
			$h1  = $a * $h1 + $h2;
			$h2  = $aux;
            $aux = $k1;
			$k1  = $a * $k1 + $k2;
			$k2  = $aux;
            $b   = $b - $a;
        } while ( abs( $n - $h1 / $k1 ) > $n * $tolerance );

        if ( $h1 / $k1 < 0.125 ) :
            return '1/8';
        else :
            return "$h1/$k1";
        endif;
    }

    /**
     * Common kitchen fractions and their decimals, grouped for rounding.
     *
     * @return array<string, mixed>
     */
    public static function get_fraction_array() {
        $fractions_a = [
            [ '⅛', '&#8539;', '&#215B;', '&frac18;' ],
            [ '⅙', '&#8537;', '&#x2159;', '&frac16;' ],
            [ '⅕', '&#8533;', '&#x2155;', '&frac15;' ],
            [ '¼', '&#188;', '&#xBC;', '&frac14;' ],
            [ '⅓', '&#8531;', '&#2153;', '&frac13;' ],
            [ '⅜', '&#8540;', '&#x215C;', '&frac38;' ],
            [ '⅖', '&#8534;', '&#x2156;', '&frac25;' ],
            [ '½', '&#189;', '&#xBD;', '&frac12;' ],
            [ '⅗', '&#8535;', '&#x2157;', '&frac35;' ],
            [ '⅔', '&#8532;', '&#2154;', '&frac23;' ],
            [ '⅝', '&#8541;', '&#x215D;', '&frac58;' ],
            [ '¾', '&#190;', '&#xBE;', '&frac34;' ],
            [ '⅘', '&#8536;', '&#x2158;', '&frac45;' ],
            [ '⅚', '&#8538;', '&#x215A;', '&frac56;' ],
            [ '⅞', '&#8542;', '&#215E;', '&frac78;' ],
        ];

        $fractions_b = [
            '1/8',
            '1/6',
            '1/5',
            '1/4',
            '1/3',
            '3/8',
            '2/5',
            '1/2',
            '3/5',
            '2/3',
            '5/8',
            '3/4',
            '4/5',
            '5/6',
            '7/8',
        ];

        $fractions_c = [
            '&#8539;',
            '&#8537;',
            '&#8533;',
            '&#188;',
            '&#8531;',
            '&#8540;',
            '&#8534;',
            '&#189;',
            '&#8535;',
            '&#8532;',
            '&#8541;',
            '&#190;',
            '&#8536;',
            '&#8538;',
            '&#8542;',
        ];

        $fraction_array = [
			'fractions_a' => $fractions_a,
			'fractions_b' => $fractions_b,
			'fractions_c' => $fractions_c,
		];
        return $fraction_array;
    }

    /**
     * Coerce a stored cook/prep/total time to minutes.
     *
     * @param mixed $value Raw time value.
     * @return int|float Minutes, or 0.
     */
    public static function normalize_minutes( $value ) {
        if ( ! is_scalar( $value ) || is_bool( $value ) || '' === $value ) {
            return 0;
        }

        if ( is_numeric( $value ) ) {
            $minutes = (float) $value;
        } elseif ( preg_match( '/-?\d+(?:[.,]\d+)?/', (string) $value, $matches ) ) {
            $minutes = (float) str_replace( ',', '.', $matches[0] );
        } else {
            return 0;
        }

        if ( $minutes < 0 ) {
            return 0;
        }

        return floor( $minutes ) === $minutes ? (int) $minutes : $minutes; // $minutes is a float here.
    }

    /**
     * Formats a number of minutes for display, or as an ISO 8601 duration.
     *
     * @param float|int|string $minutes Minutes.
     * @param string           $format  default or iso.
     * @return string|false
     */
    public static function time_format( $minutes, $format = 'default' ) {
        $minutes = self::normalize_minutes( $minutes );

        if ( 'iso' === $format ) {
            $days         = floor( $minutes / 1440 );
            $minutes_left = $minutes - ( $days * 1440 );
            $hours        = floor( $minutes_left / 60 );
            $minutes_left = $minutes_left - ( $hours * 60 );

            return 'P' . ( $days ? intval( $days ) . 'D' : '' ) . 'T' . intval( $hours ) . 'H' . intval( $minutes_left ) . 'M';
        }

        ob_start();

        if ( $minutes < 60 ) :
            /* translators: singular and plural number of minutes (shorthand) */
            echo esc_html( self::singular_plural( sprintf( esc_html__( '%d min', 'cooked' ), number_format_i18n( $minutes ) ), sprintf( esc_html__( '%d mins', 'cooked' ), number_format_i18n( $minutes ) ), $minutes ) );
        elseif ( $minutes < 1440 ) :
            $hours        = floor( $minutes / 60 );
            $minutes_left = $minutes - ( $hours * 60 );
            /* translators: singular and plural number of hours (shorthand) */
            echo esc_html( self::singular_plural( sprintf( esc_html__( '%d hr', 'cooked' ), number_format_i18n( $hours ) ), sprintf( esc_html__( '%d hrs', 'cooked' ), number_format_i18n( $hours ) ), $hours ) );
            /* translators: singular and plural number of minutes (shorthand) */
            echo ( $minutes_left ? ' ' . esc_html( self::singular_plural( sprintf( esc_html__( '%d min', 'cooked' ), number_format_i18n( $minutes_left ) ), sprintf( esc_html__( '%d mins', 'cooked' ), number_format_i18n( $minutes_left ) ), $minutes_left ) ) : '' );
        else :
            $days         = floor( $minutes / 24 / 60 );
            $hours_left   = 0;
            $minutes_left = $minutes - ( $days * 24 * 60 );
            if ( $minutes_left >= 60 ) :
                $hours_left   = floor( $minutes_left / 60 );
                $minutes_left = $minutes_left - ( $hours_left * 60 );
            endif;
            /* translators: singular and plural number of days */
            echo esc_html( self::singular_plural( sprintf( esc_html__( '%d day', 'cooked' ), number_format_i18n( $days ) ), sprintf( esc_html__( '%d days', 'cooked' ), number_format_i18n( $days ) ), $days ) );
            /* translators: singular and plural number of hours (shorthand) */
            echo ( $hours_left ? ' ' . esc_html( self::singular_plural( sprintf( esc_html__( '%d hr', 'cooked' ), number_format_i18n( $hours_left ) ), sprintf( esc_html__( '%d hrs', 'cooked' ), number_format_i18n( $hours_left ) ), $hours_left ) ) : '' );
            /* translators: singular and plural number of minutes (shorthand) */
            echo ( $minutes_left ? ' ' . esc_html( self::singular_plural( sprintf( esc_html__( '%d min', 'cooked' ), number_format_i18n( $minutes_left ) ), sprintf( esc_html__( '%d mins', 'cooked' ), number_format_i18n( $minutes_left ) ), $minutes_left ) ) : '' );
        endif;

        return ob_get_clean();
    }
}
