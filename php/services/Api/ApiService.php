<?php
require_once __DIR__ . '/../BaseService.php';

/**
 * Calls the SQL Connector API and keeps the Api_Log trail of every request:
 * the request is logged before the call, the response is written back to the same row afterwards.
 */
class ApiService extends BaseService {

    /**
     * Log the request to Api_Log and POST it as JSON to the SQL Connector API.
     * Returns what send() returns.
     */
    public function post($serviceName, $url, $records, $login) {
        $request = json_encode($records, JSON_UNESCAPED_UNICODE);
        return $this->send('POST', $serviceName, $url, $request, $login, $request);
    }

    /**
     * Log the request to Api_Log and PUT it as JSON to the SQL Connector API.
     * Returns what send() returns.
     */
    public function put($serviceName, $url, $records, $login) {
        $request = json_encode($records, JSON_UNESCAPED_UNICODE);
        return $this->send('PUT', $serviceName, $url, $request, $login, $request);
    }

    /**
     * Log the request to Api_Log and GET from the SQL Connector API.
     * A GET has no body, so $logRequest (e.g. which company was pulled) is what Api_Log records as the request.
     * Returns what send() returns.
     */
    public function get($serviceName, $url, $logRequest, $login, $timeout = 0) {
        return $this->send('GET', $serviceName, $url, json_encode($logRequest, JSON_UNESCAPED_UNICODE), $login, null, $timeout);
    }

