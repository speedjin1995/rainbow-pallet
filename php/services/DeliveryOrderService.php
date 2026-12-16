<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/ItemService.php';
require_once __DIR__ . '/SqlSetupService.php';
require_once __DIR__ . '/ApiService.php';
require_once __DIR__ . '/DeliveryOrderPayloadBuilder.php';

/**
 * Delivery Order (Accounting) - DO and DO (Sawn Timber) tabs:
 * listings, Excel exports, Post to SQL and Update Price
 */
class DeliveryOrderService extends BaseService {
    const MODULE = 'Delivery Order';
    const GROUP_BY = ' GROUP BY company_id, plant_code, product_code, customer_code';

    // SQL Connector API
    const API_SERVICE  = 'PostDeliveryOrder';
    const API_ENDPOINT = '/delivery_order';

    // Excel export columns (UNITPRICE / Amount only with the include_price permission, then Remarks)
    const EXPORT_FIELDS       = ['DocNo', 'DOCREF2', 'DOCDATE', 'DESCRIPTION2', 'CODE', 'COMPANYNAME', 'ITEMCODE', 'DESCRIPTION', 'REMARK2', 'SHIPPER', 'DOCREF1', 'DOCNOEX', 'REMARK1', 'QTY', 'UOM', 'PROJECT', 'LOCATION'];
    const EXPORT_PRICE_FIELDS = ['UNITPRICE', 'Amount'];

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

    private $payloadBuilder;

    public function __construct($db, $username) {
        parent::__construct($db, $username);
        $this->payloadBuilder = new DeliveryOrderPayloadBuilder();
    }

    /* ---------------------------------------------------------------------
     * Listing
     * ------------------------------------------------------------------- */

    public function filter($post) {
        $page = $this->getDataTablesParams($post, $this->sortColumns, 'id');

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
            "SELECT * FROM Weight WHERE 1=1" . $scope['sql'] . $filters['sql'] . self::GROUP_BY . " ORDER BY {$page['sortColumn']} {$page['sortOrder']} LIMIT ?, ?",
            $scope['types'] . $filters['types'] . 'ii',
            array_merge($scope['values'], $filters['values'], [$page['start'], $page['length']])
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

        return $this->dataTablesResponse($page['draw'], $totalRecords, $totalFiltered, $data);
    }

