<?php include 'layouts/session.php'; ?>
<?php include 'layouts/head-main.php'; ?>

<?php
require_once "php/requires/lookup.php";
if (!hasModulePermission('Accounting', 'Stock Transfer', ['view'])){
    header('Location: no-permission.php');
    exit;
}

$plantId = $_SESSION['plant_id'];
$selectedPlantId = $_SESSION['selected_plant_id'] ?? null;

$companyId = $_SESSION['company_id'];
if (!hasModulePermission('Accounting', 'Stock Transfer', ['view_all_companies'])){
    // Get companies
    $company_ids = implode(',', array_map('intval', $_SESSION['company_ids']));
    $company = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
    // Only the selected company's items and locations
    $masterDataScope = ' AND p.company = ' . intval($companyId);
}else{
    $company = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
    $masterDataScope = '';
}
$product = $db->query("SELECT p.product_code, p.name FROM Product p LEFT JOIN Product_Categories c ON p.category = c.id WHERE p.status = '0' AND IFNULL(c.is_port, 'Y') = 'Y'{$masterDataScope} ORDER BY p.name ASC");
$locations = $db->query("SELECT p.location_code, MIN(p.location_name) AS location_name FROM Location p WHERE p.status = '0' AND p.is_manual = 'N'{$masterDataScope} GROUP BY p.location_code ORDER BY p.location_code")->fetch_all(MYSQLI_ASSOC);

$plantName = '-';
$plantCode = '-';
if (!hasModulePermission('Accounting', 'Stock Transfer', ['view_all_plants'])){
    if (!empty($selectedPlantId)){
        // Locked to the plant selected at login - backend restricts "-" to this plant only
        $plant = searchPlantById($selectedPlantId, $db);
    }else{
        // No plant selected - list every plant the user is tied to
        $plant = searchPlantsByIds($plantId ?? [], $db);
    }

    $stmt2 = $db->prepare("SELECT * from Plant WHERE id = ?");
    $stmt2->bind_param('s', $selectedPlantId);
    $stmt2->execute();
    $result2 = $stmt2->get_result();
        
    if(($row2 = $result2->fetch_assoc()) !== null){
        $plantName = $row2['name'];
        $plantCode = $row2['plant_code'];
    }
}
else{
    $plant = $db->query("SELECT * FROM Plant WHERE status = '0'");
}

// Weighing modal component - used to edit / print the weighings, which are Transfer to Port
$canEditWeight = hasModulePermission('Weighing', 'Port', ['edit']);
$canPrintWeight = hasModulePermission('Weighing', 'Port', ['print']);
if ($canEditWeight || $canPrintWeight) {
    require_once "components/weighingModal/data.php";
}
?>

<head>

    <title><?=$languageArray['stock_transfer_code'][$language] ?? 'Stock Transfer'?> | Synctronix - Weighing System</title>
    <?php include 'layouts/title-meta.php'; ?>

    <!-- jsvectormap css -->
    <link href="assets/libs/jsvectormap/css/jsvectormap.min.css" rel="stylesheet" type="text/css" />

    <!--Swiper slider css-->
    <link href="assets/libs/swiper/swiper-bundle.min.css" rel="stylesheet" type="text/css" />
    <!--datatable css-->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" />
    <!--datatable responsive css-->
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.2.9/css/responsive.bootstrap.min.css" />
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.2.2/css/buttons.dataTables.min.css">

    <!-- Include jQuery library -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Include jQuery Validate plugin -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-validate/1.19.3/jquery.validate.min.js"></script>

    <?php include 'layouts/head-css.php'; ?>
    <style>
        .mb-3 {
            margin-bottom: 0.5rem !important;
        }

        .modal-header {
            padding: var(1rem, 1rem) !important;
        }

        .number-spinner::-webkit-inner-spin-button,
        .number-spinner::-webkit-outer-spin-button {
            -webkit-appearance: auto;
            opacity: 1;
        }

        .number-spinner {
            -moz-appearance: number-input;
        }

    </style>
</head>

<?php include 'layouts/body.php'; ?>

<div class="loading" id="spinnerLoading" style="display:none">
  <div class='mdi mdi-loading' style='transform:scale(0.79);'>
    <div></div>
  </div>
</div>

