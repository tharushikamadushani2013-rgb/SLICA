<?php
require_once '../config/db.php';
header('Content-Type: application/json');

$student_id = $_GET['student_id'] ?? '';
$class_id = $_GET['class_id'] ?? '';
$fee_month = $_GET['fee_month'] ?? '';

if (empty($student_id) || empty($class_id) || empty($fee_month)) {
    echo json_encode(['exists' => false]);
    exit;
}

$stmt = $pdo->prepare("SELECT id FROM fees WHERE student_id = ? AND class_id = ? AND fee_month = ? AND status = 'paid'");
$stmt->execute([$student_id, $class_id, $fee_month]);
$exists = $stmt->fetch() ? true : false;

echo json_encode(['exists' => $exists]);
?>