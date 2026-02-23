(function($) {
    'use strict';

    $(document).ready(function() {
        initProviderToggle();
        initGenerateKey();
        initCopyButtons();
        initClearLogs();
        initDismissErrors();
        initTestWebhook();
        initHelpProviderTabs();
        initBounceReport();
    });


    function initProviderToggle() {
        $(document).on('change', '#mfx_reply_provider', function() {
            var selected = $(this).val();

            $('.mfx-provider-settings').hide();

            $('.mfx-provider-settings[data-provider="' + selected + '"]').show();
        });
    }

    function initGenerateKey() {
        $('#mfx-generate-key').on('click', function() {
            var $button = $(this);
            var $input = $('#mfx_reply_secret_key');

            $button.prop('disabled', true).text('Generating...');

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_generate_key',
                    nonce: mfxReplyAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $input.val(response.data.key);
                        $input.trigger('change');
                    } else {
                        alert(mfxReplyAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(mfxReplyAdmin.strings.error);
                },
                complete: function() {
                    $button.prop('disabled', false).text('Generate New Key');
                }
            });
        });
    }

    function initCopyButtons() {
        $(document).on('click', '.mfx-copy-btn', function() {
            var $button = $(this);
            var targetSelector = $button.data('clipboard-target');
            var $target = $(targetSelector);
            var text = $.trim($target.text());

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    showCopied($button);
                }).catch(function() {
                    fallbackCopy(text, $button);
                });
            } else {
                fallbackCopy(text, $button);
            }
        });
    }

    function showCopied($button) {
        var originalText = $button.text();
        $button.addClass('copied').text(mfxReplyAdmin.strings.copied);
        setTimeout(function() {
            $button.removeClass('copied').text(originalText);
        }, 2000);
    }

    function fallbackCopy(text, $button) {
        var $temp = $('<textarea>');
        $('body').append($temp);
        $temp.val(text).select();

        try {
            document.execCommand('copy');
            showCopied($button);
        } catch (err) {
            alert('Copy failed. Please copy manually.');
        }

        $temp.remove();
    }

    function initClearLogs() {
        $('#mfx-clear-logs').on('click', function() {
            if (!confirm(mfxReplyAdmin.strings.confirmClearLogs)) {
                return;
            }

            var $button = $(this);
            $button.prop('disabled', true).text('Clearing...');

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_clear_logs',
                    nonce: mfxReplyAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        window.location.reload();
                    } else {
                        alert(mfxReplyAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(mfxReplyAdmin.strings.error);
                },
                complete: function() {
                    $button.prop('disabled', false).text('Clear All Logs');
                }
            });
        });
    }

    function initDismissErrors() {
        $('.mfx-dismiss-errors').on('click', function() {
            var $notice = $(this).closest('.mfx-reply-error-notice');

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_dismiss_notice',
                    nonce: mfxReplyAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $notice.fadeOut(300, function() {
                            $(this).remove();
                        });
                    }
                }
            });
        });
    }

    function initTestWebhook() {
        $('#mfx-test-webhook').on('click', function() {
            var $button = $(this);
            var $result = $('#mfx-webhook-test-result');

            $button.prop('disabled', true).text('Testing...');
            $result.html('').hide();

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_test_webhook',
                    nonce: mfxReplyAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $result.html('<span class="dashicons dashicons-yes"></span> ' + response.data.message)
                            .addClass('mfx-test-success')
                            .removeClass('mfx-test-error')
                            .fadeIn();
                    } else {
                        $result.html('<span class="dashicons dashicons-no"></span> ' + response.data)
                            .addClass('mfx-test-error')
                            .removeClass('mfx-test-success')
                            .fadeIn();
                    }
                },
                error: function() {
                    $result.html('<span class="dashicons dashicons-no"></span> ' + mfxReplyAdmin.strings.error)
                        .addClass('mfx-test-error')
                        .removeClass('mfx-test-success')
                        .fadeIn();
                },
                complete: function() {
                    $button.prop('disabled', false).text('Test Webhook');
                }
            });
        });
    }

    function initHelpProviderTabs() {
        $('.mfx-help-provider-tab').on('click', function() {
            var $button = $(this);
            var provider = $button.data('provider');

            $('.mfx-help-provider-tab').removeClass('button-primary');
            $button.addClass('button-primary');

            $('.mfx-help-provider-content').hide();
            $('.mfx-help-provider-content[data-provider="' + provider + '"]').show();
        });
    }

    function initBounceReport() {
        $('#mfx-export-bounces').on('click', function() {
            var $button = $(this);
            $button.prop('disabled', true).text('Exporting...');

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_export_bounces',
                    nonce: mfxReplyAdmin.nonce
                },
                success: function(response) {
                    if (response.success && response.data.rows) {
                        var csv = response.data.rows.map(function(row) {
                            return row.map(function(cell) {
                                return '"' + String(cell).replace(/"/g, '""') + '"';
                            }).join(',');
                        }).join('\n');

                        var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                        var url = URL.createObjectURL(blob);
                        var link = document.createElement('a');
                        link.setAttribute('href', url);
                        link.setAttribute('download', 'bounced-users-' + new Date().toISOString().slice(0, 10) + '.csv');
                        link.style.display = 'none';
                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);
                        URL.revokeObjectURL(url);
                    } else {
                        alert(mfxReplyAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(mfxReplyAdmin.strings.error);
                },
                complete: function() {
                    $button.prop('disabled', false).text('Export CSV');
                }
            });
        });

        $(document).on('click', '.mfx-clear-bounce', function() {
            var $button = $(this);
            var $row = $button.closest('tr');
            var userId = $button.data('user-id');

            $button.prop('disabled', true).text('Clearing...');

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_clear_bounce',
                    nonce: mfxReplyAdmin.nonce,
                    user_id: userId
                },
                success: function(response) {
                    if (response.success) {
                        $row.fadeOut(300, function() {
                            $(this).remove();
                            updateBounceCount();
                        });
                    } else {
                        alert(mfxReplyAdmin.strings.error);
                        $button.prop('disabled', false).text('Clear');
                    }
                },
                error: function() {
                    alert(mfxReplyAdmin.strings.error);
                    $button.prop('disabled', false).text('Clear');
                }
            });
        });

        $('#mfx-clear-all-bounces').on('click', function() {
            if (!confirm('Are you sure you want to clear all bounce statuses?')) {
                return;
            }

            var $button = $(this);
            $button.prop('disabled', true).text('Clearing...');

            $.ajax({
                url: mfxReplyAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'mfx_reply_clear_all_bounces',
                    nonce: mfxReplyAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('#mfx-bounce-table tbody').empty();
                        updateBounceCount();
                    } else {
                        alert(mfxReplyAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(mfxReplyAdmin.strings.error);
                },
                complete: function() {
                    $button.prop('disabled', false).text('Clear All Bounces');
                }
            });
        });
    }

    function updateBounceCount() {
        var remaining = $('#mfx-bounce-table tbody tr').length;
        $('.mfx-bounce-report > p').first().text(remaining + ' bounced user(s) found.');

        if (remaining === 0) {
            $('#mfx-bounce-table').hide();
            $('.mfx-bounce-toolbar').hide();
        }
    }

})(jQuery);
