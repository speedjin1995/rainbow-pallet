<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/SqlSetupService.php';

class SupplierService extends BaseService {

    public function filter($post) {
        $start      = $post['start'];
        $length     = $post['length'];
        $draw       = $post['draw'];
        $columnName = $post['columns'][$post['order'][0]['column']]['data'] ?? 'supplier_code';
        $sortOrder  = $post['order'][0]['dir'] ?? 'asc';
        // company_name is a computed column (not a real DB column), sort by company instead
        if ($columnName === 'company_name') $columnName = 'company';
        $search     = mysqli_real_escape_string($this->db, $post['search']['value']);
        $companyId  = isset($post['companyId']) ? intval($post['companyId']) : 0;
        $supplierCode = isset($post['supplierCode']) ? mysqli_real_escape_string($this->db, $post['supplierCode']) : '';
        $supplierName = isset($post['supplierName']) ? mysqli_real_escape_string($this->db, $post['supplierName']) : '';

        $q = '';
        if ($search !== '') {
            $q = " AND (name LIKE '%{$search}%' OR company_reg_no LIKE '%{$search}%' OR supplier_code LIKE '%{$search}%')";
        }
        if ($companyId > 0) {
            $q .= " AND company={$companyId}";
        }
        if ($supplierCode !== '') {
            $q .= " AND supplier_code LIKE '%{$supplierCode}%'";
        }
        if ($supplierName !== '') {
            $q .= " AND name LIKE '%{$supplierName}%'";
        }

        $totalRes = $this->db->query("SELECT COUNT(*) as c FROM Supplier");
        $totalRecords = $totalRes->fetch_assoc()['c'];

        $filteredRes = $this->db->query("SELECT COUNT(*) as c FROM Supplier WHERE status='0'{$q}");
        $totalFiltered = $filteredRes->fetch_assoc()['c'];

        $result = $this->db->query("SELECT * FROM Supplier WHERE status='0'{$q} ORDER BY is_manual DESC, {$columnName} {$sortOrder} LIMIT {$start},{$length}");

        $data = [];
        while ($row = $result->fetch_assoc()) {
            $company = searchCompanyById($row['company'], $this->db);
            $data[] = [
                'id'                  => $row['id'],
                'company'             => $row['company'],
                'company_name'        => $company ? $company['name'] : '',
                'supplier_code'       => $row['supplier_code'],
                'name'                => $row['name'],
                'company_reg_no'      => $row['company_reg_no'],
                'new_reg_no'          => $row['new_reg_no'],
                'address_line_1'      => $row['address_line_1'],
                'address_line_2'      => $row['address_line_2'],
                'address_line_3'      => $row['address_line_3'],
                'phone_no'            => $row['phone_no'],
                'fax_no'              => $row['fax_no'],
                'contact_name'        => $row['contact_name'],
                'ic_no'               => $row['ic_no'],
                'tin_no'              => $row['tin_no'],
                'account_no'          => $row['account_no'],
                'payment_term'        => $row['payment_term'],
                'payment_term_period' => $row['payment_term_period'],
                'status'              => $row['status'],
                'is_manual'           => $row['is_manual'],
            ];
        }

        return [
            'draw'                 => intval($draw),
            'iTotalRecords'        => $totalRecords,
            'iTotalDisplayRecords' => $totalFiltered,
            'aaData'               => $data,
        ];
    }

    public function get($id) {
        $stmt = $this->db->prepare("SELECT * FROM Supplier WHERE id=?");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row;
    }

