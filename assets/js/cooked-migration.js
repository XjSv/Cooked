(function( $ ) {

    $(document).ready(function() {

        var $_CookedMigrationButton 		= $('#cooked-migration-button'),
            $_CookedImportButton 		    = $('.cooked-import-button'),
            $_CookedCSVImportButton 		= $('#cooked-csv-import-button'),
            $_CookedCSVImportForm 			= $('#cooked-csv-import-form'),
            $_CookedMigrationProgress 		= $('#cooked-migration-progress'),
            $_CookedMigrationProgressText 	= $('#cooked-migration-progress-text'),
            $_CookedCSVImportProgress 		= $('#cooked-csv-import-progress'),
            $_CookedCSVImportProgressText 	= $('#cooked-csv-import-progress-text');

        // Migration Button Exists?
        if ($_CookedMigrationButton.length) {
            $_CookedMigrationButton.on('click',function(e) {
                e.preventDefault();

                var thisButton = $(this),
                    block = thisButton.closest('.recipe-setting-block'),
                    confirm_migrate = confirm(cooked_admin_functions_js_vars.i18n_confirm_migrate_recipes);

                if (confirm_migrate && !thisButton.hasClass('disabled')) {
                    progressIterations = 0;
                    thisButton.addClass('disabled').attr('disabled', true);
                    thisButton.hide();
                    block.find('.cooked-batch-errors').hide();

                    var ajax__bulk_migrate_recipes = $.post(
                        cooked_admin_functions_js_vars.ajax_url,
                        {
                            action: 'cooked_get_migrate_ids',
                            nonce: cooked_admin_functions_js_vars.cooked_migrate_nonce
                        },
                        function (recipe_ids) {
                            if (recipe_ids && recipe_ids.length) {
                                cooked_migrate_recipes(block, recipe_ids, recipe_ids.length, 0);
                            } else if (recipe_ids === false) {
                                cooked_batch_completed(block);
                            } else {
                                cooked_batch_stopped(block, cooked_admin_functions_js_vars.i18n_recipe_list_failed);
                            }
                        },
                        'json'
                    ).fail(function() {
                        cooked_batch_stopped(block, cooked_admin_functions_js_vars.i18n_recipe_list_failed);
                    });
                }
            });
        }

        // Import Button Exists?
        if ($_CookedImportButton.length) {
            $_CookedImportButton.on('click', function(e) {
                e.preventDefault();

                var thisButton = $(this),
                    block = thisButton.closest('.recipe-setting-block'),
                    import_type = thisButton.data('import-type'),
                    confirm_import = confirm(cooked_admin_functions_js_vars.i18n_confirm_import_recipes);

                if (confirm_import && !thisButton.hasClass('disabled')) {
                    progressIterations = 0;
                    thisButton.addClass('disabled').attr('disabled', true);
                    thisButton.hide();
                    block.find('.cooked-batch-errors').hide();
                    block.find('.cooked-import-warnings').empty().hide();

                    var ajax__bulk_import_recipes = $.post(
                        cooked_admin_functions_js_vars.ajax_url,
                        {
                            action: 'cooked_get_import_ids',
                            import_type: import_type,
                            nonce: cooked_admin_functions_js_vars.cooked_import_recipes_nonce
                        },
                        function (recipe_ids) {
                            if (recipe_ids && recipe_ids.length) {
                                cooked_import_recipes(block, recipe_ids, recipe_ids.length, import_type, 0);
                            } else {
                                cooked_batch_stopped(block, cooked_admin_functions_js_vars.i18n_recipe_list_failed);
                            }
                        },
                        'json'
                    ).fail(function() {
                        cooked_batch_stopped(block, cooked_admin_functions_js_vars.i18n_recipe_list_failed);
                    });
                }
            });
        }

        $('.cooked-update-posts').each(function() {
            cooked_update_posts($(this));
        });

        // CSV Import Button Exists?
        if ($_CookedCSVImportButton.length) {
            $_CookedCSVImportButton.on('click', function(e) {
                e.preventDefault();

                var thisButton = $(this),
                    fileInput = $('#cooked-csv-file'),
                    file = fileInput[0].files[0],
                    errorsDiv = $('#cooked-csv-import-errors');

                errorsDiv.hide().empty();

                if (!file) {
                    errorsDiv.html('<p>' + cooked_admin_functions_js_vars.i18n_csv_no_file + '</p>').show();
                    return;
                }

                if (file.type !== 'text/csv' && !file.name.endsWith('.csv')) {
                    errorsDiv.html('<p>' + cooked_admin_functions_js_vars.i18n_csv_invalid_file + '</p>').show();
                    return;
                }

                if (thisButton.hasClass('disabled')) {
                    return;
                }

                var confirm_import = confirm(cooked_admin_functions_js_vars.i18n_confirm_csv_import);
                if (!confirm_import) {
                    return;
                }

                thisButton.addClass('disabled').attr('disabled', true);
                fileInput.attr('disabled', true);

                var formData = new FormData();
                formData.append('action', 'cooked_upload_csv');
                formData.append('nonce', cooked_admin_functions_js_vars.cooked_import_nonce);
                formData.append('csv_file', file);

                // Show progress
                if (!$_CookedCSVImportProgress.hasClass('cooked-active')) {
                    $_CookedCSVImportProgress.addClass('cooked-active');
                    $_CookedCSVImportProgressText.addClass('cooked-active');
                    $_CookedCSVImportProgress.find('.cooked-progress-bar').css({ "width" : "0%" });
                    $_CookedCSVImportProgressText.text(cooked_admin_functions_js_vars.i18n_uploading);
                }

                // Upload file
                $.ajax({
                    url: cooked_admin_functions_js_vars.ajax_url,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        if (response && response.success) {
                            $_CookedCSVImportProgressText.text(cooked_admin_functions_js_vars.i18n_processing);
                            $_CookedCSVImportProgress.find('.cooked-progress-bar').css({ "width" : "50%" });

                            // Process CSV
                            $.post(
                                cooked_admin_functions_js_vars.ajax_url,
                                {
                                    action: 'cooked_process_csv',
                                    transient_key: response.data.transient_key,
                                    nonce: cooked_admin_functions_js_vars.cooked_import_nonce
                                },
                                function(processResponse) {
                                    if (processResponse && processResponse.success) {
                                        $_CookedCSVImportProgress.find('.cooked-progress-bar').css({ "width" : "100%" });
                                        $_CookedCSVImportProgressText.text(processResponse.data.success + ' / ' + processResponse.data.total + ' ' + cooked_admin_functions_js_vars.i18n_recipes_imported);

                                        // Show errors if any
                                        if (processResponse.data.errors && processResponse.data.errors.length > 0) {
                                            var errorHtml = '<p><strong>' + cooked_admin_functions_js_vars.i18n_errors + '</strong></p><ul>';
                                            processResponse.data.errors.forEach(function(error) {
                                                errorHtml += '<li>' + error + '</li>';
                                            });
                                            errorHtml += '</ul>';
                                            errorsDiv.html(errorHtml).show();
                                        }

                                        cooked_import_warnings($('#cooked-csv-import-form .cooked-import-warnings'), processResponse.data.warnings);

                                        // Show success message
                                        setTimeout(function() {
                                            $_CookedCSVImportProgress.hide();
                                            $_CookedCSVImportProgressText.hide();
                                            $('#cooked-csv-import-completed').show();
                                            thisButton.hide();
                                            fileInput.hide();
                                        }, 2000);
                                    } else {
                                        errorsDiv.html('<p>' + ((processResponse && processResponse.data && processResponse.data.message) || cooked_admin_functions_js_vars.i18n_import_failed) + '</p>').show();
                                        thisButton.removeClass('disabled').attr('disabled', false);
                                        fileInput.attr('disabled', false);
                                        $_CookedCSVImportProgress.removeClass('cooked-active');
                                        $_CookedCSVImportProgressText.removeClass('cooked-active');
                                    }
                                },
                                'json'
                            ).fail(function() {
                                errorsDiv.html('<p>' + cooked_admin_functions_js_vars.i18n_failed_process_csv + '</p>').show();
                                thisButton.removeClass('disabled').attr('disabled', false);
                                fileInput.attr('disabled', false);
                                $_CookedCSVImportProgress.removeClass('cooked-active');
                                $_CookedCSVImportProgressText.removeClass('cooked-active');
                            });
                        } else {
                            errorsDiv.html('<p>' + ((response && response.data && response.data.message) || cooked_admin_functions_js_vars.i18n_file_upload_failed) + '</p>').show();
                            thisButton.removeClass('disabled').attr('disabled', false);
                            fileInput.attr('disabled', false);
                            $_CookedCSVImportProgress.removeClass('cooked-active');
                            $_CookedCSVImportProgressText.removeClass('cooked-active');
                        }
                    },
                    error: function() {
                        errorsDiv.html('<p>' + cooked_admin_functions_js_vars.i18n_failed_upload_csv + '</p>').show();
                        thisButton.removeClass('disabled').attr('disabled', false);
                        fileInput.attr('disabled', false);
                        $_CookedCSVImportProgress.removeClass('cooked-active');
                        $_CookedCSVImportProgressText.removeClass('cooked-active');
                    }
                });
            });
        }
    });
})( jQuery );

