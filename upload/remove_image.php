<?php
require_once '../config/session_check.php';

header('Content-Type: application/json');


if (!isStudent() && !isAdmin()) {
    echo json_encode(['error' => 'Unauthorized access']);
    exit();
}

if (isset($_POST['path'])) {
    $filePath = '../' . $_POST['path'];
    if (file_exists($filePath) && is_file($filePath)) {
        if (unlink($filePath)) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to delete file']);
        }
    } else {
        echo json_encode(['error' => 'File not found']);
    }
} else {
    echo json_encode(['error' => 'No file path provided']);
}
?>