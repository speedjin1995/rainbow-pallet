<?php
require_once __DIR__ . '/../AccountingService.php';
require_once __DIR__ . '/../../../requires/lookup.php';
require_once __DIR__ . '/../../ItemService.php';
require_once __DIR__ . '/GoodsReceivedPayloadBuilder.php';

/**
 * Goods Received (Accounting) - listing, Excel export, Post to SQL and Update Price
 * (shared parts in AccountingService)
 */
class GoodsReceivedService extends AccountingService {
    const MODULE = 'Goods Received';
    const GROUP_BY = ' GROUP BY company_id, plant_code, raw_mat_code, supplier_code';
    const ITEM_COLUMN = 'raw_mat_code';

    // SQL Connector API
    const API_SERVICE    = 'PostGoodReceived';
    // no_po: the app's P/O numbers are its own, so they are not looked up in SQL Account
    const API_ENDPOINT   = '/goods_receive/no_po';
    const API_NUMBER_KEY = 'po_number';

    // Excel export columns (UNITPRICE / Amount only with the include_price permission, then Remarks)
    const EXPORT_FIELDS = ['DocNo', 'DOCREF2', 'DOCDATE', 'DESCRIPTION2', 'CODE', 'COMPANYNAME', 'ITEMCODE', 'DESCRIPTION', 'REMARK2', 'SHIPPER', 'DOCREF1', 'DOCNOEX', 'REMARK1', 'NETT', 'QTY', 'VAR', 'UOM', 'PROJECT', 'LOCATION'];

    // DataTables column => DB column (only whitelisted columns can be sorted)
    private $sortColumns = [
        'id'               => 'id',
        'company'          => 'company_id',
        'supplier_name'    => 'supplier_name',
        'plant_name'       => 'plant_name',
        'raw_mat_name'     => 'raw_mat_name',
        'transaction_date' => 'transaction_date',
    ];

    private $payloadBuilder;

    public function __construct($db, $username) {
        parent::__construct($db, $username);
        $this->payloadBuilder = new GoodsReceivedPayloadBuilder();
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
            // Total received weight for the same group within the date range
            $totalFinalWeight = 0;
            $missingPrice = false;
            $zeroQty = false;
            $projectIds = [];
            foreach ($this->fetchGroupWeights($row, $post['fromDate'] ?? '', $post['toDate'] ?? '') as $groupRow) {
                $totalFinalWeight += floatval($groupRow['final_weight']);
                if ((float) ($groupRow['unit_price'] ?? 0) <= 0) {
                    $missingPrice = true;
                }
                if ((float) ($groupRow['nett_weight1'] ?? 0) <= 0) {
                    $zeroQty = true;
                }
                if (intval($groupRow['project_id'] ?? 0) > 0) {
                    $projectIds[intval($groupRow['project_id'])] = true;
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
                'issues'             => $this->getIssues($row, $missingPrice, $zeroQty, array_keys($projectIds)),
            ];
        }

        return $this->dataTablesResponse($page['draw'], $totalRecords, $totalFiltered, $data);
    }

    /* ---------------------------------------------------------------------
     * Excel export
     * ------------------------------------------------------------------- */

    /**
     * Build the tab-separated Excel export
     * isMulti = 'Y' exports the selected groups, otherwise every group matching the filters
     * Each group is expanded to all of its weighings within the date range
     */
    public function export($get) {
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

        return $this->buildExcel($rows, 'GR-data_' . date('Y-m-d') . '.xls', function ($row) {
            $uom       = $this->itemUom($row);
            $qty       = round((float) $row['nett_weight1'] / 1000 * $uom['perMt'], 6);
            $var       = round((float) $row['weight_different'] / 1000 * $uom['perMt'], 6);
            $plantCode = $row['plant_code'];
            $line = ['', $row['destination'], GoodsReceivedPayloadBuilder::formatDocDate($row['transaction_date']), $row['lorry_plate_no1'], $row['supplier_code'], $row['supplier_name'], $row['raw_mat_code'], $row['raw_mat_name'], $row['transaction_id'], $row['transporter_code'], '', $row['purchase_order'], $row['delivery_no'], $qty, $qty, $var, $uom['uom'], $plantCode, $plantCode];
            return [$line, $qty, $row['unit_price'] ?? 0, $row['remarks']];
        });
    }

    /* ---------------------------------------------------------------------
     * Post to SQL
     * ------------------------------------------------------------------- */

