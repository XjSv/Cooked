import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

// Import > Update Posts: replaces the blocks and shortcodes of WP Recipe Maker and WP Delicious
// with the recipes that were imported from them. The other plugins do not have to be active.

const SOURCE = 987001;
const DRAFT_SOURCE = 987002;
const TITLE = 'E2E Update Posts';
const MODIFIED = '2024-05-06 07:08:09';

let recipe = 0;
let draftRecipe = 0;
let copy = 0;
let posts: Record<'block' | 'draft' | 'locked' | 'elementor' | 'siteorigin' | 'html', number>;

function evalPhp(code: string): string {
  return wpCliArgs(['eval', code]).trim();
}

const contentOf = (id: number) => evalPhp(`echo get_post( ${id} )->post_content;`);
const oldBlock = (id: number) => `<!-- wp:wp-recipe-maker/recipe {"id":${id}} -->[wprm-recipe id="${id}"]<!-- /wp:wp-recipe-maker/recipe -->`;

// Written to the database directly, so that the posts start without a revision.
const createPost = (name: string, content: string) =>
  Number(
    evalPhp(`
      global $wpdb;
      $id = wp_insert_post( [ 'post_title' => '${TITLE} ${name}', 'post_status' => 'publish' ] );
      $wpdb->update( $wpdb->posts, [ 'post_content' => base64_decode( '${Buffer.from(content).toString('base64')}' ), 'post_modified' => '${MODIFIED}', 'post_modified_gmt' => '${MODIFIED}' ], [ 'ID' => $id ] );
      foreach ( wp_get_post_revisions( $id, [ 'check_enabled' => false ] ) as $revision ) { wp_delete_post_revision( $revision ); }
      clean_post_cache( $id );
      echo $id;
    `)
  );

const createRecipe = (name: string, status: string, source: number) =>
  Number(
    evalPhp(`
      $id = wp_insert_post( [ 'post_type' => 'cp_recipe', 'post_title' => '${TITLE} ${name}', 'post_status' => '${status}' ] );
      update_post_meta( $id, '_recipe_settings', [ 'cooked_version' => COOKED_VERSION, 'content' => '[cooked-ingredients]', 'ingredients' => [ 1 => [ 'amount' => '2', 'measurement' => '', 'name' => 'e2e carrots' ] ] ] );
      update_post_meta( $id, '_cooked_import_source', 'wp_recipe_maker:${source}' );
      echo $id;
    `)
  );

