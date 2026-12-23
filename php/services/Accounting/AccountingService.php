<?php
require_once __DIR__ . '/../BaseService.php';
require_once __DIR__ . '/../SqlSetupService.php';
require_once __DIR__ . '/../ItemService.php';
require_once __DIR__ . '/../Api/ApiService.php';

/**
 * Shared base of the Accounting services that list weighings, export them to Excel,
 * post them to SQL Accounting and update their prices (Delivery Order, Goods Received; Stock Transfer has no prices).
 *
 * A subclass defines:
 * - MODULE         its Accounting module name (permissions)
 * - GROUP_BY       how the listing groups weighings
 * - ITEM_COLUMN    the Weight column holding its item code
 * - API_SERVICE    Api_Log service name, API_ENDPOINT the SQL Connector path
 * - API_NUMBER_KEY the document number key in the API results (e.g. do_number)
 * - EXPORT_FIELDS  the Excel export columns before the price columns
 * - buildScope()   its base conditions within the user's company/plant scope
 */
abstract class AccountingService extends BaseService {
    const API_FAIL_MESSAGE    = 'Failed to post';
    const EXPORT_PRICE_FIELDS = ['UNITPRICE', 'Amount'];

    private $itemUoms = [];

    /**
     * Base conditions of every query of the module: " AND ..." SQL with its types / values
     */
    abstract protected function buildScope($requestedCompany);

    /* ---------------------------------------------------------------------
     * Post to SQL
     * ------------------------------------------------------------------- */

    /**
     * Send the records to SQL, mark the weighings of every document that SQL accepted as synced
     * (even when others in the batch failed) and log the response.
     * $idsByNumber = weighing ids per result key (see groupIdsByNumber() and idsForResult()).
     */
    protected function submitToSql($login, $records, $idsByNumber) {
        $api      = new ApiService($this->db, $this->username);
        $response = $api->post(static::API_SERVICE, $login['url'] . static::API_ENDPOINT, $records, $login);
        $this->db = $api->getConnection();

        $result = $api->checkResults($response, static::API_NUMBER_KEY, static::API_FAIL_MESSAGE, count($records));

        $postedIds = [];
        foreach ((array) ($result['posted'] ?? []) as $item) {
            if (($item['status'] ?? '') === 'success') {
                $postedIds = array_merge($postedIds, $this->idsForResult($item, $idsByNumber));
            }
        }
        $postedIds = array_values(array_unique($postedIds));

        try {
            $this->markSynced($postedIds);
        } catch (Exception $e) {
            error_log(static::class . ' mark synced (ids ' . implode(',', $postedIds) . '): ' . $e->getMessage());
            $result['status']   = 'failed';
            $result['message'] .= '<br>Posted to SQL but not marked as synced. Do not post again, please contact support.';
        }

        $api->logResponse($response['logId'], $result, $response);
        return $result;
    }

