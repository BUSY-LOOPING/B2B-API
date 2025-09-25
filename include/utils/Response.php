<?php
class Response {
    public static function json($data, $status_code = 200) {
        http_response_code($status_code);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
    
    public static function created($data) {
        self::json($data, 201);
    }
    
    public static function bad_request($message) {
        self::json(['error' => $message], 400);
    }
    
    public static function unauthorized($message) {
        self::json(['error' => $message], 401);
    }
    
    public static function not_found($message) {
        self::json(['error' => $message], 404);
    }
    
    public static function error($message) {
        self::json(['error' => $message], 500);
    }
}
?>
