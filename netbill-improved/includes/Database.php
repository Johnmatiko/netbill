<?php
class Database {
    private static $instance = null;
    private $conn;

    private function __construct() {
        try {
            $this->conn = new PDO(DB_DSN, DB_USER, DB_PASS, PDO_OPTIONS);
            // Keep MySQL NOW() in the same timezone as PHP so expiry maths agree.
            $this->conn->exec("SET time_zone = '" . date('P') . "'");
            $this->conn->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(503);
            exit(APP_DEBUG ? 'Database error: ' . $e->getMessage() : 'Service temporarily unavailable.');
        }
    }

    public static function getInstance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    public function getConnection() { return $this->conn; }
}
