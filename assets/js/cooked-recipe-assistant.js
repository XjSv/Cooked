/**
 * Recipe editor: keeps the Recipe Checklist box (src/Recipe/Checklist.php) and the dots on the
 * editor's tabs up to date while the recipe is edited, before it is saved. Also offers to turn
 * the times in the steps into timers.
 */
jQuery(function($) {
    var $settings = $('#cooked_recipe_settings');

    if (!$settings.length) {
        return;
    }

    var $list = $('#cooked_recipe_checklist .cooked-checklist'),
        $complete = $('.cooked-checklist-complete'),
        states = cooked_admin_functions_js_vars.checklist_states,
        timeout = 0;

    function hasTime(id) {
        return parseFloat($('#' + id).val()) > 0;
    }

    function hasValue(id) {
        var field = document.getElementById(id);
        return !!field && (/^(checkbox|radio)$/.test(field.type) ? field.checked : field.value.trim() !== '');
    }

    // The visual editor of a step, or null while its textarea holds the text.
    function stepEditor(textarea) {
        var editor = window.tinymce && textarea.id ? window.tinymce.get(textarea.id) : null;
        return editor && editor.initialized && !editor.isHidden() ? editor : null;
    }

    function stepHtml(textarea) {
        var editor = stepEditor(textarea);
        return editor ? editor.getContent() : textarea.value;
    }

    // Whether a step has text besides its tags.
    function hasText(textarea) {
        return stepHtml(textarea).split(/<[^>]*>|&nbsp;/).some(function(text) {
            return text.trim() !== '';
        });
    }

    function stepTextareas() {
        return $('#cooked-directions-builder .cooked-direction-content textarea').get();
    }

    // Whether each item is there. An item added in PHP is not in this list: it follows its field when it is "live".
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
            return stepTextareas().some(hasText);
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
                emptyState = $item.data('live'),
                state;

            if (checks.hasOwnProperty(key)) {
                state = checks[key]() ? 'done' : (otherTime[key] && checks[otherTime[key]]() ? 'optional' : 'missing');
            } else if (emptyState) {
                state = hasValue($item.data('field')) ? 'done' : emptyState;
            }

            if (state) {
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

    // Finds the times in a step's HTML: "30 minutes", "1½ hours", "1 hour 15 minutes", "25 to 30 minutes".
    var findTimes = (function() {
        var words = cooked_admin_functions_js_vars.timer_words,
            unitSeconds = [3600, 60, 1],
            space = '(?:[^\\S\\r\\n]|&nbsp;)',
            and = '(?:' + wordList(words.and, 'and') + '|&(?:amp;)?)',
            vulgar = '[\\u00bc-\\u00be\\u2150-\\u215e]',
            slashed = '\\d{1,4}[/\\u2044]\\d{1,4}',
            number = '(?:' + [
                '\\d{1,4}(?:' + space + '{1,3}(?:' + and + space + '{1,3})?|-)' + slashed,
                '\\d{1,4}' + space + '{0,3}(?:' + and + space + '{1,3})?' + vulgar,
                slashed,
                vulgar,
                '\\d{1,4}(?:[.,]\\d{1,2})?'
            ].join('|') + ')',
            units = [
                wordList(words.hours, 'hours, hour, hrs, hr, h'),
                wordList(words.minutes, 'minutes, minute, mins, min'),
                wordList(words.seconds, 'seconds, second, secs, sec')
            ],
            parts = units.map(function(unit) {
                return number + '(?:' + space + '|-){0,2}(?:' + unit + ')(?![\\p{L}\\p{N}])';
            }),
            joint = space + '{0,3}(?:(?:,|' + and + ')' + space + '{0,3})?',
            duration = '(?:' + parts[0] + '(?:' + joint + parts[1] + ')?(?:' + joint + parts[2] + ')?|' + parts[1] + '(?:' + joint + parts[2] + ')?|' + parts[2] + ')',
            dash = space + '{0,3}(?:[-\\u2013\\u2014]|&ndash;|&#8211;)' + space + '{0,3}',
            to = '-?' + space + '{1,3}(?:' + wordList(words.range, 'to, or') + ')' + space + '{1,3}',
            between = '-?' + space + '{1,3}' + and + space + '{1,3}',
            time = new RegExp('(?:(' + number + ')(' + dash + '|' + to + '|' + between + '))??(' + duration + ')(?:(' + dash + '|' + to + ')(' + duration + '))?', 'giu'),
            part = new RegExp('(' + number + ')((?:' + space + '|-){0,2}(?:(' + units[0] + ')|(' + units[1] + ')|(?:' + units[2] + '))(?![\\p{L}\\p{N}]))', 'giu'),
            vulgars = new RegExp(vulgar, 'g'),
            // Not searched: timers and links with their content, other shortcodes and tags.
            skipped = /\[(cooked-timer|timer)(?![\w-])[^\]]*\][\s\S]*?\[\/\1\]|<a\b[^>]*>[\s\S]*?<\/a>|\[\/?[a-z_][^\[\]]*\]|<[a-z\/!][^>]*>/gi;

        // A translated, comma-separated list and the English words, longest first, for a pattern.
        function wordList(translated, english) {
            return (translated + ',' + english).split(',').map(function(word) {
                return word.trim().replace(/[\\^$.*+?()[\]{}|\/]/g, '\\$&');
            }).filter(Boolean).sort(function(a, b) {
                return b.length - a.length;
            }).join('|');
        }

        function toNumber(text) {
            var plain = text.replace(vulgars, function(character) {
                    return ' ' + character.normalize('NFKD');
                }).replace('\u2044', '/'),
                fraction = plain.match(/(\d+)\/(\d+)$/),
                whole = fraction ? plain.slice(0, fraction.index) : plain;
            return (parseFloat(whole.replace(',', '.')) || 0) + (fraction ? fraction[1] / fraction[2] : 0);
        }

        // The length of "1 hour 15 minutes" in seconds, and the first unit's length and text.
        function measure(text) {
            var result = { seconds: 0 };
            text.replace(part, function(match, amount, unit, hours, minutes) {
                var seconds = unitSeconds[hours ? 0 : (minutes ? 1 : 2)];
                result.seconds += toNumber(amount) * seconds;
                if (!result.unit) {
                    result.unit = seconds;
                    result.unitText = unit;
                }
            });
            return result;
        }

        return function(html) {
            var text = html.replace(skipped, function(match) {
                    return new Array(match.length + 1).join('\n');
                }),
                times = [],
                match, start, end, length, low, high, label;

            time.lastIndex = 0;
            while ((match = time.exec(text))) {
                // The rest of a longer number or word, e.g. "000 hours" in "1,000 hours".
                if (/[\p{L}\p{N}]$|\d[.,/]$/u.test(text.slice(Math.max(0, match.index - 2), match.index))) {
                    time.lastIndex = match.index + 1;
                    continue;
                }

                start = match.index;
                end = start + match[0].length;
                length = measure(match[3]);
                label = match[3];

                if (match[5]) {
                    high = measure(match[5]);
                    if (high.seconds <= length.seconds) {
                        end -= match[4].length + match[5].length;
                    }
                }

                // A range uses its lower number, so the cook checks early.
                if (match[1]) {
                    low = toNumber(match[1]) * length.unit;
                    if (low < length.seconds) {
                        length.seconds = low;
                        label = match[1] + length.unitText;
                    } else {
                        start += match[1].length + match[2].length;
                    }
                }

                time.lastIndex = end;
                length = Math.round(length.seconds);
                if (length > 0 && isFinite(length)) {
                    times.push({ start: start, end: end, seconds: length, label: label.replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&') });
                }
            }

            return times;
        };
    })();

    function timerShortcode(seconds, text) {
        var values = { hours: Math.floor(seconds / 3600), minutes: Math.floor(seconds % 3600 / 60), seconds: seconds % 60 },
            attributes = Object.keys(values).filter(function(unit) {
                return values[unit];
            }).map(function(unit) {
                return ' ' + unit + '="' + values[unit] + '"';
            });
        return '[cooked-timer' + attributes.join('') + ']' + text + '[/cooked-timer]';
    }

    function updateTimerSuggestions() {
        stepTextareas().forEach(function(textarea) {
            var $content = $(textarea).closest('.cooked-direction-content'),
                $suggestions = $content.children('.cooked-timer-suggestions'),
                labels = findTimes(stepHtml(textarea)).map(function(time) {
                    return time.label;
                }),
                key = labels.join('\n');

            if (key === ($suggestions.data('labels') || '')) {
                return;
            }
            if (!$suggestions.length) {
                $suggestions = $('<div class="cooked-timer-suggestions"></div>').appendTo($content);
            }

            $suggestions.data('labels', key).empty().append(labels.map(function(label) {
                return $('<button type="button" class="button button-small"><i class="cooked-icon cooked-icon-clock" aria-hidden="true"></i></button>')
                    .append($('<span></span>').text(cooked_admin_functions_js_vars.i18n_add_timer.replace('%s', function() {
                        return label;
                    })));
            }));
        });
    }

    $settings.on('click', '.cooked-timer-suggestions button', function() {
        var $suggestions = $(this).parent(),
            index = $(this).index(),
            textarea = $suggestions.parent().find('textarea')[0],
            editor = stepEditor(textarea),
            html = stepHtml(textarea),
            time = findTimes(html)[index];

        // The text can have changed since the buttons were made.
        if (time && time.label === $suggestions.data('labels').split('\n')[index]) {
            html = html.slice(0, time.start) + timerShortcode(time.seconds, html.slice(time.start, time.end)) + html.slice(time.end);
            if (editor) {
                editor.undoManager.transact(function() {
                    editor.setContent(html);
                });
            } else {
                textarea.value = html;
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        updateTimerSuggestions();

        // The clicked button is gone: continue with the next one, or at the end of the step's text.
        var next = $suggestions.children().get(index);
        if (next) {
            next.focus();
        } else if (editor) {
            editor.focus();
            editor.selection.select(editor.getBody(), true);
            editor.selection.collapse(false);
        } else {
            textarea.focus();
        }
    });

    function updateAll() {
        update();
        updateTimerSuggestions();
    }

    function scheduleUpdate() {
        window.clearTimeout(timeout);
        timeout = window.setTimeout(updateAll, 150);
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
    // covers the button that clears the nutrition values. An added item's field can be in any box.
    $settings.closest('form').on('input change click', scheduleUpdate);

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

    updateAll();
});