<!-- Begin page -->
<div id="layout-wrapper">

    <?php include 'layouts/menu.php'; ?>

    <!-- ============================================================== -->
    <!-- Start right Content here -->
    <!-- ============================================================== -->
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col">
                        <div class="h-100">
                            
                            <div class="col-xxl-12 col-lg-12">
                                <div class="card">
                                    <div class="card-header fs-5 text-white" href="#collapseSearch" data-bs-toggle="collapse" role="button" aria-expanded="true" aria-controls="collapseSearch" style="background-color: #405189;">
                                        <i class="mdi mdi-chevron-down pull-right"></i>
                                        <?=$languageArray['search_records_code'][$language]?>
                                    </div>
                                    <div id="collapseSearch" class="collapse" aria-labelledby="collapseSearch">                                    
                                        <div class="card-body">
                                            <form action="javascript:void(0);">
                                                <div class="row">
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="fromDateSearch" class="form-label"><?=$languageArray['from_date_code'][$language]?></label>
                                                            <input type="date" class="form-control" data-provider="flatpickr" id="fromDateSearch">
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="toDateSearch" class="form-label"><?=$languageArray['to_date_code'][$language]?></label>
                                                            <input type="date" class="form-control" data-provider="flatpickr" id="toDateSearch">
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3" <?= !hasModulePermission('Accounting', 'Stock Transfer', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                        <div class="mb-3">
                                                            <label for="companySearch" class="form-label"><?=$languageArray['company_code'][$language]?></label>
                                                            <select class="form-select select2" id="companySearch" name="companySearch" required>
                                                                <?php while($rowCompany=mysqli_fetch_assoc($company)){ ?>
                                                                    <option value="<?=$rowCompany['id'] ?>" <?=($rowCompany['id'] == $companyId) ? 'selected' : ''?>><?=$rowCompany['name'] ?></option>
                                                                <?php } ?>
                                                            </select>           
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="productSearch" class="form-label"><?=$languageArray['items_code'][$language]?></label>
                                                            <select id="productSearch" class="form-select select2">
                                                                <option selected>-</option>
                                                                <?php while($rowProduct=mysqli_fetch_assoc($product)){ ?>
                                                                    <option value="<?=htmlspecialchars($rowProduct['product_code']) ?>"><?=htmlspecialchars($rowProduct['name']) ?></option>
                                                                <?php } ?>
                                                            </select>
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="plantSearch" class="form-label"><?=$languageArray['plant_code'][$language]?></label>
                                                            <select id="plantSearch" class="form-select select2">
                                                                <option selected>-</option>
                                                                <?php while($rowPlantF=mysqli_fetch_assoc($plant)){ ?>
                                                                    <option value="<?=$rowPlantF['plant_code'] ?>" <?= ($rowPlantF['plant_code'] == $plantCode) ? 'selected' : '' ?>><?=$rowPlantF['name'] ?></option>
                                                                <?php } ?>
                                                            </select>
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="fromLocationSearch" class="form-label"><?=$languageArray['from_location_code'][$language] ?? 'From Location'?></label>
                                                            <select id="fromLocationSearch" class="form-select select2">
                                                                <option selected>-</option>
                                                                <?php foreach($locations as $rowLocation){ ?>
                                                                    <option value="<?=htmlspecialchars($rowLocation['location_code']) ?>"><?=htmlspecialchars($rowLocation['location_code'] . ' - ' . $rowLocation['location_name']) ?></option>
                                                                <?php } ?>
                                                            </select>
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="toLocationSearch" class="form-label"><?=$languageArray['to_location_code'][$language] ?? 'To Location'?></label>
                                                            <select id="toLocationSearch" class="form-select select2">
                                                                <option selected>-</option>
                                                                <?php foreach($locations as $rowLocation){ ?>
                                                                    <option value="<?=htmlspecialchars($rowLocation['location_code']) ?>"><?=htmlspecialchars($rowLocation['location_code'] . ' - ' . $rowLocation['location_name']) ?></option>
                                                                <?php } ?>
                                                            </select>
                                                        </div>
                                                    </div><!--end col-->
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label for="transactionIdSearch" class="form-label"><?=$languageArray['transaction_id_code'][$language]?></label>
                                                            <input id="transactionIdSearch" name="transactionIdSearch" class="form-control">
                                                        </div>
                                                    </div><!--end col--> 
                                                    <div class="col-lg-12">
                                                        <div class="text-end">
                                                            <button type="submit" class="btn btn-success" id="filterSearch"><i class="bx bx-search-alt"></i> <?=$languageArray['search_code'][$language]?></button>
                                                        </div>
                                                    </div><!--end col-->
                                                </div><!--end row-->
                                            </form>                                                                        
                                        </div>
                                    </div>
                                </div>
                            </div>      

                            <div class="row">
                                <div class="col">
                                    <div class="h-100">
                                        <!--datatable--> 
                                        <div class="row">
                                            <div class="col-lg-12">
                                                <div class="card">
                                                    <div class="card-header" style="background-color: #405189;">
                                                        <div class="d-flex justify-content-between">
                                                            <div>
                                                                <h5 class="card-title mb-0 text-white"><?=$languageArray['stock_transfer_records_code'][$language] ?? 'Stock Transfer Records'?></h5>
                                                            </div>
                                                            <div class="flex-shrink-0 d-flex gap-2">
                                                                <?php if(hasModulePermission('Accounting', 'Stock Transfer', ['export'])): ?>
                                                                <button type="button" id="exportExcel" class="btn btn-success waves-effect waves-light">
                                                                    <i class="ri-file-excel-line align-middle me-1"></i>
                                                                    <?=$languageArray['export_excel_code'][$language]?>
                                                                </button>
                                                                <?php endif; ?>
                                                                <?php if(hasModulePermission('Accounting', 'Stock Transfer', ['post_to_sql'])): ?>
                                                                <button type="button" id="postSQL" class="btn btn-warning waves-effect waves-light">
                                                                    <i class="ri-send-plane-line align-middle me-1"></i>
                                                                    <?=$languageArray['post_to_sql_code'][$language]?>
                                                                </button>
                                                                <?php endif; ?>
                                                            </div> 
                                                        </div> 
                                                    </div>
                                                    <div class="card-body">
                                                        <table id="weightTable" class="table md-list table-expandable table-bordered nowrap table-striped align-middle" style="width:100%">
                                                            <thead>
                                                                <tr>
                                                                    <th><input type="checkbox" id="selectAllCheckbox" class="selectAllCheckbox"></th>
                                                                    <th><?=$languageArray['company_code'][$language]?></th>
                                                                    <th><?=$languageArray['plant_code'][$language]?></th>
                                                                    <th><?=$languageArray['items_code'][$language]?></th>
                                                                    <th><?=$languageArray['from_location_code'][$language] ?? 'From Location'?></th>
                                                                    <th><?=$languageArray['to_location_code'][$language] ?? 'To Location'?></th>
                                                                    <th><?=$languageArray['transfer_date_code'][$language] ?? 'Transfer Date'?></th>
                                                                    <th><?=$languageArray['total_transfer_amount_code'][$language] ?? 'Total Transfer Amount'?> (KG)</th>
                                                                    <th><?=$languageArray['issues_code'][$language] ?? 'Issues'?></th>
                                                                    <th><?=$languageArray['action_code'][$language]?><?=actionPermissionNote([hasModulePermission('Accounting', 'Stock Transfer', ['post_to_sql'])])?></th>
                                                                </tr>
                                                            </thead>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>
                                        </div><!--end row-->
                                    </div> <!-- end .h-100-->
                                </div> <!-- end col -->
                            </div><!-- container-fluid -->

                            <!-- Post to SQL: pick the weighings of a group -->
                            <div class="modal fade" id="viewModal" tabindex="-1" role="dialog" aria-labelledby="postModalTitle" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-scrollable custom-xxl">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="postModalTitle"></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <form role="form" id="stForm" class="needs-validation" novalidate autocomplete="off">
                                            </form>
                                        </div>
                                    </div><!-- /.modal-content -->
                                </div><!-- /.modal-dialog -->
                            </div><!-- /.modal -->

                            <!-- Legacy toast triggers used by the Transfer to Port modal -->
                            <button type="button" hidden id="successBtn" data-toast data-toast-text="" data-toast-gravity="top" data-toast-position="center" data-toast-duration="3000" data-toast-close="close" class="btn btn-light w-xs">Top Center</button>
                            <button type="button" hidden id="failBtn" data-toast data-toast-text="" data-toast-gravity="top" data-toast-position="center" data-toast-duration="3000" data-toast-close="close" class="btn btn-light w-xs">Top Center</button>

                            <?php if ($canEditWeight): ?>
                            <?php include 'components/trxPortModal/modal.php'; ?>
                            <?php endif; ?>

                            <!-- Error modal component -->
                            <?php include 'components/errorModal/modal.php'; ?>

                            <?php if ($canEditWeight || $canPrintWeight): ?>
                            <?php include 'components/weighingModal/modal.php'; ?>
                            <?php endif; ?>
                        </div> <!-- end .h-100-->
                    </div> <!-- end col -->
                </div>
                <!-- container-fluid -->
            </div>
            <!-- End Page-content -->
            </div>

            <?php include 'layouts/footer.php'; ?>
        </div>
        <!-- end main content-->
    </div>
    <!-- END layout-wrapper -->

    <?php include 'layouts/customizer.php'; ?>
    <?php include 'layouts/vendor-scripts.php'; ?>
    <!-- apexcharts -->
    <script src="assets/libs/apexcharts/apexcharts.min.js"></script>
    <!-- Vector map-->
    <script src="assets/libs/jsvectormap/js/jsvectormap.min.js"></script>
    <script src="assets/libs/jsvectormap/maps/world-merc.js"></script>
    <!--Swiper slider js-->
    <script src="assets/libs/swiper/swiper-bundle.min.js"></script>
    <!-- Dashboard init -->
    <script src="assets/js/pages/dashboard-ecommerce.init.js"></script>   
    <!-- App js -->
    <script src="assets/js/app.js"></script>
    <!-- prismjs plugin -->
    <script src="assets/libs/prismjs/prism.js"></script>
    <!-- notifications init -->
    <script src="assets/js/pages/notifications.init.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.2.9/js/dataTables.responsive.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.print.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.html5.min.js"></script>
    <script src="assets/js/pages/datatables.init.js"></script>

    <script type="text/javascript">
    var STOCK_TRANSFER_URL = 'php/modules/stockTransfer/index.php';
    var table = null;
    var canEditWeight = <?= $canEditWeight ? 'true' : 'false' ?>;
    var canPrintWeight = <?= $canPrintWeight ? 'true' : 'false' ?>;
    var canPostToSql = <?= hasModulePermission('Accounting', 'Stock Transfer', ['post_to_sql']) ? 'true' : 'false' ?>;
    var issueLabels = {
        item: <?= json_encode($languageArray['item_code_not_match_code'][$language] ?? 'Item code not match') ?>,
        category: <?= json_encode($languageArray['item_no_category_code'][$language] ?? 'Item has no category') ?>,
        post_to_sql: <?= json_encode($languageArray['category_post_to_sql_off_code'][$language] ?? 'Post to SQL is off for category') ?>,
        uom: <?= json_encode($languageArray['no_uom_conversion_code'][$language] ?? 'No UOM conversion') ?>,
        qty: <?= json_encode($languageArray['quantity_zero_code'][$language] ?? 'Quantity is 0') ?>,
        no_from_location: <?= json_encode($languageArray['no_from_location_code'][$language] ?? 'No From location') ?>,
        no_to_location: <?= json_encode($languageArray['no_to_location_code'][$language] ?? 'No To location') ?>,
        from_location: <?= json_encode($languageArray['from_location_not_match_code'][$language] ?? 'From location not in SQL') ?>,
        to_location: <?= json_encode($languageArray['to_location_not_match_code'][$language] ?? 'To location not in SQL') ?>,
        same_location: <?= json_encode($languageArray['same_location_code'][$language] ?? 'From and To location are the same') ?>
    };
    var postedYes = '<span class="badge bg-success"><?=$languageArray['yes_code'][$language]?></span>';
    var postedNo = '<span class="badge bg-light text-muted"><?=$languageArray['no_code'][$language]?></span>';

    $(function () {
        // Refresh the list after a weighing or its transfer info is saved
        if (window.initWeighingModal) {
            initWeighingModal({
                onSaved: function(obj, withPrint){
                    table.ajax.reload(null, false);
                }
            });
        }
        if (window.initTrxPortModal) {
            initTrxPortModal({
                onSaved: function(obj){
                    table.ajax.reload(null, false);
                }
            });
        }

        const today = new Date();
        const yesterday = new Date(today);
        yesterday.setDate(yesterday.getDate() - 1);

        //Date picker
        $('#fromDateSearch').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: yesterday
        });

        $('#toDateSearch').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: today
        });

        $('#collapseSearch .select2').select2({
            allowClear: true,
            placeholder: "Please Select"
        });

        $('#collapseSearch .select2-container .select2-selection--single').css({
            'padding-top': '4px',
            'padding-bottom': '4px',
            'height': 'auto'
        });

        $('#collapseSearch .select2-container .select2-selection__arrow').css({
            'padding-top': '33px',
            'height': 'auto'
        });

        $('#selectAllCheckbox').on('change', function() {
            $('#weightTable tbody input.select-checkbox').prop('checked', $(this).prop('checked'));
        });

        // Initial load
        renderTable();

        // Filter search
        $('#filterSearch').on('click', function () {
            renderTable();
        });

        // Open and close the weighings of a group on row click
        $('#weightTable tbody').on('click', 'tr', function (e) {
            var tr = $(this);
            var row = table.row(tr);

            // Not on the checkbox / action cells, nor on rows of the nested weighing table
            if ($(e.target).closest('td').hasClass('select-checkbox') || $(e.target).closest('td').hasClass('action-button') || !row.data()) {
                return;
            }

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
                cleanupDetailTables();
            } else {
                loadWeights(row.data().id, function (detail) {
                    tr.addClass('shown');
                    showWeighingDetails(row, row.data().id, detail);
                });
            }
        });

        // Post to SQL: the ticked groups, or everything matching the filters
        $('#postSQL').on('click', function () {
            var selectedIds = getSelectedIds();
            var params = getFilters();
            var question = <?= json_encode($languageArray['confirm_post_sql_code'][$language]) ?>;
            params.type = 'ALL';

            if (selectedIds.length > 0) {
                question = <?= json_encode($languageArray['confirm_post_sql_items_code'][$language]) ?>;
                params.type = 'MULTI';
                params.userID = selectedIds;
            }
            if (confirm(question)) {
                postToSql(params, $(this));
            }
        });

        // Export Excel
        $('#exportExcel').on('click', function () {
            var selectedIds = getSelectedIds();
            var params = getFilters();
            params.action = 'export';
            params.isMulti = 'N';

            if (selectedIds.length > 0) {
                params.isMulti = 'Y';
                params.id = selectedIds.join(',');
            }
            window.open(STOCK_TRANSFER_URL + '?' + $.param(params));
        });
    });

    function getFilters() {
        return {
            fromDate: $('#fromDateSearch').val(),
            toDate: $('#toDateSearch').val(),
            company: $('#companySearch').val() || '',
            product: $('#productSearch').val() || '',
            plant: $('#plantSearch').val() || '',
            fromLocation: $('#fromLocationSearch').val() || '',
            toLocation: $('#toLocationSearch').val() || '',
            transactionId: $('#transactionIdSearch').val() || ''
        };
    }

    function getSelectedIds() {
        return $('#weightTable tbody input.select-checkbox:checked').map(function () { return this.value; }).get();
    }

    function renderTable() {
        // Destroy the old Datatable if exists
        if ($.fn.DataTable.isDataTable('#weightTable')) {
            $("#weightTable").DataTable().clear().destroy();
        }

        // Create new Datatable
        table = $("#weightTable").DataTable({
            "responsive": { details: false }, // hidden columns are shown in the expanded row (bindExpandableRows)
            "autoWidth": false,
            'processing': true,
            'serverSide': true,
            'searching': false,
            'serverMethod': 'post',
            'ajax': {
                'url': STOCK_TRANSFER_URL,
                'data': $.extend({ action: 'filter' }, getFilters())
            },
            'columnDefs': [{ targets: '_all', defaultContent: '' }], // show "" instead of null
            'columns': [
                {
                    data: 'id',
                    className: 'select-checkbox',
                    orderable: false,
                    responsivePriority: 1,
                    render: function (data, type, row) {
                        return '<input type="checkbox" class="select-checkbox" id="checkbox_' + data + '" value="' + data + '"/>';
                    }
                },
                { data: 'company' },
                { data: 'plant_name' },
                { data: 'product_name' },
                { data: 'from_location' },
                { data: 'to_location' },
                { data: 'transaction_date' },
                { data: 'total_qty' },
                {
                    data: 'issues',
                    orderable: false,
                    render: function (data, type, row) {
                        return renderIssues(data);
                    }
                },
                {
                    data: 'id',
                    className: 'action-button',
                    orderable: false,
                    responsivePriority: 1,
                    render: function (data, type, row) {
                        if (!canPostToSql) {
                            return '';
                        }
                        return `
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="ri-more-fill align-middle"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <a class="dropdown-item post-item-btn" id="post${data}" onclick="post(${data})">
                                            <i class="ri-send-plane-line align-middle me-1"></i> <?=$languageArray['post_code'][$language]?>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        `;
                    }
                }
            ]
        });
        bindExpandableRows(table);
    }

    // ─── Expandable rows ──────────────────────────────────────────────────────
    // The list table runs Responsive with details: false - its child row holds our own details, so the
    // columns Responsive hides are listed at the top of that child row (.dt-hidden-cols) instead
    function bindExpandableRows(dtApi) {
        var node = dtApi.table().node();
        dtApi.on('responsive-resize', function (e) {
            if (e.target === node) { // the inner detail tables' events bubble up to here too
                dtApi.rows().every(function () {
                    if (this.child.isShown()) {
                        renderHiddenColumns(dtApi, this);
                    }
                });
            }
        });

        // A redraw drops the child rows - clear out the detail tables that went with them
        dtApi.on('draw', cleanupDetailTables);
    }

    function renderHiddenColumns(dtApi, rowApi) {
        var visible = dtApi.columns().responsiveHidden(); // true = shown, false = hidden by Responsive
        var html = '';
        var visibleCount = 0;
        for (var i = 0; i < visible.length; i++) {
            if (visible[i]) {
                visibleCount++;
            } else {
                html += `
                <div class="col-auto">
                    <p class="mb-2"><strong class="text-uppercase">${$(dtApi.column(i).header()).text()}:</strong> ${$(dtApi.cell(rowApi.index(), i).node()).html()}</p>
                </div>`;
            }
        }
        var $child = $(rowApi.child());
        $child.find('.dt-hidden-cols').first().html(html ? '<div class="row">' + html + '</div><hr class="mt-0">' : '');

        // DataTables sets the child cell's colspan to the columns shown when the row opened - keep it spanning
        // the current ones, then let the inner table re-fit the new width
        $child.children('td').attr('colspan', visibleCount);
        $child.find('table.dataTable').each(function () {
            $(this).DataTable().columns.adjust().responsive.recalc();
        });
    }

    // Responsive DataTable for the table inside an expanded row
    function initDetailTable(selector, options) {
        $(selector).DataTable($.extend({
            // default renderer (copies the cell HTML) - listHiddenNodes in Responsive 2.2.9 keeps one page-wide
            // store keyed only by row-col, so it moves cells between this table and the list table
            "responsive": true,
            "autoWidth": false,
            "paging": false,
            "searching": false,
            "ordering": false,
            "info": false
        }, options || {}));
    }

    // Destroy detail tables no longer on the page (row collapsed or list redrawn) so they stop handling resizes
    function cleanupDetailTables() {
        $.each($.fn.dataTable.tables(), function (i, node) {
            if (!$.contains(document.documentElement, node)) {
                $(node).DataTable().destroy();
            }
        });
    }

    // One badge per issue of the group, listed one per line; a tick when there is none
    function renderIssues(issues) {
        if (!issues || issues.length === 0) {
            return '<i class="ri-checkbox-circle-fill text-success fs-5"></i>';
        }
        return '<div class="d-flex flex-column align-items-start gap-1">' + issues.map(function (issue) {
            return '<span class="badge bg-danger">' + (issueLabels[issue] || issue) + '</span>';
        }).join('') + '</div>';
    }

    // The weighings of a group within the searched dates
    function loadWeights(groupId, onLoaded) {
        var params = {
            action: 'getWeights',
            id: groupId,
            fromDate: $('#fromDateSearch').val(),
            toDate: $('#toDateSearch').val(),
            company: $('#companySearch').val() || ''
        };

        $.post(STOCK_TRANSFER_URL, params, function (data) {
            var obj = JSON.parse(data);
            if (obj.status === 'success') {
                onLoaded(obj.message);
            } else {
                toastr["error"](obj.message, "Failed:");
            }
        }).fail(function () {
            toastr["error"]("Something wrong when loading the weighings", "Failed:");
        });
    }

    // Weighing columns shared by the expanded row and the Post modal
    function weighingHeaders() {
        return `
            <th><?=$languageArray['transaction_id_code'][$language]?></th>
            <th><?=$languageArray['vehicle_no_code'][$language]?></th>
            <th><?=$languageArray['ref_no_code'][$language]?></th>
            <th class="text-end"><?=$languageArray['gross_incoming_code'][$language]?></th>
            <th><?=$languageArray['incoming_date_code'][$language]?></th>
            <th class="text-end"><?=$languageArray['tare_outgoing_code'][$language]?></th>
            <th><?=$languageArray['outgoing_date_code'][$language]?></th>
            <th class="text-end"><?=$languageArray['nett_weight_code'][$language]?></th>
            <th class="text-end"><?=$languageArray['sp_quantity_nett_weight_code'][$language]?></th>`;
    }

    function weighingCells(weight, detail) {
        return `
            <td>${displayValue(weight.transaction_id)}</td>
            <td>${displayValue(weight.lorry_plate_no1)}</td>
            <td>${$('<div>').text(weight.port_ref_no || '').html()}</td>
            <td class="text-end">${displayWeightUom(weight.gross_weight1, detail.uom, detail.uom_per_mt)}</td>
            <td>${displayValue(weight.gross_weight1_date)}</td>
            <td class="text-end">${displayWeightUom(weight.tare_weight1, detail.uom, detail.uom_per_mt)}</td>
            <td>${displayValue(weight.tare_weight1_date)}</td>
            <td class="text-end">${displayWeightUom(weight.nett_weight1, detail.uom, detail.uom_per_mt)}</td>
            <td class="text-end">${displayWeightUom(weight.transfer_qty, detail.uom, detail.uom_per_mt)}</td>`;
    }

    function format(detail, groupId) {
        var showActions = canEditWeight || canPrintWeight;
        var rows = '';

        $.each(detail.weights, function (i, weight) {
            var isPosted = weight.synced === 'Y';
            rows += '<tr>' + weighingCells(weight, detail) + '<td>' + (isPosted ? postedYes : postedNo) + '</td>';
            if (showActions) {
                rows += '<td><div class="d-flex flex-nowrap gap-1">' + weighingButtons(weight, isPosted) + '</div></td>';
            }
            rows += '</tr>';
        });

        // width:0 + min-width:100% keeps the inner table from stretching the parent row's cell,
        // so it follows the outer table's width and its responsive columns collapse when the screen shrinks
        return `
        <div style="width:0; min-width:100%;">
            <div class="dt-hidden-cols"></div>
            <div class="expand-summary">
                <h5 class="expand-title"><i class="ri-file-list-3-fill"></i><?=$languageArray['stock_transfer_information_code'][$language] ?? 'Stock Transfer Information'?></h5>
                <div class="expand-totals">
                    <div class="expand-total">
                        <span class="expand-total-label"><?=$languageArray['total_transfer_amount_code'][$language] ?? 'Total Transfer Amount'?></span>
                        <span class="expand-total-value">${displayWeightUom(detail.total_qty, 'KG', 1000)}</span>
                    </div>
                </div>
            </div>
            <table id="stWeightTable${groupId}" class="table table-bordered nowrap table-striped align-middle" style="width:100%">
                <thead>
                    <tr>${weighingHeaders()}
                        <th><?=$languageArray['posted_to_sql_code'][$language] ?? 'Posted to SQL'?></th>
                        ${showActions ? `<th><?=$languageArray['action_code'][$language]?><?=actionPermissionNote([$canEditWeight, $canPrintWeight])?></th>` : ''}
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
    }

    // A weighing already posted to SQL can only be printed
    function weighingButtons(weight, isPosted) {
        var buttons = '';
        if (canEditWeight && !isPosted) {
            buttons += `
                <button title="<?=$languageArray['trx_to_port_code'][$language]?>" type="button" id="trxPort${weight.id}" onclick="event.stopPropagation(); openTrxPort(${weight.id}, 'N')" class="btn btn-primary btn-sm">
                    <i class="ri-ship-line"></i>
                </button>
                <button title="<?=$languageArray['edit_code'][$language]?>" type="button" id="editWeight${weight.id}" onclick="event.stopPropagation(); editWeight(${weight.id}, 'N')" class="btn btn-warning btn-sm">
                    <i class="fas fa-pen"></i>
                </button>`;
        }
        if (canPrintWeight) {
            buttons += `
                <button title="<?=$languageArray['print_code'][$language]?>" type="button" id="printWeight${weight.id}" onclick="event.stopPropagation(); printWeight('${weight.id}', '${weight.transaction_status}')" class="btn btn-info btn-sm">
                    <i class="fas fa-print"></i>
                </button>`;
        }
        return buttons;
    }

    // Render a group's weighings into its child row and turn the inner table into a responsive DataTable
    function showWeighingDetails(rowApi, groupId, detail) {
        rowApi.child(format(detail, groupId)).show();
        renderHiddenColumns(table, rowApi);

        initDetailTable('#stWeightTable' + groupId, {
            "columnDefs": [
                { targets: 0, responsivePriority: 1 },
                { targets: -1, responsivePriority: 2 }
            ]
        });
    }

    // Post to SQL for one group: pick its weighings in a modal, then post only those
    function post(groupId) {
        var group = table.row(function (idx, data) { return data.id == groupId; }).data() || {};

        loadWeights(groupId, function (detail) {
            $('#postModalTitle').text((group.product_name || '') + ': ' + (group.from_location || '?') + ' → ' + (group.to_location || '?'));

            var rows = '';
            $.each(detail.weights, function (i, weight) {
                // Posted weighings are listed too, as in Delivery Order / Goods Received; the server skips them
                rows += '<tr><td><input type="checkbox" class="st-checkbox" value="' + weight.id + '"></td>' + weighingCells(weight, detail) + '</tr>';
            });

            $('#stForm').html(`
                <div class="table-responsive">
                    <table class="table table-bordered nowrap table-striped align-middle" style="width:100%" id="stModalTable">
                        <thead>
                            <tr><th><input type="checkbox" id="stModalSelectAll"></th>${weighingHeaders()}</tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
                <div class="hstack gap-2 justify-content-end">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button>
                    <button type="button" class="btn btn-primary" id="submitST"><?=$languageArray['submit_code'][$language]?></button>
                </div>`);

            $('#stModalSelectAll').on('change', function () {
                $('.st-checkbox').prop('checked', this.checked);
            });

            $('#submitST').on('click', function () {
                var selectedIds = $('.st-checkbox:checked').map(function () { return this.value; }).get();

                if (!selectedIds.length) {
                    toastr["warning"]("Please select at least one weighing to post", "Warning:");
                    return;
                }
                if (confirm(<?= json_encode($languageArray['confirm_post_sql_items_code'][$language], JSON_HEX_TAG) ?>)) {
                    postToSql({ type: 'MULTIST', userID: selectedIds, company: $('#companySearch').val() || '' }, $(this));
                }
            });

            $('#viewModal').modal('show');
        });
    }

    function postToSql(params, button) {
        button.prop('disabled', true);
        $('#spinnerLoading').show();

        $.post(STOCK_TRANSFER_URL, $.extend({ action: 'post' }, params), function (data) {
            var obj = JSON.parse(data);

            if (obj.status === 'success') {
                $('#viewModal').modal('hide');
                toastr["success"](obj.message, "Success:");
            } else {
                showErrorModal(obj.message);
            }
            // Some of a failed batch can still be posted
            table.ajax.reload(null, false);
        }).fail(function () {
            toastr["error"]("Something wrong when posting", "Failed:");
        }).always(function () {
            button.prop('disabled', false);
            $('#spinnerLoading').hide();
        });
    }
    </script>

    <!-- Error modal component -->
    <?php include 'components/errorModal/script.php'; ?>

    <?php if ($canEditWeight): ?>
    <?php include 'components/trxPortModal/script.php'; ?>
    <?php endif; ?>

    <?php if ($canEditWeight || $canPrintWeight): ?>
    <!-- Weighing modal component (after the page script so its Select2 / date picker setup runs last) -->
    <?php include 'components/weighingModal/script.php'; ?>
    <?php endif; ?>
</body>
</html>
