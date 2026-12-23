import { test, expect } from '../../utils/fixtures';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';
import { ADMIN_USER, CONTRIB_USER } from '../../utils/users';

function createPost(type: string, author: string): number {
  return Number(
    wpCliArgs([
      'post',
      'create',
      `--post_type=${type}`,
      '--post_status=publish',
      `--post_author=${wpCliArgs(['user', 'get', author, '--field=ID'])}`,
      `--post_title=E2E role ${type} by ${author}`,
      '--porcelain',
    ])
  );
}

test.describe('Recipe Editor role', () => {
  let originalSettings: Record<string, unknown> = {};
  const created: number[] = [];

  test.beforeAll(() => {
    originalSettings = getCookedSettings();
    // Cooked Pro blocks every non-admin role from wp-admin when no roles are selected.
    setCookedSettings({ ...originalSettings, disable_dashboard_access: [] });
    wpCliArgs(['user', 'set-role', CONTRIB_USER.user, 'cooked_recipe_editor']);
  });

  test.afterAll(() => {
    wpCliArgs(['user', 'set-role', CONTRIB_USER.user, CONTRIB_USER.role]);
    created.forEach((id) => deletePost(id));
    if (Object.keys(originalSettings).length) {
      setCookedSettings(originalSettings);
    }
  });

  test('edits all recipes, but only its own blog posts', async ({ contribContext }) => {
    const recipe = createPost('cp_recipe', ADMIN_USER.user);
    const ownPost = createPost('post', CONTRIB_USER.user);
    const otherPost = createPost('post', ADMIN_USER.user);
    created.push(recipe, ownPost, otherPost);

    const page = await contribContext.newPage();
    for (const [id, status] of [[recipe, 200], [ownPost, 200], [otherPost, 403]]) {
      const response = await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
      expect(response?.status(), `post ${id}`).toBe(status);
    }

    await page.goto('/wp-admin/edit.php?post_type=cp_recipe');
    await expect(page.locator(`#post-${recipe} .row-actions .trash`)).toHaveCount(1);
    await page.goto('/wp-admin/edit.php?all_posts=1');
    await expect(page.locator(`#post-${ownPost} .row-actions .trash`)).toHaveCount(1);
    await expect(page.locator(`#post-${otherPost}`)).toHaveCount(1);
    await expect(page.locator(`#post-${otherPost} .row-actions .trash`)).toHaveCount(0);
  });
});
