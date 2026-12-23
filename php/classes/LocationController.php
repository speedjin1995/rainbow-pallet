<?php
require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../services/LocationService.php';
require_once __DIR__ . '/../requires/permissions.php';
require_once __DIR__ . '/../requires/lookup.php';

class LocationController extends BaseController {

    private $locationService;

    public function __construct($db) {
        parent::__construct($db);
        $this->locationService = new LocationService($db, $this->username);
    }

    public function handleList() {
        $companyId = intval($this->getPost('company'));
        if ($companyId <= 0) {
            $this->failed('Invalid company');
        }
        $list = $this->locationService->getListByCompany($companyId);
        echo json_encode(['status' => 'success', 'data' => $list]);
        exit();
    }

    /**
     * Get all locations (for DataTables)
     */
    public function getAll() {
        $result = $this->locationService->getAll($_POST);
        echo json_encode($result);
        exit();
    }

    /**
     * Create new location
     */
    public function create() {
        try {
            $result = $this->locationService->create($_POST);
            $this->success('Added Successfully!!', ['id' => $result['id']]);
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    /**
     * Update existing location
     */
    public function update() {
        try {
            $this->locationService->update($_POST);
            $this->success('Updated Successfully!!');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    /**
     * Delete (soft delete) location
     */
    public function delete() {
        $id = $this->getRequiredPost('id');

        try {
            $this->locationService->delete($id);
            $this->success('Deleted');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    /**
     * Get single location by ID
     */
    public function get() {
        $id = $this->getRequiredPost('id');
        $withPort = isset($_POST['port']) && $_POST['port'] === 'Y';

        try {
            $row = $this->locationService->get($id, $withPort);
            if ($row) {
                $this->success($row);
            } else {
                $this->failed('Record not found');
            }
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }

    /**
     * Pull locations from SQL Account
     */
    public function pull() {
        if (!hasModulePermission('Master Data', 'Locations', ['pull_from_sql'])) {
            $this->failed('You do not have permission to pull from SQL');
        }

        // Never trust the frontend company for restricted users
        if (hasModulePermission('Master Data', 'Locations', ['view_all_companies'])) {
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
            $result = $this->locationService->pullFromSql($companyId);
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }

        if ($result['status'] === 'success') {
            $this->success($result['message']);
        } else {
            $this->failed($result['message']);
        }
    }

    /**
     * Post locations to SQL Account: the ticked ones (type MULTI) or every unposted location matching the filters (type ALL)
     */
    public function post() {
        if (!hasModulePermission('Master Data', 'Locations', ['post_to_sql'])) {
            $this->failed('You do not have permission to post to SQL');
        }

        $viewAll = hasModulePermission('Master Data', 'Locations', ['view_all_companies']);
        $sessionCompanyId = (int) ($_SESSION['company_id'] ?? 0);

        try {
            if ($this->getPost('type', '') === 'ALL') {
                // Never trust the frontend company for restricted users
                $companyId = $sessionCompanyId;
                if ($viewAll) {
                    $companyId = intval($this->getPost('companyId', 0));
                }
                $locations = $this->locationService->getUnpostedForSqlPost($companyId, (string) $this->getPost('locationCode', ''), (string) $this->getPost('locationName', ''));
            } else {
                $locations = $this->locationService->getForSqlPost($_POST['ids'] ?? []);
            }
        } catch (Exception $e) {
            error_log('Location post to SQL: ' . $e->getMessage());
            $this->failed('Something went wrong');
        }

        // Restricted users may only post their own company's locations
        $byCompany = [];
        foreach ($locations as $location) {
            if (!$viewAll && (int) $location['company'] !== $sessionCompanyId) {
                continue;
            }
            $byCompany[(int) $location['company']][] = $location;
        }
        if (count($byCompany) === 0) {
            $this->failed('No locations to post');
        }

        $posted = 0;
        $failed = 0;
        $firstError = '';
        foreach ($byCompany as $company => $list) {
            try {
                $results = $this->locationService->postManyToSql($list, $company);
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
            $this->success('Posted ' . $posted . ' locations to SQL');
        } elseif ($posted === 0 && $failed === 1) {
            $this->failed($firstError);
        } else {
            $this->failed('Posted ' . $posted . ', failed ' . $failed . ': ' . $firstError);
        }
    }

    /**
     * Save port setup
     */
    public function savePortSetup() {
        try {
            $this->locationService->savePortSetup($_POST);
            $this->success('Port setup saved successfully!');
        } catch (Exception $e) {
            $this->failed($e->getMessage());
        }
    }
}
?>
