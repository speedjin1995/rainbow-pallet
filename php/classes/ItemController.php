<?php
require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../services/ItemService.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Item Controller
 * Handles all CRUD operations for Items (Products)
 */
class ItemController extends BaseController {
    
    private $itemService;
    
    public function __construct($db, $username) {
        parent::__construct($db, $username);
        $this->itemService = new ItemService($db, $username);
    }
    
    public function handleList() {
        $companyId = intval($this->getPost('company'));
        if ($companyId <= 0) {
            $this->failed('Invalid company');
        }
        $list = $this->itemService->getListByCompany($companyId);
        echo json_encode(['status' => 'success', 'data' => $list]);
        exit();
    }

    /**
     * Get all items (for DataTables)
     */
    public function getAll() {
        $result = $this->itemService->getAll($_POST);
        echo json_encode($result);
        exit();
    }
    
    /**
     * Create new item
     */
    public function create() {
        try {
            $result = $this->itemService->create($_POST);
            $this->success('Added Successfully!!', ['id' => $result['id']]);
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }
    
    /**
     * Update existing item
     */
    public function update() {
        try {
            $result = $this->itemService->update($_POST);
            $this->success('Updated Successfully!!');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }
    
    /**
     * Delete (soft delete) item
     */
    public function delete() {
        $id = $this->getPost('id');
        $type = $this->getPost('type');
        
        try {
            $this->itemService->delete($id, $type);
            $this->success('Deleted Successfully!!');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }
    
    /**
     * Reactivate item
     */
    public function reactivate() {
        $id = $this->getRequiredPost('id');
        
        try {
            $this->itemService->reactivate($id);
            $this->success('Reactivated Successfully!!');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }
    
    /**
     * Get single item by ID
     */
    public function get() {
        $id = $this->getRequiredPost('id');
        
        try {
            $row = $this->itemService->get($id);
            if ($row) {
                $this->success('Record found', ['data' => $row]);
            } else {
                $this->failed('Record not found');
            }
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }
    
    /**
     * Get item prices (product pricing + customer/supplier price entries)
     */
    public function getPrices() {
        if (!hasModulePermission('Master Data', 'Items', ['manage_price'])) {
            $this->failed('Unauthorized');
        }

        $id = intval($this->getRequiredPost('id'));

        try {
            $data = $this->itemService->getPrices($id);
            if ($data) {
                $this->success('Record found', ['data' => $data]);
            } else {
                $this->failed('Record not found');
            }
        } catch (Exception $e) {
            error_log('Item get prices: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }
    }

    /**
     * Save item prices
     */
    public function savePrices() {
        if (!hasModulePermission('Master Data', 'Items', ['manage_price'])) {
            $this->failed('Unauthorized');
        }

        $id = intval($this->getRequiredPost('id'));
        $data = json_decode($this->getRequiredPost('data'), true);
        if (!is_array($data)) {
            $this->failed('Invalid data');
        }

        try {
            $this->itemService->savePrices($id, $data);
            $this->success('Updated Successfully!!');
        } catch (InvalidArgumentException $e) {
            $this->failed($e->getMessage());
        } catch (Exception $e) {
            error_log('Item save prices: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }
    }

    /**
     * Download the Excel upload template, with Category/UOM as dropdown lists
     * pulled from the user's own Product_Categories/Units (unless view_all_companies)
     */
    public function downloadTemplate() {
        require_once __DIR__ . '/../../vendor/autoload.php';

        $filename = 'Item_Template.xlsx';
        $headers = ['Item Code', 'Item Name', 'Description', 'Category', 'UOM'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Items');

        $column = 1;
        foreach ($headers as $header) {
            $sheet->setCellValue([$column, 1], $header);
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
            $column++;
        }
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);

        // Determine company scope for the dropdown lists
        if (hasModulePermission('Master Data', 'Items', ['view_all_companies'])) {
            $companyId = isset($_GET['company']) && $_GET['company'] !== '' ? intval($_GET['company']) : null;
        } else {
            // Never trust frontend value for restricted users
            $companyId = $_SESSION['company_id'] ?? null;
        }

        $lists = $this->itemService->getDropdownLists($companyId);

        $listSheet = $spreadsheet->createSheet();
        $listSheet->setTitle('Dropdown Lists');
        $listSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        foreach ($lists['categories'] as $index => $value) {
            $listSheet->setCellValue('A'.($index + 1), $value);
        }
        foreach ($lists['units'] as $index => $value) {
            $listSheet->setCellValue('B'.($index + 1), $value);
        }

        if (!empty($lists['categories'])) {
            $this->addDropdownList($sheet, 'D2:D500', "'Dropdown Lists'!\$A\$1:\$A\$".count($lists['categories']));
        }
        if (!empty($lists['units'])) {
            $this->addDropdownList($sheet, 'E2:E500', "'Dropdown Lists'!\$B\$1:\$B\$".count($lists['units']));
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    private function addDropdownList($sheet, $range, $formula) {
        foreach ($sheet->rangeToArray($range, null, true, true, true) as $rowNumber => $row) {
            foreach ($row as $column => $value) {
                $validation = $sheet->getCell($column.$rowNumber)->getDataValidation();
                $validation->setType(DataValidation::TYPE_LIST);
                $validation->setErrorStyle(DataValidation::STYLE_STOP);
                $validation->setAllowBlank(true);
                $validation->setShowInputMessage(true);
                $validation->setShowErrorMessage(true);
                $validation->setShowDropDown(true);
                $validation->setFormula1($formula);
            }
        }
    }

    /**
     * Upload items from Excel
     */
    public function upload() {
        $data = json_decode(file_get_contents('php://input'), true);

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Master Data', 'Items', ['view_all_companies'])) {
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

        try {
            $result = $this->itemService->upload($data, $companyId);
            
            if (count($result['errors']) > 0) {
                echo json_encode(['status' => 'error', 'message' => $result['errors']]);
                exit();
            } else {
                $this->success("{$result['successCount']} records imported successfully");
            }
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    public function handlePost() {
        if (!hasModulePermission('Master Data', 'Items', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $id = intval($this->getPost('id', 0));
        $item = $id > 0 ? $this->itemService->get($id) : null;
        if (empty($item)) {
            $this->failed('Record not found');
        }

        // Restricted users may only post their own company's items
        if (!hasModulePermission('Master Data', 'Items', ['view_all_companies']) && (int) $item['company'] !== (int) ($_SESSION['company_id'] ?? 0)) {
            $this->failed('Record not found');
        }

        try {
            $result = $this->itemService->postToSql($id);
        } catch (Exception $e) {
            error_log('Item post to SQL: ' . $e->getMessage());
            $this->failed('Failed to post item to SQL');
        }

        if ($result['status'] === 'success') {
            $this->success($result['message']);
        } else {
            $this->failed($result['message']);
        }
    }

    // Queue many items for posting: every ticked one (type MULTI, even if already in SQL - it updates SQL) or every unposted item matching the filters (type ALL)
    public function handlePostBulk() {
        if (!hasModulePermission('Master Data', 'Items', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $onlyCompany = 0;
        if (!hasModulePermission('Master Data', 'Items', ['view_all_companies'])) {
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
                    $item = $this->itemService->get(intval($tickedId));
                    if (empty($item) || $item['status'] != '0') {
                        continue;
                    }
                    if ($onlyCompany > 0 && (int) $item['company'] !== $onlyCompany) {
                        continue;
                    }
                    $ids[] = (int) $item['id'];
                }
            } else {
                $ids = $this->itemService->getUnpostedIds(
                    intval($this->getPost('companyId', 0)),
                    (string) $this->getPost('itemCode', ''),
                    (string) $this->getPost('itemName', ''),
                    $onlyCompany
                );
            }
        } catch (Exception $e) {
            error_log('Item bulk post to SQL: ' . $e->getMessage());
            $this->failed('Failed to post items to SQL');
        }

        if (count($ids) === 0) {
            $this->failed('No items to post');
        }

        // Posting takes one SQL login per batch - the cron worker (php/cron/sqlPostQueue.php) does it
        try {
            $queue = $this->itemService->enqueueSqlPost($ids, $this->username);
        } catch (Exception $e) {
            error_log('Item bulk post to SQL: ' . $e->getMessage());
            $this->failed('Failed to queue items for SQL');
        }

        if ($queue['queued'] === 0) {
            $this->failed('These items are already queued for SQL');
        }

        $message = $queue['queued'] . ' items queued for SQL. They will be posted within a few minutes.';
        if ($queue['skipped'] > 0) {
            $message .= ' (' . $queue['skipped'] . ' already queued)';
        }
        $this->success($message);
    }

    public function pull() {
        if (!hasModulePermission('Master Data', 'Items', ['pull_from_sql'])) {
            $this->failed('You do not have permission to pull from SQL');
        }

        // Same company rule as upload - never trust the frontend value for restricted users
        if (hasModulePermission('Master Data', 'Items', ['view_all_companies'])) {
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
            $result = $this->itemService->pullFromSql($companyId);
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }

        if ($result['status'] === 'success') {
            $this->success($result['message']);
        } else {
            $this->failed($result['message']);
        }
    }
}
?>
