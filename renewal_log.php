<?php
// ======================================
// Member Renewal Logger (renewal_log.php)
// ======================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Include your database connection file
require_once 'connection.php'; // <-- change this filename if yours differs (e.g., db.php or config.php)

// Check connection
if ($conn->connect_error) {
    die(json_encode(["status" => "error", "message" => "Database connection failed: " . $conn->connect_error]));
}

// ------------------------------
// PROCESS INPUT
// ------------------------------
$data = json_decode(file_get_contents("php://input"), true);

if (!$data) {
    echo json_encode(["status" => "error", "message" => "No data received."]);
    exit;
}

$member_id      = $conn->real_escape_string($data['member_id']);
$new_expiry_date = $conn->real_escape_string($data['new_expiry_date']);
$renewed_by     = $conn->real_escape_string($data['renewed_by']);

// ------------------------------
// FETCH MEMBER INFO
// ------------------------------
$member_sql = "SELECT * FROM members_tbl WHERE member_id = '$member_id' AND is_deleted = 0";
$member_result = $conn->query($member_sql);

if ($member_result->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "Member not found."]);
    exit;
}

$member = $member_result->fetch_assoc();

// ------------------------------
// COMPUTE BMI
// ------------------------------
$height_m = $member['height'] / 100;
$bmi = ($height_m > 0) ? round($member['weight'] / ($height_m * $height_m), 2) : 0;

// ------------------------------
// CHECK DUPLICATE RENEWAL
// (Prevents same member and same expiry being logged twice)
// ------------------------------
$check_sql = "SELECT id FROM renewal_log WHERE member_id = '$member_id' AND new_expiry_date = '$new_expiry_date'";
$check_result = $conn->query($check_sql);

if ($check_result->num_rows > 0) {
    echo json_encode(["status" => "error", "message" => "Renewal already logged for this expiry date."]);
    exit;
}

// ------------------------------
// INSERT RENEWAL LOG
// ------------------------------
$old_expiry = $member['expiry_date'];

$insert_sql = "INSERT INTO renewal_log (
    member_id, first_name, last_name, email, old_expiry_date, new_expiry_date, 
    membership_type, payment_method, height, weight, bmi, renewed_by
) VALUES (
    '{$member['member_id']}', '{$member['first_name']}', '{$member['last_name']}', '{$member['email']}',
    '$old_expiry', '$new_expiry_date', '{$member['membership_type']}', '{$member['payment_method']}',
    '{$member['height']}', '{$member['weight']}', '$bmi', '$renewed_by'
)";

if ($conn->query($insert_sql)) {
    // ------------------------------
    // UPDATE MEMBER EXPIRY DATE
    // ------------------------------
    $update_sql = "UPDATE members_tbl SET expiry_date = '$new_expiry_date' WHERE member_id = '$member_id'";
    $conn->query($update_sql);

    echo json_encode(["status" => "success", "message" => "Renewal logged successfully."]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to log renewal: " . $conn->error]);
}

$conn->close();
?>
