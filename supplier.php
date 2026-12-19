<?php include 'layouts/session.php'; ?>
<?php include 'layouts/head-main.php'; ?>
<?php
    $companyId = $_SESSION['company_id'];
    if (!hasModulePermission('Master Data', 'Supplier', ['view'])){
        header('Location: no-permission.php');
        exit;
    }

    if (!hasModulePermission('Master Data', 'Supplier', ['view_all_companies'])){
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
    $countryList = $db->query("SELECT code, name FROM Country ORDER BY name")->fetch_all(MYSQLI_ASSOC);
?>

<head>
    <title><?=$languageArray['supplier_code'][$language]?> | Synctronix - Weighing System</title>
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
                            <div class="row mb-3 pb-1">
                                <div class="col-12">
                                    <div class="d-flex align-items-lg-center flex-lg-row flex-column">
                                        <div class="flex-grow-1">
                                            <!--h4 class="fs-16 mb-1">Good Morning, Anna!</h4>
                                            <p class="text-muted mb-0">Here's what's happening with your store
                                                today.</p-->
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
                                        <?=$languageArray['search_records_code'][$language]?>
                                    </div>
                                    <div id="collapseSearch" class="collapse" aria-labelledby="collapseSearch">
                                        <div class="card-body">
                                            <form action="javascript:void(0);">
                                                <div class="row">
                                                    <div class="col-3" <?= !hasModulePermission('Master Data', 'Supplier', ['view_all_companies']) ? "style='display:none'" : '' ?>>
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
                                                            <label class="form-label"><?=$languageArray['supplier_code_code'][$language]?></label>
                                                            <input type="text" class="form-control" id="supplierCodeSearch" placeholder="<?=$languageArray['supplier_code_code'][$language]?>">
                                                        </div>
                                                    </div>
                                                    <div class="col-3">
                                                        <div class="mb-3">
                                                            <label class="form-label"><?=$languageArray['company_name_code'][$language]?></label>
                                                            <input type="text" class="form-control" id="supplierNameSearch" placeholder="<?=$languageArray['company_name_code'][$language]?>">
                                                        </div>
                                                    </div>
                                                    <div class="col-lg-12">
                                                        <div class="text-end">
                                                            <button type="submit" class="btn btn-success" id="filterSearch"><i class="bx bx-search-alt"></i> <?=$languageArray['search_code'][$language]?></button>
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
                                                    <h5 class="modal-title" id="exampleModalScrollableTitle"><?=$languageArray['add_new_code'][$language]?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close">
                                                    </button>
                                                </div>
                                                <div class="modal-body">
                                                    <form role="form" id="supplierForm" class="needs-validation" novalidate autocomplete="off">
                                                        <div class=" row col-12">
                                                            <div class="col-xxl-12 col-lg-12">
                                                                <div class="card bg-light">
                                                                    <div class="card-body">
                                                                        <div class="row">
                                                                            <div class="col-xxl-12 col-lg-12 mb-3" <?= !hasModulePermission('Master Data', 'Supplier', ['view_all_companies']) ? "style='display:none'" : '' ?>>
                                                                                <div class="row">
                                                                                    <label for="company"class="col-sm-4 col-form-label"><?=$languageArray['company_code'][$language]?> <span class="text-danger">*</span></label>
                                                                                    <div class="col-sm-8">
                                                                                        <select class="form-select select2" id="company" name="company" required>
                                                                                            <?php while($rowCompany=mysqli_fetch_assoc($companies)){ ?>
                                                                                                <option value="<?=$rowCompany['id'] ?>"><?=$rowCompany['name'] ?></option>
                                                                                            <?php } ?>
                                                                                        </select>
                                                                                        <div class="invalid-feedback">
                                                                                            <?=$languageArray['please_fill_in_the_field_code'][$language]?>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="supplierCode" class="col-sm-4 col-form-label"><?=$languageArray['supplier_code_code'][$language]?> <span class="text-danger">*</span></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="supplierCode" name="supplierCode" placeholder="<?=$languageArray['supplier_code_code'][$language]?>" required>
                                                                                        <div class="invalid-feedback">
                                                                                            <?=$languageArray['please_fill_in_the_field_code'][$language]?>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="sqlSupplierCode" class="col-sm-4 col-form-label"><?=$languageArray['sql_supplier_code_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="sqlSupplierCode" name="sqlSupplierCode" placeholder="<?=$languageArray['sql_supplier_code_code'][$language]?>" readonly>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="companyRegNo" class="col-sm-4 col-form-label"><?=$languageArray['company_reg_no_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <div class="row">
                                                                                            <div class="col-sm-4">
                                                                                                <input type="text" class="form-control" id="companyRegNo" name="companyRegNo">
                                                                                            </div>
                                                                                            <div class="col-sm-8">
                                                                                                <div class="row">
                                                                                                    <label for="newRegNo" class="col-sm-4 col-form-label"><?=$languageArray['new_reg_no_code'][$language]?></label>
                                                                                                    <div class="col-sm-8">
                                                                                                        <input type="text" class="form-control" id="newRegNo" name="newRegNo">
                                                                                                    </div>
                                                                                                </div>
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="companyName" class="col-sm-4 col-form-label"><?=$languageArray['company_name_code'][$language]?> <span class="text-danger">*</span></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="companyName" name="companyName" placeholder="<?=$languageArray['company_name_code'][$language]?>" required>
                                                                                        <div class="invalid-feedback">
                                                                                            <?=$languageArray['please_fill_in_the_field_code'][$language]?>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="addressLine1" class="col-sm-4 col-form-label"><?=$languageArray['address_line_code'][$language]?> 1</label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="addressLine1" name="addressLine1" placeholder="<?=$languageArray['address_line_code'][$language]?> 1">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="addressLine2" class="col-sm-4 col-form-label"><?=$languageArray['address_line_code'][$language]?> 2</label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="addressLine2" name="addressLine2" placeholder="<?=$languageArray['address_line_code'][$language]?> 2">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="addressLine3" class="col-sm-4 col-form-label"><?=$languageArray['address_line_code'][$language]?> 3</label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="addressLine3" name="addressLine3" placeholder="<?=$languageArray['address_line_code'][$language]?> 3">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="addressLine4" class="col-sm-4 col-form-label"><?=$languageArray['address_line_code'][$language]?> 4</label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="addressLine4" name="addressLine4" placeholder="<?=$languageArray['address_line_code'][$language]?> 4">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="postcode" class="col-sm-4 col-form-label"><?=$languageArray['postcode_code'][$language]?></label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="postcode" name="postcode" placeholder="<?=$languageArray['postcode_code'][$language]?>">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="city" class="col-sm-4 col-form-label"><?=$languageArray['city_code'][$language]?></label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="city" name="city" placeholder="<?=$languageArray['city_code'][$language]?>">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="state" class="col-sm-4 col-form-label"><?=$languageArray['state_code'][$language]?></label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="state" name="state" placeholder="<?=$languageArray['state_code'][$language]?>">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="country" class="col-sm-4 col-form-label"><?=$languageArray['country_code'][$language]?></label>
                                                                                            <div class="col-sm-8">
                                                                                                <select class="form-select select2" id="country" name="country">
                                                                                            <option value=""></option>
                                                                                            <?php foreach ($countryList as $rowCountry) { ?>
                                                                                                <option value="<?=htmlspecialchars($rowCountry['code'])?>"><?=htmlspecialchars($rowCountry['name'])?></option>
                                                                                            <?php } ?>
                                                                                        </select>
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="phoneNo" class="col-sm-4 col-form-label"><?=$languageArray['phone_code'][$language]?></label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="phoneNo" name="phoneNo" placeholder="<?=$languageArray['phone_code'][$language]?>">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="phoneNo2" class="col-sm-4 col-form-label"><?=$languageArray['phone_code'][$language]?> 2</label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="phoneNo2" name="phoneNo2" placeholder="<?=$languageArray['phone_code'][$language]?> 2">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="faxNo" class="col-sm-4 col-form-label"><?=$languageArray['fax_code'][$language]?></label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="faxNo" name="faxNo" placeholder="<?=$languageArray['fax_code'][$language]?>">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="col-sm-6">
                                                                                        <div class="row">
                                                                                            <label for="faxNo2" class="col-sm-4 col-form-label"><?=$languageArray['fax_code'][$language]?> 2</label>
                                                                                            <div class="col-sm-8">
                                                                                                <input type="text" class="form-control" id="faxNo2" name="faxNo2" placeholder="<?=$languageArray['fax_code'][$language]?> 2">
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="mobileNo" class="col-sm-4 col-form-label"><?=$languageArray['mobile_no_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="mobileNo" name="mobileNo" placeholder="<?=$languageArray['mobile_no_code'][$language]?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="email" class="col-sm-4 col-form-label"><?=$languageArray['email_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="email" name="email" placeholder="<?=$languageArray['email_code'][$language]?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="contactName" class="col-sm-4 col-form-label"><?=$languageArray['pic_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="contactName" name="contactName" placeholder="<?=$languageArray['pic_code'][$language]?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="icNo" class="col-sm-4 col-form-label"><?=$languageArray['ic_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="icNo" name="icNo" placeholder="<?=$languageArray['ic_code'][$language]?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="tinNo" class="col-sm-4 col-form-label"><?=$languageArray['tin_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="tinNo" name="tinNo" placeholder="<?=$languageArray['tin_code'][$language]?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="accountNo" class="col-sm-4 col-form-label"><?=$languageArray['account_no_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="text" class="form-control" id="accountNo" name="accountNo" placeholder="<?=$languageArray['account_no_code'][$language]?>">
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3">
                                                                                <div class="row">
                                                                                    <label for="paymentTerm" class="col-sm-4 col-form-label"><?=$languageArray['payment_term_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <select class="form-control select2" style="width: 100%;" id="paymentTerm" name="paymentTerm">
                                                                                            <option value="Term"><?=$languageArray['term_code'][$language]?></option>
                                                                                            <option value="Cash"><?=$languageArray['cash_code'][$language]?></option>
                                                                                        </select>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                            <div class="col-xxl-12 col-lg-12 mb-3" id="paymentTermPeriodDisplay">
                                                                                <div class="row">
                                                                                    <label for="paymentTermPeriod" class="col-sm-4 col-form-label"><?=$languageArray['payment_term_period_code'][$language]?></label>
                                                                                    <div class="col-sm-8">
                                                                                        <input type="number" class="form-control number-spinner" id="paymentTermPeriod" name="paymentTermPeriod" min="0" step="1" placeholder="<?=$languageArray['payment_term_period_code'][$language]?>">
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
                                                                <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button>
                                                                <button type="button" class="btn btn-success" id="submitSupplier"><?=$languageArray['submit_code'][$language]?></button>
                                                            </div>
                                                        </div><!--end col-->                                                               
                                                    </form>
                                                </div>
                                            </div><!-- /.modal-content -->
                                        </div><!-- /.modal-dialog -->
                                    </div><!-- /.modal -->

                                    <div class="modal fade" id="uploadModal">
                                        <div class="modal-dialog modal-xl" style="max-width: 90%;">
                                            <div class="modal-content">
                                                <form role="form" id="uploadForm">
                                                    <div class="modal-header bg-gray-dark color-palette">
                                                        <h4 class="modal-title"><?=$languageArray['upload_excel_code'][$language]?></h4>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row mb-3" <?= !hasModulePermission('Master Data', 'Supplier', ['view_all_companies']) ? "style='display:none'" : '' ?>>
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
                                                        <button type="button" id="previewButton"><?=$languageArray['preview_data_code'][$language]?></button>
                                                        <div id="previewTable" style="overflow: auto;"></div>
                                                    </div>
                                                    <div class="modal-footer justify-content-between bg-gray-dark color-palette">
                                                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal"><?=$languageArray['close_code'][$language]?></button>
                                                        <button type="button" class="btn btn-success" id="uploadSuppliers"><?=$languageArray['submit_code'][$language]?></button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal fade" id="errorModal" style="display:none">
                                        <div class="modal-dialog modal-xl" style="max-width: 50%;">
                                            <div class="modal-content">
                                                <div class="modal-header bg-gray-dark color-palette">
                                                    <h4 class="modal-title"><?=$languageArray['error_log_code'][$language]?></h4>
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
                                                                <h5 class="card-title mb-0 text-white"><?=$languageArray['previous_records_code'][$language]?></h5>
                                                            </div>
                                                            <div class="flex-shrink-0">
                                                                <?php if(hasModulePermission('Master Data', 'Supplier', ['download_template'])): ?>
                                                                <a href="template/Supplier_Template.xlsx" download>
                                                                    <button type="button" class="btn btn-info waves-effect waves-light">
                                                                        <i class="mdi mdi-file-import-outline align-middle me-1"></i>
                                                                        <?=$languageArray['download_template_code'][$language]?>
                                                                    </button>
                                                                </a>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Supplier', ['upload_excel'])): ?>
                                                                <button type="button" id="uploadExcel" class="btn btn-success waves-effect waves-light">
                                                                    <i class="ri-file-pdf-line align-middle me-1"></i>
                                                                    <?=$languageArray['upload_excel_code'][$language]?>
                                                                </button>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Supplier', ['pull_from_sql'])): ?>
                                                                <button type="button" id="pullSql" class="btn btn-danger waves-effect waves-light">
                                                                    <i class="ri-file-add-line align-middle me-1"></i>
                                                                    <?=$languageArray['pull_from_sql_code'][$language] ?? 'Pull From SQL'?>
                                                                </button>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Supplier', ['post_to_sql'])): ?>
                                                                <button type="button" id="postSqlBulk" class="btn btn-secondary waves-effect waves-light">
                                                                    <i class="ri-upload-cloud-2-fill align-middle me-1"></i>
                                                                    <?=$languageArray['post_to_sql_code'][$language]?>
                                                                </button>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Supplier', ['cancelled'])): ?>
                                                                <button type="button" id="multiDeactivate" class="btn btn-warning waves-effect waves-light">
                                                                    <i class="ri-delete-bin-fill align-middle me-1"></i>
                                                                    <?=$languageArray['delete_code'][$language]?>
                                                                </button>
                                                                <?php endif; ?>

                                                                <?php if(hasModulePermission('Master Data', 'Supplier', ['create'])): ?>
                                                                <button type="button" id="addSupplier" class="btn btn-success waves-effect waves-light" data-bs-toggle="modal" data-bs-target="#addModal">
                                                                    <i class="ri-add-circle-line align-middle me-1"></i>
                                                                    <?=$languageArray['add_new_code'][$language]?>
                                                                </button>
                                                                <?php endif; ?>
                                                            </div> 
                                                        </div> 
                                                    </div>
                                                    <div class="card-body">
                                                        <table id="supplierTable" class="table table-bordered nowrap table-striped align-middle" style="width:100%">
                                                            <thead>
                                                                <tr>
                                                                    <th><input type="checkbox" id="selectAllCheckbox" class="selectAllCheckbox"></th>
                                                                    <th><?=$languageArray['company_code'][$language]?></th>
                                                                    <th><?=$languageArray['supplier_code_code'][$language]?></th>
                                                                    <th><?=$languageArray['company_reg_no_code'][$language]?></th>
                                                                    <th><?=$languageArray['new_reg_no_code'][$language]?></th>
                                                                    <th><?=$languageArray['company_name_code'][$language]?></th>
                                                                    <th><?=$languageArray['address_line_code'][$language]?> 1</th>
                                                                    <th><?=$languageArray['address_line_code'][$language]?> 2</th>
                                                                    <th><?=$languageArray['address_line_code'][$language]?> 3</th>
                                                                    <th><?=$languageArray['phone_code'][$language]?></th>
                                                                    <th><?=$languageArray['fax_code'][$language]?></th>
                                                                    <th><?=$languageArray['pic_code'][$language]?></th>
                                                                    <th><?=$languageArray['ic_code'][$language]?></th>
                                                                    <th><?=$languageArray['tin_code'][$language]?></th>
                                                                    <th><?=$languageArray['account_no_code'][$language]?></th>
                                                                    <th><?=$languageArray['payment_term_code'][$language]?></th>
                                                                    <th><?=$languageArray['payment_term_period_code'][$language]?></th>
                                                                    <th><?=$languageArray['status_code'][$language]?></th>
                                                                    <th><?=$languageArray['action_code'][$language]?><?=actionPermissionNote([hasModulePermission('Master Data', 'Supplier', ['edit']), hasModulePermission('Master Data', 'Supplier', ['cancelled'])])?></th>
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
    $('#selectAllCheckbox').on('change', function() {
        var checkboxes = $('#supplierTable tbody input[type="checkbox"]');
        checkboxes.prop('checked', $(this).prop('checked')).trigger('change');
    });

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

    renderTable();

    $('#filterSearch').on('click', function() {
        renderTable();
    });
    
    $('#submitSupplier').on('click', function(){
        if($('#supplierForm').valid()){
            $('#spinnerLoading').show();
            $.post('php/modules/supplier/index.php', $('#supplierForm').serialize() + '&action=save', function(data){
                var obj = JSON.parse(data);
                if(obj.status === 'success'){
                    table.ajax.reload();
                    $('#spinnerLoading').hide();
                    $('#addModal').modal('hide');
                    toastr["success"](obj.message, "Success:");
                }
                else if(obj.status === 'failed'){
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }
                else{}
            });
        }
    });

    $('#uploadSuppliers').on('click', function(){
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
            url: 'php/modules/supplier/index.php?action=upload&company=' + encodeURIComponent(uploadCompany),
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(data),
            success: function(response) {
                var obj = JSON.parse(response);
                if (obj.status === 'success') {
                    $('#spinnerLoading').hide();
                    $('#uploadModal').modal('hide');
                    toastr["success"](obj.message, "Success:");
                    $('#supplierTable').DataTable().ajax.reload(null, false);
                }
                else if (obj.status === 'failed') {
                    $('#spinnerLoading').hide();
                    toastr["error"](obj.message, "Failed:");
                }
                else if (obj.status === 'error') {
                    $('#spinnerLoading').hide();
                    $('#uploadModal').modal('hide');
                    $('#supplierTable').DataTable().ajax.reload(null, false);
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

    $('#addSupplier').on('click', function(){
        $('#addModal').find('#id').val("");
        $('#addModal').find('#company').val($('#companySearch').val() || sessionCompanyId).trigger('change');
        $('#addModal').find('#supplierCode').val("");
        $('#addModal').find('#sqlSupplierCode').val("");
        $('#addModal').find('#companyName').val("");
        $('#addModal').find('#companyRegNo').val("");
        $('#addModal').find('#newRegNo').val("");
        $('#addModal').find('#addressLine1').val("");
        $('#addModal').find('#addressLine2').val("");
        $('#addModal').find('#addressLine3').val("");
        $('#addModal').find('#addressLine4').val("");
        $('#addModal').find('#postcode').val("");
        $('#addModal').find('#city').val("");
        $('#addModal').find('#state').val("");
        $('#addModal').find('#country').val("").trigger('change');
        $('#addModal').find('#phoneNo').val("");
        $('#addModal').find('#faxNo').val("");
        $('#addModal').find('#mobileNo').val("");
        $('#addModal').find('#phoneNo2').val("");
        $('#addModal').find('#faxNo2').val("");
        $('#addModal').find('#email').val("");
        $('#addModal').find('#contactName').val("");
        $('#addModal').find('#icNo').val("");
        $('#addModal').find('#tinNo').val("");
        $('#addModal').find('#accountNo').val("");
        $('#addModal').find('#paymentTerm').val("Cash").trigger('change');
        $('#addModal').find('#paymentTermPeriod').val("");

        // Remove Validation Error Message
        $('#addModal .is-invalid').removeClass('is-invalid');

        $('#addModal').modal('show');
        
        $('#supplierForm').validate({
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

    $('#pullSql').on('click', function(){
        if (!confirm('Pull suppliers from SQL? Existing suppliers with the same code will be updated, except those with local changes not posted to SQL.')) {
            return;
        }

        var button = $(this);
        button.prop('disabled', true);
        $('#spinnerLoading').show();

        $.post('php/modules/supplier/index.php', {action: 'pull', company: $('#companySearch').val() || ''}, function(data){
            var obj = JSON.parse(data);

            if (obj.status === 'success') {
                toastr["success"](obj.message, "Success:");
                renderTable();
            }
            else {
                toastr["error"](obj.message, "Failed:");
            }
        }).fail(function(){
            toastr["error"]("Failed to pull from SQL", "Failed:");
        }).always(function(){
            button.prop('disabled', false);
            $('#spinnerLoading').hide();
        });
    });

    // Post To SQL - the ticked suppliers, or every unposted supplier matching the filters when none is ticked
    $('#postSqlBulk').on('click', function () {
        var selectedIds = [];

        $("#supplierTable tbody input[type='checkbox']").each(function () {
            if (this.checked) {
                selectedIds.push($(this).val());
            }
        });

        var confirmText = '<?=$languageArray['confirm_post_sql_code'][$language]?>';
        var type = 'ALL';
        if (selectedIds.length > 0) {
            confirmText = '<?=$languageArray['confirm_post_sql_items_code'][$language]?>';
            type = 'MULTI';
        }
        if (!confirm(confirmText)) {
            return;
        }

        var button = $(this);
        button.prop('disabled', true);
        $('#spinnerLoading').show();

        $.post('php/modules/supplier/index.php', {
            action: 'postBulk',
            type: type,
            userID: selectedIds,
            companyId: $('#companySearch').val() || '',
            supplierCode: $('#supplierCodeSearch').val() || '',
            supplierName: $('#supplierNameSearch').val() || ''
        }, function (data) {
            var obj = JSON.parse(data);

            if (obj.status === 'success') {
                toastr["success"](obj.message, "Success:");
            } else {
                toastr["error"](obj.message, "Failed:");
            }
            $('#selectAllCheckbox').prop('checked', false);
            table.ajax.reload();
        }).fail(function () {
            toastr["error"]("Failed to post to SQL", "Failed:");
        }).always(function () {
            button.prop('disabled', false);
            $('#spinnerLoading').hide();
        });
    });

    $('#multiDeactivate').on('click', function () {
        $('#spinnerLoading').show();
        var selectedIds = []; // An array to store the selected 'id' values

        $("#supplierTable tbody input[type='checkbox']").each(function () {
            if (this.checked) {
                selectedIds.push($(this).val());
            }
        });

        if (selectedIds.length > 0) {
            if (confirm('Are you sure you want to delete these suppliers?')) {
                $.post('php/modules/supplier/index.php', {userID: selectedIds, type: 'MULTI', action: 'delete'}, function(data){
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
            // Optionally, you can display a message or take another action if no IDs are selected
            alert("Please select at least one supplier to delete.");
            $('#spinnerLoading').hide();
        }     
    });

    $('#paymentTerm').on('change', function() {
        if ($(this).val() == 'Cash') {
            $('#paymentTermPeriod').val('').prop('disabled', true);
            $('#addModal').find('#paymentTermPeriodDisplay').hide();
        } else {
            $('#paymentTermPeriod').prop('disabled', false);
            $('#addModal').find('#paymentTermPeriodDisplay').show();
        }
    });
});

$('#supplierForm').validate({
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

    // Ensure we handle cases where there may be less than 12 columns
    while (headers.length < 12) {
        headers.push(''); // Adding empty headers to reach 12 columns
    }

    // Create HTML table headers
    var htmlTable = '<table style="width:100%;"><thead><tr>';
    headers.forEach(function(header) {
        htmlTable += '<th>' + header + '</th>';
    });
    htmlTable += '</tr></thead><tbody>';

    // Iterate over the data and create table rows
    for (var i = 1; i < jsonData.length; i++) {
        htmlTable += '<tr>';
        var rowData = jsonData[i];

        // Ensure we handle cases where there may be less than 12 cells in a row
        while (rowData.length < 12) {
            rowData.push(''); // Adding empty cells to reach 12 columns
        }

        for (var j = 0; j < 12; j++) {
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

function renderTable(){
    var companyId = $('#companySearch').val() || '';
    var supplierCode = $('#supplierCodeSearch').val() || '';
    var supplierName = $('#supplierNameSearch').val() || '';

    // Destroy old DataTables if exist
    if ($.fn.DataTable.isDataTable('#supplierTable')) {
        $("#supplierTable").DataTable().clear().destroy();
    }

    table = $("#supplierTable").DataTable({
        "responsive": true,
        "autoWidth": false,
        'processing': true,
        'serverSide': true,
        'serverMethod': 'post',
        'ajax': {
            'url':'php/modules/supplier/index.php',
            'data': { action: 'filter', companyId: companyId, supplierCode: supplierCode, supplierName: supplierName }
        },
        'rowCallback': function(row, data) {
            if (data.is_manual === 'Y') {
                $(row).css('background-color', '#ffcccc');
            }
        },
        'columns': [
            {
                // Add a checkbox with a unique ID for each row
                data: 'id', // Assuming 'serialNo' is a unique identifier for each row
                className: 'select-checkbox',
                orderable: false,
                render: function (data, type, row) {
                    return '<input type="checkbox" class="select-checkbox" id="checkbox_' + data + '" value="'+data+'"/>';
                }
            },
            { data: 'company_name' },
            { data: 'supplier_code' },
            { data: 'company_reg_no' },
            { data: 'new_reg_no' },
            {
                data: 'name',
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return data;
                    }
                    if (row.sql_queue_status === 'FAILED') {
                        var failedTitle = $('<span>').text(row.sql_queue_message || '').html().replace(/"/g, '&quot;');
                        return data + ' <span class="badge bg-danger" title="' + failedTitle + '"><?=$languageArray['sql_post_failed_code'][$language]?></span>';
                    }
                    if (row.sql_queue_status === 'PENDING' || row.sql_queue_status === 'PROCESSING') {
                        return data + ' <span class="badge bg-warning text-dark"><?=$languageArray['sql_queued_code'][$language]?></span>';
                    }
                    return data;
                }
            },
            { data: 'address_line_1' },
            { data: 'address_line_2' },
            { data: 'address_line_3' },
            { data: 'phone_no' },
            { data: 'fax_no' },
            { data: 'contact_name' },
            { data: 'ic_no' },
            { data: 'tin_no' },
            { data: 'account_no' },
            { data: 'payment_term' },
            { data: 'payment_term_period' },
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
                    if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Supplier'] && ['edit', 'cancelled', 'post_to_sql'].some(p => permissions['Master Data']['Supplier'].includes(p)))) {
                        var buttons = `
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="ri-more-fill align-middle"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">`;

                        if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Supplier'] && permissions['Master Data']['Supplier'].includes('edit'))) {
                            buttons += `
                                    <li>
                                        <a class="dropdown-item edit-item-btn" id="edit${data}" onclick="edit(${data})">
                                            <i class="ri-pencil-fill align-bottom me-2 text-muted"></i> <?=$languageArray['edit_code'][$language]?>
                                        </a>
                                    </li>`;
                        }

                        if (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Supplier'] && permissions['Master Data']['Supplier'].includes('cancelled'))) {
                            buttons += `
                                    <li>
                                        <a class="dropdown-item remove-item-btn" id="deactivate${data}" onclick="deactivate(${data})">
                                            <i class="ri-delete-bin-fill align-bottom me-2 text-muted"></i> <?=$languageArray['delete_code'][$language]?>
                                        </a>
                                    </li>`;
                        }

                        if (row.is_manual === 'Y' && (isSADMIN || (permissions['Master Data'] && permissions['Master Data']['Supplier'] && permissions['Master Data']['Supplier'].includes('post_to_sql')))) {
                            buttons += `
                                    <li>
                                        <a class="dropdown-item" id="postSql${data}" onclick="postToSql(${data})">
                                            <i class="ri-upload-cloud-2-fill align-bottom me-2 text-muted"></i> <?=$languageArray['post_to_sql_code'][$language]?>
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
    $.post('php/modules/supplier/index.php', {userID: id, action: 'get'}, function(data){
        var obj = JSON.parse(data);
        
        if(obj.status === 'success'){
            $('#addModal').find('#id').val(obj.message.id);
            $('#addModal').find('#company').val(obj.message.company).trigger('change');
            $('#addModal').find('#supplierCode').val(obj.message.supplier_code);
            $('#addModal').find('#sqlSupplierCode').val(obj.message.sql_supplier_code);
            $('#addModal').find('#companyName').val(obj.message.name);
            $('#addModal').find('#companyRegNo').val(obj.message.company_reg_no);
            $('#addModal').find('#newRegNo').val(obj.message.new_reg_no);
            $('#addModal').find('#addressLine1').val(obj.message.address_line_1);
            $('#addModal').find('#addressLine2').val(obj.message.address_line_2);
            $('#addModal').find('#addressLine3').val(obj.message.address_line_3);
            $('#addModal').find('#addressLine4').val(obj.message.address_line_4);
            $('#addModal').find('#postcode').val(obj.message.postcode);
            $('#addModal').find('#city').val(obj.message.city);
            $('#addModal').find('#state').val(obj.message.state);
            // A country that is not in the pulled list must still show and save
            if (obj.message.country && $('#addModal #country option[value="' + obj.message.country + '"]').length === 0) {
                $('#addModal #country').append(new Option(obj.message.country, obj.message.country));
            }
            $('#addModal').find('#country').val(obj.message.country).trigger('change');
            $('#addModal').find('#phoneNo').val(obj.message.phone_no);
            $('#addModal').find('#faxNo').val(obj.message.fax_no);
            $('#addModal').find('#mobileNo').val(obj.message.mobile_no);
            $('#addModal').find('#phoneNo2').val(obj.message.phone_no_2);
            $('#addModal').find('#faxNo2').val(obj.message.fax_no_2);
            $('#addModal').find('#email').val(obj.message.email);
            $('#addModal').find('#contactName').val(obj.message.contact_name);
            $('#addModal').find('#icNo').val(obj.message.ic_no);
            $('#addModal').find('#tinNo').val(obj.message.tin_no);
            $('#addModal').find('#accountNo').val(obj.message.account_no);
            $('#addModal').find('#paymentTerm').val(obj.message.payment_term).trigger('change');
            $('#addModal').find('#paymentTermPeriod').val(obj.message.payment_term_period);

            // Remove Validation Error Message
            $('#addModal .is-invalid').removeClass('is-invalid');

            $('#addModal').modal('show');

            $('#supplierForm').validate({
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

function postToSql(id){
    if (!confirm('<?=$languageArray['confirm_post_sql_code'][$language]?>')) {
        return;
    }

    $('#spinnerLoading').show();
    $.post('php/modules/supplier/index.php', {action: 'post', id: id}, function(data){
        var obj = JSON.parse(data);

        if (obj.status === 'success') {
            toastr["success"](obj.message, "Success:");
            table.ajax.reload();
        }
        else {
            toastr["error"](obj.message, "Failed:");
        }
    }).fail(function(){
        toastr["error"]("Failed to post to SQL", "Failed:");
    }).always(function(){
        $('#spinnerLoading').hide();
    });
}

function deactivate(id){
    $('#spinnerLoading').show();
    if (confirm('Are you sure you want to delete this supplier?')) {
        $.post('php/modules/supplier/index.php', {userID: id, action: 'delete'}, function(data){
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

function reactivate(id) {
  if (confirm('Do you want to reactivate this supplier?')) {
    $('#spinnerLoading').show();
    $.post('php/reactivateMasterData.php', {userID: id, type: "Supplier"}, function(data){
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
