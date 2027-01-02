/**
 * Recipes > Templates: the dialog that previews a template on a recipe and switches recipes to it
 * (templates/admin/parts/template-switch-dialog.php).
 */
document.addEventListener('DOMContentLoaded', function() {
    var dialog = document.getElementById('cooked-template-switch');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    // The width the recipe page is shown in, scaled down to fit; phones show their own width.
    var PAGE_WIDTH = 1280,
        form = dialog.querySelector('form'),
        submit = form.querySelector('[type="submit"]'),
        all = form.querySelector('.cooked-template-switch-all input'),
        compare = dialog.querySelector('.cooked-compare'),
        recipe = dialog.querySelector('#cooked-template-switch-recipe'),
        frames = Array.prototype.slice.call(dialog.querySelectorAll('iframe')),
        current = {},
        opener = null,
        scroller,
        space,
        range,
        scale = 1;

    function each(selector, callback) {
        Array.prototype.forEach.call(dialog.querySelectorAll(selector), callback);
    }

    function updateSubmit() {
        var recipes = 0,
            groups = 0,
            checked = 0;
        each('[data-recipes]:not([hidden])', function(group) {
            var isChecked = group.querySelector('input').checked;
            recipes += isChecked ? Number(group.dataset.recipes) : 0;
            checked += isChecked ? 1 : 0;
            groups++;
        });
        all.closest('label').hidden = groups < 2;
        all.checked = checked === groups;
        all.indeterminate = checked > 0 && checked < groups;
        submit.textContent = recipes ? submit.dataset.text.replace('%s', recipes.toLocaleString(document.documentElement.lang || undefined)) : submit.dataset.textNone;
        submit.disabled = !recipes && current.isSite;
    }

    // The page in a frame, or null when it is empty or blocked by the browser.
    function pageOf(frame) {
        try {
            return frame.contentDocument && frame.contentDocument.body && frame.contentWindow.location.href !== 'about:blank' ? frame.contentDocument.documentElement : null;
        } catch (e) {
            return null;
        }
    }

    function scrollFrames() {
        frames.forEach(function(frame) {
            if (pageOf(frame)) {
                frame.contentWindow.scrollTo({ top: scroller.scrollTop / scale, behavior: 'instant' });
            }
        });
    }

    // Both pages keep the size of a window. The box is as tall as the longer one, and scrolls them.
    function fitFrames() {
        var width = scroller.clientWidth,
            height = scroller.clientHeight,
            pageWidth = width < 600 ? width : PAGE_WIDTH,
            pageHeight = 0;
        if (!width) {
            return;
        }
        scale = width / pageWidth;
        frames.forEach(function(frame) {
            var page = pageOf(frame),
                isShown = compare.dataset.view === 'compare' || (compare.dataset.view === 'today') === frame.classList.contains('cooked-compare-classic');
            frame.style.width = pageWidth + 'px';
            frame.style.height = height / scale + 'px';
            frame.style.transform = 'scale(' + scale + ')';
            if (page && isShown) {
                pageHeight = Math.max(pageHeight, page.scrollHeight);
            }
        });
        space.style.height = Math.max(0, pageHeight * scale - height) + 'px';
        scrollFrames();
    }

    function previewUrl(template) {
        var url = new window.URL(recipe.value, window.location.href);
        url.searchParams.set('cooked_template_preview', template);
        return url.href;
    }

    function loadFrames() {
        dialog.querySelector('.cooked-template-switch-error').hidden = true;
        dialog.querySelector('.cooked-template-switch-open').href = previewUrl(current.template);
        scroller.scrollTop = 0;
        frames.forEach(function(frame) {
            frame.src = previewUrl(frame.classList.contains('cooked-compare-classic') ? '' : current.template);
        });
    }

    function show(view) {
        compare.dataset.view = view;
        each('.cooked-template-switch-views button', function(button) {
            button.setAttribute('aria-pressed', button.dataset.view === view ? 'true' : 'false');
        });
        moveDivider();
        fitFrames();
    }

    function moveDivider() {
        var positions = { today: 100, template: 0 },
            view = compare.dataset.view;
        compare.style.setProperty('--cooked-compare-pos', (view in positions ? positions[view] : range.value) + '%');
        range.setAttribute('aria-valuetext', range.value + '%');
    }

    function open(button) {
        opener = button;
        current = {
            template: button.dataset.template,
            name: button.dataset.name,
            isSite: button.dataset.template === dialog.dataset.siteTemplate
        };

        // A function, because "$&" in a name would be replaced.
        var name = function() {
                return current.name;
            },
            title = dialog.querySelector('h2'),
            newRecipes = dialog.querySelector('.cooked-template-switch-new');
        title.textContent = title.dataset.text.replace('%s', name);
        newRecipes.textContent = (current.isSite ? newRecipes.dataset.textSite : newRecipes.dataset.text).replace('%s', name);
        each('.cooked-template-switch-name', function(label) {
            label.textContent = current.name;
        });

        form.querySelector('[name="template"]').value = current.template;
        each('[data-recipes]', function(group) {
            var input = group.querySelector('input');
            group.hidden = input.value === current.template;
            input.checked = !group.hidden && input.value === dialog.dataset.siteTemplate;
        });
        updateSubmit();

        dialog.showModal();
        if (compare) {
            range.value = 50;
            show('compare');
            loadFrames();
        }
    }

    Array.prototype.forEach.call(document.querySelectorAll('.cooked-template-preview'), function(button) {
        button.addEventListener('click', function() {
            open(button);
        });
    });
    form.addEventListener('change', function(e) {
        if (e.target === all) {
            each('[data-recipes]:not([hidden]) input', function(input) {
                input.checked = all.checked;
            });
        }
        updateSubmit();
    });
    form.addEventListener('submit', function() {
        submit.disabled = true;
    });

    each('.cooked-dialog-close, .cooked-template-switch-cancel', function(button) {
        button.addEventListener('click', function() {
            dialog.close();
        });
    });
    dialog.addEventListener('click', function(e) {
        if (e.target === dialog) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', function() {
        // Stops videos on the recipe pages.
        frames.forEach(function(frame) {
            frame.src = 'about:blank';
        });
        opener.focus();
    });

    if (!compare) {
        return;
    }

    scroller = compare.querySelector('.cooked-template-switch-scroll');
    space = compare.querySelector('.cooked-template-switch-space');
    range = compare.querySelector('.cooked-compare-range');

    recipe.addEventListener('change', loadFrames);
    range.addEventListener('input', moveDivider);
    scroller.addEventListener('scroll', scrollFrames);
    each('.cooked-template-switch-views button', function(button) {
        button.addEventListener('click', function() {
            show(button.dataset.view);
        });
    });

    var resizeObserver = new window.ResizeObserver(fitFrames);
    resizeObserver.observe(scroller);
    frames.forEach(function(frame) {
        frame.addEventListener('load', function() {
            var page = pageOf(frame);
            if (page) {
                page.style.scrollbarWidth = 'none';
                // Images can still make the page longer.
                resizeObserver.observe(page);
                fitFrames();
            } else if (dialog.open && frame.src !== 'about:blank') {
                dialog.querySelector('.cooked-template-switch-error').hidden = false;
            }
        });
    });
});
