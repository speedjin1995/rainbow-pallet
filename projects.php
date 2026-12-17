<?php include 'layouts/session.php'; ?>
<?php include 'layouts/head-main.php'; ?>
<?php
    $companyId = $_SESSION['company_id'];
    if (!hasModulePermission('Master Data', 'Projects', ['view'])){
        header('Location: no-permission.php');
        exit;
    }

    if (!hasModulePermission('Master Data', 'Projects', ['view_all_companies'])){
        // Get companies
        $company_ids = implode(',', array_map('intval', $_SESSION['company_ids']));
        $company = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
        $companies2 = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
        $companies3 = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
    }else{
        $company = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
        $companies2 = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
        $companies3 = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
    }
?>

<head>
    <title><?=$languageArray['projects_code'][$language] ?? 'Projects'?> | Synctronix - Weighing System</title>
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

    <style>
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #3577f1;
            border-color: #3577f1;
            color: #fff;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: #fff;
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
                            <div class="row mb-3 pb-1">
                                <div class="col-12">
                                    <div class="d-flex align-items-lg-center flex-lg-row flex-column">
                                        <div class="flex-grow-1">
                                        </div>
                                    </div><!-- end card header -->
                                </div>
                                <!--end col-->
                            </div>
                            <!--end row-->

                            <div class="col-xxl-12 col-lg-12">
                                <div class="card">
                                    <div class="card-header fs-5 text-white" href="#collapseSearch" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="collapseSearch" style="background-color: #405189; cursor:pointer;">
                                        <i class="mdi mdi-chevron-down pull-right"></i>
                                        <?=$languageArray['search_records_code'][$language] ?? 'Search Records'?>
                                    </div>
                                    <div id="collapseSearch" class="collapse" aria-labelledby="collapseSearch">
                                        <div class="card-body">
                                            <form action="javascript:void(0);">
                                                <div class="row">
                                                    <div class="col-3" <?= !hasModulePermission('Master Data', 'Projects', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                        <div class="mb-3">
                                                            <label class="form-label"><?=$languageArray['company_code'][$language]?></label>
                                                            <select class="form-select select2" id="companySearch" name="companySearch" required>
                                                                <?php while($rowCompany=mysqli_fetch_assoc($companies2)){ ?>
                                                                    <option value="<?=$rowCompany['id'] ?>" <?=($rowCompany['id'] == $companyId) ? 'selected' : ''?>><?=$rowCompany['name'] ?></option>
                                                                <?php } ?>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label class="form-label"><?=$languageArray['project_code_code'][$language] ?? 'Project Code'?></label>
                                                            <input type="text" class="form-control" id="projectCodeSearch" placeholder="<?=$languageArray['project_code_code'][$language] ?? 'Project Code'?>">
                                                        </div>
                                                    </div>
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label class="form-label"><?=$languageArray['description_code'][$language] ?? 'Description'?></label>
                                                            <input type="text" class="form-control" id="projectDescriptionSearch" placeholder="<?=$languageArray['description_code'][$language] ?? 'Description'?>">
                                                        </div>
                                                    </div>
                                                    <div class="col-lg-12">
                                                        <div class="text-end">
                                                            <button type="submit" class="btn btn-success" id="filterSearch"><i class="bx bx-search-alt"></i> <?=$languageArray['search_code'][$language] ?? 'Search'?></button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-xl-3 col-md-6 add-new-weight">

                                    <!-- /.modal-dialog -->
                                    <div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalScrollableTitle" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-scrollable modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title" id="exampleModalScrollableTitle"><?=$languageArray['add_new_code'][$language] ?? 'Add New'?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close">
                                                    </button>
                                                </div>
                                                <div class="modal-body">
                                                    <form role="form" id="projectForm" class="needs-validation" novalidate autocomplete="off">
                                                        <div class=" row col-12">
                                                            <div class="col-xxl-12 col-lg-12">
                                                                <div class="card bg-light">
                                                                    <div class="card-body">
                                                                        <div class="row">
                                                                            <div class="col-xxl-12 col-lg-12 mb-3" <?= !hasModulePermission('Master Data', 'Projects', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                                                <div class="row">
                                                                                    <label for="company" class="col-sm-4 col-form-label"><?=$languageArray['company_code'][$language]?> <span class="text-danger">*</span></label>
                                                                                    <div class="col-sm-8">
                                                                                        <select class="form-select select2" id="company" name="company" required>
                                                                                            <?php while($rowCompany=mysqli_fetch_assoc($company)){ ?>
                                                                                                <option value="<?=$rowCompany['id'] ?>"><?=$rowCompany['name'] ?></option>
                                                                                            <?php } ?>
                                                                                        </select>
                                                                                        <div class="invalid-feedback">
                                                                                            <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="projectCode" class="col-sm-4 col-form-label"><?=$languageArray['project_code_code'][$language] ?? 'Project Code'?> <span class="text-danger">*</span></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="projectCode" name="projectCode" placeholder="<?=$languageArray['project_code_code'][$language] ?? 'Project Code'?>" required>
                                                                                        <div class="invalid-feedback">
                                                                                            <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="projectDescription" class="col-sm-4 col-form-label"><?=$languageArray['description_code'][$language] ?? 'Description'?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="projectDescription" name="projectDescription" placeholder="<?=$languageArray['description_code'][$language] ?? 'Description'?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <input type="hidden" class="form-control" id="id" name="id">
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="col-lg-12">
                                                            <div class="hstack gap-2 justify-content-end">
                                                                <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language] ?? 'Close'?></button>
                                                                <button type="button" class="btn btn-success" id="submitProject"><?=$languageArray['submit_code'][$language] ?? 'Submit'?></button>
                                                            </div>
                                                        </div><!--end col-->                                                               
                                                    </form>
                                                </div>
                                            </div><!-- /.modal-content -->
                                        </div><!-- /.modal-dialog -->
                                    </div><!-- /.modal -->
                                    <div class="modal fade" id="uploadModal" style="display:none">
                                        <div class="modal-dialog modal-xl" style="max-width: 90%;">
                                            <div class="modal-content">
                                                <form role="form" id="uploadForm">
                                                    <div class="modal-header bg-gray-dark color-palette">
                                                        <h4 class="modal-title"><?=$languageArray['upload_excel_code'][$language] ?? 'Upload Excel'?></h4>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row mb-3" <?= !hasModulePermission('Master Data', 'Projects', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                            <label for="uploadCompany" class="col-sm-2 col-form-label"><?=$languageArray['company_code'][$language]?> <span class="text-danger">*</span></label>
                                                            <div class="col-sm-4">
                                                                <select class="form-select select2" id="uploadCompany" name="uploadCompany" required>
                                                                    <?php while($rowCompany=mysqli_fetch_assoc($companies3)){ ?>
                                                                        <option value="<?=$rowCompany['id'] ?>" <?=($rowCompany['id'] == $companyId) ? 'selected' : ''?>><?=$rowCompany['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <input type="file" id="fileInput">
                                                        <button type="button" id="previewButton"><?=$languageArray['preview_data_code'][$language] ?? 'Preview Data'?></button>
                                                        <div id="previewTable" style="overflow: auto;"></div>
                                                    </div>
                                                    <div class="modal-footer justify-content-between bg-gray-dark color-palette">
                                                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language] ?? 'Close'?></button>
                                                        <button type="button" class="btn btn-success" id="uploadProjects"><?=$languageArray['submit_code'][$language] ?? 'Submit'?></button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div> 
                                    <div class="modal fade" id="errorModal" style="display:none">
                                        <div class="modal-dialog modal-xl" style="max-width: 50%;">
                                            <div class="modal-content">
                                                <div class="modal-header bg-gray-dark color-palette">
                                                    <h4 class="modal-title"><?=$languageArray['error_log_code'][$language] ?? 'Error Log'?></h4>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="row">
                                                        <div class="form-group">
                                                            <ol id="errorList" class="text-danger mt-2" style="padding-left: 20px;"></ol>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div> <!-- end row-->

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
                                                                <h5 class="card-title mb-0 text-white"><?=$languageArray['previous_records_code'][$language] ?? 'Previous Records'?></h5>
                                                            </div>
                                                            <div class="flex-shrink-0">
                                                                <?php if(hasModulePermission('Master Data', 'Projects', ['download_template'])): ?>
                                                                <a href="template/Project_Template.xlsx" download>
                                                                    <button type="button" id="downloadTemplate" class="btn btn-info waves-effect waves-light">
                                                                        <i class="ri-file-pdf-line align-middle me-1"></i>
                                                                        <?=$languageArray['download_template_code'][$language] ?? 'Download Template'?>
                                                                    </button>
                                                                </a>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Projects', ['upload_excel'])): ?>
                                                                <button type="button" id="uploadExcel" class="btn btn-success waves-effect waves-light">
                                                                    <i class="ri-file-pdf-line align-middle me-1"></i>
                                                                    <?=$languageArray['upload_excel_code'][$language] ?? 'Upload Excel'?>
                                                                </button>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Projects', ['cancelled'])): ?>
                                                                <button type="button" id="multiDeactivate" class="btn btn-warning waves-effect waves-light">
                                                                    <i class="ri-delete-bin-fill align-middle me-1"></i>
                                                                    <?=$languageArray['delete_code'][$language] ?? 'Delete'?>
                                                                </button>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Projects', ['create'])): ?>
                                                                <button type="button" id="addProject" class="btn btn-success waves-effect waves-light" data-bs-toggle="modal" data-bs-target="#addModal">
                                                                    <i class="ri-add-circle-line align-middle me-1"></i>
                                                                    <?=$languageArray['add_new_code'][$language] ?? 'Add New'?>
                                                                </button>
                                                                <?php endif; ?>
                                                            </div> 
                                                        </div> 
                                                    </div>
                                                    <div class="card-body">
                                                        <table id="projectTable" class="table table-bordered nowrap table-striped align-middle" style="width:100%">
                                                            <thead>
                                                                <tr>
                                                                    <th><input type="checkbox" id="selectAllCheckbox" class="selectAllCheckbox"></th>
                                                                    <th><?=$languageArray['company_code'][$language] ?? 'Company'?></th>
                                                                    <th><?=$languageArray['project_code_code'][$language] ?? 'Project Code'?></th>
                                                                    <th><?=$languageArray['description_code'][$language] ?? 'Description'?></th>
                                                                    <th><?=$languageArray['status_code'][$language] ?? 'Status'?></th>
                                                                    <th><?=$languageArray['action_code'][$language] ?? 'Action'?><?=actionPermissionNote([hasModulePermission('Master Data', 'Projects', ['edit']), hasModulePermission('Master Data', 'Projects', ['cancelled'])])?></th>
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

                        </div> <!-- end .h-100-->
                    </div> <!-- end col -->
                </div>
                <!-- container-fluid -->
            </div>
            <!-- End Page-content -->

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
    <script src="plugins/datatables/jquery.dataTables.js"></script>
    <script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
    <script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
    <script src="plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
    <script src="plugins/datatables-buttons/js/buttons.print.min.js"></script>
    <script src="plugins/datatables-buttons/js/buttons.html5.min.js"></script>
    <script src="assets/js/pages/datatables.init.js"></script>

    <script type="text/javascript">
        var table;
        var permissions = <?= json_encode($_SESSION['permissions'] ?? []) ?>;
        var isSADMIN = <?= json_encode($_SESSION['roles'] == 'SADMIN') ?>;
        var sessionCompanyId = <?= intval($_SESSION['company_id'] ?? 0) ?>;

        $(function () {
            // Initialize all Select2 elements in the modal
            $('#collapseSearch .select2').select2({
                allowClear: true,
                placeholder: "Please Select",
                dropdownParent: $('#collapseSearch') // Ensures dropdown is not cut off
            });

            // Initialize all Select2 elements in the modal
            $('#addModal .select2').select2({
                allowClear: true,
                placeholder: "Please Select",
                dropdownParent: $('#addModal') // Ensures dropdown is not cut off
            });

            // Initialize all Select2 elements in the upload modal
            $('#uploadModal .select2').select2({
                allowClear: true,
                placeholder: "Please Select",
                dropdownParent: $('#uploadModal') // Ensures dropdown is not cut off
            });

            // Apply custom styling to Select2 elements in addModal
            $('.select2-container .select2-selection--single').css({
                'padding-top': '4px',
                'padding-bottom': '4px',
                'height': 'auto'
            });

            $('.select2-container .select2-selection__arrow').css({
                'padding-top': '33px',
                'height': 'auto'
            });

            $('#selectAllCheckbox').on('change', function() {
                var checkboxes = $('#projectTable tbody input[type="checkbox"]');
                checkboxes.prop('checked', $(this).prop('checked')).trigger('change');
            });

            renderTable();

            $('#filterSearch').on('click', function() {
                renderTable();
            });

            $('#submitProject').on('click', function(){
                if($('#projectForm').valid()){
                    $('#spinnerLoading').show();
                    var action = $('#addModal').find('#id').val() ? 'update' : 'create';
                    $.post('php/modules/project/index.php', $('#projectForm').serialize() + '&action=' + action, function(data){
                        var obj = JSON.parse(data);
                        if(obj.status === 'success') {
                            table.ajax.reload();
                            $('#spinnerLoading').hide();
                            $('#addModal').modal('hide');
                            toastr["success"](obj.message, "Success:");
                        }
                        else if(obj.status === 'failed') {
                            $('#spinnerLoading').hide();
                            toastr["error"](obj.message, "Failed:");
                        }
                        else {
                            toastr["error"]("Something went wrong!", "Failed:");
                        }
                    });
                }
            });

            $('#addProject').on('click', function(){
                $('#addModal').find('#id').val("");
                $('#addModal').find('#projectCode').val("");
                $('#addModal').find('#projectDescription').val("");
                $('#addModal').find('#company').val($('#companySearch').val() || sessionCompanyId).trigger('change');

                // Remove Validation Error Message
                $('#addModal .is-invalid').removeClass('is-invalid');

                $('#addModal').modal('show');
                
                $('#projectForm').validate({
                    errorElement: 'span',
                    errorPlacement: function (error, element) {
                        error.addClass('invalid-feedback');
                        element.closest('.form-group').append(error);
                    },
                    highlight: function (element, errorClass, validClass) {
                        $(element).addClass('is-invalid');
                    },
                    unhighlight: function (element, errorClass, validClass) {
                        $(element).removeClass('is-invalid');
                    }
                });
            });

            $('#uploadProjects').on('click', function(){
                $('#spinnerLoading').show();
                var formData = $('#uploadForm').serializeArray();
                var data = [];
                var rowIndex = -1;
                formData.forEach(function(field) {
                var match = field.name.match(/([a-zA-Z0-9]+)\[(\d+)\]/);
                if (match) {
                    var fieldName = match[1];
                    var index = parseInt(match[2], 10);
                    if (index !== rowIndex) {
                    rowIndex = index;
                    data.push({});
                    }
                    data[index][fieldName] = field.value;
                }
                });

                // Company is only used for users with view_all_companies; backend enforces session company otherwise
                var uploadCompany = $('#uploadModal').find('#uploadCompany').val() || '';

                // Send the JSON array to the server
                $.ajax({
                    url: 'php/modules/project/index.php?action=upload&company=' + encodeURIComponent(uploadCompany),
                    type: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify(data),
                    success: function(response) {
                        var obj = JSON.parse(response);
                        if (obj.status === 'success') {
                            $('#spinnerLoading').hide();
                            $('#uploadModal').modal('hide');
                            toastr["success"](obj.message, "Success:");
                            $('#projectTable').DataTable().ajax.reload(null, false);
                        }
                        else if (obj.status === 'failed') {
                            $('#spinnerLoading').hide();
                            toastr["error"](obj.message, "Failed:");
                        }
                        else if (obj.status === 'error') {
                            $('#spinnerLoading').hide();
                            $('#uploadModal').modal('hide');
                            $('#projectTable').DataTable().ajax.reload(null, false);
                            $('#errorModal').find('#errorList').empty();
                            var errorMessage = obj.message;
                            for (var i = 0; i < errorMessage.length; i++) {
                                $('#errorModal').find('#errorList').append(`<li>${errorMessage[i]}</li>`);
                            }
                            $('#errorModal').modal('show');
                        }
                        else {
                            $('#spinnerLoading').hide();
                            toastr["error"]("Failed to save", "Failed:");
                        }
                    }
                });
            });

            $('#uploadExcel').on('click', function(){
                $('#previewTable').html('');
                $('#fileInput').val('');
                $('#uploadModal').find('#uploadCompany').val(sessionCompanyId).trigger('change');
                $('#uploadModal').modal('show');

                $('#uploadForm').validate({
                    errorElement: 'span',
                    errorPlacement: function (error, element) {
                        error.addClass('invalid-feedback');
                        element.closest('.form-group').append(error);
                    },
                    highlight: function (element, errorClass, validClass) {
                        $(element).addClass('is-invalid');
                    },
                    unhighlight: function (element, errorClass, validClass) {
                        $(element).removeClass('is-invalid');
                    }
                });
            });

            $('#uploadModal').find('#previewButton').on('click', function(){
                var fileInput = document.getElementById('fileInput');
                var file = fileInput.files[0];
                var reader = new FileReader();
                
                reader.onload = function(e) {
                    var data = e.target.result;
                    // Process data and display preview
                    displayPreview(data);
                };

                reader.readAsBinaryString(file);
            });

            $('#multiDeactivate').on('click', function () {
                $('#spinnerLoading').show();
                var selectedIds = [];

                $("#projectTable tbody input[type='checkbox']").each(function () {
                    if (this.checked) {
                        selectedIds.push($(this).val());
                    }
                });

                if (selectedIds.length > 0) {
                    if (confirm('Are you sure you want to delete these projects?')) {
                        $.post('php/modules/project/index.php', {action: 'delete', id: selectedIds, type: 'MULTI'}, function(data){
                            var obj = JSON.parse(data);
                            
                            if(obj.status === 'success'){
                                table.ajax.reload();
                                toastr["success"](obj.message, "Success:");
                                $('#spinnerLoading').hide();
                            }
                            else if(obj.status === 'failed'){
                                toastr["error"](obj.message, "Failed:");
                                $('#spinnerLoading').hide();
                            }
                            else{
                                toastr["error"]("Something wrong when activate", "Failed:");
                                $('#spinnerLoading').hide();
                            }
                        });
                    }

                    $('#spinnerLoading').hide();
                } 
                else {
                    alert("Please select at least one project to delete.");
                    $('#spinnerLoading').hide();
                }     
            });
        });

        function renderTable(){
            var companyId = $('#companySearch').val() || '';
            var projectCode = $('#projectCodeSearch').val() || '';
            var projectDescription = $('#projectDescriptionSearch').val() || '';

            // Destroy old DataTables if exist
            if ($.fn.DataTable.isDataTable('#projectTable')) {
                $("#projectTable").DataTable().clear().destroy();
            }

            table = $("#projectTable").DataTable({
                "responsive": true,
                "autoWidth": false,
                'processing': true,
                'serverSide': true,
                'serverMethod': 'post',
                'ajax': {
                    'url':'php/modules/project/index.php',
                    'data': { action: 'getAll', companyId: companyId, projectCode: projectCode, projectDescription: projectDescription }
                },
                'columns': [
                    {
                        data: 'id',
                        className: 'select-checkbox',
                        orderable: false,
                        render: function (data, type, row) {
                            return '<input type="checkbox" class="select-checkbox" id="checkbox_' + data + '" value="'+data+'"/>';
                        }
                    },
                    { data: 'company_name' },
                    { data: 'project_code' },
                    { data: 'project_description' },
                    {
                        data: 'id',
                        render: function ( data, type, row ) {
                            if (row.status == '1'){
                                return '<button title="Reactivate" type="button" id="reactivate'+data+'" onclick="reactivate('+data+')" class="btn btn-warning btn-sm">Reactivate</button>';
                            }else{
                                return 'Active';
                            }
                        }
                    },
                    {
                        data: 'id',
                        responsivePriority: 1,
                        render: function ( data, type, row ) {
                            if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Projects'] && ['edit', 'cancelled'].some(p => permissions['Master Data']['Projects'].includes(p)))) {
                                var buttons = `
                                    <div class="dropdown d-inline-block">
                                        <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="ri-more-fill align-middle"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">`;

                                if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Projects'] && permissions['Master Data']['Projects'].includes('edit'))) {
                                    buttons += `
                                            <li>
                                                <a class="dropdown-item edit-item-btn" id="edit${data}" onclick="edit(${data})">
                                                    <i class="ri-pencil-fill align-bottom me-2 text-muted"></i> <?=$languageArray['edit_code'][$language] ?? 'Edit'?>
                                                </a>
                                            </li>`;
                                }

                                if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Projects'] && permissions['Master Data']['Projects'].includes('cancelled'))) {
                                    buttons += `
                                            <li>
                                                <a class="dropdown-item remove-item-btn" id="deactivate${data}" onclick="deactivate(${data})">
                                                    <i class="ri-delete-bin-fill align-bottom me-2 text-muted"></i> <?=$languageArray['delete_code'][$language] ?? 'Delete'?>
                                                </a>
                                            </li>`;
                                }

                                buttons += `
                                        </ul>
                                    </div>`;

                                return buttons;
                            }

                            return '';
                        }
                    }
                ]
            });
        }

        function edit(id){
            $('#spinnerLoading').show();
            $.post('php/modules/project/index.php', {action: 'get', id: id}, function(data)
            {
                var obj = JSON.parse(data);
                if(obj.status === 'success'){
                    $('#addModal').find('#id').val(obj.data.id);
                    $('#addModal').find('#projectCode').val(obj.data.project_code);
                    $('#addModal').find('#projectDescription').val(obj.data.project_description);
                    $('#addModal').find('#company').val(obj.data.company).trigger('change');

                    // Remove Validation Error Message
                    $('#addModal .is-invalid').removeClass('is-invalid');

                    $('#addModal').modal('show');

                    $('#projectForm').validate({
                        errorElement: 'span',
                        errorPlacement: function (error, element) {
                            error.addClass('invalid-feedback');
                            element.closest('.form-group').append(error);
                        },
                        highlight: function (element, errorClass, validClass) {
                            $(element).addClass('is-invalid');
                        },
                        unhighlight: function (element, errorClass, validClass) {
                            $(element).removeClass('is-invalid');
                        }
                    });
                }
                else if(obj.status === 'failed'){
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }
                else{
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }
                $('#spinnerLoading').hide();
            });
        }

        function deactivate(id){
            $('#spinnerLoading').show();
            if (confirm('Are you sure you want to delete this project?')) {
                $.post('php/modules/project/index.php', {action: 'delete', id: id}, function(data){
                    var obj = JSON.parse(data);

                    if(obj.status === 'success'){
                        table.ajax.reload();
                        $('#spinnerLoading').hide();
                        toastr["success"](obj.message, "Success:");
                    }
                    else if(obj.status === 'failed'){
                        $('#spinnerLoading').hide();
                        toastr["error"](obj.message, "Failed:");
                    }
                    else{
                        $('#spinnerLoading').hide();
                        toastr["error"](obj.message, "Failed:");
                    }
                });
            }
            $('#spinnerLoading').hide();
        }

        function displayPreview(data) {
            // Parse the Excel data
            var workbook = XLSX.read(data, { type: 'binary' });

            // Get the first sheet
            var sheetName = workbook.SheetNames[0];
            var sheet = workbook.Sheets[sheetName];

            // Convert the sheet to an array of objects
            var jsonData = XLSX.utils.sheet_to_json(sheet, { header: 1 });

            // Get the headers
            var headers = jsonData[0];

            // Ensure we handle cases where there may be less than 2 columns
            while (headers.length < 2) {
                headers.push(''); // Adding empty headers to reach 2 columns
            }

            // Create HTML table headers
            var htmlTable = '<table style="width:30%;"><thead><tr>';
            headers.forEach(function(header) {
                htmlTable += '<th>' + header + '</th>';
            });
            htmlTable += '</tr></thead><tbody>';

            // Iterate over the data and create table rows
            for (var i = 1; i < jsonData.length; i++) {
                htmlTable += '<tr>';
                var rowData = jsonData[i];

                // Ensure we handle cases where there may be less than 2 cells in a row
                while (rowData.length < 2) {
                    rowData.push(''); // Adding empty cells to reach 2 columns
                }

                for (var j = 0; j < 2; j++) {
                    var cellData = rowData[j];
                    var formattedData = cellData;

                    // Check if cellData is a valid Excel date serial number and format it to DD/MM/YYYY
                    if (typeof cellData === 'number' && cellData > 0) {
                        var excelDate = XLSX.SSF.parse_date_code(cellData);
                    }

                    htmlTable += '<td><input type="text" id="'+headers[j].replace(/[^a-zA-Z0-9]/g, '')+(i-1)+'" name="'+headers[j].replace(/[^a-zA-Z0-9]/g, '')+'['+(i-1)+']" value="' + (formattedData == null ? '' : formattedData) + '" /></td>';
                }
                htmlTable += '</tr>';
            }

            htmlTable += '</tbody></table>';

            var previewTable = document.getElementById('previewTable');
            previewTable.innerHTML = htmlTable;
        }

        function reactivate(id) {
        if (confirm('Do you want to reactivate this project?')) {
            $('#spinnerLoading').show();
            $.post('php/modules/project/index.php', {action: 'reactivate', id: id}, function(data){
                var obj = JSON.parse(data);

                if(obj.status === 'success'){
                    table.ajax.reload();
                    $('#spinnerLoading').hide();
                    toastr["success"](obj.message, "Success:");
                }
                else if(obj.status === 'failed'){
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }
                else{
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }

                $('#spinnerLoading').hide();
            });
        }

        $('#spinnerLoading').hide();
        }
    </script>
</body>
</html>
