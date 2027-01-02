<?php
/**
 * Setup wizard: what to do next
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

$cooked_browse_page = absint( Cooked_Settings::get()['browse_page'] ?? 0 );
$cooked_browse_url  = $cooked_browse_page ? get_permalink( $cooked_browse_page ) : false;

$cooked_next_steps = [
    [
        'icon'  => 'pencil',
        'label' => __( 'Create your first recipe', 'cooked' ),
        'url'   => admin_url( 'post-new.php?post_type=cp_recipe' ),
    ],
    [
        'icon'  => 'recipe-icon',
        'label' => __( 'Import recipes from a CSV file or another plugin', 'cooked' ),
        'url'   => admin_url( 'admin.php?page=cooked_import' ),
    ],
    [
        'icon'  => 'gear',
        'label' => __( 'See all settings', 'cooked' ),
        'url'   => admin_url( 'admin.php?page=cooked_settings' ),
    ],
    [
        'icon'     => 'link-lt',
        'label'    => __( 'Documentation', 'cooked' ),
        'url'      => 'https://docs.cooked.pro/',
        'external' => true,
    ],
];
if ( $cooked_browse_url ) {
    array_splice(
        $cooked_next_steps,
        2,
        0,
        [
            [
                'icon'  => 'search',
                'label' => __( 'View your recipes page', 'cooked' ),
                'url'   => $cooked_browse_url,
            ],
        ]
    );
}
if ( ! class_exists( 'Cooked_Pro_Plugin' ) ) {
    $cooked_next_steps[] = [
        'icon'      => 'star',
        'label'     => __( 'See what Cooked Pro adds', 'cooked' ),
        'url'       => admin_url( 'admin.php?page=cooked_pro' ),
        'highlight' => true,
    ];
}
?>
<div class="cooked-welcome-links">
    <ul>
        <?php foreach ( $cooked_next_steps as $cooked_link ) : ?>
            <li>
                <a href="<?php echo esc_url( $cooked_link['url'] ); ?>"<?php echo ! empty( $cooked_link['highlight'] ) ? ' class="is-highlight"' : ''; ?><?php echo ! empty( $cooked_link['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                    <span class="cooked-welcome-link-icon"><i class="cooked-icon cooked-icon-<?php echo esc_attr( $cooked_link['icon'] ); ?>" aria-hidden="true"></i></span>
                    <span class="cooked-welcome-link-label"><?php echo esc_html( $cooked_link['label'] ); ?></span>
                    <?php if ( ! empty( $cooked_link['external'] ) ) : ?>
                        <span class="cooked-welcome-link-external" aria-hidden="true">&#8599;</span>
                        <span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'cooked' ); ?></span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
