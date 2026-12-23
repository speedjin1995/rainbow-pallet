<?php
require_once __DIR__ . '/../AccountingService.php';
require_once __DIR__ . '/../../../requires/lookup.php';
require_once __DIR__ . '/../../LocationService.php';
require_once __DIR__ . '/StockTransferPayloadBuilder.php';

/**
 * Stock Transfer (Accounting) - Transfer to Port weighings as stock moves between two SQL locations:
 * listing, Excel export and Post to SQL (shared parts in AccountingService). A transfer has no price.
 */
class StockTransferService extends AccountingService {
    const MODULE = 'Stock Transfer';
    const GROUP_BY = ' GROUP BY company_id, plant_code, product_code, port_from_location, port_location';
    const ITEM_COLUMN = 'product_code';

    // SQL Connector API
    const API_SERVICE    = 'PostStockTransfer';
    const API_ENDPOINT   = '/stock_transfer';
    const API_NUMBER_KEY = 'remark';

    // Excel export columns, then Remarks
    const EXPORT_FIELDS = ['DocNo', 'DOCREF1', 'DOCDATE', 'DESCRIPTION2', 'ITEMCODE', 'DESCRIPTION', 'FROMLOCATION', 'TOLOCATION', 'QTY', 'UOM'];
    const EXPORT_PRICE_FIELDS = [];

    // DataTables column => DB column (only whitelisted columns can be sorted)
    private $sortColumns = [
        'id'               => 'id',
        'company'          => 'company_id',
        'plant_name'       => 'plant_name',
        'product_name'     => 'product_name',
        'from_location'    => 'port_from_location',
        'to_location'      => 'port_location',
        'transaction_date' => 'transaction_date',
        'total_qty'        => "SUM(COALESCE(NULLIF(port_sp_qty, ''), nett_weight1))",
    ];

    private $payloadBuilder;
    private $items = [];
    private $sqlLocations = [];

    public function __construct($db, $username) {
        parent::__construct($db, $username);
        $this->payloadBuilder = new StockTransferPayloadBuilder();
    }

    /* ---------------------------------------------------------------------
     * Listing
     * ------------------------------------------------------------------- */

    public function filter($post) {
        $page = $this->getDataTablesParams($post, $this->sortColumns, 'id');

        $scope   = $this->buildScope($post['company'] ?? null);
        $filters = $this->buildFilters($post);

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
            // Total and issues of the whole group within the date range, as in the expandable row
            $totalQty = 0;
            $issues   = [];
            foreach ($this->fetchGroupWeights($row, $post['fromDate'] ?? '', $post['toDate'] ?? '') as $weight) {
                $totalQty += $this->qtyKg($weight);
                // Already in SQL, so nothing left to block
                if ($weight['synced'] !== 'Y') {
                    $issues += $this->getProblems($weight);
                }
            }

            $company = searchCompanyById($row['company_id'], $this->db);
            $data[] = [
                'id'               => $row['id'],
                'company'          => $company ? $company['name'] : '',
                'plant_name'       => $row['plant_name'],
                'product_name'     => $row['product_name'],
                'from_location'    => $row['port_from_location'],
                'to_location'      => $row['port_location'],
                'transaction_date' => $row['transaction_date'],
                'total_qty'        => $totalQty,
                'issues'           => array_keys($issues),
            ];
        }

