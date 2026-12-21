<?php include 'layouts/session.php'; ?>
<?php include 'layouts/head-main.php'; ?>

<?php
require_once "php/requires/lookup.php";

// =============================================================================
// 1. Access & session context
// =============================================================================
if (!hasModulePermission('Accounting', 'Delivery Order', ['view'])) {
    header('Location: no-permission.php');
    exit;
}

$companyId = $_SESSION['company_id'];
$selectedCompanyId = intval($companyId);
$plantId = $_SESSION['plant_id'];
$selectedPlantId = $_SESSION['selected_plant_id'] ?? null;

// =============================================================================
// 2. Permissions
// =============================================================================
$canViewAllCompanies = hasModulePermission('Accounting', 'Delivery Order', ['view_all_companies']);
$canViewAllPlants = hasModulePermission('Accounting', 'Delivery Order', ['view_all_plants']);
$canUpdatePrice = hasModulePermission('Accounting', 'Delivery Order', ['update_price']);
$canIncludePrice = hasModulePermission('Accounting', 'Delivery Order', ['include_price']);

// Weighing modal on the DO (Sales) tab - its weighings are Sales
$canEditWeight = hasModulePermission('Weighing', 'Sales', ['edit']);
$canPrintWeight = hasModulePermission('Weighing', 'Sales', ['print']);

// =============================================================================
// 3. DO (Sales) search lists
// =============================================================================
// Products carry their category's transaction-type flags (used to keep only Sales products in the search)
$productSql = "SELECT p.*, IFNULL(c.is_sales, 'Y') as is_sales, IFNULL(c.is_purchase, 'Y') as is_purchase, IFNULL(c.is_local, 'Y') as is_local, IFNULL(c.is_port, 'Y') as is_port, IFNULL(c.is_misc, 'Y') as is_misc"
    . " FROM Product p LEFT JOIN Product_Categories c ON p.category = c.id";

if (!$canViewAllCompanies) {
    // Companies the user is tied to; customers and products of the selected company only
    $company_ids = implode(',', array_map('intval', $_SESSION['company_ids']));
    $company = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($company_ids) ORDER BY name");
    $customer = $db->query("SELECT * FROM Customer WHERE status = '0' AND company IN ($selectedCompanyId) ORDER BY name ASC");
    $customer2 = $db->query("SELECT * FROM Customer WHERE status = '0' AND company IN ($selectedCompanyId) ORDER BY name ASC");
    $product = $db->query($productSql . " WHERE p.status = '0' AND p.company IN ($selectedCompanyId) ORDER BY p.name ASC");
    $product2 = $db->query($productSql . " WHERE p.status = '0' AND p.company IN ($selectedCompanyId) ORDER BY p.name ASC");
} else {
    $company = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
    $customer = $db->query("SELECT * FROM Customer WHERE status = '0' ORDER BY name ASC");
    $customer2 = $db->query("SELECT * FROM Customer WHERE status = '0' ORDER BY name ASC");
    $product = $db->query($productSql . " WHERE p.status = '0' ORDER BY p.name ASC");
    $product2 = $db->query($productSql . " WHERE p.status = '0' ORDER BY p.name ASC");
}

// Plants - $plantCode preselects the login-selected plant in the search
$plantName = '-';
$plantCode = '-';
if (!$canViewAllPlants) {
    if (!empty($selectedPlantId)) {
        // Locked to the plant selected at login - backend restricts "-" to this plant only
        $plant = searchPlantById($selectedPlantId, $db);
    } else {
        // No plant selected - list every plant the user is tied to
        $plant = searchPlantsByIds($plantId ?? [], $db);
    }

    $stmt2 = $db->prepare("SELECT * from Plant WHERE id = ?");
    $stmt2->bind_param('s', $selectedPlantId);
    $stmt2->execute();
    $result2 = $stmt2->get_result();

    if (($row2 = $result2->fetch_assoc()) !== null) {
        $plantName = $row2['name'];
        $plantCode = $row2['plant_code'];
    }
} else {
    $plant = $db->query("SELECT * FROM Plant WHERE status = '0'");
}

// =============================================================================
// 4. DO (Sawn Timber) tab
// =============================================================================
// Shown by the same rule as the Sawn Timber menu: all-company users, or a company with sawn timber enabled
$companyHasSawnTimber = 'N';
$stmtSawn = $db->prepare("SELECT has_sawn_timber FROM Company WHERE id = ?");
if ($stmtSawn) {
    $stmtSawn->bind_param('i', $companyId);
    if ($stmtSawn->execute() && ($rowSawn = $stmtSawn->get_result()->fetch_assoc())) {
        $companyHasSawnTimber = $rowSawn['has_sawn_timber'] ?? 'N';
    }
    $stmtSawn->close();
}
$showSawnTimberTab = $canViewAllCompanies || $companyHasSawnTimber === 'Y';

// Row actions: edit the sawn timber record (Sawn Timber edit) / edit its weighing.
// The tab lists every transaction type, so Edit Weighing needs edit on any Weighing module
// (the row button and the save endpoint check the weighing's own transaction type)
$canEditSawnTimber = $showSawnTimberTab && hasModulePermission('Sawn Timber', 'Sawn Timber', ['edit']);
$canEditSawnTimberWeight = $showSawnTimberTab && hasPermission('Weighing', ['edit']);
// Row Post to SQL - same permission as the tab's Post to SQL button
$canPostSawnTimber = $showSawnTimberTab && hasModulePermission('Accounting', 'Delivery Order', ['post_to_sql']);
$showSawnTimberActions = $canEditSawnTimber || $canEditSawnTimberWeight || $canPostSawnTimber;

// Search lists - plants are filtered by id, customer / supplier by "type:code"
if ($showSawnTimberTab) {
    if (!$canViewAllCompanies) {
        $stCompany = $db->query("SELECT * FROM Company WHERE status = 0 AND id IN ($selectedCompanyId) ORDER BY name");
        $stCustomer = $db->query("SELECT * FROM Customer WHERE status = '0' AND company = $selectedCompanyId ORDER BY name ASC");
        $stSupplier = $db->query("SELECT * FROM Supplier WHERE status = '0' AND company = $selectedCompanyId ORDER BY name ASC");
    } else {
        $stCompany = $db->query("SELECT * FROM Company WHERE status = '0' ORDER BY name ASC");
        $stCustomer = $db->query("SELECT * FROM Customer WHERE status = '0' ORDER BY name ASC");
        $stSupplier = $db->query("SELECT * FROM Supplier WHERE status = '0' ORDER BY name ASC");
    }

    if (!$canViewAllPlants) {
        $stPlant = !empty($selectedPlantId) ? searchPlantById($selectedPlantId, $db) : searchPlantsByIds($plantId ?? [], $db);
    } else {
        $stPlant = $db->query("SELECT * FROM Plant WHERE status = '0'");
    }
}

// =============================================================================
// 5. Modal components (dropdown data - markup and scripts are included further down)
// =============================================================================
// Weighing modal: edit / print on the DO (Sales) tab, Edit Weighing on the DO (Sawn Timber) tab
$showWeighingModal = $canEditWeight || $canPrintWeight || $canEditSawnTimberWeight;
if ($showWeighingModal) {
    require_once "components/weighingModal/data.php";
}

// Sawn timber modal: Edit on the DO (Sawn Timber) tab
if ($canEditSawnTimber) {
    require_once "components/sawnTimberModal/data.php";
}
?>

