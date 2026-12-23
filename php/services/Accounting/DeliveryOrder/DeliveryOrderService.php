<?php
require_once __DIR__ . '/../AccountingService.php';
require_once __DIR__ . '/../../../requires/lookup.php';
require_once __DIR__ . '/../../ItemService.php';
require_once __DIR__ . '/DeliveryOrderPayloadBuilder.php';

/**
 * Delivery Order (Accounting) - DO and DO (Sawn Timber) tabs:
 * listings, Excel exports, Post to SQL and Update Price (shared parts in AccountingService)
 */
class DeliveryOrderService extends AccountingService {
    const MODULE = 'Delivery Order';
    const GROUP_BY = ' GROUP BY company_id, plant_code, product_code, customer_code';
    const ITEM_COLUMN = 'product_code';

    // SQL Connector API
    const API_SERVICE      = 'PostDeliveryOrder';
    const API_ENDPOINT     = '/delivery_order/no_so';
    const API_NUMBER_KEY   = 'do_number';
    const API_FAIL_MESSAGE = 'Failed to insert';

    // Excel export columns (UNITPRICE / Amount only with the include_price permission, then Remarks)
    const EXPORT_FIELDS = ['DocNo', 'DOCREF2', 'DOCDATE', 'DESCRIPTION2', 'CODE', 'COMPANYNAME', 'ITEMCODE', 'DESCRIPTION', 'REMARK2', 'SHIPPER', 'DOCREF1', 'DOCNOEX', 'REMARK1', 'QTY', 'UOM', 'PROJECT', 'LOCATION'];

