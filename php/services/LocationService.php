<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/SqlSetupService.php';
require_once __DIR__ . '/Api/ApiService.php';

class LocationService extends BaseService {

    protected $table = 'Location';

    /**
     * Get all locations (for DataTables)
     */
    public function getAll($post) {
        $draw = $post['draw'] ?? 1;
        $start = $post['start'] ?? 0;
        $length = $post['length'] ?? 10;
        $searchValue = isset($post['search']['value']) ? mysqli_real_escape_string($this->db, $post['search']['value']) : '';
        $companyId  = isset($post['companyId']) ? intval($post['companyId']) : 0;
        $locationCode = isset($post['locationCode']) ? mysqli_real_escape_string($this->db, $post['locationCode']) : '';
        $locationName = isset($post['locationName']) ? mysqli_real_escape_string($this->db, $post['locationName']) : '';

        $columnIndex = $post['order'][0]['column'] ?? 0;
        $columnName = $post['columns'][$columnIndex]['data'] ?? 'id';
        $columnSortOrder = $post['order'][0]['dir'] ?? 'asc';

        // Total records
        $totalResult = $this->db->query("SELECT COUNT(*) as total FROM {$this->table} WHERE status = '0'");
        $totalRecords = $totalResult->fetch_assoc()['total'];

        // Search filter
        $searchQuery = "";
        if ($searchValue != '') {
            $searchQuery = " AND (cust.location_code LIKE '%{$searchValue}%' OR cust.location_name LIKE '%{$searchValue}%' OR pl.name LIKE '%{$searchValue}%')";
        }
        if ($companyId > 0) {
            $searchQuery .= " AND cust.company={$companyId}";
        }
        if ($locationCode !== '') {
            $searchQuery .= " AND cust.location_code LIKE '%{$locationCode}%'";
        }
        if ($locationName !== '') {
            $searchQuery .= " AND cust.location_name LIKE '%{$locationName}%'";
        }

        // Filtered records
        $filteredResult = $this->db->query("SELECT COUNT(*) as total FROM {$this->table} cust LEFT JOIN Plant pl ON cust.plant_id = pl.id WHERE cust.status = '0' {$searchQuery}");
        $totalFiltered = $filteredResult->fetch_assoc()['total'];

        // Order by (company_name/plant are computed columns, not real DB columns)
        if ($columnName === 'plant') {
            $orderBy = "pl.name {$columnSortOrder}";
        } elseif ($columnName === 'company_name') {
            $orderBy = "cust.company {$columnSortOrder}";
        } else {
            $orderBy = "cust.{$columnName} {$columnSortOrder}";
        }

        // Data
        $dataResult = $this->db->query("SELECT cust.*, pl.name as plant FROM {$this->table} cust LEFT JOIN Plant pl ON cust.plant_id = pl.id WHERE cust.status = '0' {$searchQuery} ORDER BY cust.is_manual DESC, {$orderBy} LIMIT {$start}, {$length}");

        $data = [];
        while ($row = $dataResult->fetch_assoc()) {
            $company = searchCompanyById($row['company'], $this->db);
            $data[] = [
                'id'             => $row['id'],
                'company'        => $row['company'],
                'company_name'   => $company ? $company['name'] : '',
                'location_code'  => $row['location_code'],
                'location_name'  => $row['location_name'],
                'weighing_count' => $row['weighing_count'],
                'plant'          => $row['plant'] ?? '',
                'plant_id'       => $row['plant_id'],
                'is_manual'      => $row['is_manual'],
                'status'         => $row['status'] == '0' ? 'active' : 'inactive'
            ];
        }

        return [
            'draw'                  => intval($draw),
            'iTotalRecords'         => $totalRecords,
            'iTotalDisplayRecords'  => $totalFiltered,
            'aaData'                => $data
        ];
    }

