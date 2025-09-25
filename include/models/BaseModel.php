<?php
require_once dirname(__DIR__) . '/config/database.php';

class BaseModel {
    protected $conn;
    protected $table_prefix;
    
    public function __construct($company_prefix = null) {
        $this->conn = get_db_connection();
        $this->table_prefix = $company_prefix ? $company_prefix . '_' : '';
    }
    
    protected function get_table_name($base_name) {
        return $this->table_prefix . $base_name;
    }
    
    protected function execute_query($sql, $params = []) {
        $stmt = $this->conn->prepare($sql);
        if ($params) {
            $types = str_repeat('s', count($params));
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt;
    }
    
    protected function fetch_all($sql, $params = []) {
        $stmt = $this->execute_query($sql, $params);
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    
    protected function fetch_one($sql, $params = []) {
        $stmt = $this->execute_query($sql, $params);
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }
}
?>