if (typeof cookedDecimalAdjust != 'function') {
    function cookedDecimalAdjust(type, value, exp) {
        // If the exp is undefined or zero...
        if (typeof exp === 'undefined' || +exp === 0) {
          return Math[type](value);
        }
        value = +value;
        exp = +exp;
        // If the value is not a number or the exp is not an integer...
        if (value === null || isNaN(value) || !(typeof exp === 'number' && exp % 1 === 0)) {
          return NaN;
        }
        // If the value is negative...
        if (value < 0) {
          return -cookedDecimalAdjust(type, -value, exp);
        }
        // Shift
        value = value.toString().split('e');
        value = Math[type](+(value[0] + 'e' + (value[1] ? (+value[1] - exp) : -exp)));
        // Shift back
        value = value.toString().split('e');
        return +(value[0] + 'e' + (value[1] ? (+value[1] + exp) : exp));
    }
}

if ( !Math.round10 ) {
    Math.round10 = function(value, exp) {
        var percent = cookedDecimalAdjust('round', value, exp);
        return percent;
    };
}

var cooked_recipe_migrate_counter = 0;
var progressIterations = 0;

// Recipes in one request; the server handles at most 10.
var cooked_batch_size = 10;

// Stops a migration or import: shows why, and the button to run it again.
function cooked_batch_stopped(block, message, count, total_recipes) {
    block.find('.cooked-progress, .cooked-progress-text').removeClass('cooked-active');
    block.find('.cooked-batch-errors').text(message.replace('%1$s', count).replace('%2$s', total_recipes)).show();
    block.find('input[type="button"]').removeClass('disabled').attr('disabled', false).show();
}

