<?php
require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../services/ProductCategoryService.php';

class ProductCategoryController extends BaseController {
    protected $table = 'Product_Categories';
    private $service;

    public function __construct($db) {
        parent::__construct($db);
        $this->service = new ProductCategoryService($db, $this->username);
    }

    public function handleFilter() {
        echo json_encode($this->service->filter($_POST));
    }

    public function handleGet() {
        $id = $_POST['id'] ?? null;
        if (!$id) {
            $this->failed('Missing Attribute');
        }
        $data = $this->service->get($id);
        if ($data === null) {
            $this->failed('Record not found');
        }
        echo json_encode(['status' => 'success', 'data' => $data]);
    }

    public function handlePull() {
        if (!hasModulePermission('Master Data', 'Product Category', ['pull_from_sql'])) {
            $this->failed('You do not have permission to pull from SQL');
        }

        // Never trust the frontend company for restricted users
        if (hasModulePermission('Master Data', 'Product Category', ['view_all_companies'])) {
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

    // Post the ticked categories, or every active category of the company when none is ticked
    public function handlePost() {
        if (!hasModulePermission('Master Data', 'Product Category', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $viewAll = hasModulePermission('Master Data', 'Product Category', ['view_all_companies']);
        $ids = isset($_POST['ids']) ? (array) $_POST['ids'] : [];
        if ($viewAll) {
            $companyId = intval($this->getPost('company', 0));
        } else {
            $companyId = isset($_SESSION['company_id']) ? intval($_SESSION['company_id']) : 0;
        }
        if (count($ids) === 0 && $companyId <= 0) {
            $this->failed('Please select a company');
        }

        try {
            $categories = $this->service->getForSqlPost($ids, $companyId);
        } catch (Exception $e) {
            error_log('Category post to SQL: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }

        // Restricted users may only post their own company's categories
        $byCompany = [];
        foreach ($categories as $category) {
            if (!$viewAll && (int) $category['company'] !== (int) ($_SESSION['company_id'] ?? 0)) {
                continue;
            }
            $byCompany[(int) $category['company']][] = $category;
        }
        if (count($byCompany) === 0) {
            $this->failed('Record not found');
        }

        $posted = 0;
        $failed = 0;
        $firstError = '';
        foreach ($byCompany as $company => $list) {
            try {
                $results = $this->service->postManyToSql($list, $company);
            } catch (Exception $e) {
                $failed += count($list);
                if ($firstError === '') {
                    $firstError = $e->getMessage();
                }
                continue;
            }
            foreach ($results as $result) {
                if ($result['status'] === 'success') {
                    $posted++;
                } else {
                    $failed++;
                    if ($firstError === '') {
                        $firstError = $result['message'];
                    }
                }
            }
        }

        if ($failed === 0) {
            $this->success('Posted ' . $posted . ' categories to SQL');
        } elseif ($posted === 0 && $failed === 1) {
            $this->failed($firstError);
        } else {
            $this->failed('Posted ' . $posted . ', failed ' . $failed . ': ' . $firstError);
        }
    }

    public function handleSave() {
        $categoryName = $_POST['categoryName'] ?? null;
        if (empty($categoryName)) {
            $this->failed('Please fill in all the fields');
        }
        $f = [
            'id'                => $this->getPost('id'),
            'company'           => $this->getPost('company'),
            'categoryCode'      => $this->getPost('categoryCode'),
            'categoryName'      => $this->getPost('categoryName'),
            'postToSql'         => $this->getPost('postToSql'),
            'transactionStatus' => isset($_POST['transactionStatus']) ? $_POST['transactionStatus'] : [],
            'isSawnTimber'      => $this->getPost('isSawnTimber'),
        ];
        try {
            $this->db->begin_transaction();
            $this->service->save($f);
            $this->db->commit();
            $message = !empty($f['id']) ? 'Updated Successfully!!' : 'Added Successfully!!';
            $this->success($message);
        } catch (Exception $e) {
            $this->db->rollback();
            $this->failed($e->getMessage());
        }
    }

    public function handleDelete() {
        $id = $_POST['id'] ?? null;
        $type = $_POST['type'] ?? null;
        if (!$id) {
            $this->failed('Please fill in all the fields');
        }
        $reassign = $_POST['reassign'] ?? [];
        try {
            $this->db->begin_transaction();
            $this->service->delete($id, $type, $reassign);
            $this->db->commit();
            $this->success('Deleted Successfully!!');
        } catch (Exception $e) {
            $this->db->rollback();
            $this->failed($e->getMessage());
        }
    }

    public function handleCheckItems() {
        $id = $_POST['id'] ?? null;
        if (!$id) {
            $this->failed('Missing Attribute');
        }
        try {
            $data = $this->service->getTiedItems($id);
            echo json_encode(['status' => 'success', 'data' => $data]);
        } catch (Exception $e) {
            $this->failed('Something went wrong');
        }
    }

    public function handleReactivate() {
        $id = $_POST['id'] ?? null;
        if (!$id) {
            $this->failed('Missing Attribute');
        }
        try {
            $this->db->begin_transaction();
            $this->service->reactivate($id);
            $this->db->commit();
            $this->success('Reactivated Successfully!!');
        } catch (Exception $e) {
            $this->db->rollback();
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
        exit();
    }

    public function handleUpload() {
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) {
            $this->failed('No data provided');
        }

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Master Data', 'Product Category', ['view_all_companies'])) {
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
