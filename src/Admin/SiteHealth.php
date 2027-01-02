<?php
/**
 * Site Health test for template copies
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

namespace Cooked\Admin;

use Cooked\System\TemplateLoader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * SiteHealth Class
 *
 * Lists the theme's copies of front-end templates that are older than the plugin's own files.
 *
 * @since 2.0.0
 */
class SiteHealth {

    /**
     * Registers the test.
     */
    public function __construct() {
        add_filter( 'site_status_tests', [ $this, 'add_test' ] );
    }

    /**
     * Adds the test to Tools > Site Health.
     *
     * @param array<string, array<string, array<string, mixed>>> $tests Site Health tests.
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function add_test( $tests ) {
        $tests['direct']['cooked_templates'] = [
            'label' => __( 'Cooked template copies', 'cooked' ),
            'test'  => [ $this, 'test_templates' ],
        ];

        return $tests;
    }

    /**
     * The test's result.
     *
     * @return array<string, mixed>
     */
    public function test_templates() {
        $result = [
            'label'       => __( 'Your theme has no outdated copies of Cooked templates', 'cooked' ),
            'status'      => 'good',
            'badge'       => [
                'label' => 'Cooked',
                'color' => 'blue',
            ],
            'description' => '<p>' . esc_html__( 'A theme can replace the templates of Cooked with its own copies. A copy that is older than the plugin\'s file can miss new features and fixes.', 'cooked' ) . '</p>',
            'actions'     => '',
            'test'        => 'cooked_templates',
        ];

        $outdated = self::outdated_copies();
        if ( ! $outdated ) {
            return $result;
        }

        $items = '';
        foreach ( $outdated as $copy ) {
            $path = '<code>' . esc_html( str_replace( trailingslashit( get_theme_root() ), '', $copy['file'] ) ) . '</code>';
            $own  = '<code>' . esc_html( plugin_basename( $copy['default_file'] ) ) . '</code>';

            if ( '' === $copy['version'] ) {
                /* translators: 1: path of the theme's copy, 2: path of the plugin's file, 3: version of the plugin's file */
                $item = sprintf( esc_html__( '%1$s has no version. The plugin\'s file %2$s has version %3$s.', 'cooked' ), $path, $own, esc_html( $copy['default_version'] ) );
            } else {
                /* translators: 1: path of the theme's copy, 2: version of the copy, 3: path of the plugin's file, 4: version of the plugin's file */
                $item = sprintf( esc_html__( '%1$s has version %2$s. The plugin\'s file %3$s has version %4$s.', 'cooked' ), $path, esc_html( $copy['version'] ), $own, esc_html( $copy['default_version'] ) );
            }
            $items .= '<li>' . $item . '</li>';
        }

        $result['label']        = __( 'Your theme has outdated copies of Cooked templates', 'cooked' );
        $result['status']       = 'recommended';
        $result['description'] .= '<ul>' . $items . '</ul><p>' . sprintf(
            /* translators: %s: the @version tag */
            esc_html__( 'Compare each copy with the plugin\'s file and take over the changes. Then set the %s line of the copy to the version of the plugin\'s file. A copy you no longer need can be deleted.', 'cooked' ),
            '<code>@version</code>'
        ) . '</p>';

        return $result;
    }

    /**
     * The copies in use that are older than the plugin's file, or have no version.
     *
     * @return array<int, array{file: string, version: string, default_file: string, default_version: string}>
     */
    private static function outdated_copies() {
        $files     = glob( COOKED_DIR . 'templates/front/*.php' );
        $templates = [];
        foreach ( $files ? $files : [] as $default_file ) {
            $templates[ basename( $default_file ) ] = $default_file;
        }

        /**
         * Filters the front-end templates whose copies Site Health checks.
         *
         * @since 2.0.0
         * @param array<string, string> $templates Full path of the plugin's own file, by the template's file name.
         */
        $templates = (array) apply_filters( 'cooked_overridable_templates', $templates );

        $outdated = [];
        foreach ( $templates as $name => $default_file ) {
            $file = TemplateLoader::locate( $name, $default_file );
            if ( $file === $default_file ) {
                continue;
            }

            $version         = self::version( $file );
            $default_version = self::version( $default_file );
            if ( version_compare( $version, $default_version, '<' ) ) {
                $outdated[] = compact( 'file', 'version', 'default_file', 'default_version' );
            }
        }

        return $outdated;
    }

    /**
     * The version in the head of a template.
     *
     * @param string $file Full path.
     * @return string Empty when the file has no version line.
     */
    private static function version( $file ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local template file.
        $head = is_readable( $file ) ? (string) file_get_contents( $file, false, null, 0, 8 * KB_IN_BYTES ) : '';

        return preg_match( '/^[ \t\/*#]*@version[ \t]+(\d[\w.\-]*)/m', $head, $match ) ? $match[1] : '';
    }
}
