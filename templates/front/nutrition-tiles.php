<?php
/**
 * The key numbers of the Nutrition Facts label, with the label behind a button
 * ([cooked-nutrition style="tiles"]).
 *
 * Expects:
 * - $nutrition_tiles array<string, array{name: string, value: string}>
 * - $nutrition_label, see templates/front/nutrition-label.php
 * - $template string File name of the label's template.
 * - $show_full_label bool Whether the label comes with it.
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       2.0.0
 * @version     2.0.0
 */

defined( 'ABSPATH' ) || exit;

// The Edamam attribution belongs to the numbers too, so it is not hidden with the label.
$cooked_nut_powered_by         = $nutrition_label['powered_by'];
$nutrition_label['powered_by'] = false;
?>
<div class="cooked-nutrition-tiles">
    <div class="cooked-nutrition-tiles-head">
        <h2 class="cooked-block-title"><?php esc_html_e( 'Nutrition', 'cooked' ); ?></h2>
        <span><?php esc_html_e( 'Per serving', 'cooked' ); ?></span>
    </div>

    <dl class="cooked-nutrition-tiles-list">
        <?php foreach ( $nutrition_tiles as $cooked_nut_tile ) : ?>
            <div><dt><?php echo esc_html( $cooked_nut_tile['name'] ); ?></dt><dd><?php echo esc_html( $cooked_nut_tile['value'] ); ?></dd></div>
        <?php endforeach; ?>
    </dl>

    <?php if ( $cooked_nut_powered_by ) : ?>
        <div class="cooked-nutrition-edamam"><?php do_action( 'cooked_nutrition_facts_powered_by_edamam' ); ?></div>
    <?php endif; ?>

    <?php if ( $show_full_label ) : ?>
        <details class="cooked-nutrition-tiles-more">
            <summary><?php esc_html_e( 'Full Nutrition Facts label', 'cooked' ); ?></summary>
            <?php include \Cooked\System\TemplateLoader::locate( $template, COOKED_DIR . 'templates/front/' . $template ); ?>
        </details>
    <?php endif; ?>
</div>
