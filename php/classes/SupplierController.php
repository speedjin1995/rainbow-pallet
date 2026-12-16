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
            'phoneNo'           => $this->getPost('phoneNo'),
            'faxNo'             => $this->getPost('faxNo'),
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
