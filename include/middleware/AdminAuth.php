<?php
require_once dirname(__DIR__) . '/utils/Response.php';

class AdminAuth {
    
    public function authenticate() {
        session_start();
        
        if (!isset($_SESSION['user_id']) || $_SESSION['role_level'] != 1) {
            Response::unauthorized('Super admin access required');
        }
        
        return $_SESSION['user_id'];
    }
}
?>
