/**
 * Bulk Add and the amount range warning, shared by the recipe editor and Cooked Pro's submit form.
 * The page's own script provides cooked_reset_direction_builder() and cooked_reset_ingredient_builder().
 */

/** Returns a random integer, for the rows of the sortable lists (ingredients and directions). */
function cooked_get_random_int(min, max) {
    return Math.floor(Math.random() * (max - min)) + min;
}

/** Whether an amount is a range such as "2-3", which is not supported. */
function cooked_is_amount_range(amount) {
    return /[\d\u00BC-\u00BE\u2150-\u215E]\s*[-\u2013\u2014]\s*[\d\u00BC-\u00BE\u2150-\u215E]/.test(amount);
}

/** Shows or removes the warning under an ingredient that has a range as an amount. */
function cooked_update_range_warning($block) {
    var $amounts = $block.find('input[data-ingredient-part="amount"], input[data-ingredient-part="sub_amount"], input[data-substitution-part="amount"]'),
        $ranges = $amounts.filter(function() {
            return cooked_is_amount_range(this.value);
        }),
        $warning = $block.children('.cooked-range-warning');

    $amounts.not($ranges).removeAttr('aria-invalid aria-describedby');
    if (!$ranges.length) {
        $warning.remove();
        return;
    }
    if (!$warning.length) {
        $warning = jQuery('<p class="cooked-range-warning" role="status"></p>')
            .attr('id', 'cooked-range-warning-' + cooked_get_random_int(10000000, 99999999))
            .appendTo($block)
            .text(cooked_bulk_add_js_vars.i18n_range_not_supported);
    }
    $ranges.attr({ 'aria-invalid': 'true', 'aria-describedby': $warning.attr('id') });
}

