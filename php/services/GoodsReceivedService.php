<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/ItemService.php';
require_once __DIR__ . '/SqlSetupService.php';

class GoodsReceivedService extends BaseService {
    const MODULE = 'Goods Received';
    const GROUP_BY = ' GROUP BY company_id, plant_code, raw_mat_code, supplier_code';

    // DataTables column => DB column (only whitelisted columns can be sorted)
    private $sortColumns = [
        'id'               => 'id',
        'company'          => 'company_id',
        'supplier_name'    => 'supplier_name',
        'plant_name'       => 'plant_name',
        'raw_mat_name'     => 'raw_mat_name',
        'transaction_date' => 'transaction_date',
    ];

    public function filter($post) {
        $draw       = intval($post['draw'] ?? 0);
        $start      = intval($post['start'] ?? 0);
        $length     = intval($post['length'] ?? 10);
        $columnName = $post['columns'][$post['order'][0]['column'] ?? 0]['data'] ?? 'id';
        $sortColumn = $this->sortColumns[$columnName] ?? 'id';
        $sortOrder  = strtolower($post['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $scope   = $this->buildScope($post['company'] ?? null);
        $filters = $this->buildFilters($post);
        $search  = trim($post['search']['value'] ?? '');
        if ($search !== '') {
            $filters['sql']     .= " AND (transaction_id LIKE ? OR lorry_plate_no1 LIKE ?)";
            $filters['types']   .= 'ss';
            $filters['values'][] = "%{$search}%";
            $filters['values'][] = "%{$search}%";
        }

        $totalRecords  = $this->countGroups($scope['sql'], $scope['types'], $scope['values']);
        $totalFiltered = $this->countGroups(
            $scope['sql'] . $filters['sql'],
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        );

        $rows = $this->fetchAll(
            "SELECT * FROM Weight WHERE 1=1" . $scope['sql'] . $filters['sql'] . self::GROUP_BY . " ORDER BY {$sortColumn} {$sortOrder} LIMIT ?, ?",
            $scope['types'] . $filters['types'] . 'ii',
            array_merge($scope['values'], $filters['values'], [$start, $length])
        );

        $data = [];
        foreach ($rows as $row) {
            // Total received weight for the same group within the date range
            $totalFinalWeight = 0;
            $missingPrice = false;
            foreach ($this->fetchGroupWeights($row, $post['fromDate'] ?? '', $post['toDate'] ?? '') as $groupRow) {
                $totalFinalWeight += floatval($groupRow['final_weight']);
                if ((float) ($groupRow['unit_price'] ?? 0) <= 0) {
                    $missingPrice = true;
                }
            }

            $company = searchCompanyById($row['company_id'], $this->db);
            $data[] = [
                'id'                 => $row['id'],
                'company'            => $company ? $company['name'] : '',
                'transaction_id'     => $row['transaction_id'],
                'transaction_status' => $row['transaction_status'],
                'weight_type'        => $row['weight_type'],
                'transaction_date'   => $row['transaction_date'],
                'customer_code'      => $row['customer_code'],
                'customer_name'      => $row['customer_name'],
                'supplier_name'      => $row['supplier_name'],
                'customer'           => $row['supplier_name'],
                'product_code'       => $row['raw_mat_code'],
                'product_name'       => $row['raw_mat_name'],
                'raw_mat_name'       => $row['raw_mat_name'],
                'lorry_plate_no1'    => $row['lorry_plate_no1'],
                'purchase_order'     => $row['purchase_order'],
                'plant_code'         => $row['plant_code'],
                'plant_name'         => $row['plant_name'],
                'delivery_no'        => $row['delivery_no'],
                'order_weight'       => $row['order_weight'],
                'supplier_weight'    => $row['supplier_weight'],
                'tare_weight1_date'  => $row['tare_weight1_date'],
                'created_date'       => $row['created_date'],
                'created_by'         => $row['created_by'],
                'modified_date'      => $row['modified_date'],
                'modified_by'        => $row['modified_by'],
                'total_final_weight' => $totalFinalWeight,
                'issues'             => $this->getIssues($row, $missingPrice),
            ];
        }

        return [
            'draw'                 => $draw,
            'iTotalRecords'        => $totalRecords,
            'iTotalDisplayRecords' => $totalFiltered,
            'aaData'               => $data,
        ];
    }

    /**
     * Build the tab-separated Excel export
     * isMulti = 'Y' exports the selected groups, otherwise every group matching the filters
     * Each group is expanded to all of its weighings within the date range
     */
    public function export($get) {
        $includePrice = hasModulePermission('Accounting', self::MODULE, ['include_price']);

        $fields = ['DocNo', 'DOCREF2', 'DOCDATE', 'DESCRIPTION2', 'CODE', 'COMPANYNAME', 'ITEMCODE', 'DESCRIPTION', 'REMARK2', 'SHIPPER', 'DOCREF1', 'DOCNOEX', 'REMARK1', 'NETT', 'QTY', 'VAR', 'UOM', 'PROJECT', 'LOCATION'];
        if ($includePrice) {
            array_push($fields, 'UNITPRICE', 'Amount');
        }
        $fields[] = 'Remarks';

        if (($get['isMulti'] ?? 'N') === 'Y') {
            $groups = $this->fetchSelected($get['id'] ?? '', $get['company'] ?? null);
        } else {
            $scope   = $this->buildScope($get['company'] ?? null);
            $filters = $this->buildFilters($get);
            $groups = $this->fetchAll(
                "SELECT * FROM Weight WHERE 1=1" . $scope['sql'] . $filters['sql'] . self::GROUP_BY . " ORDER BY id ASC",
                $scope['types'] . $filters['types'],
                array_merge($scope['values'], $filters['values'])
            );
        }

        $rows = [];
        foreach ($groups as $group) {
            $rows = array_merge($rows, $this->fetchGroupWeights($group, $get['fromDate'] ?? '', $get['toDate'] ?? ''));
        }

        $excelData = implode("\t", $fields) . "\n";
        if (empty($rows)) {
            $excelData .= 'No records found...' . "\n";
        }

        foreach ($rows as $row) {
            $qty       = (float) $row['nett_weight1'] / 1000;
            $unitPrice = $row['unit_price'] ?? 0;
            $var       = (float) $row['weight_different'] / 1000;
            $plantCode = $row['plant_code'];

            $lineData = ['', $row['destination'], $this->formatDate($row['transaction_date']), $row['lorry_plate_no1'], $row['supplier_code'], $row['supplier_name'], $row['raw_mat_code'], $row['raw_mat_name'], $row['transaction_id'], $row['transporter_code'], '', $row['purchase_order'], $row['delivery_no'], $qty, $qty, $var, 'MT', $plantCode, $plantCode];
            if ($includePrice) {
                array_push($lineData, $unitPrice, $qty * (float) $unitPrice);
            }
            $lineData[] = $row['remarks'];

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
            'fileName' => 'GR-data_' . date('Y-m-d') . '.xls',
            'content'  => $excelData,
        ];
    }

    /**
     * Post goods received to the SQL accounting API
     * MULTI = selected groups (all weighings in each group within the date range)
     * other = all unsynced weighings matching the filters
     */
    public function post($post) {
        $type = $post['type'] ?? '';
        if ($type === 'MULTI') {
            $rows = [];
            foreach ($this->fetchSelected($post['userID'] ?? '', $post['company'] ?? null, true) as $group) {
                $rows = array_merge($rows, $this->fetchGroupWeights($group, $post['fromDate'] ?? '', $post['toDate'] ?? ''));
            }
        } else if ($type === 'MULTIGR') {
            // Weighings picked in a GR group's Post modal
            $rows = $this->fetchSelected($post['userID'] ?? '', $post['company'] ?? null, true);
        } else {
            $scope   = $this->buildScope($post['company'] ?? null);
            $filters = $this->buildFilters($post);
            $rows = $this->fetchAll(
                "SELECT * FROM Weight WHERE synced = 'N'" . $scope['sql'] . $filters['sql'],
                $scope['types'] . $filters['types'],
                array_merge($scope['values'], $filters['values'])
            );
        }

        if (empty($rows)) {
            throw new Exception('No record founds');
        }

        // Each company has its own SQL login (Companies > SQL Configuration), so one post goes to one company
        $companyIds = array_unique(array_column($rows, 'company_id'));
        if (count($companyIds) > 1) {
            throw new Exception('Please select one company to post');
        }
        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin(reset($companyIds));
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log('GoodsReceived SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        // SQL Account makes a GR by converting a PO, so every weighing needs one
        $missingPo = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['purchase_order'] ?? '')) === '') {
                $missingPo[] = $row['transaction_id'];
            }
        }
        if (!empty($missingPo)) {
            throw new Exception('Please fill in the P/O No first: ' . htmlspecialchars(implode(', ', $missingPo)));
        }

