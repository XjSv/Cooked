/**
 * The editor for a layout (src/Admin/LayoutEditor.php), in the recipe editor and on
 * Recipes > Templates. A list of blocks and the WordPress editor change the same text field; the
 * text is only written when a block changes, so opening and saving a layout keeps it as it is.
 */
(function($) {
    var vars = window.cooked_admin_functions_js_vars,
        editors = {},
        TAGS = /<!--[\s\S]*?-->|<(\/?)([a-z][a-z0-9]*)\b(?:"[^"]*"|'[^']*'|[^'">])*>/gi,
        BLOCK_ELEMENTS = /^(?:address|article|aside|blockquote|details|div|dl|fieldset|figure|footer|form|h[1-6]|header|hr|main|nav|ol|p|pre|script|section|style|table|ul)$/,
        PARAGRAPH = /^(<p(?:\s(?:"[^"]*"|'[^']*'|[^'">])*)?>)([\s\S]*)(<\/p>)$/i,
        SHORTCODES = /\[([\w-]+)(?=[\s\]\/])[^\]]*\]/g,
        // A shortcode with content between two tags, and the paragraph around it.
        ENCLOSING = /(<p(?:\s(?:"[^"]*"|'[^']*'|[^'">])*)?>\s*)?(\[([\w-]+)(?=[\s\]])[^\]]*\])([\s\S]*?\[\/\3\])(\s*<\/p>)?/gi,
        // The same three ways to write an attribute as in WordPress, then anything else.
        ATTRIBUTES = /([\w-]+)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s'"\]]+))(?=\s|$)|"[^"]*"|'[^']*'|\S+/g;

    function format(text) {
        var values = Array.prototype.slice.call(arguments, 1);
        return text.replace(/%(?:(\d)\$)?[sd]/g, function(match, number) {
            return values[number ? number - 1 : 0];
        });
    }

    /** Splits a shortcode into "[name", its attributes and "]" or "/]". */
    function shortcodeParts(code) {
        return code.match(/^(\[[\w-]+)([\s\S]*?)(\s*\/?\])$/);
    }

    /** Reads HTML entities. A textarea never builds elements from what is in the text. */
    function decode(value) {
        var textarea = document.createElement('textarea');
        textarea.innerHTML = value;
        return textarea.value;
    }

    function encode(value) {
        return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/\[/g, '&#91;').replace(/\]/g, '&#93;');
    }

    /** The value of a shortcode's attribute, or null without the attribute. */
    function getAttribute(code, name) {
        var value = null;
        shortcodeParts(code)[2].replace(ATTRIBUTES, function(match, key, inDouble, inSingle, plain) {
            if (key && key.toLowerCase() === name) {
                value = decode([inDouble, inSingle, plain].filter(function(text) {
                    return undefined !== text;
                })[0]);
            }
        });
        return value;
    }

    /** Changes one attribute of a shortcode and keeps the rest of it; null removes the attribute. */
    function setAttribute(code, name, value) {
        var parts = shortcodeParts(code),
            attribute = null === value ? '' : name + '="' + encode(value) + '"',
            found = false,
            attributes = parts[2].replace(ATTRIBUTES, function(match, key) {
                if (!key || key.toLowerCase() !== name) {
                    return match;
                }
                found = true;
                return attribute;
            });

        if (!found && attribute) {
            attributes += ' ' + attribute;
        }
        return parts[1] + (found && !attribute ? attributes.replace(/\s+/g, ' ').replace(/\s$/, '') : attributes) + parts[3];
    }

    /** The shortcodes in a text that has nothing but known shortcodes, or null. */
    function onlyShortcodes(text, items) {
        var codes = [],
            rest = text.replace(SHORTCODES, function(code, tag) {
                if (!Object.prototype.hasOwnProperty.call(items, tag)) {
                    return code;
                }
                codes.push({ tag: tag, code: code });
                return '';
            });

        return codes.length && !rest.replace(/<br\s*\/?>|&nbsp;|\s/gi, '') ? codes : null;
    }

    /** The known shortcodes in a text that have content between two tags. */
    function enclosingShortcodes(text, items) {
        var found = [];
        text.replace(ENCLOSING, function(match, open, code, tag, rest, close, position) {
            open = open || '';
            close = close || '';
            if (!Object.prototype.hasOwnProperty.call(items, tag) || (open && !close)) {
                return;
            }
            // Without its first tag, the last tag of a paragraph is not part of it.
            close = open ? close : '';
            found.push({
                start: position,
                end: position + open.length + code.length + rest.length + close.length,
                block: { open: open, code: code, rest: rest, close: close, tag: tag }
            });
        });
        return found;
    }

    /**
     * Splits a layout at its outer elements (paragraphs, headings and so on) and at the shortcodes
     * that have content.
     */
    function splitLayout(text, items) {
        var pieces = [],
            enclosing = enclosingShortcodes(text, items),
            start = 0,
            element = '',
            depth = 0,
            tag,
            name;

        /** Adds the shortcodes that start before a position. One inside an element is part of it. */
        function addEnclosing(position) {
            var first = start,
                next;
            while (enclosing.length && enclosing[0].start <= position) {
                next = enclosing.shift();
                if (next.start >= start) {
                    pieces.push({ text: text.slice(start, next.start) }, { block: next.block });
                    start = next.end;
                }
            }
            return start !== first;
        }

        TAGS.lastIndex = 0;
        while ((tag = TAGS.exec(text))) {
            if (!element && addEnclosing(tag.index)) {
                TAGS.lastIndex = start;
                continue;
            }
            name = (tag[2] || '').toLowerCase();
            if (element) {
                if (name === element) {
                    depth += tag[1] ? -1 : 1;
                }
            } else if (!tag[1] && BLOCK_ELEMENTS.test(name)) {
                pieces.push({ text: text.slice(start, tag.index) });
                start = tag.index;
                element = name;
                depth = 'hr' === name ? 0 : 1;
            }
            if (element && !depth) {
                pieces.push({ element: true, text: text.slice(start, TAGS.lastIndex) });
                start = TAGS.lastIndex;
                element = '';
            }
        }
        if (!element) {
            addEnclosing(text.length);
        }
        // An element that is never closed takes the rest.
        pieces.push({ element: !!element, text: text.slice(start) });
        return pieces;
    }

    /**
     * Reads a layout: its blocks, the text before and after them, and the gaps between them (line
     * breaks and empty paragraphs), which stay where they are when a block moves. A block is a
     * known shortcode on its own, with its content and the paragraph around it; anything else is an HTML block.
     */
    function parseLayout(text, items) {
        var layout = { before: '', blocks: [], gaps: [], after: '' },
            gap = '';

        function add(block) {
            if (layout.blocks.length) {
                layout.gaps.push(gap);
            } else {
                layout.before = gap;
            }
            gap = '';
            layout.blocks.push($.extend({ open: '', rest: '', close: '', tag: '', isText: false }, block));
        }

        splitLayout(text, items).forEach(function(piece) {
            var paragraph = piece.element && piece.text.match(PARAGRAPH),
                codes = paragraph && onlyShortcodes(paragraph[2], items),
                textBlock = null;

            if (piece.block) {
                add(piece.block);
                return;
            }
            if (codes) {
                codes.forEach(function(code) {
                    add($.extend({ open: paragraph[1], close: paragraph[3] }, code));
                });
                return;
            }
            if (paragraph && !paragraph[2].replace(/&nbsp;|\s/gi, '')) {
                gap += piece.text;
                return;
            }
            if (piece.element) {
                add({ code: piece.text });
                return;
            }

            piece.text.split('\n').forEach(function(line, index) {
                var lineBreak = index ? '\n' : '';

                codes = onlyShortcodes(line, items);
                if (codes) {
                    gap += lineBreak;
                    codes.forEach(function(code, number) {
                        gap += number ? ' ' : '';
                        add(code);
                    });
                    textBlock = null;
                } else if (!$.trim(line)) {
                    gap += lineBreak + line;
                } else if (textBlock) {
                    textBlock.code += gap + lineBreak + line;
                    gap = '';
                } else {
                    gap += lineBreak;
                    add({ code: line, isText: true });
                    textBlock = layout.blocks[layout.blocks.length - 1];
                }
            });
        });

        if (layout.blocks.length) {
            layout.after = gap;
        } else {
            layout.before = gap;
        }
        return layout;
    }

    /** The text of a layout, without its hidden blocks. */
    function buildLayout(layout) {
        var previous = null,
            text = layout.before;

        layout.blocks.forEach(function(block, index) {
            // A hidden block takes the gap before it along; the other gaps stay with their blocks.
            var gap = previous ? layout.gaps[index - 1] || '' : '',
                isPlain = function(neighbor) {
                    return neighbor.tag && !neighbor.open;
                };

            if (block.hidden) {
                return;
            }
            if (previous) {
                // Text must not run into the block next to it.
                if ((previous.isText || block.isText) && -1 === gap.indexOf('\n')) {
                    gap = '\n\n';
                } else if (!gap && (isPlain(previous) || isPlain(block))) {
                    gap = '\n';
                }
            }
            text += gap + block.open + block.code + block.rest + block.close;
            previous = block;
        });
        return text + layout.after;
    }

    function LayoutEditor($editor) {
        var id = $editor.attr('data-editor'),
            items = JSON.parse($editor.attr('data-blocks')),
            $textarea = $('#' + id),
            $list = $editor.find('.cooked-layout-list'),
            $add = $editor.find('.cooked-layout-add'),
            $choices = $editor.find('.cooked-layout-choices'),
            $status = $editor.find('.cooked-layout-status'),
            count = 0,
            layout,
            // The text the list of blocks shows.
            shown,
            // The layout as it was before the visual editor got it, and what the editor made of it.
            original;

        function visualEditor() {
            return window.tinymce ? window.tinymce.get(id) : null;
        }

        function getContent() {
            var editor = visualEditor();
            return editor && editor.initialized && !editor.isHidden() ? editor.getContent() : $textarea.val();
        }

        function write() {
            shown = buildLayout(layout);
            $textarea.val(shown);
        }

        /** What a block does; for one that lists details, which ones. */
        function description(block) {
            var item = items[block.tag],
                names = [];

            if (!item) {
                return $.trim(block.code);
            }
            $.each(item.options || {}, function(name, option) {
                var value = option[2] && 'exclude' !== name ? getAttribute(block.code, name) : null;
                if (value) {
                    value.split(',').forEach(function(key) {
                        key = $.trim(key);
                        names.push(option[1][key] || key);
                    });
                }
            });
            return names.length ? names.join(', ') : item.desc;
        }

        function buildOption(block, name, option, fieldId, onChange) {
            var value = getAttribute(block.code, name),
                choices = 'string' === typeof option[1] ? null : option[1],
                $label = $('<label>').attr({ id: fieldId + '-label', 'for': fieldId }).text(option[0]),
                $field;

            if (choices && !option[2]) {
                $field = $('<select>').append($('<option>').val('').text(vars.i18n_layout_default));
                $.each(choices, function(choice, label) {
                    $field.append($('<option>').val(choice).text(label));
                });
                if (value && !Object.prototype.hasOwnProperty.call(choices, value)) {
                    $field.append($('<option>').val(value).text(value));
                }
                $field.val(value || '').on('change', function() {
                    onChange(name, $field.val() || null);
                });
            } else {
                $field = $('<input type="text">').val(value || '');
                if (!choices) {
                    $field.attr('placeholder', null === value ? option[1] : '').on('input', function() {
                        onChange(name, $field.val());
                    });
                }
            }
            // Tom Select points the label at its own field; this one keeps its name.
            $field.attr({ id: fieldId, 'aria-labelledby': fieldId + '-label' });

            return $('<div class="cooked-layout-option">').append($label, $field);
        }

        /** Lets a field take several names, in any order. */
        function startNames($field, choices, onChange) {
            var values = $field.val().split(',').map($.trim).filter(Boolean),
                options = $.map(choices, function(label, name) {
                    return { value: name, text: label };
                });

            // Tom Select drops a value that is not an option, such as a name from an older version.
            values.forEach(function(name) {
                if (!Object.prototype.hasOwnProperty.call(choices, name)) {
                    options.push({ value: name, text: name });
                }
            });

            if (!window.TomSelect) {
                $field.on('input', function() {
                    onChange($field.val() || null);
                });
                return;
            }
            new window.TomSelect($field.val(values.join(','))[0], {
                delimiter: ',',
                create: true,
                createOnBlur: true,
                persist: false,
                maxOptions: null,
                plugins: ['remove_button', 'drag_drop'],
                options: options,
                onChange: function(value) {
                    onChange(value || null);
                }
            });
        }

        function buildOptions(block, $row, optionsId) {
            var item = items[block.tag],
                $code = $('<code>').text(block.code + block.rest),
                $options = $('<div class="cooked-layout-options">').attr('id', optionsId).append($code),
                change = function(name, value) {
                    block.code = setAttribute(block.code, name, value);
                    $code.text(block.code + block.rest);
                    $row.find('.cooked-layout-desc').text(description(block));
                    write();
                };

            // Enter would send the form.
            $options.on('keydown', 'input', function(e) {
                if ('Enter' === e.key) {
                    e.preventDefault();
                }
            });
            $row.append($options);

            $.each(item.options, function(name, option) {
                var fieldId = optionsId + '-' + name;
                $options.append(buildOption(block, name, option, fieldId, change));
                if (option[2]) {
                    startNames($options.find('#' + fieldId), option[1], function(value) {
                        change(name, value);
                    });
                }
            });
        }

        function updateArrows() {
            $list.find('.cooked-layout-up').attr('aria-disabled', 'false').first().attr('aria-disabled', 'true');
            $list.find('.cooked-layout-down').attr('aria-disabled', 'false').last().attr('aria-disabled', 'true');
        }

        /** Takes over the order of the rows. */
        function saveOrder($row) {
            layout.blocks = $list.children().map(function() {
                return $(this).data('block');
            }).get();
            updateArrows();
            write();
            $status.text(format(vars.i18n_layout_moved, $row.data('title'), $row.index() + 1, layout.blocks.length));
        }

        function buildRow(block) {
            var item = items[block.tag],
                title = item ? item.title : vars.i18n_layout_html,
                rowId = id + '-block-' + (++count),
                $row = $('<li class="cooked-layout-block">').data({ block: block, title: title }),
                $actions = $('<div class="cooked-layout-actions">'),
                button = function(className, label, name) {
                    return $('<button type="button" class="button">').addClass(className).attr({ 'aria-label': format(name, title), 'aria-describedby': rowId }).html(label);
                },
                move = function(className, name, up) {
                    return button(className, '<i class="cooked-icon cooked-icon-angle-down" aria-hidden="true"></i>', name).on('click', function() {
                        var $other = up ? $row.prev() : $row.next();
                        if ($other.length) {
                            $row[up ? 'insertBefore' : 'insertAfter']($other);
                            saveOrder($row);
                            this.focus();
                        }
                    });
                },
                $hide = button('cooked-layout-hide', '', '').on('click', function() {
                    block.hidden = !block.hidden;
                    showHidden();
                    write();
                }),
                showHidden = function() {
                    $row.toggleClass('is-hidden', !!block.hidden);
                    $hide.text(block.hidden ? vars.i18n_layout_show : vars.i18n_layout_hide).attr('aria-label', format(block.hidden ? vars.i18n_layout_show_block : vars.i18n_layout_hide_block, title));
                };

            $actions.append(move('cooked-layout-up', vars.i18n_layout_move_up, true), move('cooked-layout-down', vars.i18n_layout_move_down, false));
            if (item && !$.isEmptyObject(item.options)) {
                $actions.append(
                    button('cooked-layout-toggle', '', vars.i18n_layout_options_for).text(vars.i18n_layout_options).attr({ 'aria-expanded': 'false', 'aria-controls': rowId + '-options' }).on('click', function() {
                        var $options = $row.children('.cooked-layout-options'),
                            isOpen = 'true' === $(this).attr('aria-expanded');
                        $(this).attr('aria-expanded', isOpen ? 'false' : 'true');
                        if ($options.length) {
                            $options.prop('hidden', isOpen);
                        } else {
                            buildOptions(block, $row, rowId + '-options');
                        }
                    })
                );
            }
            $actions.append($hide);
            showHidden();

            return $row.append(
                $('<div class="cooked-layout-row">').append(
                    '<i class="cooked-icon cooked-icon-drag" aria-hidden="true"></i>',
                    $('<div class="cooked-layout-text">').append(
                        $('<strong>').text(title),
                        $('<span class="cooked-layout-desc">').attr('id', rowId).text(description(block))
                    ),
                    $actions
                )
            );
        }

        function showLayout() {
            var text = $textarea.val();
            if (text === shown) {
                return;
            }
            shown = text;
            layout = parseLayout(text, items);
            $list.empty().append(layout.blocks.map(buildRow));
            updateArrows();
        }

        function toggleChoices(show) {
            $choices.prop('hidden', !show);
            $add.attr('aria-expanded', show ? 'true' : 'false');
        }

        function addBlock(tag) {
            var code = items[tag].code,
                length = code.indexOf(']') + 1,
                block = { open: '<p>', code: code.slice(0, length), rest: code.slice(length), close: '</p>', tag: tag, isText: false },
                $row = buildRow(block);

            layout.blocks.push(block);
            $list.append($row);
            updateArrows();
            write();
            toggleChoices(false);
            $row.find('.cooked-layout-toggle').trigger('click');
            $row.find('.cooked-layout-toggle, .cooked-layout-hide').first().trigger('focus');
            $status.text(format(vars.i18n_layout_added, items[tag].title));
        }

        function startVisualEditor() {
            var settings = window.tinyMCEPreInit && window.tinyMCEPreInit.mceInit[id];
            original = null;
            if (!settings || !window.tinymce || visualEditor() || !$('#wp-' + id + '-wrap').hasClass('tmce-active')) {
                return;
            }
            window.tinymce.init($.extend({}, settings, {
                init_instance_callback: function(editor) {
                    if (settings.init_instance_callback) {
                        settings.init_instance_callback.call(this, editor);
                    }
                    original = { text: shown, content: editor.getContent() };
                }
            }));
        }

        function stopVisualEditor() {
            var editor = visualEditor(),
                content = getContent();
            if (editor) {
                editor.remove();
            }
            $textarea.val(original && original.content === content ? original.text : content);
        }

        function showView(view) {
            var isBlocks = 'blocks' === view;
            if (isBlocks === !$editor.find('.cooked-layout-blocks').prop('hidden')) {
                return;
            }
            $editor.find('.cooked-layout-blocks, .cooked-layout-hint').prop('hidden', !isBlocks);
            $editor.find('.cooked-layout-shortcodes').prop('hidden', isBlocks);
            $editor.find('[data-view]').each(function() {
                $(this).attr('aria-pressed', $(this).attr('data-view') === view ? 'true' : 'false');
            });
            if (isBlocks) {
                stopVisualEditor();
                showLayout();
            } else {
                startVisualEditor();
            }
        }

        $.each(items, function(tag, item) {
            $choices.append($('<li>').append(
                $('<button type="button">').append($('<strong>').text(item.title), $('<span>').text(item.desc)).on('click', function() {
                    addBlock(tag);
                })
            ));
        });
        $choices.on('keydown', function(e) {
            if ('Escape' === e.key) {
                toggleChoices(false);
                $add.trigger('focus');
            }
        });
        $add.on('click', function() {
            toggleChoices($choices.prop('hidden'));
        });
        $editor.find('[data-view]').on('click', function() {
            showView($(this).attr('data-view'));
        });

        $textarea.attr('aria-label', vars.i18n_layout_shortcodes);
        // The class lets a finger drag the rows (cookedSortableTouchHandler).
        $list.addClass('cooked-sortable').sortable({
            handle: '.cooked-icon-drag',
            axis: 'y',
            update: function(event, ui) {
                saveOrder(ui.item);
            }
        });
        ['touchstart', 'touchmove', 'touchend'].forEach(function(type) {
            document.addEventListener(type, window.cookedSortableTouchHandler, { passive: false });
        });
        showLayout();

        return {
            getContent: getContent,
            setContent: function(content) {
                var editor = visualEditor();
                $textarea.val(content);
                if (editor) {
                    editor.setContent(content);
                }
                if (!$editor.find('.cooked-layout-blocks').prop('hidden')) {
                    showLayout();
                }
            }
        };
    }

    /** The editor for the text field with this ID: getContent() and setContent(). */
    window.cookedLayoutEditor = function(id) {
        return editors[id];
    };

    $(function() {
        $('.cooked-layout-editor').each(function() {
            editors[$(this).attr('data-editor')] = LayoutEditor($(this));
        });
    });
})(jQuery);