    /**
     * Insert the request into Api_Log, call the API and reconnect the DB if the call outlived it.
     * The SQL login goes in headers, so it never lands in Api_Log with the request.
     * Returns the Api_Log id, HTTP code, curl error, raw response and decoded response.
     */
    private function send($method, $serviceName, $url, $logRequest, $login, $body = null, $timeout = 0) {
        // Insert request into Api_Log
        $stmtL = $this->db->prepare("INSERT INTO Api_Log (services, method, url, request, request_datetime) VALUES (?, ?, ?, ?, NOW())");
        $stmtL->bind_param('ssss', $serviceName, $method, $url, $logRequest);
        $stmtL->execute();
        $logId = $stmtL->insert_id;
        $stmtL->close();

        // Send to API
        $headers = [
            'X-SQL-Username: ' . $login['username'],
            'X-SQL-Password: ' . $login['password'],
            'X-SQL-Database: ' . $login['database'],
        ];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        if ($method === 'POST' || $method === 'PUT') {
            array_unshift($headers, 'Content-Type: application/json');
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        } else {
            curl_setopt($ch, CURLOPT_HTTPGET, true);
        }
        if ($timeout > 0) {
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        // The API call can outlive the DB connection - reconnect before anything else uses it
        $this->ensureConnection();

        // Raw COM errors are made readable here, so the screens, the queue and Api_Log all get the same text
        $data = json_decode((string) $response, true);
        $readable = $this->makeErrorsReadable($data);
        if ($readable !== $data) {
            $data = $readable;
            $response = json_encode($data, JSON_UNESCAPED_UNICODE);
        }

        return [
            'logId'    => $logId,
            'httpCode' => $httpCode,
            'error'    => $error,
            'raw'      => $response,
            'data'     => $data,
        ];
    }

    /**
     * The decoded response with its message and every result's reason passed through getSqlErrorText()
     */
    private function makeErrorsReadable($data) {
        if (!is_array($data)) {
            return $data;
        }
        if (!empty($data['message']) && is_string($data['message'])) {
            $data['message'] = $this->getSqlErrorText($data['message']);
        }
        if (isset($data['results']) && is_array($data['results'])) {
            foreach ($data['results'] as $index => $item) {
                if (is_array($item) && !empty($item['reason']) && is_string($item['reason'])) {
                    $data['results'][$index]['reason'] = $this->getSqlErrorText($item['reason']);
                }
            }
        }
        return $data;
    }

    /**
     * The DB connection, reconnected by post() / get() if the API call outlived it
     */
    public function getConnection() {
        return $this->db;
    }

    /**
     * Result of a batch post. The API answers success for the batch even when SQL rejects
     * a record, so each result is checked; $numberKey names the document number in a result (e.g. do_number).
     * $sentCount = records sent: the API silently skips entries it cannot read, so fewer results is a failure.
     */
    public function checkResults($response, $numberKey, $failMessage, $sentCount) {
        $data = $response['data'];

        if ($response['httpCode'] === 200 && isset($data['status']) && $data['status'] === 'success') {
            $errors = [];
            foreach ((array) ($data['results'] ?? []) as $item) {
                if (($item['status'] ?? '') !== 'success') {
                    $errors[] = htmlspecialchars(($item[$numberKey] ?? '-') . ': ' . $this->getSqlErrorText($item['reason'] ?? ''));
                }
            }
            if (count((array) ($data['results'] ?? [])) < $sentCount) {
                $errors[] = 'Some records were not posted';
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
            'message' => $data['message'] ?? $this->getConnectorFailText($response, $failMessage),
        ];
    }

    /**
     * Readable reason when the SQL Connector gave no message of its own
     * (raw response and curl error stay in Api_Log)
     */
    private function getConnectorFailText($response, $failMessage) {
        $httpCode = (int) $response['httpCode'];

        if (strpos((string) $response['raw'], 'ERR_NGROK') !== false) {
            return $failMessage . ': the SQL Connector is offline. Please start the SQL Connector and ngrok on the SQL Account PC, then try again.';
        }
        if ($httpCode === 0) {
            return $failMessage . ': cannot reach the SQL Connector. Please check it is running and the URL in SQL Configuration is correct.';
        }
        if ($httpCode === 401 || $httpCode === 403) {
            return $failMessage . ': SQL Account login was rejected. Please check the SQL Configuration of this company.';
        }
        if ($httpCode === 404) {
            return $failMessage . ': the SQL Connector does not have this function (HTTP 404). Please check the URL in SQL Configuration or update the SQL Connector.';
        }
        if ($httpCode >= 500) {
            return $failMessage . ': the SQL Connector had an error (HTTP ' . $httpCode . '). Please try again or contact support.';
        }
        return $failMessage . ' (HTTP ' . $httpCode . ')';
    }

    /**
     * Update the request's Api_Log record with the result.
     * $response is what post() returned; when the batch failed its raw details are kept in the log only.
     */
    public function logResponse($logId, $result, $response) {
        $toLog = $result;
        if (!isset($result['posted'])) {
            $toLog += [
                'http_code' => $response['httpCode'],
                'error'     => $response['error'],
                'response'  => $response['raw'],
            ];
        }
        $this->updateLog($logId, json_encode($toLog), $response['httpCode'], $response['error']);
    }

    /**
     * Write the response text, HTTP code and error into the request's Api_Log record
     */
    public function updateLog($logId, $responseToLog, $httpCode, $error) {
        $stmtU = $this->db->prepare("UPDATE Api_Log SET response = ?, status_code = ?, error_message = ?, response_datetime = NOW() WHERE id = ?");
        $stmtU->bind_param('sisi', $responseToLog, $httpCode, $error, $logId);
        $stmtU->execute();
        $stmtU->close();
    }

    /**
     * Readable text of a SQL Account COM error, e.g.
     * "(-2147352567, 'Exception occurred.', (0, None, 'Please select shipper.', None, 0, -2147418113), None)" -> "Please select shipper."
     * Text before the COM error is kept, e.g. "Login failed for user ...: (-2147352567, ...)" -> "Login failed for user ...: Invalid user name or password"
     */
    public function getSqlErrorText($reason) {
        $reason = (string) $reason;
        // The connector (Python) quotes the text with " instead of ' when it contains an apostrophe
        $quoted = '(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")';
        if (preg_match('/^(.*?)\((?:-\d+, .*?\()?0, (?:None|' . $quoted . '), (' . $quoted . ')/s', $reason, $match)) {
            $text = strtr(substr($match[2], 1, -1), ['\\\\' => '\\', '\\\'' => '\'', '\\"' => '"', '\\r' => '', '\\n' => ' ', '\\t' => ' ']);
            return $match[1] . trim($text);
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
            require __DIR__ . '/../../db_connect.php';
            $this->db = $db;
        }
    }
}
?>
