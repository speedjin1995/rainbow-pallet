<?php include 'layouts/session.php'; ?>
<?php include 'layouts/head-main.php'; ?>

<?php
if (!hasModulePermission('Reports', 'Api Log', ['view'])) {
    header('Location: no-permission.php');
    exit;
}
?>

<head>
    <title><?=$languageArray['api_log_code'][$language]?> | Synctronix - Weighing System</title>
    <?php include 'layouts/title-meta.php'; ?>

    <!-- jsvectormap css -->
    <link href="assets/libs/jsvectormap/css/jsvectormap.min.css" rel="stylesheet" type="text/css" />

    <!--Swiper slider css-->
    <link href="assets/libs/swiper/swiper-bundle.min.css" rel="stylesheet" type="text/css" />
    <!--datatable css-->
    <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css" />
    <!--datatable responsive css-->
    <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css" />
    <link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">

    <!-- Include jQuery library -->
    <script src="plugins/jquery/jquery.min.js"></script>
    <!-- Include jQuery Validate plugin -->
    <script src="plugins/jquery-validation/jquery.validate.min.js"></script>
    
    <?php include 'layouts/head-css.php'; ?>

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
                        <div class="col-xxl-12 col-lg-12">
                            <div class="card">
                                <div class="card-header fs-5 text-white" href="#collapseSearch" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="collapseSearch" style="background-color: #405189; cursor:pointer;">
                                    <i class="mdi mdi-chevron-down pull-right"></i>
                                    <?=$languageArray['search_records_code'][$language]?>
                                </div>
                                <div id="collapseSearch" class="collapse show" aria-labelledby="collapseSearch">
                                    <div class="card-body">
                                        <form action="javascript:void(0);">
                                            <div class="row">
                                                <div class="col-3">
                                                    <div class="mb-3">
                                                        <label for="fromDateSearch" class="form-label"><?=$languageArray['from_date_code'][$language]?></label>
                                                        <input type="date" class="form-control flatpickrStart" data-provider="flatpickr" id="fromDateSearch">
                                                    </div>
                                                </div>
                                                <div class="col-3">
                                                    <div class="mb-3">
                                                        <label for="toDateSearch" class="form-label"><?=$languageArray['to_date_code'][$language]?></label>
                                                        <input type="date" class="form-control flatpickrEnd" data-provider="flatpickr" id="toDateSearch">
                                                    </div>
                                                </div>
                                                <div class="col-3">
                                                    <div class="mb-3">
                                                        <label for="servicesSearch" class="form-label"><?=$languageArray['service_name_code'][$language]?></label>
                                                        <select id="servicesSearch" class="form-select select2">
                                                            <option value="" selected><?=$languageArray['all_code'][$language]?></option>
                                                            <optgroup label="<?=$languageArray['delivery_order_code'][$language] ?? 'Delivery Order'?>">
                                                                <option value="PostDeliveryOrder">PostDeliveryOrder</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['goods_received_code'][$language] ?? 'Goods Received'?>">
                                                                <option value="PostGoodReceived">PostGoodReceived</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['stock_transfer_code'][$language] ?? 'Stock Transfer'?>">
                                                                <option value="PostStockTransfer">PostStockTransfer</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['customer_code'][$language] ?? 'Customer'?>">
                                                                <option value="PullCustomer">PullCustomer</option>
                                                                <option value="PostCustomerBatch">PostCustomerBatch</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['supplier_code'][$language] ?? 'Supplier'?>">
                                                                <option value="PullSupplier">PullSupplier</option>
                                                                <option value="PostSupplierBatch">PostSupplierBatch</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['product_category_code'][$language] ?? 'Item Category'?>">
                                                                <option value="PullStockGroup">PullStockGroup</option>
                                                                <option value="PostStockGroupBatch">PostStockGroupBatch</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['items_code'][$language] ?? 'Items'?>">
                                                                <option value="PullItem">PullItem</option>
                                                                <option value="PostItemBatch">PostItemBatch</option>
                                                            </optgroup>
                                                            <optgroup label="<?=$languageArray['locations_code'][$language] ?? 'Locations'?>">
                                                                <option value="PullLocation">PullLocation</option>
                                                                <option value="PostLocationBatch">PostLocationBatch</option>
                                                            </optgroup>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-3">
                                                    <div class="mb-3">
                                                        <label for="statusSearch" class="form-label"><?=$languageArray['status_code'][$language]?></label>
                                                        <select id="statusSearch" class="form-select">
                                                            <option value="" selected><?=$languageArray['all_code'][$language]?></option>
                                                            <option value="SUCCESS">SUCCESS</option>
                                                            <option value="FAILED">FAILED</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-3">
                                                    <div class="mb-3">
                                                        <label for="urlSearch" class="form-label"><?=$languageArray['endpoint_code'][$language]?></label>
                                                        <input type="text" class="form-control" placeholder="<?=$languageArray['endpoint_code'][$language]?>" id="urlSearch">
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row">
                                                <div class="col-12">
                                                    <div class="text-end">
                                                        <button type="button" class="btn btn-success" id="searchLog">
                                                            <i class="bx bx-search-alt"></i>
                                                            <?=$languageArray['search_code'][$language]?>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-lg-12">
                                <div class="card">
                                    <div class="card-header" style="background-color: #405189;">
                                        <h5 class="card-title mb-0 text-white"><?=$languageArray['previous_records_code'][$language]?></h5>
                                    </div>
                                    <div class="card-body">
                                            <table id="dataTable" class="table md-list table-bordered nowrap table-striped align-middle" style="width:100%">
                                                <thead>
                                                    <tr>
                                                        <th><?=$languageArray['service_name_code'][$language]?></th>
                                                        <th><?=$languageArray['method_code'][$language]?></th>
                                                        <th><?=$languageArray['endpoint_code'][$language]?></th>
                                                        <th><?=$languageArray['request_code'][$language]?></th>
                                                        <th><?=$languageArray['request_datetime_code'][$language]?></th>
                                                        <th><?=$languageArray['response_code'][$language]?></th>
                                                        <th><?=$languageArray['response_datetime_code'][$language]?></th>
                                                        <th><?=$languageArray['status_code'][$language]?></th>
                                                        <th><?=$languageArray['error_message_code'][$language]?></th>
                                                    </tr>
                                                </thead>
                                                <tbody></tbody>
                                            </table>
                                    </div>
                                </div>
                            </div>
                        </div><!--end row-->
                    </div> <!-- end col -->
                </div>
                <!-- container-fluid -->
            </div>
            <!-- End Page-content -->

            <div class="modal fade" id="viewModal" tabindex="-1" role="dialog" aria-labelledby="viewModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-scrollable modal-lg">
                    <div class="modal-content">
                        <div class="modal-header border-0">
                            <h5 class="modal-title" id="viewModalTitle"></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body pt-0">
                            <pre class="bg-light p-3 rounded mb-0" id="payloadText" style="white-space:pre-wrap; word-break:break-word;"></pre>
                        </div>
                    </div>
                </div>
            </div>

            <?php include 'layouts/footer.php'; ?>
        </div>
        <!-- end main content-->

    </div>
    <!-- END layout-wrapper -->




    <?php include 'layouts/customizer.php'; ?>

    <?php include 'layouts/vendor-scripts.php'; ?>

    <!--Swiper slider js-->
    <script src="assets/libs/swiper/swiper-bundle.min.js"></script>

    <!-- Dashboard init -->
    <script src="assets/js/pages/dashboard-ecommerce.init.js"></script>   
    <script src="assets/js/pages/form-validation.init.js"></script>
    <!-- App js -->
    <script src="assets/js/app.js"></script>

    <!-- prismjs plugin -->
    <script src="assets/libs/prismjs/prism.js"></script>

    <!-- notifications init -->
    <script src="assets/js/pages/notifications.init.js"></script>
    <script src="plugins/moment/moment.min.js"></script>
    <script src="plugins/datatables/jquery.dataTables.js"></script>
    <script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
    <script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
    <script src="plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
    <script src="plugins/datatables-buttons/js/buttons.print.min.js"></script>
    <script src="plugins/datatables-buttons/js/buttons.html5.min.js"></script>
    <script src="assets/js/pages/datatables.init.js"></script>



