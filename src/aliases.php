<?php
/**
 * Cooked Class Aliases
 *
 * Keeps the pre-2.0 Cooked_* class names working after a class moves to the
 * Cooked\ namespace. The aliases are public API: never remove one.
 *
 * @package     Cooked
 * @subpackage  Aliases
 * @since       2.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

(
    static function (): void {
        $aliases = [
            'Cooked_Unit_Converter'           => \Cooked\Measurement\UnitConverter::class,
            'Cooked_Ingredient_Density'       => \Cooked\Measurement\IngredientDensity::class,
            'Cooked_Measurements'             => \Cooked\Measurement\Measurements::class,
            'Cooked_Roles'                    => \Cooked\User\Roles::class,
            'Cooked_Users'                    => \Cooked\User\Users::class,
            'Cooked_Taxonomies'               => \Cooked\Recipe\Taxonomies::class,
            'Cooked_Allergens'                => \Cooked\Recipe\Allergens::class,
            'Cooked_Import'                   => \Cooked\Import\Import::class,
            'Cooked_Delicious_Recipes'        => \Cooked\Import\DeliciousRecipes::class,
            'Cooked_Recipe_Maker_Recipes'     => \Cooked\Import\RecipeMaker::class,
            'Cooked_CSV_Import'               => \Cooked\Import\CsvImport::class,
            'Cooked_Gutenberg'                => \Cooked\Integrations\Gutenberg::class,
            'Cooked_Elementor'                => \Cooked\Integrations\Elementor::class,
            'Cooked_Pixwell'                  => \Cooked\Integrations\Pixwell::class,
            'Cooked_Multilingual'             => \Cooked\Integrations\Multilingual::class,
            'Cooked_YoastSEO'                 => \Cooked\Integrations\YoastSeo::class,
            'Cooked_RankMathSEO'              => \Cooked\Integrations\RankMathSeo::class,
            'Cooked_CLI_Tools_Command'        => \Cooked\System\Cli::class,
            'Cooked_Admin_Menus'              => \Cooked\Admin\Menus::class,
            'Cooked_Admin_Enqueues'           => \Cooked\Admin\Enqueues::class,
            'Cooked_Migration'                => \Cooked\Admin\Migration::class,
            'Cooked_Plugin_Extra'             => \Cooked\Admin\PluginExtra::class,
            'Cooked_Enqueues'                 => \Cooked\Frontend\Enqueues::class,
            'Cooked_Updates'                  => \Cooked\Admin\Updates::class,
            'Cooked_Settings'                 => \Cooked\Admin\Settings::class,
            'Cooked_Shortcodes'               => \Cooked\Frontend\Shortcodes::class,
            'Cooked_Ajax'                     => \Cooked\System\Ajax::class,
            'Cooked_Widgets'                  => \Cooked\Frontend\Widgets::class,
            'Cooked_Widget_Nutrition'         => \Cooked\Frontend\Widgets\Nutrition::class,
            'Cooked_Widget_Search'            => \Cooked\Frontend\Widgets\Search::class,
            'Cooked_Widget_Recipe_List'       => \Cooked\Frontend\Widgets\RecipeList::class,
            'Cooked_Widget_Recipe_Categories' => \Cooked\Frontend\Widgets\RecipeCategories::class,
            'Cooked_Widget_Recipe_Card'       => \Cooked\Frontend\Widgets\RecipeCard::class,
            'Cooked_Functions'                => \Cooked\System\Functions::class,
            'Cooked_SEO'                      => \Cooked\Recipe\Seo::class,
            'Cooked_Related_Recipes'          => \Cooked\Recipe\RelatedRecipes::class,
            'Cooked_Post_Types'               => \Cooked\Recipe\PostTypes::class,
            'Cooked_Recipes'                  => \Cooked\Recipe\Recipes::class,
            'Cooked_Recipe_Meta'              => \Cooked\Recipe\RecipeMeta::class,
            'Cooked_Plugin'                   => \Cooked\Plugin::class,
        ];

        foreach ( $aliases as $alias => $class_name ) {
            // Cli is only defined under WP-CLI, and other code may already use the old name.
            if ( ! class_exists( $alias, false ) && class_exists( $class_name ) ) {
                class_alias( $class_name, $alias );
            }
        }
    }
)();
