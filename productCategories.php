<?php include 'layouts/session.php'; ?>
<?php include 'layouts/head-main.php'; ?>
<?php
    $companyId = $_SESSION['company_id'];
    if (!hasModulePermission('Master Data', 'Product Category', ['view'])){
        header('Location: no-permission.php');
        exit;
    }

    if (!hasModulePermission('Master Data', 'Product Category', ['view_all_companies'])){
        // Get companies
        $company_ids = implode(',', array_map('intval', $_SESSION['company_ids']));
        $companies = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
        $companies2 = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
        $companies3 = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
    }else{
        $companies = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
        $companies2 = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
        $companies3 = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
    }
?>

<head>
    <title><?=$languageArray['product_category_code'][$language] ?? 'Product Categories'?> | Synctronix - Weighing System</title>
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
                                                    <div class="col-3" <?= !hasModulePermission('Master Data', 'Product Category', ['view_all_companies']) ? "style='display:none'" : '' ?>>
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
                                                            <label class="form-label"><?=$languageArray['category_name_code'][$language] ?? 'Category Name'?></label>
                                                            <input type="text" class="form-control" id="categoryNameSearch" placeholder="<?=$languageArray['category_name_code'][$language] ?? 'Category Name'?>">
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
                                                    <form role="form" id="productCategoryForm" class="needs-validation" novalidate autocomplete="off">
                                                        <div class="row gx-3 gy-2">
                                                            <div class="col-md-6" <?= !hasModulePermission('Master Data', 'Product Category', ['view_all_companies']) ? "style='display:none'" : '' ?>
                                                                <label for="company" class="form-label mb-1"><?=$languageArray['company_code'][$language]?> <span class="text-danger">*</span></label>
                                                                <select class="form-select select2" id="company" name="company" required>
                                                                    <?php
                                                                        $companySawnTimberMap = [];
                                                                        while($rowCompany=mysqli_fetch_assoc($companies)){
                                                                            $companySawnTimberMap[$rowCompany['id']] = $rowCompany['has_sawn_timber'] ?? 'N';
                                                                    ?>
                                                                        <option value="<?=$rowCompany['id'] ?>"><?=$rowCompany['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                                <div class="invalid-feedback">
                                                                    <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label for="categoryCode" class="form-label mb-1"><?=$languageArray['category_code_code'][$language] ?? 'Category Code'?> <span class="text-danger">*</span></label>
                                                                <input type="text" class="form-control" id="categoryCode" name="categoryCode" placeholder="<?=$languageArray['category_code_code'][$language] ?? 'Category Code'?>" maxlength="20" required>
                                                                <div class="invalid-feedback">
                                                                    <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label for="categoryName" class="form-label mb-1"><?=$languageArray['category_name_code'][$language] ?? 'Category Name'?> <span class="text-danger">*</span></label>
                                                                <input type="text" class="form-control" id="categoryName" name="categoryName" placeholder="<?=$languageArray['category_name_code'][$language] ?? 'Category Name'?>" required>
                                                                <div class="invalid-feedback">
                                                                    <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label for="postToSql" class="form-label mb-1"><?=$languageArray['post_to_sql_code'][$language] ?? 'Post to SQL'?> <span class="text-danger">*</span></label>
                                                                <select class="form-select" id="postToSql" name="postToSql" required>
                                                                    <option value=""><?=$languageArray['please_select_code'][$language] ?? 'Please Select'?></option>
                                                                    <option value="Y"><?=$languageArray['yes_code'][$language] ?? 'Yes'?></option>
                                                                    <option value="N"><?=$languageArray['no_code'][$language] ?? 'No'?></option>
                                                                </select>
                                                                <div class="invalid-feedback">
                                                                    <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label for="sqlStockGroup" class="form-label mb-1"><?=$languageArray['sql_stock_group_code'][$language] ?? 'SQL Stock Group'?></label>
                                                                <input type="text" class="form-control" id="sqlStockGroup" readonly>
                                                            </div>
                                                            <div class="col-md-6" id="isSawnTimberWrapper" style="display:none">
                                                                <label for="isSawnTimber" class="form-label mb-1"><?=$languageArray['sawn_timber_code'][$language] ?? 'Sawn Timber'?></label>
                                                                <select class="form-select" id="isSawnTimber" name="isSawnTimber">
                                                                    <option value="N"><?=$languageArray['no_code'][$language] ?? 'No'?></option>
                                                                    <option value="Y"><?=$languageArray['yes_code'][$language] ?? 'Yes'?></option>
                                                                </select>
                                                            </div>
                                                            <div class="col-12">
                                                                <label for="transactionStatus" class="form-label mb-1"><?=$languageArray['transaction_status_code'][$language] ?? 'Transaction Status'?> <span class="text-danger">*</span></label>
                                                                <select id="transactionStatus" name="transactionStatus[]" class="form-select select2" multiple="multiple" required>
                                                                    <option value="Sales"><?=$languageArray['dispatch_code'][$language]?></option>
                                                                    <option value="Purchase"><?=$languageArray['receiving_code'][$language]?></option>
                                                                    <!-- <option value="Local"><?=$languageArray['internal_transfer_code'][$language]?></option> -->
                                                                    <option value="Port"><?=$languageArray['trx_to_port_code'][$language]?></option>
                                                                    <option value="Misc"><?=$languageArray['miscellaneous_code'][$language]?></option>
                                                                    <option value="Production"><?=$languageArray['production_code'][$language]?></option>
                                                                </select>
                                                                <div class="invalid-feedback">
                                                                    <?=$languageArray['please_fill_in_the_field_code'][$language] ?? 'Please fill in the field'?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <input type="hidden" class="form-control" id="id" name="id">
                                                    </form>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language] ?? 'Close'?></button>
                                                    <button type="button" class="btn btn-success" id="submitProductCategory"><?=$languageArray['submit_code'][$language] ?? 'Submit'?></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal fade" id="uploadModal" style="display:none">
                                        <div class="modal-dialog modal-xl" style="max-width: 90%;">
                                            <div class="modal-content">
                                                <form role="form" id="uploadForm">
                                                    <div class="modal-header bg-gray-dark color-palette">
                                                        <h4 class="modal-title"><?=$languageArray['upload_excel_code'][$language] ?? 'Upload Excel'?></h4>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row mb-3" <?= !hasModulePermission('Master Data', 'Product Category', ['view_all_companies']) ? "style='display:none'" : '' ?>>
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
                                                        <button type="button" class="btn btn-success" id="uploadProductCategories"><?=$languageArray['submit_code'][$language] ?? 'Submit'?></button>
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
                                    <div class="modal fade" id="reassignModal" tabindex="-1" role="dialog" aria-labelledby="reassignModalTitle" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-scrollable modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title" id="reassignModalTitle"><?=$languageArray['reassign_category_code'][$language] ?? 'Reassign Category'?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="text-muted"><?=$languageArray['reassign_category_desc_code'][$language] ?? 'The categories below are still assigned to items. Please select a new category for these items before deleting.'?></p>
                                                    <table class="table table-bordered align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th style="width:25%"><?=$languageArray['category_code'][$language] ?? 'Category'?></th>
                                                                <th style="width:40%"><?=$languageArray['items_code'][$language] ?? 'Items'?></th>
                                                                <th style="width:35%"><?=$languageArray['new_category_code'][$language] ?? 'New Category'?> <span class="text-danger">*</span></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="reassignTableBody"></tbody>
                                                    </table>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language] ?? 'Close'?></button>
                                                    <button type="button" class="btn btn-danger" id="confirmReassignDelete"><i class="ri-delete-bin-fill align-middle me-1"></i> <?=$languageArray['delete_code'][$language] ?? 'Delete'?></button>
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
                                                            <div class="flex-shrink-0 d-flex gap-2">
                                                                <?php if(hasModulePermission('Master Data', 'Product Category', ['download_template']) || hasModulePermission('Master Data', 'Product Category', ['upload_excel'])): ?>
                                                                <div class="dropdown">
                                                                    <button type="button" class="btn btn-info dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                                                        <i class="ri-file-excel-2-line align-middle me-1"></i> <?=$languageArray['import_code'][$language] ?? 'Import'?>
                                                                    </button>
                                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                                        <?php if(hasModulePermission('Master Data', 'Product Category', ['download_template'])): ?>
                                                                        <li><a id="downloadTemplate" class="dropdown-item" href="template/Product_Category_Template.xlsx" download><i class="ri-download-2-line align-middle me-2 text-muted"></i><?=$languageArray['download_template_code'][$language] ?? 'Download Template'?></a></li>
                                                                        <?php endif; ?>
                                                                        <?php if(hasModulePermission('Master Data', 'Product Category', ['upload_excel'])): ?>
                                                                        <li><button type="button" id="uploadExcel" class="dropdown-item"><i class="ri-upload-2-line align-middle me-2 text-muted"></i><?=$languageArray['upload_excel_code'][$language] ?? 'Upload Excel'?></button></li>
                                                                        <?php endif; ?>
                                                                    </ul>
                                                                </div>
                                                                <?php endif; ?>
                                                                <?php if(hasModulePermission('Master Data', 'Product Category', ['pull_from_sql']) || hasModulePermission('Master Data', 'Product Category', ['post_to_sql'])): ?>
                                                                <div class="dropdown">
                                                                    <button type="button" class="btn btn-warning dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                                                        <i class="ri-database-2-line align-middle me-1"></i> SQL
                                                                    </button>
                                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                                        <?php if(hasModulePermission('Master Data', 'Product Category', ['pull_from_sql'])): ?>
                                                                        <li><button type="button" id="pullSql" class="dropdown-item"><i class="ri-download-cloud-2-line align-middle me-2 text-muted"></i><?=$languageArray['pull_from_sql_code'][$language] ?? 'Pull From SQL'?></button></li>
                                                                        <?php endif; ?>
                                                                        <?php if(hasModulePermission('Master Data', 'Product Category', ['post_to_sql'])): ?>
                                                                        <li><button type="button" id="postSqlBulk" class="dropdown-item"><i class="ri-upload-cloud-2-line align-middle me-2 text-muted"></i><?=$languageArray['post_to_sql_code'][$language] ?? 'Post to SQL'?></button></li>
                                                                        <?php endif; ?>
                                                                    </ul>
                                                                </div>
                                                                <?php endif; ?>
                                                                <?php if(hasModulePermission('Master Data', 'Product Category', ['cancelled'])): ?>
                                                                <button type="button" id="multiDeactivate" class="btn btn-danger waves-effect waves-light" disabled>
                                                                    <i class="ri-delete-bin-fill align-middle me-1"></i> <?=$languageArray['delete_code'][$language] ?? 'Delete'?> <span id="selectedCount"></span>
                                                                </button>
                                                                <?php endif; ?>
                                                                <?php if(hasModulePermission('Master Data', 'Product Category', ['create'])): ?>
                                                                <button type="button" id="addProductCategory" class="btn btn-success waves-effect waves-light" data-bs-toggle="modal" data-bs-target="#addModal">
                                                                    <i class="ri-add-circle-line align-middle me-1"></i> <?=$languageArray['add_new_code'][$language] ?? 'Add New'?>
                                                                </button>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div> 
                                                    </div>
                                                    <div class="card-body">
                                                        <table id="productCategoryTable" class="table md-list table-bordered nowrap table-striped align-middle" style="width:100%">
                                                            <thead>
                                                                <tr>
                                                                    <th><input type="checkbox" id="selectAllCheckbox" class="selectAllCheckbox"></th>
                                                                    <th><?=$languageArray['company_code'][$language]?></th>
                                                                    <th><?=$languageArray['category_code_code'][$language] ?? 'Category Code'?></th>
                                                                    <th><?=$languageArray['category_name_code'][$language] ?? 'Category Name'?></th>
                                                                    <th><?=$languageArray['post_to_sql_code'][$language] ?? 'Post to SQL'?></th>
                                                                    <th><?=$languageArray['sql_stock_group_code'][$language] ?? 'SQL Stock Group'?></th>
                                                                    <th><?=$languageArray['dispatch_code'][$language] ?? 'Sales'?></th>
                                                                    <th><?=$languageArray['receiving_code'][$language] ?? 'Purchase'?></th>
                                                                    <!-- <th><?=$languageArray['local_code'][$language] ?? 'Local'?></th> -->
                                                                    <th><?=$languageArray['trx_to_port_code'][$language] ?? 'Transfer to Port'?></th>
                                                                    <th><?=$languageArray['miscellaneous_code'][$language] ?? 'Misc'?></th>
                                                                    <th><?=$languageArray['production_code'][$language] ?? 'Production'?></th>
                                                                    <th><?=$languageArray['sawn_timber_code'][$language] ?? 'Sawn Timber'?></th>
                                                                    <th><?=$languageArray['action_code'][$language] ?? 'Action'?><?=actionPermissionNote([hasModulePermission('Master Data', 'Product Category', ['edit']), hasModulePermission('Master Data', 'Product Category', ['cancelled'])])?></th>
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
var companySawnTimberMap = <?= json_encode($companySawnTimberMap ?? []) ?>;
var pendingDeleteIds = null;
var pendingDeleteType = null;
var reassignLang = {
    pleaseSelect: <?= json_encode($languageArray['please_select_code'][$language] ?? 'Please Select') ?>,
    selectNewCategory: <?= json_encode($languageArray['please_select_new_category_code'][$language] ?? 'Please select a new category for all tied items.') ?>,
    noOtherCategory: <?= json_encode($languageArray['no_other_category_code'][$language] ?? 'No other category available for this company. Please create one first.') ?>
};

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

    // Show the Sawn Timber field only when the selected company has Sawn Timber tied to it
    $('#addModal').find('#company').on('change', function(){
        var companyId = $(this).val();
        if (companySawnTimberMap[companyId] === 'Y') {
            $('#isSawnTimberWrapper').show();
        } else {
            $('#isSawnTimberWrapper').hide();
            $('#isSawnTimber').val('N');
        }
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
        var checkboxes = $('#productCategoryTable tbody input[type="checkbox"]');
        checkboxes.prop('checked', $(this).prop('checked')).trigger('change');
    });

    renderTable();

    $('#filterSearch').on('click', function() {
        renderTable();
    });

    $('#submitProductCategory').on('click', function(){
        if($('#productCategoryForm').valid()){
            $('#spinnerLoading').show();
            var action = $('#addModal').find('#id').val() ? 'update' : 'create';
            $.post('php/modules/productCategory/index.php', $('#productCategoryForm').serialize() + '&action=' + action, function(data){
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

    $('#addProductCategory').on('click', function(){
        $('#addModal').find('#id').val("");
        $('#addModal').find('#sqlStockGroup').val("");
        $('#addModal').find('#company').val($('#companySearch').val() || sessionCompanyId).trigger('change');
        $('#addModal').find('#categoryCode').val("").prop('readonly', false);
        $('#addModal').find('#categoryName').val("");
        $('#addModal').find('#postToSql').val("");
        $('#addModal').find('#transactionStatus').val(null).trigger('change');
        $('#addModal').find('#isSawnTimber').val("N");

        // Remove Validation Error Message
        $('#addModal .is-invalid').removeClass('is-invalid');

        $('#addModal').modal('show');
        
        $('#productCategoryForm').validate({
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

    $('#uploadProductCategories').on('click', function(){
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
            url: 'php/modules/productCategory/index.php?action=upload&company=' + encodeURIComponent(uploadCompany),
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(data),
            success: function(response) {
                var obj = JSON.parse(response);
                if (obj.status === 'success') {
                    $('#spinnerLoading').hide();
                    $('#uploadModal').modal('hide');
                    toastr["success"](obj.message, "Success:");
                    $('#productCategoryTable').DataTable().ajax.reload(null, false);
                }
                else if (obj.status === 'failed') {
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }
                else if (obj.status === 'error') {
                    $('#spinnerLoading').hide();
                    $('#uploadModal').modal('hide');
                    $('#productCategoryTable').DataTable().ajax.reload(null, false);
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

    $('#pullSql').on('click', function () {
        if (!confirm('Pull stock groups from SQL? Categories linked to the same group will be updated.')) {
            return;
        }

        var button = $(this);
        button.prop('disabled', true);
        $('#spinnerLoading').show();

        $.post('php/modules/productCategory/index.php', {action: 'pull', company: $('#companySearch').val() || ''}, function (data) {
            var obj = JSON.parse(data);

            if (obj.status === 'success') {
                toastr["success"](obj.message, "Success:");
                table.ajax.reload();
            }
            else {
                toastr["error"](obj.message, "Failed:");
            }
        }).fail(function () {
            toastr["error"]("Failed to pull from SQL", "Failed:");
        }).always(function () {
            button.prop('disabled', false);
            $('#spinnerLoading').hide();
        });
    });

    $('#postSqlBulk').on('click', function () {
        var selectedIds = [];

        $("#productCategoryTable tbody input[type='checkbox']").each(function () {
            if (this.checked) {
                selectedIds.push($(this).val());
            }
        });

        if (!confirm(<?=json_encode($languageArray['confirm_post_sql_code'][$language] ?? 'Are you sure you want to post to SQL?')?>)) {
            return;
        }

        var button = $(this);
        button.prop('disabled', true);
        sendPostToSql(selectedIds, function () {
            button.prop('disabled', false);
        });
    });

    $('#multiDeactivate').on('click', function () {
        $('#spinnerLoading').show();
        var selectedIds = [];

        $("#productCategoryTable tbody input[type='checkbox']").each(function () {
            if (this.checked) {
                selectedIds.push($(this).val());
            }
        });

        if (selectedIds.length > 0) {
            // Ask user to reassign tied items first, otherwise continue with normal delete
            checkTiedItems(selectedIds, 'MULTI', function(){
                if (confirm('Are you sure you want to delete these product categories?')) {
                    $.post('php/modules/productCategory/index.php', {action: 'delete', id: selectedIds, type: 'MULTI'}, function(data){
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
            });
        }
        else {
            alert("Please select at least one product categories to delete.");
            $('#spinnerLoading').hide();
        }     
    });
});

function renderTable(){
    var companyId = $('#companySearch').val() || '';
    var categoryName = $('#categoryNameSearch').val() || '';

    // Destroy old DataTables if exist
    if ($.fn.DataTable.isDataTable('#productCategoryTable')) {
        $("#productCategoryTable").DataTable().clear().destroy();
    }

    table = $("#productCategoryTable").DataTable({
        "responsive": true,
        "autoWidth": false,
        'processing': true,
        'serverSide': true,
        'serverMethod': 'post',
        'ajax': {
            'url':'php/modules/productCategory/index.php',
            'data': { action: 'getAll', companyId: companyId, categoryName: categoryName }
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
            {
                data: 'category_code',
                render: function (data, type) {
                    if (type !== 'display') {
                        return data;
                    }
                    return $('<div>').text(data || '-').html();
                }
            },
            { data: 'category_name' },
            { data: 'post_to_sql' },
            {
                data: 'sql_stock_group',
                render: function (data, type) {
                    if (type !== 'display') {
                        return data;
                    }
                    return $('<div>').text(data || '-').html();
                }
            },
            { data: 'is_sales' },
            { data: 'is_purchase' },
            // { data: 'is_local' },
            { data: 'is_port' },
            { data: 'is_misc' },
            { data: 'is_production' },
            { data: 'is_sawn_timber' },
            {
                data: 'id',
                orderable: false,
                responsivePriority: 1,
                render: function ( data, type, row ) {
                    if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Product Category'] && ['edit', 'cancelled', 'post_to_sql'].some(p => permissions['Master Data']['Product Category'].includes(p)))) {
                        var buttons = `
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="ri-more-fill align-middle"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">`;

                        if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Product Category'] && permissions['Master Data']['Product Category'].includes('edit'))) {
                            buttons += `
                                    <li>
                                        <a class="dropdown-item edit-item-btn" id="edit${data}" onclick="edit(${data})">
                                            <i class="ri-pencil-fill align-bottom me-2 text-muted"></i> <?=$languageArray['edit_code'][$language] ?? 'Edit'?>
                                        </a>
                                    </li>`;
                        }

                        if (row.post_to_sql === 'Yes' && row.is_manual === 'Y' && (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Product Category'] && permissions['Master Data']['Product Category'].includes('post_to_sql')))) {
                            buttons += `
                                    <li>
                                        <a class="dropdown-item" id="postSql${data}" onclick="postToSql(${data})">
                                            <i class="ri-upload-cloud-2-fill align-bottom me-2 text-muted"></i> <?=$languageArray['post_to_sql_code'][$language] ?? 'Post to SQL'?>
                                        </a>
                                    </li>`;
                        }

                        if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Product Category'] && permissions['Master Data']['Product Category'].includes('cancelled'))) {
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
        ],
        'rowCallback': function(row, data) {
            // Not yet in SQL (only categories that post to SQL)
            if (data.is_manual === 'Y' && data.post_to_sql === 'Yes') {
                $(row).css('background-color', '#ffcccc');
            }
        }
    });
}

function edit(id){
    $('#spinnerLoading').show();
    $.post('php/modules/productCategory/index.php', {action: 'get', id: id}, function(data)
    {
        var obj = JSON.parse(data);
        if(obj.status === 'success'){
            $('#addModal').find('#id').val(obj.data.id);
            $('#addModal').find('#categoryName').val(obj.data.category_name);
            $('#addModal').find('#postToSql').val(obj.data.post_to_sql);

            // Set transaction status multiselect
            var transactionStatus = [];
            if (obj.data.is_sales === 'Y') transactionStatus.push('Sales');
            if (obj.data.is_purchase === 'Y') transactionStatus.push('Purchase');
            if (obj.data.is_local === 'Y') transactionStatus.push('Local');
            if (obj.data.is_port === 'Y') transactionStatus.push('Port');
            if (obj.data.is_misc === 'Y') transactionStatus.push('Misc');
            if (obj.data.is_production === 'Y') transactionStatus.push('Production');
            $('#addModal').find('#transactionStatus').val(transactionStatus).trigger('change');
            // Set isSawnTimber before the company change handler runs, so that handler
            // has the final say on visibility/reset if the company has no Sawn Timber tied
            $('#addModal').find('#isSawnTimber').val(obj.data.is_sawn_timber === 'Y' ? 'Y' : 'N');
            $('#addModal').find('#sqlStockGroup').val(obj.data.sql_stock_group || '');
            // SQL cannot rename a stock group code, so the code is locked once linked
            $('#addModal').find('#categoryCode').val(obj.data.category_code || '').prop('readonly', !!obj.data.sql_stock_group);
            $('#addModal').find('#company').val(obj.data.company).trigger('change');

            // Remove Validation Error Message
            $('#addModal .is-invalid').removeClass('is-invalid');

            $('#addModal').modal('show');

            $('#productCategoryForm').validate({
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
    // Ask user to reassign tied items first, otherwise continue with normal delete
    checkTiedItems(id, null, function(){
        if (confirm('Are you sure you want to delete this category?')) {
            $.post('php/modules/productCategory/index.php', {action: 'delete', id: id}, function(data){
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
    });
}

function checkTiedItems(ids, type, onNoItems){
    $('#spinnerLoading').show();
    $.post('php/modules/productCategory/index.php', {action: 'checkItems', id: ids}, function(data){
        var obj = JSON.parse(data);
        $('#spinnerLoading').hide();

        if(obj.status === 'success'){
            if (obj.data.length > 0) {
                openReassignModal(ids, type, obj.data);
            } else {
                onNoItems();
            }
        }
        else{
            toastr["error"](obj.message, "Failed:");
        }
    }).fail(function(){
        $('#spinnerLoading').hide();
        toastr["error"]("Something went wrong!", "Failed:");
    });
}

function openReassignModal(ids, type, categories){
    pendingDeleteIds = ids;
    pendingDeleteType = type;

    var tbody = $('#reassignTableBody').empty();
    var maxPreview = 10;

    categories.forEach(function(category){
        // Item preview, text() is used so names are escaped
        var itemCell = $('<td>');
        itemCell.append($('<span class="badge bg-primary me-1">').text(category.items.length));
        var itemNames = category.items.slice(0, maxPreview).map(function(item){
            return item.product_code + ' - ' + item.name;
        });
        if (category.items.length > maxPreview) {
            itemNames.push('... (+' + (category.items.length - maxPreview) + ')');
        }
        itemCell.append($('<div class="small text-muted mt-1">').text(itemNames.join(', ')));

        var select = $('<select class="form-select select2 reassign-select">').attr('data-category-id', category.id);
        select.append($('<option value="">').text(reassignLang.pleaseSelect));
        category.options.forEach(function(option){
            select.append($('<option>').val(option.id).text(option.category_name));
        });

        var selectCell = $('<td>').append(select);
        if (category.options.length === 0) {
            selectCell.append($('<div class="small text-danger mt-1">').text(reassignLang.noOtherCategory));
        }

        tbody.append($('<tr>').append($('<td>').text(category.category_name), itemCell, selectCell));
    });

    $('#reassignModal .reassign-select').select2({
        placeholder: reassignLang.pleaseSelect,
        dropdownParent: $('#reassignModal')
    });

    $('#reassignModal .select2-container .select2-selection--single').css({
        'padding-top': '4px',
        'padding-bottom': '4px',
        'height': 'auto'
    });

    $('#reassignModal').modal('show');
}

$(document).on('click', '#confirmReassignDelete', function(){
    var reassign = {};
    var isValid = true;

    $('#reassignModal .reassign-select').each(function(){
        var newCategory = $(this).val();
        if (!newCategory) {
            isValid = false;
        }
        reassign[$(this).attr('data-category-id')] = newCategory;
    });

    if (!isValid) {
        toastr["error"](reassignLang.selectNewCategory, "Failed:");
        return;
    }

    var btn = $(this);
    btn.prop('disabled', true);
    $('#spinnerLoading').show();

    var postData = {action: 'delete', id: pendingDeleteIds, reassign: reassign};
    if (pendingDeleteType) {
        postData.type = pendingDeleteType;
    }

    $.post('php/modules/productCategory/index.php', postData, function(data){
        var obj = JSON.parse(data);
        $('#spinnerLoading').hide();
        btn.prop('disabled', false);

        if(obj.status === 'success'){
            $('#reassignModal').modal('hide');
            $('#selectAllCheckbox').prop('checked', false);
            table.ajax.reload();
            toastr["success"](obj.message, "Success:");
        }
        else{
            toastr["error"](obj.message, "Failed:");
        }
    }).fail(function(){
        $('#spinnerLoading').hide();
        btn.prop('disabled', false);
        toastr["error"]("Something went wrong!", "Failed:");
    });
});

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

    // Ensure we handle cases where there may be less than 3 column
    while (headers.length < 3) {
        headers.push('');
    }

    // Create HTML table headers
    var htmlTable = '<table style="width:50%;"><thead><tr>';
    headers.forEach(function(header) {
        htmlTable += '<th>' + header + '</th>';
    });
    htmlTable += '</tr></thead><tbody>';

    // Iterate over the data and create table rows
    for (var i = 1; i < jsonData.length; i++) {
        htmlTable += '<tr>';
        var rowData = jsonData[i];

        // Ensure we handle cases where there may be less than 3 cell in a row
        while (rowData.length < 3) {
            rowData.push('');
        }

        for (var j = 0; j < 3; j++) {
            var cellData = rowData[j];
            var formattedData = cellData;

            htmlTable += '<td><input type="text" id="'+headers[j].replace(/[^a-zA-Z0-9]/g, '')+(i-1)+'" name="'+headers[j].replace(/[^a-zA-Z0-9]/g, '')+'['+(i-1)+']" value="' + (formattedData == null ? '' : formattedData) + '" /></td>';
        }
        htmlTable += '</tr>';
    }

    htmlTable += '</tbody></table>';

    var previewTable = document.getElementById('previewTable');
    previewTable.innerHTML = htmlTable;
}

function postToSql(id) {
    if (!confirm(<?=json_encode($languageArray['confirm_post_sql_code'][$language] ?? 'Are you sure you want to post to SQL?')?>)) {
        return;
    }

    sendPostToSql([id], function () {});
}

function sendPostToSql(ids, done) {
    $('#spinnerLoading').show();

    $.post('php/modules/productCategory/index.php', {action: 'post', ids: ids, company: $('#companySearch').val() || ''}, function (data) {
        var obj = JSON.parse(data);

        if (obj.status === 'success') {
            toastr["success"](obj.message, "Success:");
        }
        else {
            toastr["error"](obj.message, "Failed:");
        }
        $('#selectAllCheckbox').prop('checked', false);
        table.ajax.reload();
    }).fail(function () {
        toastr["error"]("Failed to post to SQL", "Failed:");
    }).always(function () {
        $('#spinnerLoading').hide();
        done();
    });
}

function reactivate(id) {
  if (confirm('Do you want to reactivate this category?')) {
    $('#spinnerLoading').show();
    $.post('php/modules/productCategory/index.php', {action: 'reactivate', id: id}, function(data){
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
