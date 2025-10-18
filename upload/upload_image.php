<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

header('Content-Type: application/json');


if (!isStudent() && !isAdmin()) {
    echo json_encode(['error' => 'Unauthorized access. Please log in.']);
    exit();
}


$uploadDir = '../uploads/items/';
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


$fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
$fileName = uniqid() . '_' . time() . '.' . $fileExtension;
$filePath = $uploadDir . $fileName;


if (move_uploaded_file($file['tmp_name'], $filePath)) {
    
    $relativePath = 'uploads/items/' . $fileName;
    echo json_encode(['path' => $relativePath]);
} else {
    echo json_encode(['error' => 'Failed to move uploaded file. Check directory permissions.']);
}
?>