    /**
     * DO (Sawn Timber) tab listing - sawn timber records with their weighing,
     * restricted to the user's Delivery Order company/plant scope
     */
    public function filterSawnTimber($post) {
        $page = $this->getDataTablesParams($post, $this->sawnTimberSortColumns, 'h.id');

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
            "SELECT h.id, h.company_id, h.plant_id, h.weight_id, h.record_date, w.transaction_id, w.delivery_no, w.transaction_status, w.synced,
                COALESCE(w.customer_name, w.supplier_name, '') AS customer_supplier,
                COALESCE((SELECT SUM(d.pieces) FROM Sawn_Timber_Detail d WHERE d.header_id = h.id), 0) AS total_pieces,
                COALESCE((SELECT SUM(d.tons) FROM Sawn_Timber_Detail d WHERE d.header_id = h.id), 0) AS total_tons"
            . $from . $scope['sql'] . $filters['sql'] . " ORDER BY {$page['sortColumn']} {$page['sortOrder']} LIMIT ?, ?",
            $scope['types'] . $filters['types'] . 'ii',
            array_merge($scope['values'], $filters['values'], [$page['start'], $page['length']])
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
                'synced'            => $row['synced'],
            ];
        }

        return $this->dataTablesResponse($page['draw'], $totalRecords, $totalFiltered, $data);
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

    /* ---------------------------------------------------------------------
     * Excel export
     * ------------------------------------------------------------------- */

    /**
     * Build the tab-separated Excel export
     * isMulti = 'Y' exports every weighing in the selected groups, otherwise every weighing matching the filters
     */
    public function export($get) {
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

        return $this->buildExcel($rows, 'DO-data_' . date('Y-m-d') . '.xls', function ($row) {
            $qty       = (float) $row['nett_weight1'] / 1000;
            $plantCode = $row['plant_code'];
            $line = ['', $row['transaction_id'], DeliveryOrderPayloadBuilder::formatDocDate($row['transaction_date']), $row['lorry_plate_no1'], $row['customer_code'], $row['customer_name'], $row['product_code'], $row['product_name'], $row['destination'], $row['transporter_code'], '', '', $row['delivery_no'], $qty, 'MT', $plantCode, $plantCode];
            return [$line, $qty, $row['unit_price'] ?? 0, $row['remarks']];
        });
    }

    /**
     * DO (Sawn Timber) tab-separated Excel export - same columns as export(), one line per sawn timber detail
     * (DESCRIPTION = its L x W x H, QTY = its pieces, UOM = PCS)
     * isMulti = 'Y' exports the selected sawn timber records, otherwise every record matching the filters
     */
    public function exportSawnTimber($get) {
        $scope = $this->buildSawnTimberScope($get['company'] ?? null);
        if (($get['isMulti'] ?? 'N') === 'Y') {
            $filters = $this->buildIdFilter($get['id'] ?? '', 'h.id');
            if ($filters === null) {
                $filters = ['sql' => " AND 1=0", 'types' => '', 'values' => []];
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

        return $this->buildExcel($rows, 'DO-sawn-timber-data_' . date('Y-m-d') . '.xls', function ($row) {
            $qty       = (float) $row['pieces'];
            $plantCode = $row['plant_code'];
            $docDate   = DeliveryOrderPayloadBuilder::formatDocDate($row['transaction_date'] ?: $row['record_date']);
            // Item size as L x W x H (H = thickness), without trailing zeros
            $size      = ((float) $row['length']) . ' x ' . ((float) $row['width']) . ' x ' . ((float) $row['thick']);
            $line = ['', $row['transaction_id'], $docDate, $row['lorry_plate_no1'], $row['party_code'], $row['party_name'], $row['product_code'], $size, $row['destination'], $row['transporter_code'], '', '', $row['delivery_no'], $qty, 'PCS', $plantCode, $plantCode];
            return [$line, $qty, $row['unit_price'] ?? 0, $row['remarks']];
        });
    }

    /* ---------------------------------------------------------------------
     * Post to SQL
     * ------------------------------------------------------------------- */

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

        $login   = $this->getSqlLogin($rows);
        $records = $this->payloadBuilder->fromWeighings($rows);
        return $this->submitDeliveryOrders($login, $records, $this->groupIdsByDo($rows, 'id'));
    }

    /**
     * Post sawn timber records to the SQL accounting API: one DO per record (its weighing's delivery_no),
     * one item line per sawn timber detail. Only unsynced Sales weighings are posted.
     * MULTI = selected sawn timber records, other = every record matching the filters
     */
    public function postSawnTimber($post) {
        $scope = $this->buildSawnTimberScope($post['company'] ?? null);
        if (($post['type'] ?? '') === 'MULTI') {
            $filters = $this->buildIdFilter($post['userID'] ?? '', 'h.id');
            if ($filters === null) {
                throw new Exception('No record founds');
            }
        } else {
            $filters = $this->buildSawnTimberFilters($post);
        }

        $rows = $this->fetchAll(
            "SELECT h.record_date, w.id AS weight_id, w.company_id, w.transaction_id, w.transaction_date, w.lorry_plate_no1,
                w.customer_code, w.customer_name, w.product_code, w.destination, w.transporter_code, w.purchase_order,
                w.delivery_no, w.unit_price, w.plant_code,
                d.lot, d.species, d.thick, d.width, d.length, d.pieces, d.tons
                FROM Sawn_Timber_Header h
                JOIN Sawn_Timber_Detail d ON d.header_id = h.id
                JOIN Weight w ON h.weight_id = w.id
                WHERE w.transaction_status = 'Sales' AND w.synced = 'N' AND w.is_cancel <> 'Y' AND w.status = '0'"
                . $scope['sql'] . $filters['sql'] . " ORDER BY h.id ASC, d.id ASC",
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        );

        if (empty($rows)) {
            throw new Exception('No record founds');
        }

        $login   = $this->getSqlLogin($rows);
        $records = $this->payloadBuilder->fromSawnTimber($rows);
        return $this->submitDeliveryOrders($login, $records, $this->groupIdsByDo($rows, 'weight_id'));
    }

    /**
     * Send the DOs to SQL, mark the weighings of every DO that SQL accepted as synced
     * (even when others in the batch failed) and log the response
     */
    private function submitDeliveryOrders($login, $records, $idsByDo) {
        $api      = new ApiService($this->db, $this->username);
        $response = $api->post(self::API_SERVICE, $login['url'] . self::API_ENDPOINT, $records, $login);
        $this->db = $api->getConnection();

        $result = $api->checkResults($response, 'do_number', 'Failed to insert');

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

        $api->logResponse($response['logId'], $result, $response['httpCode'], $response['error']);
        return $result;
    }

    /**
     * SQL login of the rows' company - each company has its own SQL login
     * (Companies > SQL Configuration), so one post goes to one company
     */
    private function getSqlLogin($rows) {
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
        return $login;
    }

    /**
     * Weighing ids behind each DO (unique), to mark the posted ones as synced
     */
    private function groupIdsByDo($rows, $idColumn) {
        $idsByDo = [];
        foreach ($rows as $row) {
            $doNumber = trim((string) $row['delivery_no']);
            $weightId = intval($row[$idColumn]);
            if (!in_array($weightId, $idsByDo[$doNumber] ?? [], true)) {
                $idsByDo[$doNumber][] = $weightId;
            }
        }
        return $idsByDo;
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

    /* ---------------------------------------------------------------------
     * Query scope & filters
     * ------------------------------------------------------------------- */

    /**
     * Base conditions for every DO query: completed sales weighings within the user's company/plant scope
     */
    private function buildScope($requestedCompany) {
        $sql  = " AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND transaction_status = 'Sales'";
        // DO (Sales) leaves out sawn timber products - those belong to the DO (Sawn Timber) tab
        $sql .= " AND NOT EXISTS (SELECT 1 FROM Product p JOIN Product_Categories pc ON p.category = pc.id"
              . " WHERE p.product_code = Weight.product_code AND p.company = Weight.company_id AND pc.is_sawn_timber = 'Y')";

        return $this->buildCompanyPlantScope($requestedCompany, $sql, 'company_id', 'plant_code IN (%s)');
    }

    /**
     * Active sawn timber records within the user's company/plant scope (same rules as buildScope)
     */
    private function buildSawnTimberScope($requestedCompany) {
        return $this->buildCompanyPlantScope($requestedCompany, " AND h.status = '0'", 'h.company_id', 'h.plant_id IN (SELECT id FROM Plant WHERE plant_code IN (%s))');
    }

    /**
     * $baseSql plus the user's company and plant restriction.
     * $plantCondition is the plant SQL with %s where the plant code placeholders go.
     */
    private function buildCompanyPlantScope($requestedCompany, $baseSql, $companyColumn, $plantCondition) {
        $sql    = $baseSql;
        $types  = '';
        $values = [];

        // Determine company on the backend - never trust frontend value for restricted users
        if (hasModulePermission('Accounting', self::MODULE, ['view_all_companies'])) {
            $companyId = ($requestedCompany !== null && $requestedCompany !== '' && $requestedCompany !== '-') ? intval($requestedCompany) : null;
        } else {
            $companyId = intval($_SESSION['company_id'] ?? 0);
        }
        if ($companyId !== null) {
            $sql     .= " AND {$companyColumn} = ?";
            $types   .= 'i';
            $values[] = $companyId;
        }

        if (!hasModulePermission('Accounting', self::MODULE, ['view_all_plants'])) {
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
     * "AND $column IN (...)" for the selected ids (array or comma list), null when none is valid
     */
    private function buildIdFilter($ids, $column) {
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

    /* ---------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------- */

    /**
     * Paging and whitelisted sort column of a DataTables server-side request
     */
    private function getDataTablesParams($post, $sortColumns, $defaultSort) {
        $columnName = $post['columns'][$post['order'][0]['column'] ?? 0]['data'] ?? 'id';
        return [
            'draw'       => intval($post['draw'] ?? 0),
            'start'      => intval($post['start'] ?? 0),
            'length'     => intval($post['length'] ?? 10),
            'sortColumn' => $sortColumns[$columnName] ?? $defaultSort,
            'sortOrder'  => strtolower($post['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC',
        ];
    }

    private function dataTablesResponse($draw, $totalRecords, $totalFiltered, $data) {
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
    private function buildExcel($rows, $fileName, callable $lineMapper) {
        $includePrice = hasModulePermission('Accounting', self::MODULE, ['include_price']);

        $fields = self::EXPORT_FIELDS;
        if ($includePrice) {
            $fields = array_merge($fields, self::EXPORT_PRICE_FIELDS);
        }
        $fields[] = 'Remarks';

        $excelData = implode("\t", $fields) . "\n";
        if (empty($rows)) {
            $excelData .= 'No records found...' . "\n";
        }

        foreach ($rows as $row) {
            list($lineData, $qty, $unitPrice, $remarks) = $lineMapper($row);
            if ($includePrice) {
                array_push($lineData, $unitPrice, $qty * (float) $unitPrice);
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

    private function toDbDateTime($value, $endOfDay = false) {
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
