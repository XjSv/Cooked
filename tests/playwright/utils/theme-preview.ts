import fs from 'fs';
import path from 'path';
import AxeBuilder from '@axe-core/playwright';
import { test, type BrowserContext, type Page } from '@playwright/test';
import { wpCliArgs } from './wp-cli';

const PLUGIN = 'e2e-cooked-theme-preview.php';
const COOKIE = 'cooked_e2e_theme';

// Shows the site in another theme, only to the browser that sends the cookie. The site's own theme,
// widgets and settings are never written, so nothing needs restoring when a run is stopped.
const SOURCE = `<?php
$cooked_e2e = isset( $_COOKIE['${COOKIE}'] ) ? json_decode( base64_decode( strtr( $_COOKIE['${COOKIE}'], '-_', '+/' ) ), true ) : null;
if ( ! is_array( $cooked_e2e ) ) {
    return;
}
if ( ! empty( $cooked_e2e['theme'] ) ) {
    $cooked_e2e_theme = function () use ( $cooked_e2e ) {
        return $cooked_e2e['theme'];
    };
    add_filter( 'pre_option_template', $cooked_e2e_theme );
    add_filter( 'pre_option_stylesheet', $cooked_e2e_theme );
}
if ( isset( $cooked_e2e['mods'] ) ) {
    add_filter( 'pre_option_theme_mods_' . $cooked_e2e['theme'], function () use ( $cooked_e2e ) {
        return $cooked_e2e['mods'];
    } );
    add_filter( 'wp_theme_json_data_user', function () use ( $cooked_e2e ) {
        $file = empty( $cooked_e2e['variation'] ) ? '' : get_stylesheet_directory() . '/styles/' . basename( $cooked_e2e['variation'] ) . '.json';
        $json = $file ? json_decode( file_get_contents( $file ), true ) : [ 'version' => 3 ];
        return new WP_Theme_JSON_Data( $json, 'custom' );
    } );
}
foreach ( isset( $cooked_e2e['options'] ) ? $cooked_e2e['options'] : [] as $cooked_e2e_name => $cooked_e2e_value ) {
    add_filter( 'pre_option_' . $cooked_e2e_name, function () use ( $cooked_e2e_value ) {
        return $cooked_e2e_value;
    } );
}
if ( ! empty( $cooked_e2e['withoutPro'] ) ) {
    add_filter( 'option_active_plugins', function ( $plugins ) {
        return array_values( array_diff( (array) $plugins, [ 'cooked-pro/cooked-pro.php' ] ) );
    } );
}
if ( ! empty( $cooked_e2e['settings'] ) ) {
    add_filter( 'option_cooked_settings', function ( $settings ) use ( $cooked_e2e ) {
        return array_merge( (array) $settings, $cooked_e2e['settings'] );
    } );
    // These values must never be saved.
    add_filter( 'pre_update_option_cooked_settings', function ( $value, $old_value ) {
        return $old_value;
    }, 10, 2 );
}
if ( ! empty( $cooked_e2e['darkScope'] ) ) {
    add_filter( 'cooked_dark_mode_auto_scope', function () use ( $cooked_e2e ) {
        return $cooked_e2e['darkScope'];
    } );
}
if ( ! empty( $cooked_e2e['layout'] ) ) {
    add_filter( 'get_post_metadata', function ( $value, $id, $key ) use ( $cooked_e2e ) {
        return '_cooked_template' === $key ? [ $cooked_e2e['layout'] ] : $value;
    }, 10, 3 );
}
`;

export type ThemePreview = {
  theme?: string;
  /** Theme mods to use instead of the saved ones; also drops the site's saved global styles. */
  mods?: Record<string, unknown>;
  /** File name (without .json) of a style variation of a block theme. */
  variation?: string;
  /** Options to use instead of the saved ones. */
  options?: Record<string, string>;
  /** Cooked settings laid over the saved ones. */
  settings?: Record<string, unknown>;
  /** What a site returns from the cooked_dark_mode_auto_scope filter. */
  darkScope?: string;
  /** Leaves Cooked Pro out, on a site that has it. */
  withoutPro?: boolean;
  /** The template every recipe follows. */
  layout?: 'classic' | 'modern';
};

export function installThemePreview(): void {
  const source = Buffer.from(SOURCE).toString('base64');
  wpCliArgs(['eval', `wp_mkdir_p( WPMU_PLUGIN_DIR ); file_put_contents( WPMU_PLUGIN_DIR . '/${PLUGIN}', base64_decode( '${source}' ) );`]);
}

export function removeThemePreview(): void {
  wpCliArgs(['eval', `@unlink( WPMU_PLUGIN_DIR . '/${PLUGIN}' );`]);
}

export function installedThemes(): string[] {
  return wpCliArgs(['theme', 'list', '--field=name']).split('\n').map((name) => name.trim());
}