    /**
     * Create new location (with Port row)
     */
    public function create($post) {
        $company       = isset($post['company']) && $post['company'] !== '' ? trim($post['company']) : null;
        $locationCode  = trim($post['locationCode']);
        $locationName  = trim($post['locationName']);
        $plant         = trim($post['plant']);
        $weighingCount = isset($post['weighingCount']) && $post['weighingCount'] !== '' ? trim($post['weighingCount']) : '2';

        // SQL Account keeps only 20 characters of a location code
        if (mb_strlen($locationCode) > 20) {
            throw new Exception('Location code must be 20 characters or less');
        }
        if ($this->isDuplicate('location_code', $locationCode, $company)) {
            throw new Exception('Location code already exists');
        }

        $this->db->begin_transaction();

        // Insert Location
        $stmt = $this->db->prepare("INSERT INTO {$this->table} (company, location_code, location_name, plant_id, weighing_count) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('sssss', $company, $locationCode, $locationName, $plant, $weighingCount);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $newId = $stmt->insert_id;
        $stmt->close();

        $this->createPort($newId);

        $this->db->commit();

        return ['id' => $newId];
    }

    /**
     * Give a location its own weighbridge port setup (copy of the default one)
     */
    private function createPort($locationId) {
        // Insert Port (copy from default)
        $portStmt = $this->db->prepare("INSERT INTO Port (com_port, bits_per_second, data_bits, parity, stop_bits, indicator_id, indicator, weighbridge_id, weighind_id, created_by, modified_by) SELECT com_port, bits_per_second, data_bits, parity, stop_bits, indicator_id, indicator, weighbridge_id, ?, ?, modified_by FROM Port WHERE id = 1");
        if (!$portStmt) throw new Exception($this->db->error);
        $portStmt->bind_param('ss', $locationId, $this->username);
        if (!$portStmt->execute()) throw new Exception($portStmt->error);
        $portId = $portStmt->insert_id;
        $portStmt->close();

        // Link port_id to Location
        $linkStmt = $this->db->prepare("UPDATE {$this->table} SET port_id=? WHERE id=?");
        if (!$linkStmt) throw new Exception($this->db->error);
        $linkStmt->bind_param('ss', $portId, $locationId);
        if (!$linkStmt->execute()) throw new Exception($linkStmt->error);
        $linkStmt->close();
    }

    /**
     * Update existing location
     */
    public function update($post) {
        $id            = $post['id'];
        $company       = isset($post['company']) && $post['company'] !== '' ? trim($post['company']) : null;
        $locationCode  = trim($post['locationCode']);
        $locationName  = trim($post['locationName']);
        $plant         = trim($post['plant']);
        $weighingCount = isset($post['weighingCount']) && $post['weighingCount'] !== '' ? trim($post['weighingCount']) : '2';

        // SQL Account keeps only 20 characters of a location code
        if (mb_strlen($locationCode) > 20) {
            throw new Exception('Location code must be 20 characters or less');
        }
        if ($this->isDuplicate('location_code', $locationCode, $company, $id)) {
            throw new Exception('Location code already exists');
        }

        $this->db->begin_transaction();

        // A new code, name or company is a change not yet posted to SQL (is_manual is set first: it compares the old values)
        $stmt = $this->db->prepare("UPDATE {$this->table} SET is_manual=IF(location_code <=> ? AND company <=> ? AND BINARY location_name <=> BINARY ?, is_manual, 'Y'), company=?, location_code=?, location_name=?, plant_id=?, weighing_count=?, modified_by=? WHERE id=?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('ssssssssss', $locationCode, $company, $locationName, $company, $locationCode, $locationName, $plant, $weighingCount, $this->username, $id);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();

        // Locations pulled from SQL have no port setup until they are given a plant here
        $row = $this->get($id);
        if ($row && empty($row['port_id'])) {
            $this->createPort($id);
        }

        $this->db->commit();

        return ['id' => $id];
    }

    /**
     * Delete (soft delete) location
     */
    public function delete($id) {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET status=1 WHERE id=?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('s', $id);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();
    }

    /**
     * Get single location by ID (optionally with Port data)
     */
    public function get($id, $withPort = false) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id=?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) return null;

        if ($withPort) {
            $portStmt = $this->db->prepare("SELECT * FROM Port WHERE id=?");
            $portStmt->bind_param('s', $row['port_id']);
            $portStmt->execute();
            $port = $portStmt->get_result()->fetch_assoc();
            $portStmt->close();

            if ($port) {
                $row['port_id']         = $port['id'];
                $row['com_port']        = $port['com_port'];
                $row['bits_per_second'] = $port['bits_per_second'];
                $row['data_bits']       = $port['data_bits'];
                $row['parity']          = $port['parity'];
                $row['stop_bits']       = $port['stop_bits'];
                $row['indicator']       = $port['indicator'];
            }
        }

        return $row;
    }

