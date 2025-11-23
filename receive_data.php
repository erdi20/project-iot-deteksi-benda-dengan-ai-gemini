<?php
$servername = "localhost";
$username = ""; //isi sesuai username, password, database
$password = "";
$dbname = "";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    http_response_code(500); 
    die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status = isset($_POST['status']) ? intval($_POST['status']) : 0;
    $deviceId = isset($_POST['device_id']) ? $_POST['device_id'] : 'UNKNOWN';
    
    // Ambil timestamp dari ESP32 jika ada, jika tidak, gunakan waktu server
    $espTimestamp = isset($_POST['timestamp']) ? trim($_POST['timestamp']) : '';
    
    // Validasi format timestamp (opsional tapi disarankan)
    $timestamp = $espTimestamp;
    if (empty($espTimestamp) || !strtotime($espTimestamp)) {
        // Jika timestamp kosong atau tidak valid, gunakan waktu server
        $timestamp = date("Y-m-d H:i:s");
    }

    $stmt = $conn->prepare("INSERT INTO iot_log (device_id, status, timestamp) VALUES (?, ?, ?)");
    
    $stmt->bind_param("sis", $deviceId, $status, $timestamp); 

    if ($stmt->execute()) {
        http_response_code(200);
        echo "Data successfully logged with timestamp: " . $timestamp;
    } else {
        http_response_code(500);
        error_log("DB Execution Error: " . $stmt->error);
        echo "Error: Failed to log data.";
    }
    $stmt->close();
} else {
    http_response_code(405); 
    echo "Invalid request method";
}

$conn->close();
?>