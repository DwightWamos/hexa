<?php
// mrSer.php — Handles Membership Renewal

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Database connection
$mysqli = @new mysqli('localhost', 'root', '', 'g14');
if ($mysqli->connect_errno) {
    echo json_encode(["status" => "error", "message" => "Database connection failed."]);
    exit();
}
$mysqli->set_charset('utf8mb4');

function clean($v) {
    return htmlspecialchars(trim($v ?? ''), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $member_id       = clean($_POST['memberId'] ?? '');
    $height          = floatval($_POST['height'] ?? 0);
    $weight          = floatval($_POST['weight'] ?? 0);
    $membership_type = strtolower(clean($_POST['membershipType'] ?? ''));
    $payment_method  = clean($_POST['paymentMethod'] ?? '');

    $errors = [];

    if (empty($member_id))       $errors[] = "Member ID is required.";
    if ($height <= 0)            $errors[] = "Valid height is required.";
    if ($weight <= 0)            $errors[] = "Valid weight is required.";
    if (empty($membership_type)) $errors[] = "Membership Type is required.";
    if (empty($payment_method))  $errors[] = "Payment Method is required.";

    if (empty($errors)) {
        $height_m = $height / 100;
        $bmi = round($weight / ($height_m * $height_m), 1);

        // Fetch member data
        $stmt = $mysqli->prepare("SELECT id, member_id, expiry_date FROM members_tbl WHERE member_id = ?");
        $stmt->bind_param("s", $member_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $member = $result->fetch_assoc();
            $stmt->close();

            // Determine prefix for new membership type
            $prefix = match ($membership_type) {
                'student' => 'STU',
                'premium' => 'PRE',
                'standard' => 'STD',
                default => 'MEM',
            };

            // Generate new ID only if prefix changed
            $old_id = $member['member_id'];
            $old_prefix = substr($old_id, 0, 3);

            if ($old_prefix !== $prefix) {
                // Generate next available ID with this prefix
                $stmt2 = $mysqli->prepare("SELECT member_id FROM members_tbl WHERE member_id LIKE CONCAT(?, '%') ORDER BY member_id DESC LIMIT 1");
                $stmt2->bind_param("s", $prefix);
                $stmt2->execute();
                $res2 = $stmt2->get_result();

                if ($res2->num_rows > 0) {
                    $last_id = $res2->fetch_assoc()['member_id'];
                    $num = intval(substr($last_id, 3)) + 1;
                } else {
                    $num = 1;
                }

                $new_member_id = $prefix . str_pad($num, 4, '0', STR_PAD_LEFT);
                $stmt2->close();
            } else {
                $new_member_id = $old_id;
            }

            // Compute new expiry date
            $today = new DateTime();
            $expiry = new DateTime($member['expiry_date']);
            $base = ($expiry > $today) ? $expiry : $today;
            $base->add(new DateInterval('P1M'));
            $new_expiry_date = $base->format('Y-m-d');

            // Update membership
            $update = $mysqli->prepare("
                UPDATE members_tbl
                SET member_id = ?, height = ?, weight = ?, membership_type = ?, payment_method = ?, expiry_date = ?
                WHERE id = ?
            ");
            $update->bind_param("sddsssi", $new_member_id, $height, $weight, $membership_type, $payment_method, $new_expiry_date, $member['id']);
            
            if ($update->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Membership renewed successfully! New Member ID: $new_member_id | Expiry: $new_expiry_date",
                    "bmi" => $bmi
                ]);
            } else {
                echo json_encode(["status" => "error", "message" => "Failed to update membership."]);
            }
            $update->close();

        } else {
            echo json_encode(["status" => "error", "message" => "Member ID not found."]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => implode(" ", $errors)]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Invalid request method."]);
}
?>