    /**
     * Save port setup
     */
    public function savePortSetup($post) {
        $portId             = trim($post['id']);
        $indicator          = !empty($post['indicator'])          ? trim($post['indicator'])          : 'D2008';
        $serialPort         = !empty($post['serialPort'])         ? trim($post['serialPort'])         : 'COM3';
        $serialPortBaudRate = !empty($post['serialPortBaudRate']) ? trim($post['serialPortBaudRate']) : '2400';
        $serialPortDataBits = !empty($post['serialPortDataBits']) ? trim($post['serialPortDataBits']) : '7';
        $serialPortParity   = !empty($post['serialPortParity'])   ? trim($post['serialPortParity'])   : 'E';
        $serialPortStopBits = !empty($post['serialPortStopBits']) ? trim($post['serialPortStopBits']) : '1';

        $stmt = $this->db->prepare("UPDATE Port SET indicator=?, com_port=?, bits_per_second=?, data_bits=?, parity=?, stop_bits=? WHERE id=?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('sssssss', $indicator, $serialPort, $serialPortBaudRate, $serialPortDataBits, $serialPortParity, $serialPortStopBits, $portId);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();
    }

    /**
     * Active locations of the company that are in SQL Account (is_manual = 'N'), usable in a Stock Transfer
     */
    public function getSqlLocations($companyId) {
        $stmt = $this->db->prepare("SELECT location_code, location_name FROM {$this->table} WHERE company = ? AND status = '0' AND is_manual = 'N' ORDER BY location_code");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('i', $companyId);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $list;
    }

    public function getListByCompany($companyId) {
        $stmt = $this->db->prepare("SELECT id, location_code, location_name, plant_id FROM {$this->table} WHERE company = ? AND status = '0' ORDER BY location_name");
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
     * Pull locations of the company from SQL Account (GET {url}/locations) and add or update them by location code.
     * Logged to Api_Log as PullLocation.
     * @return array ['status' => 'success'|'failed', 'message' => ...]
     */
    public function pullFromSql($companyId) {
        $companyId = (int) $companyId;
        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin($companyId);
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log('Location SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        set_time_limit(400);

        // A GET has no body - record which company was pulled
        $company  = searchCompanyById($companyId, $this->db);
        $api      = new ApiService($this->db, $this->username);
        $response = $api->get('PullLocation', $login['url'] . '/locations', ['company_id' => $companyId, 'company_name' => $company['name'] ?? ''], $login, 300);
        // The API call can outlive the DB connection - ApiService reconnects, keep using its connection
        $this->db = $api->getConnection();

        $responseData = $response['data'];
        $err          = $response['error'];

        if ($response['httpCode'] !== 200 || ($responseData['status'] ?? '') !== 'success' || empty($responseData['data'])) {
            $result = [
                'status'  => 'failed',
                'message' => $responseData['message'] ?? ($err !== '' ? 'Failed to connect to SQL' : 'No locations received from SQL'),
            ];
        } else {
            try {
                $this->db->begin_transaction();
                $counts = $this->upsertSqlLocations($responseData['data'], $companyId);
                $this->db->commit();
                $message = 'Pulled ' . ($counts['added'] + $counts['updated'] + $counts['unchanged']) . ' locations (' . $counts['added'] . ' added, ' . $counts['updated'] . ' updated, ' . $counts['unchanged'] . ' unchanged)';
                if ($counts['skipped'] > 0) {
                    $message .= ', ' . $counts['skipped'] . ' skipped (local changes not posted)';
                }
                if ($counts['removed'] > 0) {
                    $message .= ', ' . $counts['removed'] . ' no longer in SQL (now manual)';
                }
                $result = ['status' => 'success', 'message' => $message];
            } catch (Exception $e) {
                $this->db->rollback();
                error_log('Location pull from SQL: ' . $e->getMessage());
                $result = ['status' => 'failed', 'message' => 'Failed to save locations'];
                $err = $result['message'];
            }
        }

        // Log SQL's own response; status goes first because the API Log screen reads SUCCESS/FAILED from the start of the text
        if (is_array($responseData)) {
            $responseToLog = json_encode(['status' => $result['status']] + $responseData, JSON_UNESCAPED_UNICODE);
        } else {
            $responseToLog = (string) $response['raw'];
        }
        $api->updateLog($response['logId'], $responseToLog, $response['httpCode'], $err);

        return $result;
    }

    /**
     * Add or update SQL Account locations in the company, matched by location code. is_manual = 'N' means the code is in SQL.
     * Locations with unposted local changes (is_manual = 'Y') keep their name; one that already equals SQL becomes in sync.
     * Only the name follows SQL: plant, port setup and weighing count belong to the weighbridge.
     * A location that was in SQL but is now gone or inactive there becomes manual, its weighbridge setup stays.
     * @return array ['added' => n, 'updated' => n, 'unchanged' => n, 'skipped' => n, 'removed' => n]
     */
    private function upsertSqlLocations($rows, $companyId) {
        $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'removed' => 0];

        $stmt = $this->db->prepare("SELECT id, location_code, location_name, is_manual FROM {$this->table} WHERE company=? AND status=0 ORDER BY id");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('i', $companyId);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $locals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $existingByCode = [];
        foreach ($locals as $local) {
            $key = strtoupper(trim($local['location_code']));
            if (!isset($existingByCode[$key])) {
                $existingByCode[$key] = $local;
            }
        }

        $stmtUpdate = $this->db->prepare("UPDATE {$this->table} SET location_name=?, is_manual='N', modified_by=? WHERE id=?");
        $stmtRemove = $this->db->prepare("UPDATE {$this->table} SET is_manual='Y', modified_by=? WHERE id=?");
        // No plant (the column defaults to 1), so a SQL-only location is not offered as a weighbridge at login
        $stmtInsert = $this->db->prepare("INSERT INTO {$this->table} (company, location_code, location_name, plant_id, is_manual, created_by, modified_by) VALUES (?, ?, ?, NULL, 'N', ?, ?)");
        if (!$stmtUpdate || !$stmtRemove || !$stmtInsert) throw new Exception($this->db->error);

        $seen = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['CODE'] ?? ''));
            $key  = strtoupper($code);
            $isInactive = in_array(strtoupper(trim((string) ($row['ISACTIVE'] ?? ''))), ['FALSE', 'F', '0'], true);
            if ($code === '' || isset($seen[$key]) || $isInactive) {
                continue;
            }
            $seen[$key] = true;

            $name = mb_substr(trim((string) ($row['DESCRIPTION'] ?? '')), 0, 100);
            if ($name === '') {
                $name = $code;
            }

            if (!isset($existingByCode[$key])) {
                $stmtInsert->bind_param('issss', $companyId, $code, $name, $this->username, $this->username);
                if (!$stmtInsert->execute()) throw new Exception($stmtInsert->error);
                $counts['added']++;
                continue;
            }

            $local = $existingByCode[$key];
            if ($local['is_manual'] === 'N' && $local['location_name'] === $name) {
                $counts['unchanged']++;
                continue;
            }
            if ($local['is_manual'] === 'Y' && $local['location_name'] !== $name) {
                // Local changes not posted to SQL yet - do not overwrite them
                $counts['skipped']++;
                continue;
            }
            $stmtUpdate->bind_param('ssi', $name, $this->username, $local['id']);
            if (!$stmtUpdate->execute()) throw new Exception($stmtUpdate->error);
            $counts['updated']++;
        }