        // The API takes one entry per PO: [{"PO_NUMBER": "...", "items": [...]}]
        $poGroups = [];
        foreach ($rows as $row) {
            $qty = (float) $row['nett_weight1'] / 1000;
            $unitPrice = $row['unit_price'] ?? 0;
            $plantCode = $row['plant_code'];
            $poNumber = trim($row['purchase_order']);

            if (!isset($poGroups[$poNumber])) {
                $poGroups[$poNumber] = ['PO_NUMBER' => $poNumber, 'items' => []];
            }
            $poGroups[$poNumber]['items'][] = [
                'DOCREF2'      => $row['transaction_id'],
                'DOCDATE'      => $this->formatDate($row['transaction_date']),
                'DESCRIPTION2' => $row['lorry_plate_no1'],
                'CODE'         => $row['supplier_code'] ?? '',
                'COMPANYNAME'  => $row['supplier_name'],
                'ITEMCODE'     => $row['raw_mat_code'],
                'DESCRIPTION'  => $row['raw_mat_name'],
                'REMARK2'      => $row['destination'] ?? '-',
                'SHIPPER'      => $row['transporter_code'] ?? '',
                'DOCREF1'      => '',
                'DOCNOEX'      => $poNumber,
                'REMARK1'      => $row['delivery_no'],
                'QTY'          => round($qty, 2),
                'UOM'          => 'MT',
                'PROJECT'      => $plantCode,
                'LOCATION'     => $plantCode,
                'UNITPRICE'    => round($unitPrice, 2),
                'AMOUNT'       => round($qty * (float) $unitPrice, 2),
            ];
        }

