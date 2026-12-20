<?php
// Error modal component script (#errorModal).
// Include after jQuery, Bootstrap and components/errorModal/modal.php.
//
// Public functions:
//   showErrorModal(message) - fill the modal from a server message and open it
//
// Messages come as "Cannot post to SQL. A: x; B: y" (pre-post checks) or
// "2 record(s) failed to post:<br>A: x<br>B: y" (SQL results): the lead-in becomes the
// summary line under the title, every other part one list item.
?>
<script type="text/javascript">
(function ($) {
    // Guard against the component being included twice on a page
    if (window.showErrorModal) {
        return;
    }

    var SQL_PREFIX = 'Cannot post to SQL. ';

    function showErrorModal(message) {
        var lines = String(message).split(/<br\s*\/?>|; /).map(function (line) {
            // SQL result lines are HTML-escaped by the server; shown as text here
            return line.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&').trim();
        }).filter(function (line) {
            return line !== '';
        });

        var summary = '';
        if (lines.length > 0 && lines[0].indexOf(SQL_PREFIX) === 0) {
            summary = SQL_PREFIX.trim();
            lines[0] = lines[0].substring(SQL_PREFIX.length);
        } else if (lines.length > 1 && lines[0].slice(-1) === ':') {
            summary = lines.shift().slice(0, -1);
        }

        $('#errorSummary').text(summary).toggle(summary !== '');
        var errorList = $('#errorModal').find('#errorList');
        errorList.empty();
        lines.forEach(function (line) {
            errorList.append($('<li>').text(line));
        });

        // Closing a stacked modal unlocks the page in Bootstrap 5: lock it again while the modal under it is still open
        $('#errorModal').off('hidden.bs.modal.stack').one('hidden.bs.modal.stack', function () {
            if ($('.modal.show').length > 0) {
                $('body').addClass('modal-open').css('overflow', 'hidden');
            }
        });
        $('#errorModal').modal('show');
    }

    window.showErrorModal = showErrorModal;
})(jQuery);
</script>
