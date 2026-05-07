<?php
ini_set('display_errors', 0); // 🔴 ligne 2 absolument
error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'benna_tounsiya');
define('DB_PORT', 3306);
define('DB_CHARSET', 'utf8mb4');

class Database {
    private $connection;
    private static $instance = null;

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // 🔴 On met le header JSON ICI pour qu'il soit actif avant tout echo
        header('Content-Type: application/json; charset=utf-8');

        $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

        if ($this->connection->connect_error) {
            http_response_code(500);
            echo json_encode([
                "success" => false,
                "message" => "Connexion DB échouée: " . $this->connection->connect_error
            ]);
            exit();
        }

        $this->connection->set_charset(DB_CHARSET);
    }

    public function getConnection()    { return $this->connection; }
    public function prepare($q)        { return $this->connection->prepare($q); }
    public function query($q)          { return $this->connection->query($q); }
    public function lastInsertId()     { return $this->connection->insert_id; }
    public function affectedRows()     { return $this->connection->affected_rows; }
    public function escape($s)         { return $this->connection->real_escape_string($s); }
    public function beginTransaction() { return $this->connection->begin_transaction(); }
    public function commit()           { return $this->connection->commit(); }
    public function rollback()         { return $this->connection->rollback(); }
    public function error()            { return $this->connection->error; }
    public function close()            { if ($this->connection) $this->connection->close(); }
    private function __clone() {}
    public function __wakeup() {}
}

$db = Database::getInstance()->getConnection();