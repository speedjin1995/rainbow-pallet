<?php
require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../services/SupplierService.php';

class SupplierController extends BaseController {
    protected $table = 'Supplier';
    private $service;

    public function __construct($db) {
        parent::__construct($db);
        $this->service = new SupplierService($db, $this->username);
    }

    public function handleFilter() {
        echo json_encode($this->service->filter($_POST));
    }

    public function handleGet() {
        $id = $_POST['userID'] ?? null;
        if (!$id) {
            $this->failed('Missing Attribute');
        }
        $data = $this->service->get($id);
        if ($data === null) {
            $this->failed('Record not found');
        }
        echo json_encode(['status' => 'success', 'message' => $data]);
    }

    public function handleSave() {
        $supplierCode = $_POST['supplierCode'] ?? null;
        if (empty($supplierCode)) {
            $this->failed('Please fill in all the fields');
        }
        $f = [
            'supplierId'        => $this->getPost('id'),
            'company'           => $this->getPost('company'),
            'supplierCode'      => $this->getPost('supplierCode'),
            'companyRegNo'      => $this->getPost('companyRegNo'),
            'newRegNo'          => $this->getPost('newRegNo'),
            'companyName'       => $this->getPost('companyName'),
            'addressLine1'      => $this->getPost('addressLine1'),
            'addressLine2'      => $this->getPost('addressLine2'),
            'addressLine3'      => $this->getPost('addressLine3'),
            'addressLine4'      => $this->getPost('addressLine4'),
            'postcode'      => $this->getPost('postcode'),
            'city'      => $this->getPost('city'),
            'state'      => $this->getPost('state'),
            'country'      => $this->getPost('country'),
            'phoneNo'           => $this->getPost('phoneNo'),
            'faxNo'             => $this->getPost('faxNo'),
            'mobileNo'          => $this->getPost('mobileNo'),
            'phoneNo2'          => $this->getPost('phoneNo2'),
            'faxNo2'            => $this->getPost('faxNo2'),
            'email'             => $this->getPost('email'),
            'contactName'       => $this->getPost('contactName'),
            'icNo'              => $this->getPost('icNo'),
            'tinNo'             => $this->getPost('tinNo'),
            'paymentTerm'       => $this->getPost('paymentTerm'),
            'paymentTermPeriod' => $this->getPost('paymentTermPeriod'),
            'accountNo'         => $this->getPost('accountNo'),
        ];
        try {
            $this->db->begin_transaction();
            $this->service->save($f);
            $this->db->commit();
            $message = !empty($f['supplierId']) ? 'Updated Successfully!!' : 'Added Successfully!!';
            $this->success($message);
        } catch (Exception $e) {
            $this->db->rollback();
            $this->failed($e->getMessage());
        }
    }