    public function getListByCompany($companyId) {
        $stmt = $this->db->prepare("SELECT supplier_code, name FROM Supplier WHERE company = ? AND status = '0' ORDER BY name");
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

    public function save($f) {
        if ($this->isDuplicateCode($f['supplierCode'], $f['company'], $f['supplierId'])) {
            throw new Exception('Supplier code already exists');
        }

        if (!empty($f['supplierId'])) {
            $old = $this->get($f['supplierId']);
            
            $stmt = $this->db->prepare("UPDATE Supplier SET company=?, supplier_code=?, company_reg_no=?, new_reg_no=?, name=?, address_line_1=?, address_line_2=?, address_line_3=?, phone_no=?, fax_no=?, contact_name=?, ic_no=?, tin_no=?, payment_term=?, payment_term_period=?, account_no=?, is_manual='N', modified_by=? WHERE id=?");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('ssssssssssssssssss', $f['company'], $f['supplierCode'], $f['companyRegNo'], $f['newRegNo'], $f['companyName'], $f['addressLine1'], $f['addressLine2'], $f['addressLine3'], $f['phoneNo'], $f['faxNo'], $f['contactName'], $f['icNo'], $f['tinNo'], $f['paymentTerm'], $f['paymentTermPeriod'], $f['accountNo'], $this->username, $f['supplierId']);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();

            if ($old['supplier_code'] !== $f['supplierCode']) {
                $this->updateMasterDataCodeValue($old['supplier_code'], $f['supplierCode'], 'Supplier', $old['company']);
            }
            if ($old['name'] !== $f['companyName']) {
                $this->updateMasterDataNameValue($old['name'], $f['companyName'], 'Supplier', $old['company']);
            }
        } else {
            $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, company_reg_no, new_reg_no, name, address_line_1, address_line_2, address_line_3, phone_no, fax_no, contact_name, ic_no, tin_no, payment_term, payment_term_period, account_no, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('ssssssssssssssssss', $f['company'], $f['supplierCode'], $f['companyRegNo'], $f['newRegNo'], $f['companyName'], $f['addressLine1'], $f['addressLine2'], $f['addressLine3'], $f['phoneNo'], $f['faxNo'], $f['contactName'], $f['icNo'], $f['tinNo'], $f['paymentTerm'], $f['paymentTermPeriod'], $f['accountNo'], $this->username, $this->username);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();
        }
    }

    public function delete($id, $isMulti) {
        if ($isMulti) {
            $ids = is_array($id) ? implode(',', array_map('intval', $id)) : $id;
            $stmt = $this->db->prepare("UPDATE Supplier SET status='1' WHERE id IN ({$ids})");
        } else {
            $stmt = $this->db->prepare("UPDATE Supplier SET status='1' WHERE id=?");
            $stmt->bind_param('s', $id);
        }
        if (!$stmt) throw new Exception($this->db->error);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();
    }

    public function upload($data, $companyId) {
        $errors = [];
        $status = '0';
        $company = $companyId;

        foreach ($data as $index => $row) {
            $code     = !empty($row['Code']) ? trim($row['Code']) : '';
            $name      = !empty($row['Name']) ? trim($row['Name']) : '';
            $regNo     = !empty($row['RegNo']) ? trim($row['RegNo']) : '';
            $newRegNo  = !empty($row['NewRegNo']) ? trim($row['NewRegNo']) : '';
            $addr1     = !empty($row['Addr1']) ? $row['Addr1'] : '';
            $addr2     = !empty($row['Addr2']) ? $row['Addr2'] : '';
            $addr3     = !empty($row['Addr3']) ? $row['Addr3'] : '';
            $addr4     = !empty($row['Addr4']) ? $row['Addr4'] : '';
            $phone     = !empty($row['Tel']) ? $row['Tel'] : '';
            $fax       = !empty($row['Fax']) ? $row['Fax'] : '';
            $contact   = !empty($row['ContactName']) ? $row['ContactName'] : '';
            $icNo      = !empty($row['ICNo']) ? $row['ICNo'] : '';
            $tinNo     = !empty($row['TinNo']) ? $row['TinNo'] : '';
            $accountNo = !empty($row['AccountNo']) ? $row['AccountNo'] : '';
            $paymentTerm = !empty($row['PaymentTerm']) ? $row['PaymentTerm'] : '';
            $paymentTermPeriod = !empty($row['PaymentTermPeriod']) ? $row['PaymentTermPeriod'] : '';

            $rowNum = $index + 2;

            if (empty($code)) {
                continue;
            }

            $chk = $this->db->prepare("SELECT id FROM Supplier WHERE supplier_code=? AND company=? AND status=?");
            $chk->bind_param('sss', $code, $company, $status);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!empty($exists)) {
                $errors[] = "Row {$rowNum}: Supplier '{$name}' already exist in master data.";
                continue;
            }

            $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, company_reg_no, new_reg_no, name, address_line_1, address_line_2, address_line_3, address_line_4, phone_no, fax_no, contact_name, ic_no, tin_no, account_no, payment_term, payment_term_period, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssssssssssssssss', $company, $code, $regNo, $newRegNo, $name, $addr1, $addr2, $addr3, $addr4, $phone, $fax, $contact, $icNo, $tinNo, $accountNo, $paymentTerm, $paymentTermPeriod, $this->username, $this->username);
            $stmt->execute();
            $stmt->close();
        }

        return $errors;
    }

