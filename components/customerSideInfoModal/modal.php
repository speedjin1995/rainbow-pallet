<?php
// Customer side info modal component markup (#customerSideInfoModal).
// Script: components/customerSideInfoModal/script.php
?>
<div class="modal fade" id="customerSideInfoModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form role="form" id="customerSideInfoForm">
                <div class="modal-header">
                    <h5 class="modal-title"><?=$languageArray['fill_in_customer_side_info_code'][$language]?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row gx-3 gy-2">
                        <div class="col-md-6">
                            <label for="custSideDoNo" class="form-label mb-1"><?=$languageArray['customer_side_do_no_code'][$language]?></label>
                            <input type="text" class="form-control" id="custSideDoNo" name="custSideDoNo">
                        </div>
                        <div class="col-md-6">
                            <label for="custSideFirstWeight" class="form-label mb-1"><?=$languageArray['first_code'][$language]?> (KG)</label>
                            <div class="input-group">
                                <input type="number" class="form-control cust-side-weight" id="custSideFirstWeight" name="custSideFirstWeight" placeholder="0">
                                <div class="input-group-text">Kg</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="custSideSecondWeight" class="form-label mb-1"><?=$languageArray['second_code'][$language]?> (KG)</label>
                            <div class="input-group">
                                <input type="number" class="form-control cust-side-weight" id="custSideSecondWeight" name="custSideSecondWeight" placeholder="0">
                                <div class="input-group-text">Kg</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="custSideMc" class="form-label mb-1"><?=$languageArray['customer_side_mc_code'][$language]?></label>
                            <input type="text" class="form-control" id="custSideMc" name="custSideMc">
                        </div>
                        <div class="col-md-6">
                            <label for="custSideNettWeight" class="form-label mb-1"><?=$languageArray['nett_weight_code'][$language]?> (KG)</label>
                            <input type="number" class="form-control input-readonly" id="custSideNettWeight" name="custSideNettWeight" placeholder="0" readonly>
                        </div>
                        <input type="hidden" class="form-control" id="customerSideInfoId" name="id">
                        <input type="hidden" class="form-control" name="action" value="save">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button>
                    <button type="button" class="btn btn-success" id="submitCustomerSideInfo"><?=$languageArray['submit_code'][$language]?></button>
                </div>
            </form>
        </div>
    </div>
</div>