        return $this->dataTablesResponse($page['draw'], $totalRecords, $totalFiltered, $data);
    }

    /**
     * The weighings of a group within the date range, for the expandable row and the Post modal;
     * null when the group is outside the user's scope
     */
    public function getWeights($post) {
        $groups = $this->fetchSelected($post['id'] ?? '', $post['company'] ?? null);
        if (empty($groups)) {
            return null;
        }

        $weights = [];
        $total   = 0;
        foreach ($this->fetchGroupWeights($groups[0], $post['fromDate'] ?? '', $post['toDate'] ?? '') as $row) {
            $qty    = $this->qtyKg($row);
            $total += $qty;
            $weight = ['transfer_qty' => $qty];
            foreach (['id', 'transaction_id', 'transaction_status', 'lorry_plate_no1', 'gross_weight1', 'gross_weight1_date', 'tare_weight1', 'tare_weight1_date', 'nett_weight1', 'port_ref_no', 'synced'] as $field) {
                $weight[$field] = $row[$field];
            }
            $weights[] = $weight;
        }

        $uom = $this->itemUom($groups[0]);
        return ['weights' => $weights, 'total_qty' => $total, 'uom' => $uom['uom'], 'uom_per_mt' => $uom['perMt']];
    }

    /* ---------------------------------------------------------------------
     * Excel export
     * ------------------------------------------------------------------- */

    /**
     * Build the tab-separated Excel export, one line per weighing
     * isMulti = 'Y' exports the selected groups, otherwise every weighing matching the filters
     */
    public function export($get) {
        if (($get['isMulti'] ?? 'N') === 'Y') {
            $rows = $this->fetchSelectedGroups($get['id'] ?? '', $get);
        } else {
            $rows = $this->fetchFiltered($get);
        }

        return $this->buildExcel($rows, 'ST-data_' . date('Y-m-d') . '.xls', function ($row) {
            $uom = $this->itemUom($row);
            $qty = StockTransferPayloadBuilder::qty($this->qtyKg($row) / 1000, $uom['perMt']);
            $line = ['', $row['transaction_id'], StockTransferPayloadBuilder::formatDocDate($row['transaction_date']), $row['lorry_plate_no1'], $row['product_code'], $row['product_name'], $row['port_from_location'], $row['port_location'], $qty, $uom['uom']];
            return [$line, $qty, 0, $row['remarks']];
        });
    }

    /* ---------------------------------------------------------------------
     * Post to SQL
     * ------------------------------------------------------------------- */

    /**
     * Post stock transfers to the SQL accounting API, one per weighing
     * MULTI   = selected groups (all weighings in each group within the date range)
     * MULTIST = weighings picked in a group's Post modal
     * other   = all weighings matching the filters
     */
    public function post($post) {
        $type = $post['type'] ?? '';
        if ($type === 'MULTI') {
            $rows = $this->fetchSelectedGroups($post['userID'] ?? '', $post);
        } else if ($type === 'MULTIST') {
            $rows = $this->fetchSelected($post['userID'] ?? '', $post['company'] ?? null);
        } else {
            $rows = $this->fetchFiltered($post);
        }

        // Never post a weighing twice
        $rows = array_values(array_filter($rows, function ($row) {
            return $row['synced'] !== 'Y';
        }));

        if (empty($rows)) {
            throw new Exception('No record founds');
        }

        $login   = $this->getSqlLogin($rows);
        $rows    = $this->prepareForPost($rows);
        $records = $this->payloadBuilder->fromWeighings($rows);
        return $this->submitToSql($login, $records, array_column($rows, 'id'));
    }

    /**
     * Check every row before anything is sent, so one bad row blocks the whole post and every problem is listed.
     * Adds to each row: qty_mt, sql_uom and uom_per_mt (item UOM units in 1 MT).
     */
    private function prepareForPost($rows) {
        $errors = [];
        foreach ($rows as $i => $row) {
            $problems = $this->getProblems($row);
            if (!empty($problems)) {
                $errors[] = $row['transaction_id'] . ': ' . implode(', ', $problems);
            }
            $uom = $this->itemUom($row);
            $rows[$i]['qty_mt']     = $this->qtyKg($row) / 1000;
            $rows[$i]['sql_uom']    = $uom['uom'];
            $rows[$i]['uom_per_mt'] = $uom['perMt'];
        }

        if (!empty($errors)) {
            throw new Exception('Cannot post to SQL. ' . implode('; ', $errors));
        }
        return $rows;
    }

    /**
     * What stops a weighing from posting: issue key (Issues column) => text (post error)
     */
    private function getProblems($row) {
        $problems  = [];
        $companyId = intval($row['company_id']);

        $itemCode = trim((string) ($row['product_code'] ?? ''));
        $item     = $this->findItem($itemCode, $companyId);
        if ($itemCode === '') {
            $problems['item'] = 'no item code';
        } else if ($item === null) {
            $problems['item'] = 'item ' . $itemCode . ' not found';
        } else {
            if ($item['is_manual'] !== 'N') {
                $problems['item'] = 'item ' . $itemCode . ' is manual';
            }
            if ($item['category_name'] === null) {
                $problems['category'] = 'item ' . $itemCode . ' has no category';
            } else if ($item['post_to_sql'] !== 'Y') {
                $problems['post_to_sql'] = 'Post to SQL is off for category ' . $item['category_name'];
            }
            $uom = $this->itemUom($row);
            if (!$uom['convertible']) {
                $problems['uom'] = $this->uomProblem($itemCode, $uom);
            }
        }

        // Checked as posted: a tiny quantity can round to 0
        if (StockTransferPayloadBuilder::qty($this->qtyKg($row) / 1000, $this->itemUom($row)['perMt']) <= 0) {
            $problems['qty'] = 'quantity is 0';
        }

        $from = (string) ($row['port_from_location'] ?? '');
        $to   = (string) ($row['port_location'] ?? '');
        foreach (['from' => $from, 'to' => $to] as $side => $code) {
            if ($code === '') {
                $problems['no_' . $side . '_location'] = 'no ' . $side . ' location';
            } else if (!in_array($code, $this->sqlLocationCodes($companyId), true)) {
                $problems[$side . '_location'] = $side . ' location ' . $code . ' not in SQL';
            }
        }
        if ($from !== '' && $from === $to) {
            $problems['same_location'] = 'from and to location are the same';
        }

        return $problems;
    }

    /**
     * Results are matched by entry index: one transfer is sent per weighing, in row order
     */
    protected function idsForResult($item, $weightIds) {
        if (!isset($item['index']) || !isset($weightIds[intval($item['index'])])) {
            return [];
        }
        return [intval($weightIds[intval($item['index'])])];
    }

    /* ---------------------------------------------------------------------
     * Query scope & filters
     * ------------------------------------------------------------------- */

    /**
     * Base conditions for every query: completed Transfer to Port weighings within the user's company/plant scope
     */
    protected function buildScope($requestedCompany) {
        $sql = " AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND transaction_status = 'Port'";
        return $this->buildCompanyPlantScope($requestedCompany, $sql, 'company_id', 'plant_code IN (%s)');
    }

    /**
     * Optional search filters from the page
     */
    private function buildFilters($input) {
        $filters = $this->buildDateFilter($input['fromDate'] ?? '', $input['toDate'] ?? '');

        $map = [
            'product'       => 'product_code',
            'plant'         => 'plant_code',
            'fromLocation'  => 'port_from_location',
            'toLocation'    => 'port_location',
            'transactionId' => 'transaction_id',
        ];
        foreach ($map as $key => $column) {
            $value = isset($input[$key]) ? trim($input[$key]) : '';
            if ($value !== '' && $value !== '-') {
                $filters['sql']     .= " AND {$column} = ?";
                $filters['types']   .= 's';
                $filters['values'][] = $value;
            }
        }
        return $filters;
    }

    private function buildDateFilter($fromDate, $toDate) {
        $filter = ['sql' => '', 'types' => '', 'values' => []];
        foreach (['>=' => $this->toDbDateTime($fromDate), '<=' => $this->toDbDateTime($toDate, true)] as $operator => $value) {
            if ($value !== null) {
                $filter['sql']     .= " AND transaction_date {$operator} ?";
                $filter['types']   .= 's';
                $filter['values'][] = $value;
            }
        }
        return $filter;
    }

    /* ---------------------------------------------------------------------
     * Data access
     * ------------------------------------------------------------------- */

    /**
     * Every weighing matching the filters
     */
    private function fetchFiltered($input) {
        $scope   = $this->buildScope($input['company'] ?? null);
        $filters = $this->buildFilters($input);
        return $this->fetchAll(
            "SELECT * FROM Weight WHERE 1=1" . $scope['sql'] . $filters['sql'] . " ORDER BY id ASC",
            $scope['types'] . $filters['types'],
            array_merge($scope['values'], $filters['values'])
        );
    }

    /**
     * Every weighing of the ticked groups within the date range (a ticked id only identifies its group)
     */
    private function fetchSelectedGroups($ids, $input) {
        $rows = [];
        foreach ($this->fetchSelected($ids, $input['company'] ?? null) as $group) {
            $rows = array_merge($rows, $this->fetchGroupWeights($group, $input['fromDate'] ?? '', $input['toDate'] ?? ''));
        }
        return $rows;
    }

    /**
     * All weighings in the same company/plant/item/from/to group within the date range
     * (<=> because the locations can still be empty)
     */
    private function fetchGroupWeights($group, $fromDate, $toDate) {
        $dates = $this->buildDateFilter($fromDate, $toDate);
        return $this->fetchAll(
            "SELECT * FROM Weight WHERE transaction_status = 'Port' AND is_complete = 'Y' AND is_cancel <> 'Y' AND status = '0' AND company_id = ? AND plant_code <=> ? AND product_code <=> ? AND port_from_location <=> ? AND port_location <=> ?" . $dates['sql'] . " ORDER BY id ASC",
            'issss' . $dates['types'],
            array_merge([$group['company_id'], $group['plant_code'], $group['product_code'], $group['port_from_location'], $group['port_location']], $dates['values'])
        );
    }

    /**
     * Quantity to transfer in KG: the SP quantity when it was saved, else our nett weight
     */
    private function qtyKg($row) {
        if (trim((string) ($row['port_sp_qty'] ?? '')) !== '') {
            return (float) $row['port_sp_qty'];
        }
        return (float) $row['nett_weight1'];
    }

    private function findItem($itemCode, $companyId) {
        $key = $companyId . '|' . $itemCode;
        if (!array_key_exists($key, $this->items)) {
            $found = $this->fetchAll(
                "SELECT p.is_manual, c.category_name, c.post_to_sql
                    FROM Product p
                    LEFT JOIN Product_Categories c ON c.id = p.category AND c.company = p.company
                    WHERE p.product_code = ? AND p.company = ? AND p.status = '0' LIMIT 1",
                'si', [$itemCode, $companyId]
            );
            $this->items[$key] = $found[0] ?? null;
        }
        return $this->items[$key];
    }

    private function sqlLocationCodes($companyId) {
        if (!isset($this->sqlLocations[$companyId])) {
            $locationService = new LocationService($this->db, $this->username);
            $this->sqlLocations[$companyId] = array_column($locationService->getSqlLocations($companyId), 'location_code');
        }
        return $this->sqlLocations[$companyId];
    }
}
?>
