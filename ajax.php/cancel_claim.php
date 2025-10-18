<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

if (!isStudent()) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['status' => 'error', 'message' => 'Access denied']);
    exit();
}

$user_id = $_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['claim_id'])) {
    $claim_id = intval($_POST['claim_id']);
    $cancel_reason = isset($_POST['cancel_reason']) ? $conn->real_escape_string(trim($_POST['cancel_reason'])) : 'User requested cancellation';
    
    // Verify the claim belongs to the user and is pending
    $check_stmt = $conn->prepare("SELECT claim_id FROM claims WHERE claim_id = ? AND claimant_id = ? AND status = 'pending'");
    $check_stmt->bind_param("ii", $claim_id, $user_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Claim not found or cannot be cancelled']);
        $check_stmt->close();
        exit();
    }
    $check_stmt->close();
    
    // Update claim status to cancelled
    $update_stmt = $conn->prepare("UPDATE claims SET status = 'cancelled', processed_at = NOW(), admin_notes = CONCAT(COALESCE(admin_notes, ''), ' [User cancelled: ', ?, ']') WHERE claim_id = ?");
    $update_stmt->bind_param("si", $cancel_reason, $claim_id);
    
    if ($update_stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Claim cancelled successfully']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to cancel claim: ' . $update_stmt->error]);
    }
    
    $update_stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
}

$conn->close();
?>