<?php
// Transfer to port info modal component markup (#trxPortModal).
// Script: components/trxPortModal/script.php
?>
<div class="modal fade" id="trxPortModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form role="form" id="trxPortForm">
                <div class="modal-header">
                    <h5 class="modal-title"><?=$languageArray['trx_to_port_code'][$language]?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row gx-3 gy-2">
                        <div class="col-md-6">
                            <label for="portSpQty" class="form-label mb-1"><?=$languageArray['sp_quantity_nett_weight_code'][$language]?> (KG)</label>
                            <input type="number" class="form-control" id="portSpQty" name="portSpQty" placeholder="0" step="any">
                        </div>
                        <div class="col-md-6">
                            <label for="portRefNo" class="form-label mb-1"><?=$languageArray['ref_no_code'][$language]?></label>
                            <input type="text" class="form-control" id="portRefNo" name="portRefNo" maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label for="portFromLocation" class="form-label mb-1"><?=$languageArray['from_location_code'][$language] ?? 'From Location'?></label>
                            <select class="form-select select2" id="portFromLocation" name="portFromLocation"></select>
                        </div>
                        <div class="col-md-6">
                            <label for="portLocation" class="form-label mb-1"><?=$languageArray['to_location_code'][$language] ?? 'To Location'?></label>
                            <select class="form-select select2" id="portLocation" name="portLocation"></select>
                        </div>
                        <div class="col-12 text-danger" id="portNoLocations" style="display:none"><?=$languageArray['no_sql_locations_code'][$language] ?? 'No locations from SQL yet. Pull From SQL in Locations first.'?></div>
                        <input type="hidden" class="form-control" id="trxPortId" name="id">
                        <input type="hidden" class="form-control" id="trxPortIsContainer" name="isContainer">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button>
                    <button type="button" class="btn btn-success" id="submitTrxPort"><?=$languageArray['submit_code'][$language]?></button>
                </div>
            </form>
        </div>
    </div>
</div>
