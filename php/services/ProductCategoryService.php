<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/SqlSetupService.php';
require_once __DIR__ . '/Api/ApiService.php';

class ProductCategoryService extends BaseService {

    protected $table = 'Product_Categories';

    public function filter($post) {
        $draw = $post['draw'] ?? 1;
        $start = $post['start'] ?? 0;
        $length = $post['length'] ?? 10;
        $searchValue = isset($post['search']['value']) ? mysqli_real_escape_string($this->db, $post['search']['value']) : '';
        $companyId  = isset($post['companyId']) ? intval($post['companyId']) : 0;
        $categoryName = isset($post['categoryName']) ? mysqli_real_escape_string($this->db, $post['categoryName']) : '';

        $columnIndex = $post['order'][0]['column'] ?? 0;
        $columnName = $post['columns'][$columnIndex]['data'] ?? 'id';
        $columnSortOrder = $post['order'][0]['dir'] ?? 'asc';
        // company_name is a computed column (not a real DB column), sort by company instead
        if ($columnName === 'company_name') $columnName = 'company';

        // Total records
        $totalQuery = "SELECT COUNT(*) as total FROM {$this->table} WHERE status = 0";
        $totalResult = $this->db->query($totalQuery);
        $totalRecords = $totalResult->fetch_assoc()['total'];

        // Search filter
        $searchQuery = "";
        if ($searchValue != '') {
            $searchQuery = " AND (category_code LIKE '%{$searchValue}%' OR category_name LIKE '%{$searchValue}%' OR post_to_sql LIKE '%{$searchValue}%')";
        }
        if ($companyId > 0) {
            $searchQuery .= " AND company={$companyId}";
        }
        if ($categoryName !== '') {
            $searchQuery .= " AND category_name LIKE '%{$categoryName}%'";
        }

        // Filtered records
        $filteredQuery = "SELECT COUNT(*) as total FROM {$this->table} WHERE status = 0 {$searchQuery}";
        $filteredResult = $this->db->query($filteredQuery);
        $totalFiltered = $filteredResult->fetch_assoc()['total'];
        
        // Data
        $dataQuery = "SELECT id, company, category_code, category_name, sql_stock_group, is_manual,
            CASE WHEN post_to_sql = 'Y' THEN 'Yes' ELSE 'No' END AS post_to_sql,
            is_sales, is_purchase, is_local, is_port, is_misc, is_production, is_sawn_timber, status
            FROM {$this->table} WHERE status = 0 {$searchQuery} ORDER BY is_manual DESC, {$columnName} {$columnSortOrder} LIMIT {$start}, {$length}";
        $dataResult = $this->db->query($dataQuery);
        
        $data = [];
        while ($row = $dataResult->fetch_assoc()) {
            $company = searchCompanyById($row['company'], $this->db);
            $row['company_name'] = $company ? $company['name'] : '';
            $data[] = $row;
        }
        
        return [
            'draw' => intval($draw),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $totalFiltered,
            'data' => $data
        ];
    }

