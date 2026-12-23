<?php
    $hasWeighingView = hasPermission('Weighing', ['view', 'create', 'edit']);
    $canViewAllCompanies = hasModulePermission('Sawn Timber', 'Sawn Timber', ['view_all_companies']);
    $hasSawnTimberView = hasPermission('Sawn Timber', ['view', 'create', 'edit']) && ($canViewAllCompanies || (($currentCompanyHasSawnTimber ?? 'N') === 'Y'));
    $hasAccountingView = hasPermission('Accounting', ['view', 'create', 'edit']);
    $hasMasterDataView = hasPermission('Master Data', ['view', 'create', 'edit']);
    $hasReportView = hasPermission('Reports', ['view']);
    $hasDashboardView = hasModulePermission('Dashboard', 'Dashboard', ['view']);
    $hasUserManagementView = hasPermission('User Management', ['view', 'create', 'edit']);
?>
<!-- ========== App Menu ========== -->
<div class="app-menu navbar-menu">
    <!-- LOGO -->
    <div class="navbar-brand-box">
        <!-- Dark Logo-->
        <a href="index.php" class="logo logo-dark">
            <span class="logo-sm">
                <img src="assets/images/logo-sm.jpg" alt="" height="70">
            </span>
            <span class="logo-lg">
                <img src="assets/images/logo-lg.png" alt="" height="60">
            </span>
        </a>
        <!-- Light Logo-->
        <a href="index.php" class="logo logo-light">
            <span class="logo-sm">
                <img src="assets/images/logo-sm.jpg" alt="" height="70">
            </span>
            <span class="logo-lg">
                <img src="assets/images/logo-lg.png" alt="" height="60">
            </span>
        </a>
        <button type="button" class="btn btn-sm p-0 fs-20 header-item float-end btn-vertical-sm-hover"
            id="vertical-hover">
            <i class="ri-record-circle-line"></i>
        </button>
    </div>

    <div id="scrollbar">
        <div class="container-fluid">

            <div id="two-column-menu">
            </div>
            <ul class="navbar-nav" id="navbar-nav">
                <li class="menu-title"><span><?=$lang['t-menu']?></span></li>
                <?php if($hasDashboardView): ?>
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link menu-link"><i class="mdi mdi-view-dashboard-outline"></i> <span><?=$languageArray['dashboard_code'][$language] ?? 'Dashboard'?></span></a>
                </li>
                <?php endif; ?>
                <?php if($hasWeighingView || $hasSawnTimberView): ?>
                <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarWeighing" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarWeighing">
                        <i class="mdi mdi-weight"></i> <span><?=$languageArray['weighing_code'][$language]?></span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarWeighing">
                        <ul class="nav nav-sm flex-column">
                            <?php if($hasWeighingView): ?>
                            <li class="nav-item">
                                <a href="index.php" class="nav-link"><?=$languageArray['daily_weighing_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if($hasSawnTimberView): ?>
                            <li class="nav-item">
                                <a href="sawnTimber.php" class="nav-link"><?=isset($languageArray['sawn_timber_code'][$language]) ? $languageArray['sawn_timber_code'][$language] : 'Sawn Timber'?></a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </li>
                <?php endif; ?>
                <!--li class="nav-item">
                    <a href="bitumen.php" class="nav-link"><i class="mdi mdi-domain"></i></i><?=$lang['t-bitumen']?></a>
                </li-->         
                <!-- <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarDashboards" data-bs-toggle="collapse" role="button"
                        aria-expanded="true" aria-controls="sidebarDashboards">
                        <i class="ri-dashboard-2-line"></i> <span><?=$lang['t-weightweighing']?></span>
                    </a>
                    <div class="collapse show menu-dropdown" id="sidebarDashboards">
                        <ul class="nav nav-sm flex-column">
                            <li class="nav-item">
                                <a href="weighing.php" class="nav-link"><?=$lang['t-weighing']?></a>
                            </li>
                        </ul>
                    </div>
                </li> -->

                <?php if($hasAccountingView): ?>
                <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarAccounting" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarAccounting">
                        <i class="ri-money-dollar-circle-line"></i> <span><?=$languageArray['accounting_code'][$language]?></span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarAccounting">
                        <ul class="nav nav-sm flex-column">
                            <!-- <li class="nav-item">
                                <a href="salesOrder.php" class="nav-link"><?=$lang['t-so']?></a>
                            </li>
                            <li class="nav-item">
                                <a href="purchaseOrder.php" class="nav-link"><?=$lang['t-po']?></a>
                            </li> -->
                            <!-- <?php if(hasModulePermission('Accounting', 'Payment Voucher', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="paymentVoucher.php" class="nav-link"><?=$languageArray['payment_voucher_code'][$language]?></a>
                            </li>
                            <?php endif; ?> -->

                            <?php if(hasModulePermission('Accounting', 'Delivery Order', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="deliveryOrder.php" class="nav-link"><?=$languageArray['delivery_order_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Accounting', 'Goods Received', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="goodsReceived.php" class="nav-link"><?=$languageArray['goods_received_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Accounting', 'Stock Transfer', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="stockTransfer.php" class="nav-link"><?=$languageArray['stock_transfer_code'][$language] ?? 'Stock Transfer'?></a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </li>
                <?php endif; ?>

                <?php if($hasMasterDataView): ?>
                <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarMasterdata" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarMasterdata">
                        <i class="ri-database-2-line"></i> <span><?=$languageArray['master_data_code'][$language]?></span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarMasterdata">
                        <ul class="nav nav-sm flex-column">
                            <?php if(hasModulePermission('Master Data', 'Translation', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="message.php" class="nav-link"><?=$languageArray['message_resource_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Master Data', 'Companies', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="companies.php" class="nav-link"><?=$languageArray['companies_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Master Data', 'Customer', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="customer.php" class="nav-link"><?=$languageArray['customer_code'][$language]?></a>
                            </li>
                            <?php endif; ?>
                            
                            <?php if(hasModulePermission('Master Data', 'Supplier', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="supplier.php" class="nav-link"><?=$languageArray['supplier_code'][$language]?></a>
                            </li>
                            <?php endif; ?>
                            
                            <?php if(hasModulePermission('Master Data', 'Product Category', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="productCategories.php" class="nav-link"><?=$languageArray['product_category_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Master Data', 'Units', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="units.php" class="nav-link"><?=$languageArray['units_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Master Data', 'Items', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="items.php" class="nav-link"><?=$languageArray['items_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Master Data', 'Destination', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="destination.php" class="nav-link"><?=$languageArray['destination_code'][$language]?></a>
                            </li>
                            <?php endif; ?>

                            <?php if(hasModulePermission('Master Data', 'Locations', ['view', 'create', 'edit'])): ?>                
                            <li class="nav-item">
                                <a href="locations.php" class="nav-link"><?=$languageArray['locations_code'][$language]?></a>
                            </li>  
                            <?php endif; ?>
                            
                            <?php if(hasModulePermission('Master Data', 'Vehicles', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="vehicle.php" class="nav-link"><?=$languageArray['vehicle_code'][$language]?></a>
                            </li>
                            <?php endif; ?>
                            
                            <?php if(hasModulePermission('Master Data', 'Projects', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="projects.php" class="nav-link"><?=$languageArray['projects_code'][$language]?></a>
                            </li>
                            <?php endif; ?>
                            
                            <!-- Hidden Screens -->
                            <!-- <?php if(hasModulePermission('Master Data', 'Products', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="product.php" class="nav-link"><?=$languageArray['product_code'][$language]?></a>
                            </li>
                            <?php endif; ?>
                            
                            <?php if(hasModulePermission('Master Data', 'Raw Material', ['view', 'create', 'edit'])): ?>
                            <li class="nav-item">
                                <a href="rawMaterial.php" class="nav-link"><?=$languageArray['raw_material_code'][$language]?></a>
                            </li>
                            <?php endif; ?> -->
                            
                            <?php if(hasModulePermission('Master Data', 'Transporter', ['view', 'create', 'edit'])): ?>
                            <!--li class="nav-item" style="display:none;">
                                <a href="transporter.php" class="nav-link"><?=$languageArray['transporter_code'][$language]?></a>
                            </li-->
                            <?php endif; ?>
                            
                            <?php if(hasModulePermission('Master Data', 'Plant', ['view', 'create', 'edit'])): ?>
                            <!--li class="nav-item">
                                <a href="plant.php" class="nav-link"><?=$languageArray['plant_code'][$language]?></a>
                            </li-->
                            <?php endif; ?>

                            <!-- <?php if(hasModulePermission('Master Data', 'Sawn Timber Species', ['view', 'create', 'edit'])): ?>                
                            <li class="nav-item">
                                <a href="sawnTimberSpecies.php" class="nav-link"><?=$languageArray['species_code'][$language]?></a>
                            </li>
                            <?php endif; ?> -->

                            <!-- <?php if(hasModulePermission('Master Data', 'PV Items', ['view', 'create', 'edit'])): ?>                
                            <li class="nav-item">
                                <a href="pvItems.php" class="nav-link"><?=$languageArray['pv_items_code'][$language]?></a>
                            </li>
                            <?php endif; ?> -->
                        </ul>
                    </div>
                </li>
                <?php endif; ?>

                <?php if($hasReportView): ?>
                <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarReport" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarReport">
                        <i class="ri-file-chart-line"></i> <span><?=$languageArray['report_code'][$language]?></span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarReport">
                        <ul class="nav nav-sm flex-column">
                            <li class="nav-item">
                                <!-- <li class="nav-item">
                                    <a href="weighingReport.php" class="nav-link"><?=$languageArray['weighing_report_code'][$language]?></a>
                                </li> -->
                                <?php if(hasModulePermission('Reports', 'Sales', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="salesReport.php" class="nav-link"><?=$languageArray['dispatch_report_code'][$language]?></a>
                                </li>
                                <?php endif; ?>
                                
                                <?php if(hasModulePermission('Reports', 'Purchase', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="purchaseReport.php" class="nav-link"><?=$languageArray['receiving_report_code'][$language]?></a>
                                </li>
                                <?php endif; ?>
                                
                                <!-- <?php if(hasModulePermission('Reports', 'Local', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="localReport.php" class="nav-link"><?=$languageArray['internal_transfer_report_code'][$language]?></a>
                                </li>
                                <?php endif; ?> -->

                                <?php if(hasModulePermission('Reports', 'Port', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="portReport.php" class="nav-link"><?=$languageArray['trx_to_port_code'][$language]?></a>
                                </li>
                                <?php endif; ?>

                                <?php if(hasModulePermission('Reports', 'Miscellaneous', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="miscReport.php" class="nav-link"><?=$languageArray['miscellaneous_report_code'][$language]?></a>
                                </li>
                                <?php endif; ?>

                                <?php if(hasModulePermission('Reports', 'Production', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="productionReport.php" class="nav-link"><?=$languageArray['production_report_code'][$language]?></a>
                                </li>
                                <?php endif; ?>

                                <?php if(hasModulePermission('Reports', 'Audit Log', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="auditLog.php" class="nav-link"><?=$languageArray['audit_log_code'][$language]?></a>
                                </li>
                                <?php endif; ?>

                                <?php if(hasModulePermission('Reports', 'Api Log', ['view'])): ?>
                                <li class="nav-item">
                                    <a href="apiLog.php" class="nav-link"><?=$languageArray['api_log_code'][$language]?></a>
                                </li>
                                <?php endif; ?>                        
                            </li>
                        </ul>
                    </div>
                </li>
                <?php endif; ?>

                <?php if($hasUserManagementView): ?>
                <li class="nav-item">
                    <a class="nav-link menu-link" href="#userManagement" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="userManagement">
                        <i class="ri-shield-user-line"></i> <span><?=$languageArray['user_management_code'][$language]?></span>
                    </a>
                    <div class="collapse menu-dropdown" id="userManagement">
                        <ul class="nav nav-sm flex-column">
                            <li class="nav-item">
                                <?php if(hasModulePermission('User Management', 'User Setup', ['view', 'create', 'edit'])): ?>
                                <li class="nav-item">
                                    <a href="user.php" class="nav-link"><?=$languageArray['staff_code'][$language]?></a>
                                </li>
                                <?php endif; ?>
                                <?php if(hasModulePermission('User Management', 'Role', ['view', 'create', 'edit'])): ?>
                                <li class="nav-item">
                                    <a href="roles.php" class="nav-link"><?=$languageArray['roles_code'][$language]?></a>
                                </li>
                                <?php endif; ?>
                                <?php if(hasModulePermission('User Management', 'Modules', ['view', 'create', 'edit'])): ?>
                                <li class="nav-item">
                                    <a href="modules.php" class="nav-link"><?=$languageArray['module_code'][$language]?></a>
                                </li>
                                <?php endif; ?>
                                <?php if(hasModulePermission('User Management', 'Permission', ['view', 'create', 'edit'])): ?>
                                <li class="nav-item">
                                    <a href="permissions.php" class="nav-link"><?=$languageArray['permissions_code'][$language]?></a>
                                </li>
                                <?php endif; ?>                 
                            </li>
                        </ul>
                    </div>
                </li>
                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link menu-link" href="#sidebarAuth" data-bs-toggle="collapse" role="button"
                        aria-expanded="false" aria-controls="sidebarAuth">
                        <i class="ri-account-circle-line"></i> <span><?=$languageArray['setting_code'][$language]?></span>
                    </a>
                    <div class="collapse menu-dropdown" id="sidebarAuth">
                        <ul class="nav nav-sm flex-column">
                            <li class="nav-item">
                                <!-- <li class="nav-item">
                                    <a href="portSetup.php" class="nav-link"><?=$languageArray['port_setup_code'][$language]?></a>
                                </li>  -->
                                <li class="nav-item">
                                    <a href="myProfile.php" class="nav-link"><?=$languageArray['profile_code'][$language]?></a>
                                </li>
                            </li>
                        </ul>
                    </div>
                </li>

                <li class="nav-item">
                    <a href="php/logout.php" class="nav-link"><i class="mdi mdi-logout-variant"></i> <span><?=$languageArray['logout_code'][$language]?></span></a>
                </li>                 
            </ul>
        </div>
        <!-- Sidebar -->
    </div>
    <div class="sidebar-background"></div>
</div>
<!-- Left Sidebar End -->
<!-- Vertical Overlay-->
<div class="vertical-overlay"></div>