<script type="text/javascript">

var table;

$(function () {
    var startDate = new Date();
    startDate.setDate(startDate.getDate() - 1);

    $(".flatpickrStart").flatpickr({
        defaultDate: new Date(startDate),
        dateFormat: "d-m-Y"
    });

    $(".flatpickrEnd").flatpickr({
        defaultDate: new Date(),
        dateFormat: "d-m-Y"
    });

    $('#servicesSearch').select2({
        width: '100%'
    });

    // Apply custom styling to Select2 elements in search bar
    $('.select2-container .select2-selection--single').css({
        'padding-top': '4px',
        'padding-bottom': '4px',
        'height': 'auto'
    });

    $('.select2-container .select2-selection__arrow').css({
        'padding-top': '33px',
        'height': 'auto'
    });

    // Log values come from external calls - always render as text, never as HTML
    var text = $.fn.dataTable.render.text();

    table = $("#dataTable").DataTable({
        data: [],
        columns: [
            { data: 'services', render: text },
            { data: 'method', render: text },
            { data: 'url', render: text, className: 'text-wrap text-break', width: '22%' },
            {
                data: 'id',
                orderable: false,
                render: function (data) {
                    return viewButton(data, 'request', 'btn-primary');
                }
            },
            { data: 'request_datetime', render: formatDateTime },
            {
                data: 'id',
                orderable: false,
                render: function (data) {
                    return viewButton(data, 'response', 'btn-success');
                }
            },
            { data: 'response_datetime', render: formatDateTime },
            { data: 'status', render: text },
            { data: 'error_message', render: text, defaultContent: '' }
        ],
        order: [],
        responsive: true,
        autoWidth: false
    });

    $('#searchLog').on('click', function () {
        loadLogs();
    });

    $('#dataTable tbody').on('click', '.viewLog', function () {
        viewLog($(this));
    });

    loadLogs();
});

