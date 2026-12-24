<?php
/**
 * Editor blocks
 *
 * @package     Cooked
 * @subpackage  Blocks
 * @since       2.0.0
 */

namespace Cooked\Blocks;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Blocks Class
 *
 * Registers Cooked's blocks. Their source is in blocks-src/, compiled to assets/blocks/.
 *
 * @since 2.0.0
 */
class Blocks {

    /**
     * Block category in the inserter.
     */
    const CATEGORY = 'cooked';

    /**
     * Registers the hooks.
     */
    public function __construct() {
        add_action( 'init', [ __CLASS__, 'register' ] );
        add_filter( 'block_categories_all', [ __CLASS__, 'add_category' ] );
    }

    /**
     * Registers every compiled block and its translations.
     *
     * @return void
     */
    public static function register() {
        $path     = COOKED_DIR . 'assets/blocks';
        $manifest = $path . '/blocks-manifest.php';

        wp_register_block_types_from_metadata_collection( $path, $manifest );

        // Without a path, WordPress skips the bundled translations when it finds a language pack.
        foreach ( array_keys( require $manifest ) as $block ) {
            wp_set_script_translations( generate_block_asset_handle( 'cooked/' . $block, 'editorScript' ), 'cooked', COOKED_DIR . 'languages' );
        }
    }

    /**
     * Adds the Cooked category to the inserter.
     *
     * @param array<int, array<string, mixed>> $categories Block categories.
     * @return array<int, array<string, mixed>>
     */
    public static function add_category( $categories ) {
        $categories[] = [
            'slug'  => self::CATEGORY,
            'title' => __( 'Cooked', 'cooked' ),
            'icon'  => null,
        ];

        return $categories;
    }
}