    /**
     * Post goods received to the SQL accounting API, one GR per PO
     * MULTI   = selected groups (all weighings in each group within the date range)
     * MULTIGR = weighings picked in a GR group's Post modal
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
        } else if ($type === 'MULTIGR') {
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
        $rows    = $this->prepareForPost($rows);
        $records = $this->payloadBuilder->fromWeighings($rows);
        return $this->submitToSql($login, $records, $this->groupIdsByNumber($rows, 'purchase_order', 'id'));
    }

    /**
     * Check every row before anything is sent, so one bad row blocks the whole post and every problem is listed.
     * Covers every problem the Issues column shows (see getIssues).
     * Adds to each row: qty_mt, sql_uom, uom_per_mt (item UOM units in 1 MT) and project_code ('----' when none).
     */
    private function prepareForPost($rows) {
        $items     = [];
        $suppliers = [];
        $projects  = [];
        $errors    = [];
        $itemService = new ItemService($this->db, $this->username);

        foreach ($rows as $i => $row) {
            $companyId = intval($row['company_id']);
            $problems  = [];
            $rows[$i]['sql_uom']    = SqlPayloadBuilder::UOM;
            $rows[$i]['uom_per_mt'] = 1000;

            $supplierCode = trim((string) ($row['supplier_code'] ?? ''));
            if ($supplierCode === '') {
                $problems[] = 'no supplier code';
            } else {
                $key = $companyId . '|' . $supplierCode;
                if (!array_key_exists($key, $suppliers)) {
                    $suppliers[$key] = !empty($this->fetchAll("SELECT 1 FROM Supplier WHERE supplier_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$supplierCode, $companyId]));
                }
                if (!$suppliers[$key]) {
                    $problems[] = 'supplier ' . $supplierCode . ' not found or manual';
                }
            }

            $itemCode = trim((string) ($row['raw_mat_code'] ?? ''));
            if ($itemCode === '') {
                $problems[] = 'no item code';
            } else {
                $key = $companyId . '|' . $itemCode;
                if (!array_key_exists($key, $items)) {
                    $found = $this->fetchAll(
                        "SELECT p.is_manual, c.category_name, c.post_to_sql
                            FROM Product p
                            LEFT JOIN Product_Categories c ON c.id = p.category AND c.company = p.company
                            WHERE p.product_code = ? AND p.company = ? AND p.status = '0' LIMIT 1",
                        'si', [$itemCode, $companyId]
                    );
                    $items[$key] = $found[0] ?? null;
                    if ($items[$key] !== null) {
                        $items[$key]['uom'] = $itemService->getSqlUom($itemCode, $companyId);
                    }
                }
                $item = $items[$key];
                if ($item === null) {
                    $problems[] = 'item ' . $itemCode . ' not found';
                } else {
                    if ($item['is_manual'] !== 'N') {
                        $problems[] = 'item ' . $itemCode . ' is manual';
                    }
                    if ($item['category_name'] === null) {
                        $problems[] = 'item ' . $itemCode . ' has no category';
                    } else if ($item['post_to_sql'] !== 'Y') {
                        $problems[] = 'Post to SQL is off for category ' . $item['category_name'];
                    }
                    if (!$item['uom']['convertible']) {
                        $problems[] = $this->uomProblem($itemCode, $item['uom']);
                    }
                    $rows[$i]['sql_uom']    = $item['uom']['uom'];
                    $rows[$i]['uom_per_mt'] = $item['uom']['perMt'];
                }
            }

            $qtyMt = (float) ($row['nett_weight1'] ?? 0) / 1000;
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
                $errors[$row['transaction_id']] = $row['transaction_id'] . ': ' . implode(', ', $problems);
            }
        }

        if (!empty($errors)) {
            throw new Exception('Cannot post to SQL. ' . implode('; ', $errors));
        }
        return $rows;
    }

    /* ---------------------------------------------------------------------
     * Update Price
     * ------------------------------------------------------------------- */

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

    /* ---------------------------------------------------------------------
     * Query scope & filters
     * ------------------------------------------------------------------- */

    /**
     * Base conditions for every GR query: completed purchase weighings within the user's company/plant scope
     */
    protected function buildScope($requestedCompany) {
        $sql = " AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND transaction_status = 'Purchase'";
        return $this->buildCompanyPlantScope($requestedCompany, $sql, 'company_id', 'plant_code IN (%s)');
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

    /* ---------------------------------------------------------------------
     * Data access
     * ------------------------------------------------------------------- */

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
     * (item) code not an active, non-manual master record, item without a category or with
     * Post to SQL off, a weighing without a unit price, a weighing with 0 nett weight,
     * or a weighing's project ($projectIds) not an active project of the company
     */
    private function getIssues($group, $missingPrice, $zeroQty, $projectIds) {
        $issues = [];

        if (empty($this->fetchAll("SELECT 1 FROM Supplier WHERE supplier_code = ? AND company = ? AND status = '0' AND is_manual = 'N' LIMIT 1", 'si', [$group['supplier_code'], $group['company_id']]))) {
            $issues[] = 'supplier';
        }
        // Same item checks as prepareForPost, so the column lists what would block a post
        $item = $this->fetchAll(
            "SELECT p.is_manual, c.category_name, c.post_to_sql
                FROM Product p
                LEFT JOIN Product_Categories c ON c.id = p.category AND c.company = p.company
                WHERE p.product_code = ? AND p.company = ? AND p.status = '0' LIMIT 1",
            'si', [$group['raw_mat_code'], $group['company_id']]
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
        if ($missingPrice) {
            $issues[] = 'price';
        }
        if ($zeroQty) {
            $issues[] = 'qty';
        }
        foreach ($projectIds as $projectId) {
            if (empty($this->fetchAll("SELECT 1 FROM Project WHERE id = ? AND company = ? AND status = 0 LIMIT 1", 'ii', [$projectId, $group['company_id']]))) {
                $issues[] = 'project';
                break;
            }
        }

        return $issues;
    }
}
?>