        // Weighing ids per PO, to mark synced once SQL accepts that PO
        $idsByPo = [];
        foreach ($rows as $row) {
            $idsByPo[trim($row['purchase_order'])][] = intval($row['id']);
        }

        return $this->sendToApi($login['url'] . '/goods_receive', array_values($poGroups), $login, $idsByPo);
    }

    /**
     * Suggested unit prices for the Update Price toggle on the expandable weighing table.
     * A weighing that already has a price keeps it; otherwise it's the supplier's price entry
     * effective on the transaction date, else the item's default Purchase Price, else 0.
     * Restricted to the same company/plant scope as the GR listing; a weighing already synced
     * (posted to SQL Accounting) is left out - its price is locked.
     */
    public function getPriceSuggestions($ids, $requestedCompany) {
        $weights = $this->fetchSelected($ids, $requestedCompany, true);
        $itemService = new ItemService($this->db, $this->username);

        $result = [];
        foreach ($weights as $row) {
            if (!empty($row['unit_price']) && (float) $row['unit_price'] > 0) {
                $result[$row['id']] = ['unitPrice' => $row['unit_price'], 'source' => 'existing'];
                continue;
            }
            $date = date('Y-m-d', strtotime($row['transaction_date']));
            $result[$row['id']] = $itemService->getSuggestedPrice($row['company_id'], $row['raw_mat_code'], $row['supplier_code'], $date, 'GR');
        }
        return $result;
    }

    /**
     * Save unit prices for selected weighings (Update Price). Recomputes sub_total/total_price
     * from unit price x nett weight; sst is left as-is. Restricted to the same company/plant
     * scope as the GR listing, excluding weighings already synced (posted to SQL Accounting) -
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

                $nettWeightMt = (float) $allowedById[$id]['nett_weight1'] / 1000;
                $unitPriceStr = number_format($unitPrice, 2, '.', '');
                $subTotalStr  = number_format(round($unitPrice * $nettWeightMt, 2), 2, '.', '');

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

    private function toPriceValue($value) {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || (float) $value < 0) {
            return null;
        }
        return (float) $value;
    }

    /**
     * Base conditions for every GR query: completed purchase weighings within the user's company/plant scope
     */
    private function buildScope($requestedCompany) {
        $sql    = " AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND transaction_status = 'Purchase'";
        $types  = '';
        $values = [];

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Accounting', self::MODULE, ['view_all_companies'])) {
            $companyId = ($requestedCompany !== null && $requestedCompany !== '' && $requestedCompany !== '-') ? intval($requestedCompany) : null;
        } else {
            $companyId = intval($_SESSION['company_id'] ?? 0);
        }
        if ($companyId !== null) {
            $sql     .= " AND company_id = ?";
            $types   .= 'i';
            $values[] = $companyId;
        }

        if (!hasModulePermission('Accounting', self::MODULE, ['view_all_plants'])) {
            $plants = $this->getAllowedPlantCodes();
            if (empty($plants)) {
                $sql .= " AND 1=0";
            } else {
                $sql   .= " AND plant_code IN (" . implode(',', array_fill(0, count($plants), '?')) . ")";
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
     * Optional search filters from the page
     */
    private function buildFilters($input) {
        $sql    = '';
        $types  = '';
        $values = [];

        $fromDate = $this->toDbDateTime($input['fromDate'] ?? '');
        if ($fromDate !== null) {
            $sql .= " AND transaction_date >= ?"; $types .= 's'; $values[] = $fromDate;
        }
        $toDate = $this->toDbDateTime($input['toDate'] ?? '', true);
        if ($toDate !== null) {
            $sql .= " AND transaction_date <= ?"; $types .= 's'; $values[] = $toDate;
        }

        $map = [
            'supplier'      => 'supplier_code',
            'rawMaterial'   => 'raw_mat_code',
            'plant'         => 'plant_code',
            'purchaseOrder' => 'purchase_order',
            'transactionId' => 'transaction_id',
        ];
        foreach ($map as $key => $column) {
            $value = isset($input[$key]) ? trim($input[$key]) : '';
            if ($value !== '' && $value !== '-') {
                $sql .= " AND {$column} = ?"; $types .= 's'; $values[] = $value;
            }
        }

        $paymentTerm = isset($input['paymentTerm']) ? trim($input['paymentTerm']) : '';
        if ($paymentTerm !== '' && $paymentTerm !== '-') {
            $sql .= " AND supplier_code IN (SELECT supplier_code FROM Supplier WHERE payment_term = ?)"; $types .= 's'; $values[] = $paymentTerm;
        }

        $paymentTermPeriod = isset($input['paymentTermPeriod']) ? trim($input['paymentTermPeriod']) : '';
        if ($paymentTermPeriod !== '' && $paymentTermPeriod !== '-') {
            $sql .= " AND supplier_code IN (SELECT supplier_code FROM Supplier WHERE payment_term_period = ?)"; $types .= 's'; $values[] = $paymentTermPeriod;
        }

        return ['sql' => $sql, 'types' => $types, 'values' => $values];
    }

    /**
     * Fetch selected Weight rows by id, restricted to the user's company/plant scope
     */
    private function fetchSelected($ids, $requestedCompany, $unsyncedOnly = false) {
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

    /**
     * All weighings in the same company/plant/raw material/supplier group within the date range
     */
    private function fetchGroupWeights($group, $fromDate, $toDate) {
        $sql    = "SELECT * FROM Weight WHERE transaction_status = 'Purchase' AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND company_id = ? AND plant_code = ? AND raw_mat_code = ? AND supplier_code = ?";
        $types  = 'ssss';
        $values = [$group['company_id'], $group['plant_code'], $group['raw_mat_code'], $group['supplier_code']];

        $from = $this->toDbDateTime($fromDate);
        if ($from !== null) {
            $sql .= " AND transaction_date >= ?"; $types .= 's'; $values[] = $from;
        }
        $to = $this->toDbDateTime($toDate, true);
        if ($to !== null) {
            $sql .= " AND transaction_date <= ?"; $types .= 's'; $values[] = $to;
        }

        return $this->fetchAll($sql, $types, $values);
    }

    /**
     * Problems that would stop a group from posting cleanly to SQL Accounting:
     * supplier code not an active, non-manual master record of the company, raw material
     * (item) code not an active, non-manual master record, or a weighing without a unit price
     */
    private function getIssues($group, $missingPrice) {
        $issues = [];

        if (empty($this->fetchAll("SELECT 1 FROM Supplier WHERE supplier_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$group['supplier_code'], $group['company_id']]))) {
            $issues[] = 'supplier';
        }
        if (empty($this->fetchAll("SELECT 1 FROM Product WHERE product_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$group['raw_mat_code'], $group['company_id']]))) {
            $issues[] = 'item';
        }
        if ($missingPrice) {
            $issues[] = 'price';
        }

        return $issues;
    }

    private function countGroups($where, $types, $values) {
        $rows = $this->fetchAll("SELECT COUNT(*) AS c FROM (SELECT 1 FROM Weight WHERE 1=1" . $where . self::GROUP_BY . ") g", $types, $values);
        return intval($rows[0]['c'] ?? 0);
    }

    private function fetchAll($sql, $types = '', $values = []) {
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

    /**
     * Log the request to Api_Log, post it to the SQL API and log the response
     */
    private function sendToApi($url, $records, $login, $idsByPo) {
        $services    = 'PostGoodReceived';
        $jsonPayload = json_encode($records, JSON_UNESCAPED_UNICODE);

        // Insert request into Api_Log
        $stmtL = $this->db->prepare("INSERT INTO Api_Log (services, method, url, request, request_datetime) VALUES (?, 'POST', ?, ?, NOW())");
        $stmtL->bind_param('sss', $services, $url, $jsonPayload);
        $stmtL->execute();
        $logId = $stmtL->insert_id;
        $stmtL->close();

        // POST to Python
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        // SQL login goes in headers, so it never lands in Api_Log with the request body
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-SQL-Username: ' . $login['username'],
            'X-SQL-Password: ' . $login['password'],
            'X-SQL-Database: ' . $login['database'],
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        // Decode API response (JSON string to array)
        $apiResponse = json_decode($response, true);

        if ($httpCode === 200 && isset($apiResponse['status']) && $apiResponse['status'] === 'success') {
            // The API answers success for the batch even when SQL rejects a PO - check each one
            $errors = [];
            foreach ((array) ($apiResponse['results'] ?? []) as $item) {
                if (($item['status'] ?? '') !== 'success') {
                    $errors[] = htmlspecialchars(($item['po_number'] ?? '-') . ': ' . $this->getSqlErrorText($item['reason'] ?? ''));
                }
            }
            // The API silently skips entries it cannot read, so fewer results than POs sent is a failure
            if (count((array) ($apiResponse['results'] ?? [])) < count($records)) {
                $errors[] = 'Some P/O were not posted';
            }

            if (empty($errors)) {
                $result = [
                    'status'  => 'success',
                    'message' => 'Post Successfully',
                    'posted'  => $apiResponse['results'],
                ];
            } else {
                $result = [
                    'status'  => 'failed',
                    'message' => count($errors) . ' record(s) failed to post:<br>' . implode('<br>', $errors),
                    'posted'  => $apiResponse['results'],
                ];
            }
            $responseToLog = json_encode($result);
        } else {
            $result = [
                'status'  => 'failed',
                'message' => $apiResponse['message'] ?? 'Failed to post',
            ];
            // Keep the raw API details in the log only
            $responseToLog = json_encode(array_merge($result, [
                'http_code' => $httpCode,
                'error'     => $err,
                'response'  => $response,
            ]));
        }

        // The API call can outlive the DB connection - reconnect before logging the response
        $this->ensureConnection();

        // Mark the weighings of every PO that SQL accepted, even when others in the batch failed
        $postedIds = [];
        foreach ((array) ($result['posted'] ?? []) as $item) {
            if (($item['status'] ?? '') === 'success') {
                $postedIds = array_merge($postedIds, $idsByPo[trim((string) ($item['po_number'] ?? ''))] ?? []);
            }
        }

        try {
            $this->markSynced($postedIds);
        } catch (Exception $e) {
            error_log('GoodsReceived mark synced (ids ' . implode(',', $postedIds) . '): ' . $e->getMessage());
            $result['status']   = 'failed';
            $result['message'] .= '<br>Posted to SQL but not marked as synced. Do not post again, please contact support.';
            $responseToLog = json_encode($result);
        }

        // Update the same Api_Log record with the response
        $stmtU = $this->db->prepare("UPDATE Api_Log SET response = ?, status_code = ?, error_message = ?, response_datetime = NOW() WHERE id = ?");
        $stmtU->bind_param('sisi', $responseToLog, $httpCode, $err, $logId);
        $stmtU->execute();
        $stmtU->close();

        return $result;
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

    /**
     * Readable text of a SQL Account COM error, e.g.
     * "(-2147352567, 'Exception occurred.', (0, None, 'Please select shipper.', None, 0, -2147418113), None)" -> "Please select shipper."
     */
    private function getSqlErrorText($reason) {
        $reason = (string) $reason;
        if (preg_match("/\(0, [^,]*, '((?:[^'\\\\]|\\\\.)*)'/", $reason, $match)) {
            return $match[1];
        }
        if ($reason === '') {
            return 'Failed to post';
        }
        return $reason;
    }

    private function ensureConnection() {
        try {
            $alive = $this->db && $this->db->ping();
        } catch (Throwable $e) {
            $alive = false;
        }

        if (!$alive) {
            try { $this->db->close(); } catch (Throwable $e) {}
            require __DIR__ . '/../db_connect.php';
            $this->db = $db;
        }
    }

    private function toDbDateTime($value, $endOfDay = false) {
        if ($value === null || $value === '') {
            return null;
        }
        $dateTime = DateTime::createFromFormat('d-m-Y', $value);
        return $dateTime ? $dateTime->format($endOfDay ? 'Y-m-d 23:59:59' : 'Y-m-d 00:00:00') : null;
    }

    private function formatDate($value) {
        $dateTime = DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $dateTime ? $dateTime->format('Y-m-d') : '';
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