test.describe('Update Posts', () => {
  test.beforeAll(() => {
    recipe = createRecipe('Soup', 'publish', SOURCE);
    draftRecipe = createRecipe('Hidden Stew', 'draft', DRAFT_SOURCE);
    copy = createRecipe('Soup Copy', 'publish', SOURCE);
    posts = {
      block: createPost('Block', `<!-- wp:wp-recipe-maker/jump-to-recipe /-->\n\n<!-- wp:paragraph -->\n<p>Keep \\ this &amp; that</p>\n<!-- /wp:paragraph -->\n\n${oldBlock(SOURCE)}`),
      draft: createPost('Draft', `[wprm-recipe id="${DRAFT_SOURCE}"]`),
      locked: createPost('Locked', oldBlock(SOURCE)),
      elementor: createPost('Elementor', `[wprm-recipe id="${SOURCE}"]`),
      siteorigin: createPost('SiteOrigin', `[wprm-recipe id="${SOURCE}"]`),
      html: createPost('Html', `<iframe src="https://example.com"></iframe>[wprm-recipe id="${SOURCE}"]`),
    };
    evalPhp(`
      update_post_meta( ${posts.elementor}, '_elementor_edit_mode', 'builder' );
      update_post_meta( ${posts.siteorigin}, 'panels_data', [ 'widgets' => [ [ 'text' => 'Soup' ] ] ] );
      $other = wp_insert_user( [ 'user_login' => 'e2e_update_posts', 'user_pass' => wp_generate_password(), 'role' => 'editor' ] );
      update_post_meta( ${posts.locked}, '_edit_lock', ( time() + 3600 ) . ':' . $other );
    `);
  });

  test.afterAll(() => {
    [recipe, draftRecipe, copy, ...Object.values(posts)].forEach(deletePost);
    wpCliArgs(['user', 'delete', 'e2e_update_posts', '--yes']);
  });

  test('lists the posts first, then replaces the selected ones and keeps a revision', async ({ adminContext, page: visitor }) => {
    const before = contentOf(posts.block);
    const page = await adminContext.newPage();
    await page.goto('/wp-admin/admin.php?page=cooked_import', { waitUntil: 'networkidle' });
    await page.locator('.cooked-admin-section').filter({ hasText: 'Update Posts' }).click();
    await page.getByRole('button', { name: 'Find Posts' }).click();

    const row = (id: number) => page.locator(`.cooked-update-posts-list li[data-post-id="${id}"]`);
    await expect(row(posts.block)).toContainText('2 to replace');
    await expect(row(posts.draft)).toContainText(`Publish these recipes first: ${TITLE} Hidden Stew`);
    await expect(row(posts.draft).getByRole('checkbox')).toBeDisabled();
    await expect(row(posts.elementor)).toContainText('Elementor');
    await expect(row(posts.elementor).getByRole('checkbox')).toBeDisabled();
    await expectAccessible(page, { include: ['.cooked-update-posts'] });
    expect(contentOf(posts.block)).toBe(before);

    await page.getByLabel('Select all').uncheck();
    await row(posts.block).getByRole('checkbox').check();
    await row(posts.locked).getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Replace in Selected Posts' }).click();

    await expect(row(posts.block)).toContainText('Replaced');
    await expect(row(posts.locked)).toContainText('Someone is editing this post');
    await expect(page.locator('.cooked-update-posts-status')).toHaveText('Posts updated: 1 of 2');

    expect(contentOf(posts.block)).toBe(
      `<!-- wp:cooked/recipe-buttons {"id":${recipe},"showPrint":false} /-->\n\n<!-- wp:paragraph -->\n<p>Keep \\ this &amp; that</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:cooked/recipe {"id":${recipe}} /-->`
    );
    expect(evalPhp(`$post = get_post( ${posts.block} ); echo $post->post_modified . '|' . $post->post_modified_gmt;`)).toBe(`${MODIFIED}|${MODIFIED}`);
    expect(contentOf(posts.locked)).toContain('wprm-recipe');
    expect(contentOf(posts.html)).toContain('wprm-recipe');
    expect(evalPhp(`echo implode( '|||', wp_list_pluck( wp_get_post_revisions( ${posts.block} ), 'post_content' ) );`).split('|||')).toContain(before);

    await visitor.goto(`/?p=${posts.block}`);
    await expect(visitor.locator(`#cooked-recipe-embed-${recipe}`)).toContainText('e2e carrots');
    await expect(visitor.getByRole('link', { name: 'Jump to Recipe' })).toHaveAttribute('href', `#cooked-recipe-embed-${recipe}`);
  });

  test('leaves posts of an active page builder alone', () => {
    const find = (code: string) =>
      JSON.parse(
        evalPhp(`
          ${code}
          wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );
          require_once ABSPATH . 'wp-admin/includes/post.php';
          $found = array_column( Cooked\\Import\\PostEmbeds::find_posts(), null, 'id' );
          echo wp_json_encode( [ $found[ ${posts.siteorigin} ]['count'], $found[ ${posts.siteorigin} ]['notes'], $found[ ${posts.html} ]['count'] ] );
        `)
      );

    expect(find('')).toEqual([1, [], 1]);
    expect(find(`define( 'SITEORIGIN_PANELS_VERSION', '2.39.0' );`)).toEqual([0, ['Built with SiteOrigin: replace the recipe there.'], 1]);
    const error = evalPhp(`
      define( 'SITEORIGIN_PANELS_VERSION', '2.39.0' );
      wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );
      echo Cooked\\Import\\PostEmbeds::replace_in_posts( [ ${posts.siteorigin} ] )[0]['error'];
    `);
    expect(error).toBe('This post cannot be changed.');
    expect(contentOf(posts.siteorigin)).toContain('wprm-recipe');
  });

  test('keeps a revision where revisions are off, and HTML that the user may not add', () => {
    const before = contentOf(posts.html);
    const result = evalPhp(`
      define( 'DISALLOW_UNFILTERED_HTML', true );
      wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );
      require_once ABSPATH . 'wp-admin/includes/post.php';
      add_filter( 'wp_revisions_to_keep', '__return_zero' );
      kses_init();
      $result = Cooked\\Import\\PostEmbeds::replace_in_posts( [ ${posts.html} ] );
      echo wp_json_encode( [ $result[0]['error'], has_filter( 'content_save_pre', 'wp_filter_post_kses' ), array_values( wp_list_pluck( wp_get_post_revisions( ${posts.html}, [ 'check_enabled' => false ] ), 'post_content' ) ) ] );
    `);
    const [error, kses, revisions] = JSON.parse(result);
    expect(error).toBe('');
    expect(kses).toBeTruthy();
    expect(revisions).toContain(before);
    expect(contentOf(posts.html)).toBe(`<iframe src="https://example.com"></iframe>[cooked-recipe id="${recipe}"]`);
  });
});
