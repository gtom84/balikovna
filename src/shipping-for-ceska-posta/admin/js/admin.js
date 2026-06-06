/**
 * Česká Pošta Shipping - Admin JS
 */
(function($) {
    'use strict';

    $(document).ready(function() {

        /**
         * Submit parcel to Česká Pošta.
         */
        $(document).on('click', '.sfcp-submit-parcel', function(e) {
            e.preventDefault();

            var $btn = $(this);
            var orderId = $btn.data('order-id');
            var $container = $btn.closest('.sfcp-metabox-content');
            var $result = $container.find('.sfcp-submit-result');

            if (!confirm(sfcp_ajax.strings.confirm)) {
                return;
            }

            var prefix = $container.find('.sfcp-prefix-select').val();
            var weight = $container.find('.sfcp-weight-input').val();
            var cod = $container.find('.sfcp-cod-input').val() || 0;

            $btn.prop('disabled', true);
            $result.removeClass('success error').addClass('loading').show().text(sfcp_ajax.strings.submitting);

            $.post(sfcp_ajax.ajax_url, {
                action: 'sfcp_submit_parcel',
                _wpnonce: sfcp_ajax.nonce,
                order_id: orderId,
                prefix: prefix,
                weight: weight,
                cod: cod
            }, function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    var html = response.data.message;
                    if (response.data.debug_request || response.data.debug_response) {
                        html += renderDebug(response.data.debug_request, response.data.debug_response);
                    }
                    $result.removeClass('loading error').addClass('success').html(html);
                    // Reload metabox after 3s to show new state
                    setTimeout(function() {
                        location.reload();
                    }, 3000);
                } else {
                    var errData = response.data;
                    var html = '';
                    if (typeof errData === 'object' && errData.message) {
                        html = escapeHtml(errData.message);
                        if (errData.request || errData.response) {
                            html += renderDebug(errData.request, errData.response);
                        }
                    } else {
                        html = escapeHtml(errData);
                    }
                    $result.removeClass('loading success').addClass('error').html(html);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $result.removeClass('loading success').addClass('error').text(sfcp_ajax.strings.error);
            });
        });

        /**
         * Check parcel status.
         */
        $(document).on('click', '.sfcp-check-status', function(e) {
            e.preventDefault();

            var $btn = $(this);
            var orderId = $btn.data('order-id');
            var $detail = $('#sfcp-status-detail-' + orderId);

            $btn.prop('disabled', true);
            $detail.removeClass('success error').addClass('loading').show().text(sfcp_ajax.strings.checking);

            $.post(sfcp_ajax.ajax_url, {
                action: 'sfcp_check_status',
                _wpnonce: sfcp_ajax.nonce,
                order_id: orderId
            }, function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    var data = response.data;
                    var html = '<strong>' + data.current_status + '</strong>';

                    if (data.statuses && data.statuses.length > 0) {
                        html += '<div class="sfcp-status-history"><table>';
                        html += '<tr><th>Datum</th><th>Stav</th><th>Místo</th></tr>';
                        for (var i = data.statuses.length - 1; i >= 0; i--) {
                            var s = data.statuses[i];
                            html += '<tr><td>' + escapeHtml(s.date) + '</td><td>' + escapeHtml(s.text) + '</td><td>' + escapeHtml(s.name) + '</td></tr>';
                        }
                        html += '</table></div>';
                    }

                    $detail.removeClass('loading error').addClass('success').html(html);
                } else {
                    $detail.removeClass('loading success').addClass('error').text(response.data);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $detail.removeClass('loading success').addClass('error').text(sfcp_ajax.strings.error);
            });
        });

        /**
         * Print label.
         */
        $(document).on('click', '.sfcp-print-label', function(e) {
            e.preventDefault();

            var $btn = $(this);
            var orderId = $btn.data('order-id');

            $btn.prop('disabled', true).text(sfcp_ajax.strings.printing);

            $.post(sfcp_ajax.ajax_url, {
                action: 'sfcp_print_label',
                _wpnonce: sfcp_ajax.nonce,
                order_id: orderId
            }, function(response) {
                $btn.prop('disabled', false).text($btn.data('original-text') || 'Print Label');
                if (response.success && response.data.pdf_base64) {
                    // Open PDF in new tab
                    var pdfData = atob(response.data.pdf_base64);
                    var bytes = new Uint8Array(pdfData.length);
                    for (var i = 0; i < pdfData.length; i++) {
                        bytes[i] = pdfData.charCodeAt(i);
                    }
                    var blob = new Blob([bytes], { type: 'application/pdf' });
                    var url = URL.createObjectURL(blob);
                    window.open(url, '_blank');
                } else {
                    alert(response.data || sfcp_ajax.strings.error);
                }
            }).fail(function() {
                $btn.prop('disabled', false).text($btn.data('original-text') || 'Print Label');
                alert(sfcp_ajax.strings.error);
            });
        });

        /**
         * Reset/delete failed shipment.
         */
        $(document).on('click', '.sfcp-reset-shipment', function(e) {
            e.preventDefault();

            var $btn = $(this);
            var orderId = $btn.data('order-id');

            if (!confirm('Delete this shipment record and allow resubmission?')) {
                return;
            }

            $btn.prop('disabled', true);

            $.post(sfcp_ajax.ajax_url, {
                action: 'sfcp_reset_shipment',
                _wpnonce: sfcp_ajax.nonce,
                order_id: orderId
            }, function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data || sfcp_ajax.strings.error);
                    $btn.prop('disabled', false);
                }
            }).fail(function() {
                alert(sfcp_ajax.strings.error);
                $btn.prop('disabled', false);
            });
        });

        // Store original button texts
        $('.sfcp-print-label').each(function() {
            $(this).data('original-text', $(this).text());
        });

        /**
         * Utility: escape HTML.
         */
        function escapeHtml(text) {
            if (!text) return '';
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(text));
            return div.innerHTML;
        }

        /**
         * Utility: render debug request/response as collapsible JSON.
         */
        function renderDebug(request, response) {
            var html = '<div class="sfcp-debug-output" style="margin-top:10px;font-size:11px;">';
            if (request) {
                html += '<details><summary style="cursor:pointer;font-weight:bold;">📤 Request JSON</summary>';
                html += '<pre style="background:#f0f0f0;padding:8px;overflow:auto;max-height:300px;white-space:pre-wrap;word-break:break-all;">' + escapeHtml(JSON.stringify(request, null, 2)) + '</pre>';
                html += '</details>';
            }
            if (response) {
                html += '<details open><summary style="cursor:pointer;font-weight:bold;">📥 Response JSON</summary>';
                html += '<pre style="background:#f0f0f0;padding:8px;overflow:auto;max-height:300px;white-space:pre-wrap;word-break:break-all;">' + escapeHtml(JSON.stringify(response, null, 2)) + '</pre>';
                html += '</details>';
            }
            html += '</div>';
            return html;
        }
    });

})(jQuery);
