<?php
/*
 * NexGen database connection.
 * For a local XAMPP installation, edit the values below to match MySQL.
 */
$host = 'localhost';
$user = 'root';
$password = 'root123'; 
$database = 'nexgen_db';

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($host, $user, $password, $database);

if ($conn->connect_errno) {
    error_log('NexGen MySQL connection error: ' . $conn->connect_error);
    http_response_code(500);
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', 'api.php') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Cannot connect to MySQL. Check that XAMPP MySQL is running, nexgen_db is imported, and the username/password in connect.php are correct.'
        ]);
    } else {
        echo 'Database connection failed. Check XAMPP MySQL and the settings in connect.php.';
    }
    exit;
}

$conn->set_charset('utf8mb4');
