<?php
// Transfer to port info modal component script (#trxPortModal).
// Include after jQuery and components/trxPortModal/modal.php.
//
// Public functions:
//   initTrxPortModal({ onSaved: function(obj){} })  - page decides what happens after a save
//   openTrxPort(id, isContainer)                    - load a weighing's port info and open the modal
//                                                     (isContainer 'Y' = Weight_Container record)
?>
<script type="text/javascript">
(function ($) {
    // Guard against the component being included twice on a page
    if (window.initTrxPortModal) {
        return;
    }

    var WEIGHING_URL = 'php/modules/weighing/index.php';
    var settings = { onSaved: null };

    $(function () {
        inModal('.select2').select2({
            allowClear: true,
            placeholder: 'Please Select',
            width: '100%',
            dropdownParent: $('#trxPortModal')
        });
        inModal('.select2-selection--single').css({ 'padding-top': '4px', 'padding-bottom': '4px', 'height': 'auto' });
        inModal('.select2-selection__arrow').css({ 'padding-top': '33px', 'height': 'auto' });

        inModal('#submitTrxPort').on('click', function(){
            saveTrxPort();
        });
    });

    function initTrxPortModal(options) {
        settings = $.extend(settings, options || {});
    }

    function openTrxPort(id, isContainer) {
        inModal('#trxPortForm')[0].reset();
        inModal('#trxPortId').val(id);
        inModal('#trxPortIsContainer').val(isContainer === 'Y' ? 'Y' : 'N');

        $.post(WEIGHING_URL, { id: id, isContainer: isContainer, action: 'trxPort', trxPortAction: 'get' }, function(data){
            var obj = JSON.parse(data);

            if (obj.status === 'success'){
                // SP quantity starts as our nett weight until it is saved
                inModal('#portSpQty').val(obj.message.port_sp_qty || obj.message.nett_weight1);
                inModal('#portRefNo').val(obj.message.port_ref_no);
                fillLocations('#portFromLocation', obj.message.locations, obj.message.port_from_location);
                fillLocations('#portLocation', obj.message.locations, obj.message.port_location);
                inModal('#portNoLocations').toggle(obj.message.locations.length === 0);
                $('#trxPortModal').modal('show');
            }
            else {
                notify('#failBtn', obj.message);
            }
        });
    }

    // Locations of the weighing's company that are in SQL. A saved value no longer in SQL stays selectable, so it is not lost
    function fillLocations(selector, locations, current) {
        var select = inModal(selector).empty().append(new Option('', ''));
        var found = false;

        $.each(locations, function(i, location){
            var text = location.location_code;
            if (location.location_name !== location.location_code) {
                text += ' - ' + location.location_name;
            }
            select.append(new Option(text, location.location_code));
            if (location.location_code === current) {
                found = true;
            }
        });

        if (current && !found) {
            select.append(new Option(current, current));
        }
        select.val(current).trigger('change');
    }

    function saveTrxPort() {
        $('#spinnerLoading').show();

        $.post(WEIGHING_URL, inModal('#trxPortForm').serialize() + '&action=trxPort&trxPortAction=save', function(data){
            var obj = JSON.parse(data);
            $('#spinnerLoading').hide();

            if (obj.status === 'success'){
                // Let the including page refresh its own table
                if (typeof settings.onSaved === 'function') {
                    settings.onSaved(obj);
                }
                $('#trxPortModal').modal('hide');
                notify('#successBtn', obj.message);
            }
            else {
                notify('#failBtn', obj.message);
            }
        });
    }

    // Find elements inside the transfer to port modal
    function inModal(selector) {
        return $('#trxPortModal').find(selector);
    }

    // Legacy toast triggers
    function notify(button, message) {
        $(button).attr('data-toast-text', message);
        $(button).click();
    }

    window.initTrxPortModal = initTrxPortModal;
    window.openTrxPort = openTrxPort;
})(jQuery);
</script>
