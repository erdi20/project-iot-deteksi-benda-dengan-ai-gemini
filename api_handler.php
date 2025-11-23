<?php
set_time_limit(120);

$servername = 'localhost';
$db_username = '';  // isi sesuai username, password, database
$db_password = '';
$dbname = '';

// Ganti dengan API Key Gemini kamu yang sebenarnya
$GEMINI_API_KEY = 'isi API Key disini';
$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $GEMINI_API_KEY;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['prompt'])) {
    http_response_code(400);
    error_log('API Handler Error: Invalid request method or missing prompt.');
    die('Invalid request.');
}

$userPrompt = trim($_POST['prompt']);

$conn = new mysqli($servername, $db_username, $db_password, $dbname);

if ($conn->connect_error) {
    http_response_code(500);
    error_log('FATAL ERROR: Database Connection failed: ' . $conn->connect_error);
    die('Error 500: Database connection failed.');
}

// --- Parsing Waktu yang Diperbaiki ---
$currentTime = new DateTime();
$todayStart = $currentTime->format('Y-m-d 00:00:00');
$todayEnd = $currentTime->format('Y-m-d 23:59:59');

$sqlStartTime = null;
$sqlEndTime = null;
$timeFrameDescription = 'keseluruhan data';

// Coba deteksi pola: angka + (detik/menit/jam) + (opsional: terakhir/ini/dll)
if (preg_match('/(\d+)\s*(detik|menit|jam)/i', $userPrompt, $matches)) {
    $value = (int) $matches[1];
    $unit = strtolower($matches[2]);

    // Mapping ke interval MySQL
    switch ($unit) {
        case 'detik':
            $interval = 'SECOND';
            break;
        case 'menit':
            $interval = 'MINUTE';
            break;
        case 'jam':
            $interval = 'HOUR';
            break;
        default:
            $interval = 'MINUTE';
    }

    // Hitung waktu mulai: sekarang dikurangi durasi
    $endTime = new DateTime();  // Sekarang
    $startTime = clone $endTime;
    $startTime->modify("-{$value} {$interval}");

    $sqlStartTime = $startTime->format('Y-m-d H:i:s');
    $sqlEndTime = $endTime->format('Y-m-d H:i:s');
    $timeFrameDescription = "terakhir {$value} {$unit} ({$sqlStartTime} – {$sqlEndTime})";
} elseif (preg_match('/(hari ini|today)/i', $userPrompt)) {
    $sqlStartTime = $todayStart;
    $sqlEndTime = $todayEnd;
    $timeFrameDescription = "hari ini ({$todayStart} – {$todayEnd})";
} elseif (preg_match('/(sampai saat ini|total|keseluruhan|sejak awal)/i', $userPrompt)) {
    // Biarkan null → ambil semua data
    $timeFrameDescription = 'seluruh data historis';
} else {
    // Jika benar-benar tidak ada indikasi waktu, ambil data hari ini
    $sqlStartTime = $todayStart;
    $sqlEndTime = $todayEnd;
    $timeFrameDescription = 'hari ini (default)';
}

// Bangun query SQL berdasarkan filter waktu
$sql = 'SELECT timestamp, status FROM iot_log WHERE status = 1 ';
$params = [];
$types = '';

if ($sqlStartTime !== null) {
    $sql .= 'AND timestamp >= ? ';
    $params[] = $sqlStartTime;
    $types .= 's';
}
if ($sqlEndTime !== null) {
    $sql .= 'AND timestamp <= ? ';
    $params[] = $sqlEndTime;
    $types .= 's';
}
$sql .= 'ORDER BY timestamp ASC';

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    error_log('SQL Prepare Error: ' . $conn->error);
    $result = false;
}

$rawLog = '';
if ($result === false) {
    error_log('SQL Query Failed: ' . $conn->error);
    $rawLog = 'ERROR_DB: Data tidak dapat diambil. (Query Gagal)';
} elseif ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $rawLog .= $row['timestamp'] . ',' . $row['status'] . "\n";
    }
} else {
    $rawLog = "Tidak ada deteksi gerakan (status=1) yang tercatat dalam rentang waktu: {$timeFrameDescription}.";
}