// WordPress answers "0" when a request is not handled.
function cooked_is_batch_result(result) {
    return !!result && Array.isArray(result.remaining);
}

function cooked_batch_completed(block) {
    block.find('.cooked-progress, .cooked-progress-text, input[type="button"]').hide();
    block.find('h3, p:nth-child(2), ul.cooked-admin-ul, .cooked-import-note').hide();
    block.find('.cooked-batch-completed').addClass('cooked-active');
}

function cooked_migrate_recipes(block, recipe_ids, total_recipes, total_failed) {
    var progress_percent = 0;
    var batch = recipe_ids.slice( 0, cooked_batch_size );
    var later_batches = recipe_ids.slice( cooked_batch_size );
    var stopped = function() {
        cooked_batch_stopped( block, cooked_admin_functions_js_vars.i18n_migration_stopped, total_recipes - recipe_ids.length, total_recipes );
    };

    if (total_recipes > 0) {
        var progress = block.find( '.cooked-progress' );
        var progress_bar = progress.find( '.cooked-progress-bar' );
        var progress_text = block.find( '.cooked-progress-text' );

        if ( !progress.hasClass('cooked-active') ) {
            progress.addClass('cooked-active');
            progress_text.addClass('cooked-active');
            progress_bar.css( { "width" : "0%" } );
        }

        var ajax__bulk_migrate_recipes = jQuery.post(
            cooked_admin_functions_js_vars.ajax_url,
            {
                action: 'cooked_migrate_recipes',
                recipe_ids: JSON.stringify( batch ),
                more: later_batches.length ? 1 : 0,
                nonce: cooked_admin_functions_js_vars.cooked_migrate_nonce
            },
            function( result ) {
                if ( !cooked_is_batch_result( result ) ) {
                    stopped();
                    return;
                }

                total_failed += result.failed;
                var remaining = result.remaining.concat( later_batches );

                if ( remaining.length ){
                    var leftover_recipes = remaining.length;

                    cooked_recipe_migrate_counter = total_recipes - leftover_recipes;

                    var formattedTotal = total_recipes;
                    formattedTotal.toLocaleString();

                    var formattedComplete = cooked_recipe_migrate_counter;
                    formattedComplete.toLocaleString();

                    progress_percent = Math.round10( ( cooked_recipe_migrate_counter / total_recipes ) * 100, -1 );
                    if ( progress_percent < 2 ) { progress_percent = 2; }
                    progress_bar.css( { "width" : progress_percent + "%" } );

                    var remainingProgress = 100 - progress_percent;
                    var estimatedCompletionTime = Math.round( ( remainingProgress / progress_percent ) * progressIterations );
                    var estimatedHours, estimatedMinutes;
                    progressIterations += 1;

                    if ( progress_percent < 100 && progress_percent > 3 && isFinite( estimatedCompletionTime ) ) {
                        estimatedHours = Math.floor(estimatedCompletionTime / 3600);
                        estimatedMinutes = Math.floor((estimatedCompletionTime / 60) % 60);
                        if ( estimatedHours >= 1 ){
                            progress_text.html( formattedComplete + " / " + formattedTotal + "<strong style='display:inline-block; float:right;'>" + estimatedHours + " " + cooked_admin_functions_js_vars.i18n_hrs + ", " + estimatedMinutes + " " + cooked_admin_functions_js_vars.i18n_mins + " " + cooked_admin_functions_js_vars.i18n_remaining + "</strong>" );
                        } else if ( estimatedMinutes >= 1 ){
                            progress_text.html( formattedComplete + " / " + formattedTotal + "<strong style='display:inline-block; float:right;'>" + estimatedMinutes + " " + cooked_admin_functions_js_vars.i18n_mins + " " + cooked_admin_functions_js_vars.i18n_remaining + "</strong>" );
                        } else {
                            progress_text.text( formattedComplete + " / " + formattedTotal );
                        }

                    } else {
                        progress_text.text( formattedComplete + " / " + formattedTotal );
                    }

                    cooked_migrate_recipes( block, remaining, total_recipes, total_failed );
                } else if ( total_failed ) {
                    cooked_batch_stopped( block, cooked_admin_functions_js_vars.i18n_migration_incomplete, total_failed, total_recipes );
                } else {
                    cooked_batch_completed( block );
                }
            },
            'json'
        ).fail( stopped );
    }
}


