<?php
require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../services/Accounting/GoodsReceived/GoodsReceivedService.php';

class GoodsReceivedController extends BaseController {
    protected $table = 'Weight';
    private $service;

    public function __construct($db) {
        parent::__construct($db);
        $this->service = new GoodsReceivedService($db, $this->username);
    }

    public function handleFilter() {
        $this->requirePermission('view');
        try {
            echo json_encode($this->service->filter($_POST));
        } catch (mysqli_sql_exception $e) {
            error_log('GoodsReceived filter: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }
    }

    public function handleExport() {
        $this->requirePermission('export');
        try {
            $export = $this->service->export($_GET);
        } catch (mysqli_sql_exception $e) {
            error_log('GoodsReceived export: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }

        // Headers for download
        header("Content-Type: application/vnd.ms-excel");
        header("Content-Disposition: attachment; filename=\"{$export['fileName']}\"");
        echo $export['content'];
        exit;
    }

    public function handlePost() {
        $this->requirePermission('post_to_sql');
        try {
            $result = $this->service->post($_POST);
            $this->response($result['status'], $result['message'], array_diff_key($result, ['status' => 1, 'message' => 1]));
        } catch (mysqli_sql_exception $e) {
            error_log('GoodsReceived post: ' . $e->getMessage());
            $this->failed('Something went wrong');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    public function handleGetPriceSuggestions() {
        $this->requirePermission('update_price');
        try {
            $suggestions = $this->service->getPriceSuggestions($_POST['ids'] ?? [], $_POST['company'] ?? null);
            echo json_encode(['status' => 'success', 'message' => $suggestions]);
        } catch (mysqli_sql_exception $e) {
            error_log('GoodsReceived getPriceSuggestions: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }
    }

    public function handleUpdatePrices() {
        $this->requirePermission('update_price');
        $updates = $_POST['prices'] ?? [];
        if (empty($updates)) {
            $this->failed('No prices to update');
        }
        try {
            $count = $this->service->updatePrices($updates, $_POST['company'] ?? null);
            $this->success('Updated ' . $count . ' weighing(s)', ['count' => $count]);
        } catch (mysqli_sql_exception $e) {
            error_log('GoodsReceived updatePrices: ' . $e->getMessage());
            $this->failed('Something went wrong');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    private function requirePermission($permission) {
        if (!hasModulePermission('Accounting', 'Goods Received', [$permission])) {
            $this->failed('No permission');
        }
    }
}
?>