        // Nothing usable in the response: leave the locations as they are
        if (empty($seen)) {
            throw new Exception('No active location code in the SQL response');
        }

        foreach ($locals as $local) {
            if ($local['is_manual'] === 'N' && !isset($seen[strtoupper(trim($local['location_code']))])) {
                $stmtRemove->bind_param('si', $this->username, $local['id']);
                if (!$stmtRemove->execute()) throw new Exception($stmtRemove->error);
                $counts['removed']++;
            }
        }

        $stmtUpdate->close();
        $stmtRemove->close();
        $stmtInsert->close();
        return $counts;
    }

    /**
     * Active locations to post to SQL Account
     */
    public function getForSqlPost($ids) {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (count($ids) === 0) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT id, company, location_code, location_name FROM {$this->table} WHERE id IN ($placeholders) AND status='0'");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $list;
    }

    /**
     * Active locations not yet in SQL (is_manual = 'Y'), same filters as the list. $companyId 0 means every company.
     */
    public function getUnpostedForSqlPost($companyId, $locationCode, $locationName) {
        $sql = "SELECT id, company, location_code, location_name FROM {$this->table} WHERE status='0' AND is_manual='Y'";
        $types = '';
        $args = [];
        if ($companyId > 0) {
            $sql .= " AND company=?";
            $types .= 'i';
            $args[] = $companyId;
        }
        if ($locationCode !== '') {
            $sql .= " AND location_code LIKE ?";
            $types .= 's';
            $args[] = '%' . $locationCode . '%';
        }
        if ($locationName !== '') {
            $sql .= " AND location_name LIKE ?";
            $types .= 's';
            $args[] = '%' . $locationName . '%';
        }
        $sql .= " ORDER BY id";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) throw new Exception($this->db->error);
        if ($types !== '') {
            $stmt->bind_param($types, ...$args);
        }
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $list;
    }

    /**
     * Create or update the locations in SQL (POST {url}/locations/batch), logged as PostLocationBatch.
     * Each posted location is marked as in SQL (is_manual = 'N').
     * @return array [location id => ['status' => ..., 'message' => ...]]
     */
    public function postManyToSql($locations, $companyId) {
        $companyId = (int) $companyId;
        if ($companyId <= 0) {
            throw new Exception('Set the company of this location first');
        }

        $entries = [];
        $results = [];
        $sent = [];
        foreach ($locations as $location) {
            $code = trim((string) $location['location_code']);
            if ($code === '') {
                $results[(int) $location['id']] = ['status' => 'failed', 'message' => "Set the location code of {$location['location_name']} first"];
                continue;
            }
            $sent[] = $location;
            $entries[] = ['ref' => (int) $location['id'], 'code' => $code, 'data' => ['DESCRIPTION' => (string) $location['location_name']]];
        }
        if (count($entries) === 0) {
            return $results;
        }

        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin($companyId);
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log('Location SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        $api      = new ApiService($this->db, $this->username);
        $response = $api->post('PostLocationBatch', $login['url'] . '/locations/batch', $entries, $login);
        // The API call can outlive the DB connection - ApiService reconnects, keep using its connection
        $this->db = $api->getConnection();

        $data = $response['data'];
        if ($response['httpCode'] === 200 && ($data['status'] ?? '') === 'success') {
            $byRef = [];
            foreach ((array) ($data['results'] ?? []) as $result) {
                $byRef[(int) ($result['ref'] ?? 0)] = $result;
            }
            foreach ($sent as $location) {
                $id = (int) $location['id'];
                $result = $byRef[$id] ?? null;
                if ($result === null) {
                    $results[$id] = ['status' => 'failed', 'message' => 'No result received from SQL'];
                } elseif (($result['status'] ?? '') !== 'success') {
                    $results[$id] = ['status' => 'failed', 'message' => $location['location_code'] . ': ' . $api->getSqlErrorText($result['reason'] ?? '')];
                } else {
                    $stmt = $this->db->prepare("UPDATE {$this->table} SET is_manual='N', modified_by=? WHERE id=? AND company=?");
                    if (!$stmt) throw new Exception($this->db->error);
                    $stmt->bind_param('sii', $this->username, $id, $companyId);
                    if (!$stmt->execute()) throw new Exception($stmt->error);
                    $stmt->close();
                    $results[$id] = ['status' => 'success', 'message' => 'Posted'];
                }
            }
        } else {
            $message = $data['message'] ?? ($response['error'] !== '' ? 'Failed to connect to SQL' : 'Failed to post to SQL');
            foreach ($sent as $location) {
                $results[(int) $location['id']] = ['status' => 'failed', 'message' => $message];
            }
        }

        $failed = 0;
        foreach ($results as $result) {
            if ($result['status'] !== 'success') {
                $failed++;
            }
        }
        // Status goes first because the API Log screen reads SUCCESS/FAILED from the start of the text
        if (is_array($data)) {
            $responseToLog = json_encode(['status' => $failed === 0 ? 'success' : 'failed'] + $data, JSON_UNESCAPED_UNICODE);
        } else {
            $responseToLog = (string) $response['raw'];
        }
        $api->updateLog($response['logId'], $responseToLog, $response['httpCode'], $response['error']);

        return $results;
    }

    /**
     * Check for duplicate value
     */
    private function isDuplicate($column, $value, $company, $excludeId = null) {
        // Duplicate check is scoped to the same company (<=> is null-safe)
        $query = "SELECT id FROM {$this->table} WHERE {$column} = ? AND company <=> ? AND status = 0";
        if ($excludeId) {
            $query .= " AND id != ?";
            $stmt = $this->db->prepare($query);
            $stmt->bind_param('ssi', $value, $company, $excludeId);
        } else {
            $stmt = $this->db->prepare($query);
            $stmt->bind_param('ss', $value, $company);
        }
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }
}
?>
