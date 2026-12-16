<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/ItemService.php';
require_once __DIR__ . '/SqlSetupService.php';

class DeliveryOrderService extends BaseService {
    const MODULE = 'Delivery Order';
    const GROUP_BY = ' GROUP BY company_id, plant_code, product_code, customer_code';

    // DataTables column => DB column (only whitelisted columns can be sorted)
    private $sortColumns = [
        'id'               => 'id',
        'company'          => 'company_id',
        'customer_name'    => 'customer_name',
        'product_name'     => 'product_name',
        'plant_name'       => 'plant_name',
        'transaction_date' => 'transaction_date',
        'order_weight'     => 'order_weight',
    ];

    // DO (Sawn Timber) tab: DataTables column => DB column
    private $sawnTimberSortColumns = [
        'id'                => 'h.id',
        'record_date'       => 'h.record_date',
        'company'           => 'h.company_id',
        'plant'             => 'h.plant_id',
        'transaction_id'    => 'w.transaction_id',
        'delivery_no'       => 'w.delivery_no',
        'customer_supplier' => 'customer_supplier',
        'total_pieces'      => 'total_pieces',
        'total_tons'        => 'total_tons',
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
                'customer'           => $row['customer_name'],
                'product_code'       => $row['product_code'],
                'product_name'       => $row['product_name'],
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
                'issues'             => $this->getIssues($row, $post['fromDate'] ?? '', $post['toDate'] ?? ''),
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
     * DO (Sawn Timber) tab listing - sawn timber records with their weighing,
     * restricted to the user's Delivery Order company/plant scope
     */
    public function filterSawnTimber($post) {
        $draw       = intval($post['draw'] ?? 0);
        $start      = intval($post['start'] ?? 0);
        $length     = intval($post['length'] ?? 10);
        $columnName = $post['columns'][$post['order'][0]['column'] ?? 0]['data'] ?? 'id';
        $sortColumn = $this->sawnTimberSortColumns[$columnName] ?? 'h.id';
        $sortOrder  = strtolower($post['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $scope   = $this->buildSawnTimberScope($post['company'] ?? null);
        $filters = $this->buildSawnTimberFilters($post);
        $from    = " FROM Sawn_Timber_Header h LEFT JOIN Weight w ON h.weight_id = w.id WHERE 1=1";

        $totalRecords = $this->fetchAll("SELECT COUNT(*) AS c" . $from . $scope['sql'], $scope['types'], $scope['values'])[0]['c'] ?? 0;
        $totalFiltered = $this->fetchAll(
            "SELECT COUNT(*) AS c" . $from . $scope['sql'] . $filters['sql'],
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        )[0]['c'] ?? 0;

        $rows = $this->fetchAll(
            "SELECT h.id, h.company_id, h.plant_id, h.weight_id, h.record_date, w.transaction_id, w.delivery_no, w.transaction_status,
                COALESCE(w.customer_name, w.supplier_name, '') AS customer_supplier,
                COALESCE((SELECT SUM(d.pieces) FROM Sawn_Timber_Detail d WHERE d.header_id = h.id), 0) AS total_pieces,
                COALESCE((SELECT SUM(d.tons) FROM Sawn_Timber_Detail d WHERE d.header_id = h.id), 0) AS total_tons"
            . $from . $scope['sql'] . $filters['sql'] . " ORDER BY {$sortColumn} {$sortOrder} LIMIT ?, ?",
            $scope['types'] . $filters['types'] . 'ii',
            array_merge($scope['values'], $filters['values'], [$start, $length])
        );

        $data = [];
        foreach ($rows as $row) {
            $company = searchCompanyById($row['company_id'], $this->db);
            $data[] = [
                'id'                => $row['id'],
                'record_date'       => $row['record_date'] ? date('d-m-Y', strtotime($row['record_date'])) : '',
                'transaction_id'    => $row['transaction_id'],
                'delivery_no'       => $row['delivery_no'],
                'company'           => $company ? $company['name'] : '',
                'plant'             => searchPlantNameById($row['plant_id'], $this->db),
                'customer_supplier' => $row['customer_supplier'],
                'total_pieces'      => $row['total_pieces'],
                'total_tons'        => number_format((float) $row['total_tons'], 4, '.', ''),
                'weight_id'         => $row['weight_id'],
                'transaction_status' => $row['transaction_status'],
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
     * A sawn timber record's header info and detail lines for the DO (Sawn Timber) expandable row
     */
    public function getSawnTimberDetails($id, $requestedCompany) {
        $scope = $this->buildSawnTimberScope($requestedCompany);
        $headers = $this->fetchAll(
            "SELECT h.record_date, h.remarks, w.transaction_id, w.delivery_no, w.lorry_plate_no1, w.destination
                FROM Sawn_Timber_Header h LEFT JOIN Weight w ON h.weight_id = w.id WHERE h.id = ?" . $scope['sql'],
            'i' . $scope['types'],
            array_merge([intval($id)], $scope['values'])
        );
        if (empty($headers)) {
            throw new Exception('Record not found');
        }

        $header = $headers[0];
        $header['details'] = $this->fetchAll("SELECT * FROM Sawn_Timber_Detail WHERE header_id = ? ORDER BY id ASC", 'i', [intval($id)]);
        return $header;
    }

    /**
     * Build the tab-separated Excel export
     * isMulti = 'Y' exports every weighing in the selected groups, otherwise every weighing matching the filters
     */
    public function export($get) {
        $includePrice = hasModulePermission('Accounting', self::MODULE, ['include_price']);

        $fields = ['DocNo', 'DOCREF2', 'DOCDATE', 'DESCRIPTION2', 'CODE', 'COMPANYNAME', 'ITEMCODE', 'DESCRIPTION', 'REMARK2', 'SHIPPER', 'DOCREF1', 'DOCNOEX', 'REMARK1', 'QTY', 'UOM', 'PROJECT', 'LOCATION'];
        if ($includePrice) {
            array_push($fields, 'UNITPRICE', 'Amount');
        }
        $fields[] = 'Remarks';

        if (($get['isMulti'] ?? 'N') === 'Y') {
            $rows = [];
            foreach ($this->fetchSelected($get['id'] ?? '', $get['company'] ?? null) as $group) {
                $rows = array_merge($rows, $this->fetchGroupWeights($group, $get['fromDate'] ?? '', $get['toDate'] ?? ''));
            }
        } else {
            $scope   = $this->buildScope($get['company'] ?? null);
            $filters = $this->buildFilters($get);
            $rows = $this->fetchAll(
                "SELECT * FROM Weight WHERE 1=1" . $scope['sql'] . $filters['sql'] . " ORDER BY plant_code ASC, purchase_order ASC",
                $scope['types'] . $filters['types'],
                array_merge($scope['values'], $filters['values'])
            );
        }

        $excelData = implode("\t", $fields) . "\n";
        if (empty($rows)) {
            $excelData .= 'No records found...' . "\n";
        }

        foreach ($rows as $row) {
            $qty       = (float) $row['nett_weight1'] / 1000;
            $unitPrice = $row['unit_price'] ?? 0;
            $plantCode = $row['plant_code'];

            $lineData = ['', $row['transaction_id'], $this->formatDate($row['transaction_date']), $row['lorry_plate_no1'], $row['customer_code'], $row['customer_name'], $row['product_code'], $row['product_name'], $row['destination'], $row['transporter_code'], '', '', $row['delivery_no'], $qty, 'MT', $plantCode, $plantCode];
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
            'fileName' => 'DO-data_' . date('Y-m-d') . '.xls',
            'content'  => $excelData,
        ];
    }

    /**
     * DO (Sawn Timber) tab-separated Excel export - same columns as export(), one line per sawn timber detail
     * (DESCRIPTION = its L x W x H, QTY = its pieces, UOM = PCS)
     * isMulti = 'Y' exports the selected sawn timber records, otherwise every record matching the filters
     */
    public function exportSawnTimber($get) {
        $includePrice = hasModulePermission('Accounting', self::MODULE, ['include_price']);

        $fields = ['DocNo', 'DOCREF2', 'DOCDATE', 'DESCRIPTION2', 'CODE', 'COMPANYNAME', 'ITEMCODE', 'DESCRIPTION', 'REMARK2', 'SHIPPER', 'DOCREF1', 'DOCNOEX', 'REMARK1', 'QTY', 'UOM', 'PROJECT', 'LOCATION'];
        if ($includePrice) {
            array_push($fields, 'UNITPRICE', 'Amount');
        }
        $fields[] = 'Remarks';

        $scope = $this->buildSawnTimberScope($get['company'] ?? null);
        if (($get['isMulti'] ?? 'N') === 'Y') {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) ($get['id'] ?? '')))));
            if (empty($ids)) {
                $filters = ['sql' => " AND 1=0", 'types' => '', 'values' => []];
            } else {
                $filters = ['sql' => " AND h.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", 'types' => str_repeat('i', count($ids)), 'values' => $ids];
            }
        } else {
            $filters = $this->buildSawnTimberFilters($get);
        }

        $rows = $this->fetchAll(
            "SELECT h.record_date, h.remarks, w.transaction_id, w.transaction_date, w.lorry_plate_no1,
                COALESCE(NULLIF(w.customer_code, ''), w.supplier_code) AS party_code,
                COALESCE(NULLIF(w.customer_name, ''), w.supplier_name) AS party_name,
                w.product_code, w.product_name, w.destination, w.transporter_code, w.delivery_no, w.unit_price,
                COALESCE(w.plant_code, p.plant_code) AS plant_code,
                d.thick, d.width, d.length, d.pieces
                FROM Sawn_Timber_Header h
                JOIN Sawn_Timber_Detail d ON d.header_id = h.id
                LEFT JOIN Weight w ON h.weight_id = w.id
                LEFT JOIN Plant p ON p.id = h.plant_id
                WHERE 1=1" . $scope['sql'] . $filters['sql'] . " ORDER BY plant_code ASC, h.record_date ASC, h.id ASC, d.id ASC",
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        );

        $excelData = implode("\t", $fields) . "\n";
        if (empty($rows)) {
            $excelData .= 'No records found...' . "\n";
        }

        foreach ($rows as $row) {
            $qty       = (float) $row['pieces'];
            $unitPrice = $row['unit_price'] ?? 0;
            $plantCode = $row['plant_code'];
            $docDate   = $this->formatDate($row['transaction_date'] ?: $row['record_date']);
            // Item size as L x W x H (H = thickness), without trailing zeros
            $size      = ((float) $row['length']) . ' x ' . ((float) $row['width']) . ' x ' . ((float) $row['thick']);

            $lineData = ['', $row['transaction_id'], $docDate, $row['lorry_plate_no1'], $row['party_code'], $row['party_name'], $row['product_code'], $size, $row['destination'], $row['transporter_code'], '', '', $row['delivery_no'], $qty, 'PCS', $plantCode, $plantCode];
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
            'fileName' => 'DO-sawn-timber-data_' . date('Y-m-d') . '.xls',
            'content'  => $excelData,
        ];
    }

    /**
     * Post delivery orders to the SQL accounting API
     * MULTI   = selected groups (all weighings in each group within the date range)
     * MULTIDO = selected individual weighings
     * other   = all unsynced weighings matching the filters
     */
    public function post($post) {
        $type = $post['type'] ?? '';
        if ($type === 'MULTI') {
            $rows = [];
            foreach ($this->fetchSelected($post['userID'] ?? '', $post['company'] ?? null, true) as $group) {
                $rows = array_merge($rows, $this->fetchGroupWeights($group, $post['fromDate'] ?? '', $post['toDate'] ?? ''));
            }
        } else if ($type === 'MULTIDO') {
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

        // A group (MULTI) can still hold weighings already posted to SQL - never post them twice
        $rows = array_values(array_filter($rows, function ($row) {
            return $row['synced'] !== 'Y';
        }));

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
            error_log('DeliveryOrder SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        $records = $this->buildDeliveryOrders($rows);

        // Weighing ids behind each DO, to mark the posted ones as synced
        $idsByDo = [];
        foreach ($rows as $row) {
            $idsByDo[trim((string) $row['delivery_no'])][] = intval($row['id']);
        }

        return $this->sendToApi($login['url'] . '/delivery_order', $records, $login, $idsByDo);
    }

    /**
     * Weighings as SQL Connector DOs: [{DO_NUMBER, items: [...]}], one DO per delivery_no.
     * The API takes the DO header (customer, date, shipper) from the first item.
     */
    private function buildDeliveryOrders($rows) {
        $orders = [];
        foreach ($rows as $row) {
            $doNumber = trim((string) ($row['delivery_no'] ?? ''));
            if ($doNumber === '') {
                throw new Exception($row['transaction_id'] . ': no DO number');
            }

            $customerCode = $row['customer_code'] ?? '';
            if (isset($orders[$doNumber]) && $orders[$doNumber]['items'][0]['CODE'] !== $customerCode) {
                throw new Exception($doNumber . ': used by more than one customer');
            }

            $plantCode = $row['plant_code'];
            $qty       = (float) $row['nett_weight1'] / 1000;
            $unitPrice = (float) ($row['unit_price'] ?? 0);
            $orders[$doNumber]['DO_NUMBER'] = $doNumber;
            $orders[$doNumber]['items'][] = [
                'DOCREF2'      => $row['transaction_id'],
                'DOCDATE'      => $this->formatDate($row['transaction_date']),
                'DESCRIPTION2' => $row['lorry_plate_no1'],
                'CODE'         => $customerCode,
                'COMPANYNAME'  => $row['customer_name'],
                'ITEMCODE'     => $row['product_code'],
                'DESCRIPTION'  => $row['product_name'],
                'REMARK2'      => $row['destination'] ?? '-',
                'SHIPPER'      => $row['transporter_code'] ?? '',
                'DOCREF1'      => '',
                'DOCNOEX'      => trim((string) ($row['purchase_order'] ?? '')),
                'REMARK1'      => $doNumber,
                'QTY'          => round($qty, 2),
                'UOM'          => 'MT',
                'PROJECT'      => $plantCode,
                'LOCATION'     => $plantCode,
                'UNITPRICE'    => round($unitPrice, 2),
                'AMOUNT'       => round($qty * $unitPrice, 2),
                'SO_NUMBER'    => '',
            ];
        }

        return array_values($orders);
    }

    /**
     * Suggested unit prices for the Update Price toggle on the expandable weighing table.
     * A weighing that already has a price keeps it; otherwise it's the customer's price entry
     * effective on the transaction date, else the item's default Selling Price, else 0.
     * Restricted to the same company/plant scope as the DO listing; a weighing already synced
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
            $result[$row['id']] = $itemService->getSuggestedPrice($row['company_id'], $row['product_code'], $row['customer_code'], $date, 'DO');
        }
        return $result;
    }

    /**
     * Save unit prices for selected weighings (Update Price). Recomputes sub_total/total_price
     * from unit price x nett weight; sst is left as-is. Restricted to the same company/plant
     * scope as the DO listing, excluding weighings already synced (posted to SQL Accounting) -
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
     * Base conditions for every DO query: completed sales weighings within the user's company/plant scope
     */
    private function buildScope($requestedCompany) {
        $sql    = " AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND transaction_status = 'Sales'";
        // DO (Sales) leaves out sawn timber products - those belong to the DO (Sawn Timber) tab
        $sql   .= " AND NOT EXISTS (SELECT 1 FROM Product p JOIN Product_Categories pc ON p.category = pc.id"
                . " WHERE p.product_code = Weight.product_code AND p.company = Weight.company_id AND pc.is_sawn_timber = 'Y')";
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
     * Active sawn timber records within the user's company/plant scope (same rules as buildScope)
     */
    private function buildSawnTimberScope($requestedCompany) {
        $sql    = " AND h.status = '0'";
        $types  = '';
        $values = [];

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Accounting', self::MODULE, ['view_all_companies'])) {
            $companyId = ($requestedCompany !== null && $requestedCompany !== '' && $requestedCompany !== '-') ? intval($requestedCompany) : null;
        } else {
            $companyId = intval($_SESSION['company_id'] ?? 0);
        }
        if ($companyId !== null) {
            $sql     .= " AND h.company_id = ?";
            $types   .= 'i';
            $values[] = $companyId;
        }

        if (!hasModulePermission('Accounting', self::MODULE, ['view_all_plants'])) {
            $plants = $this->getAllowedPlantCodes();
            if (empty($plants)) {
                $sql .= " AND 1=0";
            } else {
                $sql   .= " AND h.plant_id IN (SELECT id FROM Plant WHERE plant_code IN (" . implode(',', array_fill(0, count($plants), '?')) . "))";
                $types .= str_repeat('s', count($plants));
                $values = array_merge($values, $plants);
            }
        }

        return ['sql' => $sql, 'types' => $types, 'values' => $values];
    }

    /**
     * Optional search filters from the DO (Sawn Timber) tab
     */
    private function buildSawnTimberFilters($input) {
        $sql    = '';
        $types  = '';
        $values = [];

        $fromDate = DateTime::createFromFormat('d-m-Y', trim($input['fromDate'] ?? ''));
        if ($fromDate) {
            $sql .= " AND h.record_date >= ?"; $types .= 's'; $values[] = $fromDate->format('Y-m-d 00:00:00');
        }
        $toDate = DateTime::createFromFormat('d-m-Y', trim($input['toDate'] ?? ''));
        if ($toDate) {
            $sql .= " AND h.record_date <= ?"; $types .= 's'; $values[] = $toDate->format('Y-m-d 23:59:59');
        }

        $plantId = intval($input['plant'] ?? 0);
        if ($plantId > 0) {
            $sql .= " AND h.plant_id = ?"; $types .= 'i'; $values[] = $plantId;
        }

        $transactionId = trim($input['transactionId'] ?? '');
        if ($transactionId !== '') {
            $sql .= " AND w.transaction_id LIKE ?"; $types .= 's'; $values[] = "%{$transactionId}%";
        }

        // "customer:CODE" or "supplier:CODE"
        list($partyType, $partyCode) = array_pad(explode(':', trim($input['customerSupplier'] ?? ''), 2), 2, '');
        if ($partyCode !== '' && $partyType === 'customer') {
            $sql .= " AND w.customer_code = ?"; $types .= 's'; $values[] = $partyCode;
        } else if ($partyCode !== '' && $partyType === 'supplier') {
            $sql .= " AND w.supplier_code = ?"; $types .= 's'; $values[] = $partyCode;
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
            'customer'      => 'customer_code',
            'product'       => 'product_code',
            'plant'         => 'plant_code',
            'deliveryNo'    => 'delivery_no',
            'transactionId' => 'transaction_id',
        ];
        foreach ($map as $key => $column) {
            $value = isset($input[$key]) ? trim($input[$key]) : '';
            if ($value !== '' && $value !== '-') {
                $sql .= " AND {$column} = ?"; $types .= 's'; $values[] = $value;
            }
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
     * All weighings in the same company/plant/product/customer group within the date range
     */
    private function fetchGroupWeights($group, $fromDate, $toDate) {
        $sql    = "SELECT * FROM Weight WHERE transaction_status = 'Sales' AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND company_id = ? AND plant_code = ? AND product_code = ? AND customer_code = ?";
        $types  = 'ssss';
        $values = [$group['company_id'], $group['plant_code'], $group['product_code'], $group['customer_code']];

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
     * customer / item code not an active, non-manual master record of the company,
     * or a weighing in the group (within the date range) without a unit price
     */
    private function getIssues($group, $fromDate, $toDate) {
        $issues = [];

        if (empty($this->fetchAll("SELECT 1 FROM Customer WHERE customer_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$group['customer_code'], $group['company_id']]))) {
            $issues[] = 'customer';
        }
        if (empty($this->fetchAll("SELECT 1 FROM Product WHERE product_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$group['product_code'], $group['company_id']]))) {
            $issues[] = 'item';
        }
        foreach ($this->fetchGroupWeights($group, $fromDate, $toDate) as $weight) {
            if ((float) ($weight['unit_price'] ?? 0) <= 0) {
                $issues[] = 'price';
                break;
            }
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
    private function sendToApi($url, $records, $login, $idsByDo) {
        $services = 'PostDeliveryOrder';
        $requests = json_encode($records);

        // Insert request into Api_Log
        $stmtL = $this->db->prepare("INSERT INTO Api_Log (services, method, url, request, request_datetime) VALUES (?, 'POST', ?, ?, NOW())");
        $stmtL->bind_param('sss', $services, $url, $requests);
        $stmtL->execute();
        $logId = $stmtL->insert_id;
        $stmtL->close();

        // Send to API
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $requests);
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
        $responseData = json_decode($response, true);

        if ($httpCode === 200 && isset($responseData['status']) && $responseData['status'] === 'success') {
            // The API answers success for the batch even when SQL rejects a record - check each one
            $errors = [];
            foreach ((array) ($responseData['results'] ?? []) as $item) {
                if (($item['status'] ?? '') !== 'success') {
                    $errors[] = htmlspecialchars(($item['do_number'] ?? '-') . ': ' . $this->getSqlErrorText($item['reason'] ?? ''));
                }
            }

            if (empty($errors)) {
                $result = [
                    'status'  => 'success',
                    'message' => 'Post Successfully',
                    'posted'  => $responseData['results'],
                ];
            } else {
                $result = [
                    'status'  => 'failed',
                    'message' => count($errors) . ' record(s) failed to post:<br>' . implode('<br>', $errors),
                    'posted'  => $responseData['results'],
                ];
            }
        } else {
            $result = [
                'status'  => 'failed',
                'message' => $responseData['message'] ?? 'Failed to insert',
            ];
        }

        // The API call can outlive the DB connection - reconnect before logging the response
        $this->ensureConnection();

        // Mark the weighings of every DO that SQL accepted, even when others in the batch failed
        $postedIds = [];
        foreach ((array) ($result['posted'] ?? []) as $item) {
            if (($item['status'] ?? '') === 'success') {
                $postedIds = array_merge($postedIds, $idsByDo[$item['do_number'] ?? ''] ?? []);
            }
        }

        try {
            $this->markSynced($postedIds);
        } catch (Exception $e) {
            error_log('DeliveryOrder mark synced (ids ' . implode(',', $postedIds) . '): ' . $e->getMessage());
            $result['status']   = 'failed';
            $result['message'] .= '<br>Posted to SQL but not marked as synced. Do not post again, please contact support.';
        }

        // Update the same Api_Log record with the response
        $responseToLog = json_encode($result);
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
