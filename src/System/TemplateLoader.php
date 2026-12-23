<?php
/**
 * Finds the file of a front-end template: a theme's copy or the plugin's own.
 *
 * @package     Cooked
 * @subpackage  Template Loader
 * @since       2.0.0
 */

namespace Cooked\System;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Template lookup shared by Cooked and Cooked Pro.
 *
 * @since 2.0.0
 */
class TemplateLoader {

    /**
     * Folder in a theme that holds its copies.
     */
    const FOLDER = 'cooked/';

    /**
     * Templates that themes could replace from their root folder before 2.0.0. Never add one:
     * a theme's own recipe.php must not take over the recipe pages.
     */
    const ROOT_TEMPLATES = [
        'recipe-list.php',
        'recipe-single_modern.php',
        'recipe-single_fitness.php',
        'recipe-single_full.php',
        'recipe-single_compact.php',
        'cooked-shopping-list.php',
        'cooked-meal-planner.php',
        'cooked-plan-dialog.php',
    ];

    /**
     * The file to load for a template. The caller loads it.
     *
     * Looks in the cooked/ folder of the child theme, then of the parent theme, then for the
     * older templates in the root folder of both.
     *
     * @since 2.0.0
     * @param string $name         File name of the template, such as recipe.php.
     * @param string $default_file Full path of the plugin's own file.
     * @return string Full path.
     */
    public static function locate( $name, $default_file ) {
        $names = [ self::FOLDER . $name ];
        if ( in_array( $name, self::ROOT_TEMPLATES, true ) ) {
            $names[] = $name;
        }

        $theme_file = locate_template( $names );

        /**
         * Filters the file that is loaded for a front-end template.
         *
         * @since 2.0.0
         * @param string $file         Full path of the theme's copy, or of the plugin's file.
         * @param string $name         File name of the template.
         * @param string $default_file Full path of the plugin's own file.
         */
        $file = apply_filters( 'cooked_locate_template', $theme_file ? $theme_file : $default_file, $name, $default_file );

        return is_string( $file ) && is_file( $file ) ? $file : $default_file;
    }
}