    // DataTables column => DB column (only whitelisted columns can be sorted)
    private $sortColumns = [
        'id'               => 'id',
        'company'          => 'company_id',
        'customer_name'    => 'customer_name',
        'product_name'     => 'product_name',
        'plant_name'       => 'plant_name',
        'transaction_date' => 'transaction_date',
        'total_deliver_amt' => 'SUM(nett_weight1)',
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
            // Total delivered KG of the same group within the date range, as in the expandable row
            $weights = $this->fetchGroupWeights($row, $post['fromDate'] ?? '', $post['toDate'] ?? '');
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
                'total_deliver_amt'  => array_sum(array_column($weights, 'nett_weight1')),
                'supplier_weight'    => $row['supplier_weight'],
                'tare_weight1_date'  => $row['tare_weight1_date'],
                'created_date'       => $row['created_date'],
                'created_by'         => $row['created_by'],
                'modified_date'      => $row['modified_date'],
                'modified_by'        => $row['modified_by'],
                'issues'             => $this->getIssues($row, $weights),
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
            $uom       = $this->itemUom($row);
            $qty       = round((float) $row['nett_weight1'] / 1000 * $uom['perMt'], 6);
            $plantCode = $row['plant_code'];
            $line = ['', $row['transaction_id'], DeliveryOrderPayloadBuilder::formatDocDate($row['transaction_date']), $row['lorry_plate_no1'], $row['customer_code'], $row['customer_name'], $row['product_code'], $row['product_name'], $row['destination'], $row['transporter_code'], '', '', $row['delivery_no'], $qty, $uom['uom'], $plantCode, $plantCode];
            return [$line, $qty, $row['unit_price'] ?? 0, $row['remarks']];
        });
    }

    /**
     * DO (Sawn Timber) tab-separated Excel export - same columns as export(), one line per sawn timber detail
     * with the DESCRIPTION, QTY and UOM posted to SQL (see DeliveryOrderPayloadBuilder::fromSawnTimber)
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
            "SELECT h.company_id, h.record_date, h.remarks, w.transaction_id, w.transaction_date, w.lorry_plate_no1,
                COALESCE(NULLIF(w.customer_code, ''), w.supplier_code) AS party_code,
                COALESCE(NULLIF(w.customer_name, ''), w.supplier_name) AS party_name,
                w.product_code, w.product_name, w.destination, w.transporter_code, w.delivery_no, w.unit_price,
                COALESCE(w.plant_code, p.plant_code) AS plant_code,
                d.lot, d.species, d.thick, d.width, d.length, d.pieces, d.tons
                FROM Sawn_Timber_Header h
                JOIN Sawn_Timber_Detail d ON d.header_id = h.id
                LEFT JOIN Weight w ON h.weight_id = w.id
                LEFT JOIN Plant p ON p.id = h.plant_id
                WHERE 1=1" . $scope['sql'] . $filters['sql'] . " ORDER BY plant_code ASC, h.record_date ASC, h.id ASC, d.id ASC",
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        );

        return $this->buildExcel($rows, 'DO-sawn-timber-data_' . date('Y-m-d') . '.xls', function ($row) {
            $uom       = $this->itemUom($row);
            $qty       = round((float) $row['tons'] * $uom['perMt'], 4);
            $plantCode = $row['plant_code'];
            $docDate   = DeliveryOrderPayloadBuilder::formatDocDate($row['transaction_date'] ?: $row['record_date']);
            $line = ['', $row['transaction_id'], $docDate, $row['lorry_plate_no1'], $row['party_code'], $row['party_name'], $row['product_code'], $this->payloadBuilder->sawnTimberDescription($row), $row['destination'], $row['transporter_code'], '', '', $row['delivery_no'], $qty, $uom['uom'], $plantCode, $plantCode];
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
            // The ticked id only identifies the group, so it may itself be synced already
            foreach ($this->fetchSelected($post['userID'] ?? '', $post['company'] ?? null) as $group) {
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
        $rows    = $this->prepareForPost($rows, 'nett_weight1', 0.001);
        $records = $this->payloadBuilder->fromWeighings($rows);
        return $this->submitToSql($login, $records, $this->idsByEntry($rows, 'id'));
    }

    /**
     * Post sawn timber records to the SQL accounting API: one DO per sawn timber detail
     * (DO number = its weighing's delivery_no). Only unsynced Sales weighings are posted.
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
                w.delivery_no, w.unit_price, w.plant_code, w.project_id,
                d.lot, d.species, d.thick, d.width, d.length, d.pieces, d.tons
                FROM Sawn_Timber_Header h
                JOIN Sawn_Timber_Detail d ON d.header_id = h.id
                JOIN Weight w ON h.weight_id = w.id
                WHERE w.transaction_status = 'Sales' AND w.synced = 'N' AND w.is_cancel <> 'Y' AND w.status = '0' AND w.is_complete = 'Y'"
                . $scope['sql'] . $filters['sql'] . " ORDER BY h.id ASC, d.id ASC",
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        );

        if (empty($rows)) {
            throw new Exception('No record founds');
        }

        $login   = $this->getSqlLogin($rows);
        $rows    = $this->applySawnTimberPrices($rows);
        $rows    = $this->prepareForPost($rows, 'tons', 1);
        $records = $this->payloadBuilder->fromSawnTimber($rows);
        // A weighing is marked synced once any of its detail DOs posts, so posted details are never sent twice
        return $this->submitToSql($login, $records, $this->idsByEntry($rows, 'weight_id'));
    }

    /**
     * Check every row before anything is sent, so one bad row blocks the whole post and every problem is listed.
     * Adds to each row: qty_mt, sql_uom, uom_per_mt (item UOM units in 1 MT) and project_code ('----' when none).
     * $qtyColumn * $toMt = the row's quantity in MT.
     */
    private function prepareForPost($rows, $qtyColumn, $toMt) {
        $items     = [];
        $customers = [];
        $projects  = [];
        $itemService = new ItemService($this->db, $this->username);
        $errors   = [];

        foreach ($rows as $i => $row) {
            $companyId = intval($row['company_id']);
            $problems  = [];
            $rows[$i]['sql_uom']    = SqlPayloadBuilder::UOM;
            $rows[$i]['uom_per_mt'] = 1000;

            $customerCode = trim((string) ($row['customer_code'] ?? ''));
            if ($customerCode === '') {
                $problems[] = 'no customer code';
            } else {
                $key = $companyId . '|' . $customerCode;
                if (!array_key_exists($key, $customers)) {
                    $customers[$key] = !empty($this->fetchAll("SELECT 1 FROM Customer WHERE customer_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$customerCode, $companyId]));
                }
                if (!$customers[$key]) {
                    $problems[] = 'customer ' . $customerCode . ' not found or manual';
                }
            }

            $productCode = trim((string) ($row['product_code'] ?? ''));
            if ($productCode === '') {
                $problems[] = 'no item code';
            } else {
                $key = $companyId . '|' . $productCode;
                if (!array_key_exists($key, $items)) {
                    $found = $this->fetchAll(
                        "SELECT p.is_manual, c.category_name, c.post_to_sql
                            FROM Product p
                            LEFT JOIN Product_Categories c ON c.id = p.category AND c.company = p.company
                            WHERE p.product_code = ? AND p.company = ? AND p.status = '0' LIMIT 1",
                        'si', [$productCode, $companyId]
                    );
                    $items[$key] = $found[0] ?? null;
                    if ($items[$key] !== null) {
                        $items[$key]['uom'] = $itemService->getSqlUom($productCode, $companyId);
                    }
                }
                $item = $items[$key];
                if ($item === null) {
                    $problems[] = 'item ' . $productCode . ' not found';
                } else {
                    if ($item['is_manual'] !== 'N') {
                        $problems[] = 'item ' . $productCode . ' is manual';
                    }
                    if ($item['category_name'] === null) {
                        $problems[] = 'item ' . $productCode . ' has no category';
                    } else if ($item['post_to_sql'] !== 'Y') {
                        $problems[] = 'Post to SQL is off for category ' . $item['category_name'];
                    }
                    if (!$item['uom']['convertible']) {
                        $problems[] = $this->uomProblem($productCode, $item['uom']);
                    }
                    $rows[$i]['sql_uom']    = $item['uom']['uom'];
                    $rows[$i]['uom_per_mt'] = $item['uom']['perMt'];
                }
            }

            $qtyMt = (float) ($row[$qtyColumn] ?? 0) * $toMt;
            $rows[$i]['qty_mt'] = $qtyMt;
            if ($qtyMt <= 0) {
                $problems[] = 'quantity is 0';
            }
            // unit price > 0 and quantity > 0 also makes the line amount > 0
            if ((float) ($row['unit_price'] ?? 0) <= 0) {
                $problems[] = 'no unit price';
            }

            $rows[$i]['project_code'] = '----';
            $projectId = intval($row['project_id'] ?? 0);
            if ($projectId > 0) {
                if (!array_key_exists($projectId, $projects)) {
                    $found = $this->fetchAll("SELECT project_code FROM Project WHERE id = ? AND company = ? AND status = 0", 'ii', [$projectId, $companyId]);
                    $projects[$projectId] = $found[0]['project_code'] ?? null;
                }
                if ($projects[$projectId] === null) {
                    $problems[] = 'project not found';
                } else {
                    $rows[$i]['project_code'] = $projects[$projectId];
                }
            }

            if (!empty($problems)) {
                // Sawn timber has several rows per weighing: list each weighing's problems once
                $errors[$row['transaction_id']] = $row['transaction_id'] . ': ' . implode(', ', $problems);
            }
        }

        if (!empty($errors)) {
            throw new Exception('Cannot post to SQL. ' . implode('; ', $errors));
        }
        return $rows;
    }

    /**
     * Weighing id behind each DO entry: the payload builder sends one entry per row, in row order
     */
    private function idsByEntry($rows, $idColumn) {
        $idsByEntry = [];
        foreach ($rows as $row) {
            $idsByEntry[] = [intval($row[$idColumn])];
        }
        return $idsByEntry;
    }

    /**
     * DO entries can share a DO number (delivery_no), so a result is matched by its entry index
     */
    protected function idsForResult($item, $idsByEntry) {
        if (!isset($item['index'])) {
            return [];
        }
        return $idsByEntry[intval($item['index'])] ?? [];
    }

    /**
     * Sawn timber weighings can't go through Update Price (the DO (Sales) tab leaves them out),
     * so a weighing without a unit price takes the suggested price (customer price, else the
     * item's Selling Price, both per item UOM) and it's saved to the weighing. No price at all blocks the post.
     */
    private function applySawnTimberPrices($rows) {
        $itemService = new ItemService($this->db, $this->username);
        $prices  = [];
        $tons    = [];
        $missing = [];
        foreach ($rows as $row) {
            $weightId = intval($row['weight_id']);
            $tons[$weightId][] = (float) $row['tons'];
            if (isset($prices[$weightId])) {
                continue;
            }

            $prices[$weightId] = ['unitPrice' => (float) ($row['unit_price'] ?? 0), 'suggested' => false, 'perMt' => 1];
            if ($prices[$weightId]['unitPrice'] > 0) {
                continue;
            }

            $date = date('Y-m-d', strtotime($row['transaction_date'] ?: $row['record_date']));
            $suggested = (float) $itemService->getSuggestedPrice($row['company_id'], $row['product_code'], $row['customer_code'], $date, 'DO')['unitPrice'];
            if ($suggested <= 0) {
                $missing[$weightId] = $row['transaction_id'];
            }
            $prices[$weightId] = ['unitPrice' => $suggested, 'suggested' => true, 'perMt' => $this->itemUom($row)['perMt']];
        }

        if (!empty($missing)) {
            throw new Exception('No unit price for ' . implode(', ', $missing) . '. Please set a customer price or the item\'s Selling Price first');
        }

        $this->db->begin_transaction();
        try {
            $stmt = $this->db->prepare("UPDATE Weight SET unit_price=?, sub_total=?, total_price=?, modified_by=?, modified_date=NOW() WHERE id=? AND synced = 'N'");
            if (!$stmt) {
                throw new Exception($this->db->error);
            }
            foreach ($prices as $weightId => $price) {
                if (!$price['suggested']) {
                    continue;
                }
                $unitPriceStr = SqlPayloadBuilder::priceValue($price['unitPrice']);
                $subTotal = 0;
                foreach ($tons[$weightId] as $lineTons) {
                    // Quantity rounded like the posted QTY, so the saved total matches the posted line amounts
                    $subTotal += round(round($lineTons * $price['perMt'], 4) * $price['unitPrice'], 2);
                }
                $subTotalStr  = number_format($subTotal, 2, '.', '');
                $stmt->bind_param('ssssi', $unitPriceStr, $subTotalStr, $subTotalStr, $this->username, $weightId);
                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }
            }
            $stmt->close();
            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollback();
            error_log(static::class . ' sawn timber prices: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }

        foreach ($rows as $i => $row) {
            $rows[$i]['unit_price'] = $prices[intval($row['weight_id'])]['unitPrice'];
        }
        return $rows;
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

    /* ---------------------------------------------------------------------
     * Query scope & filters
     * ------------------------------------------------------------------- */

    /**
     * Base conditions for every DO query: completed sales weighings within the user's company/plant scope
     */
    protected function buildScope($requestedCompany) {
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

    /* ---------------------------------------------------------------------
     * Data access
     * ------------------------------------------------------------------- */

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
    private function getIssues($group, $weights) {
        $issues = [];

        if (empty($this->fetchAll("SELECT 1 FROM Customer WHERE customer_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$group['customer_code'], $group['company_id']]))) {
            $issues[] = 'customer';
        }
        // Same item checks as prepareForPost, so the column lists what would block a post
        $item = $this->fetchAll(
            "SELECT p.is_manual, c.category_name, c.post_to_sql
                FROM Product p
                LEFT JOIN Product_Categories c ON c.id = p.category AND c.company = p.company
                WHERE p.product_code = ? AND p.company = ? AND p.status = '0' LIMIT 1",
            'si', [$group['product_code'], $group['company_id']]
        );
        if (empty($item) || $item[0]['is_manual'] !== 'N') {
            $issues[] = 'item';
        }
        // A manual item still gets its category checked, so every problem shows at once
        if (!empty($item)) {
            if ($item[0]['category_name'] === null) {
                $issues[] = 'category';
            } else if ($item[0]['post_to_sql'] !== 'Y') {
                $issues[] = 'post_to_sql';
            }
            if (!$this->itemUom($group)['convertible']) {
                $issues[] = 'uom';
            }
        }

        foreach ($weights as $weight) {
            if ((float) ($weight['unit_price'] ?? 0) <= 0) {
                $issues[] = 'price';
                break;
            }
        }
        foreach ($weights as $weight) {
            if ((float) ($weight['nett_weight1'] ?? 0) <= 0) {
                $issues[] = 'qty';
                break;
            }
        }
        foreach ($weights as $weight) {
            $projectId = intval($weight['project_id'] ?? 0);
            if ($projectId > 0 && empty($this->fetchAll("SELECT 1 FROM Project WHERE id = ? AND company = ? AND status = 0 LIMIT 1", 'ii', [$projectId, $group['company_id']]))) {
                $issues[] = 'project';
                break;
            }
        }

        return $issues;
    }
}
?>