/** Wires the bulk-add modal (preview, parse, submit) for ingredients and directions. */
function cooked_init_bulk_add($) {
    var $overlay = $('#cooked-bulk-add-overlay');
    if (!$overlay.length) return;

    var $textarea = $('#cooked-bulk-add-textarea'),
        $preview = $('#cooked-bulk-add-preview'),
        $previewList = $('#cooked-bulk-add-preview-list'),
        $title = $('#cooked-bulk-add-title'),
        $typeField = $('#cooked-bulk-add-type'),
        $submitBtn = $overlay.find('.cooked-bulk-add-submit'),
        $spinner = $overlay.find('.cooked-bulk-add-spinner'),
        jsVars = cooked_bulk_add_js_vars,
        parseTimer = null,
        lastParsedText = '';

    /** Opens the bulk-add overlay for the given type and sets copy/placeholders. */
    function openModal(type) {
        $typeField.val(type);
        $textarea.val('');
        $previewList.empty();
        $preview.attr('data-bulk-type', '');
        $preview.hide();
        $submitBtn.attr('disabled', 'disabled');
        $spinner.hide();
        lastParsedText = '';

        if (type === 'ingredients') {
            $title.text(jsVars.i18n_bulk_add_ingredients);
            $textarea.attr('placeholder', jsVars.i18n_bulk_add_placeholder_ingredients);
            $submitBtn.text(jsVars.i18n_bulk_add_submit_ingredients);
        } else {
            $title.text(jsVars.i18n_bulk_add_directions);
            $textarea.attr('placeholder', jsVars.i18n_bulk_add_placeholder_directions);
            $submitBtn.text(jsVars.i18n_bulk_add_submit_directions);
        }

        $overlay.show();
        $textarea.focus();
    }

    /** Hides the bulk-add overlay and clears its state. */
    function closeModal() {
        $overlay.hide();
        $textarea.val('');
        $previewList.empty();
        $preview.attr('data-bulk-type', '');
        $preview.hide();
        lastParsedText = '';
        if (parseTimer) clearTimeout(parseTimer);
    }

    /** Strips leading list markers from a single line of bulk text. */
    function cleanLine(line) {
        line = line.trim();
        line = line.replace(/^(\d+\)\s+|\d+\.\s+|[a-z]+\)\s+|[•·\-\*]\s+|[A-Z]+\.\s+|[IVX]+\.\s+)/, '');
        return line.trim();
    }

    /** Splits bulk textarea content into non-empty cleaned lines. */
    function parseTextToLines(text) {
        var lines = text.split(/[\r\n]+/);
        var result = [];
        for (var i = 0; i < lines.length; i++) {
            var cleaned = cleanLine(lines[i]);
            if (cleaned) {
                result.push(cleaned);
            }
        }
        return result;
    }

    /** Escapes a string for safe insertion into HTML attribute strings. */
    function escHtml(str) {
        return $('<span>').text(str).html();
    }

    /** Builds a row's heading checkbox. Pro's form can turn headings off, then it only keeps its place. */
    function headingToggle(type, index) {
        var $cb = $('<label class="cooked-bulk-add-heading-toggle"><input type="checkbox" data-index="' + index + '" /><span>' + jsVars.i18n_bulk_add_section_heading + '</span></label>');
        if (!$('#cooked-' + type + '-builder').parent().find('.cooked-heading-template').length) {
            $cb.css('visibility', 'hidden').find('input').prop('disabled', true);
        }
        return $cb;
    }

    /** Detaches the preview rows, grouped by the line each was built from, so a rebuild can keep their edits. */
    function takePreviewRows() {
        var rows = Object.create(null);
        $previewList.children('.cooked-bulk-add-preview-row').detach().each(function() {
            var line = $(this).data('cookedLine');
            (rows[line] = rows[line] || []).push($(this));
        });
        $previewList.empty();
        return rows;
    }

    /** Returns an unused row built from the same line, moved to the given position, or null. */
    function reusePreviewRow(rows, line, index) {
        var $row = rows[line] && rows[line].length ? rows[line].shift() : null;
        if ($row) {
            $row.attr('data-index', index).data('index', index);
            $row.find('[data-index]').attr('data-index', index);
        }
        return $row;
    }

    /** Renders bulk directions preview rows from parsed lines. */
    function renderDirectionsPreview(lines) {
        var rows = takePreviewRows();
        if (!lines.length) {
            $preview.attr('data-bulk-type', '');
            $preview.hide();
            $submitBtn.attr('disabled', 'disabled');
            return;
        }
        $preview.attr('data-bulk-type', 'directions');
        $preview.show();
        $submitBtn.removeAttr('disabled');

        for (var i = 0; i < lines.length; i++) {
            var $row = reusePreviewRow(rows, lines[i], i);
            if (!$row) {
                $row = $('<div class="cooked-bulk-add-preview-row"></div>').data('cookedLine', lines[i]);
                var $cb = headingToggle('directions', i);
                var $text = $('<input type="text" class="cooked-bulk-add-preview-text" data-index="' + i + '" />').val(lines[i]);
                $row.append($cb).append($text);
            }
            $previewList.append($row);
        }
    }

    /** Renders bulk ingredients preview rows, with the whole line as the name until it is parsed. Submitting waits for the parse. */
    function renderIngredientsPreview(lines) {
        var rows = takePreviewRows();
        $submitBtn.attr('disabled', 'disabled');
        if (!lines.length) {
            $preview.attr('data-bulk-type', '');
            $preview.hide();
            return;
        }
        $preview.attr('data-bulk-type', 'ingredients');
        $preview.show();

        if (!$previewList.find('.cooked-bulk-add-preview-header').length) {
            $previewList.prepend(
                '<div class="cooked-bulk-add-preview-header">' +
                    '<span class="cooked-bulk-add-col-heading"></span>' +
                    '<span class="cooked-bulk-add-col-amount">' + escHtml(jsVars.i18n_bulk_add_amount) + '</span>' +
                    '<span class="cooked-bulk-add-col-unit">' + escHtml(jsVars.i18n_bulk_add_unit) + '</span>' +
                    '<span class="cooked-bulk-add-col-name">' + escHtml(jsVars.i18n_bulk_add_name) + '</span>' +
                '</div>'
            );
        }

        var $unitOptions = $('#cooked-ingredients-builder').parent().find('.cooked-ingredient-template [data-ingredient-part="measurement"] option');

        for (var i = 0; i < lines.length; i++) {
            var $row = reusePreviewRow(rows, lines[i], i);
            if ($row) {
                $previewList.append($row);
                continue;
            }
            $row = $('<div class="cooked-bulk-add-preview-row cooked-bulk-add-preview-row-ingredient" data-index="' + i + '"></div>').data('cookedLine', lines[i]);
            var $cb = headingToggle('ingredients', i);
            var $headingWrap = $('<div class="cooked-bulk-add-heading-line-wrap"></div>');
            var $headingLbl = $('<span class="cooked-bulk-add-heading-line-label"></span>').text(jsVars.i18n_bulk_add_heading_line_label);
            var $lineInput = $('<input type="text" class="cooked-bulk-add-preview-text" data-index="' + i + '" />').val(lines[i]);
            $headingWrap.append($headingLbl).append($lineInput);
            var $amt = $('<input type="text" class="cooked-bulk-add-parsed-amount" data-index="' + i + '" />');
            var $unit = $('<select class="cooked-bulk-add-parsed-unit" data-index="' + i + '"></select>').append($unitOptions.clone());
            var $name = $('<input type="text" class="cooked-bulk-add-parsed-name" data-index="' + i + '" />').val(lines[i]);
            $row.append($cb).append($headingWrap).append($amt).append($unit).append($name);
            $previewList.append($row);
        }

        // The toggle's label sets its width, so the column titles follow it in every language.
        $previewList.find('.cooked-bulk-add-col-heading').width($previewList.find('.cooked-bulk-add-heading-toggle')[0].getBoundingClientRect().width);
    }

    /** Marks a preview row whose line starts with a range, until it has a single amount or the name no longer starts with one. */
    function updateRowWarning($row) {
        var amount = $row.find('.cooked-bulk-add-parsed-amount').val().trim(),
            nameStart = $row.find('.cooked-bulk-add-parsed-name').val().match(/^[\s\d\u00BC-\u00BE\u2150-\u215E\u2044\/.,\-\u2013\u2014]*/)[0],
            hasRange = cooked_is_amount_range(amount || ($row.data('range') ? nameStart : ''));
        $row.toggleClass('cooked-bulk-add-has-range', hasRange);
        if (!hasRange) {
            $row.children('.cooked-range-warning').remove();
        } else if (!$row.children('.cooked-range-warning').length) {
            $('<p class="cooked-range-warning"></p>').text(jsVars.i18n_range_not_supported).appendTo($row);
        }
    }

    /** Fills the preview rows with the parsed values, except the rows the user has edited. */
    function fillParsedIngredients(parsed) {
        $previewList.find('.cooked-bulk-add-preview-row-ingredient').each(function() {
            var $row = $(this),
                p = parsed[$row.data('index')];
            if (!p || $row.data('edited')) return;
            $row.data('range', !!p.range);
            $row.find('.cooked-bulk-add-parsed-amount').val(p.amount);
            $row.find('.cooked-bulk-add-parsed-unit').val(p.measurement);
            $row.find('.cooked-bulk-add-parsed-name').val(p.name);
            updateRowWarning($row);
        });
    }

    /** Fetches AJAX-parsed ingredient lines and fills the preview, unless the text has changed since. */
    function fetchIngredientParse(lines, textKey) {
        if (!lines.length) {
            $spinner.hide();
            return;
        }

        $spinner.show().css('visibility', 'visible');

        $.post(jsVars.ajax_url, {
            action: 'cooked_parse_bulk_ingredients',
            nonce: jsVars.cooked_bulk_add_nonce,
            lines: lines
        }, function(response) {
            if (textKey !== lastParsedText) return;
            $spinner.hide();
            if (response.success && response.data && response.data.parsed) {
                fillParsedIngredients(response.data.parsed);
            }
            $submitBtn.removeAttr('disabled');
        }).fail(function() {
            if (textKey !== lastParsedText) return;
            $spinner.hide();
            $submitBtn.removeAttr('disabled');
        });
    }

    $textarea.on('input', function() {
        var type = $typeField.val();
        var lines = parseTextToLines($(this).val());
        var textKey = lines.join('\n');

        if (type === 'directions') {
            renderDirectionsPreview(lines);
        } else {
            if (textKey === lastParsedText) return;
            lastParsedText = textKey;
            renderIngredientsPreview(lines);
            if (parseTimer) clearTimeout(parseTimer);
            parseTimer = setTimeout(function() {
                fetchIngredientParse(lines, textKey);
            }, 400);
        }
    });

    $(document).on('click', '.cooked-bulk-add-button', function(e) {
        e.preventDefault();
        var type = $(this).data('type');
        openModal(type);
    });

    $overlay.on('click', '.cooked-bulk-add-close, .cooked-bulk-add-cancel', function(e) {
        e.preventDefault();
        closeModal();
    });

    $overlay.on('click', function(e) {
        if ($(e.target).is($overlay)) {
            closeModal();
        }
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $overlay.is(':visible')) {
            closeModal();
        }
    });

    $previewList.on('input', '.cooked-bulk-add-parsed-amount, .cooked-bulk-add-parsed-unit, .cooked-bulk-add-parsed-name', function() {
        var $row = $(this).closest('.cooked-bulk-add-preview-row');
        $row.data('edited', true);
        updateRowWarning($row);
    });

    $previewList.on('change', 'input[type="checkbox"]', function() {
        var $row = $(this).closest('.cooked-bulk-add-preview-row');
        var isHeading = $(this).is(':checked');
        $row.toggleClass('cooked-bulk-add-is-heading', isHeading);
    });

    $submitBtn.on('click', function(e) {
        e.preventDefault();
        if ($(this).attr('disabled')) return;

        var type = $typeField.val();
        var items = [];

        if (type === 'ingredients') {
            $previewList.find('.cooked-bulk-add-preview-row').each(function() {
                var $row = $(this);
                var isHeading = $row.find('input[type="checkbox"]').is(':checked');
                var text = $row.find('.cooked-bulk-add-preview-text').val().trim();
                if (!text) return;

                if (isHeading) {
                    items.push({ text: text, heading: true });
                } else {
                    items.push({
                        heading: false,
                        amount: $row.find('.cooked-bulk-add-parsed-amount').val().trim(),
                        measurement: $row.find('.cooked-bulk-add-parsed-unit').val() || '',
                        name: $row.find('.cooked-bulk-add-parsed-name').val().trim() || text
                    });
                }
            });
        } else {
            $previewList.find('.cooked-bulk-add-preview-row').each(function() {
                var $row = $(this);
                var text = $row.find('.cooked-bulk-add-preview-text').val().trim();
                var isHeading = $row.find('input[type="checkbox"]').is(':checked');
                if (text) {
                    items.push({ text: text, heading: isHeading });
                }
            });
        }

        if (!items.length) return;

        if (type === 'directions') {
            cooked_bulk_add_directions(items);
            closeModal();
        } else {
            cooked_bulk_add_ingredients_parsed(items);
            closeModal();
        }
    });
}