function loadLogs() {
    $('#searchLog').prop('disabled', true);

    $.ajax({
        url: 'php/modules/report/index.php',
        type: 'POST',
        data: {
            action: 'filterApiLog',
            fromDateSearch: $('#fromDateSearch').val(),
            toDateSearch: $('#toDateSearch').val(),
            services: $('#servicesSearch').val(),
            url: $('#urlSearch').val(),
            status: $('#statusSearch').val()
        },
        dataType: 'json'
    }).done(function (response) {
        if (response.status !== 'success') {
            toastr.error(response.message);
            return;
        }

        table.clear().rows.add(response.dataTable).draw();
    }).fail(function () {
        toastr.error('Something went wrong');
    }).always(function () {
        $('#searchLog').prop('disabled', false);
    });
}

function viewButton(id, type, colour) {
    return '<button type="button" class="btn btn-sm viewLog ' + colour + '" data-id="' + parseInt(id, 10) + '" data-type="' + type + '"><?=$languageArray['view_code'][$language]?></button>';
}

// Y-m-d H:i:s -> d/m/y h:i AM. Sorting keeps the raw value
function formatDateTime(value, type) {
    if (!value) {
        return '';
    }

    if (type !== 'display') {
        return value;
    }

    return moment(value, 'YYYY-MM-DD HH:mm:ss').format('DD/MM/YY hh:mm A');
}

function viewLog(button) {
    var type = button.data('type');
    button.prop('disabled', true);

    $.post('php/modules/report/index.php', { action: 'getApiLogDetails', id: button.data('id') }, function (response) {
        if (response.status !== 'success') {
            toastr.error(response.message);
            return;
        }

        if (type === 'request') {
            $('#viewModalTitle').text('<?=$languageArray['full_request_code'][$language]?>');
        } else {
            $('#viewModalTitle').text('<?=$languageArray['full_response_code'][$language]?>');
        }

        $('#payloadText').text(prettyJson(response.message[type]));
        $('#viewModal').modal('show');
    }, 'json').fail(function () {
        toastr.error('Something went wrong');
    }).always(function () {
        button.prop('disabled', false);
    });
}

function prettyJson(value) {
    if (!value) {
        return '-';
    }

    try {
        return JSON.stringify(JSON.parse(value), null, 4);
    } catch (e) {
        return value;
    }
}

</script>
    </body>

    </html>
