<?php
// Enable error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);
// Start session
session_start();
// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
// Include database configuration
require_once '../config/db.php';
// Check if database connection is established
if (!isset($pdo) || $pdo === null) {
    die("Database connection not established.");
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Check if student record exists
if (!$student) {
    die("Student record not found. Please contact the administrator.");
}
// Ensure student ID is available
if (!isset($student['id'])) {
    die("Student ID is missing in the student record. Please contact the administrator.");
}
$studentId = $student['id'];
// First, let's check what tables exist in the database
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    die("Error fetching tables: " . $e->getMessage());
}
// Get columns for classes table
$classColumns = [];
try {
    $stmt = $pdo->query("DESCRIBE classes");
    $classColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    die("Error fetching classes table columns: " . $e->getMessage());
}
// Build SELECT query dynamically based on available columns
$selectColumns = [
    'e.id as enrollment_id',
    'e.enrollment_date',
    'c.id as class_id',
    'c.name'
];
// Add description if it exists
if (in_array('description', $classColumns)) {
    $selectColumns[] = 'c.description';
} else {
    $selectColumns[] = "'' as description";
}
// Add schedule if it exists
if (in_array('schedule', $classColumns)) {
    $selectColumns[] = 'c.schedule';
} else {
    $selectColumns[] = "'' as schedule";
}
// Add location if it exists
if (in_array('location', $classColumns)) {
    $selectColumns[] = 'c.location';
} else {
    $selectColumns[] = "'' as location";
}
// Add status if it exists
if (in_array('status', $classColumns)) {
    $selectColumns[] = 'c.status as class_status';
} else {
    $selectColumns[] = "'active' as class_status";
}
// Add teacher information from classes table
if (in_array('teacher_name', $classColumns)) {
    $selectColumns[] = 'c.teacher_name as teacher_name';
} elseif (in_array('instructor', $classColumns)) {
    $selectColumns[] = 'c.instructor as teacher_name';
} elseif (in_array('teacher', $classColumns)) {
    $selectColumns[] = 'c.teacher as teacher_name';
} else {
    $selectColumns[] = "'' as teacher_name";
}
// Build the FROM clause - no joins needed since we're only using classes table
$fromClause = "FROM enrollments e JOIN classes c ON e.class_id = c.id";
// Build the complete query
$query = "SELECT " . implode(', ', $selectColumns) . " " . $fromClause . " WHERE e.student_id = ? AND c.status = 'active' ORDER BY c.name";
// Get enrolled classes with details
$stmt = $pdo->prepare($query);
$stmt->execute([$studentId]);
$enrolledClasses = $stmt->fetchAll();
// Get attendance summary for each class
$attendanceSummary = [];
foreach ($enrolledClasses as $class) {
    $stmt = $pdo->prepare("SELECT 
                                  COUNT(*) as total_sessions,
                                  SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_count,
                                  SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count
                           FROM attendance 
                           WHERE student_id = ? AND class_id = ?");
    $stmt->execute([$studentId, $class['class_id']]);
    $attendance = $stmt->fetch();
    $attendanceSummary[$class['class_id']] = $attendance;
}
// Get upcoming assignments for each class
$upcomingAssignments = [];
foreach ($enrolledClasses as $class) {
    $stmt = $pdo->prepare("SELECT id, title, due_date 
                           FROM assignments 
                           WHERE class_id = ? AND due_date >= CURDATE()
                           ORDER BY due_date ASC 
                           LIMIT 2");
    $stmt->execute([$class['class_id']]);
    $assignments = $stmt->fetchAll();
    $upcomingAssignments[$class['class_id']] = $assignments;
}
// Get materials for each class
$classMaterials = [];
$materialsTableExists = in_array('class_materials', $tables);
if ($materialsTableExists) {
    // Get columns for class_materials table
    $materialsColumns = [];
    try {
        $stmt = $pdo->query("DESCRIBE class_materials");
        $materialsColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        // If we can't get columns, we'll treat as if no materials table
        $materialsTableExists = false;
    }
    
    if ($materialsTableExists) {
        // Build SELECT query for materials dynamically
        $materialsSelect = ['id', 'title'];
        
        // Add file_path if it exists
        if (in_array('file_path', $materialsColumns)) {
            $materialsSelect[] = 'file_path';
        } else {
            $materialsSelect[] = "'' as file_path";
        }
        
        // Add effective_month if it exists
        if (in_array('effective_month', $materialsColumns)) {
            $materialsSelect[] = 'effective_month';
        } else {
            $materialsSelect[] = "NULL as effective_month";
        }
        
        // Add date column - check for various possible names
        if (in_array('uploaded_date', $materialsColumns)) {
            $materialsSelect[] = 'uploaded_date as material_date';
        } elseif (in_array('created_at', $materialsColumns)) {
            $materialsSelect[] = 'created_at as material_date';
        } elseif (in_array('date_added', $materialsColumns)) {
            $materialsSelect[] = 'date_added as material_date';
        } elseif (in_array('upload_date', $materialsColumns)) {
            $materialsSelect[] = 'upload_date as material_date';
        } else {
            $materialsSelect[] = "CURDATE() as material_date";
        }
        
        $materialsQuery = "SELECT " . implode(', ', $materialsSelect) . " FROM class_materials WHERE class_id = ? ORDER BY material_date DESC";
        
        foreach ($enrolledClasses as $class) {
            $stmt = $pdo->prepare($materialsQuery);
            $stmt->execute([$class['class_id']]);
            $materials = $stmt->fetchAll();
            $classMaterials[$class['class_id']] = $materials;
        }
    }
} else {
    // If materials table doesn't exist, create empty arrays for each class
    foreach ($enrolledClasses as $class) {
        $classMaterials[$class['class_id']] = [];
    }
}
$classMaterials = [];
$materialsTableExists = in_array('class_materials', $tables);
if ($materialsTableExists) {
    // Get columns for class_materials table
    $materialsColumns = [];
    try {
        $stmt = $pdo->query("DESCRIBE class_materials");
        $materialsColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        // If we can't get columns, we'll treat as if no materials table
        $materialsTableExists = false;
    }
    
    if ($materialsTableExists) {
        // Build SELECT query for materials dynamically
        $materialsSelect = ['id', 'title'];
        
        // Add file_path if it exists
        if (in_array('file_path', $materialsColumns)) {
            $materialsSelect[] = 'file_path';
        } else {
            $materialsSelect[] = "'' as file_path";
        }
        
        // Add effective_month if it exists
        if (in_array('effective_month', $materialsColumns)) {
            $materialsSelect[] = 'effective_month';
        } else {
            $materialsSelect[] = "NULL as effective_month";
        }
        
        // Add date column - check for various possible names
        if (in_array('uploaded_date', $materialsColumns)) {
            $materialsSelect[] = 'uploaded_date as material_date';
        } elseif (in_array('created_at', $materialsColumns)) {
            $materialsSelect[] = 'created_at as material_date';
        } elseif (in_array('date_added', $materialsColumns)) {
            $materialsSelect[] = 'date_added as material_date';
        } elseif (in_array('upload_date', $materialsColumns)) {
            $materialsSelect[] = 'upload_date as material_date';
        } else {
            $materialsSelect[] = "CURDATE() as material_date";
        }
        
        $materialsQuery = "SELECT " . implode(', ', $materialsSelect) . " FROM class_materials WHERE class_id = ? ORDER BY material_date DESC";
        
        foreach ($enrolledClasses as $class) {
            $stmt = $pdo->prepare($materialsQuery);
            $stmt->execute([$class['class_id']]);
            $materials = $stmt->fetchAll();
            $classMaterials[$class['class_id']] = $materials;
        }
    }
} else {
    // If materials table doesn't exist, create empty arrays for each class
    foreach ($enrolledClasses as $class) {
        $classMaterials[$class['class_id']] = [];
    }
}
// Get paid months for each class - FIXED VERSION
$classPaidMonths = [];
$feesTableExists = in_array('fees', $tables);
if ($feesTableExists) {
    // Get columns for fees table
    $feesColumns = [];
    try {
        $stmt = $pdo->query("DESCRIBE fees");
        $feesColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        // If we can't get columns, we'll treat as if no fees table
        $feesTableExists = false;
    }
    
    if ($feesTableExists) {
        // Check if fee_month column exists
        if (in_array('fee_month', $feesColumns)) {
            foreach ($enrolledClasses as $class) {
                // Get all paid months, normalizing the format
                $stmt = $pdo->prepare("SELECT DISTINCT 
                    CASE 
                        WHEN fee_month LIKE '%-%' THEN DATE_FORMAT(STR_TO_DATE(fee_month, '%Y-%m'), '%Y-%m')
                        WHEN fee_month LIKE '%/%' THEN DATE_FORMAT(STR_TO_DATE(fee_month, '%Y/%m'), '%Y-%m')
                        ELSE DATE_FORMAT(STR_TO_DATE(CONCAT(fee_month, '-01'), '%Y-%m-%d'), '%Y-%m')
                    END as normalized_month
                    FROM fees 
                    WHERE student_id = ? AND class_id = ? AND status = 'paid'");
                $stmt->execute([$studentId, $class['class_id']]);
                $paidMonths = $stmt->fetchAll(PDO::FETCH_COLUMN);
                $classPaidMonths[$class['class_id']] = $paidMonths;
            }
        } else {
            // If fee_month doesn't exist, assume all months are paid
            foreach ($enrolledClasses as $class) {
                $classPaidMonths[$class['class_id']] = ['all'];
            }
        }
    } else {
        // If fees table doesn't exist, assume all months are paid
        foreach ($enrolledClasses as $class) {
            $classPaidMonths[$class['class_id']] = ['all'];
        }
    }
} else {
    // If fees table doesn't exist, assume all months are paid
    foreach ($enrolledClasses as $class) {
        $classPaidMonths[$class['class_id']] = ['all'];
    }
}
// Get quizzes for each class
$classQuizzes = [];
$quizzesTableExists = in_array('quizzes', $tables);
if ($quizzesTableExists) {
    // Get columns for quizzes table
    $quizzesColumns = [];
    try {
        $stmt = $pdo->query("DESCRIBE quizzes");
        $quizzesColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        // If we can't get columns, we'll treat as if no quizzes table
        $quizzesTableExists = false;
    }
    
    if ($quizzesTableExists) {
        // Build SELECT query for quizzes dynamically
        $quizzesSelect = ['id', 'title'];
        
        // Add due_date if it exists
        if (in_array('due_date', $quizzesColumns)) {
            $quizzesSelect[] = 'due_date';
        } else {
            $quizzesSelect[] = "NULL as due_date";
        }
        
        // Add deadline_date if it exists (this is what we need to filter on)
        if (in_array('deadline_date', $quizzesColumns)) {
            $quizzesSelect[] = 'deadline_date';
        } else {
            $quizzesSelect[] = "NULL as deadline_date";
        }
        
        // Add duration if it exists
        if (in_array('duration', $quizzesColumns)) {
            $quizzesSelect[] = 'duration';
        } else {
            $quizzesSelect[] = "NULL as duration";
        }
        
        // Add date column - check for various possible names
        if (in_array('created_at', $quizzesColumns)) {
            $quizzesSelect[] = 'created_at as quiz_date';
        } elseif (in_array('date_added', $quizzesColumns)) {
            $quizzesSelect[] = 'date_added as quiz_date';
        } elseif (in_array('quiz_date', $quizzesColumns)) {
            $quizzesSelect[] = 'quiz_date';
        } else {
            $quizzesSelect[] = "CURDATE() as quiz_date";
        }
        
        // Build WHERE clause to exclude quizzes with passed deadlines
        $whereClause = "WHERE class_id = ?";
        if (in_array('deadline_date', $quizzesColumns)) {
            $whereClause .= " AND deadline_date >= NOW()";
        }
        
        $quizzesQuery = "SELECT " . implode(', ', $quizzesSelect) . " FROM quizzes " . $whereClause . " ORDER BY quiz_date DESC LIMIT 3";
        
        foreach ($enrolledClasses as $class) {
            $stmt = $pdo->prepare($quizzesQuery);
            $stmt->execute([$class['class_id']]);
            $quizzes = $stmt->fetchAll();
            $classQuizzes[$class['class_id']] = $quizzes;
        }
    }
} else {
    // If quizzes table doesn't exist, create empty arrays for each class
    foreach ($enrolledClasses as $class) {
        $classQuizzes[$class['class_id']] = [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Details - Student Portal</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: #333;
        }
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        .sidebar {
            width: 260px;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 20px 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 4px 0 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        .sidebar-header {
            padding: 0 20px 30px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .user-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: white;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            color: #4facfe;
        }
        .sidebar-header h2 {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .sidebar-header p {
            opacity: 0.9;
            font-size: 14px;
        }
        .nav-menu {
            list-style: none;
            padding: 20px 0;
        }
        .nav-item {
            margin-bottom: 5px;
        }
        .nav-link {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        .nav-link.active {
            background: rgba(255,255,255,0.2);
            color: white;
        }
        .nav-link i {
            width: 20px;
            margin-right: 15px;
        }
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 20px;
            transition: margin-left 0.3s ease;
        }
        .mobile-header {
            display: none;
            background: white;
            padding: 15px 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            justify-content: space-between;
            align-items: center;
        }
        .menu-toggle {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 10px 15px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        .menu-toggle:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .page-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .page-title h1 {
            font-size: 28px;
            color: #333;
            margin-bottom: 5px;
        }
        .page-title p {
            color: #666;
            font-size: 16px;
        }
        .back-btn {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .back-btn i {
            margin-right: 8px;
        }
        .class-grid {
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 25px;
            display: grid;
        }
        .class-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s ease;
            overflow: hidden;
        }
        .class-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        .class-header {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .class-name {
            font-size: 22px;
            font-weight: 700;
        }
        .class-status {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            background: rgba(255,255,255,0.2);
        }
        .tabs {
            display: flex;
            border-bottom: 1px solid #e9ecef;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .tab {
            flex: 1;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            font-weight: 500;
            color: #666;
            transition: all 0.3s ease;
            border-bottom: 3px solid transparent;
            white-space: nowrap;
            min-width: 100px;
        }
        .tab:hover {
            color: #4facfe;
            background: rgba(79, 172, 254, 0.05);
        }
        .tab.active {
            color: #4facfe;
            border-bottom-color: #4facfe;
        }
        .tab-content {
            padding: 20px;
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .materials-list {
            list-style: none;
        }
        .material-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }
        .material-item:hover {
            border-color: #4facfe;
            box-shadow: 0 2px 8px rgba(79, 172, 254, 0.1);
            transform: translateY(-2px);
        }
        .material-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            flex-shrink: 0;
        }
        .material-content {
            flex: 1;
        }
        .material-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
        }
        .material-date {
            font-size: 12px;
            color: #666;
        }
        .material-actions {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 5px;
        }
        .material-download {
            color: #4facfe;
            font-size: 18px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .material-download:hover {
            color: #0056b3;
        }
        .payment-required {
            font-size: 12px;
            color: #dc3545;
            background: #f8d7da;
            padding: 4px 8px;
            border-radius: 4px;
            text-align: center;
        }
        .free-material {
            font-size: 12px;
            color: #28a745;
            background: #d4edda;
            padding: 4px 8px;
            border-radius: 4px;
            text-align: center;
        }
        .pay-now-btn {
            background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .pay-now-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(255, 152, 0, 0.4);
        }
        .pay-now-btn i {
            margin-right: 4px;
        }
        .attendance-stats {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        .attendance-stat {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            flex: 1;
            margin: 0 5px;
        }
        .attendance-stat:first-child {
            margin-left: 0;
        }
        .attendance-stat:last-child {
            margin-right: 0;
        }
        .stat-value {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .present-value {
            color: #28a745;
        }
        .absent-value {
            color: #dc3545;
        }
        .total-value {
            color: #4facfe;
        }
        .stat-label {
            font-size: 12px;
            color: #666;
        }
        .attendance-percentage {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            margin-bottom: 15px;
        }
        .percentage-value {
            font-size: 28px;
            font-weight: 700;
        }
        .percentage-label {
            font-size: 14px;
            opacity: 0.9;
        }
        .assignment-list {
            list-style: none;
        }
        .assignment-item {
            padding: 15px;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }
        .assignment-item:hover {
            border-color: #4facfe;
            box-shadow: 0 2px 8px rgba(79, 172, 254, 0.1);
        }
        .assignment-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }
        .assignment-date {
            font-size: 14px;
            color: #666;
            display: flex;
            align-items: center;
        }
        .assignment-date i {
            margin-right: 5px;
            color: #4facfe;
        }
        .quiz-list {
            list-style: none;
        }
        .quiz-item {
            padding: 15px;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        .quiz-item:hover {
            border-color: #4facfe;
            box-shadow: 0 2px 8px rgba(79, 172, 254, 0.1);
            transform: translateY(-2px);
        }
        .quiz-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: linear-gradient(135deg, #9c27b0 0%, #673ab7 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            flex-shrink: 0;
        }
        .quiz-content {
            flex: 1;
        }
        .quiz-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
        }
        .quiz-details {
            font-size: 12px;
            color: #666;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .quiz-detail {
            display: flex;
            align-items: center;
        }
        .quiz-detail i {
            margin-right: 5px;
            color: #9c27b0;
        }
        .quiz-actions {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 5px;
        }
        .quiz-btn {
            background: linear-gradient(135deg, #9c27b0 0%, #673ab7 100%);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .quiz-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(103, 58, 183, 0.4);
        }
        .quiz-btn i {
            margin-right: 4px;
        }
        .class-actions {
            padding: 15px 20px;
            background: #f8f9fa;
            display: flex;
            gap: 10px;
        }
        .class-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .class-btn i {
            margin-right: 5px;
        }
        .btn-materials {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-materials:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-attendance {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        .btn-attendance:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
        }
        .empty-state {
            text-align: center;
            padding: 30px 20px;
            color: #999;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        .empty-state h3 {
            font-size: 18px;
            margin-bottom: 5px;
            color: #666;
        }
        .empty-state p {
            font-size: 14px;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .class-grid {
                grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .class-grid {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
            .page-title h1 {
                font-size: 24px;
            }
            .class-name {
                font-size: 20px;
            }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
                padding: 70px 15px 20px;
            }
            .mobile-header {
                display: flex;
                margin-top: -42px;
            }
            .page-header {
                flex-direction: column;
                text-align: center;
            }
            .back-btn {
                margin-top: 15px;
            }
            .class-grid {
                grid-template-columns: 1fr;
            }
            .attendance-stat {
                margin: 0 2px;
                padding: 10px;
            }
            .stat-value {
                font-size: 20px;
            }
            .percentage-value {
                font-size: 24px;
            }
            .tab {
                font-size: 14px;
                padding: 12px 10px;
            }
            .material-item {
                flex-direction: column;
                align-items: flex-start;
            }
            .material-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            .material-actions {
                align-items: flex-start;
                margin-top: 10px;
                width: 100%;
            }
            .quiz-item {
                flex-direction: column;
                align-items: flex-start;
            }
            .quiz-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            .quiz-actions {
                align-items: flex-start;
                margin-top: 10px;
                width: 100%;
            }
            .class-actions {
                flex-direction: column;
            }
        }
        
        @media (max-width: 480px) {
            .page-title h1 {
                font-size: 22px;
            }
            .class-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .class-status {
                margin-top: 10px;
            }
            .attendance-stats {
                flex-direction: column;
            }
            .attendance-stat {
                margin: 0 0 10px;
            }
            .attendance-stat:last-child {
                margin-bottom: 0;
            }
            .tab {
                font-size: 12px;
                padding: 10px 5px;
                min-width: 80px;
            }
            .material-item, .quiz-item {
                padding: 12px;
            }
            .empty-state {
                padding: 20px 15px;
            }
            .empty-state i {
                font-size: 36px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php require_once '../student/student_sidebar.php';?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>My Classes</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>My Classes</h1>
                    <p>View your enrolled classes and details</p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <!-- Class Cards -->
            <?php if (empty($enrolledClasses)): ?>
                <div class="empty-state">
                    <i class="fas fa-chalkboard"></i>
                    <h3>No Classes Found</h3>
                    <p>You are not enrolled in any classes at the moment. Please contact your administrator if you believe this is an error.</p>
                </div>
            <?php else: ?>
                <div class="class-grid">
                    <?php foreach ($enrolledClasses as $class): ?>
                        <?php 
                        $attendance = $attendanceSummary[$class['class_id']];
                        $assignments = $upcomingAssignments[$class['class_id']];
                        $materials = $classMaterials[$class['class_id']];
                        $quizzes = $classQuizzes[$class['class_id']];
                        $paidMonths = $classPaidMonths[$class['class_id']];
                        
                        // Calculate attendance percentage
                        $attendancePercentage = 0;
                        if ($attendance['total_sessions'] > 0) {
                            $attendancePercentage = round(($attendance['present_count'] / $attendance['total_sessions']) * 100);
                        }
                        
                        // Get teacher name
                        $teacherName = "Not assigned";
                        if (!empty($class['teacher_name'])) {
                            $teacherName = htmlspecialchars($class['teacher_name']);
                        }
                        ?>
                        <div class="class-card">
                            <div class="class-header">
                                <h2 class="class-name"><?php echo htmlspecialchars($class['name']); ?></h2>
                                <span class="class-status">Active</span>
                            </div>
                            
                            <!-- Tabs -->
                            <div class="tabs">
                                <div class="tab active" onclick="openTab(event, 'materials-<?php echo $class['class_id']; ?>')">
                                    <i class="fas fa-book"></i> Materials
                                </div>
                                <div class="tab" onclick="openTab(event, 'attendance-<?php echo $class['class_id']; ?>')">
                                    <i class="fas fa-chart-line"></i> Attendance
                                </div>
                                <div class="tab" onclick="openTab(event, 'assignments-<?php echo $class['class_id']; ?>')">
                                    <i class="fas fa-tasks"></i> Assignments
                                </div>
                                <div class="tab" onclick="openTab(event, 'quizzes-<?php echo $class['class_id']; ?>')">
                                    <i class="fas fa-question-circle"></i> Quizzes
                                </div>
                            </div>
                            
                            <!-- Tab Content -->
                            <div id="materials-<?php echo $class['class_id']; ?>" class="tab-content active">
                                <?php if (empty($materials)): ?>
                                    <div class="empty-state">
                                        <i class="fas fa-folder-open"></i>
                                        <h3>No Materials</h3>
                                        <p>No materials available for this class yet.</p>
                                    </div>
                                <?php else: ?>
                                    <ul class="materials-list">
                                        <?php foreach ($materials as $material): ?>
    <?php 
    // Normalize the effective_month for comparison
    $normalizedEffectiveMonth = null;
    if (!empty($material['effective_month'])) {
        // Handle different date formats
        if (preg_match('/^\d{4}-\d{1,2}$/', $material['effective_month'])) {
            // Already in YYYY-MM format
            $normalizedEffectiveMonth = $material['effective_month'];
        } elseif (preg_match('/^\d{4}\/\d{1,2}$/', $material['effective_month'])) {
            // Convert YYYY/MM to YYYY-MM
            $normalizedEffectiveMonth = str_replace('/', '-', $material['effective_month']);
        } else {
            // Try to parse as a date and format as YYYY-MM
            try {
                $date = new DateTime($material['effective_month']);
                $normalizedEffectiveMonth = $date->format('Y-m');
            } catch (Exception $e) {
                $normalizedEffectiveMonth = $material['effective_month'];
            }
        }
    }
    
    // Check if student has paid for this material
    $canDownload = false;
    $paymentStatus = 'free';
    
    // If effective_month is not set or is null, material is free
    if (empty($material['effective_month'])) {
        $canDownload = true;
        $paymentStatus = 'free';
    } 
    // If all months are paid (or fees table doesn't exist)
    elseif (in_array('all', $classPaidMonths[$class['class_id']])) {
        $canDownload = true;
        $paymentStatus = 'paid';
    }
    // If specific month is paid
    elseif (in_array($normalizedEffectiveMonth, $classPaidMonths[$class['class_id']])) {
        $canDownload = true;
        $paymentStatus = 'paid';
    }
    // Otherwise, payment is required
    else {
        $canDownload = false;
        $paymentStatus = 'required';
    }
    ?>
    <li class="material-item">
        <div class="material-icon">
            <i class="fas fa-file-alt"></i>
        </div>
        <div class="material-content">
            <div class="material-title"><?php echo htmlspecialchars($material['title']); ?></div>
            <div class="material-date">
                <?php echo date('M d, Y', strtotime($material['material_date'])); ?>
                <?php if (!empty($material['effective_month'])): ?>
                    • Effective: <?php echo date('F Y', strtotime($material['effective_month'] . '-01')); ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="material-actions">
            <?php if ($canDownload): ?>
                <a href="<?php echo htmlspecialchars($material['file_path']); ?>" target="_blank" class="material-download">
                    <i class="fas fa-download"></i>
                </a>
                <span class="free-material">Free Access</span>
            <?php else: ?>
                <div class="material-download" style="color: #999; cursor: not-allowed;">
                    <i class="fas fa-lock"></i>
                </div>
                <span class="payment-required">Payment Required</span>
                <a href="fee_status.php" class="pay-now-btn">
                    <i class="fas fa-credit-card"></i> Pay Now
                </a>
            <?php endif; ?>
        </div>
    </li>
<?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            
                            <div id="attendance-<?php echo $class['class_id']; ?>" class="tab-content">
                                <div class="attendance-percentage">
                                    <div class="percentage-value"><?php echo $attendancePercentage; ?>%</div>
                                    <div class="percentage-label">Attendance Rate</div>
                                </div>
                                
                                <div class="attendance-stats">
                                    <div class="attendance-stat">
                                        <div class="stat-value present-value"><?php echo $attendance['present_count']; ?></div>
                                        <div class="stat-label">Present</div>
                                    </div>
                                    <div class="attendance-stat">
                                        <div class="stat-value absent-value"><?php echo $attendance['absent_count']; ?></div>
                                        <div class="stat-label">Absent</div>
                                    </div>
                                    <div class="attendance-stat">
                                        <div class="stat-value total-value"><?php echo $attendance['total_sessions']; ?></div>
                                        <div class="stat-label">Total</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="assignments-<?php echo $class['class_id']; ?>" class="tab-content">
                                <?php if (empty($assignments)): ?>
                                    <div class="empty-state">
                                        <i class="fas fa-clipboard-list"></i>
                                        <h3>No Assignments</h3>
                                        <p>No upcoming assignments for this class.</p>
                                    </div>
                                <?php else: ?>
                                    <ul class="assignment-list">
                                        <?php foreach ($assignments as $assignment): ?>
                                            <li class="assignment-item">
                                                <div class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></div>
                                                <div class="assignment-date">
                                                    <i class="fas fa-calendar-alt"></i>
                                                    Due: <?php echo date('M d, Y', strtotime($assignment['due_date'])); ?>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            
                            <div id="quizzes-<?php echo $class['class_id']; ?>" class="tab-content">
                                <?php if (empty($quizzes)): ?>
                                    <div class="empty-state">
                                        <i class="fas fa-question-circle"></i>
                                        <h3>No Quizzes</h3>
                                        <p>No quizzes available for this class yet.</p>
                                    </div>
                                <?php else: ?>
                                    <ul class="quiz-list">
                                        <?php foreach ($quizzes as $quiz): ?>
                                            <li class="quiz-item">
                                                <div class="quiz-icon">
                                                    <i class="fas fa-question-circle"></i>
                                                </div>
                                                <div class="quiz-content">
                                                    <div class="quiz-title"><?php echo htmlspecialchars($quiz['title']); ?></div>
                                                    <div class="quiz-details">
                                                        <div class="quiz-detail">
                                                            <i class="fas fa-calendar-alt"></i>
                                                            <?php echo !empty($quiz['due_date']) ? date('M d, Y', strtotime($quiz['due_date'])) : 'No due date'; ?>
                                                        </div>
                                                        <?php if (!empty($quiz['duration'])): ?>
                                                            <div class="quiz-detail">
                                                                <i class="fas fa-clock"></i>
                                                                <?php echo htmlspecialchars($quiz['duration']); ?> mins
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="quiz-actions">
                                                    <a href="take_quiz.php?quiz_id=<?php echo $quiz['id']; ?>" class="quiz-btn">
                                                        <i class="fas fa-play"></i> Start
                                                    </a>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            
                            <div class="class-actions">
                                <a href="student_materials.php?class_id=<?php echo $class['class_id']; ?>" class="class-btn btn-materials">
                                    <i class="fas fa-book"></i> All Materials
                                </a>
                                <a href="attendance.php?class_id=<?php echo $class['class_id']; ?>" class="class-btn btn-attendance">
                                    <i class="fas fa-check-square"></i> Attendance
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    <script>
        // Mobile menu toggle
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');
            
            menuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('active');
            });
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const isClickInsideSidebar = sidebar.contains(event.target);
                const isClickOnToggle = menuToggle.contains(event.target);
                
                if (!isClickInsideSidebar && !isClickOnToggle && sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            });
        });
        
        function openTab(evt, tabName) {
            // Get all elements with class="tab-content" and hide them
            var tabContents = document.getElementsByClassName("tab-content");
            for (var i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove("active");
            }
            
            // Get all elements with class="tab" and remove the class "active"
            var tabs = document.getElementsByClassName("tab");
            for (var i = 0; i < tabs.length; i++) {
                tabs[i].classList.remove("active");
            }
            
            // Show the specific tab content
            document.getElementById(tabName).classList.add("active");
            
            // Add the "active" class to the button that opened the tab
            evt.currentTarget.classList.add("active");
        }
    </script>
</body>
</html>