export async function previewTheme(context: BrowserContext, baseURL: string, preview: ThemePreview): Promise<void> {
  const value = Buffer.from(JSON.stringify(preview)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_');
  await context.addCookies([{ name: COOKIE, value, url: baseURL }]);
}

export type LowContrast = { ratio: number; needed: string; text: string; color: string; background: string; target: string };

/** Whether the text is a link in the color that a link without Cooked's classes has in the same place. */
function hasThemeLinkColor(page: Page, target: string): Promise<boolean> {
  return page.locator(target).first().evaluate((element) => {
    const link = element.closest('a');
    if (!link) {
      return false;
    }
    const plain = document.createElement('a');
    plain.href = '#';
    plain.style.transition = 'none';
    let outer: Element = link;
    while (outer.parentElement?.closest('[class*="cooked-"]:not(html, body)')) {
      outer = outer.parentElement.closest('[class*="cooked-"]:not(html, body)')!;
    }
    outer.parentElement!.append(plain);
    const themeColor = getComputedStyle(plain).color;
    plain.remove();
    return themeColor === getComputedStyle(element).color;
  });
}

/** Text in Cooked's elements with too little contrast. The theme's own link color is left out. */
export async function lowContrast(page: Page, scope?: string): Promise<LowContrast[]> {
  // Nothing may still be fading in.
  await page.evaluate(() => Promise.all(document.getAnimations().map((animation) =>
    animation.effect?.getComputedTiming().iterations === Infinity ? null : animation.finished.catch(() => null)
  )));
  const builder = new AxeBuilder({ page }).withRules(['color-contrast']).exclude('#wpadminbar');
  const { violations, incomplete } = await (scope ? builder.include(scope) : builder).analyze();
  const found: LowContrast[] = [];

  for (const node of violations.flatMap((violation) => violation.nodes)) {
    const target = node.target.join(' ');
    const text = await page.locator(target).first().evaluate((element) => {
      return element.closest('[class*="cooked-"]:not(html, body)') ? (element.textContent || '').trim().slice(0, 40) : null;
    });
    const data = node.any[0]?.data;
    if (text !== null && data && !(await hasThemeLinkColor(page, target))) {
      found.push({ ratio: data.contrastRatio, needed: data.expectedContrastRatio, text, color: data.fgColor, background: data.bgColor, target });
    }
  }
  // What axe can't decide, such as text partly under another element: measure it against the
  // nearest background color, and skip it when that is an image.
  for (const node of incomplete.flatMap((result) => result.nodes)) {
    const target = node.target.join(' ');
    const measured = await page.locator(target).first().evaluate((element) => {
      if (!element.closest('[class*="cooked-"]:not(html, body)') || !(element.textContent || '').trim() || !element.checkVisibility()) {
        return null;
      }
      const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!;
      const layers: string[] = [];
      for (let box: Element | null = element; box; box = box.parentElement) {
        const style = getComputedStyle(box);
        if ('none' !== style.backgroundImage || box.querySelector(':scope > img, :scope > video')) {
          return null;
        }
        layers.unshift(style.backgroundColor);
      }
      const pixel = (colors: string[]) => {
        canvas.fillStyle = '#fff';
        canvas.fillRect(0, 0, 1, 1);
        colors.forEach((color) => {
          canvas.fillStyle = color;
          canvas.fillRect(0, 0, 1, 1);
        });
        return Array.from(canvas.getImageData(0, 0, 1, 1).data.slice(0, 3));
      };
      const luminance = (rgb: number[]) => {
        const [red, green, blue] = rgb.map((value) => (value / 255 <= 0.04045 ? value / 255 / 12.92 : ((value / 255 + 0.055) / 1.055) ** 2.4));
        return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
      };
      const background = pixel(layers);
      const color = pixel([...layers, getComputedStyle(element).color]);
      const [low, high] = [luminance(background), luminance(color)].sort((a, b) => a - b);
      const style = getComputedStyle(element);
      const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && Number(style.fontWeight) >= 700);
      return {
        ratio: Math.floor(((high + 0.05) / (low + 0.05)) * 100) / 100, needed: large ? 3 : 4.5,
        text: (element.textContent || '').trim().slice(0, 40), color: `rgb(${color})`, background: `rgb(${background})`,
      };
    });
    if (measured && measured.ratio < measured.needed && !(await hasThemeLinkColor(page, target))) {
      found.push({ ...measured, needed: `${measured.needed}:1`, target });
    }
  }
  return found.sort((a, b) => a.ratio - b.ratio);
}

/** Keeps a screenshot and the measured values, for comparing two builds (THEME_REPORT=<folder>). */
export async function keepForComparison(page: Page, data: unknown): Promise<void> {
  if (!process.env.THEME_REPORT) {
    return;
  }
  const name = test.info().titlePath.slice(1).join(' ').replace(/[^a-z0-9]+/gi, '-').toLowerCase();
  fs.mkdirSync(process.env.THEME_REPORT, { recursive: true });
  fs.writeFileSync(path.join(process.env.THEME_REPORT, `${name}.json`), JSON.stringify(data, null, 2));
  await page.screenshot({ path: path.join(process.env.THEME_REPORT, `${name}.png`), fullPage: true });
}
