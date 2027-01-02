import { test, expect, type Page } from '@playwright/test';
import { BROWSE_SLUG, SEED_RECIPES } from '../../../utils/seed';
import { ADMIN_USER, CONTRIB_USER } from '../../../utils/users';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../../utils/wp-cli';

// Pages with more than one search form or recipe list, e.g. a search in the theme header.

const HEADER_SEARCH = '<div id="e2e-header">[cooked-search compact="true" hide_browse="true" hide_sorting="true"]</div>';
const OTHER_AUTHOR_TITLE = 'E2E Other Author Chicken';

const headerSearch = (page: Page) => page.locator('#e2e-header .cooked-browse-search');
const browseForms = (page: Page) => page.locator('.cooked-recipe-search:not(.cooked-search-compact)');
const category = (slug: string) => `input[name="cooked_category_filter[]"][value="${slug}"]`;
const titles = (page: Page) => page.locator('.cooked-recipe').getByRole('link');

function createPage(title: string, content: string): string {
  return wpCliArgs(['post', 'create', '--post_type=page', '--post_status=publish', `--post_title=${title}`, `--post_content=${content}`, '--porcelain']);
}

/** Marks the document, so a full page load can be told from an update in place. */
const markDocument = (page: Page) => page.evaluate(() => document.body.setAttribute('data-e2e-marked', ''));
const markedDocument = (page: Page) => page.locator('body[data-e2e-marked]');