    /**
     * SQL login of the rows' company - each company has its own SQL login
     * (Companies > SQL Configuration), so one post goes to one company
     */
    protected function getSqlLogin($rows) {
        $companyIds = array_unique(array_column($rows, 'company_id'));
        if (count($companyIds) > 1) {
            throw new Exception('Please select one company to post');
        }
        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin(reset($companyIds));
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log(static::class . ' SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }
        return $login;
    }

    /**
     * Weighing ids behind one SQL result: by default the ids of its document number
     */
    protected function idsForResult($item, $idsByNumber) {
        return $idsByNumber[trim((string) ($item[static::API_NUMBER_KEY] ?? ''))] ?? [];
    }

    /**
     * Weighing ids behind each document number (unique), to mark the posted ones as synced
     */
    protected function groupIdsByNumber($rows, $numberColumn, $idColumn) {
        $idsByNumber = [];
        foreach ($rows as $row) {
            $number   = trim((string) $row[$numberColumn]);
            $weightId = intval($row[$idColumn]);
            if (!in_array($weightId, $idsByNumber[$number] ?? [], true)) {
                $idsByNumber[$number][] = $weightId;
            }
        }
        return $idsByNumber;
    }

    private function markSynced($ids) {
        if (empty($ids)) {
            return;
        }

        $stmt = $this->db->prepare("UPDATE Weight SET synced = 'Y', modified_by = ?, modified_date = NOW() WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
        if (!$stmt) {
            throw new Exception($this->db->error);
        }
        $stmt->bind_param('s' . str_repeat('i', count($ids)), $this->username, ...$ids);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $stmt->close();
    }

    /* ---------------------------------------------------------------------
     * Update Price
     * ------------------------------------------------------------------- */

    /**
     * Save unit prices for selected weighings (Update Price). Recomputes sub_total/total_price
     * from unit price (per item UOM) x nett weight in that UOM; sst is left as-is. Restricted to the same company/plant
     * scope as the listing, excluding weighings already synced (posted to SQL Accounting) -
     * rows outside that scope are silently skipped.
     */
    public function updatePrices($updates, $requestedCompany) {
        $ids = array_map(function ($u) { return intval($u['id'] ?? 0); }, is_array($updates) ? $updates : []);
        $allowed = $this->fetchSelected($ids, $requestedCompany, true);
        $allowedById = [];
        foreach ($allowed as $row) {
            $allowedById[(int) $row['id']] = $row;
        }

        $this->db->begin_transaction();
        try {
            $stmt = $this->db->prepare("UPDATE Weight SET unit_price=?, sub_total=?, total_price=?, modified_by=?, modified_date=NOW() WHERE id=?");
            if (!$stmt) throw new Exception($this->db->error);

            $updated = 0;
            foreach ($updates as $u) {
                $id = intval($u['id'] ?? 0);
                if (!isset($allowedById[$id])) {
                    continue;
                }
                $unitPrice = $this->toPriceValue($u['unitPrice'] ?? null);
                if ($unitPrice === null) {
                    continue;
                }

                $qty          = (float) $allowedById[$id]['nett_weight1'] / 1000 * $this->itemUom($allowedById[$id])['perMt'];
                $unitPriceStr = SqlPayloadBuilder::priceValue($unitPrice);
                $subTotalStr  = number_format(round((float) $unitPriceStr * $qty, 2), 2, '.', '');

                $stmt->bind_param('ssssi', $unitPriceStr, $subTotalStr, $subTotalStr, $this->username, $id);
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $updated++;
            }
            $stmt->close();
            $this->db->commit();
            return $updated;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * SQL UOM of a weighing's item and how many of it make 1 MT: ['uom', 'perMt']
     */
    protected function itemUom($row) {
        $companyId = intval($row['company_id']);
        $itemCode  = trim((string) ($row[static::ITEM_COLUMN] ?? ''));
        $key = $companyId . '|' . $itemCode;
        if (!isset($this->itemUoms[$key])) {
            $itemService = new ItemService($this->db, $this->username);
            $this->itemUoms[$key] = $itemService->getSqlUom($itemCode, $companyId);
        }
        return $this->itemUoms[$key];
    }

    /**
     * Post error of an item with no conversion from the weighed KG to its UOM ($uom = its getSqlUom())
     */
    protected function uomProblem($itemCode, $uom) {
        if ($uom['unit'] === '') {
            return 'item ' . $itemCode . ' has no UOM';
        }
        return 'item ' . $itemCode . ' has no UOM conversion from KG to ' . $uom['unit'];
    }

    private function toPriceValue($value) {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || (float) $value < 0) {
            return null;
        }
        return (float) $value;
    }

    /* ---------------------------------------------------------------------
     * Query scope & filters
     * ------------------------------------------------------------------- */

    /**
     * $baseSql plus the user's company and plant restriction.
     * $plantCondition is the plant SQL with %s where the plant code placeholders go.
     */
    protected function buildCompanyPlantScope($requestedCompany, $baseSql, $companyColumn, $plantCondition) {
        $sql    = $baseSql;
        $types  = '';
        $values = [];

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Accounting', static::MODULE, ['view_all_companies'])) {
            $companyId = ($requestedCompany !== null && $requestedCompany !== '' && $requestedCompany !== '-') ? intval($requestedCompany) : null;
        } else {
            $companyId = intval($_SESSION['company_id'] ?? 0);
        }
        if ($companyId !== null) {
            $sql     .= " AND {$companyColumn} = ?";
            $types   .= 'i';
            $values[] = $companyId;
        }

        if (!hasModulePermission('Accounting', static::MODULE, ['view_all_plants'])) {
            $plants = $this->getAllowedPlantCodes();
            if (empty($plants)) {
                $sql .= " AND 1=0";
            } else {
                $sql   .= " AND " . sprintf($plantCondition, implode(',', array_fill(0, count($plants), '?')));
                $types .= str_repeat('s', count($plants));
                $values = array_merge($values, $plants);
            }
        }

        return ['sql' => $sql, 'types' => $types, 'values' => $values];
    }

    /**
     * Plants a user without view_all_plants may see:
     * the plant selected at login if any, otherwise every plant the user is tied to
     */
    private function getAllowedPlantCodes() {
        $selectedPlantId = intval($_SESSION['selected_plant_id'] ?? 0);
        if ($selectedPlantId > 0) {
            $rows = $this->fetchAll("SELECT plant_code FROM Plant WHERE id = ? AND status = '0'", 'i', [$selectedPlantId]);
            return array_column($rows, 'plant_code');
        }
        return array_values((array) ($_SESSION['plant'] ?? []));
    }

    /**
     * "AND $column IN (...)" for the selected ids (array or comma list), null when none is valid
     */
    protected function buildIdFilter($ids, $column) {
        $ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids))));
        if (empty($ids)) {
            return null;
        }
        return ['sql' => " AND {$column} IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", 'types' => str_repeat('i', count($ids)), 'values' => $ids];
    }

    /* ---------------------------------------------------------------------
     * Data access
     * ------------------------------------------------------------------- */

    /**
     * Fetch selected Weight rows by id, restricted to the user's company/plant scope
     */
    protected function fetchSelected($ids, $requestedCompany, $unsyncedOnly = false) {
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids)));
        if (empty($ids)) {
            return [];
        }

        $scope = $this->buildScope($requestedCompany);
        $sql = "SELECT * FROM Weight WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")" . $scope['sql'];
        if ($unsyncedOnly) {
            $sql .= " AND synced = 'N'";
        }

        return $this->fetchAll($sql . " ORDER BY id ASC", str_repeat('i', count($ids)) . $scope['types'], array_merge(array_values($ids), $scope['values']));
    }

    protected function countGroups($where, $types, $values) {
        $rows = $this->fetchAll("SELECT COUNT(*) AS c FROM (SELECT 1 FROM Weight WHERE 1=1" . $where . static::GROUP_BY . ") g", $types, $values);
        return intval($rows[0]['c'] ?? 0);
    }

    protected function fetchAll($sql, $types = '', $values = []) {
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            throw new mysqli_sql_exception('Prepare failed');
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$values);
        }
        if (!$stmt->execute()) {
            $stmt->close();
            throw new mysqli_sql_exception('Execute failed');
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /* ---------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------- */

    /**
     * Paging and whitelisted sort column of a DataTables server-side request
     */
    protected function getDataTablesParams($post, $sortColumns, $defaultSort) {
        $columnName = $post['columns'][$post['order'][0]['column'] ?? 0]['data'] ?? 'id';
        return [
            'draw'       => intval($post['draw'] ?? 0),
            'start'      => intval($post['start'] ?? 0),
            'length'     => intval($post['length'] ?? 10),
            'sortColumn' => $sortColumns[$columnName] ?? $defaultSort,
            'sortOrder'  => strtolower($post['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC',
        ];
    }

    protected function dataTablesResponse($draw, $totalRecords, $totalFiltered, $data) {
        return [
            'draw'                 => $draw,
            'iTotalRecords'        => $totalRecords,
            'iTotalDisplayRecords' => $totalFiltered,
            'aaData'               => $data,
        ];
    }

    /**
     * Tab-separated Excel file of the rows. $lineMapper turns a row into
     * [line (EXPORT_FIELDS values), qty, unit price, remarks].
     */
    protected function buildExcel($rows, $fileName, callable $lineMapper) {
        // SADMIN passes every permission check, so a module without prices (no price fields) is left out here
        $includePrice = !empty(static::EXPORT_PRICE_FIELDS) && hasModulePermission('Accounting', static::MODULE, ['include_price']);

        $fields = static::EXPORT_FIELDS;
        if ($includePrice) {
            $fields = array_merge($fields, static::EXPORT_PRICE_FIELDS);
        }
        $fields[] = 'Remarks';

        $excelData = implode("\t", $fields) . "\n";
        if (empty($rows)) {
            $excelData .= 'No records found...' . "\n";
        }

        foreach ($rows as $row) {
            list($lineData, $qty, $unitPrice, $remarks) = $lineMapper($row);
            if ($includePrice) {
                array_push($lineData, $unitPrice, round($qty * (float) $unitPrice, 2));
            }
            $lineData[] = $remarks;

            foreach ($lineData as $key => $value) {
                if ($key == 3) { // lorry_plate_no1 is at index 3
                    $lineData[$key] = '="' . $value . '"';
                } else {
                    $lineData[$key] = $this->filterExcelValue($value);
                }
            }
            $excelData .= implode("\t", $lineData) . "\n";
        }

        return [
            'fileName' => $fileName,
            'content'  => $excelData,
        ];
    }

    protected function toDbDateTime($value, $endOfDay = false) {
        if ($value === null || $value === '') {
            return null;
        }
        $dateTime = DateTime::createFromFormat('d-m-Y', $value);
        return $dateTime ? $dateTime->format($endOfDay ? 'Y-m-d 23:59:59' : 'Y-m-d 00:00:00') : null;
    }

    // Escape a value for the tab-separated Excel export
    private function filterExcelValue($str) {
        $str = preg_replace("/\t/", "\\t", (string) $str);
        $str = preg_replace("/\r?\n/", "\\n", $str);
        if (strstr($str, '"')) $str = '"' . str_replace('"', '""', $str) . '"';
        return $str;
    }
}
?>