<head>
    <title><?=$languageArray['delivery_order_code'][$language]?> | Synctronix - Weighing System</title>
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

        #doPageTabs .nav-link { color: #6c757d; border: 1px solid transparent; padding: 8px 20px; font-weight: 500; }
        #doPageTabs .nav-link.active { background-color: #405189; color: #fff !important; border-color: #405189; border-radius: 4px 4px 0 0; }
        #doPageTabs .nav-link:not(.active):hover { color: #405189; border-color: #dee2e6 #dee2e6 transparent; }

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
                            <!-- Page tabs -->
                            <ul class="nav nav-tabs mb-3" id="doPageTabs">
                                <li class="nav-item">
                                    <a class="nav-link active" href="#" id="btnSalesTab"><?=$languageArray['do_sales_code'][$language] ?? 'DO (Sales)'?></a>
                                </li>
                                <?php if ($showSawnTimberTab): ?>
                                <li class="nav-item">
                                    <a class="nav-link" href="#" id="btnSawnTimberTab"><?=$languageArray['do_sawn_timber_code'][$language] ?? 'DO (Sawn Timber)'?></a>
                                </li>
                                <?php endif; ?>
                            </ul>

                            <!-- ============================================================== -->
                            <!-- DO (Sales) tab -->
                            <!-- ============================================================== -->
                            <div id="salesContent">
                                <!-- Search -->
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
                                                        <div class="col-3" <?= !hasModulePermission('Accounting', 'Delivery Order', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                            <div class="mb-3">
                                                                <label for="companySearch" class="form-label"><?=$languageArray['company_code'][$language]?></label>
                                                                <select class="form-select select2" id="companySearch" name="companySearch" required>
                                                                    <?php while ($rowCompany = mysqli_fetch_assoc($company)) { ?>
                                                                        <option value="<?=$rowCompany['id'] ?>" <?=($rowCompany['id'] == $companyId) ? 'selected' : ''?>><?=$rowCompany['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3" id="customerSearchDisplay">
                                                            <div class="mb-3">
                                                                <label for="customerNoSearch" class="form-label"><?=$languageArray['customer_code'][$language]?></label>
                                                                <select id="customerNoSearch" class="form-select select2" >
                                                                    <option selected>-</option>
                                                                    <?php while ($rowPF = mysqli_fetch_assoc($customer2)) { ?>
                                                                        <option value="<?=$rowPF['customer_code'] ?>"><?=$rowPF['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3" id="productSearchDisplay">
                                                            <div class="mb-3">
                                                                <label for="productSearch" class="form-label"><?=$languageArray['product_code'][$language]?></label>
                                                                <select id="productSearch" class="form-select select2" >
                                                                    <option selected>-</option>
                                                                    <?php while ($rowProductF = mysqli_fetch_assoc($product2)) { ?>
                                                                        <option value="<?=$rowProductF['product_code'] ?>" data-is-sales="<?=$rowProductF['is_sales'] ?>" data-is-purchase="<?=$rowProductF['is_purchase'] ?>" data-is-port="<?=$rowProductF['is_port'] ?>" data-is-misc="<?=$rowProductF['is_misc'] ?>"><?=$rowProductF['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="plantSearch" class="form-label"><?=$languageArray['plant_code'][$language]?></label>
                                                                <select id="plantSearch" class="form-select select2">
                                                                    <option selected>-</option>
                                                                    <?php while ($rowPlantF = mysqli_fetch_assoc($plant)) { ?>
                                                                        <option value="<?=$rowPlantF['plant_code'] ?>" <?= ($rowPlantF['plant_code'] == $plantCode) ? 'selected' : '' ?>><?=$rowPlantF['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="deliveryNoSearch" class="form-label"><?=$languageArray['delivery_no_code'][$language]?></label>
                                                                <input id="deliveryNoSearch" name="deliveryNoSearch" class="form-control">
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

                                <!-- Delivery order records -->
                                <div class="row">
                                    <div class="col">
                                        <div class="h-100">
                                            <div class="row">
                                                <div class="col-lg-12">
                                                    <div class="card">
                                                        <div class="card-header" style="background-color: #405189;">
                                                            <div class="d-flex justify-content-between">
                                                                <div>
                                                                    <h5 class="card-title mb-0 text-white"><?=$languageArray['delivery_order_records'][$language]?></h5>
                                                                </div>
                                                                <div class="flex-shrink-0 d-flex gap-2">
                                                                    <?php if (hasModulePermission('Accounting', 'Delivery Order', ['export'])): ?>
                                                                    <button type="button" id="exportExcel" class="btn btn-success waves-effect waves-light">
                                                                        <i class="ri-file-excel-line align-middle me-1"></i>
                                                                        <?=$languageArray['export_excel_code'][$language]?>
                                                                    </button>
                                                                    <?php endif; ?>
                                                                    <?php if (hasModulePermission('Accounting', 'Delivery Order', ['post_to_sql'])): ?>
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
                                                                        <th><?=$languageArray['customer_code'][$language]?></th>
                                                                        <th><?=$languageArray['product_code'][$language]?></th>
                                                                        <th><?=$languageArray['plant_code'][$language]?></th>
                                                                        <th><?=$languageArray['delivery_date_code'][$language]?></th>
                                                                        <th><?=$languageArray['total_delivery_amount_code'][$language]?></th>
                                                                        <th><?=$languageArray['issues_code'][$language] ?? 'Issues'?></th>
                                                                        <th><?=$languageArray['action_code'][$language]?><?=actionPermissionNote([hasModulePermission('Accounting', 'Delivery Order', ['post_to_sql'])])?></th>
                                                                    </tr>
                                                                </thead>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div><!--end row-->
                                        </div><!-- end .h-100 -->
                                    </div><!-- end col -->
                                </div><!--end row-->
                            </div><!-- end #salesContent -->

                            <?php if ($showSawnTimberTab): ?>
                            <!-- ============================================================== -->
                            <!-- DO (Sawn Timber) tab -->
                            <!-- ============================================================== -->
                            <div id="sawnTimberContent" style="display:none">
                                <!-- Search -->
                                <div class="col-xxl-12 col-lg-12">
                                    <div class="card">
                                        <div class="card-header fs-5 text-white" href="#collapseSawnTimberSearch" data-bs-toggle="collapse" role="button" aria-expanded="true" aria-controls="collapseSawnTimberSearch" style="background-color: #405189;">
                                            <i class="mdi mdi-chevron-down pull-right"></i>
                                            <?=$languageArray['search_records_code'][$language]?>
                                        </div>
                                        <div id="collapseSawnTimberSearch" class="collapse" aria-labelledby="collapseSawnTimberSearch">
                                            <div class="card-body">
                                                <form action="javascript:void(0);">
                                                    <div class="row">
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="stFromDateSearch" class="form-label"><?=$languageArray['from_date_code'][$language]?></label>
                                                                <input type="date" class="form-control" data-provider="flatpickr" id="stFromDateSearch">
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="stToDateSearch" class="form-label"><?=$languageArray['to_date_code'][$language]?></label>
                                                                <input type="date" class="form-control" data-provider="flatpickr" id="stToDateSearch">
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="stTransactionIdSearch" class="form-label"><?=$languageArray['transaction_id_code'][$language]?></label>
                                                                <input id="stTransactionIdSearch" name="stTransactionIdSearch" class="form-control">
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3" <?= !hasModulePermission('Accounting', 'Delivery Order', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                            <div class="mb-3">
                                                                <label for="stCompanySearch" class="form-label"><?=$languageArray['company_code'][$language]?></label>
                                                                <select class="form-select select2" id="stCompanySearch" name="stCompanySearch" style="width: 100%">
                                                                    <?php while ($rowStCompany = mysqli_fetch_assoc($stCompany)) { ?>
                                                                        <option value="<?=$rowStCompany['id'] ?>" <?=($rowStCompany['id'] == $companyId) ? 'selected' : ''?>><?=$rowStCompany['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="stPlantSearch" class="form-label"><?=$languageArray['plant_code'][$language]?></label>
                                                                <select id="stPlantSearch" class="form-select select2" style="width: 100%">
                                                                    <option selected>-</option>
                                                                    <?php while ($rowStPlant = mysqli_fetch_assoc($stPlant)) { ?>
                                                                        <option value="<?=$rowStPlant['id'] ?>" <?= ($rowStPlant['id'] == $selectedPlantId) ? 'selected' : '' ?>><?=$rowStPlant['name'] ?></option>
                                                                    <?php } ?>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-3">
                                                            <div class="mb-3">
                                                                <label for="stCustomerSupplierSearch" class="form-label"><?=$languageArray['customer_supplier_code'][$language]?></label>
                                                                <select id="stCustomerSupplierSearch" class="form-select select2" style="width: 100%">
                                                                    <option value="">-</option>
                                                                    <optgroup label="<?=$languageArray['customer_code'][$language]?>">
                                                                        <?php while ($rowStCustomer = mysqli_fetch_assoc($stCustomer)) { ?>
                                                                            <option value="customer:<?=$rowStCustomer['customer_code'] ?>"><?=$rowStCustomer['name'] ?></option>
                                                                        <?php } ?>
                                                                    </optgroup>
                                                                    <optgroup label="<?=$languageArray['supplier_code'][$language]?>">
                                                                        <?php while ($rowStSupplier = mysqli_fetch_assoc($stSupplier)) { ?>
                                                                            <option value="supplier:<?=$rowStSupplier['supplier_code'] ?>"><?=$rowStSupplier['name'] ?></option>
                                                                        <?php } ?>
                                                                    </optgroup>
                                                                </select>
                                                            </div>
                                                        </div><!--end col-->
                                                        <div class="col-lg-12">
                                                            <div class="text-end">
                                                                <button type="submit" class="btn btn-success" id="stFilterSearch"><i class="bx bx-search-alt"></i> <?=$languageArray['search_code'][$language]?></button>
                                                            </div>
                                                        </div><!--end col-->
                                                    </div><!--end row-->
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Sawn timber records -->
                                <div class="row">
                                    <div class="col-lg-12">
                                        <div class="card">
                                            <div class="card-header" style="background-color: #405189;">
                                                <div class="d-flex justify-content-between">
                                                    <div>
                                                        <h5 class="card-title mb-0 text-white"><?=$languageArray['do_sawn_timber_code'][$language] ?? 'DO (Sawn Timber)'?></h5>
                                                    </div>
                                                    <div class="flex-shrink-0 d-flex gap-2">
                                                        <?php if (hasModulePermission('Accounting', 'Delivery Order', ['export'])): ?>
                                                        <button type="button" id="stExportExcel" class="btn btn-success waves-effect waves-light">
                                                            <i class="ri-file-excel-line align-middle me-1"></i>
                                                            <?=$languageArray['export_excel_code'][$language]?>
                                                        </button>
                                                        <?php endif; ?>
                                                        <?php if (hasModulePermission('Accounting', 'Delivery Order', ['post_to_sql'])): ?>
                                                        <button type="button" id="stPostSQL" class="btn btn-warning waves-effect waves-light">
                                                            <i class="ri-send-plane-line align-middle me-1"></i>
                                                            <?=$languageArray['post_to_sql_code'][$language]?>
                                                        </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="card-body">
                                                <table id="sawnTimberTable" class="table md-list table-expandable table-bordered nowrap table-striped align-middle" style="width:100%">
                                                    <thead>
                                                        <tr>
                                                            <th><input type="checkbox" id="stSelectAllCheckbox"></th>
                                                            <th><?=$languageArray['record_date_code'][$language]?></th>
                                                            <th><?=$languageArray['company_code'][$language]?></th>
                                                            <th><?=$languageArray['plant_code'][$language]?></th>
                                                            <th><?=$languageArray['transaction_id_code'][$language]?></th>
                                                            <th><?=$languageArray['do_no_code'][$language]?></th>
                                                            <th><?=$languageArray['customer_code'][$language]?> / <?=$languageArray['supplier_code'][$language]?></th>
                                                            <th><?=$languageArray['total_pcs_code'][$language]?></th>
                                                            <th><?=$languageArray['total_tons_code'][$language]?></th>
                                                            <?php if ($showSawnTimberActions): ?>
                                                            <th><?=$languageArray['action_code'][$language]?></th>
                                                            <?php endif; ?>
                                                        </tr>
                                                    </thead>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div><!--end row-->
                            </div><!-- end #sawnTimberContent -->
                            <?php endif; ?>

                            <!-- ============================================================== -->
                            <!-- Modals -->
                            <!-- ============================================================== -->
                            <!-- Post to SQL: pick the weighings of a DO group -->
                            <div class="modal fade" id="viewModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalScrollableDO" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-scrollable custom-xxl">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="exampleModalScrollableDO"></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close">
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <form role="form" id="doForm" class="needs-validation" novalidate autocomplete="off">
                                            </form>
                                        </div>
                                    </div><!-- /.modal-content -->
                                </div><!-- /.modal-dialog -->
                            </div><!-- /.modal -->

                            <!-- Error modal component -->
                            <?php include 'components/errorModal/modal.php'; ?>

                            <!-- Shared components -->
                            <?php if ($showWeighingModal): ?>
                            <?php include 'components/weighingModal/modal.php'; ?>
                            <?php endif; ?>

                            <?php if ($canEditWeight): ?>
                            <?php include 'components/customerSideInfoModal/modal.php'; ?>
                            <?php endif; ?>

                            <?php if ($canEditSawnTimber): ?>
                            <?php include 'components/sawnTimberModal/modal.php'; ?>
                            <?php endif; ?>
                        </div><!-- end .h-100 -->
                    </div><!-- end col -->
                </div><!-- end row -->
            </div><!-- end container-fluid -->
        </div><!-- end page-content -->

        <?php include 'layouts/footer.php'; ?>
    </div><!-- end main-content -->
</div><!-- END layout-wrapper -->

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
    // =========================================================================
    // Delivery Order page script
    //   1. Shared           - permissions, page start-up, modal callbacks, Select2, tab switching
    //   2. DO (Sales)       - weighing groups: list, expandable weighings, Update Price, export, Post to SQL
    //   3. DO (Sawn Timber) - sawn timber records: list, expandable details, edit actions, export, Post to SQL
    // =========================================================================

    // =========================================================================
    // 1. Shared
    // =========================================================================
    var userRole = '<?=$_SESSION["roles"] ?>';
    var permissions = <?= json_encode($_SESSION['permissions']) ?>;
    var isSADMIN = <?= json_encode($_SESSION['roles'] == 'SADMIN') ?>;

    $(function () {
        initSharedUi();
        initSalesTab();
        initSawnTimberTab();
    });

    // Modal callbacks, Select2 and tab switching - used by both tabs
    function initSharedUi() {
        // Weighing modal: refresh the DO list after a weighing is saved
        if (window.initWeighingModal) {
            initWeighingModal({
                onSaved: function (obj, withPrint) {
                    table.ajax.reload(null, false);
                    if (sawnTimberTable) {
                        sawnTimberTable.ajax.reload(null, false);
                    }
                }
            });
        }

        // Customer side info modal: refresh the DO list after saving
        if (window.initCustomerSideInfoModal) {
            initCustomerSideInfoModal({
                onSaved: function (obj) {
                    table.ajax.reload(null, false);
                }
            });
        }

        // Sawn timber modal: refresh the DO (Sawn Timber) list after saving
        if (window.initSawnTimberModal) {
            initSawnTimberModal({
                lockTransaction: true, // the tied weighing can't be changed from the DO screen
                onSaved: function (obj) {
                    sawnTimberTable.ajax.reload(null, false);
                }
            });
        }

        $('#transactionDate').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: new Date()
        });

        $('.select2').each(function () {
            $(this).select2({
                allowClear: true,
                placeholder: "Please Select",
                // Conditionally set dropdownParent based on the element’s location
                dropdownParent: $(this).closest('.modal').length ? $(this).closest('.modal-body') : undefined
            });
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

        // Tab switching
        $('#btnSalesTab').on('click', function (e) {
            e.preventDefault();
            $(this).addClass('active');
            $('#btnSawnTimberTab').removeClass('active');
            $('#salesContent').show();
            $('#sawnTimberContent').hide();
        });

        $('#btnSawnTimberTab').on('click', function (e) {
            e.preventDefault();
            $(this).addClass('active');
            $('#btnSalesTab').removeClass('active');
            $('#sawnTimberContent').show();
            $('#salesContent').hide();

            // Load the sawn timber list the first time the tab is opened
            if (!sawnTimberTable) {
                renderSawnTimberTable();
            }
        });
    }

    // ─── Expandable rows (both tabs) ──────────────────────────────────────────
    // The list tables run Responsive with details: false - their child row holds our own details, so the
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

    // =========================================================================
    // 2. DO (Sales)
    // =========================================================================
    var table = null;
    var allProductOptions = null;
    var allProductSearchOptions = null;
    var canEditWeight = <?= $canEditWeight ? 'true' : 'false' ?>;
    var canPrintWeight = <?= $canPrintWeight ? 'true' : 'false' ?>;
    var canUpdatePrice = <?= $canUpdatePrice ? 'true' : 'false' ?>;
    var canIncludePrice = <?= $canIncludePrice ? 'true' : 'false' ?>;
    var issueLabels = {
        customer: <?= json_encode($languageArray['customer_code_not_match_code'][$language] ?? 'Customer code not match') ?>,
        item: <?= json_encode($languageArray['item_code_not_match_code'][$language] ?? 'Item code not match') ?>,
        price: <?= json_encode($languageArray['need_unit_price_code'][$language] ?? 'Need unit price and total price') ?>,
        category: <?= json_encode($languageArray['item_no_category_code'][$language] ?? 'Item has no category') ?>,
        post_to_sql: <?= json_encode($languageArray['category_post_to_sql_off_code'][$language] ?? 'Post to SQL is off for category') ?>,
        qty: <?= json_encode($languageArray['quantity_zero_code'][$language] ?? 'Quantity is 0') ?>,
        project: <?= json_encode($languageArray['project_not_found_code'][$language] ?? 'Project not found') ?>
    };
    var postedYes = '<span class="badge bg-success"><?=$languageArray['yes_code'][$language]?></span>';
    var postedNo = '<span class="badge bg-light text-muted"><?=$languageArray['no_code'][$language]?></span>';
    var expandedWeights = {}; // groupId -> last fetched weighing detail (weights, totalDeliverAmt, purchase_order)
    var updatePriceModes = {}; // groupId -> true while that row's table is in Update Price edit mode

    // Search bar, list, expandable rows, Post to SQL and Export Excel of the DO (Sales) tab
    function initSalesTab() {
        const today = new Date();
        const tomorrow = new Date(today);
        const yesterday = new Date(today);
        tomorrow.setDate(tomorrow.getDate() + 1);
        yesterday.setDate(yesterday.getDate() - 1);

        // Date picker
        $('#fromDateSearch').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: yesterday
        });

        $('#toDateSearch').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: today
        });

        $('#selectAllCheckbox').on('change', function () {
            var checkboxes = $('#weightTable tbody input[type="checkbox"]');
            checkboxes.prop('checked', $(this).prop('checked')).trigger('change');
        });

        // Initial load
        renderTable();

        // Filter search
        $('#filterSearch').on('click', function () {
            renderTable();
        });

        // Add event listener for opening and closing details on row click
        $('#weightTable tbody').on('click', 'tr', function (e) {
            var tr = $(this); // The row that was clicked
            var row = table.row(tr);
            var fromDateI = $('#fromDateSearch').val();
            var toDateI = $('#toDateSearch').val();

            // Exclude specific td elements by checking the event target, and rows of the nested weighing table
            if ($(e.target).closest('td').hasClass('select-checkbox') || $(e.target).closest('td').hasClass('action-button') || !row.data()) {
                return;
            }

            if (row.child.isShown()) {
                // This row is already open - close it
                row.child.hide();
                tr.removeClass('shown');
                cleanupDetailTables();
            } else {
                var groupId = row.data().id;
                $.post('php/modules/weighing/index.php', { action: 'getWeight', userID: groupId, fromDate: fromDateI, toDate: toDateI, format: 'EXPANDABLE', acctType: 'DO' }, function (data) {
                    var obj = JSON.parse(data);
                    if (obj.status === 'success') {
                        expandedWeights[groupId] = obj.message;
                        updatePriceModes[groupId] = false; // expanding always starts in view mode
                        tr.addClass("shown");
                        showWeighingDetails(row, groupId, false);
                    }
                });
            }
        });

        // Post to SQL Handling
        $('#postSQL').on('click', function () {
            var fromDateI = $('#fromDateSearch').val();
            var toDateI = $('#toDateSearch').val();
            var companyI = $('#companySearch').val() || '';
            var customerNoI = $('#customerNoSearch').val() || '';
            var productI = $('#productSearch').val() || '';
            var plantI = $('#plantSearch').val() || '';
            var deliveryNoI = $('#deliveryNoSearch').val() || '';
            var transactionIdI = $('#transactionIdSearch').val() || '';
            var selectedIds = []; // An array to store the selected 'id' values

            $("#weightTable tbody input[type='checkbox']").each(function () {
                if (this.checked) {
                    selectedIds.push($(this).val());
                }
            });

            if (selectedIds.length > 0) {
                if (confirm('<?=$languageArray['confirm_post_sql_items_code'][$language]?>')) {
                    $('#spinnerLoading').show();
                    $.post('php/modules/deliveryOrder/index.php', {
                        action: 'post',
                        fromDate: fromDateI,
                        toDate: toDateI,
                        company: companyI,
                        customer: customerNoI,
                        product: productI,
                        plant: plantI,
                        deliveryNo: deliveryNoI,
                        transactionId: transactionIdI,
                        userID: selectedIds,
                        type: 'MULTI'
                    }, function (data) {
                        var obj = JSON.parse(data);

                        if (obj.status === 'success') {
                            $('#weightTable').DataTable().ajax.reload(null, false);
                            $('#spinnerLoading').hide();
                            toastr["success"](obj.message, "Success:");
                        } else if (obj.status === 'failed') {
                            $('#spinnerLoading').hide();
                            showErrorModal(obj.message);
                        } else {
                            $('#spinnerLoading').hide();
                            toastr["error"]("Something wrong when activate", "Failed:");
                        }
                    });
                }
            } else {
                if (confirm('<?=$languageArray['confirm_post_sql_code'][$language]?>')) {
                    $('#spinnerLoading').show();
                    $.post('php/modules/deliveryOrder/index.php', {
                        action: 'post',
                        fromDate: fromDateI,
                        toDate: toDateI,
                        company: companyI,
                        customer: customerNoI,
                        product: productI,
                        plant: plantI,
                        deliveryNo: deliveryNoI,
                        transactionId: transactionIdI,
                        type: 'ALL'
                    }, function (data) {
                        var obj = JSON.parse(data);

                        if (obj.status === 'success') {
                            $('#weightTable').DataTable().ajax.reload(null, false);
                            $('#spinnerLoading').hide();
                            toastr["success"](obj.message, "Success:");
                        } else if (obj.status === 'failed') {
                            $('#spinnerLoading').hide();
                            showErrorModal(obj.message);
                        } else {
                            $('#spinnerLoading').hide();
                            toastr["error"]("Something wrong when activate", "Failed:");
                        }
                    });
                }
            }
        });

        // Export Excel
        $('#exportExcel').on('click', function () {
            var fromDateI = $('#fromDateSearch').val();
            var toDateI = $('#toDateSearch').val();
            var companyI = $('#companySearch').val() || '';
            var customerNoI = $('#customerNoSearch').val() || '';
            var productI = $('#productSearch').val() || '';
            var plantI = $('#plantSearch').val() || '';
            var deliveryNoI = $('#deliveryNoSearch').val() || '';
            var transactionIdI = $('#transactionIdSearch').val() || '';
            var selectedIds = []; // An array to store the selected 'id' values

            $("#weightTable tbody input[type='checkbox']").each(function () {
                if (this.checked) {
                    selectedIds.push($(this).val());
                }
            });

            if (selectedIds.length > 0) {
                window.open("php/modules/deliveryOrder/index.php?action=export&isMulti=Y&fromDate="+fromDateI+"&toDate="+toDateI+"&company="+companyI+
                "&customer="+customerNoI+"&product="+productI+"&plant="+plantI+"&deliveryNo="+deliveryNoI+"&transactionId="+transactionIdI+"&id="+selectedIds);
            } else {
                window.open("php/modules/deliveryOrder/index.php?action=export&isMulti=N&fromDate="+fromDateI+"&toDate="+toDateI+"&company="+companyI+
                "&customer="+customerNoI+"&product="+productI+"&plant="+plantI+"&deliveryNo="+deliveryNoI+"&transactionId="+transactionIdI);
            }
        });

        filterDropdownByTransactionStatus('#productSearch', 'allProductOptions', 'Sales');

        // Customer and product filters follow the selected company
        $('#companySearch').on('change', loadSalesSearchLists);
        loadSalesSearchLists();
    }

    function loadSalesSearchLists() {
        loadCompanyLists('#companySearch', function (lists) {
            var salesProducts = $.grep(lists.products, function (item) {
                return item.is_sales === 'Y';
            });
            fillSearchOptions($('#customerNoSearch'), lists.customers, '', 'customer_code');
            fillSearchOptions($('#productSearch'), salesProducts, '', 'product_code');
            $('#customerNoSearch, #productSearch').val('-').trigger('change');
        });
    }

    function loadCompanyLists(companySelector, onLoaded) {
        var companyId = $(companySelector).val();
        if (!companyId) {
            return;
        }

        $.post('php/modules/weighing/index.php', { action: 'companyLists', company: companyId }, function (data) {
            var obj = JSON.parse(data);
            // Ignore a late reply for a company that is no longer selected
            if ($(companySelector).val() !== companyId) {
                return;
            }
            if (obj.status === 'success') {
                onLoaded(obj.data);
            } else {
                toastr["error"](obj.message, "Failed:");
            }
        }).fail(function () {
            toastr["error"]("Something went wrong", "Failed:");
        });
    }

    // Replace a search dropdown's options (or an optgroup's), keeping its "-" placeholder
    function fillSearchOptions($target, items, valuePrefix, codeField) {
        $target.find('option').filter(function () {
            return this.value !== '-' && this.value !== '';
        }).remove();
        $.each(items, function (i, item) {
            $target.append($('<option>').val(valuePrefix + item[codeField]).text(item.name));
        });
        // Select2 caches an optgroup's children under this id; drop it so the new ones are shown
        $target.filter('optgroup').removeAttr('data-select2-id');
    }

    // Filter dropdown options based on transaction status
    function filterDropdownByTransactionStatus(selector, allOptionsVar, status) {
        if (!window[allOptionsVar]) {
            window[allOptionsVar] = $(selector + ' option').clone(true);
        }

        var dataAttr = 'is-sales';
        if (status === 'Sales') dataAttr = 'is-sales';
        else if (status === 'Purchase') dataAttr = 'is-purchase';
        else if (status === 'Port') dataAttr = 'is-port';
        else if (status === 'Misc') dataAttr = 'is-misc';

        $(selector).empty();
        window[allOptionsVar].each(function () {
            var $option = $(this).clone(true);
            if ($option.val() === '-' || $option.val() === '') {
                $(selector).append($option);
            } else if ($option.data(dataAttr) === 'Y') {
                $(selector).append($option);
            }
        });

        $(selector).val('-').trigger('change');
    }

    function renderTable() {
        var fromDateI = $('#fromDateSearch').val();
        var toDateI = $('#toDateSearch').val();
        var companyI = $('#companySearch').val() || '';
        var customerNoI = $('#customerNoSearch').val() || '';
        var productI = $('#productSearch').val() || '';
        var plantI = $('#plantSearch').val() || '';
        var deliveryNoI = $('#deliveryNoSearch').val() || '';
        var transactionIdI = $('#transactionIdSearch').val() || '';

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
                'url': 'php/modules/deliveryOrder/index.php',
                'data': {
                    action: 'filter',
                    fromDate: fromDateI,
                    toDate: toDateI,
                    company: companyI,
                    customer: customerNoI,
                    product: productI,
                    plant: plantI,
                    deliveryNo: deliveryNoI,
                    transactionId: transactionIdI
                }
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
                { data: 'customer_name' },
                { data: 'product_name' },
                { data: 'plant_name' },
                { data: 'transaction_date' },
                { data: 'order_weight' },
                {
                    data: 'issues',
                    orderable: false,
                    render: function (data, type, row) {
                        return renderIssues(data);
                    }
                },
                {
                    data: 'id',
                    class: 'action-button',
                    orderable: false,
                    responsivePriority: 1,
                    render: function (data, type, row) {
                        if (isSADMIN || (permissions['Accounting'] && permissions['Accounting']['Delivery Order'] && permissions['Accounting']['Delivery Order'].includes('post_to_sql'))) {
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
                        return '';
                    }
                }
            ]
        });
        bindExpandableRows(table);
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

    function format(row, groupId, editMode) {
        // width:0 + min-width:100% keeps the inner table from stretching the parent row's cell,
        // so it follows the outer table's width and its responsive columns collapse when the screen shrinks
        var returnString = `
        <div style="width:0; min-width:100%;">
        <div class="dt-hidden-cols"></div>
        <!-- Weighing Section -->
        <div class="expand-summary">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="expand-title"><i class="ri-file-list-3-fill"></i><?=$languageArray['delivery_order_information_code'][$language]?></h5>`;

        if (canUpdatePrice && row.weights && row.weights.length > 0) {
            returnString += `<div class="flex-shrink-0">`;
            if (editMode) {
                returnString += `
                <button type="button" class="btn btn-success btn-sm" onclick="event.stopPropagation(); savePrices(${groupId});">
                    <i class="fas fa-save align-middle me-1"></i><?=$languageArray['save_prices_code'][$language]?>
                </button>
                <button type="button" class="btn btn-light btn-sm" onclick="event.stopPropagation(); toggleUpdatePrice(${groupId});"><?=$languageArray['cancel_code'][$language]?></button>`;
            } else {
                returnString += `
                <button type="button" class="btn btn-info btn-sm" onclick="event.stopPropagation(); toggleUpdatePrice(${groupId});"><i class="fas fa-tag align-middle me-1"></i><?=$languageArray['update_price_code'][$language]?></button>`;
            }
            returnString += `</div>`;
        }

        returnString += `
        </div>
        <div class="expand-totals">
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['total_delivery_amount_code'][$language]?></span>
                <span class="expand-total-value">${displayWeightUom(row.totalDeliverAmt, row.uom, row.uom_per_mt)}</span>
            </div>`;

        if (isSADMIN && row.weights && row.weights.length > 0) {
            returnString += `
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['unit_price_code'][$language]?></span>
                <span class="expand-total-value"><span class="expand-total-unit">RM</span>${displayPricePerUom(row.weights[0].unit_price, row.uom_per_mt)}</span>
            </div>
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['total_price_code'][$language]?></span>
                <span class="expand-total-value"><span class="expand-total-unit">RM</span>${displayNumber(parseFloat(row.weights[0].unit_price) * (parseFloat(row.totalDeliverAmt)/1000), 2)}</span>
            </div>
            `;
        }

        returnString += `
        </div>
        </div>
        <div>
            <table id="doWeightTable${groupId}" class="table table-bordered nowrap table-striped align-middle" style="width:100%">
                <thead>
                    <tr>
                        <th><?=$languageArray['transaction_id_code'][$language]?></th>
                        <th><?=$languageArray['do_no_code'][$language]?></th>
                        <th><?=$languageArray['vehicle_no_code'][$language]?></th>
                        <th><?=$languageArray['transporter_code'][$language]?></th>
                        <th><?=$languageArray['destination_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['gross_incoming_code'][$language]?></th>
                        <th><?=$languageArray['incoming_date_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['tare_outgoing_code'][$language]?></th>
                        <th><?=$languageArray['outgoing_date_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['nett_weight_code'][$language]?></th>
                        <th><?=$languageArray['posted_to_sql_code'][$language] ?? 'Posted to SQL'?></th>`;
                        if (editMode || canIncludePrice) {
                            // "all" keeps the price inputs from collapsing - collapsed cells are copied as HTML, which would duplicate the input ids
                            var priceClass = editMode ? ' class="all"' : '';
                            returnString += `
                        <th${priceClass}><?=$languageArray['unit_price_code'][$language]?></th>
                        <th${priceClass}><?=$languageArray['total_price_code'][$language]?></th>`;
                        }
                        if (canEditWeight || canPrintWeight) {
                            returnString += `<th><?=$languageArray['action_code'][$language]?><?=actionPermissionNote([$canEditWeight, $canPrintWeight])?></th>`;
                        }

                    returnString += `</tr>
                </thead>
                <tbody>`;

                for (var i = 0; i < row.weights.length; i++) {
                    var weights = row.weights;

                    returnString += `
                        <tr>
                            <td>${displayValue(weights[i].transaction_id)}</td>
                            <td>${displayValue(weights[i].delivery_no)}</td>
                            <td>${displayValue(weights[i].lorry_plate_no1)}</td>
                            <td>${displayValue(weights[i].transporter)}</td>
                            <td>${displayValue(weights[i].destination)}</td>
                            <td class="text-end">${displayWeightUom(weights[i].gross_weight1, row.uom, row.uom_per_mt)}</td>
                            <td>${displayValue(weights[i].gross_weight1_date)}</td>
                            <td class="text-end">${displayWeightUom(weights[i].tare_weight1, row.uom, row.uom_per_mt)}</td>
                            <td>${displayValue(weights[i].tare_weight1_date)}</td>
                            <td class="text-end">${displayWeightUom(weights[i].nett_weight1, row.uom, row.uom_per_mt)}</td>
                            <td>${weights[i].synced === 'Y' ? postedYes : postedNo}</td>`
                            if (editMode) {
                                var existingPrice = parseFloat(weights[i].unit_price);
                                var hasPrice = !isNaN(existingPrice) && existingPrice > 0;
                                var startValue = hasPrice ? displayPricePerUom(existingPrice, row.uom_per_mt) : '';
                                var startTotal = hasPrice ? displayNumber(existingPrice * (parseFloat(weights[i].nett_weight1) / 1000), 2) : '-';
                                var isSynced = weights[i].synced === 'Y';
                                if (isSynced) {
                                    returnString += `
                                        <td onclick="event.stopPropagation();">
                                            <input type="number" class="form-control form-control-sm" style="width: 100px;" value="${startValue}" disabled title="<?=$languageArray['price_locked_code'][$language]?>">
                                        </td>
                                        <td class="text-end">${startTotal}</td>
                                    `;
                                } else {
                                    returnString += `
                                        <td onclick="event.stopPropagation();">
                                            <input type="number" step="any" min="0" class="form-control form-control-sm" style="width: 100px;" id="priceInput${weights[i].id}" data-nett="${weights[i].nett_weight1}" data-per-mt="${row.uom_per_mt || 1}" value="${startValue}" oninput="updatePriceRowTotal(${weights[i].id});">
                                        </td>
                                        <td id="priceTotal${weights[i].id}" class="text-end">${startTotal}</td>
                                    `;
                                }
                            } else if (canIncludePrice) {
                                var unitPrice = parseFloat(weights[i].unit_price);
                                var hasUnitPrice = !isNaN(unitPrice) && unitPrice > 0;
                                returnString += `
                                    <td class="text-end">${hasUnitPrice ? displayPricePerUom(unitPrice, row.uom_per_mt) : '-'}</td>
                                    <td class="text-end">${hasUnitPrice ? displayNumber(unitPrice * (parseFloat(weights[i].nett_weight1) / 1000), 2) : '-'}</td>
                                `;
                            }
                            if (canEditWeight || canPrintWeight) {
                                // stopPropagation: don't let the clicks reach the parent row's expand handler
                                returnString += `
                                <td>
                                    <div class="d-flex flex-nowrap gap-1">`;

                                if (canEditWeight) {
                                    returnString += `
                                        <div class="col-auto">
                                            <button title="<?=$languageArray['edit_code'][$language]?>" type="button" id="editWeight${weights[i].id}" onclick="event.stopPropagation(); editWeight(${weights[i].id}, 'N')" class="btn btn-warning btn-sm">
                                                <i class="fas fa-pen"></i>
                                            </button>
                                        </div>`;

                                    // Same rule as the weighing page: customer side info for non-purchase weighings, needs edit
                                    if (weights[i].transaction_status != 'Purchase' && weights[i].transaction_status != 'Local') {
                                        returnString += `
                                        <div class="col-auto">
                                            <button title="<?=$languageArray['fill_in_customer_side_info_code'][$language]?>" type="button" id="customerSideInfo${weights[i].id}" onclick="event.stopPropagation(); openCustomerSideInfo(${weights[i].id})" class="btn btn-secondary btn-sm">
                                                <i class="fas fa-clipboard-list"></i>
                                            </button>
                                        </div>`;
                                    }
                                }

                                if (canPrintWeight) {
                                    returnString += `
                                        <div class="col-auto">
                                            <button title="<?=$languageArray['print_code'][$language]?>" type="button" id="printWeight${weights[i].id}" onclick="event.stopPropagation(); printWeight('${weights[i].id}', '${weights[i].transaction_status}')" class="btn btn-info btn-sm">
                                                <i class="fas fa-print"></i>
                                            </button>
                                        </div>`;
                                }

                                returnString += `
                                    </div>
                                </td>`;
                            }
                        returnString += `</tr>`;
                }

                returnString += `</tbody>
            </table>
        </div>
        </div>
        `;

        return returnString;
    }

    // Render a DO group's weighings into its child row and turn the inner table into a responsive DataTable
    function showWeighingDetails(rowApi, groupId, editMode) {
        var selector = '#doWeightTable' + groupId;
        if ($.fn.DataTable.isDataTable(selector)) {
            $(selector).DataTable().destroy();
        }

        rowApi.child(format(expandedWeights[groupId], groupId, editMode)).show();
        renderHiddenColumns(table, rowApi);

        initDetailTable(selector, {
            "columnDefs": [
                { targets: 0, responsivePriority: 1 },
                { targets: -1, responsivePriority: 2 }
            ]
        });
    }

    // The list row of a DO group - looked up by data, since a reload rebuilds the row nodes
    function findGroupRow(groupId) {
        return table.row(function (idx, data) { return data.id == groupId; });
    }

    // ─── Update Price (expandable weighing table) ─────────────────────────────
    // Toggle a DO group's inline table between view mode and price-edit mode
    function toggleUpdatePrice(groupId) {
        var rowApi = findGroupRow(groupId);
        if (!rowApi.length || !rowApi.child.isShown()) {
            return;
        }

        updatePriceModes[groupId] = !updatePriceModes[groupId];
        showWeighingDetails(rowApi, groupId, updatePriceModes[groupId]);

        if (updatePriceModes[groupId]) {
            loadPriceSuggestions(groupId);
        }
    }

    // Recalculate a row's Total cell as its Unit Price input changes; marks the input as user-edited
    // so a price suggestion arriving later doesn't overwrite what was typed
    function updatePriceRowTotal(id) {
        var $input = $('#priceInput' + id);
        var unitPrice = parseFloat($input.val());
        var nett = parseFloat($input.data('nett'));
        var perMt = parseFloat($input.data('per-mt')) || 1;
        var $total = $('#priceTotal' + id);

        // The input is per item UOM: nett in that UOM = nett / 1000 * perMt
        if (!isNaN(unitPrice) && unitPrice >= 0 && !isNaN(nett)) {
            $total.text(displayNumber(unitPrice * (nett / 1000) * perMt, 2));
        } else {
            $total.text('-');
        }
        $input.data('user-edited', true);
    }

    // Prefill blank Unit Price inputs from the customer's item price, or the item's default Selling Price
    function loadPriceSuggestions(groupId) {
        var weights = (expandedWeights[groupId] && expandedWeights[groupId].weights) || [];
        var ids = weights.filter(function (w) { return w.synced !== 'Y'; }).map(function (w) { return w.id; });
        if (!ids.length) {
            return;
        }

        var companyI = $('#companySearch').val() || '';
        $.post('php/modules/deliveryOrder/index.php', { action: 'getPriceSuggestions', ids: ids, company: companyI }, function (data) {
            var obj = JSON.parse(data);
            if (obj.status !== 'success') {
                return;
            }
            ids.forEach(function (id) {
                var suggestion = obj.message[id];
                var $input = $('#priceInput' + id);
                if (!$input.length || $input.val() !== '' || $input.data('user-edited')) {
                    return; // already has a value (existing price or typed by the user) - don't override
                }
                if (suggestion && suggestion.unitPrice !== null && suggestion.unitPrice !== undefined) {
                    // Item / party prices are per the item's UOM; an existing weighing price is per MT
                    if (suggestion.source === 'existing') {
                        $input.val(displayPricePerUom(suggestion.unitPrice, $input.data('per-mt')));
                    } else {
                        $input.val(displayPricePerUom(suggestion.unitPrice, 1));
                    }
                    updatePriceRowTotal(id);
                }
            });
        }).fail(function () {
            toastr["error"]("Something wrong when loading price suggestions", "Failed:");
        });
    }

    // Save the unit prices typed for a DO group's weighings, then refresh that row in view mode
    function savePrices(groupId) {
        var weights = (expandedWeights[groupId] && expandedWeights[groupId].weights) || [];
        var prices = [];
        weights.forEach(function (w) {
            var $input = $('#priceInput' + w.id);
            if (!$input.length) {
                return;
            }
            var val = $input.val();
            if (val === '' || val === null) {
                return; // leave weighings the user didn't set a price for untouched
            }
            var unitPrice = parseFloat(val);
            if (isNaN(unitPrice) || unitPrice < 0) {
                return;
            }
            // Typed per item UOM, saved per MT
            var perMt = parseFloat($input.data('per-mt')) || 1;
            prices.push({ id: w.id, unitPrice: Math.round(unitPrice * perMt * 100) / 100 });
        });

        if (!prices.length) {
            toastr["warning"]("Please enter at least one unit price", "Warning:");
            return;
        }

        var companyI = $('#companySearch').val() || '';
        $.post('php/modules/deliveryOrder/index.php', { action: 'updatePrices', prices: prices, company: companyI }, function (data) {
            var obj = JSON.parse(data);
            if (obj.status === 'success') {
                toastr["success"](obj.message, "Success:");
                // reload first, then reopen the group - the reload rebuilds the rows and drops their child rows
                table.ajax.reload(function () {
                    refreshGroupPrices(groupId);
                }, false);
            } else {
                toastr["error"](obj.message, "Failed:");
            }
        }).fail(function () {
            toastr["error"]("Something wrong when saving prices", "Failed:");
        });
    }

    // Re-fetch a DO group's weighings after a price save and reopen its child row in view mode
    function refreshGroupPrices(groupId) {
        var fromDateI = $('#fromDateSearch').val();
        var toDateI = $('#toDateSearch').val();

        $.post('php/modules/weighing/index.php', { action: 'getWeight', userID: groupId, fromDate: fromDateI, toDate: toDateI, format: 'EXPANDABLE', acctType: 'DO' }, function (data) {
            var obj = JSON.parse(data);
            if (obj.status === 'success') {
                var rowApi = findGroupRow(groupId);
                if (!rowApi.length) {
                    return; // no longer in the list (e.g. filtered out after the save)
                }
                expandedWeights[groupId] = obj.message;
                updatePriceModes[groupId] = false;
                $(rowApi.node()).addClass('shown');
                showWeighingDetails(rowApi, groupId, false);
            }
        });
    }

    function print(id) {
        $.post('php/modules/weighing/index.php', {action: 'print', userID: id, file: 'weight'}, function (data) {
            var obj = JSON.parse(data);

            if (obj.status === 'success') {
                var printWindow = window.open('', '', 'height=400,width=800');
                printWindow.document.write(obj.message);
                printWindow.document.close();
                setTimeout(function () {
                    printWindow.print();
                    printWindow.close();
                }, 500);
            } else if (obj.status === 'failed') {
                toastr["error"](obj.message, "Failed:");
            } else {
                toastr["error"]("Something wrong when activate", "Failed:");
            }
        });
    }

    function post(id) {
        var fromDateI = $('#fromDateSearch').val();
        var toDateI = $('#toDateSearch').val();

        // Exclude specific td elements by checking the event target
        var fromDateI = $('#fromDateSearch').val();
        var toDateI = $('#toDateSearch').val();
        $.post('php/modules/weighing/index.php', { action: 'getWeight', userID: id, fromDate: fromDateI, toDate: toDateI, format: 'EXPANDABLE', acctType: 'DO' }, function (data) {
            var obj = JSON.parse(data);
            if (obj.status === 'success') {
                var weights = obj.message.weights;
                $('#exampleModalScrollableDO').text(obj.message.purchase_order);

                var tableHtml = `
                    <div class="table-responsive">
                        <table class="table table-bordered nowrap table-striped align-middle" style="width:100%" id="doModalTable">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="selectAll"></th>
                                    <th><?=$languageArray['transaction_id_code'][$language]?></th>
                                    <th><?=$languageArray['do_no_code'][$language]?></th>
                                    <th><?=$languageArray['vehicle_no_code'][$language]?></th>
                                    <th><?=$languageArray['transporter_code'][$language]?></th>
                                    <th><?=$languageArray['destination_code'][$language]?></th>
                                    <th><?=$languageArray['gross_incoming_code'][$language]?></th>
                                    <th><?=$languageArray['incoming_date_code'][$language]?></th>
                                    <th><?=$languageArray['tare_outgoing_code'][$language]?></th>
                                    <th><?=$languageArray['outgoing_date_code'][$language]?></th>
                                    <th><?=$languageArray['nett_weight_code'][$language]?></th>
                                </tr>
                            </thead>
                            <tbody>
                `;

                for (var i = 0; i < weights.length; i++) {
                    var w = weights[i];
                    tableHtml += `
                        <tr>
                            <td><input type="checkbox" class="do-checkbox" value="${w.id}"></td>
                            <td>${displayValue(w.transaction_id)}</td>
                            <td>${displayValue(w.delivery_no)}</td>
                            <td>${displayValue(w.lorry_plate_no1)}</td>
                            <td>${displayValue(w.transporter)}</td>
                            <td>${displayValue(w.destination)}</td>
                            <td>${displayWeightMT(w.gross_weight1, 2)}</td>
                            <td>${displayValue(w.gross_weight1_date)}</td>
                            <td>${displayWeightMT(w.tare_weight1, 2)}</td>
                            <td>${displayValue(w.tare_weight1_date)}</td>
                            <td>${displayWeightMT(w.nett_weight1, 2)}</td>
                        </tr>
                    `;
                }

                tableHtml += `
                            </tbody>
                        </table>
                    </div>
                `;

                $('#doForm').html(tableHtml + '<div class="col-lg-12"><div class="hstack gap-2 justify-content-end"><button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button><button type="button" class="btn btn-primary" id="submitDO"><?=$languageArray['submit_code'][$language]?></button></div></div>');

                // Select all handler
                $('#selectAll').on('change', function () {
                    $('.do-checkbox').prop('checked', this.checked);
                });

                $('#submitDO').off('click').on('click', function () {
                    var selectedDOs = [];

                    $("#doModalTable tbody input[type='checkbox']").each(function () {
                        if (this.checked) {
                            selectedDOs.push($(this).val());
                        }
                    });

                    if (selectedDOs.length > 0) {
                        if (confirm('<?=$languageArray['confirm_post_sql_items_code'][$language]?>')) {
                            $('#spinnerLoading').show();
                            $.post('php/modules/deliveryOrder/index.php', {
                                action: 'post',
                                userID: selectedDOs,
                                type: 'MULTIDO'
                            }, function (data) {
                                var obj = JSON.parse(data);

                                if (obj.status === 'success') {
                                    $('#weightTable').DataTable().ajax.reload(null, false);
                                    $('#spinnerLoading').hide();
                                    $('#viewModal').modal('hide');
                                    toastr["success"](obj.message, "Success:");
                                } else if (obj.status === 'failed') {
                                    $('#spinnerLoading').hide();
                                    showErrorModal(obj.message);
                                } else {
                                    $('#spinnerLoading').hide();
                                    toastr["error"]("Something wrong when activate", "Failed:");
                                }
                            });
                        }
                    } else {
                        alert('Please select at least one DO to post');
                    }
                });

                // Show modal
                $('#viewModal').modal('show');
            }
        });
    }

    // =========================================================================
    // 3. DO (Sawn Timber)
    // =========================================================================
    var canEditSawnTimber = <?= $canEditSawnTimber ? 'true' : 'false' ?>;
    var canPostSawnTimber = <?= $canPostSawnTimber ? 'true' : 'false' ?>;
    var sawnTimberTable = null; // DO (Sawn Timber) DataTable, created the first time the tab is opened

    // Search bar, list, expandable rows, Export Excel and Post to SQL of the DO (Sawn Timber) tab
    function loadSawnTimberSearchLists() {
        loadCompanyLists('#stCompanySearch', function (lists) {
            var $groups = $('#stCustomerSupplierSearch optgroup');
            fillSearchOptions($groups.eq(0), lists.customers, 'customer:', 'customer_code');
            fillSearchOptions($groups.eq(1), lists.suppliers, 'supplier:', 'supplier_code');
            $('#stCustomerSupplierSearch').val('').trigger('change');
        });
    }

    function initSawnTimberTab() {
        // Customer / supplier filter follows the selected company
        $('#stCompanySearch').on('change', loadSawnTimberSearchLists);
        loadSawnTimberSearchLists();

        const today = new Date();
        const yesterday = new Date(today);
        yesterday.setDate(yesterday.getDate() - 1);

        $('#stFromDateSearch').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: yesterday
        });

        $('#stToDateSearch').flatpickr({
            dateFormat: "d-m-Y",
            defaultDate: today
        });

        $('#stFilterSearch').on('click', function () {
            renderSawnTimberTable();
        });

        $('#stSelectAllCheckbox').on('change', function () {
            $('#sawnTimberTable > tbody > tr > td.select-checkbox input[type="checkbox"]').prop('checked', $(this).prop('checked'));
        });

        // Expand a sawn timber record to show its detail lines
        // (delegated from the table - its tbody only exists once the DataTable is created on first tab open)
        $('#sawnTimberTable').on('click', 'tbody tr', function (e) {
            var tr = $(this);
            var row = sawnTimberTable.row(tr);

            if ($(e.target).closest('td').hasClass('select-checkbox') || $(e.target).closest('td').hasClass('action-button') || !row.data()) {
                return;
            }

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
                cleanupDetailTables();
            } else {
                var recordId = row.data().id;
                $.post('php/modules/deliveryOrder/index.php', { action: 'getSawnTimberDetails', id: recordId, company: $('#stCompanySearch').val() || '' }, function (data) {
                    var obj = JSON.parse(data);
                    if (obj.status === 'success') {
                        row.child(formatSawnTimber(obj.message, recordId)).show();
                        tr.addClass('shown');
                        renderHiddenColumns(sawnTimberTable, row);
                        initDetailTable('#stDetailTable' + recordId, {
                            "language": { "emptyTable": "No details found" }
                        });
                    } else {
                        toastr["error"](obj.message, "Failed:");
                    }
                });
            }
        });

        // Export Excel - the ticked sawn timber records, or every record matching the filters when none is ticked
        $('#stExportExcel').on('click', function () {
            var params = "&fromDate=" + $('#stFromDateSearch').val() + "&toDate=" + $('#stToDateSearch').val() + "&company=" + ($('#stCompanySearch').val() || '') +
                "&plant=" + ($('#stPlantSearch').val() || '') + "&transactionId=" + encodeURIComponent($('#stTransactionIdSearch').val() || '') +
                "&customerSupplier=" + encodeURIComponent($('#stCustomerSupplierSearch').val() || '');
            var selectedIds = [];

            $("#sawnTimberTable > tbody > tr > td.select-checkbox input[type='checkbox']").each(function () {
                if (this.checked) {
                    selectedIds.push($(this).val());
                }
            });

            if (selectedIds.length > 0) {
                window.open("php/modules/deliveryOrder/index.php?action=exportSawnTimber&isMulti=Y" + params + "&id=" + selectedIds);
            } else {
                window.open("php/modules/deliveryOrder/index.php?action=exportSawnTimber&isMulti=N" + params);
            }
        });

        // Post to SQL - the ticked sawn timber records, or every record matching the filters when none is ticked
        // (one DO per record, one item line per sawn timber detail)
        $('#stPostSQL').on('click', function () {
            var selectedIds = [];

            $("#sawnTimberTable > tbody > tr > td.select-checkbox input[type='checkbox']").each(function () {
                if (this.checked) {
                    selectedIds.push($(this).val());
                }
            });

            postSawnTimber(selectedIds);
        });
    }

    // Post sawn timber records to SQL: the given record ids (row button / ticked rows),
    // or every record matching the filters when the list is empty
    function postSawnTimber(selectedIds) {
        if (!confirm(selectedIds.length > 0 ? '<?=$languageArray['confirm_post_sql_items_code'][$language]?>' : '<?=$languageArray['confirm_post_sql_code'][$language]?>')) {
            return;
        }

        $('#spinnerLoading').show();
        $.post('php/modules/deliveryOrder/index.php', {
            action: 'postSawnTimber',
            fromDate: $('#stFromDateSearch').val(),
            toDate: $('#stToDateSearch').val(),
            company: $('#stCompanySearch').val() || '',
            plant: $('#stPlantSearch').val() || '',
            transactionId: $('#stTransactionIdSearch').val() || '',
            customerSupplier: $('#stCustomerSupplierSearch').val() || '',
            userID: selectedIds,
            type: selectedIds.length > 0 ? 'MULTI' : 'ALL'
        }, function (data) {
            var obj = JSON.parse(data);
            $('#spinnerLoading').hide();

            if (obj.status === 'success') {
                sawnTimberTable.ajax.reload(null, false);
                toastr["success"](obj.message, "Success:");
            } else if (obj.status === 'failed') {
                sawnTimberTable.ajax.reload(null, false);
                showErrorModal(obj.message);
            } else {
                toastr["error"]("Something wrong when activate", "Failed:");
            }
        });
    }

    function renderSawnTimberTable() {
        // Destroy the old Datatable if exists
        if ($.fn.DataTable.isDataTable('#sawnTimberTable')) {
            $('#sawnTimberTable').DataTable().clear().destroy();
        }
        $('#stSelectAllCheckbox').prop('checked', false);

        sawnTimberTable = $('#sawnTimberTable').DataTable({
            "responsive": { details: false }, // hidden columns are shown in the expanded row (bindExpandableRows)
            "autoWidth": false,
            'processing': true,
            'serverSide': true,
            'searching': false,
            'serverMethod': 'post',
            'order': [[1, 'desc']],
            'ajax': {
                'url': 'php/modules/deliveryOrder/index.php',
                'data': {
                    action: 'filterSawnTimber',
                    fromDate: $('#stFromDateSearch').val(),
                    toDate: $('#stToDateSearch').val(),
                    company: $('#stCompanySearch').val() || '',
                    plant: $('#stPlantSearch').val() || '',
                    transactionId: $('#stTransactionIdSearch').val() || '',
                    customerSupplier: $('#stCustomerSupplierSearch').val() || ''
                }
            },
            'columnDefs': [{ targets: '_all', defaultContent: '' }], // show "" instead of null
            'columns': [
                {
                    data: 'id',
                    className: 'select-checkbox',
                    orderable: false,
                    responsivePriority: 1,
                    render: function (data, type, row) {
                        return '<input type="checkbox" class="select-checkbox" value="' + data + '"/>';
                    }
                },
                { data: 'record_date' },
                { data: 'company' },
                { data: 'plant' },
                { data: 'transaction_id' },
                { data: 'delivery_no' },
                { data: 'customer_supplier' },
                { data: 'total_pieces' },
                { data: 'total_tons' }<?php if ($showSawnTimberActions): ?>,
                {
                    data: 'id',
                    className: 'action-button',
                    orderable: false,
                    responsivePriority: 1,
                    render: function (data, type, row) {
                        // One action button with a dropdown, same as the DO (Sales) table
                        var items = '';

                        // Edit the weighing tied to this sawn timber record
                        if (row.weight_id && canEditWeighingType(row.transaction_status)) {
                            items += '<li><a class="dropdown-item" onclick="event.stopPropagation(); editWeight(' + row.weight_id + ', \x27N\x27)"><i class="mdi mdi-weight align-middle me-1"></i> <?=$languageArray['weight_out_code'][$language]?></a></li>';
                        }

                        // Edit the sawn timber record itself
                        if (canEditSawnTimber) {
                            items += '<li><a class="dropdown-item" onclick="event.stopPropagation(); editSawnTimber(' + data + ')"><i class="fas fa-pen align-middle me-1"></i> <?=$languageArray['edit_code'][$language]?></a></li>';
                        }

                        // Post this record to SQL - only an unsynced Sales weighing can be posted as a DO
                        if (canPostSawnTimber && row.weight_id && row.transaction_status === 'Sales' && row.synced !== 'Y') {
                            items += '<li><a class="dropdown-item post-item-btn" onclick="event.stopPropagation(); postSawnTimber([' + data + '])"><i class="ri-send-plane-line align-middle me-1"></i> <?=$languageArray['post_code'][$language]?></a></li>';
                        }

                        if (items === '') {
                            return '';
                        }
                        return `
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="ri-more-fill align-middle"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">${items}</ul>
                            </div>
                        `;
                    }
                }<?php endif; ?>
            ]
        });
        bindExpandableRows(sawnTimberTable);
    }

    // Edit permission for a weighing's own transaction type (Sales, Purchase, ...) - the save endpoint checks the same
    function canEditWeighingType(transactionStatus) {
        return isSADMIN || !!(permissions['Weighing'] && permissions['Weighing'][transactionStatus] && permissions['Weighing'][transactionStatus].includes('edit'));
    }

    // Detail lines of a sawn timber record - same layout as the DO (Sales) expandable table
    function formatSawnTimber(row, recordId) {
        var details = row.details || [];
        var totalPieces = 0, totalTons = 0;
        for (var i = 0; i < details.length; i++) {
            totalPieces += parseFloat(details[i].pieces) || 0;
            totalTons += parseFloat(details[i].tons) || 0;
        }

        // width:0 + min-width:100% - same as format(): keeps the inner table following the list table's width
        var returnString = `
        <div style="width:0; min-width:100%;">
        <div class="dt-hidden-cols"></div>
        <!-- Sawn Timber Section -->
        <div class="expand-summary">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="expand-title"><i class="ri-file-list-3-fill"></i><?=$languageArray['delivery_order_information_code'][$language]?></h5>
        </div>
        <div class="expand-totals">
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['do_no_code'][$language]?></span>
                <span class="expand-total-value">${displayValue(row.delivery_no)}</span>
            </div>
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['vehicle_no_code'][$language]?></span>
                <span class="expand-total-value">${displayValue(row.lorry_plate_no1)}</span>
            </div>
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['destination_code'][$language]?></span>
                <span class="expand-total-value">${displayValue(row.destination)}</span>
            </div>
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['total_pcs_code'][$language]?></span>
                <span class="expand-total-value">${totalPieces}</span>
            </div>
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['total_tons_code'][$language]?></span>
                <span class="expand-total-value">${totalTons.toFixed(4)}</span>
            </div>
            <div class="expand-total">
                <span class="expand-total-label"><?=$languageArray['remarks_code'][$language]?></span>
                <span class="expand-total-value expand-total-text">${displayValue(row.remarks)}</span>
            </div>
        </div>
        </div>
        <div>
            <table id="stDetailTable${recordId}" class="table table-bordered nowrap table-striped align-middle" style="width:100%">
                <thead>
                    <tr>
                        <th><?=$languageArray['species_code'][$language]?></th>
                        <th><?=$languageArray['lot_code'][$language]?></th>
                        <th><?=$languageArray['bundle_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['thick_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['width_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['length_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['pieces_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['tons_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['kd_charges_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['bundling_charges_code'][$language]?></th>
                        <th class="text-end"><?=$languageArray['grader_fees_code'][$language]?></th>
                    </tr>
                </thead>
                <tbody>`;

        // no rows when empty - the DataTable shows "No details found" (a colspan row isn't allowed in a DataTable)
        for (var j = 0; j < details.length; j++) {
            var d = details[j];
            var kd = parseFloat(d.kd_charges) || 0;
            var bundling = parseFloat(d.bundling_charges) || 0;
            var grader = parseFloat(d.grader_fees) || 0;

            returnString += `
                <tr>
                    <td>${displayValue(d.species)}</td>
                    <td>${displayValue(d.lot)}</td>
                    <td>${displayValue(d.bundle)}</td>
                    <td class="text-end">${displayValue(d.thick)}</td>
                    <td class="text-end">${displayValue(d.width)}</td>
                    <td class="text-end">${displayValue(d.length)}</td>
                    <td class="text-end">${displayValue(d.pieces)}</td>
                    <td class="text-end">${(parseFloat(d.tons) || 0).toFixed(4)}</td>
                    <td class="text-end">${kd > 0 ? kd.toFixed(2) : '-'}</td>
                    <td class="text-end">${bundling > 0 ? bundling.toFixed(2) : '-'}</td>
                    <td class="text-end">${grader > 0 ? grader.toFixed(2) : '-'}</td>
                </tr>`;
        }

        returnString += `</tbody>
            </table>
        </div>
        </div>
        `;

        return returnString;
    }
    </script>

    <!-- Error modal component -->
    <?php include 'components/errorModal/script.php'; ?>

    <?php if ($showWeighingModal): ?>
    <!-- Weighing modal component (after the page script so its Select2 / date picker setup runs last) -->
    <?php include 'components/weighingModal/script.php'; ?>
    <?php endif; ?>

    <?php if ($canEditWeight): ?>
    <!-- Customer side info modal component -->
    <?php include 'components/customerSideInfoModal/script.php'; ?>
    <?php endif; ?>

    <?php if ($canEditSawnTimber): ?>
    <!-- Sawn timber modal component - Edit on the DO (Sawn Timber) tab -->
    <?php include 'components/sawnTimberModal/script.php'; ?>
    <?php endif; ?>
</body>
</html>