/** Appends direction rows from bulk-add items (headings or plain steps) and resets the builder. */
function cooked_bulk_add_directions(items) {
    var $_builder = jQuery('#cooked-directions-builder');
    var $_parent = $_builder.parent();

    for (var i = 0; i < items.length; i++) {
        var item = items[i];

        if (item.heading) {
            var $heading = $_parent.find('.cooked-heading-template').clone()
                .removeClass('cooked-template cooked-heading-template')
                .addClass('cooked-direction-block cooked-direction-heading');
            $heading.find('[data-direction-part="section_heading_name"]').val(item.text);
            $_builder.append($heading);
        } else {
            var $direction = $_parent.find('.cooked-direction-template').clone()
                .removeClass('cooked-template cooked-direction-template')
                .addClass('cooked-direction-block');
            $direction.find('[data-direction-part="content"]').val(item.text);
            $_builder.append($direction);
        }
    }

    cooked_reset_direction_builder();
}

/** Appends ingredient rows from bulk-add items (headings or amount/unit/name) and resets the builder. */
function cooked_bulk_add_ingredients_parsed(items) {
    var $_builder = jQuery('#cooked-ingredients-builder');
    var $_parent = $_builder.parent();

    for (var i = 0; i < items.length; i++) {
        var item = items[i];

        if (item.heading) {
            var $heading = $_parent.find('.cooked-heading-template').clone()
                .removeClass('cooked-template cooked-heading-template')
                .addClass('cooked-ingredient-block cooked-ingredient-heading');
            $heading.find('[data-ingredient-part="section_heading_name"]').val(item.text);
            $_builder.append($heading);
        } else {
            var $ingredient = $_parent.find('.cooked-ingredient-template').clone()
                .removeClass('cooked-template cooked-ingredient-template')
                .addClass('cooked-ingredient-block');

            $ingredient.find('[data-ingredient-part="amount"]').val(item.amount || '');

            if (item.measurement) {
                $ingredient.find('[data-ingredient-part="measurement"]').val(item.measurement);
            }

            $ingredient.find('[data-ingredient-part="name"]').val(item.name || '');

            $_builder.append($ingredient);
        }
    }

    cooked_reset_ingredient_builder();
}
