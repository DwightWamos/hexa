<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

ob_start();

try {
    // ===========================================
    // Database Connection
    // ===========================================
    $conn = new mysqli("localhost", "root", "", "g14");

    if ($conn->connect_error) {
        throw new Exception("Database connection failed");
    }

    $conn->set_charset("utf8mb4");

    // ===========================================
    // Input Handling
    // ===========================================
    $rawInput = file_get_contents("php://input");
    $data = json_decode($rawInput);

    if (!isset($data->member_id) || empty(trim($data->member_id))) {
        throw new Exception("Member ID or Walk-in ID is required");
    }

    $member_id_input = $conn->real_escape_string(trim($data->member_id));
    $member_id = $member_id_input; // Initial assignment, may be overwritten if found in DB
    
    // ===========================================
    // Member/Walk-in Lookup (Supports ID and Name search)
    // ===========================================
    $memberName = "";
    $memberFound = false;
    $memberType = "";
    $searchName = '%' . $member_id_input . '%';

    // 1. Check members_tbl first (Regular Members)
    $stmt = $conn->prepare("SELECT member_id, CONCAT(IFNULL(first_name, ''), ' ', IFNULL(last_name, '')) as name FROM members_tbl WHERE member_id = ? OR CONCAT(first_name, ' ', last_name) LIKE ? LIMIT 1");
    $stmt->bind_param("ss", $member_id_input, $searchName);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $memberData = $result->fetch_assoc();
        $member_id = $memberData['member_id'];
        $memberName = trim($memberData['name']);
        $memberFound = true;
        $memberType = "Regular Member";
    }
    $stmt->close();

    // 2. If not found, check walkin_members_tbl (Walk-in Members)
    if (!$memberFound) {
        $stmt = $conn->prepare("SELECT member_id, CONCAT(IFNULL(first_name, ''), ' ', IFNULL(last_name, '')) as name FROM walkin_members WHERE member_id = ? OR CONCAT(first_name, ' ', last_name) LIKE ? LIMIT 1");
        $stmt->bind_param("ss", $member_id_input, $searchName);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $walkinData = $result->fetch_assoc();
            $member_id = $walkinData['member_id'];
            $memberName = trim($walkinData['name']);
            $memberFound = true;
            $memberType = "Walk-in Member";
        }
        $stmt->close();
    }

    // 3. Handle a new walk-in by name (if input is not a standard ID format)
    if (!$memberFound) {
        // Simple check: if it doesn't look like an existing ID (e.g., M0001 or NB0001), treat it as a name.
        if (!preg_match('/^[A-Z]{1,2}\d+$/i', $member_id_input)) {
            // Use a specific "WID" (Walk-In Daily) prefix for temporary logging
            $member_id = "WID_" . hash('crc32', $member_id_input); // Use a temporary hash-based ID
            $memberName = $member_id_input;
            $memberType = "New Walk-in (Name Only)";
            $memberFound = true;
        } else {
             throw new Exception("Member ID or Name '$member_id_input' not found in our system");
        }
    }

    if (empty($memberName)) {
        $memberName = "Unknown Member";
    }

    // ===========================================
    // Determine Check In/Check Out Action
    // ===========================================

    // Get the latest attendance action for this member today
    // NOTE: This logic applies only to the physical attendance log, not the walkin_members table status.
    $stmt = $conn->prepare("SELECT action FROM memattendance_tbl WHERE member_id = ? AND date = CURDATE() ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("s", $member_id);
    $stmt->execute();
    $latestResult = $stmt->get_result();
    
    $latestAction = null;
    if ($latestResult->num_rows > 0) {
        $latestAction = $latestResult->fetch_assoc()['action'];
    }
    $stmt->close();

    // Determine the next action:
    // If no record or last record was Check Out, the next action is Check In.
    // If last record was Check In, the next action is Check Out.
    if ($latestAction === null || $latestAction === "Check Out") {
        $actionText = "Check In";
        $welcomeText = "Welcome";
    } else { // $latestAction === "Check In"
        $actionText = "Check Out";
        $welcomeText = "Goodbye";
    }

    // ===========================================
    // Insert Attendance Record
    // ===========================================
    
    $stmt = $conn->prepare("INSERT INTO memattendance_tbl (member_id, name, action, date, time) VALUES (?, ?, ?, CURDATE(), CURTIME())");
    $stmt->bind_param("sss", $member_id, $memberName, $actionText);
    
    if (!$stmt->execute()) {
        throw new Exception("Failed to record attendance: " . $stmt->error);
    }
    $stmt->close();

    $response = [
        "status" => "success",
        "message" => "$welcomeText, $memberName ($memberType)! You have successfully **$actionText**.",
        "member_id" => $member_id,
        "name" => $memberName,
        "member_type" => $memberType,
        "action" => $actionText,
        "timestamp" => date("Y-m-d H:i:s")
    ];

    $conn->close();

} catch (Exception $e) {
    $response = [
        "status" => "error",
        "message" => "❌ Error: " . $e->getMessage(),
        "error_detail" => $e->getMessage()
    ];
}

ob_end_clean();
echo json_encode($response);
exit;
