import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../utils/wp-cli';

const TITLE = 'E2E Canonical URL';

const create = (type: string, content = '') =>
  Number(
    wpCliArgs(['post', 'create', `--post_type=${type}`, `--post_title=${TITLE}`, '--post_status=publish', `--post_content=${content}`, '--porcelain'])
  );

const permalink = (id: number) => wpCliArgs(['post', 'get', String(id), '--field=url']).trim();

function createRecipe(post = 0) {
  const id = create('cp_recipe');
  const settings = JSON.stringify({ cooked_version: '2.0.0', ingredients: { i1: { amount: '1', name: 'Flour' } }, directions: { d1: { content: 'Mix.' }, d2: { content: 'Bake.' } } });
  wpCliArgs([
    'eval',
    `update_post_meta(${id}, '_recipe_settings', json_decode(base64_decode('${Buffer.from(settings).toString('base64')}'), true)); ${post ? `update_post_meta(${id}, '_cooked_parent_post', ${post});` : ''}`,
  ]);

  return id;
}

const canonical = (page: Page) => page.locator('link[rel="canonical"]').getAttribute('href');

async function stepUrls(page: Page) {
  const schemas = (await page.locator('script[type="application/ld+json"]').allTextContents())
    .map((text) => JSON.parse(text))
    .filter((schema) => schema['@type'] === 'Recipe');

  return schemas.map((schema) => schema.recipeInstructions.map((step: { url: string }) => step.url) as string[]);
}

test.describe('Canonical URL of recipes created in a post', () => {
  let settings: Record<string, unknown>;
  let post: number;
  let recipes: number[];

  test.beforeAll(() => {
    settings = getCookedSettings();
    post = create('post');
    recipes = [createRecipe(post), createRecipe(post)];
    wpCliArgs(['post', 'update', String(post), `--post_content=${recipes.map((id) => `<!-- wp:cooked/recipe {"id":${id}} /-->`).join('')}`]);
  });

  test.afterAll(() => {
    setCookedSettings(settings);
    [post, ...recipes].forEach((id) => deletePost(id));
  });

  for (const choice of ['post', 'recipe']) {
    test(`search engines show: ${choice}`, async ({ page }) => {
      setCookedSettings({ ...settings, advanced: [], post_recipe_url: choice });
      const postUrl = permalink(post);
      const expected = recipes.map((id) => {
        const url = choice === 'post' ? postUrl : permalink(id);
        return { url, steps: [1, 2].map((step) => `${url}#cooked-recipe-${id}-step-${step}`) };
      });

      for (const [index, id] of recipes.entries()) {
        await page.goto(permalink(id));
        expect(await canonical(page)).toBe(expected[index].url);
        expect(await stepUrls(page)).toEqual([expected[index].steps]);
        await expect(page.locator(`#cooked-recipe-${id}-step-2`)).toHaveCount(1);
      }

      await page.goto(postUrl);
      expect(await canonical(page)).toBe(postUrl);
      expect(await stepUrls(page)).toEqual(expected.map(({ steps }) => steps));
      for (const id of recipes) {
        await expect(page.locator(`#cooked-recipe-${id}-step-2`)).toHaveCount(1);
      }
    });
  }
});

test.describe('Recipes shown in a post they were not created in', () => {
  let settings: Record<string, unknown>;
  let post: number;
  let recipes: number[];

  test.beforeAll(() => {
    settings = getCookedSettings();
    recipes = [createRecipe(), createRecipe()];
    post = create(
      'post',
      `[cooked-recipe id="${recipes[0]}"][cooked-ingredients id="${recipes[1]}"][cooked-directions id="${recipes[1]}"]`
    );
  });

  test.afterAll(() => {
    setCookedSettings(settings);
    [post, ...recipes].forEach((id) => deletePost(id));
  });

  for (const isPublic of [true, false]) {
    test(`steps have their own ID, recipe pages are ${isPublic ? 'public' : 'disabled'}`, async ({ page }) => {
      setCookedSettings({ ...settings, advanced: isPublic ? [] : ['disable_public_recipes'] });
      const postUrl = permalink(post);

      await page.goto(postUrl);
      for (const id of recipes) {
        await expect(page.locator(`#cooked-recipe-${id}-step-2`)).toHaveCount(1);
      }
      await expect(page.locator('#cooked-single-direction-step-2')).toHaveCount(0);

      // One schema each, also for the recipe shown with part shortcodes.
      expect(await stepUrls(page)).toEqual(
        recipes.map((id) => [1, 2].map((step) => (isPublic ? `${permalink(id)}#cooked-single-direction-step-${step}` : `${postUrl}#cooked-recipe-${id}-step-${step}`)))
      );

      if (isPublic) {
        await page.goto(permalink(recipes[0]));
        await expect(page.locator('#cooked-single-direction-step-2')).toHaveCount(1);
      }
    });
  }
});

test.describe('Sitemap', () => {
  let settings: Record<string, unknown>;
  let post: number;
  let recipes: number[];

  test.beforeAll(() => {
    settings = getCookedSettings();
    post = create('post');
    recipes = [createRecipe(post), createRecipe()];
    wpCliArgs(['post', 'update', String(post), `--post_content=[cooked-recipe id="${recipes[0]}"]`]);
  });

  test.afterAll(() => {
    setCookedSettings(settings);
    [post, ...recipes].forEach((id) => deletePost(id));
  });

  test('has a recipe only when its own page is the canonical one', async () => {
    const urls = recipes.map(permalink);
    const inSitemap = () => {
      const all: string[] = JSON.parse(wpCliArgs(['eval', `echo wp_json_encode( array_column( ( new WP_Sitemaps_Posts() )->get_url_list( 1, 'cp_recipe' ), 'loc' ) );`]));

      return urls.filter((url) => all.includes(url));
    };

    setCookedSettings({ ...settings, advanced: [], post_recipe_url: 'post' });
    expect(inSitemap()).toEqual([urls[1]]);

    setCookedSettings({ ...settings, advanced: [], post_recipe_url: 'recipe' });
    expect(inSitemap()).toEqual(urls);
  });
});
