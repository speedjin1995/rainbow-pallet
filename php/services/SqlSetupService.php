<?php
require_once __DIR__ . '/BaseService.php';

/**
 * SQL accounting login of a company, set up from the Companies page.
 *
 * Company.sql_setup holds JSON {"url": "...", "database": "...", "username": "...", "password": "<base64(iv + tag + cipher)>"}.
 * The password is encrypted (it must be read back to log in to SQL) with the key in
 * secret_key.php, kept beside license.php outside the project. It is never sent to the browser.
 */
class SqlSetupService extends BaseService {

    protected $table = 'Company';

    const CIPHER = 'aes-256-gcm';
    const IV_LENGTH = 12;
    const TAG_LENGTH = 16;

    /**
     * API URL, database, username of the company and whether a password is saved; null when the company is not accessible
     */
    public function get($companyId) {
        if (!$this->canAccessCompany($companyId)) {
            return null;
        }
        $setup = $this->findSetup($companyId);
        return [
            'url' => $setup['url'] ?? '',
            'database' => $setup['database'] ?? '',
            'username' => $setup['username'] ?? '',
            'has_password' => !empty($setup['password']),
        ];
    }

    /**
     * Save the SQL login. A blank password keeps the saved one.
     */
    public function save($companyId, $url, $database, $username, $password) {
        if (!$this->canAccessCompany($companyId)) {
            throw new InvalidArgumentException('Record not found');
        }
        $url = trim((string) $url);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Please fill in a valid API URL');
        }
        $database = trim((string) $database);
        if ($database === '') {
            throw new InvalidArgumentException('Please fill in the database');
        }
        $username = trim((string) $username);
        if ($username === '') {
            throw new InvalidArgumentException('Please fill in the username');
        }

        $setup = $this->findSetup($companyId);
        if ((string) $password !== '') {
            $setup['password'] = $this->encrypt((string) $password);
        }
        if (empty($setup['password'])) {
            throw new InvalidArgumentException('Please fill in the password');
        }
        $setup['database'] = $database;
        $setup['username'] = $username;

        $json = json_encode(['url' => $url, 'database' => $setup['database'], 'username' => $setup['username'], 'password' => $setup['password']]);
        $this->execute("UPDATE {$this->table} SET sql_setup = ?, modified_by = ? WHERE id = ?", 'ssi', [$json, $this->username, intval($companyId)]);
    }

    /**
     * API URL (no trailing slash), database, username and plain password of the company for calling SQL; null when not set up.
     * No access check: callers pass a company they already scoped by permission.
     */
    public function getLogin($companyId) {
        $setup = $this->findSetup($companyId);
        if (empty($setup['url']) || empty($setup['database']) || empty($setup['username']) || empty($setup['password'])) {
            return null;
        }
        return [
            'url' => rtrim($setup['url'], '/'),
            'database' => $setup['database'],
            'username' => $setup['username'],
            'password' => $this->decryptPassword($setup['password']),
        ];
    }

    /**
     * Plain password from a stored sql_setup password, for calling SQL
     */
    public function decryptPassword($stored) {
        $raw = base64_decode((string) $stored, true);
        if ($raw === false || strlen($raw) <= self::IV_LENGTH + self::TAG_LENGTH) {
            throw new Exception('Invalid SQL password data');
        }
        $iv = substr($raw, 0, self::IV_LENGTH);
        $tag = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $cipher = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $plain = openssl_decrypt($cipher, self::CIPHER, $this->getKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new Exception('SQL password decrypt failed');
        }
        return $plain;
    }

    private function encrypt($plain) {
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->getKey(), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LENGTH);
        if ($cipher === false) {
            throw new Exception('SQL password encrypt failed');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    // 32-byte key from secret_key.php, beside license.php (htdocs root)
    private function getKey() {
        $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'secret_key.php';
        $secret = file_exists($path) ? include($path) : '';
        if (!is_string($secret) || $secret === '') {
            throw new Exception('Secret key not found: ' . $path);
        }
        return hash('sha256', $secret, true);
    }

    // Decoded sql_setup of the company, [] when not set up
    private function findSetup($companyId) {
        $stmt = $this->db->prepare("SELECT sql_setup FROM {$this->table} WHERE id = ?");
        if (!$stmt) throw new Exception($this->db->error);
        $companyId = intval($companyId);
        $stmt->bind_param('i', $companyId);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception($error);
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $setup = $row ? json_decode($row['sql_setup'] ?? '', true) : null;
        return is_array($setup) ? $setup : [];
    }

    // Same rule as TableColumnService: without view_all_companies on Companies, only the user's own companies can be set up
    private function canAccessCompany($companyId) {
        $companyId = intval($companyId);
        if ($companyId <= 0) {
            return false;
        }
        if (hasModulePermission('Master Data', 'Companies', ['view_all_companies'])) {
            return true;
        }
        $allowed = array_map('intval', array_merge((array) ($_SESSION['company_ids'] ?? []), [$_SESSION['company_id'] ?? 0]));
        return in_array($companyId, $allowed, true);
    }

    // Runs a write statement
    private function execute($sql, $types, $values) {
        $stmt = $this->db->prepare($sql);
        if (!$stmt) throw new Exception($this->db->error);
        $stmt->bind_param($types, ...$values);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception($error);
        }
        $stmt->close();
    }
}
?>
