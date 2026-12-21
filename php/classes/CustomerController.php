<?php
require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../services/CustomerService.php';

class CustomerController extends BaseController {
    protected $table = 'Customer';
    private $service;

    public function __construct($db) {
        parent::__construct($db);
        $this->service = new CustomerService($db, $this->username);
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
        $customerCode = $_POST['customerCode'] ?? null;
        if (empty($customerCode)) {
            $this->failed('Please fill in all the fields');
        }
        $f = [
            'customerId'   => $this->getPost('id'),
            'company'      => $this->getPost('company'),
            'customerCode' => $this->getPost('customerCode'),
            'companyRegNo' => $this->getPost('companyRegNo'),
            'newRegNo'     => $this->getPost('newRegNo'),
            'companyName'  => $this->getPost('companyName'),
            'addressLine1' => $this->getPost('addressLine1'),
            'addressLine2' => $this->getPost('addressLine2'),
            'addressLine3' => $this->getPost('addressLine3'),
            'addressLine4' => $this->getPost('addressLine4'),
            'postcode' => $this->getPost('postcode'),
            'city' => $this->getPost('city'),
            'state' => $this->getPost('state'),
            'country' => $this->getPost('country'),
            'phoneNo'      => $this->getPost('phoneNo'),
            'faxNo'        => $this->getPost('faxNo'),
            'mobileNo'     => $this->getPost('mobileNo'),
            'phoneNo2'     => $this->getPost('phoneNo2'),
            'faxNo2'       => $this->getPost('faxNo2'),
            'email'        => $this->getPost('email'),
            'contactName'  => $this->getPost('contactName'),
            'icNo'         => $this->getPost('icNo'),
            'tinNo'        => $this->getPost('tinNo'),
        ];
        try {
            $this->db->begin_transaction();
            $this->service->save($f);
            $this->db->commit();
            $message = !empty($f['customerId']) ? 'Updated Successfully!!' : 'Added Successfully!!';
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
        if (hasModulePermission('Master Data', 'Customer', ['view_all_companies'])) {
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

    public function handlePull() {
        if (!hasModulePermission('Master Data', 'Customer', ['pull_from_sql'])) {
            $this->failed('You do not have permission to pull from SQL');
        }

        // Same company rule as upload - never trust the frontend value for restricted users
        if (hasModulePermission('Master Data', 'Customer', ['view_all_companies'])) {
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
        if (!hasModulePermission('Master Data', 'Customer', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $id = intval($this->getPost('id', 0));
        $customer = $id > 0 ? $this->service->get($id) : null;
        if (empty($customer)) {
            $this->failed('Record not found');
        }

        // Restricted users may only post their own company's customers
        if (!hasModulePermission('Master Data', 'Customer', ['view_all_companies']) && (int) $customer['company'] !== (int) ($_SESSION['company_id'] ?? 0)) {
            $this->failed('Record not found');
        }

        try {
            $result = $this->service->postToSql($id);
        } catch (Exception $e) {
            error_log('Customer post to SQL: ' . $e->getMessage());
            $this->failed('Failed to post customer to SQL');
        }

        if ($result['status'] === 'success') {
            $this->success($result['message']);
        } else {
            $this->failed($result['message']);
        }
    }

    // Queue many customers for posting: every ticked one (type MULTI, even if already in SQL - it updates SQL) or every unposted customer matching the filters (type ALL)
    public function handlePostBulk() {
        if (!hasModulePermission('Master Data', 'Customer', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $viewAll = hasModulePermission('Master Data', 'Customer', ['view_all_companies']);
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
                    $customer = $this->service->get(intval($tickedId));
                    if (empty($customer) || $customer['status'] != '0') {
                        continue;
                    }
                    if ($onlyCompany > 0 && (int) $customer['company'] !== $onlyCompany) {
                        continue;
                    }
                    $ids[] = (int) $customer['id'];
                }
            } else {
                $ids = $this->service->getUnpostedIds(
                    intval($this->getPost('companyId', 0)),
                    (string) $this->getPost('customerCode', ''),
                    (string) $this->getPost('customerName', ''),
                    $onlyCompany
                );
            }
        } catch (Exception $e) {
            error_log('Customer bulk post to SQL: ' . $e->getMessage());
            $this->failed('Failed to post customers to SQL');
        }

        if (count($ids) === 0) {
            $this->failed('No customers to post');
        }

        // Posting takes one SQL login per batch - the cron worker (php/cron/sqlPostQueue.php) does it
        try {
            $queue = $this->service->enqueueSqlPost($ids, $this->username);
        } catch (Exception $e) {
            error_log('Customer bulk post to SQL: ' . $e->getMessage());
            $this->failed('Failed to queue customers for SQL');
        }

        if ($queue['queued'] === 0) {
            $this->failed('These customers are already queued for SQL');
        }

        $message = $queue['queued'] . ' customers queued for SQL. They will be posted within a few minutes.';
        if ($queue['skipped'] > 0) {
            $message .= ' (' . $queue['skipped'] . ' already queued)';
        }
        $this->success($message);
    }
}
?>