// Lists imported ingredients whose amount is a range, after those of the earlier batches.
function cooked_import_warnings(container, warnings) {
    if (!warnings || !warnings.length) {
        return;
    }
    if (!container.children().length) {
        container.append(jQuery('<p>').text(cooked_admin_functions_js_vars.i18n_import_ranges), '<ul>');
    }
    warnings.forEach(function(warning) {
        container.children('ul').append(jQuery('<li>').text(warning));
    });
    container.show();
}

// Update Posts: lists the posts that show another plugin's recipes, and replaces them in the selected ones.
function cooked_update_posts(block) {
    var $ = jQuery,
        vars = cooked_admin_functions_js_vars,
        find = block.find('.cooked-find-posts'),
        replace = block.find('.cooked-replace-posts'),
        all = block.find('.cooked-update-posts-all'),
        list = block.find('.cooked-update-posts-list'),
        results = block.find('.cooked-update-posts-results'),
        status = block.find('.cooked-update-posts-status');

    function boxes() {
        return list.find('input:enabled');
    }

    function busy(is_busy) {
        find.add(replace).prop('disabled', is_busy);
    }

    function post_row(post) {
        var row = $('<li>').attr('data-post-id', post.id),
            label = $('<label>').appendTo(row);

        $('<input type="checkbox">').val(post.id).prop({ checked: post.count > 0, disabled: !post.count }).appendTo(label);
        label.append(document.createTextNode(' ' + post.title));
        $('<span class="cooked-update-posts-result">').text(post.count ? vars.i18n_posts_to_replace.replace('%s', post.count) : vars.i18n_posts_unchanged).appendTo(row);
        if (post.link) {
            $('<a target="_blank">').attr({ href: post.link, 'aria-label': vars.i18n_edit_post.replace('%s', post.title) }).text(vars.i18n_edit).appendTo(row);
        }
        post.notes.forEach(function(note) {
            $('<p class="cooked-update-posts-note">').text(note).appendTo(row);
        });

        return row;
    }

    find.on('click', function() {
        busy(true);
        results.hide();
        status.text(vars.i18n_posts_searching);

        $.post(vars.ajax_url, { action: 'cooked_find_recipe_posts', nonce: vars.cooked_import_recipes_nonce }, null, 'json').done(function(response) {
            if (!response || !response.success) {
                status.text(vars.i18n_posts_failed);
                return;
            }

            status.text(response.data.length ? vars.i18n_posts_found.replace('%s', response.data.length) : vars.i18n_posts_none);
            list.empty().append(response.data.map(post_row));
            all.prop({ checked: boxes().length > 0, disabled: !boxes().length });
            results.toggle(response.data.length > 0);
        }).fail(function() {
            status.text(vars.i18n_posts_failed);
        }).always(function() {
            busy(false);
            replace.prop('disabled', !boxes().length);
        });
    });

    all.on('change', function() {
        boxes().prop('checked', this.checked);
    });

    list.on('change', 'input', function() {
        all.prop('checked', !boxes().not(':checked').length);
    });

    replace.on('click', function() {
        var post_ids = boxes().filter(':checked').map(function() { return Number(this.value); }).get(),
            total = post_ids.length,
            updated = 0;

        if (!total) {
            status.text(vars.i18n_posts_select);
            return;
        }

        function finish(message) {
            status.text(message.replace('%1$s', updated).replace('%2$s', total));
            busy(false);
            replace.add(all).prop('disabled', !boxes().length);
        }

        function next_batch() {
            var batch = post_ids.splice(0, cooked_batch_size);
            if (!batch.length) {
                finish(vars.i18n_posts_progress);
                return;
            }

            $.post(vars.ajax_url, { action: 'cooked_replace_in_posts', post_ids: JSON.stringify(batch), nonce: vars.cooked_import_recipes_nonce }, null, 'json').done(function(response) {
                if (!response || !response.success) {
                    finish(vars.i18n_posts_stopped);
                    return;
                }

                response.data.forEach(function(result) {
                    var row = list.children('[data-post-id="' + result.id + '"]');
                    row.toggleClass('is-replaced', !result.error);
                    row.find('.cooked-update-posts-result').text(result.error || vars.i18n_posts_replaced);
                    if (!result.error) {
                        updated += 1;
                        row.find('input').prop({ checked: false, disabled: true });
                    }
                });
                status.text(vars.i18n_posts_progress.replace('%1$s', updated).replace('%2$s', total));
                next_batch();
            }).fail(function() {
                finish(vars.i18n_posts_stopped);
            });
        }

        busy(true);
        next_batch();
    });
}