test.describe('Browse page with several forms or lists', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  const created: string[] = [];
  let browsePageId = '';
  let browseContent = '';
  let settings: Record<string, unknown> = {};

  test.beforeAll(() => {
    settings = getCookedSettings();
    browsePageId = String(settings.browse_page);
    browseContent = wpCliArgs(['post', 'get', browsePageId, '--field=post_content']);
    wpCliArgs(['post', 'update', browsePageId, `--post_content=${HEADER_SEARCH}\n\n[cooked-browse]`]);

    const otherAuthor = wpCliArgs(['user', 'get', CONTRIB_USER.user, '--field=ID']);
    const recipeId = wpCliArgs([
      'post', 'create', '--post_type=cp_recipe', '--post_status=publish', `--post_title=${OTHER_AUTHOR_TITLE}`,
      '--post_date=2000-01-05 10:00:00', `--post_author=${otherAuthor}`, '--porcelain',
    ]);
    created.push(recipeId);
    wpCliArgs(['post', 'meta', 'update', recipeId, '_recipe_settings', '{"cooked_version":"2.0.0"}', '--format=json']);
  });

  test.afterAll(() => {
    wpCliArgs(['post', 'update', browsePageId, `--post_content=${browseContent}`]);
    setCookedSettings(settings);
    created.forEach((id) => deletePost(id));
  });

  test('a header search updates the browse form', async ({ page }) => {
    await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });

    await headerSearch(page).fill('beef');
    await expect(page).toHaveURL(/\/browse-recipes\/search\/beef\/?$/);
    await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
    await expect(browseForms(page).locator('.cooked-browse-search')).toHaveValue('beef');

    await browseForms(page).locator('select.cooked-sortby-select').selectOption('title_asc', { force: true });
    await expect(page).toHaveURL(/\/browse-recipes\/search\/beef\/sort\/title_asc\/?$/);
    await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
  });

  test('a form without a sort menu keeps the default sort', async ({ page }) => {
    setCookedSettings({ ...settings, browse_default_sort: 'title_asc' });
    // Cooked Pro's tests add a seed recipe of their own on a shared site.
    const seeded = wpCliArgs(['post', 'list', '--post_type=cp_recipe', '--post_status=publish', '--field=post_title'])
      .split('\n').filter((title) => title.startsWith('E2E Seed'));
    await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });

    await headerSearch(page).fill('E2E Seed');
    await expect(page).toHaveURL(/\/browse-recipes\/search\/E2E%20Seed\/?$/);
    await expect(page.locator('[data-cooked-results]')).toHaveAttribute('data-cooked-recipe-count', String(seeded.length));
    await expect(titles(page).first()).toHaveText(SEED_RECIPES.beef.title);
    setCookedSettings(settings);
  });

  test('searching an author page keeps the author', async ({ page }) => {
    const author = wpCliArgs(['user', 'get', ADMIN_USER.user, '--field=user_nicename']);
    await page.goto(`/${BROWSE_SLUG}/recipe-author/${author}`, { waitUntil: 'networkidle' });

    await headerSearch(page).fill('chicken');
    await expect(page).toHaveURL(new RegExp(`/search/chicken/?\\?recipe_author=${author}$`));
    await expect(titles(page).filter({ hasText: SEED_RECIPES.chicken.title })).toBeVisible();
    await expect(titles(page).filter({ hasText: OTHER_AUTHOR_TITLE })).toHaveCount(0);

    await page.goto(`/${BROWSE_SLUG}/search/chicken`, { waitUntil: 'networkidle' });
    await expect(titles(page).filter({ hasText: OTHER_AUTHOR_TITLE })).toBeVisible();
  });

  test('going back before a filter has loaded restores the list and the form', async ({ page }) => {
    await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });
    const form = browseForms(page);
    const results = page.locator('[data-cooked-results]');

    await form.locator('.cooked-browse-select').click();
    await form.locator(category('e2e-bread')).check();
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(1);

    // The second filter never gets a response.
    await page.route('**/recipe-category/e2e-bread,e2e-breakfast/**', () => {});
    await form.locator(category('e2e-breakfast')).check();
    await expect(page).toHaveURL(/e2e-bread,e2e-breakfast/);
    await expect(results).toHaveAttribute('aria-busy', 'true');

    await page.goBack();
    await expect(page).toHaveURL(/\/recipe-category\/e2e-bread\/sort/);
    await expect(results).toHaveAttribute('aria-busy', 'false');
    await expect(results).not.toHaveClass(/cooked-is-loading/);
    await expect(form.locator(category('e2e-bread'))).toBeChecked();
    await expect(form.locator(category('e2e-breakfast'))).not.toBeChecked();

    await page.unroute('**/recipe-category/e2e-bread,e2e-breakfast/**');
    await form.locator(category('e2e-breakfast')).check();
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(2);
  });

  test('each list is filtered by its own form', async ({ page }) => {
    const pageId = createPage('E2E Two Lists', '[cooked-browse show="2"]\n\n[cooked-browse show="2"]');
    created.push(pageId);
    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
    const lists = page.locator('[data-cooked-results]');
    const firstList = await lists.first().innerText();

    await markDocument(page);
    await browseForms(page).nth(1).locator('.cooked-browse-select').click();
    await browseForms(page).nth(1).locator(category('e2e-bread')).check();

    await expect(lists.nth(1).locator('.cooked-filter-chip')).toHaveCount(1);
    await expect(markedDocument(page)).toHaveCount(1);
    await expect(lists.first().locator('.cooked-filter-chip')).toHaveCount(0);
    expect(await lists.first().innerText()).toBe(firstList);
    await expect(browseForms(page).first().locator(category('e2e-bread'))).not.toBeChecked();

    await page.goBack();
    await expect(lists.nth(1).locator('.cooked-filter-chip')).toHaveCount(0);
  });

  test('a search announces all matching recipes, not only the ones on the page', async ({ page }) => {
    const pageId = createPage('E2E One Per Page', '[cooked-browse show="1"]');
    created.push(pageId);
    const seeded = wpCliArgs(['post', 'list', '--post_type=cp_recipe', '--post_status=publish', '--field=post_title'])
      .split('\n').filter((title) => title.startsWith('E2E Seed'));
    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
    const results = page.locator('[data-cooked-results]');

    await browseForms(page).locator('.cooked-browse-search').fill('E2E Seed');
    await expect(results).toHaveAttribute('data-cooked-recipe-total', String(seeded.length));
    await expect(results).toHaveAttribute('data-cooked-recipe-count', '1');
    await expect(browseForms(page).locator('.cooked-browse-status')).toHaveText(`${seeded.length} recipes found.`);
  });

  test('a header search follows only the list it filters', async ({ page }) => {
    const content = wpCliArgs(['post', 'get', browsePageId, '--field=post_content']);
    wpCliArgs(['post', 'update', browsePageId, `--post_content=${HEADER_SEARCH}\n\n[cooked-browse]\n\n[cooked-browse]`]);

    try {
      await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });
      const lists = page.locator('[data-cooked-results]');
      const search = (index: number) => browseForms(page).nth(index).locator('.cooked-browse-search');

      await markDocument(page);
      await search(1).fill(SEED_RECIPES.beef.title);
      await expect(lists.nth(1)).toHaveAttribute('data-cooked-recipe-count', '1');
      await expect(headerSearch(page)).toHaveValue('');

      await search(0).fill(SEED_RECIPES.chicken.title);
      await expect(headerSearch(page)).toHaveValue(SEED_RECIPES.chicken.title);
      await expect(search(1)).toHaveValue(SEED_RECIPES.beef.title);

      await headerSearch(page).fill(SEED_RECIPES.beef.title);
      await expect(search(0)).toHaveValue(SEED_RECIPES.beef.title);
      await expect(lists.first().getByRole('link', { name: SEED_RECIPES.beef.title }).first()).toBeVisible();
      await expect(markedDocument(page)).toHaveCount(1);
    } finally {
      wpCliArgs(['post', 'update', browsePageId, `--post_content=${content}`]);
    }
  });

  test('a search form without its own list does not change the other forms', async ({ page }) => {
    // The last form is printed with the category of the second list.
    const pageId = createPage(
      'E2E Lists And Search',
      '[cooked-browse category="e2e-bread"]\n\n[cooked-browse category="e2e-breakfast"]\n\n<div id="e2e-footer">[cooked-search]</div>',
    );
    created.push(pageId);
    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
    const form = browseForms(page).first();
    const footer = page.locator('#e2e-footer');

    await expect(form.locator(category('e2e-bread'))).toBeChecked();
    await expect(footer.locator(category('e2e-breakfast'))).toBeChecked();

    await markDocument(page);
    await form.locator('.cooked-browse-search').fill('E2E Seed');
    await expect(page.locator('[data-cooked-results]').first()).toHaveAttribute('data-cooked-url', /cooked_search_s=/);

    await expect(form.locator(category('e2e-bread'))).toBeChecked();
    await expect(form.locator(category('e2e-breakfast'))).not.toBeChecked();
    await expect(footer.locator(category('e2e-breakfast'))).toBeChecked();
    await expect(markedDocument(page)).toHaveCount(1);
  });

  test('a sort menu in the header does not reset the one of the list', async ({ page }) => {
    const content = wpCliArgs(['post', 'get', browsePageId, '--field=post_content']);
    wpCliArgs(['post', 'update', browsePageId, `--post_content=${HEADER_SEARCH.replace(' hide_sorting="true"', '')}\n\n[cooked-browse]`]);

    try {
      await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });
      const sort = browseForms(page).locator('select.cooked-sortby-select');

      await markDocument(page);
      await sort.selectOption('title_asc', { force: true });
      await expect(page).toHaveURL(/\/sort\/title_asc\/?$/);
      await expect(page.locator('[data-cooked-results]')).toHaveAttribute('data-cooked-url', /\/sort\/title_asc$/);
      await expect(sort).toHaveValue('title_asc');
      await expect(page.locator('#e2e-header select.cooked-sortby-select')).toHaveValue('title_asc');
      await expect(markedDocument(page)).toHaveCount(1);
    } finally {
      wpCliArgs(['post', 'update', browsePageId, `--post_content=${content}`]);
    }
  });

  test('changes in two lists at the same time both load', async ({ page }) => {
    const pageId = createPage('E2E Two Lists Together', '[cooked-browse show="2"]\n\n[cooked-browse show="2"]');
    created.push(pageId);
    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
    const lists = page.locator('[data-cooked-results]');

    await markDocument(page);
    // In one step, so the second change falls within the typing delay of the first.
    // The lists show two recipes each, so the search names the seed recipe.
    await page.evaluate(({ selector, query }) => {
      const forms = document.querySelectorAll('.cooked-recipe-search:not(.cooked-search-compact)');
      const search = forms[0].querySelector<HTMLInputElement>('.cooked-browse-search')!;
      search.value = query;
      search.dispatchEvent(new Event('input', { bubbles: true }));
      forms[1].querySelector<HTMLInputElement>(selector)!.click();
    }, { selector: category('e2e-bread'), query: SEED_RECIPES.beef.title });

    await expect(lists.first().getByRole('link', { name: SEED_RECIPES.beef.title }).first()).toBeVisible();
    await expect(lists.nth(1).locator('.cooked-filter-chip')).toHaveCount(1);
    await expect(page.locator('[data-cooked-results][aria-busy="true"]')).toHaveCount(0);
    await expect(browseForms(page).first().locator('.cooked-browse-search')).toHaveValue(SEED_RECIPES.beef.title);
    await expect(browseForms(page).nth(1).locator(category('e2e-bread'))).toBeChecked();
    await expect(markedDocument(page)).toHaveCount(1);
  });

  test('a list on another page keeps its own options and URL', async ({ page }) => {
    const pageId = createPage('E2E Bread List', '[cooked-browse category="e2e-bread"]');
    created.push(pageId);
    const slug = wpCliArgs(['post', 'get', pageId, '--field=post_name']);
    await page.goto(`/${slug}/`, { waitUntil: 'networkidle' });

    await markDocument(page);
    const search = browseForms(page).locator('.cooked-browse-search');
    await search.fill('E2E Seed');
    await search.press('Enter');

    await expect(page).toHaveURL(new RegExp(`/${slug}/?\\?.*cooked_search_s=E2E`));
    await expect(titles(page).filter({ hasText: SEED_RECIPES.bread.title }).first()).toBeVisible();
    await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toHaveCount(0);
    await expect(markedDocument(page)).toHaveCount(1);
    // The form also sends the list's own category, which cannot be removed.
    await expect(page).toHaveURL(/e2e-bread/);
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(0);

    await page.reload({ waitUntil: 'networkidle' });
    await expect(titles(page).filter({ hasText: SEED_RECIPES.bread.title }).first()).toBeVisible();
    await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toHaveCount(0);
    await expect(search).toHaveValue('E2E Seed');
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(0);
  });

  test('a search with a slash is sent in the query string', async ({ page }) => {
    await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });
    const search = browseForms(page).locator('.cooked-browse-search');

    await search.fill('beef/none');
    await search.press('Enter');

    await expect(page).toHaveURL(/\?cooked_search_s=beef%2Fnone$/);
    await expect(page).not.toHaveURL(/\/search\//);
    await expect(titles(page)).toHaveCount(0);

    await page.reload({ waitUntil: 'networkidle' });
    await expect(search).toHaveValue('beef/none');
    await expect(titles(page)).toHaveCount(0);
  });

  test('a list category replaces the default category', async ({ page }) => {
    const breakfast = wpCliArgs(['term', 'get', 'cp_recipe_category', 'e2e-breakfast', '--by=slug', '--field=term_id']);
    const pageId = createPage('E2E Bread Default', '[cooked-browse category="e2e-bread"]');
    created.push(pageId);

    try {
      setCookedSettings({ ...settings, browse_default_cp_recipe_category: breakfast });
      await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
      await expect(titles(page).filter({ hasText: SEED_RECIPES.bread.title }).first()).toBeVisible();
      const bread = browseForms(page).locator(category('e2e-bread'));
      await expect(bread).toBeChecked();

      // The list's own category cannot be removed. One the visitor chose can, which brings back the list's own.
      const chips = page.locator('.cooked-filter-chip');
      await expect(chips).toHaveCount(0);
      await page.goto(`/?page_id=${pageId}&cp_recipe_category=e2e-breakfast`, { waitUntil: 'networkidle' });
      await expect(chips).toHaveAttribute('data-term', 'e2e-breakfast');
      await chips.click();
      await expect(chips).toHaveCount(0);
      await expect(bread).toBeChecked();
      await expect(bread).toHaveAttribute('aria-disabled', 'true');
    } finally {
      setCookedSettings(settings);
    }
  });

  test('the only category of a list cannot be unticked until another one is ticked', async ({ page }) => {
    const pageId = createPage('E2E Locked Bread', '[cooked-browse category="e2e-bread"]');
    created.push(pageId);
    const bread = browseForms(page).locator(category('e2e-bread'));
    const breakfast = browseForms(page).locator(category('e2e-breakfast'));
    const clear = browseForms(page).locator('.cooked-filter-all');
    const results = page.locator('[data-cooked-results]');

    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
    const url = page.url();
    await browseForms(page).locator('.cooked-browse-select').click();
    await expect(clear).toBeHidden();

    await bread.evaluate((input: HTMLInputElement) => input.click());
    await bread.press('Space');
    await expect(bread).toBeChecked();
    await expect(results).not.toHaveAttribute('aria-busy', 'true');
    expect(page.url()).toBe(url);

    // The list's own category is still sent, so the other one is added to it.
    await breakfast.check();
    await expect(page).toHaveURL(/e2e-bread.*e2e-breakfast|e2e-breakfast.*e2e-bread/);
    await expect(clear).toBeVisible();
    await expect(bread).toBeChecked();
    await expect(bread).not.toHaveAttribute('aria-disabled');

    await bread.uncheck();
    await expect(page).not.toHaveURL(/e2e-bread/);
    await expect(results).toHaveAttribute('aria-busy', 'false');
    await expect(bread).not.toBeChecked();

    await clear.click();
    await expect(bread).toBeChecked();
    await expect(bread).toHaveAttribute('aria-disabled', 'true');
    await expect(breakfast).not.toBeChecked();
    await expect(clear).toBeHidden();
  });

  test('a search form above a list without its own search keeps the filters and sort order', async ({ page }) => {
    const content = wpCliArgs(['post', 'get', browsePageId, '--field=post_content']);
    wpCliArgs(['post', 'update', browsePageId, '--post_content=[cooked-search]\n\n[cooked-browse search="false"]']);

    try {
      await page.goto(`/${BROWSE_SLUG}/recipe-category/e2e-bread/sort/title_asc/`, { waitUntil: 'networkidle' });
      const bread = page.locator(category('e2e-bread'));
      const sort = page.locator('select.cooked-sortby-select');
      await expect(bread).toBeChecked();
      await expect(sort).toHaveValue('title_asc');
      await expect(page.locator('.cooked-browse-select .cooked-field-title')).not.toHaveText('Browse');

      await browseForms(page).locator('.cooked-browse-search').fill(SEED_RECIPES.bread.title);
      await expect(page).toHaveURL(/recipe-category\/e2e-bread\/search\/.*sort\/title_asc/);
      await expect(page.locator('[data-cooked-results]')).toHaveAttribute('aria-busy', 'false');
      await expect(bread).toBeChecked();
      await expect(sort).toHaveValue('title_asc');
    } finally {
      wpCliArgs(['post', 'update', browsePageId, `--post_content=${content}`]);
    }
  });

  test('a filter chip without a checkbox updates the list in place', async ({ page }) => {
    const content = wpCliArgs(['post', 'get', browsePageId, '--field=post_content']);
    wpCliArgs(['post', 'update', browsePageId, '--post_content=[cooked-browse hide_browse="true"]']);

    try {
      await page.goto(`/${BROWSE_SLUG}/recipe-category/e2e-bread/`, { waitUntil: 'networkidle' });
      const chip = page.locator('[data-cooked-filter-chip][data-term="e2e-bread"]');
      await expect(chip).toHaveCount(1);
      await expect(page.locator('.cooked-recipe-search input[type="hidden"][name="cp_recipe_category"]')).toHaveCount(1);

      await markDocument(page);
      await chip.click();

      await expect(chip).toHaveCount(0);
      await expect(page).not.toHaveURL(/recipe-category/);
      await expect(markedDocument(page)).toHaveCount(1);
    } finally {
      wpCliArgs(['post', 'update', browsePageId, `--post_content=${content}`]);
    }
  });

  test('a failed load does not replace a newer search', async ({ page }) => {
    await page.goto(`/${BROWSE_SLUG}`, { waitUntil: 'networkidle' });
    const search = browseForms(page).locator('.cooked-browse-search');

    // The first search fails while the next one waits for its typing delay.
    await page.route('**/search/beef/**', async (route) => {
      await search.evaluate((input: HTMLInputElement) => {
        input.value = 'chicken';
        input.dispatchEvent(new Event('input', { bubbles: true }));
      });
      await route.abort();
    }, { times: 1 });

    await markDocument(page);
    await search.fill('beef');

    await expect(page).toHaveURL(/\/search\/chicken\//);
    await expect(titles(page).filter({ hasText: SEED_RECIPES.chicken.title })).toBeVisible();
    await expect(search).toHaveValue('chicken');
    await expect(markedDocument(page)).toHaveCount(1);
  });

  test('a header search on another page opens the browse page', async ({ page }) => {
    const pageId = createPage('E2E Recipe Grid', `${HEADER_SEARCH}\n\n[cooked-browse search="false" show="1"]`);
    created.push(pageId);
    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });

    await markDocument(page);
    await headerSearch(page).fill('beef');
    await headerSearch(page).press('Enter');

    await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
    await expect(browseForms(page)).toBeVisible();
    await expect(markedDocument(page)).toHaveCount(0);
  });

  test('a header search on a page whose URL starts like the browse page opens the browse page', async ({ page }) => {
    const pageId = createPage('E2E Roundup', `${HEADER_SEARCH}\n\n[cooked-browse search="false" show="1"]`);
    created.push(pageId);
    const slug = `${BROWSE_SLUG}-roundup`;
    wpCliArgs(['post', 'update', pageId, `--post_name=${slug}`]);
    const frontPage = wpCliArgs(['option', 'get', 'page_on_front']);
    const showOnFront = wpCliArgs(['option', 'get', 'show_on_front']);

    const searchOpensBrowsePage = async () => {
      await page.goto(`/${slug}`, { waitUntil: 'networkidle' });
      await markDocument(page);
      await headerSearch(page).fill('beef');
      await headerSearch(page).press('Enter');
      await expect(browseForms(page)).toBeVisible();
      await expect(markedDocument(page)).toHaveCount(0);
      await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
    };

    await searchOpensBrowsePage();

    // Every URL starts with the browse page's when it is the front page.
    try {
      wpCliArgs(['option', 'update', 'show_on_front', 'page']);
      wpCliArgs(['option', 'update', 'page_on_front', browsePageId]);
      wpCliArgs(['rewrite', 'flush']);
      await searchOpensBrowsePage();

      await page.goto('/', { waitUntil: 'networkidle' });
      await markDocument(page);
      await headerSearch(page).fill('beef');
      await expect(page).toHaveURL(/\/search\/beef\/?$/);
      await expect(titles(page).filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
      await expect(markedDocument(page)).toHaveCount(1);
    } finally {
      wpCliArgs(['option', 'update', 'page_on_front', frontPage]);
      wpCliArgs(['option', 'update', 'show_on_front', showOnFront]);
      wpCliArgs(['rewrite', 'flush']);
    }
  });
});