$stmt->close();  // Tutup statement
$conn->close();

// --- Bagian Baru: Instruksi Sistem untuk AI ---
$systemInstruction = "
Anda adalah Asisten Analisis Data IoT yang sangat terfokus dan akurat.
Tugas Anda adalah menganalisis data DETEKSI GERAK yang diberikan dalam bagian 'Data Mentah'.
Data ini telah difilter berdasarkan rentang waktu tertentu sesuai permintaan pengguna.
Rentang Waktu yang Digunakan: **{$timeFrameDescription}**.
Format Data Mentah: 'timestamp,status'. Status 1 berarti ada deteksi gerak, 0 berarti tidak ada.
Anda HARUS:
1. Hanya menghitung atau menganalisis data yang ada di dalam 'Data Mentah'.
2. Menghitung jumlah total deteksi, rata-rata per periode (jika diminta), atau informasi lain yang relevan sesuai permintaan pengguna.
3. Memberikan jawaban numerik atau ringkasan singkat yang langsung menjawab pertanyaan, tanpa penjelasan panjang atau asumsi di luar data yang diberikan.
Jika data kosong, jawab sesuai permintaan berdasarkan informasi bahwa tidak ada deteksi dalam rentang waktu tersebut.
";

$fullPrompt = $systemInstruction . "\n\n"
    . "Data Mentah (Sudah Difilter untuk Rentang: {$timeFrameDescription}):\n---\n" . $rawLog . "\n---\n\n"
    . "Pertanyaan Pengguna:\n" . $userPrompt;

$payload = json_encode([
    'contents' => [
        [
            'parts' => [
                ['text' => $fullPrompt]
            ]
        ]
    ],
    'generationConfig' => [
        'temperature' => 0.1  // Tetap rendah untuk konsistensi
    ]
]);

$max_retries = 3;
$retry_count = 0;
$httpResponseCode = 0;
$geminiResponse = '';
$curlError = '';

do {
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_TIMEOUT, 50);

    $geminiResponse = curl_exec($ch);
    $httpResponseCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $should_retry = $curlError || $httpResponseCode === 503;

    if ($should_retry) {
        $retry_count++;
        $waitTime = pow(2, $retry_count) * 5;  // Eksponensial backoff

        error_log('Gemini API Retry: Attempt ' . $retry_count . ' failed. Code: ' . $httpResponseCode . '. Waiting ' . $waitTime . 's.');

        if ($retry_count < $max_retries) {
            sleep($waitTime);
        }
    } else {
        break;
    }
} while ($retry_count < $max_retries);

if ($curlError) {
    echo 'Error: Gagal menghubungi Gemini API setelah ' . $max_retries . " percobaan. (cURL Error: $curlError)";
    die();
}

if ($httpResponseCode == 200) {
    $responseData = json_decode($geminiResponse, true);
    if (isset($responseData['candidates'][0]['content']['parts'][0]['text'])) {
        // Tidak perlu nl2br atau htmlspecialchars jika AI hanya mengembalikan angka/plain text
        // Tapi tetap aman untuk ditambahkan jika diperlukan untuk tampilan web
        echo $responseData['candidates'][0]['content']['parts'][0]['text'];
    } else {
        error_log('Gemini Response Error: Missing text field or invalid structure. Raw Response: ' . $geminiResponse);
        echo 'Error: Respon Gemini tidak valid atau kosong.';
    }
} else {
    error_log('Gemini HTTP Error: All ' . $max_retries . ' attempts failed. Code: ' . $httpResponseCode . '. Response: ' . $geminiResponse);
    echo 'Error: Gagal menghubungi Gemini API. HTTP Code: ' . $httpResponseCode . ' setelah ' . $max_retries . ' percobaan.';
}
?>