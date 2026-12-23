/**
 * Recipe editor: keeps the Recipe Checklist box (src/Recipe/Checklist.php) and the dots on the
 * editor's tabs up to date while the recipe is edited, before it is saved.
 */
jQuery(function($) {
    var $list = $('#cooked_recipe_checklist .cooked-checklist');

    if (!$list.length) {
        return;
    }

    var $settings = $('#cooked_recipe_settings'),
        $complete = $('.cooked-checklist-complete'),
        states = cooked_admin_functions_js_vars.checklist_states,
        timeout = 0;

    function hasTime(id) {
        return parseFloat($('#' + id).val()) > 0;
    }

    // The visual editor of a step, or null while its textarea holds the text.
    function stepEditor(textarea) {
        var editor = window.tinymce && textarea.id ? window.tinymce.get(textarea.id) : null;
        return editor && editor.initialized && !editor.isHidden() ? editor : null;
    }

    function stepText(textarea) {
        var editor = stepEditor(textarea),
            html = editor ? editor.getContent() : textarea.value;
        return html.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim();
    }

    function stepTextareas() {
        return $('#cooked-directions-builder .cooked-direction-content textarea').get();
    }

    // Whether each item is there. Items that were added in PHP are not in this list and keep their state.
    var checks = {
        image: function() {
            return parseInt($('#_thumbnail_id').val(), 10) > 0;
        },
        prep_time: function() {
            return hasTime('cooked-prep-time');
        },
        cook_time: function() {
            return hasTime('cooked-cook-time');
        },
        ingredients: function() {
            return $('#cooked-ingredients-builder [data-ingredient-part="name"]').get().some(function(input) {
                return input.value.trim() !== '';
            });
        },
        directions: function() {
            return stepTextareas().some(function(textarea) {
                return stepText(textarea) !== '';
            });
        },
        calories: function() {
            return ($('#calories').val() || '').trim() !== '';
        }
    };

    // One of the two times is enough (see Checklist::items()).
    var otherTime = { prep_time: 'cook_time', cook_time: 'prep_time' };

    function update() {
        var missingTabs = {},
            complete = true;

        $list.children().each(function() {
            var $item = $(this),
                key = $item.data('key'),
                state;

            if (checks.hasOwnProperty(key)) {
                state = checks[key]() ? 'done' : (otherTime[key] && checks[otherTime[key]]() ? 'optional' : 'missing');
                $item.removeClass('is-done is-missing is-optional').addClass('is-' + state)
                    .find('.cooked-checklist-state').text(states[state]);
            }

            if ($item.hasClass('is-missing')) {
                complete = false;
                missingTabs[$item.data('tab')] = true;
            }
        });

        $complete.prop('hidden', !complete);

        $('#cooked-recipe-tabs > li').each(function() {
            var missing = missingTabs.hasOwnProperty(this.id.replace('cooked-recipe-tab-', '')),
                $dot = $(this).children('.cooked-tab-dot');
            if (missing && !$dot.length) {
                $(this).append($('<span class="cooked-tab-dot"></span>').append($('<span class="screen-reader-text"></span>').text(cooked_admin_functions_js_vars.i18n_needs_attention)));
            } else if (!missing) {
                $dot.remove();
            }
        });
    }

    function scheduleUpdate() {
        window.clearTimeout(timeout);
        timeout = window.setTimeout(update, 150);
    }

    function openBox($box) {
        if ($box.hasClass('closed')) {
            $box.find('.handlediv').first().trigger('click');
        }
    }

    $list.on('click', 'button', function() {
        var $item = $(this).parent(),
            key = $item.data('key'),
            tab = $item.data('tab'),
            field = $item.data('field') ? document.getElementById($item.data('field')) : null,
            editor = null;

        if (tab) {
            openBox($settings);
            $('#cooked-recipe-tab-' + tab).trigger('click');
        }

        if (key === 'image') {
            openBox($('#postimagediv'));
            field = field || document.getElementById('remove-post-thumbnail');
        } else if (key === 'ingredients') {
            field = $('#cooked-ingredients-builder [data-ingredient-part="name"]')[0] || $('#cooked-recipe-tab-content-ingredients .cooked-add-ingredient-button')[0];
        } else if (key === 'directions') {
            field = stepTextareas()[0] || $('#cooked-recipe-tab-content-directions .cooked-add-direction-button')[0];
            editor = stepEditor(field);
        }

        if (!field) {
            return;
        }

        (editor ? editor.getContainer() : field).scrollIntoView({ block: 'center' });
        if (editor) {
            editor.focus();
        } else {
            field.focus({ preventScroll: true });
        }
    });

    // Through jQuery, because other scripts announce their changes with .trigger('change'). A click
    // covers the button that clears the nutrition values.
    $settings.on('input change click', scheduleUpdate);

    // Rows are added and removed, and WordPress replaces the featured image box when the image changes.
    var observer = new MutationObserver(scheduleUpdate);
    $('#cooked-ingredients-builder, #cooked-directions-builder').each(function() {
        observer.observe(this, { childList: true });
    });
    $('#postimagediv').each(function() {
        observer.observe(this, { childList: true, subtree: true });
    });

    function watchEditor(editor) {
        if (document.getElementById(editor.id) && $(document.getElementById(editor.id)).closest('#cooked-directions-builder').length) {
            editor.on('init input keyup change undo redo SetContent', scheduleUpdate);
        }
    }

    if (window.tinymce) {
        window.tinymce.editors.forEach(watchEditor);
        window.tinymce.on('AddEditor', function(e) {
            watchEditor(e.editor);
        });
    }

    update();
});
