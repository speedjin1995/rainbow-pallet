<?php
require_once __DIR__ . '/BaseService.php';
require_once __DIR__ . '/../requires/lookup.php';
require_once __DIR__ . '/SqlSetupService.php';
require_once __DIR__ . '/Api/ApiService.php';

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

        $rows = $result->fetch_all(MYSQLI_ASSOC);

        // Latest SQL post queue entry of the suppliers on this page
        $queueBySupplier = [];
        if (count($rows) > 0) {
            $pageIds = implode(',', array_map('intval', array_column($rows, 'id')));
            $queueRes = $this->db->query("SELECT record_id, status, message FROM Sql_Post_Queue WHERE id IN (SELECT MAX(id) FROM Sql_Post_Queue WHERE module='Supplier' AND record_id IN ({$pageIds}) GROUP BY record_id)");
            if ($queueRes) {
                while ($queueRow = $queueRes->fetch_assoc()) {
                    $queueBySupplier[(int) $queueRow['record_id']] = $queueRow;
                }
            }
        }

        $data = [];
        $companyCache = [];
        foreach ($rows as $row) {
            if (!array_key_exists($row['company'], $companyCache)) {
                $companyCache[$row['company']] = searchCompanyById($row['company'], $this->db);
            }
            $company = $companyCache[$row['company']];
            $queue = $queueBySupplier[(int) $row['id']] ?? null;
            $queueStatus = '';
            $queueMessage = '';
            if ($queue && $queue['status'] !== 'DONE') {
                $queueStatus = $queue['status'];
                $queueMessage = (string) $queue['message'];
            }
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
                'address_line_4'      => $row['address_line_4'],
                'postcode'            => $row['postcode'],
                'city'                => $row['city'],
                'state'               => $row['state'],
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
                'sql_queue_status'    => $queueStatus,
                'sql_queue_message'   => $queueMessage,
            ];
        }

        return [
            'draw'                 => intval($draw),
            'iTotalRecords'        => $totalRecords,
            'iTotalDisplayRecords' => $totalFiltered,
            'aaData'               => $data,
        ];
    }

    /**
     * Ids of the active suppliers not yet in SQL (is_manual = 'Y'), same filters as the list.
     * $onlyCompany > 0 limits it to that company (users without view_all_companies).
     */
    public function getUnpostedIds($companyId, $supplierCode, $supplierName, $onlyCompany) {
        $sql = "SELECT id FROM Supplier WHERE status='0' AND is_manual='Y'";
        $types = '';
        $args = [];
        if ($onlyCompany > 0) {
            $companyId = $onlyCompany;
        }
        if ($companyId > 0) {
            $sql .= " AND company=?";
            $types .= 'i';
            $args[] = $companyId;
        }
        if ($supplierCode !== '') {
            $sql .= " AND supplier_code LIKE ?";
            $types .= 's';
            $args[] = '%' . $supplierCode . '%';
        }
        if ($supplierName !== '') {
            $sql .= " AND name LIKE ?";
            $types .= 's';
            $args[] = '%' . $supplierName . '%';
        }
        $sql .= " ORDER BY id";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            throw new Exception($this->db->error);
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$args);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        $stmt->close();
        return $ids;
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
            
            $stmt = $this->db->prepare("UPDATE Supplier SET company=?, supplier_code=?, company_reg_no=?, new_reg_no=?, name=?, address_line_1=?, address_line_2=?, address_line_3=?, address_line_4=?, postcode=?, city=?, state=?, country=?, phone_no=?, fax_no=?, mobile_no=?, phone_no_2=?, fax_no_2=?, contact_name=?, ic_no=?, tin_no=?, email=?, payment_term=?, payment_term_period=?, account_no=?, is_manual='Y', modified_by=? WHERE id=?");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('sssssssssssssssssssssssssss', $f['company'], $f['supplierCode'], $f['companyRegNo'], $f['newRegNo'], $f['companyName'], $f['addressLine1'], $f['addressLine2'], $f['addressLine3'], $f['addressLine4'], $f['postcode'], $f['city'], $f['state'], $f['country'], $f['phoneNo'], $f['faxNo'], $f['mobileNo'], $f['phoneNo2'], $f['faxNo2'], $f['contactName'], $f['icNo'], $f['tinNo'], $f['email'], $f['paymentTerm'], $f['paymentTermPeriod'], $f['accountNo'], $this->username, $f['supplierId']);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();

            if ($old['supplier_code'] !== $f['supplierCode']) {
                $this->updateMasterDataCodeValue($old['supplier_code'], $f['supplierCode'], 'Supplier', $old['company']);
            }
            if ($old['name'] !== $f['companyName']) {
                $this->updateMasterDataNameValue($old['name'], $f['companyName'], 'Supplier', $old['company']);
            }
        } else {
            $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, company_reg_no, new_reg_no, name, address_line_1, address_line_2, address_line_3, address_line_4, postcode, city, state, country, phone_no, fax_no, mobile_no, phone_no_2, fax_no_2, contact_name, ic_no, tin_no, email, payment_term, payment_term_period, account_no, is_manual, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Y', ?, ?)");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('sssssssssssssssssssssssssss', $f['company'], $f['supplierCode'], $f['companyRegNo'], $f['newRegNo'], $f['companyName'], $f['addressLine1'], $f['addressLine2'], $f['addressLine3'], $f['addressLine4'], $f['postcode'], $f['city'], $f['state'], $f['country'], $f['phoneNo'], $f['faxNo'], $f['mobileNo'], $f['phoneNo2'], $f['faxNo2'], $f['contactName'], $f['icNo'], $f['tinNo'], $f['email'], $f['paymentTerm'], $f['paymentTermPeriod'], $f['accountNo'], $this->username, $this->username);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();
        }
    }

    public function delete($id, $isMulti) {
        if ($isMulti) {
            $ids = is_array($id) ? implode(',', array_map('intval', $id)) : $id;
            // modified_by is the audit trigger's action_by, so it must be set
            $stmt = $this->db->prepare("UPDATE Supplier SET status='1', modified_by=? WHERE id IN ({$ids})");
            if (!$stmt) {
                throw new Exception($this->db->error);
            }
            $stmt->bind_param('s', $this->username);
        } else {
            $stmt = $this->db->prepare("UPDATE Supplier SET status='1', modified_by=? WHERE id=?");
            if (!$stmt) {
                throw new Exception($this->db->error);
            }
            $stmt->bind_param('ss', $this->username, $id);
        }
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

            $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, company_reg_no, new_reg_no, name, address_line_1, address_line_2, address_line_3, address_line_4, phone_no, fax_no, contact_name, ic_no, tin_no, account_no, payment_term, payment_term_period, is_manual, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Y', ?, ?)");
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

        $stmt = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, name, is_manual, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param('isssss', $companyId, $supplierCode, $supplierName, $isManual, $this->username, $this->username);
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

        // A GET has no body - record which company was pulled
        $company  = searchCompanyById($companyId, $this->db);
        $api      = new ApiService($this->db, $this->username);
        $response = $api->get('PullSupplier', $url, ['company_id' => $companyId, 'company_name' => $company['name'] ?? ''], $login, 300);
        // The API call can outlive the DB connection - ApiService reconnects, keep using its connection
        $this->db = $api->getConnection();

        $responseData = $response['data'];
        $httpCode     = $response['httpCode'];
        $err          = $response['error'];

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
                $message = 'Pulled ' . ($counts['added'] + $counts['updated'] + $counts['unchanged']) . ' suppliers (' . $counts['added'] . ' added, ' . $counts['updated'] . ' updated, ' . $counts['unchanged'] . ' unchanged)';
                if ($counts['skipped'] > 0) {
                    $message .= ', ' . $counts['skipped'] . ' skipped (local changes not posted)';
                }
                if ($counts['conflicts'] > 0) {
                    $message .= ', ' . $counts['conflicts'] . ' skipped (code already used locally)';
                }
                $result = [
                    'status'  => 'success',
                    'message' => $message,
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
            $responseToLog = (string) $response['raw'];
        }
        $api->updateLog($response['logId'], $responseToLog, $httpCode, $err);

        return $result;
    }

    /**
     * Add or update SQL Account suppliers in the company. SQL returns one row per branch, billing branch first - the first row per code is used.
     * Suppliers whose SQL data is the same as the local one are left alone (no update, no log row).
     * Suppliers with unposted local changes (is_manual='Y') are skipped.
     * SQL suppliers whose code another local supplier already uses are not added (conflicts).
     * @return array ['added' => n, 'updated' => n, 'unchanged' => n, 'skipped' => n, 'conflicts' => n]
     */
    private function upsertSqlSuppliers($rows, $companyId) {
        $added = 0;
        $updated = 0;
        $unchanged = 0;
        $skipped = 0;
        $conflicts = 0;
        $seen = [];

        // Load the company's suppliers once instead of one query per row.
        // Matched by SQL code; suppliers pulled before sql_supplier_code existed fall back to supplier_code (same rule as postManyToSql)
        $existingByCode = [];
        $localCodes = [];
        $stmt = $this->db->prepare("SELECT * FROM Supplier WHERE company=? AND status='0' ORDER BY id");
        if (!$stmt) {
            throw new Exception($this->db->error);
        }
        $stmt->bind_param('i', $companyId);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $res = $stmt->get_result();
        $unlinked = [];
        while ($row = $res->fetch_assoc()) {
            $localCodes[$row['supplier_code']] = true;
            $key = trim((string) $row['sql_supplier_code']);
            if ($key === '') {
                $unlinked[] = $row;
            } elseif (!isset($existingByCode[$key])) {
                $existingByCode[$key] = $row;
            }
        }
        $stmt->close();
        // A supplier linked by SQL code wins over one that only has the same supplier_code
        foreach ($unlinked as $row) {
            if (!isset($existingByCode[$row['supplier_code']])) {
                $existingByCode[$row['supplier_code']] = $row;
            }
        }

        $stmtSqlCode = $this->db->prepare("UPDATE Supplier SET sql_supplier_code=? WHERE id=?");
        $stmtUpdate = $this->db->prepare("UPDATE Supplier SET name=?, company_reg_no=?, new_reg_no=?, address_line_1=?, address_line_2=?, address_line_3=?, address_line_4=?, postcode=?, city=?, state=?, country=?, phone_no=?, fax_no=?, mobile_no=?, phone_no_2=?, fax_no_2=?, contact_name=?, ic_no=?, tin_no=?, email=?, sql_supplier_code=?, payment_term=COALESCE(?, payment_term), payment_term_period=COALESCE(?, payment_term_period), is_manual='N', modified_by=? WHERE id=?");
        $stmtInsert = $this->db->prepare("INSERT INTO Supplier (company, supplier_code, name, company_reg_no, new_reg_no, address_line_1, address_line_2, address_line_3, address_line_4, postcode, city, state, country, phone_no, fax_no, mobile_no, phone_no_2, fax_no_2, contact_name, ic_no, tin_no, email, payment_term, payment_term_period, sql_supplier_code, created_by, modified_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmtSqlCode || !$stmtUpdate || !$stmtInsert) {
            throw new Exception($this->db->error);
        }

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
            $addr4   = (string) ($row['ADDRESS4'] ?? '');
            $postcode = (string) ($row['POSTCODE'] ?? '');
            $city     = (string) ($row['CITY'] ?? '');
            $state    = (string) ($row['STATE'] ?? '');
            $country  = (string) ($row['COUNTRY'] ?? '');
            $phone   = (string) ($row['PHONE1'] ?? '');
            $fax     = (string) ($row['FAX1'] ?? '');
            $mobile  = (string) ($row['MOBILE'] ?? '');
            $phone2  = (string) ($row['PHONE2'] ?? '');
            $fax2    = (string) ($row['FAX2'] ?? '');
            $contact = (string) ($row['ATTENTION'] ?? '');
            $regNo    = (string) ($row['BRN'] ?? '');
            $newRegNo = (string) ($row['BRN2'] ?? '');
            $icNo     = (string) ($row['IDNO'] ?? '');
            $tinNo    = (string) ($row['TIN'] ?? '');
            $email    = (string) ($row['EMAIL'] ?? '');
            // null = SQL's term is not one we can read: keep the local payment term
            $term     = $this->parseCreditTerm($row['CREDITTERM'] ?? '');
            $payTerm   = $term ? $term[0] : null;
            $payPeriod = $term ? $term[1] : null;

            $existing = $existingByCode[$code] ?? null;

            if ($existing && $existing['is_manual'] === 'Y') {
                // Local changes not posted to SQL yet - do not overwrite them, only remember the SQL code
                $stmtSqlCode->bind_param('si', $code, $existing['id']);
                if (!$stmtSqlCode->execute()) {
                    throw new Exception($stmtSqlCode->error);
                }
                $skipped++;
            } elseif ($existing) {
                $incoming = [
                    'name' => $name, 'company_reg_no' => $regNo, 'new_reg_no' => $newRegNo,
                    'address_line_1' => $addr1, 'address_line_2' => $addr2, 'address_line_3' => $addr3, 'address_line_4' => $addr4,
                    'postcode' => $postcode, 'city' => $city, 'state' => $state, 'country' => $country,
                    'phone_no' => $phone, 'fax_no' => $fax, 'mobile_no' => $mobile, 'phone_no_2' => $phone2, 'fax_no_2' => $fax2,
                    'contact_name' => $contact, 'ic_no' => $icNo, 'tin_no' => $tinNo, 'email' => $email, 'sql_supplier_code' => $code,
                ];
                if ($payTerm !== null) {
                    $incoming['payment_term'] = $payTerm;
                    $incoming['payment_term_period'] = $payPeriod;
                }
                $same = true;
                foreach ($incoming as $column => $value) {
                    if ((string) $existing[$column] !== (string) $value) {
                        $same = false;
                        break;
                    }
                }
                if ($same) {
                    $unchanged++;
                    continue;
                }

                $stmtUpdate->bind_param('ssssssssssssssssssssssssi', $name, $regNo, $newRegNo, $addr1, $addr2, $addr3, $addr4, $postcode, $city, $state, $country, $phone, $fax, $mobile, $phone2, $fax2, $contact, $icNo, $tinNo, $email, $code, $payTerm, $payPeriod, $this->username, $existing['id']);
                if (!$stmtUpdate->execute()) {
                    throw new Exception($stmtUpdate->error);
                }

                if ($existing['name'] !== $name) {
                    $this->updateMasterDataNameValue($existing['name'], $name, 'Supplier', $companyId);
                }
                $updated++;
            } elseif (isset($localCodes[$code])) {
                // Another local supplier already uses this code - do not add a second supplier with the same code
                $conflicts++;
            } else {
                $stmtInsert->bind_param('issssssssssssssssssssssssss', $companyId, $code, $name, $regNo, $newRegNo, $addr1, $addr2, $addr3, $addr4, $postcode, $city, $state, $country, $phone, $fax, $mobile, $phone2, $fax2, $contact, $icNo, $tinNo, $email, $payTerm, $payPeriod, $code, $this->username, $this->username);
                if (!$stmtInsert->execute()) {
                    throw new Exception($stmtInsert->error);
                }
                $added++;
            }
        }

        $stmtSqlCode->close();
        $stmtUpdate->close();
        $stmtInsert->close();

        return ['added' => $added, 'updated' => $updated, 'unchanged' => $unchanged, 'skipped' => $skipped, 'conflicts' => $conflicts];
    }

    /**
     * SQL Account credit term text -> [payment_term, payment_term_period] as the supplier form stores them.
     * "30 Days" -> ['Term', '30']; "C.O.D." / "Cash" / "0 Days" -> ['Cash', '']; anything else -> null.
     * shortcut: reads the term name, not SQL's day count; upgrade if a client uses custom term names.
     */
    private function parseCreditTerm($creditTerm) {
        $creditTerm = trim((string) $creditTerm);
        if (preg_match('/^(\d+)\s*days?$/i', $creditTerm, $match)) {
            if ((int) $match[1] === 0) {
                return ['Cash', ''];
            }
            return ['Term', (string) (int) $match[1]];
        }
        if (preg_match('/^(c\.?o\.?d\.?|cash)$/i', $creditTerm)) {
            return ['Cash', ''];
        }
        return null;
    }

    /**
     * Add or update one supplier in SQL Account. Same as postManyToSql() with a single supplier.
     * @return array ['status' => 'success'|'failed', 'message' => ...]
     */
    public function postToSql($id) {
        $supplier = $this->get($id);
        if (empty($supplier) || $supplier['status'] != '0') {
            throw new Exception('Supplier not found');
        }

        $out = $this->postManyToSql([$supplier], (int) $supplier['company']);
        return $out['results'][(int) $supplier['id']];
    }

    /**
     * Queue suppliers to be posted to SQL by the cron worker (php/cron/sqlPostQueue.php).
     * A supplier that is already PENDING or PROCESSING is not queued twice.
     * @return array ['queued' => n, 'skipped' => n]
     */
    public function enqueueSqlPost($ids, $username) {
        $queued = 0;
        $skipped = 0;

        $this->db->begin_transaction();
        try {
            $sel = $this->db->prepare("SELECT company FROM Supplier WHERE id=? AND status='0'");
            $dup = $this->db->prepare("SELECT id FROM Sql_Post_Queue WHERE module='Supplier' AND record_id=? AND status IN ('PENDING','PROCESSING')");
            $ins = $this->db->prepare("INSERT INTO Sql_Post_Queue (module, company_id, record_id, created_by) VALUES ('Supplier', ?, ?, ?)");
            if (!$sel || !$dup || !$ins) throw new Exception($this->db->error);

            foreach ($ids as $id) {
                $id = (int) $id;
                $sel->bind_param('i', $id);
                if (!$sel->execute()) throw new Exception($sel->error);
                $supplier = $sel->get_result()->fetch_assoc();
                if (!$supplier) {
                    $skipped++;
                    continue;
                }

                $dup->bind_param('i', $id);
                if (!$dup->execute()) throw new Exception($dup->error);
                $dup->store_result();
                if ($dup->num_rows > 0) {
                    $skipped++;
                    continue;
                }

                $companyId = (int) $supplier['company'];
                $ins->bind_param('iis', $companyId, $id, $username);
                if (!$ins->execute()) throw new Exception($ins->error);
                $queued++;
            }

            $sel->close();
            $dup->close();
            $ins->close();
            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /**
     * Add or update suppliers of one company in SQL Account with a single SQL login (POST {url}/suppliers/batch).
     * A supplier already in SQL is updated by its SQL code; one SQL does not have yet is created and SQL generates its code.
     * Logged to Api_Log as PostSupplierBatch. Each posted supplier is marked as in sync (is_manual = 'N').
     * $suppliers are Supplier rows of $companyId.
     * @return array ['results' => [supplier id => ['status' => 'success'|'failed', 'message' => ...]], 'unreachable' => true when the whole batch failed (SQL could not be reached or logged in)]
     */
    public function postManyToSql($suppliers, $companyId) {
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

        $items = [];
        foreach ($suppliers as $supplier) {
            // A supplier already in SQL is updated by its SQL code (pulled suppliers older than sql_supplier_code use supplier_code)
            $sqlCode = trim((string) $supplier['sql_supplier_code']) !== '' ? $supplier['sql_supplier_code'] : $supplier['supplier_code'];
            $items[] = [
                'ref'  => (int) $supplier['id'],
                'code' => (string) $sqlCode,
                'data' => $this->buildSqlPayload($supplier),
            ];
        }

        $api      = new ApiService($this->db, $this->username);
        $response = $api->post('PostSupplierBatch', $login['url'] . '/suppliers/batch', $items, $login);
        // The API call can outlive the DB connection - ApiService reconnects, keep using its connection
        $this->db = $api->getConnection();

        $data = $response['data'];
        $results = [];
        $unreachable = false;

        if ($response['httpCode'] === 200 && ($data['status'] ?? '') === 'success') {
            $byRef = [];
            foreach ((array) ($data['results'] ?? []) as $item) {
                $byRef[(int) ($item['ref'] ?? 0)] = $item;
            }

            foreach ($suppliers as $supplier) {
                $id   = (int) $supplier['id'];
                $item = $byRef[$id] ?? null;
                if ($item === null) {
                    $results[$id] = ['status' => 'failed', 'message' => 'No result received from SQL'];
                } elseif (($item['status'] ?? '') !== 'success' || trim((string) ($item['code'] ?? '')) === '') {
                    $results[$id] = ['status' => 'failed', 'message' => $api->getSqlErrorText($item['reason'] ?? '')];
                } else {
                    $results[$id] = $this->applySqlResult($supplier, trim((string) $item['code']), $companyId);
                }
            }
        } else {
            $unreachable = true;
            $message = $data['message'] ?? ($response['error'] !== '' ? 'Failed to connect to SQL' : 'Failed to post supplier to SQL');
            foreach ($suppliers as $supplier) {
                $results[(int) $supplier['id']] = ['status' => 'failed', 'message' => $message];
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

        return ['results' => $results, 'unreachable' => $unreachable];
    }

    /**
     * SQL Account payload of a local supplier: main fields plus the billing branch
     */
    private function buildSqlPayload($supplier) {
        $main = [
            'COMPANYNAME' => (string) $supplier['name'],
            'BRN'         => (string) $supplier['company_reg_no'],
            'BRN2'        => (string) $supplier['new_reg_no'],
            'TIN'         => (string) $supplier['tin_no'],
            'IDNO'        => (string) $supplier['ic_no'],
        ];
        $billing = [
            'BranchType' => 'B',
            'BranchName' => 'BILLING',
            'Address1'   => (string) $supplier['address_line_1'],
            'Address2'   => (string) $supplier['address_line_2'],
            'Address3'   => (string) $supplier['address_line_3'],
            'Address4'   => (string) $supplier['address_line_4'],
            'Postcode'   => (string) $supplier['postcode'],
            'City'       => (string) $supplier['city'],
            'State'      => (string) $supplier['state'],
            'Country'    => (string) $supplier['country'],
            'Attention'  => (string) $supplier['contact_name'],
            'Phone1'     => (string) $supplier['phone_no'],
            'Phone2'     => (string) $supplier['phone_no_2'],
            'Fax1'       => (string) $supplier['fax_no'],
            'Fax2'       => (string) $supplier['fax_no_2'],
            'Mobile'     => (string) $supplier['mobile_no'],
            'Email'      => (string) $supplier['email'],
        ];

        return $main + ['billing' => $billing];
    }

    /**
     * SQL accepted the supplier under $newCode: mark it in sync locally and move the records that carry the supplier code.
     * @return array ['status' => 'success'|'failed', 'message' => ...]
     */
    private function applySqlResult($supplier, $newCode, $companyId) {
        $oldCode = $supplier['supplier_code'];

        try {
            $clashName = $this->findSqlCodeClash($newCode, $oldCode, $companyId, $supplier['id']);
            if ($clashName !== null) {
                // SQL already holds the supplier under $newCode - keep that link so the next post updates it instead of creating another
                $this->rememberSqlCode($supplier['id'], $newCode, $companyId);
                return ['status' => 'failed', 'message' => 'Posted to SQL as ' . $newCode . ', but code ' . $newCode . ' is already used by local supplier ' . $clashName . '. Please fix that supplier, then post again.'];
            }

            $this->db->begin_transaction();

            $stmt = $this->db->prepare("UPDATE Supplier SET supplier_code=?, sql_supplier_code=?, is_manual='N', modified_by=? WHERE id=? AND company=?");
            if (!$stmt) throw new Exception($this->db->error);
            $stmt->bind_param('sssii', $newCode, $newCode, $this->username, $supplier['id'], $companyId);
            if (!$stmt->execute()) throw new Exception($stmt->error);
            $stmt->close();

            if ($newCode !== $oldCode) {
                // Weight, Weight_Container and Vehicle carry the supplier code - move them to the SQL code
                $this->updateMasterDataCodeValue($oldCode, $newCode, 'Supplier', $companyId);
            }
            $this->db->commit();

            $message = 'Posted to SQL Successfully';
            if ($newCode !== $oldCode) {
                $message = 'Posted to SQL as ' . $newCode;
            }
            return ['status' => 'success', 'message' => $message];
        } catch (Exception $e) {
            $this->db->rollback();
            // Remember the SQL code at least, so the next post updates that SQL supplier instead of creating another one
            $this->rememberSqlCode($supplier['id'], $newCode, $companyId);
            // The supplier is already in SQL under $newCode - keep that in the server log so it can be fixed by hand
            error_log('Supplier ' . $oldCode . ' posted to SQL as ' . $newCode . ' but local update failed: ' . $e->getMessage());
            return ['status' => 'failed', 'message' => 'Posted to SQL as ' . $newCode . ' but the local supplier could not be updated. Please contact support.'];
        }
    }

    /**
     * Save only the SQL code of a supplier (best effort, no exception) so the next post updates that SQL supplier
     */
    private function rememberSqlCode($id, $sqlCode, $companyId) {
        $stmt = $this->db->prepare("UPDATE Supplier SET sql_supplier_code=? WHERE id=? AND company=?");
        if ($stmt) {
            $stmt->bind_param('sii', $sqlCode, $id, $companyId);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Another active supplier of the company that already holds the SQL code: linked to that SQL supplier (sql_supplier_code),
     * or, when the post would change the code, already using it locally (supplier_code).
     * @return string|null the clashing supplier's name
     */
    private function findSqlCodeClash($newCode, $oldCode, $companyId, $excludeId) {
        $checkLocalCode = 'N';
        if ($newCode !== $oldCode) {
            $checkLocalCode = 'Y';
        }
        $stmt = $this->db->prepare("SELECT name FROM Supplier WHERE company=? AND status='0' AND id != ? AND (sql_supplier_code=? OR (?='Y' AND supplier_code=?)) ORDER BY id LIMIT 1");
        if (!$stmt) {
            throw new Exception($this->db->error);
        }
        $stmt->bind_param('iisss', $companyId, $excludeId, $newCode, $checkLocalCode, $newCode);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row['name'];
        }
        return null;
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
