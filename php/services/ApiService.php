<?php
require_once __DIR__ . '/BaseService.php';

/**
 * Calls the SQL Connector API and keeps the Api_Log trail of every request:
 * the request is logged before the call, the response is written back to the same row afterwards.
 */
class ApiService extends BaseService {

    /**
     * Log the request to Api_Log and POST it as JSON to the SQL Connector API.
     * The SQL login goes in headers, so it never lands in Api_Log with the request body.
     * Returns the Api_Log id, HTTP code, curl error, raw response and decoded response.
     */
    public function post($serviceName, $url, $records, $login, $jsonFlags = 0) {
        $request = json_encode($records, $jsonFlags);

        // Insert request into Api_Log
        $stmtL = $this->db->prepare("INSERT INTO Api_Log (services, method, url, request, request_datetime) VALUES (?, 'POST', ?, ?, NOW())");
        $stmtL->bind_param('sss', $serviceName, $url, $request);
        $stmtL->execute();
        $logId = $stmtL->insert_id;
        $stmtL->close();

        // Send to API
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $request);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-SQL-Username: ' . $login['username'],
            'X-SQL-Password: ' . $login['password'],
            'X-SQL-Database: ' . $login['database'],
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        // The API call can outlive the DB connection - reconnect before anything else uses it
        $this->ensureConnection();

        return [
            'logId'    => $logId,
            'httpCode' => $httpCode,
            'error'    => $error,
            'raw'      => $response,
            'data'     => json_decode($response, true),
        ];
    }

    /**
     * The DB connection, reconnected by post() if the API call outlived it
     */
    public function getConnection() {
        return $this->db;
    }

    /**
     * Result of a batch post. The API answers success for the batch even when SQL rejects
     * a record, so each result is checked; $numberKey names the document number in a result (e.g. do_number).
     */
    public function checkResults($response, $numberKey, $failMessage) {
        $data = $response['data'];

        if ($response['httpCode'] === 200 && isset($data['status']) && $data['status'] === 'success') {
            $errors = [];
            foreach ((array) ($data['results'] ?? []) as $item) {
                if (($item['status'] ?? '') !== 'success') {
                    $errors[] = htmlspecialchars(($item[$numberKey] ?? '-') . ': ' . $this->getSqlErrorText($item['reason'] ?? ''));
                }
            }

            if (empty($errors)) {
                return [
                    'status'  => 'success',
                    'message' => 'Post Successfully',
                    'posted'  => $data['results'],
                ];
            }
            return [
                'status'  => 'failed',
                'message' => count($errors) . ' record(s) failed to post:<br>' . implode('<br>', $errors),
                'posted'  => $data['results'],
            ];
        }

        return [
            'status'  => 'failed',
            'message' => $data['message'] ?? $failMessage,
        ];
    }

    /**
     * Update the request's Api_Log record with the response
     */
    public function logResponse($logId, $result, $httpCode, $error) {
        $responseToLog = json_encode($result);
        $stmtU = $this->db->prepare("UPDATE Api_Log SET response = ?, status_code = ?, error_message = ?, response_datetime = NOW() WHERE id = ?");
        $stmtU->bind_param('sisi', $responseToLog, $httpCode, $error, $logId);
        $stmtU->execute();
        $stmtU->close();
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
}
?>
