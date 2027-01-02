/*
Cooked Javascript Functions

Contents:
1. Variables
2a. Cooked Gallery Callback
2b. Cooked Gallery Init
3. Ingredients
4. Servings Switcher
5. Browse Search Button
6. Timers
7. Full-Screen Mode
8. Jump to Recipe
*/

var cooked_loading = false;

(function($) {

    /****   1. Variables   ****/
    $_Cooked_Ingredient_Boxes = $('.cooked-ingredient-checkbox');
    $_Cooked_Ajax_List = $('.cooked-recipe-loader');
    $_Cooked_Recipe_Search = $('.cooked-recipe-search');
    $_Cooked_Timers = $('.cooked-timer > a');
    $_Cooked_FSM_Button = $('.cooked-fsm-button');

    $(document).ready(function() {

        /****   3. Ingredients   ****/

        if ( $_Cooked_Ingredient_Boxes.length ) {

            init_cooked_ingredients($_Cooked_Ingredient_Boxes);
        }

        function init_cooked_ingredients( Cooked_Ingredient_Boxes ){
            // Set here, not in PHP: wp_kses_post() strips aria-checked.
            Cooked_Ingredient_Boxes.each(function() {
                var $row = $(this).parent(),
                    label = $row.children('.cooked-ing-amount, .cooked-ing-measurement, .cooked-ing-name').map(function() {
                        return $(this).text().trim() || null;
                    }).get().join(' ');

                $(this).attr({
                    role: 'checkbox',
                    tabindex: '0',
                    'aria-checked': $(this).hasClass('cooked-checked') ? 'true' : 'false',
                    'aria-label': label || $row.text().trim()
                });
            });

            Cooked_Ingredient_Boxes.on( 'click', function() {
                toggle_cooked_checkbox( $(this) );
            });

            Cooked_Ingredient_Boxes.on( 'keydown', function(e) {
                if ('Enter' === e.key || ' ' === e.key) {
                    e.preventDefault();
                    $(this).trigger('click');
                }
            });
        }

        $(document).on('click', '.cooked-directions-checkable .cooked-direction-number', function() {
            toggle_cooked_checkbox( $(this) );
        });

        $(document).on('keydown', '.cooked-directions-checkable .cooked-direction-number', function(e) {
            if ('Enter' === e.key || ' ' === e.key) {
                e.preventDefault();
                $(this).trigger('click');
            }
        });

        // Ticked ingredients and steps, kept in the browser: { recipeId: { t, ingredients: [keys], steps: [keys] } }
        // v1 is the format of the stored data, not the plugin version. Raise it only when older data can't be read.
        var progressKey = 'cooked:v1:' + cooked_functions_js_vars.blog_id + ':progress';
        var progressLifetime = cooked_functions_js_vars.progress_hours * 60 * 60 * 1000;
        var progressStored = true;
        var progress = {};

        // Read again before each change, as another tab may have saved since.
        function read_cooked_progress() {
            if (!progressStored) {
                return;
            }
            try {
                var stored = JSON.parse(window.localStorage.getItem(progressKey));
                progress = $.isPlainObject(stored) ? stored : {};
            } catch (err) {
                progress = {};
            }
        }

        function save_cooked_progress() {
            try {
                if ($.isEmptyObject(progress)) {
                    window.localStorage.removeItem(progressKey);
                } else {
                    window.localStorage.setItem(progressKey, JSON.stringify(progress));
                }
            } catch (err) {
                // Without storage, ticks last until the page is closed.
                progressStored = false;
            }
        }

        function set_cooked_checkbox( $box, checked ) {
            $box.toggleClass('cooked-checked', checked).attr('aria-checked', checked ? 'true' : 'false');
            $box.parent().toggleClass('cooked-checked', checked);
        }

        function count_cooked_steps( $list ) {
            var $count = $list.find('.cooked-directions-done-count'),
                done = String($list.find('.cooked-direction-number.cooked-checked').length);

            // Screen readers announce the counter whenever it is written.
            if ($count.text() !== done) {
                $count.text(done);
            }
        }

        // Shows the stored ticks in every copy of the recipe: the page, embeds and Cook Mode.
        function apply_cooked_progress( recipeId ) {
            var entry = progress[recipeId] || {};

            $('.cooked-recipe-ingredients, .cooked-recipe-directions').filter(function() {
                return $(this).attr('data-recipe-id') === String(recipeId);
            }).each(function() {
                var $list = $(this),
                    keys = entry[$list.hasClass('cooked-recipe-ingredients') ? 'ingredients' : 'steps'] || [];

                $list.find('[data-key]').each(function() {
                    set_cooked_checkbox(
                        $(this).children('.cooked-ingredient-checkbox, .cooked-direction-number'),
                        keys.indexOf($(this).attr('data-key')) !== -1
                    );
                });

                count_cooked_steps($list);
                $list.children('.cooked-progress-clear').prop('hidden', !$list.find('.cooked-checked').length);
            });
        }

        function toggle_cooked_checkbox( $box ) {
            var $list = $box.closest('.cooked-recipe-ingredients, .cooked-recipe-directions'),
                recipeId = $list.attr('data-recipe-id'),
                key = $box.parent().attr('data-key'),
                checked = !$box.hasClass('cooked-checked');

            if (!recipeId || !key) {
                set_cooked_checkbox($box, checked);
                count_cooked_steps($list);
                return;
            }

            read_cooked_progress();

            var type = $list.hasClass('cooked-recipe-ingredients') ? 'ingredients' : 'steps',
                entry = $.extend({ ingredients: [], steps: [] }, progress[recipeId]);

            entry.t = Date.now();
            entry[type] = entry[type].filter(function(stored) {
                return stored !== key;
            });
            if (checked) {
                entry[type].push(key);
            }

            if (entry.ingredients.length || entry.steps.length) {
                progress[recipeId] = entry;
            } else {
                delete progress[recipeId];
            }

            save_cooked_progress();
            apply_cooked_progress(recipeId);
        }

        $(document).on('click', '.cooked-progress-clear', function() {
            var $list = $(this).parent(),
                recipeId = $list.attr('data-recipe-id');

            read_cooked_progress();
            delete progress[recipeId];
            save_cooked_progress();
            apply_cooked_progress(recipeId);

            // The button is hidden now, so keyboard focus moves to the checkbox above it.
            $list.find('.cooked-ingredient-checkbox, .cooked-direction-number').last().trigger('focus');
        });

        read_cooked_progress();
        $.each(progress, function(recipeId, entry) {
            if (!entry || !(entry.t > Date.now() - progressLifetime)) {
                delete progress[recipeId];
                save_cooked_progress();
            } else {
                apply_cooked_progress(recipeId);
            }
        });

        // The "Step photos" switch ([cooked-directions media_toggle]). The choice counts for every recipe.
        var stepPhotosKey = 'cooked:v1:' + cooked_functions_js_vars.blog_id + ':stepPhotos';

        function show_cooked_step_photos( show ) {
            $('.cooked-step-photos').prop('hidden', false).attr('aria-checked', show ? 'true' : 'false')
                .closest('.cooked-recipe-directions').toggleClass('cooked-directions-media-hidden', !show);
        }

        if ($('.cooked-step-photos').length) {
            var stepPhotos = null;
            try {
                stepPhotos = window.localStorage.getItem(stepPhotosKey);
            } catch (err) {}
            show_cooked_step_photos('off' !== stepPhotos);

            $(document).on('click', '.cooked-step-photos', function() {
                var show = 'true' !== $(this).attr('aria-checked');
                show_cooked_step_photos(show);
                try {
                    window.localStorage.setItem(stepPhotosKey, show ? 'on' : 'off');
                } catch (err) {}
            });
        }

        /****   4. Servings Switcher   ****/

        var servingsRestoreKey = 'cooked_servings_restore';
        var servingsRestore = null;

        try {
            servingsRestore = JSON.parse(window.sessionStorage.getItem(servingsRestoreKey));
            window.sessionStorage.removeItem(servingsRestoreKey);
        } catch (err) {}

        // A page can show several recipes, so the restore names the control by its position.
        $('.cooked-servings-toggle').on('change', '.cooked-servings-toggle-changer', function() {
            var index = $('.cooked-servings-toggle').index($(this).closest('.cooked-servings-toggle'));
            try {
                window.sessionStorage.setItem(servingsRestoreKey, JSON.stringify({ y: window.scrollY, focus: 'toggle', index: index }));
            } catch (err) {}
            var value = $(this).val();
            var url = new URL(window.location.href);
            if (value) {
                url.searchParams.set('servings', value);
            } else {
                url.searchParams.delete('servings');
            }
            window.location.href = url.toString();
        });

        if (servingsRestore && servingsRestore.focus === 'toggle') {
            window.scrollTo(0, servingsRestore.y || 0);
            var $toggleChecked = $('.cooked-servings-toggle').eq(servingsRestore.index || 0).find('.cooked-servings-toggle-changer:checked').first();
            if ($toggleChecked.length) {
                $toggleChecked[0].focus({ preventScroll: true });
            }
            servingsRestore = null;
        }

        var $servingsSelects = $('select.cooked-servings-changer');

        $servingsSelects.on('change', function() {
            try {
                window.sessionStorage.setItem(servingsRestoreKey, JSON.stringify({ y: window.scrollY, focus: 'select', index: $servingsSelects.index(this) }));
            } catch (err) {}
            var url = new URL(window.location.href);
            url.searchParams.set('servings', $(this).val());
            window.location.href = url.toString();
        });

        if (servingsRestore && servingsRestore.focus === 'select') {
            window.scrollTo(0, servingsRestore.y || 0);
            var $servingsSelect = $servingsSelects.eq(servingsRestore.index || 0);
            if ($servingsSelect.length) {
                $servingsSelect[0].focus({ preventScroll: true });
            }
            servingsRestore = null;
        }

        $('.cooked-servings-stepper').each(function(stepperIndex) {
            var $stepper = $(this);
            var $input = $stepper.find('.cooked-servings-changer');
            var $minus = $stepper.find('.cooked-servings-step[data-step="-1"]');
            var $plus = $stepper.find('.cooked-servings-step[data-step="1"]');
            var original = parseFloat($input.val()) || 1;
            var timer = null;

            function setServings(value, focusTarget) {
                $input.val(value);
                $minus.prop('disabled', value <= 1);
                clearTimeout(timer);
                if (value === original) {
                    return;
                }
                timer = setTimeout(function() {
                    try {
                        window.sessionStorage.setItem(servingsRestoreKey, JSON.stringify({ y: window.scrollY, focus: focusTarget, index: stepperIndex }));
                    } catch (err) {}
                    var url = new URL(window.location.href);
                    url.searchParams.set('servings', value);
                    window.location.href = url.toString();
                }, 500);
            }

            function step(direction, focusTarget) {
                var current = parseFloat($input.val()) || original;
                var next = direction > 0 ? Math.floor(current) + 1 : Math.ceil(current) - 1;
                setServings(Math.max(1, next), focusTarget);
            }

            function commitTyped() {
                var typed = parseFloat($input.val());
                setServings(isNaN(typed) ? original : Math.max(1, Math.round(typed)), '');
            }

            $stepper.on('click', '.cooked-servings-step', function(e) {
                e.preventDefault();
                var direction = parseInt($(this).attr('data-step'), 10);
                step(direction, direction > 0 ? 'plus' : 'minus');
            });

            $input.on('keydown', function(e) {
                if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
                    e.preventDefault();
                    step(e.key === 'ArrowUp' ? 1 : -1, '');
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    commitTyped();
                }
            });

            $input.on('change', commitTyped);

            if (servingsRestore && (servingsRestore.index || 0) === stepperIndex) {
                var $focus = servingsRestore.focus === 'plus' ? $plus : (servingsRestore.focus === 'minus' ? $minus : $());
                if ($focus.length && !$focus.prop('disabled')) {
                    $focus[0].focus({ preventScroll: true });
                }
            }
        });

        if (servingsRestore) {
            window.scrollTo(0, servingsRestore.y || 0);
            servingsRestore = null;
        }

        /****   4b. Measurement System Switcher   ****/

        if ( $('.cooked-measurement-system').length ) {
            var msSelectField = $('.cooked-measurement-system').find('.cooked-measurement-system-changer');
            msSelectField.on('change', function(e) {
                // Cooked Pro's shopping list converts units in place; reloading here would discard its state.
                if ( $(this).closest('[data-cooked-units="local"]').length ) {
                    return;
                }
                e.preventDefault();
                var ms = $(this).val();
                const url = new URL(window.location.href);
                if ( ms ) {
                    url.searchParams.set('measurement_system', ms);
                } else {
                    url.searchParams.delete('measurement_system');
                }
                window.location.href = url.toString();
            });
        }

        /****   5. Browse Search & Filters   ****/

        if ( $_Cooked_Recipe_Search.length ) {
            var browseResultsSelector = '[data-cooked-results]';
            var browsePageUrl         = null;

            // The terms of the other taxonomies (e.g. cuisines) that Cooked Pro adds to the filter panel. An empty term is "All".
            var browseTermSelector   = 'a[data-cooked-filter-taxonomy]';
            var hiddenFilterSelector = 'input[type="hidden"][name^="cp_recipe_"], input[type="hidden"][name="cooked_show_all"]';

            function cookedStripTags(value) {
                return wp.sanitize.stripTags(String(value || ''));
            }

            // The search form that belongs to a recipe list: the one printed just before it.
            function cookedBrowseSection(results) {
                var sibling = results ? results.previousElementSibling : null;

                while (sibling && !sibling.matches(browseResultsSelector)) {
                    if (sibling.matches('.cooked-recipe-search')) {
                        return sibling;
                    }
                    sibling = sibling.previousElementSibling;
                }

                return null;
            }

            // The list a form filters. A form without its own list (e.g. in the theme header) only
            // filters the list on the Browse page; elsewhere it submits normally. A list outside
            // the Browse page loads from its own post or page.
            function cookedBrowseResults(form) {
                var lists   = Array.from((form ? form.ownerDocument : document).querySelectorAll(browseResultsSelector));
                var section = form ? form.closest('.cooked-recipe-search') : null;
                var own     = lists.find(function(list) {
                    return section && cookedBrowseSection(list) === section;
                });

                if (own) {
                    return cooked_functions_js_vars.is_browse_page || cooked_functions_js_vars.page_url ? own : null;
                }

                return cooked_functions_js_vars.is_browse_page ? lists.find(cookedBrowseSection) || lists[0] || null : null;
            }

            // The search forms that show the state of a list: its own first, then those without a list that filter it.
            function cookedBrowseSections(doc, results) {
                var own = cookedBrowseSection(results);

                return (own ? [own] : []).concat(Array.from(doc.querySelectorAll('.cooked-recipe-search')).filter(function(section) {
                    return section !== own && cookedBrowseResults(section.querySelector('form')) === results;
                }));
            }

            function cookedBrowseForm(element) {
                return element.closest('form');
            }

            function cookedEncodeTaxonomyValue(value) {
                return String(value || '')
                    .split(',')
                    .map(function(term) {
                        return encodeURIComponent(term.trim());
                    })
                    .filter(Boolean)
                    .join(',');
            }

            // The URL of the current post or page with the form's fields, for a list outside the Browse page.
            function cookedPageUrl(form) {
                var pageUrl = new URL(cooked_functions_js_vars.page_url, window.location.origin);

                new FormData(form).forEach(function(value, key) {
                    if ('page_id' !== key && '' !== value) {
                        pageUrl.searchParams.append(key, value);
                    }
                });

                return pageUrl.toString();
            }

            function cookedBrowseUrl(form) {
                if (!cooked_functions_js_vars.is_browse_page) {
                    return cookedPageUrl(form);
                }

                var $form      = $(form);
                var categories = $form.find('input[name="cooked_category_filter[]"]:checked').map(function() {
                    return this.value;
                }).get();
                var values = {
                    category: categories.length ? categories.join(',') : cookedStripTags($form.find('[name="cp_recipe_category"]').val() || ''),
                    method: cookedStripTags($form.find('[name="cp_recipe_cooking_method"]').val() || ''),
                    cuisine: cookedStripTags($form.find('[name="cp_recipe_cuisine"]').val() || ''),
                    tags: cookedStripTags($form.find('[name="cp_recipe_tags"]').val() || ''),
                    diet: cookedStripTags($form.find('[name="cp_recipe_diet"]').val() || ''),
                    search: cookedStripTags($form.find('[name="cooked_search_s"]').val() || ''),
                    sort: cookedStripTags($form.find('[name="cooked_browse_sort_by"]').val() || ''),
                    author: cookedStripTags($form.find('[name="recipe_author"]').val() || ''),
                };

                // Without pretty permalinks, let WordPress read the form fields from the query string.
                if (!cooked_functions_js_vars.permalink_structure) {
                    var queryUrl = new URL(form.action, window.location.origin);
                    var params   = new URLSearchParams();

                    queryUrl.search = '';
                    new FormData(form).forEach(function(value, key) {
                        params.append(key, value);
                    });
                    queryUrl.search = params.toString();

                    return queryUrl.toString();
                }

                var segments       = [];
                var taxonomyFields = [
                    { value: values.category, prefix: cooked_functions_js_vars.recipe_category_slug, multiple: true },
                    { value: values.method, prefix: cooked_functions_js_vars.recipe_cooking_method_slug, name: 'cp_recipe_cooking_method' },
                    { value: values.cuisine, prefix: cooked_functions_js_vars.recipe_cuisine_slug, name: 'cp_recipe_cuisine' },
                    { value: values.tags, prefix: cooked_functions_js_vars.recipe_tags_slug, name: 'cp_recipe_tags' },
                    { value: values.diet, prefix: cooked_functions_js_vars.recipe_diet_slug, name: 'cp_recipe_diet' },
                ];
                var queryFields    = [];

                taxonomyFields.forEach(function(field) {
                    if (!field.value) {
                        return;
                    }

                    // The rewrite rules read one taxonomy from the path. The others go in the query string.
                    if (segments.length) {
                        queryFields.push(field.name + '=' + cookedEncodeTaxonomyValue(field.value));
                        return;
                    }

                    var safeValue = field.multiple ? cookedEncodeTaxonomyValue(field.value) : encodeURIComponent(field.value);
                    segments.push(encodeURIComponent(field.prefix) + '/' + safeValue);
                });

                // Some servers refuse an encoded slash in the path.
                var searchInQuery = values.search.indexOf('/') !== -1;

                if (values.search && !searchInQuery) {
                    segments.push('search/' + encodeURIComponent(values.search));
                }

                // Without a sort field, the site's default sort applies.
                if (values.sort) {
                    segments.push('sort/' + encodeURIComponent(values.sort));
                }

                // Build URL using browse_page_url as base (includes language prefix for multilingual sites).
                var baseUrl = cooked_functions_js_vars.browse_page_url || cooked_functions_js_vars.site_url;

                // WPML can add the language as a URL parameter.
                var queryStart = baseUrl.indexOf('?');
                var baseQuery  = queryStart === -1 ? '' : baseUrl.slice(queryStart).replace(/\/+$/, '');

                if (baseQuery) {
                    baseUrl = baseUrl.slice(0, queryStart);
                }

                var browseUrl = (baseUrl + '/' + segments.join('/')).replace(/\/+/g, '/').replace(':/', '://') + baseQuery;

                queryFields.forEach(function(field) {
                    browseUrl += (browseUrl.indexOf('?') === -1 ? '?' : '&') + field;
                });

                if (searchInQuery) {
                    browseUrl += (browseUrl.indexOf('?') === -1 ? '?' : '&') + 'cooked_search_s=' + encodeURIComponent(values.search);
                }

                // The author rewrite rule cannot be combined with the other segments.
                if (values.author) {
                    browseUrl += (browseUrl.indexOf('?') === -1 ? '?' : '&') + 'recipe_author=' + encodeURIComponent(values.author);
                }

                if ($form.find('[name="cooked_show_all"]').val()) {
                    browseUrl += (browseUrl.indexOf('?') === -1 ? '?' : '&') + 'cooked_show_all=1';
                }

                return browseUrl;
            }

            function cookedNormalizeUrl(url) {
                try {
                    var parsed = new URL(url, window.location.origin);
                    parsed.hash = '';
                    return parsed.href.replace(/\/+$/, '');
                } catch (error) {
                    return String(url || '');
                }
            }

            function cookedBrowseStatus(form, message) {
                var status = form.closest('.cooked-recipe-search').querySelector('.cooked-browse-status');

                if (!status) {
                    return;
                }

                status.textContent = '';
                window.setTimeout(function() {
                    status.textContent = message;
                }, 50);
            }

            function cookedAnnounceResults(form, results) {
                var count = parseInt(results.getAttribute('data-cooked-recipe-total'), 10);

                // A theme's own list template may not print the total.
                if (isNaN(count)) {
                    count = parseInt(results.getAttribute('data-cooked-recipe-count'), 10);
                }

                if (isNaN(count)) {
                    count = results.querySelectorAll('.cooked-recipe').length;
                }

                if (count < 1) {
                    cookedBrowseStatus(form, cooked_functions_i18n_js_vars.i18n_browse_no_results);
                    return;
                }

                if (1 === count) {
                    cookedBrowseStatus(form, cooked_functions_i18n_js_vars.i18n_browse_results_one);
                    return;
                }

                cookedBrowseStatus(form, cooked_functions_i18n_js_vars.i18n_browse_results_many.replace('%s', count));
            }

            // Sets the hidden field that holds a taxonomy's terms, and adds the field when the form has none.
            function cookedSetHiddenTerms(form, taxonomy, value) {
                var input = form.querySelector('input[type="hidden"][name="' + taxonomy + '"]');

                if (!input && value) {
                    input      = document.createElement('input');
                    input.type = 'hidden';
                    input.name = taxonomy;
                    form.appendChild(input);
                }

                if (input) {
                    input.value = value;
                }
            }

            // Shows whether a term is selected, with the markup the server uses for it.
            function cookedMarkBrowseTerm(link, isSelected) {
                if (isSelected === link.hasAttribute('aria-current')) {
                    return;
                }

                var hadFocus = document.activeElement === link;
                var wrap     = link.parentNode;

                if (isSelected) {
                    wrap           = document.createElement('strong');
                    wrap.innerHTML = '<i class="cooked-icon cooked-icon-angle-right"></i>&nbsp;&nbsp;';
                    link.parentNode.insertBefore(wrap, link);
                    wrap.appendChild(link);
                    link.setAttribute('aria-current', 'true');
                } else {
                    if ('STRONG' === wrap.tagName) {
                        wrap.replaceWith(link);
                    }
                    link.removeAttribute('aria-current');
                }

                // Moving a link in the page takes the focus away from it.
                if (hadFocus) {
                    link.focus({ preventScroll: true });
                }
            }

            // A list's own category or other term, which the visitor cannot remove.
            function cookedIsLockedFilter(element) {
                return 'true' === element.getAttribute('aria-disabled');
            }

            function cookedLockFilter(element, isLocked) {
                if (isLocked) {
                    element.setAttribute('aria-disabled', 'true');
                } else {
                    element.removeAttribute('aria-disabled');
                }
            }

            // The state the server rendered into a list's search forms.
            function cookedReadBrowseControls(doc, results) {
                var sections = cookedBrowseSections(doc, results);
                var template = results.querySelector('template[data-cooked-search-state]');
                var state    = { categories: {}, locked: {}, hidden: {}, terms: {}, allLinks: {}, search: null, sort: null, wrap: null, filtered: false };

                // Forms printed before the list do not know its filters.
                if (template) {
                    sections.unshift(template.content);
                }

                sections.forEach(function(section) {
                    section.querySelectorAll('input[name="cooked_category_filter[]"]').forEach(function(input) {
                        if (input.defaultChecked) {
                            state.categories[input.value] = true;
                        }
                        if (cookedIsLockedFilter(input)) {
                            state.locked['cp_recipe_category/' + input.value] = true;
                        }
                    });

                    section.querySelectorAll(hiddenFilterSelector).forEach(function(input) {
                        state.hidden[input.name] = input.defaultValue;
                    });

                    section.querySelectorAll(browseTermSelector).forEach(function(link) {
                        var taxonomy = link.getAttribute('data-cooked-filter-taxonomy');
                        var term     = link.getAttribute('data-cooked-filter-term');

                        if (!term) {
                            state.allLinks[taxonomy] = state.allLinks[taxonomy] || 'none' !== link.style.display;
                        } else if (link.hasAttribute('aria-current')) {
                            state.terms[taxonomy + '/' + term] = true;

                            if (cookedIsLockedFilter(link)) {
                                state.locked[taxonomy + '/' + term] = true;
                            }
                        }
                    });

                    var search   = section.querySelector('.cooked-browse-search');
                    var sort     = section.querySelector('.cooked-sortby-select');
                    var selected = sort ? sort.querySelector('option[selected]') || sort.options[0] : null;
                    var wrap     = section.querySelector('.cooked-field-wrap-select');
                    var clear    = section.querySelector('.cooked-filter-all');

                    if (search && state.search === null) {
                        state.search = search.defaultValue;
                    }

                    if (selected && state.sort === null) {
                        state.sort = selected.value;
                    }

                    // A form printed before the list does not know the selected filters yet.
                    if (wrap && (!state.wrap || wrap.classList.contains('cooked-taxonomy-selected'))) {
                        var title  = wrap.querySelector('.cooked-field-title');
                        var button = wrap.querySelector('.cooked-browse-select');

                        state.wrap = {
                            selected: wrap.classList.contains('cooked-taxonomy-selected'),
                            title: title ? title.textContent : '',
                            label: button ? button.getAttribute('aria-label') : ''
                        };
                    }

                    if (clear && !clear.classList.contains('cooked-filter-all-hidden')) {
                        state.filtered = true;
                    }
                });

                return state;
            }

            function cookedSyncBrowseControls(results, state, includeFocused) {
                cookedBrowseSections(document, results).forEach(function(section) {
                    section.querySelectorAll('input[name="cooked_category_filter[]"]').forEach(function(input) {
                        input.checked = Boolean(state.categories[input.value]);
                        cookedLockFilter(input, state.locked['cp_recipe_category/' + input.value]);
                    });

                    var form          = section.querySelector('form');
                    var hasCategories = section.querySelector('input[name="cooked_category_filter[]"]');

                    section.querySelectorAll(hiddenFilterSelector).forEach(function(input) {
                        input.value = state.hidden[input.name] || '';
                    });

                    Object.keys(state.hidden).forEach(function(taxonomy) {
                        // The checkboxes already hold the categories.
                        if (form && !('cp_recipe_category' === taxonomy && hasCategories)) {
                            cookedSetHiddenTerms(form, taxonomy, state.hidden[taxonomy]);
                        }
                    });

                    section.querySelectorAll(browseTermSelector).forEach(function(link) {
                        var taxonomy = link.getAttribute('data-cooked-filter-taxonomy');
                        var term     = link.getAttribute('data-cooked-filter-term');

                        if (term) {
                            cookedMarkBrowseTerm(link, Boolean(state.terms[taxonomy + '/' + term]));
                            cookedLockFilter(link, state.locked[taxonomy + '/' + term]);
                        } else {
                            link.style.display = state.allLinks[taxonomy] ? '' : 'none';
                        }
                    });

                    var search = section.querySelector('.cooked-browse-search');

                    // Never overwrite a search field the visitor is still typing in.
                    if (search && state.search !== null && (includeFocused || document.activeElement !== search)) {
                        search.value = state.search;
                    }

                    var sort = section.querySelector('.cooked-sortby-select');

                    if (sort && state.sort !== null) {
                        sort.value = state.sort;

                        if (sort.tomselect) {
                            sort.tomselect.setValue(state.sort, true);
                        }
                    }

                    var wrap   = section.querySelector('.cooked-field-wrap-select');
                    var title  = wrap ? wrap.querySelector('.cooked-field-title') : null;
                    var button = wrap ? wrap.querySelector('.cooked-browse-select') : null;

                    if (wrap && state.wrap) {
                        wrap.classList.toggle('cooked-taxonomy-selected', state.wrap.selected);

                        if (title && state.wrap.title) {
                            title.textContent = state.wrap.title;
                        }

                        if (button && state.wrap.label) {
                            button.setAttribute('aria-label', state.wrap.label);
                        }
                    }

                    var clear = section.querySelector('.cooked-filter-all');

                    if (clear) {
                        clear.classList.toggle('cooked-filter-all-hidden', !state.filtered);
                    }
                });
            }

            // Each list loads on its own, so a change in one list never cancels another's.
            function cookedBrowseLoad(results) {
                if (!results.cookedBrowseLoad) {
                    results.cookedBrowseLoad = { timer: null, request: null, requestId: 0, desiredUrl: null };
                }

                return results.cookedBrowseLoad;
            }

            function cookedSetBrowseLoading(results, isLoading) {
                results.classList.toggle('cooked-is-loading', isLoading);
                results.setAttribute('aria-busy', isLoading ? 'true' : 'false');
            }

            function cookedUpdateBrowseHistory(url, history) {
                // WordPress's Interactivity API reloads the page on Back when its own history state is missing.
                var historyState = Object.assign({}, window.history.state, { cookedBrowse: true });

                if (cookedNormalizeUrl(url) !== cookedNormalizeUrl(window.location.href)) {
                    if (history === 'push') {
                        window.history.pushState(historyState, '', url);
                    } else if (history === 'replace') {
                        window.history.replaceState(historyState, '', url);
                    }
                }

                browsePageUrl = cookedNormalizeUrl(window.location.href);
            }

            // Replaces a list with the matching one from a fetched page.
            function cookedSwapBrowseResults(results, html, target) {
                var doc   = new DOMParser().parseFromString(html, 'text/html');
                var lists = doc.querySelectorAll(browseResultsSelector);
                var index = Array.from(document.querySelectorAll(browseResultsSelector)).indexOf(results);
                var next  = lists[index] || lists[0];

                if (!next) {
                    throw new Error('No recipe results in response.');
                }

                var imported = document.importNode(next, true);

                imported.setAttribute('data-cooked-url', target);
                imported.classList.remove('cooked-is-loading');
                imported.setAttribute('aria-busy', 'false');

                imported.cookedBrowseState = cookedReadBrowseControls(doc, next);
                imported.cookedBrowseLoad  = cookedBrowseLoad(results);

                results.replaceWith(imported);

                return imported;
            }

            // Every browse change goes through here, so the newest one in a list always wins.
            // history: 'push', 'replace' or 'none'.
            function cookedRequestBrowse(form, url, history, delay) {
                var load = cookedBrowseLoad(cookedBrowseResults(form));

                window.clearTimeout(load.timer);
                load.desiredUrl = cookedNormalizeUrl(url);

                if (!delay) {
                    cookedLoadBrowse(form, url, history);
                    return;
                }

                load.timer = window.setTimeout(function() {
                    cookedLoadBrowse(form, url, history);
                }, delay);
            }

            function cookedLoadBrowse(form, url, history) {
                var results = cookedBrowseResults(form);

                if (!results || !window.fetch || !window.DOMParser || !window.URLSearchParams || !window.AbortController) {
                    window.location.href = url;
                    return;
                }

                var target = cookedNormalizeUrl(url);
                var load   = cookedBrowseLoad(results);

                cookedUpdateBrowseHistory(url, history);

                if (load.request) {
                    load.request.abort();
                }

                // These results are already shown, e.g. after going back before a newer filter had loaded.
                if (results.getAttribute('data-cooked-url') === target) {
                    load.request    = null;
                    load.desiredUrl = null;
                    ++load.requestId;
                    cookedSetBrowseLoading(results, false);
                    cookedSyncBrowseControls(results, results.cookedBrowseState, history === 'none');
                    cookedAnnounceResults(form, results);
                    return;
                }

                load.request = new AbortController();

                var requestId = ++load.requestId;
                var signal    = load.request.signal;

                // A newer change in this list makes a response or an error stale.
                var isStale = function() {
                    return requestId !== load.requestId || (load.desiredUrl && load.desiredUrl !== target);
                };

                cookedSetBrowseLoading(results, true);
                cookedBrowseStatus(form, cooked_functions_i18n_js_vars.i18n_browse_loading);

                fetch(url, {
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    signal: signal
                })
                    .then(function(response) {
                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        return response.text();
                    })
                    .then(function(html) {
                        if (isStale()) {
                            return;
                        }

                        var imported = cookedSwapBrowseResults(results, html, target);

                        cookedSyncBrowseControls(imported, imported.cookedBrowseState, history === 'none');
                        cookedAnnounceResults(form, imported);
                        load.request    = null;
                        load.desiredUrl = null;

                        // For scripts that set up the recipes or the pagination in a list.
                        document.dispatchEvent(new CustomEvent('cooked:resultsUpdated', { detail: { results: imported } }));
                    })
                    .catch(function(error) {
                        if (error && error.name === 'AbortError') {
                            return;
                        }

                        if (isStale()) {
                            return;
                        }

                        load.desiredUrl = null;
                        cookedSetBrowseLoading(results, false);
                        window.location.href = url;
                    });
            }

            $('body').on('click', '.cooked-browse-select', function(e) {
                e.preventDefault();

                var thisButton = $(this),
                    isOpen     = thisButton.attr('aria-expanded') === 'true';

                $('.cooked-browse-select').not(thisButton).removeClass('cooked-active').attr('aria-expanded', 'false');

                thisButton.toggleClass('cooked-active', !isOpen).attr('aria-expanded', isOpen ? 'false' : 'true');
            });

            $('body').on('click', function(e) {
                if (!$(e.target).closest('.cooked-field-wrap-select').length) {
                    $('.cooked-browse-select').removeClass('cooked-active').attr('aria-expanded', 'false');
                }
            });

            $('body').on('keydown', function(e) {
                if (e.key !== 'Escape') {
                    return;
                }

                var openButton = $('.cooked-browse-select[aria-expanded="true"]').first();

                if (openButton.length) {
                    openButton.removeClass('cooked-active').attr('aria-expanded', 'false').trigger('focus');
                }
            });

            // The submit event is dispatched directly in tests, so bind it directly instead of delegating.
            $('.cooked-recipe-search form').on('submit', function(e) {
                var form = this;

                if (!cookedBrowseResults(form)) {
                    return;
                }

                e.preventDefault();

                cookedRequestBrowse(form, cookedBrowseUrl(form), 'push');
            });

            $('body').on('input', '.cooked-recipe-search .cooked-browse-search', function(e) {
                var form = cookedBrowseForm(this);

                if (!form || !cookedBrowseResults(form)) {
                    return;
                }

                var originalEvent = e.originalEvent || e;

                // Wait until IME composition (e.g. Japanese) has finished.
                if (originalEvent.isComposing) {
                    return;
                }

                // Typing replaces the current history entry; Enter remains a deliberate navigation.
                cookedRequestBrowse(form, cookedBrowseUrl(form), 'replace', 300);
            });

            // Bound before the other filter handlers, so those never see the click.
            $('body').on('click', '.cooked-recipe-search input[name="cooked_category_filter[]"], .cooked-recipe-search ' + browseTermSelector, function(e) {
                if (cookedIsLockedFilter(this)) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            });

            $('body').on('change', '.cooked-recipe-search input[name="cooked_category_filter[]"]', function() {
                var form = cookedBrowseForm(this);

                if (!form || !cookedBrowseResults(form)) {
                    return;
                }

                cookedRequestBrowse(form, cookedBrowseUrl(form), 'push', 200);
            });

            $('body').on('change', '.cooked-recipe-search .cooked-sortby-select', function() {
                var form = cookedBrowseForm(this);

                if (!form || !cookedBrowseResults(form)) {
                    return;
                }

                cookedRequestBrowse(form, cookedBrowseUrl(form), 'push');
            });

            $('body').on('click', '.cooked-recipe-search .cooked-filter-all', function(e) {
                var form = cookedBrowseForm(this);

                if (!form || !cookedBrowseResults(form)) {
                    return;
                }

                e.preventDefault();
                $(form).find('input[name="cooked_category_filter[]"]').prop('checked', false);
                $(form).find('input[type="hidden"][name^="cp_recipe_"]').val('');

                cookedRequestBrowse(form, cookedBrowseUrl(form), 'push');
            });

            // Turns the site's default filters off, and keeps those of the other taxonomies as chosen filters.
            function cookedClearDefaultFilter(form, taxonomy) {
                var defaults = JSON.parse(cookedBrowseResults(form).getAttribute('data-cooked-default-filters') || '{}');

                cookedSetHiddenTerms(form, 'cooked_show_all', '1');

                Object.keys(defaults).forEach(function(name) {
                    if (name === taxonomy) {
                        return;
                    }

                    var checkbox = 'cp_recipe_category' === name ? Array.from(form.querySelectorAll('input[name="cooked_category_filter[]"]')).find(function(input) {
                        return input.value === defaults[name];
                    }) : null;

                    if (checkbox) {
                        checkbox.checked = true;
                    } else {
                        cookedSetHiddenTerms(form, name, defaults[name]);
                    }
                });
            }

            // A cuisine, cooking method, diet or tag filters the list together with the other filters.
            $('body').on('click', '.cooked-recipe-search ' + browseTermSelector, function(e) {
                var form = cookedBrowseForm(this);

                // Opening the term's own page in a new tab still works.
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || !form || !cookedBrowseResults(form)) {
                    return;
                }

                e.preventDefault();

                var taxonomy = this.getAttribute('data-cooked-filter-taxonomy');
                var term     = this.getAttribute('data-cooked-filter-term');

                if (!term && new URL(this.href).searchParams.has('cooked_show_all')) {
                    cookedClearDefaultFilter(form, taxonomy);
                }

                cookedSetHiddenTerms(form, taxonomy, term);

                cookedRequestBrowse(form, cookedBrowseUrl(form), 'push');
            });

            // A taxonomy without checkboxes keeps its terms in a hidden field, as a comma-separated list.
            function cookedHiddenTerms(input) {
                return input.value.split(',').map(function(value) {
                    return value.trim();
                }).filter(Boolean);
            }

            $('body').on('click', '[data-cooked-filter-chip]', function(e) {
                var field    = this.getAttribute('data-field') || this.getAttribute('data-taxonomy');
                var taxonomy = this.getAttribute('data-taxonomy') || field;
                var term     = this.getAttribute('data-term');
                var termId   = this.getAttribute('data-term-id');

                if (!field || !term) {
                    return;
                }

                var results = this.closest(browseResultsSelector);
                var inputs  = cookedBrowseSections(document, results).map(function(section) {
                    var checkbox = Array.from(section.querySelectorAll('form input[name="' + field + '[]"]')).find(function(candidate) {
                        return candidate.value === term;
                    });

                    return checkbox || Array.from(section.querySelectorAll('form input[type="hidden"][name="' + taxonomy + '"]')).find(function(candidate) {
                        return cookedHiddenTerms(candidate).some(function(value) {
                            return value === term || value === termId;
                        });
                    });
                }).filter(Boolean);
                var input   = inputs.find(function(candidate) {
                    return cookedBrowseSection(results) === candidate.closest('.cooked-recipe-search');
                }) || inputs[0];
                var form    = input ? cookedBrowseForm(input) : null;

                if (!form || cookedBrowseResults(form) !== results) {
                    return;
                }

                e.preventDefault();

                if ('hidden' === input.type) {
                    input.value = cookedHiddenTerms(input).filter(function(value) {
                        return value !== term && value !== termId;
                    }).join(',');
                } else {
                    input.checked = false;
                }

                cookedRequestBrowse(form, cookedBrowseUrl(form), 'push');
            });

            window.addEventListener('popstate', function() {
                var lists   = document.querySelectorAll(browseResultsSelector);
                var section = cookedBrowseSection(lists[0]) || document.querySelector('.cooked-recipe-search');
                var form    = section.querySelector('form');

                // A link to an anchor on the page also ends up here.
                if (!cookedBrowseResults(form) || cookedNormalizeUrl(window.location.href) === browsePageUrl) {
                    return;
                }

                // The URL does not say which list it belongs to.
                if (lists.length > 1) {
                    window.location.reload();
                    return;
                }

                cookedRequestBrowse(form, window.location.href, 'none');
            });

            // Remember what the server rendered, to return to it without fetching it again.
            browsePageUrl = cookedNormalizeUrl(window.location.href);
            $(browseResultsSelector).each(function() {
                this.setAttribute('data-cooked-url', browsePageUrl);
                this.cookedBrowseState = cookedReadBrowseControls(document, this);

                if (this.querySelector('template[data-cooked-search-state]')) {
                    cookedSyncBrowseControls(this, this.cookedBrowseState);
                }
            });

            // Desktop: Tom Select for the sort menu. Touch devices keep the native picker,
            // which suits them better (the same rule as the admin selects).
            if (window.TomSelect && !window.matchMedia('(pointer: coarse)').matches) {
                $('.cooked-recipe-search .cooked-sortby-select').each(function() {
                    var select = this;

                    if (select.tomselect) {
                        return;
                    }

                    var tomSelect = new window.TomSelect(select, {
                            allowEmptyOption: true,
                            maxOptions: null,
                            controlInput: null
                        }),
                        ariaLabel = select.getAttribute('aria-label');

                    if (ariaLabel) {
                        tomSelect.control.setAttribute('aria-label', ariaLabel);
                    }

                    if (select.parentNode) {
                        select.parentNode.classList.add('is-enhanced');
                    }
                });
            }
        }

        /****   6. Timers   ****/
        function init_cooked_timers(Cooked_Timers) {
            Cooked_Timers.attr('tabindex', '0');

            Cooked_Timers.on('click', function(e) {
                e.preventDefault();

                var thisTimer = $(this),
                    timerID = 'cookedTimer-' + thisTimer.data('timer-id'),
                    totalTimers = $('#cooked-timers-wrap').find('.cooked-timer-block').length,
                    visibleClass, newHeight;

                // This timer is already here, let's just flash it.
                if ($('div#' + timerID).length) {
                    var existingTimer = $('div#' + timerID);
                    existingTimer.addClass('cooked-timer-flash');
                    setTimeout(function() {
                        existingTimer.removeClass('cooked-timer-flash');
                    }, 300);

                    return;
                } else {
                    // Only 4 timers allowed at a time.
                    if (totalTimers == 4) {
                        var timersWrap = $('#cooked-timers-wrap');
                        timersWrap.addClass('cooked-timer-attention');
                        setTimeout(function() {
                            timersWrap.removeClass('cooked-timer-attention');
                        },400);
                        return;
                    }

                    // Okay we're good to go, let's add this timer!
                    totalTimers = totalTimers + 1;
                    newHeight = totalTimers * 7.5;
                    if (thisTimer.parents('.cooked-single-direction').length) {
                        var thisStep = thisTimer.parents('.cooked-single-direction').data('step');
                    } else {
                        var thisStep = cooked_functions_i18n_js_vars.i18n_timer;
                    }

                    var Timer = {
                        id: timerID,
                        seconds: thisTimer.data('seconds'),
                        step: thisStep,
                        desc: thisTimer.data('desc')
                    };

                    // Timers wrap already there?
                    if ($('#cooked-timers-wrap').length) {
                        if (totalTimers == 1) {
                            visibleClass = ' cooked-visible';
                        } else {
                            visibleClass = '';
                        }

                        if (totalTimers > multiplesTrigger) {
                            $('#cooked-timers-wrap').addClass('cooked-multiples');
                        } else {
                            $('#cooked-timers-wrap').removeClass('cooked-multiples');
                        }

                        $('#cooked-timers-wrap').addClass('cooked-visible');
                        let timerBlock = cookedTimerBlock(Timer, visibleClass);
                        $('#cooked-timers-wrap').append(timerBlock);

                        var thisTimerObj = $('#' + Timer.id).find('.cooked-timer-obj');

                        cookedTimer(thisTimerObj, false);

                        setTimeout(function() {
                            $('#cooked-timers-wrap').css({ 'height' : newHeight + 'em' });
                            $('.cooked-timer-block').addClass('cooked-visible');
                        }, 50);
                    } else {
                        let timerWrap = $('<div>', { id: 'cooked-timers-wrap' });
                        let timerBlock = cookedTimerBlock(Timer);
                        timerWrap.append(timerBlock);

                        $('body').append(timerWrap);
                        var thisTimerObj = $('#' + Timer.id).find('.cooked-timer-obj');
                        cookedTimer(thisTimerObj, false);

                        setTimeout(function() {
                            $('#cooked-timers-wrap').addClass('cooked-visible');
                        }, 50);
                    }
                }
            });

            // The timer link is an anchor without an href, so give it button-like keyboard support.
            Cooked_Timers.on('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
                    e.preventDefault();
                    $(this).trigger('click');
                }
            });
        }

        function cookedTimerBlock(Timer, visibleClass = 'cooked-visible') {
            // Create the second div with dynamic id and classes
            let timerBlock = $('<div>', {
                id: Timer.id,
                class: 'cooked-timer-block ' + visibleClass
            });

            // Create and append the step span
            $('<span>', {
                class: 'cooked-timer-step',
                text: Timer.step
            }).appendTo(timerBlock);

            // Create and append the description span
            $('<span>', {
                class: 'cooked-timer-desc',
                text: Timer.desc
            }).appendTo(timerBlock);

            // Create and append the timer object div
            $('<div>', {
                class: 'cooked-timer-obj',
                'data-seconds-left': Timer.seconds
            }).appendTo(timerBlock);

            // Create and append the close button
            $('<button>', {
                type: 'button',
                class: 'cooked-timer-close',
                'aria-label': cooked_functions_i18n_js_vars.i18n_timer_close
            }).append(
                $('<i>', { class: 'cooked-icon cooked-icon-close', 'aria-hidden': 'true' })
            ).appendTo(timerBlock);

            // Create and append the progress bar
            let progress = $('<div>', { class: 'cooked-progress' });
            $('<span>').appendTo(progress);
            progress.appendTo(timerBlock);

            return timerBlock;
        }

        function cookedTimerControls(timerObj) {
            var i18n = cooked_functions_i18n_js_vars;

            function control(className, label, icon) {
                var button = $('<button>', {
                    type: 'button',
                    class: 'cooked-timer-control ' + className,
                    'aria-label': label
                });

                $('<i>', {
                    class: 'cooked-icon cooked-icon-' + icon,
                    'aria-hidden': 'true'
                }).appendTo(button);

                return button;
            }

            timerObj.prepend(
                control('cooked-timer-reset', i18n.i18n_timer_reset, 'reverse'),
                control('cooked-timer-pause', i18n.i18n_timer_pause, 'pause'),
                control('cooked-timer-play', i18n.i18n_timer_play, 'play')
            );
        }

        function cookedTimer(timerObj, startPaused) {
            var timer_sound = cooked_functions_js_vars.timer_sound;
            var audio = new Audio(timer_sound);

            var thisTimerID = timerObj.parents('.cooked-timer-block').attr('id'),
                secondsLeft = timerObj.data('seconds-left'),
                parentBlock = timerObj.parents('.cooked-timer-block');

            timerObj.startTimer({
                classNames: {
                    hours: 'cooked-timer-hours',
                    minutes: 'cooked-timer-minutes',
                    seconds: 'cooked-timer-seconds',
                    clearDiv: 'cooked-timer-clearDiv',
                    timeout: 'cooked-timer-timeout'
                },
                onComplete: function() {
                    audio.play();
                    parentBlock.addClass('cooked-complete');
                    parentBlock.find('.cooked-timer-hours').text('00:');
                    parentBlock.find('.cooked-timer-minutes').text('00:');
                    parentBlock.find('.cooked-timer-seconds').text('00');
                    parentBlock.find('.cooked-progress > span').css({ 'width' : '100%' });
                }
            });

            cookedTimerControls(timerObj);

            if (startPaused){
                timerObj.trigger('pause');
                parentBlock.addClass('cooked-paused');
            }

            cookedTimer_progress_bar( parentBlock, 10, 10 );

            timerObj.on( 'update', function( e,timeLeft ){
                cookedTimer_progress_bar( parentBlock,timeLeft,secondsLeft );
            });

            timerObj.on( 'click', '.cooked-timer-pause', function(e) {
                e.preventDefault();
                parentBlock.addClass('cooked-paused');
                timerObj.trigger('pause');
            });

            timerObj.on( 'click', '.cooked-timer-play', function(e) {
                e.preventDefault();
                parentBlock.removeClass('cooked-paused cooked-complete');
                // Resuming a running timer would start a second interval.
                timerObj.trigger('pause');
                timerObj.trigger('resume');
            });

            timerObj.on( 'click', '.cooked-timer-reset', function(e) {
                e.preventDefault();
                parentBlock.removeClass('cooked-paused cooked-complete');
                timerObj.trigger('pause');
                timerObj.remove();
                $( '#' + thisTimerID ).append('<div class="cooked-timer-obj" data-seconds-left="' + secondsLeft + '"></div>');
                var newTimer = $( '#' + thisTimerID ).find( '.cooked-timer-obj' );
                cookedTimer( newTimer, true );
            });

            // Rebind, since a reset calls this function again on the same block.
            parentBlock.off( 'click.cookedTimerClose', '.cooked-timer-close' ).on( 'click.cookedTimerClose', '.cooked-timer-close', function(e) {
                e.preventDefault();
                parentBlock.find('.cooked-timer-obj').trigger('pause');

                if ( $('#cooked-timers-wrap').find('.cooked-timer-block').length == 1 ){
                    $('#cooked-timers-wrap').removeClass('cooked-visible');
                } else {
                    var totalTimers = $('#cooked-timers-wrap').find('.cooked-timer-block').length - 1;
                    var newHeight = totalTimers * 7.5;
                    $('#cooked-timers-wrap').css({ 'height' : newHeight + 'em' });
                    parentBlock.removeClass('cooked-visible');
                    if ( totalTimers == multiplesTrigger ){
                        $('#cooked-timers-wrap').removeClass('cooked-multiples');
                    }
                }

                setTimeout(function(){
                    parentBlock.remove();
                },200);
            });

        }

        function cookedTimer_progress_bar( container,remaining_time,total_time ){
            var progressPercent = 100 - ( ( remaining_time / total_time ) * 100 );
            container.find('.cooked-progress > span').css({ 'width' : progressPercent + '%' });
            if ( progressPercent >= 100 ){
                container.addClass('cooked-complete');
            }
        }

        if ($_Cooked_Timers.length){
            // How many timers to show before it moves to the right side of the screen?
            var multiplesTrigger = 1;
            init_cooked_timers($_Cooked_Timers);
        }

        /****   7. Full-Screen Mode   ****/

        if ($_Cooked_FSM_Button.length) {
            var noSleep = new NoSleep();

            // The button is a span, so Enter and Space open it as a click does.
            $_Cooked_FSM_Button.attr('tabindex', '0').on('keydown', function(e) {
                if ('Enter' === e.key || ' ' === e.key) {
                    e.preventDefault();
                    $(this).trigger('click');
                }
            });

            $_Cooked_FSM_Button.on('click', function(e) {
                e.preventDefault();

                var FSM_Button = this;
                var FSM_Template = document.getElementById('cooked-fsm-template-' + $(this).data('recipe-id'));

                // On small screens, a second tap can hit the button while Cook Mode slides in.
                if (!FSM_Template || $('body').hasClass('cooked-fsm-active')) {
                    return;
                }

                $('body').addClass('cooked-noscroll cooked-fsm-active');

                var New_FSM_Container = $(FSM_Template.content.firstElementChild).clone().appendTo('body');

                setTimeout(function() {
                    New_FSM_Container.addClass('cooked-visible').attr('tabindex', '-1');
                    New_FSM_Container[0].focus({ preventScroll: true });
                }, 10);

                setTimeout(function() {
                    New_FSM_Container.addClass('cooked-active');
                }, 50);

                var Cooked_Timers = New_FSM_Container.find('.cooked-timer > a');
                var Cooked_Ingredient_Boxes = New_FSM_Container.find('.cooked-ingredient-checkbox');
                init_cooked_timers(Cooked_Timers);
                init_cooked_ingredients(Cooked_Ingredient_Boxes);
                // wp_kses_post() strips aria-checked from this copy, and tabindex before WordPress 7.1.
                New_FSM_Container.find('.cooked-directions-checkable .cooked-direction-number').attr({ tabindex: '0', 'aria-checked': 'false' });
                apply_cooked_progress($(this).data('recipe-id'));

                // Enable wake lock aka "Hands Free Cooking Mode" (Keeps the screen from going dark).
                noSleep.enable();

                New_FSM_Container.on('click', '.cooked-close-fsm', function(e) {
                    e.preventDefault();
                    New_FSM_Container.removeClass('cooked-active');
                    $('body').removeClass('cooked-noscroll cooked-fsm-active');
                    FSM_Button.focus({ preventScroll: true });
                    $(document).off('keydown.cookedFSM');

                    // Disable wake lock aka "Hands Free Cooking Mode".
                    noSleep.disable();

                    setTimeout(function() {
                        New_FSM_Container.remove();
                    }, 350);
                });

                // On the document, as a timer block outside Cook Mode can have the focus.
                $(document).on('keydown.cookedFSM', function(e) {
                    if ('Escape' === e.key) {
                        New_FSM_Container.find('.cooked-close-fsm').trigger('click');
                    }
                });
            });

            $('body').on('click', '.cooked-fsm-mobile-nav > a', function(e) {
                e.preventDefault();

                var thisButton = $(this),
                    nav_id = thisButton.data('nav-id'),
                    FSM_Container = thisButton.parents('.cooked-fsm');

                FSM_Container.find('.cooked-fsm-mobile-nav > a').removeClass('cooked-active');
                FSM_Container.find('.cooked-fsm-content').removeClass('cooked-active');

                thisButton.addClass('cooked-active');

                if (nav_id == 'ingredients') {
                    FSM_Container.find('.cooked-fsm-content.cooked-fsm-ingredients').addClass('cooked-active');
                } else {
                    FSM_Container.find('.cooked-fsm-content.cooked-fsm-directions-wrap').addClass('cooked-active');
                    FSM_Container.find('.cooked-fsm-content.cooked-fsm-directions').addClass('cooked-active');
                    FSM_Container.find('.cooked-fsm-content.cooked-fsm-notes').addClass('cooked-active');
                }
            });
        }

        /****   8. Jump to Recipe   ****/

        $(document).on('click', '.cooked-jump-to-recipe > a', function(e) {
            var recipe = document.getElementById(this.hash.slice(1));

            if (!recipe || e.ctrlKey || e.metaKey || e.shiftKey) {
                return;
            }

            // The browser scrolls; without the focus, Tab would continue at the top of the post.
            $(recipe).attr('tabindex', '-1').one('blur', function() {
                $(this).removeAttr('tabindex');
            });
            recipe.focus({ preventScroll: true });
        });
	});

})( jQuery );
