// assets/js/cps-checkout.js
(function ($) {
    'use strict';

    var updateTimer = null; 

    // Target fields that should become read-only when Balíkovna box is selected
    var addressFields = [
        '#shipping_address_1',
        '#shipping_address_2',
        '#shipping_city',
        '#shipping_postcode'
    ];

    function getSavedCheckboxState() {
        return $('body').data('cps-balikovna-checkbox-state');
    }

    function setSavedCheckboxState(val) {
        $('body').data('cps-balikovna-checkbox-state', val);
    }

    function isBalikovnaSelected() {
        var val = $('input[name^="shipping_method"]:checked').val();
        return val && (val === cpsBalikovna.methodId || val.indexOf(cpsBalikovna.methodId + ':') === 0);
    }

    function scheduleCheckoutUpdate() {
        clearTimeout(updateTimer);
        updateTimer = setTimeout(function () {
            $(document.body).trigger('update_checkout');
        }, 300);
    }

    function handleBalikovnaVisibility() {
        if (isBalikovnaSelected()) {
            if (getSavedCheckboxState() === undefined) {
                setSavedCheckboxState($('#ship-to-different-address-checkbox').is(':checked'));
            }

            $('#cps_balikovna_container').show();

            if (!$('#ship-to-different-address-checkbox').is(':checked')) {
                $('#ship-to-different-address-checkbox').prop('checked', true).trigger('change');
            }

            // Lock the address fields so the user relies strictly on the widget data
            $(addressFields.join(', ')).each(function () {
                $(this).prop('readonly', true);
                $(this).closest('.form-row').addClass('cps-locked-field').css('opacity', '0.65');
            });

        } else {
            $('#cps_balikovna_point_id').val('');
            $('#cps_balikovna_selected').empty();
            $('#cps_balikovna_container').hide();

            var saved = getSavedCheckboxState();
            if (saved !== undefined) {
                $('#ship-to-different-address-checkbox')
                    .prop('checked', saved)
                    .trigger('change');
                setSavedCheckboxState(undefined); 
            }

            // Re-enable input capabilities if the customer reverts to standard shipping
            $(addressFields.join(', ')).each(function () {
                $(this).prop('readonly', false);
                $(this).closest('.form-row').removeClass('cps-locked-field').css('opacity', '1');
            });
        }
    }

    $(document.body).on('updated_checkout', handleBalikovnaVisibility);
    $(document.body).on('change', 'input[name^="shipping_method"]', handleBalikovnaVisibility);

    handleBalikovnaVisibility();

    window.addEventListener('message', function (event) {
        if (event.origin !== cpsBalikovna.pickerOrigin) return;
        if (typeof event.data !== 'object' || event.data.message !== 'pickerResult') return;

        var point = event.data.point;
        if (!point) return;

        var required = cpsBalikovna.requiredFields;
        for (var i = 0; i < required.length; i++) {
            if (point[required[i]] === undefined || point[required[i]] === null) {
                console.warn('CPS Balikovna: missing expected field in picker result:', required[i]);
                return;
            }
        }

        var previous = $('#cps_balikovna_point_id').val();

        // These jQuery modifications bypass the HTML 'readonly' constraint perfectly
        $('#shipping_company').val('');
        $('#shipping_address_1').val(point.name + ', ' + point.address);
        $('#shipping_city').val(point.municipality_name);
        $('#shipping_postcode').val(point.zip);

        if (!$('#shipping_first_name').val()) $('#shipping_first_name').val($('#billing_first_name').val());
        if (!$('#shipping_last_name').val())  $('#shipping_last_name').val($('#billing_last_name').val());

        var $feedback = $('<div>');
        $feedback
            .append($('<strong>').text(cpsBalikovna.labelSelected))
            .append($('<br>'))
            .append(document.createTextNode(point.name))
            .append($('<br>'))
            .append(document.createTextNode(
                point.address + ', ' + point.zip + ' ' + point.municipality_name
            ));
        $('#cps_balikovna_selected').empty().append($feedback);

        $('#cps_balikovna_point_id').val(point.id);

        if (previous !== point.id) {
            scheduleCheckoutUpdate();
        }
    });

}(jQuery));