    public function get($id) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = ?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row;
    }

    public function getListByCompany($companyId) {
        $stmt = $this->db->prepare("SELECT id, category_name FROM {$this->table} WHERE company = ? AND status = '0' ORDER BY category_name");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('i', $companyId);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $result = $stmt->get_result();
        $list = [];
        while ($row = $result->fetch_assoc()) {
            $list[] = $row;
        }
        $stmt->close();
        return $list;
    }

    /**
     * Stock groups of the company's SQL Account (GET {url}/stock-groups), logged to Api_Log as PullStockGroup
     * @return array [['CODE' => ..., 'DESCRIPTION' => ...], ...]
     */
    public function getSqlStockGroups($companyId) {
        $companyId = (int) $companyId;
        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin($companyId);
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log('Stock group SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        $company  = searchCompanyById($companyId, $this->db);
        $api      = new ApiService($this->db, $this->username);
        $response = $api->get('PullStockGroup', $login['url'] . '/stock-groups', ['company_id' => $companyId, 'company_name' => $company['name'] ?? ''], $login, 60);
        // The API call can outlive the DB connection - ApiService reconnects, keep using its connection
        $this->db = $api->getConnection();

        $data = $response['data'];
        $ok = $response['httpCode'] === 200 && ($data['status'] ?? '') === 'success';
        $responseToLog = (string) $response['raw'];
        if (is_array($data)) {
            $responseToLog = json_encode(['status' => $ok ? 'success' : 'failed'] + $data, JSON_UNESCAPED_UNICODE);
        }
        $api->updateLog($response['logId'], $responseToLog, $response['httpCode'], $response['error']);

        if (!$ok) {
            throw new Exception('Failed to get the stock groups from SQL');
        }
        return (array) ($data['data'] ?? []);
    }

    /**
     * Sync categories from the SQL stock groups of the company. Every category pulled from SQL gets post_to_sql = 'Y'.
     */
    public function pullFromSql($companyId) {
        $companyId = (int) $companyId;
        $groups = $this->getSqlStockGroups($companyId);
        if (count($groups) === 0) {
            return ['status' => 'failed', 'message' => 'No stock groups received from SQL'];
        }

        try {
            $this->db->begin_transaction();
            $counts = $this->upsertSqlStockGroups($groups, $companyId);
            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollback();
            error_log('Category pull from SQL: ' . $e->getMessage());
            return ['status' => 'failed', 'message' => 'Failed to save categories'];
        }

        return [
            'status'  => 'success',
            'message' => 'Pulled ' . ($counts['added'] + $counts['updated'] + $counts['linked'] + $counts['skipped']) . ' stock groups (' . $counts['added'] . ' added, ' . $counts['updated'] . ' updated, ' . $counts['linked'] . ' linked, ' . $counts['skipped'] . ' skipped - unposted local changes)',
        ];
    }

    private function findActiveCategoryId($sql, $types, ...$params) {
        $stmt = $this->db->prepare($sql);
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return (int) $row['id'];
        }
        return 0;
    }

    private function upsertSqlStockGroups($groups, $companyId) {
        $counts = ['added' => 0, 'updated' => 0, 'linked' => 0, 'skipped' => 0];
        foreach ($groups as $group) {
            $code = trim((string) ($group['CODE'] ?? ''));
            if ($code === '') {
                continue;
            }
            $name = trim((string) ($group['DESCRIPTION'] ?? ''));
            if ($name === '') {
                $name = $code;
            }

            // 1. Already linked to this group: sync the name unless another category uses it
            $id = $this->findActiveCategoryId("SELECT id FROM {$this->table} WHERE company=? AND sql_stock_group=? AND status='0' ORDER BY id LIMIT 1", 'is', $companyId, $code);
            if ($id > 0) {
                // Unposted local changes (is_manual = 'Y') are kept, same as Customers
                if ($this->findActiveCategoryId("SELECT id FROM {$this->table} WHERE id=? AND is_manual='Y'", 'i', $id) > 0) {
                    $counts['skipped']++;
                    continue;
                }
                // Categories linked before category_code existed take the SQL code
                if ($this->isDuplicateName($name, $companyId, $id)) {
                    $stmt = $this->db->prepare("UPDATE {$this->table} SET category_code=COALESCE(NULLIF(category_code, ''), ?), post_to_sql='Y', is_manual='N', modified_by=? WHERE id=?");
                    if (!$stmt) throw new Exception($this->db->error);
                    $stmt->bind_param('ssi', $code, $this->username, $id);
                } else {
                    $stmt = $this->db->prepare("UPDATE {$this->table} SET category_code=COALESCE(NULLIF(category_code, ''), ?), category_name=?, post_to_sql='Y', is_manual='N', modified_by=? WHERE id=?");
                    if (!$stmt) throw new Exception($this->db->error);
                    $stmt->bind_param('sssi', $code, $name, $this->username, $id);
                }
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $stmt->close();
                $counts['updated']++;
                continue;
            }

            // 2. A local category without a group with the same code, else the same name: link it
            $unlinked = "SELECT id FROM {$this->table} WHERE company=? AND (sql_stock_group IS NULL OR sql_stock_group='') AND status='0'";
            $id = $this->findActiveCategoryId($unlinked . " AND category_code=? ORDER BY id LIMIT 1", 'is', $companyId, $code);
            if ($id <= 0) {
                $id = $this->findActiveCategoryId($unlinked . " AND category_name IN (?, ?) ORDER BY id LIMIT 1", 'iss', $companyId, $name, $code);
            }
            if ($id > 0) {
                // The local code follows SQL so the two never disagree
                $stmt = $this->db->prepare("UPDATE {$this->table} SET category_code=?, sql_stock_group=?, post_to_sql='Y', is_manual='N', modified_by=? WHERE id=?");
                if (!$stmt) throw new Exception($this->db->error);
                $stmt->bind_param('sssi', $code, $code, $this->username, $id);
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $stmt->close();
                $counts['linked']++;
                continue;
            }

            // 3. New category
            $stmt = $this->db->prepare("INSERT INTO {$this->table} (company, category_code, category_name, sql_stock_group, post_to_sql, is_manual, created_by) VALUES (?, ?, ?, ?, 'Y', 'N', ?)");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('issss', $companyId, $code, $name, $code, $this->username);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();
            $counts['added']++;
        }
        return $counts;
    }

    /**
     * Active categories to post: the given ids, or every unposted category (is_manual = 'Y') of the company when no id is given
     */
    public function getForSqlPost($ids, $companyId = 0) {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (count($ids) > 0) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->db->prepare("SELECT id, company, category_code, category_name, sql_stock_group, post_to_sql FROM {$this->table} WHERE id IN ($placeholders) AND status='0'");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        } else {
            $companyId = (int) $companyId;
            // Categories with Post to SQL off are never posted
            $stmt = $this->db->prepare("SELECT id, company, category_code, category_name, sql_stock_group, post_to_sql FROM {$this->table} WHERE company=? AND status='0' AND post_to_sql='Y' AND is_manual='Y'");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('i', $companyId);
        }
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $result = $stmt->get_result();
        $list = [];
        while ($row = $result->fetch_assoc()) {
            $list[] = $row;
        }
        $stmt->close();
        return $list;
    }

    /**
     * Create or update the SQL stock groups of the categories (POST {url}/stock-groups/batch), logged as PostStockGroupBatch.
     * @return array [category id => ['status' => ..., 'message' => ...]]
     */
    public function postManyToSql($categories, $companyId) {
        $companyId = (int) $companyId;
        $groups = [];
        $results = [];
        $sent = [];
        foreach ($categories as $category) {
            if (($category['post_to_sql'] ?? 'N') !== 'Y') {
                $results[(int) $category['id']] = ['status' => 'failed', 'message' => "Post to SQL is off for category {$category['category_name']}"];
                continue;
            }
            // A category without a group creates one with its own Category Code
            $code = trim((string) $category['sql_stock_group']);
            if ($code === '') {
                $code = trim((string) ($category['category_code'] ?? ''));
            }
            if ($code === '') {
                $results[(int) $category['id']] = ['status' => 'failed', 'message' => "Set the category code of {$category['category_name']} first"];
                continue;
            }
            $sent[] = $category;
            $groups[] = ['ref' => (int) $category['id'], 'code' => $code, 'data' => ['DESCRIPTION' => (string) $category['category_name']]];
        }
        if (count($groups) === 0) {
            return $results;
        }

        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin($companyId);
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log('Stock group SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        $api      = new ApiService($this->db, $this->username);
        $response = $api->post('PostStockGroupBatch', $login['url'] . '/stock-groups/batch', $groups, $login);
        // The API call can outlive the DB connection - ApiService reconnects, keep using its connection
        $this->db = $api->getConnection();

        $data = $response['data'];
        if ($response['httpCode'] === 200 && ($data['status'] ?? '') === 'success') {
            $byRef = [];
            foreach ((array) ($data['results'] ?? []) as $result) {
                $byRef[(int) ($result['ref'] ?? 0)] = $result;
            }
            foreach ($sent as $category) {
                $id = (int) $category['id'];
                $result = $byRef[$id] ?? null;
                if ($result === null) {
                    $results[$id] = ['status' => 'failed', 'message' => 'No result received from SQL'];
                } elseif (($result['status'] ?? '') !== 'success' || trim((string) ($result['code'] ?? '')) === '') {
                    $results[$id] = ['status' => 'failed', 'message' => $api->getSqlErrorText($result['reason'] ?? '')];
                } else {
                    $code = trim((string) $result['code']);
                    $stmt = $this->db->prepare("UPDATE {$this->table} SET sql_stock_group=?, post_to_sql='Y', is_manual='N', modified_by=? WHERE id=? AND company=?");
                    if (!$stmt) throw new Exception($this->db->error);
                    $stmt->bind_param('ssii', $code, $this->username, $id, $companyId);
                    if (!$stmt->execute()) throw new Exception($stmt->error);
                    $stmt->close();
                    $results[$id] = ['status' => 'success', 'message' => 'Posted'];
                }
            }
        } else {
            $message = $data['message'] ?? ($response['error'] !== '' ? 'Failed to connect to SQL' : 'Failed to post to SQL');
            foreach ($sent as $category) {
                $results[(int) $category['id']] = ['status' => 'failed', 'message' => $message];
            }
        }

        $failed = 0;
        foreach ($results as $result) {
            if ($result['status'] !== 'success') {
                $failed++;
            }
        }
        if (is_array($data)) {
            $responseToLog = json_encode(['status' => $failed === 0 ? 'success' : 'failed'] + $data, JSON_UNESCAPED_UNICODE);
        } else {
            $responseToLog = (string) $response['raw'];
        }
        $api->updateLog($response['logId'], $responseToLog, $response['httpCode'], $response['error']);

        return $results;
    }

    public function save($f) {
        if ($this->isDuplicateName($f['categoryName'], $f['company'], $f['id'])) {
            throw new Exception('Category name already exists');
        }

        $code = $this->normaliseCode($f['categoryCode'] ?? '');
        if (!empty($f['id'])) {
            // SQL cannot rename a stock group code, so a linked category keeps its code
            $linkedCode = $this->getLinkedCode($f['id']);
            if ($linkedCode !== null) {
                $code = $linkedCode;
            }
        }
        $codeError = $this->checkCode($code, $f['company'], $f['id']);
        if ($codeError !== '') {
            throw new Exception($codeError);
        }

        $isSales = in_array('Sales', $f['transactionStatus']) ? 'Y' : 'N';
        $isPurchase = in_array('Purchase', $f['transactionStatus']) ? 'Y' : 'N';
        $isLocal = in_array('Local', $f['transactionStatus']) ? 'Y' : 'N';
        $isPort = in_array('Port', $f['transactionStatus']) ? 'Y' : 'N';
        $isMisc = in_array('Misc', $f['transactionStatus']) ? 'Y' : 'N';
        $isProduction = in_array('Production', $f['transactionStatus']) ? 'Y' : 'N';
        $isSawnTimber = ($f['isSawnTimber'] ?? 'N') === 'Y' ? 'Y' : 'N';

        if (!empty($f['id'])) {
            $stmt = $this->db->prepare("UPDATE {$this->table} SET company=?, category_code=?, category_name=?, post_to_sql=?, is_sales=?, is_purchase=?, is_local=?, is_port=?, is_misc=?, is_production=?, is_sawn_timber=?, is_manual='Y', modified_by=? WHERE id=?");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('ssssssssssssi', $f['company'], $code, $f['categoryName'], $f['postToSql'], $isSales, $isPurchase, $isLocal, $isPort, $isMisc, $isProduction, $isSawnTimber, $this->username, $f['id']);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();
            return ['id' => $f['id']];
        } else {
            $stmt = $this->db->prepare("INSERT INTO {$this->table} (company, category_code, category_name, post_to_sql, is_sales, is_purchase, is_local, is_port, is_misc, is_production, is_sawn_timber, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('ssssssssssss', $f['company'], $code, $f['categoryName'], $f['postToSql'], $isSales, $isPurchase, $isLocal, $isPort, $isMisc, $isProduction, $isSawnTimber, $this->username);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $id = $stmt->insert_id;
            $stmt->close();
            return ['id' => $id];
        }
    }

    /**
     * Get active items still tied to the given categories, grouped by category,
     * together with the replacement categories (same company, excluding the ones being deleted)
     */
    public function getTiedItems($ids) {
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (empty($ids)) return [];

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT c.id, c.company, c.category_name, p.product_code, p.name
            FROM {$this->table} c
            JOIN Product p ON p.category = c.id AND p.status = '0'
            WHERE c.id IN ($placeholders)
            ORDER BY c.category_name, p.product_code");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $result = $stmt->get_result();

        $categories = [];
        while ($row = $result->fetch_assoc()) {
            if (!isset($categories[$row['id']])) {
                $categories[$row['id']] = [
                    'id'            => $row['id'],
                    'company'       => $row['company'],
                    'category_name' => $row['category_name'],
                    'items'         => [],
                ];
            }
            $categories[$row['id']]['items'][] = ['product_code' => $row['product_code'], 'name' => $row['name']];
        }
        $stmt->close();

        // Replacement options per company, excluding categories being deleted
        $optionsByCompany = [];
        foreach ($categories as $catId => $category) {
            $companyId = intval($category['company']);
            if (!isset($optionsByCompany[$companyId])) {
                $optionsByCompany[$companyId] = array_values(array_filter($this->getListByCompany($companyId), function ($option) use ($ids) {
                    return !in_array(intval($option['id']), $ids);
                }));
            }
            $categories[$catId]['options'] = $optionsByCompany[$companyId];
        }

        return array_values($categories);
    }

    /**
     * Move active items from the deleted categories to their selected replacement category
     */
    private function reassignItems($ids, $reassign) {
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        $reassign = is_array($reassign) ? $reassign : [];

        foreach ($this->getTiedItems($ids) as $category) {
            $newId = intval($reassign[$category['id']] ?? 0);
            if ($newId <= 0) {
                throw new Exception("Please select a new category for items under '{$category['category_name']}'");
            }

            // Replacement must be active, in the same company and not one of the categories being deleted
            $newCategory = $this->get($newId);
            if (empty($newCategory) || $newCategory['status'] != '0' || in_array($newId, $ids)
                || $newCategory['company'] != $category['company']) {
                throw new Exception("Invalid new category selected for '{$category['category_name']}'");
            }

            $stmt = $this->db->prepare("UPDATE Product SET category=?, modified_by=? WHERE category=? AND status='0'");
            if (!$stmt) throw new Exception($this->db->error);
            $categoryId = intval($category['id']);
            $stmt->bind_param('isi', $newId, $this->username, $categoryId);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();
        }
    }

    public function delete($id, $type = null, $reassign = []) {
        // Items tied to the categories must be moved to another category before deleting
        $this->reassignItems($id, $reassign);

        if ($type === 'MULTI' && is_array($id)) {
            $placeholders = implode(',', array_fill(0, count($id), '?'));
            $stmt = $this->db->prepare("UPDATE {$this->table} SET status=1, modified_by=? WHERE id IN ($placeholders)");
            if (!$stmt) throw new Exception($this->db->error);
            $types = 's' . str_repeat('i', count($id));
            $params = array_merge([$this->username], $id);
            $stmt->bind_param($types, ...$params);
        } else {
            $stmt = $this->db->prepare("UPDATE {$this->table} SET status=1, modified_by=? WHERE id=?");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('si', $this->username, $id);
        }
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();
    }

    public function reactivate($id) {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET status=0, modified_by=? WHERE id=?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('si', $this->username, $id);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();
    }

    public function upload($data, $companyId) {
        $errors = [];
        $company = $companyId;

        foreach ($data as $index => $row) {
            $rowNum = $index + 2;

            $categoryName = isset($row['CategoryName']) ? trim($row['CategoryName']) : null;
            $postToSql = isset($row['PostToSQL']) ? trim($row['PostToSQL']) : null;

            if (empty($categoryName)) {
                continue;
            }

            // Validate and format post to sql value
            if (in_array($postToSql, ['Yes', 'Y'])) {
                $postToSql = 'Y';
            } elseif (in_array($postToSql, ['No', 'N'])) {
                $postToSql = 'N';
            } else {
                $errors[] = "Row {$rowNum}: Post to SQL must be 'Yes' or 'No'";
                continue;
            }
            
            $categoryCode = $this->normaliseCode($row['CategoryCode'] ?? '');
            $codeError = $this->checkCode($categoryCode, $company);
            if ($codeError !== '') {
                $errors[] = "Row {$rowNum}: {$codeError}";
                continue;
            }

            // Check duplicate (scoped to the same company)
            if ($this->isDuplicateName($categoryName, $company)) {
                $errors[] = "Row {$rowNum}: Category Name '{$categoryName}' already exists";
                continue;
            }

            $stmt = $this->db->prepare("INSERT INTO {$this->table} (company, category_code, category_name, post_to_sql, created_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('sssss', $company, $categoryCode, $categoryName, $postToSql, $this->username);
            $stmt->execute();
            $stmt->close();
        }
        
        return $errors;
    }

    private function normaliseCode($code) {
        return mb_strtoupper(trim((string) $code));
    }

    // The code becomes the SQL stock group code, which SQL silently cuts at 20 characters
    private function checkCode($code, $company, $excludeId = null) {
        if ($code === '') {
            return 'Category code is required';
        }
        if (mb_strlen($code) > 20) {
            return 'Category code must be 20 characters or less';
        }
        $sql = "SELECT id FROM {$this->table} WHERE category_code=? AND company <=> ? AND status='0'";
        $types = 'ss';
        $params = [$code, $company];
        if ($excludeId) {
            $sql .= " AND id != ?";
            $types .= 'i';
            $params[] = (int) $excludeId;
        }
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            throw new Exception($this->db->error);
        }
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $stmt->store_result();
        $isDuplicate = $stmt->num_rows > 0;
        $stmt->close();
        if ($isDuplicate) {
            return "Category code {$code} already exists";
        }
        return '';
    }

    // The stored code of a category linked to SQL, null when it is not linked yet
    private function getLinkedCode($id) {
        $id = (int) $id;
        $stmt = $this->db->prepare("SELECT category_code, sql_stock_group FROM {$this->table} WHERE id=?");
        if (!$stmt) {
            throw new Exception($this->db->error);
        }
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || trim((string) $row['sql_stock_group']) === '') {
            return null;
        }
        $code = trim((string) $row['category_code']);
        if ($code === '') {
            $code = mb_substr(trim((string) $row['sql_stock_group']), 0, 20);
        }
        return $code;
    }

    private function isDuplicateName($name, $company, $excludeId = null) {
        // Duplicate check is scoped to the same company (<=> is null-safe)
        $sql = "SELECT id FROM {$this->table} WHERE category_name=? AND company <=> ? AND status='0'";
        if ($excludeId) {
            $sql .= " AND id != ?";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param('ssi', $name, $company, $excludeId);
        } else {
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param('ss', $name, $company);
        }
        $stmt->execute();
        $stmt->store_result();
        $isDuplicate = $stmt->num_rows > 0;
        $stmt->close();
        return $isDuplicate;
    }
}
?>