    public function handleDelete() {
        $id = $_POST['userID'] ?? null;
        if (!$id) {
            $this->failed('Please fill in all the fields');
        }
        $isMulti = isset($_POST['type']) && $_POST['type'] === 'MULTI';
        try {
            $this->service->delete($id, $isMulti);
            $this->success('Deleted');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    public function handlePull() {
        if (!hasModulePermission('Master Data', 'Supplier', ['pull_from_sql'])) {
            $this->failed('You do not have permission to pull from SQL');
        }

        // Same company rule as upload - never trust the frontend value for restricted users
        if (hasModulePermission('Master Data', 'Supplier', ['view_all_companies'])) {
            $companyId = intval($this->getPost('company', 0));
        } else {
            $companyId = isset($_SESSION['company_id']) ? intval($_SESSION['company_id']) : 0;
        }

        if ($companyId <= 0) {
            $this->failed('Please select a company');
        }

        $company = searchCompanyById($companyId, $this->db);
        if (empty($company) || $company['status'] != '0') {
            $this->failed('Company not found');
        }

        try {
            $result = $this->service->pullFromSql($companyId);
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }

        if ($result['status'] === 'success') {
            $this->success($result['message']);
        } else {
            $this->failed($result['message']);
        }
    }

    public function handlePost() {
        if (!hasModulePermission('Master Data', 'Supplier', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $id = intval($this->getPost('id', 0));
        $supplier = $id > 0 ? $this->service->get($id) : null;
        if (empty($supplier)) {
            $this->failed('Record not found');
        }

        // Restricted users may only post their own company's suppliers
        if (!hasModulePermission('Master Data', 'Supplier', ['view_all_companies']) && (int) $supplier['company'] !== (int) ($_SESSION['company_id'] ?? 0)) {
            $this->failed('Record not found');
        }

        try {
            $result = $this->service->postToSql($id);
        } catch (Exception $e) {
            error_log('Supplier post to SQL: ' . $e->getMessage());
            $this->failed('Failed to post supplier to SQL');
        }

        if ($result['status'] === 'success') {
            $this->success($result['message']);
        } else {
            $this->failed($result['message']);
        }
    }

    // Queue many suppliers for posting: every ticked one (type MULTI, even if already in SQL - it updates SQL) or every unposted supplier matching the filters (type ALL)
    public function handlePostBulk() {
        if (!hasModulePermission('Master Data', 'Supplier', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $viewAll = hasModulePermission('Master Data', 'Supplier', ['view_all_companies']);
        $onlyCompany = 0;
        if (!$viewAll) {
            $onlyCompany = (int) ($_SESSION['company_id'] ?? 0);
        }

        $ids = [];
        try {
            if (($this->getPost('type') ?? '') === 'MULTI') {
                $ticked = $_POST['userID'] ?? [];
                if (!is_array($ticked)) {
                    $ticked = [$ticked];
                }
                foreach ($ticked as $tickedId) {
                    $supplier = $this->service->get(intval($tickedId));
                    if (empty($supplier) || $supplier['status'] != '0') {
                        continue;
                    }
                    if ($onlyCompany > 0 && (int) $supplier['company'] !== $onlyCompany) {
                        continue;
                    }
                    $ids[] = (int) $supplier['id'];
                }
            } else {
                $ids = $this->service->getUnpostedIds(
                    intval($this->getPost('companyId', 0)),
                    (string) $this->getPost('supplierCode', ''),
                    (string) $this->getPost('supplierName', ''),
                    $onlyCompany
                );
            }
        } catch (Exception $e) {
            error_log('Supplier bulk post to SQL: ' . $e->getMessage());
            $this->failed('Failed to post suppliers to SQL');
        }

        if (count($ids) === 0) {
            $this->failed('No suppliers to post');
        }

        // Posting takes one SQL login per batch - the cron worker (php/cron/sqlPostQueue.php) does it
        try {
            $queue = $this->service->enqueueSqlPost($ids, $this->username);
        } catch (Exception $e) {
            error_log('Supplier bulk post to SQL: ' . $e->getMessage());
            $this->failed('Failed to queue suppliers for SQL');
        }

        if ($queue['queued'] === 0) {
            $this->failed('These suppliers are already queued for SQL');
        }

        $message = $queue['queued'] . ' suppliers queued for SQL. They will be posted within a few minutes.';
        if ($queue['skipped'] > 0) {
            $message .= ' (' . $queue['skipped'] . ' already queued)';
        }
        $this->success($message);
    }

    public function handleList() {
        $companyId = intval($this->getPost('company'));
        if ($companyId <= 0) {
            $this->failed('Invalid company');
        }
        $list = $this->service->getListByCompany($companyId);
        echo json_encode(['status' => 'success', 'data' => $list]);
        exit;
    }

    public function handleUpload() {
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) {
            $this->failed('Please fill in all the fields');
        }

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Master Data', 'Supplier', ['view_all_companies'])) {
            $companyId = isset($_GET['company']) ? intval($_GET['company']) : 0;
        } else {
            $companyId = isset($_SESSION['company_id']) ? intval($_SESSION['company_id']) : 0;
        }

        if ($companyId <= 0) {
            $this->failed('Please select a company');
        }

        $company = searchCompanyById($companyId, $this->db);
        if (empty($company) || $company['status'] != '0') {
            $this->failed('Company not found');
        }

        $errors = $this->service->upload($data, $companyId);
        if (!empty($errors)) {
            echo json_encode(['status' => 'error', 'message' => $errors]);
        } else {
            $this->success('Added Successfully!!');
        }
    }
}
?>
