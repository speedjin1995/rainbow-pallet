<?php
/**
 * Posts the customers, suppliers and items queued in Sql_Post_Queue to SQL Account, 25 per SQL login.
 * CLI only. Run it every minute from cron, once per tenant database:
 *   php /path/to/php/cron/sqlPostQueue.php rainbowpallet
 */
if (php_sapi_name() !== 'cli') {
    exit;
}

$tenant = $argv[1] ?? '';
if (!preg_match('/^[a-z0-9_]+$/i', $tenant)) {
    fwrite(STDERR, "Usage: php sqlPostQueue.php <tenant>\n");
    exit(1);
}

require_once __DIR__ . '/../services/CustomerService.php';
require_once __DIR__ . '/../services/SupplierService.php';
require_once __DIR__ . '/../services/ItemService.php';

define('QUEUE_BATCH_SIZE', 25);
define('QUEUE_MAX_ATTEMPTS', 3);
define('QUEUE_MAX_SECONDS', 240);

// Same connection as the web pages (php/db_connect.php picks the database from the session company)
function queueConnect($tenant) {
    $_SESSION = ['loggedin' => true, 'company' => $tenant];
    require __DIR__ . '/../db_connect.php';
    return $db;
}

function queueFinish($db, $queueId, $status, $message) {
    $stmt = $db->prepare("UPDATE Sql_Post_Queue SET status=?, message=?, processed_date=NOW() WHERE id=?");
    $stmt->bind_param('ssi', $status, $message, $queueId);
    $stmt->execute();
    $stmt->close();
}

/**
 * Post the pending queue rows of one module until none are left or $deadline passes.
 * Returns false when SQL could not be reached, so the run should stop.
 */
function queueRun($tenant, $module, $serviceClass, $deadline) {
    while (time() < $deadline) {
        $db = queueConnect($tenant);

        $stmt = $db->prepare("SELECT company_id, created_by FROM Sql_Post_Queue WHERE module=? AND status='PENDING' ORDER BY id LIMIT 1");
        $stmt->bind_param('s', $module);
        $stmt->execute();
        $first = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$first) {
            return true;
        }
        $companyId = (int) $first['company_id'];
        $createdBy = (string) $first['created_by'];

        // Claim the next batch of this company and user
        $stmt = $db->prepare("SELECT id, record_id FROM Sql_Post_Queue WHERE module=? AND status='PENDING' AND company_id=? AND created_by <=> ? ORDER BY id LIMIT " . QUEUE_BATCH_SIZE);
        $stmt->bind_param('sis', $module, $companyId, $createdBy);
        $stmt->execute();
        $queued = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $queueIds = implode(',', array_map('intval', array_column($queued, 'id')));
        $db->query("UPDATE Sql_Post_Queue SET status='PROCESSING', attempts=attempts+1, processed_date=NOW() WHERE id IN ({$queueIds})");

        $service = new $serviceClass($db, $createdBy);

        $records = [];
        $queueByRecord = [];
        foreach ($queued as $entry) {
            $record = $service->get((int) $entry['record_id']);
            if (empty($record) || $record['status'] != '0' || (int) $record['company'] !== $companyId) {
                queueFinish($db, (int) $entry['id'], 'FAILED', $module . ' not found');
                continue;
            }
            $records[] = $record;
            $queueByRecord[(int) $record['id']] = (int) $entry['id'];
        }
        if (count($records) === 0) {
            continue;
        }

        try {
            $out = $service->postManyToSql($records, $companyId);
        } catch (Exception $e) {
            // No SQL setup, or the login could not be read
            $results = [];
            foreach ($records as $record) {
                $results[(int) $record['id']] = ['status' => 'failed', 'message' => $e->getMessage()];
            }
            $out = ['results' => $results, 'unreachable' => true];
        }

        // postManyToSql may have replaced the connection - use a fresh one to record the results
        $db = queueConnect($tenant);
        foreach ($out['results'] as $recordId => $result) {
            $queueId = $queueByRecord[$recordId];
            if ($result['status'] === 'success') {
                queueFinish($db, $queueId, 'DONE', $result['message']);
            } elseif ($out['unreachable']) {
                // The whole batch failed: SQL may just be down, try again unless it keeps failing
                $attempts = (int) $db->query("SELECT attempts FROM Sql_Post_Queue WHERE id=" . (int) $queueId)->fetch_assoc()['attempts'];
                if ($attempts >= QUEUE_MAX_ATTEMPTS) {
                    queueFinish($db, $queueId, 'FAILED', $result['message']);
                } else {
                    queueFinish($db, $queueId, 'PENDING', $result['message']);
                }
            } else {
                // SQL rejected this record - posting it again gives the same answer
                queueFinish($db, $queueId, 'FAILED', $result['message']);
            }
        }

        if ($out['unreachable']) {
            return false;
        }
    }

    return true;
}

// The lock is per MySQL server, so it carries the tenant; it lives as long as this connection
$lockDb = queueConnect($tenant);
$lockName = 'sql_post_queue_' . $tenant;
$lockRes = $lockDb->query("SELECT GET_LOCK('" . $lockDb->real_escape_string($lockName) . "', 0) AS locked");
$locked = $lockRes ? $lockRes->fetch_assoc() : null;
if (!$locked || (int) $locked['locked'] !== 1) {
    exit;
}

// Only one worker runs at a time, so anything still PROCESSING was left by a crashed run
$lockDb->query("UPDATE Sql_Post_Queue SET status='PENDING' WHERE status='PROCESSING'");

$deadline = time() + QUEUE_MAX_SECONDS;
$modules = ['Customer' => 'CustomerService', 'Supplier' => 'SupplierService', 'Items' => 'ItemService'];
foreach ($modules as $module => $serviceClass) {
    // SQL could not be reached: the other modules would fail the same way, so stop this run
    if (!queueRun($tenant, $module, $serviceClass, $deadline)) {
        break;
    }
}
