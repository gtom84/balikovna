jQuery(document).ready(function ($) {
    $('#sfcp-test-connection').on('click', function () {
        var $btn = $(this);
        var $result = $('#sfcp-test-result');

        $btn.prop('disabled', true);
        $result.text(sfcpAdmin.testing);

        $.post(
            sfcpAdmin.ajax_url,
            {
                action: 'sfcp_test_connection',
                _wpnonce: sfcpAdmin.nonce
            },
            function (response) {
                $btn.prop('disabled', false);

                if (response.success) {
                    $result.html('<span style="color:green">' + response.data + '</span>');
                } else {
                    $result.html('<span style="color:red">' + response.data + '</span>');
                }
            }
        );
    });
});