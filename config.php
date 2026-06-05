<?php
$host = "localhost";
$username = "root";
$password = "";
$database = "clinic_db"; // Must match your SQL DB name!

// Create connection
$conn = new mysqli($host, $username, $password, $database);

// Check if the connection failed
if ($conn->connect_error) {
    // Force set headers to JSON so any breakdown tells the frontend nicely
    header("Content-Type: application/json");
    http_response_code(500);
    die(json_encode([
        "status" => "error",
        "message" => "Database Connection Failed: " . $conn->connect_error
    ]));
}
?>