function cooked_import_recipes(block, recipe_ids, total_recipes, import_type, total_failed) {
    var progress_percent = 0;
    var batch = recipe_ids.slice( 0, cooked_batch_size );
    var later_batches = recipe_ids.slice( cooked_batch_size );
    var stopped = function() {
        cooked_batch_stopped( block, cooked_admin_functions_js_vars.i18n_import_stopped, total_recipes - recipe_ids.length, total_recipes );
    };

    if (total_recipes > 0) {
        var progress = block.find( '.cooked-progress' );
        var progress_bar = progress.find( '.cooked-progress-bar' );
        var progress_text = block.find( '.cooked-progress-text' );

        if (!progress.hasClass('cooked-active')) {
            progress.addClass('cooked-active');
            progress_text.addClass('cooked-active');
            progress_bar.css( { "width" : "0%" } );
        }

        var ajax__bulk_migrate_recipes = jQuery.post(
            cooked_admin_functions_js_vars.ajax_url,
            {
                action: 'cooked_import_recipes',
                recipe_ids: JSON.stringify(batch),
                more: later_batches.length ? 1 : 0,
                import_type: import_type,
                failed: total_failed,
                nonce: cooked_admin_functions_js_vars.cooked_import_recipes_nonce
            },
            function (result) {
                if ( !cooked_is_batch_result( result ) ) {
                    stopped();
                    return;
                }

                total_failed += result.failed;
                cooked_import_warnings( block.find( '.cooked-import-warnings' ), result.warnings );
                var remaining = result.remaining.concat( later_batches );

                if (remaining.length) {
                    var leftover_recipes = remaining.length;

                    cooked_recipe_migrate_counter = total_recipes - leftover_recipes;

                    var formattedTotal = total_recipes;
                    formattedTotal.toLocaleString();

                    var formattedComplete = cooked_recipe_migrate_counter;
                    formattedComplete.toLocaleString();

                    progress_percent = Math.round10( ( cooked_recipe_migrate_counter / total_recipes ) * 100, -1 );
                    if ( progress_percent < 2 ) { progress_percent = 2; }
                    progress_bar.css({ "width" : progress_percent + "%" });

                    var remainingProgress = 100 - progress_percent;
                    var estimatedCompletionTime = Math.round( ( remainingProgress / progress_percent ) * progressIterations );
                    var estimatedHours, estimatedMinutes;
                    progressIterations += 1;

                    if ( progress_percent < 100 && progress_percent > 3 && isFinite( estimatedCompletionTime ) ) {
                        estimatedHours = Math.floor(estimatedCompletionTime / 3600);
                        estimatedMinutes = Math.floor((estimatedCompletionTime / 60) % 60);
                        if ( estimatedHours >= 1 ) {
                            progress_text.html( formattedComplete + " / " + formattedTotal + "<strong style='display:inline-block; float:right;'>" + estimatedHours + " " + cooked_admin_functions_js_vars.i18n_hrs + ", " + estimatedMinutes + " " + cooked_admin_functions_js_vars.i18n_mins + " " + cooked_admin_functions_js_vars.i18n_remaining + "</strong>" );
                        } else if ( estimatedMinutes >= 1 ) {
                            progress_text.html( formattedComplete + " / " + formattedTotal + "<strong style='display:inline-block; float:right;'>" + estimatedMinutes + " " + cooked_admin_functions_js_vars.i18n_mins + " " + cooked_admin_functions_js_vars.i18n_remaining + "</strong>" );
                        } else {
                            progress_text.text( formattedComplete + " / " + formattedTotal );
                        }

                    } else {
                        progress_text.text( formattedComplete + " / " + formattedTotal );
                    }

                    cooked_import_recipes( block, remaining, total_recipes, import_type, total_failed );
                } else if ( total_failed ) {
                    cooked_batch_stopped( block, cooked_admin_functions_js_vars.i18n_import_incomplete, total_failed, total_recipes );
                } else {
                    cooked_batch_completed( block );
                }
            },
            'json'
        ).fail( stopped );
    }
}
