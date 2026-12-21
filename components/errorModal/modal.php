<?php
// Error modal component markup (#errorModal): a list of errors, e.g. a failed Post to SQL.
// Script: components/errorModal/script.php
// Can open over another modal (e.g. a Post to SQL picker): it then sits on top and blurs the modal under it.
?>
<style>
    /* A modal opened over another: its backdrop goes above the first modal and blurs it;
       Bootstrap 5 puts every backdrop on the same layer */
    .modal-backdrop.show ~ .modal-backdrop { z-index: 1060; backdrop-filter: blur(4px); }
    .modal-backdrop.show ~ .modal-backdrop.show { opacity: 1; background-color: rgba(20, 22, 35, 0.55); }
    #errorModal { z-index: 1065; }
</style>
<div class="modal fade" id="errorModal" tabindex="-1" aria-labelledby="errorModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 560px;">
        <div class="modal-content shadow-lg">
            <div class="modal-header border-bottom gap-3">
                <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title rounded-circle bg-soft-danger text-danger fs-4"><i class="ri-error-warning-line"></i></span>
                </div>
                <div class="flex-grow-1">
                    <h5 class="modal-title mb-0" id="errorModalTitle"><?=$languageArray['error_log_code'][$language]?></h5>
                    <div class="text-muted" id="errorSummary"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <ol id="errorList" class="text-danger mb-0" style="padding-left: 20px; line-height: 1.7;"></ol>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button>
            </div>
        </div>
    </div>
</div>