    /**
     * Auto register supplier from manual input, within the given company
     * @return array|null ['supplier_code' => code, 'name' => name], or null when the name / company is blank
     */
    public function autoRegisterSupplier($supplierName, $companyId) {
        if ($this->isBlankValue($supplierName) || $this->isInvalidCompanyId($companyId)) {
            return null;
        }
        $supplierName = trim($supplierName);
        $companyId = (int) $companyId;

        // Reuse the company's existing supplier with this name
        $stmt = $this->db->prepare("SELECT supplier_code FROM Supplier WHERE name=? AND company=? AND status='0'");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('si', $supplierName, $companyId);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            return ['supplier_code' => $row['supplier_code'], 'name' => $supplierName];
        }

        $supplierCode = 'S' . date('ymdHis') . rand(100, 999);
        $isManual = 'Y';

        $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, name, is_manual, created_by) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('issss', $companyId, $supplierCode, $supplierName, $isManual, $this->username);
        if (!$stmt->execute()) throw new Exception($stmt->error);
        $stmt->close();

        return ['supplier_code' => $supplierCode, 'name' => $supplierName];
    }

    /**
     * Pull suppliers of the company from SQL Account (GET {url}/suppliers) and add or update them by supplier code.
     * Logged to Api_Log as PullSupplier.
     * @return array ['status' => 'success'|'failed', 'message' => ...]
     */
    public function pullFromSql($companyId) {
        $companyId = (int) $companyId;
        $sqlSetupService = new SqlSetupService($this->db, $this->username);
        try {
            $login = $sqlSetupService->getLogin($companyId);
        } catch (Exception $e) {
            // Decrypt errors name the key path - keep them in the server log
            error_log('Supplier SQL login: ' . $e->getMessage());
            throw new Exception('Something went wrong');
        }
        if ($login === null) {
            throw new Exception('Please set up the SQL Configuration of this company first');
        }

        set_time_limit(400);
        $url = $login['url'] . '/suppliers';
        $services = 'PullSupplier';

        // A GET has no body - record which company was pulled
        $company = searchCompanyById($companyId, $this->db);
        $requests = json_encode(['company_id' => $companyId, 'company_name' => $company['name'] ?? ''], JSON_UNESCAPED_UNICODE);

        $stmtL = $this->db->prepare("INSERT INTO Api_Log (services, method, url, request, request_datetime) VALUES (?, 'GET', ?, ?, NOW())");
        $stmtL->bind_param('sss', $services, $url, $requests);
        $stmtL->execute();
        $logId = $stmtL->insert_id;
        $stmtL->close();

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        // SQL login goes in headers, so it never lands in Api_Log
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'X-SQL-Username: ' . $login['username'],
            'X-SQL-Password: ' . $login['password'],
            'X-SQL-Database: ' . $login['database'],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        $responseData = json_decode((string) $response, true);

        // The API call can outlive the DB connection - reconnect before writing
        $this->ensureConnection();

        if ($httpCode !== 200 || ($responseData['status'] ?? '') !== 'success' || empty($responseData['data'])) {
            $result = [
                'status'  => 'failed',
                'message' => $responseData['message'] ?? ($err !== '' ? 'Failed to connect to SQL' : 'No suppliers received from SQL'),
            ];
        } else {
            try {
                $this->db->begin_transaction();
                $counts = $this->upsertSqlSuppliers($responseData['data'], $companyId);
                $this->db->commit();
                $result = [
                    'status'  => 'success',
                    'message' => 'Pulled ' . ($counts['added'] + $counts['updated']) . ' suppliers (' . $counts['added'] . ' added, ' . $counts['updated'] . ' updated)',
                ];
            } catch (Exception $e) {
                $this->db->rollback();
                error_log('Supplier pull from SQL: ' . $e->getMessage());
                $result = ['status' => 'failed', 'message' => 'Failed to save suppliers'];
                $err = $result['message'];
            }
        }

        // Log SQL's own response; status goes first because the API Log screen reads SUCCESS/FAILED from the start of the text
        if (is_array($responseData)) {
            $responseToLog = json_encode(['status' => $result['status']] + $responseData, JSON_UNESCAPED_UNICODE);
        } else {
            $responseToLog = (string) $response;
        }
        $stmtU = $this->db->prepare("UPDATE Api_Log SET response = ?, status_code = ?, error_message = ?, response_datetime = NOW() WHERE id = ?");
        $stmtU->bind_param('sisi', $responseToLog, $httpCode, $err, $logId);
        $stmtU->execute();
        $stmtU->close();

        return $result;
    }

    /**
     * Add or update SQL Account suppliers in the company. SQL returns one row per branch, billing branch first - the first row per code is used.
     * @return array ['added' => n, 'updated' => n]
     */
    private function upsertSqlSuppliers($rows, $companyId) {
        $added = 0;
        $updated = 0;
        $seen = [];

        foreach ($rows as $row) {
            $code = trim((string) ($row['CODE'] ?? ''));
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;

            $name    = trim((string) ($row['COMPANYNAME'] ?? ''));
            if ($name === '') {
                continue;
            }
            $addr1   = (string) ($row['ADDRESS1'] ?? '');
            $addr2   = (string) ($row['ADDRESS2'] ?? '');
            $addr3   = (string) ($row['ADDRESS3'] ?? '');
            $phone   = (string) ($row['PHONE1'] ?? '');
            $fax     = (string) ($row['FAX1'] ?? '');
            $contact = (string) ($row['ATTENTION'] ?? '');

            $stmt = $this->db->prepare("SELECT id, name FROM Supplier WHERE supplier_code=? AND company=? AND status='0'");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('si', $code, $companyId);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $existing = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($existing) {
                $stmt = $this->db->prepare("UPDATE Supplier SET name=?, address_line_1=?, address_line_2=?, address_line_3=?, phone_no=?, fax_no=?, contact_name=?, is_manual='N', modified_by=? WHERE id=?");
                if (!$stmt) throw new Exception($this->db->error);
                $stmt->bind_param('ssssssssi', $name, $addr1, $addr2, $addr3, $phone, $fax, $contact, $this->username, $existing['id']);
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $stmt->close();

                if ($existing['name'] !== $name) {
                    $this->updateMasterDataNameValue($existing['name'], $name, 'Supplier', $companyId);
                }
                $updated++;
            } else {
                $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, name, address_line_1, address_line_2, address_line_3, phone_no, fax_no, contact_name, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmt) throw new Exception($this->db->error);
                $stmt->bind_param('issssssssss', $companyId, $code, $name, $addr1, $addr2, $addr3, $phone, $fax, $contact, $this->username, $this->username);
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $stmt->close();
                $added++;
            }
        }

        return ['added' => $added, 'updated' => $updated];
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

    private function isDuplicateCode($code, $company, $excludeId = null) {
        // Duplicate check is scoped to the same company (<=> is null-safe)
        $sql = "SELECT id FROM Supplier WHERE supplier_code=? AND company <=> ? AND status='0'";
        if ($excludeId) {
            $sql .= " AND id != ?";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param('ssi', $code, $company, $excludeId);
        } else {
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param('ss', $code, $company);
        }
        $stmt->execute();
        $stmt->store_result();
        $isDuplicate = $stmt->num_rows > 0;
        $stmt->close();
        return $isDuplicate;
    }
}
?>
