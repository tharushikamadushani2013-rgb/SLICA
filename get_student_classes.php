<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';

header('Content-Type: application/json');

if (isset($_GET['student_id'])) {
    $student_id = $_GET['student_id'];
    
    try {
        // Get classes allocated to this student
        $stmt = $pdo->prepare("
            SELECT c.id, c.name, c.class_fee 
            FROM classes c
            JOIN enrollments e ON c.id = e.class_id
            WHERE e.student_id = ? AND c.status IN ('active', 'upcoming')
            ORDER BY c.name
        ");
        $stmt->execute([$student_id]);
        $classes = $stmt->fetchAll();
        
        echo json_encode($classes);
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
} else {
    echo json_encode(['error' => 'Student ID not provided']);
}
?>