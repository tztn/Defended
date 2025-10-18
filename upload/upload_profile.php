<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

header('Content-Type: application/json');


if (!isStudent() && !isAdmin()) {
    echo json_encode(['error' => 'Unauthorized access. Please log in.']);
    exit();
}


$uploadDir = '../uploads/profiles/';
if (!file_exists($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true)) {
        echo json_encode(['error' => 'Failed to create upload directory']);
        exit();
    }
}


if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['error' => 'No file uploaded or upload error: ' . ($_FILES['image']['error'] ?? 'unknown')]);
    exit();
}

$file = $_FILES['image'];
$user_id = $_SESSION['user_id'];


$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$fileType = mime_content_type($file['tmp_name']);
if (!in_array($fileType, $allowedTypes)) {
    echo json_encode(['error' => 'Invalid file type. Only JPG, PNG, GIF, and WebP are allowed.']);
    exit();
}


if ($file['size'] > 2 * 1024 * 1024) {
    echo json_encode(['error' => 'File too large. Maximum size is 2MB.']);
    exit();
}


$imageInfo = getimagesize($file['tmp_name']);
if (!$imageInfo) {
    echo json_encode(['error' => 'Invalid image file']);
    exit();
}


$fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$fileName = 'profile_' . $user_id . '_' . uniqid() . '.' . $fileExtension;
$filePath = $uploadDir . $fileName;


$stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!empty($user['profile_picture']) && file_exists('../' . $user['profile_picture'])) {
    unlink('../' . $user['profile_picture']);
}


if (move_uploaded_file($file['tmp_name'], $filePath)) {
    $relativePath = 'uploads/profiles/' . $fileName;
    echo json_encode(['path' => $relativePath]);
} else {
    echo json_encode(['error' => 'Failed to move uploaded file. Check directory permissions.']);
}
?>