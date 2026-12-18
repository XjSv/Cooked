import { test, expect } from '@playwright/test';
import { deletePost, getCookedSettings, wpCliArgs } from '../../utils/wp-cli';

test.describe.configure({ mode: 'serial' });
test.use({ storageState: { cookies: [], origins: [] } });

const stamp = Date.now();
const protectedWord = `qzprotected${stamp}`;
const publicWord = `qzpublic${stamp}`;
const guestWord = `qzguest${stamp}`;
const guestEmail = `qzmail${stamp}@example.com`;

let protectedId = 0;
let publicId = 0;
let guestId = 0;
let pageId = 0;
let browsePath = '';
let pagePath = '';

function pathOf(id: number): string {
  const url = new URL(wpCliArgs(['post', 'get', String(id), '--field=url']));
  return `${url.pathname}${url.search}`;
}

/** Render shortcodes as a logged-out visitor with the given post as the current post. */
function render(shortcodes: string, postId: number): string {
  const php = `
    wp_set_current_user(0);
    $GLOBALS['post'] = get_post(${postId});
    $GLOBALS['recipe_settings'] = null;
    echo wp_json_encode(do_shortcode(${JSON.stringify(shortcodes)}));
  `;
  return JSON.parse(wpCliArgs(['eval', php])) as string;
}

function searchPath(term: string): string {
  return `${browsePath}${browsePath.includes('?') ? '&' : '?'}cooked_search_s=${encodeURIComponent(term)}`;
}

test.beforeAll(() => {
  const php = `
    $make = function ($word, $password, $extra) {
      $id = wp_insert_post(array(
        'post_type' => 'cp_recipe',
        'post_status' => 'publish',
        'post_title' => '000 E2E Visibility ' . $word,
        'post_password' => $password,
      ));
      update_post_meta($id, '_recipe_settings', array_merge(array(
        'cooked_version' => '2.0.0',
        'content' => '[cooked-ingredients]',
        'excerpt' => 'excerpt-' . $word,
        'nutrition' => array('servings' => 2),
        'ingredients' => array(array('amount' => '1', 'measurement' => '', 'name' => 'ingredient-' . $word)),
        'directions' => array(array('content' => 'direction-' . $word)),
      ), $extra));
      return $id;
    };
    $page_id = wp_insert_post(array(
      'post_type' => 'page',
      'post_status' => 'publish',
      'post_title' => 'E2E Visibility Page ${stamp}',
      'post_content' => '[cooked-ingredients][cooked-excerpt]',
    ));
    echo wp_json_encode(array(
      'protectedId' => $make('${protectedWord}', 'secret', array()),
      'publicId' => $make('${publicWord}', '', array()),
      'guestId' => $make('${guestWord}', '', array('guest_name' => 'Guest', 'guest_email' => '${guestEmail}')),
      'pageId' => $page_id,
    ));
  `;
  const ids = JSON.parse(wpCliArgs(['eval', php])) as Record<string, number>;
  protectedId = ids.protectedId;
  publicId = ids.publicId;
  guestId = ids.guestId;
  pageId = ids.pageId;
  browsePath = pathOf(Number(getCookedSettings().browse_page));
  pagePath = pathOf(pageId);
});

test.afterAll(() => {
  [protectedId, publicId, guestId, pageId].forEach((id) => deletePost(id));
});

test('recipe shortcodes follow the recipe password', () => {
  const shortcodes = '[cooked-ingredients][cooked-directions][cooked-excerpt]';

  expect(render(shortcodes, protectedId)).toBe('');
  expect(render(shortcodes, publicId)).toContain(`ingredient-${publicWord}`);
});

test('recipe shortcodes on a page show no sample recipe to visitors', async ({ page }) => {
  await page.goto(pagePath, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.cooked-recipe-ingredients, .cooked-recipe-excerpt')).toHaveCount(0);
});

test('browse search lists only what the visitor can see', async ({ page }) => {
  const results = page.locator('[data-cooked-results]');

  await page.goto(searchPath(`ingredient-${publicWord}`), { waitUntil: 'domcontentloaded' });
  await expect(results).toContainText(`000 E2E Visibility ${publicWord}`);

  await page.goto(searchPath(`ingredient-${guestWord}`), { waitUntil: 'domcontentloaded' });
  await expect(results).toContainText(`000 E2E Visibility ${guestWord}`);

  await page.goto(searchPath(`ingredient-${protectedWord}`), { waitUntil: 'domcontentloaded' });
  await expect(results).not.toContainText('000 E2E Visibility');

  await page.goto(searchPath(guestEmail.slice(0, -5)), { waitUntil: 'domcontentloaded' });
  await expect(results).not.toContainText('000 E2E Visibility');
});
