<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get class_id and enrollment_id from URL
$class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$enrollment_id = isset($_GET['enrollment_id']) ? (int)$_GET['enrollment_id'] : 0;
// Validate parameters
if ($class_id <= 0 || $enrollment_id <= 0) {
    $_SESSION['error'] = "Invalid class or enrollment ID.";
    header("Location: view_classes.php");
    exit();
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Verify student is enrolled in this class
$stmt = $pdo->prepare("SELECT * FROM enrollments WHERE id = ? AND student_id = ? AND class_id = ?");
$stmt->execute([$enrollment_id, $student['id'], $class_id]);
$enrollment = $stmt->fetch();
if (!$enrollment) {
    $_SESSION['error'] = "You are not enrolled in this class.";
    header("Location: view_classes.php");
    exit();
}
// Get class details
$stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();
if (!$class) {
    $_SESSION['error'] = "Class not found.";
    header("Location: view_classes.php");
    exit();
}
// Check if materials table has required columns
$hasDeadlineColumn = false;
$hasEffectiveMonthColumn = false;
try {
    $stmt = $pdo->query("DESCRIBE class_materials");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('access_deadline', $columns)) {
        $hasDeadlineColumn = true;
    }
    if (in_array('effective_month', $columns)) {
        $hasEffectiveMonthColumn = true;
    }
} catch (PDOException $e) {
    // Table might not exist or other error
}
// Get filter parameters
$filter_month = isset($_GET['filter_month']) ? $_GET['filter_month'] : '';
// Build query based on filter
$query = "SELECT cm.* FROM class_materials cm WHERE cm.class_id = ?";
$params = [$class_id];
if (!empty($filter_month)) {
    if ($hasEffectiveMonthColumn) {
        $query .= " AND (DATE_FORMAT(upload_date, '%Y-%m') = ? OR DATE_FORMAT(effective_month, '%Y-%m') = ?)";
        $params[] = $filter_month;
        $params[] = $filter_month;
    } else {
        $query .= " AND DATE_FORMAT(upload_date, '%Y-%m') = ?";
        $params[] = $filter_month;
    }
}
$query .= " ORDER BY COALESCE(effective_month, upload_date) DESC, upload_date DESC";
// Get class materials
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$materials = $stmt->fetchAll();
// Get fee payment status for this class
$classHasFee = !empty($class['class_fee']) && $class['class_fee'] > 0;
// Get all months for which the student has paid the fee for this class
$stmt = $pdo->prepare("SELECT fee_month FROM fees WHERE student_id = ? AND class_id = ? AND status = 'paid'");
$stmt->execute([$student['id'], $class_id]);
$paidMonths = $stmt->fetchAll(PDO::FETCH_COLUMN);
// Get all months that have materials for the filter dropdown
$months_query = "SELECT DISTINCT DATE_FORMAT(COALESCE(effective_month, upload_date), '%Y-%m') as month 
                FROM class_materials 
                WHERE class_id = ? 
                ORDER BY month DESC";
$months_stmt = $pdo->prepare($months_query);
$months_stmt->execute([$class_id]);
$available_months = $months_stmt->fetchAll(PDO::FETCH_COLUMN);
// Group materials by month
$materials_by_month = [];
foreach ($materials as $material) {
    $month_key = date('Y-m', strtotime($material['effective_month'] ?? $material['upload_date']));
    if (!isset($materials_by_month[$month_key])) {
        $materials_by_month[$month_key] = [];
    }
    $materials_by_month[$month_key][] = $material;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Materials - Student Portal</title>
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
        /* Sidebar Styles */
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
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 20px;
            transition: margin-left 0.3s ease;
        }
        
        /* Mobile Menu Toggle Button */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1001;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            font-size: 20px;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            transition: all 0.3s ease;
        }
        .mobile-menu-toggle:hover {
            transform: scale(1.05);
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
        .class-overview {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .overview-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .overview-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
        }
        .overview-title {
            font-size: 24px;
            font-weight: 600;
            color: #333;
        }
        .class-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .info-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            border-left: 4px solid #667eea;
        }
        .info-card h4 {
            color: #667eea;
            margin-bottom: 10px;
            font-size: 16px;
        }
        .info-card p {
            color: #555;
            font-size: 15px;
        }
        .class-description {
            background: #f0f8ff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        .class-description h4 {
            color: #4facfe;
            margin-bottom: 10px;
            font-size: 16px;
        }
        .fee-info {
            background: #f0f8ff;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .fee-amount {
            font-size: 20px;
            font-weight: 600;
            color: #667eea;
        }
        .fee-method {
            font-size: 14px;
            color: #666;
        }
        .no-date {
            color: #999;
            font-style: italic;
        }
        .tabs-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        .tabs-nav {
            display: flex;
            background: #f8f9fa;
            border-bottom: 1px solid #e9ecef;
        }
        .tab-btn {
            flex: 1;
            padding: 15px 20px;
            background: none;
            border: none;
            font-size: 16px;
            font-weight: 500;
            color: #666;
            cursor: pointer;
            transition: all 0.3s ease;
            border-bottom: 3px solid transparent;
        }
        .tab-btn:hover {
            background: #e9ecef;
            color: #333;
        }
        .tab-btn.active {
            color: #4facfe;
            border-bottom-color: #4facfe;
        }
        .tab-btn i {
            margin-right: 8px;
        }
        .tab-content {
            padding: 25px;
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
        }
        .section-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(79, 172, 254, 0.1);
            color: #4facfe;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
        }
        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
        }
        /* Filter Section */
        .filter-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .filter-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .filter-group label {
            font-weight: 600;
            color: #555;
        }
        .filter-group select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: white;
        }
        .btn-reset {
            background: #6c757d;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-reset:hover {
            background: #5a6268;
        }
        /* Month Section */
        .month-section {
            margin-bottom: 25px;
        }
        .month-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        .month-title {
            font-size: 18px;
            font-weight: 600;
            color: #4facfe;
            display: flex;
            align-items: center;
        }
        .month-title i {
            margin-right: 8px;
        }
        .month-count {
            background: #e9ecef;
            color: #495057;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .item-list {
            display: grid;
            gap: 15px;
        }
        .file-item {
            display: flex;
            align-items: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            border-left: 4px solid #4facfe;
            transition: transform 0.3s ease;
        }
        .file-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .file-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: white;
            color: #4facfe;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
        }
        .file-info {
            flex: 1;
        }
        .file-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
            font-size: 16px;
        }
        .file-meta {
            font-size: 14px;
            color: #666;
        }
        .file-actions {
            display: flex;
            gap: 10px;
            flex-direction: column;
            align-items: flex-end;
        }
        .file-btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .file-btn i {
            margin-right: 5px;
        }
        .file-download {
            background: #d4edda;
            color: #155724;
        }
        .file-download:hover {
            background: #c3e6cb;
        }
        .file-view {
            background: #d1ecf1;
            color: #0c5460;
        }
        .file-view:hover {
            background: #bee5eb;
        }
        .material-details {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            border-left: 4px solid #4facfe;
        }
        .material-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 10px;
            font-size: 14px;
            color: #666;
        }
        .meta-item {
            display: flex;
            align-items: center;
        }
        .meta-item i {
            margin-right: 5px;
            color: #4facfe;
        }
        .fee-month-badge {
            background: #e3f2fd;
            color: #0d47a1;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 5px;
        }
        .file-preview {
            margin-top: 15px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px dashed #dee2e6;
        }
        .preview-image {
            max-width: 100%;
            max-height: 200px;
            border-radius: 5px;
            display: block;
            margin: 0 auto;
        }
        .preview-placeholder {
            text-align: center;
            color: #6c757d;
            padding: 20px;
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .deadline-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 5px;
        }
        .deadline-active {
            background: #fff3cd;
            color: #856404;
        }
        .deadline-expired {
            background: #f8d7da;
            color: #721c24;
        }
        .fee-notice {
            background: #fff3cd;
            color: #856404;
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            width: 100%;
            font-size: 14px;
        }
        .fee-notice i {
            margin-right: 10px;
            font-size: 16px;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .page-title h1 {
                font-size: 24px;
            }
            .overview-title {
                font-size: 22px;
            }
            .class-info {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 22px;
            }
            .overview-title {
                font-size: 20px;
            }
            .class-info {
                grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            }
            .file-name {
                font-size: 15px;
            }
        }
        
        @media (max-width: 768px) {
            .mobile-menu-toggle {
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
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
                padding: 20px;
            }
            
            .back-btn {
                margin-top: 15px;
                align-self: stretch;
            }
            
            .class-overview {
                padding: 20px;
            }
            
            .overview-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .overview-title {
                font-size: 18px;
            }
            
            .class-info {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .tabs-nav {
                flex-wrap: wrap;
            }
            
            .tab-btn {
                flex: 1 0 50%;
            }
            
            .filter-section {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .file-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .file-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .file-actions {
                flex-direction: row;
                align-items: center;
                margin-top: 10px;
                width: 100%;
            }
            
            .file-btn {
                flex: 1;
            }
            
            .material-details {
                margin-top: 10px;
            }
            
            .material-meta {
                flex-direction: column;
                gap: 8px;
            }
            
            .fee-notice {
                flex-direction: column;
                text-align: center;
            }
            
            .fee-notice i {
                margin-right: 0;
                margin-bottom: 8px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .page-header {
                padding: 15px;
            }
            
            .page-title h1 {
                font-size: 20px;
            }
            
            .class-overview {
                padding: 15px;
            }
            
            .overview-header {
                margin-bottom: 10px;
                padding-bottom: 8px;
            }
            
            .overview-icon {
                width: 40px;
                height: 40px;
                margin-right: 10px;
                font-size: 20px;
            }
            
            .overview-title {
                font-size: 18px;
            }
            
            .info-card {
                padding: 12px;
            }
            
            .info-card h4 {
                font-size: 14px;
            }
            
            .info-card p {
                font-size: 14px;
            }
            
            .class-description {
                padding: 12px;
            }
            
            .class-description h4 {
                font-size: 14px;
            }
            
            .fee-info {
                flex-direction: column;
                gap: 8px;
                align-items: flex-start;
            }
            
            .tabs-container {
                margin-bottom: 15px;
            }
            
            .tab-btn {
                padding: 12px 15px;
                font-size: 14px;
            }
            
            .tab-content {
                padding: 15px;
            }
            
            .section-header {
                margin-bottom: 15px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .filter-section {
                padding: 12px;
            }
            
            .filter-group {
                flex-direction: column;
                align-items: flex-start;
                width: 100%;
            }
            
            .filter-group select {
                width: 100%;
            }
            
            .btn-reset {
                width: 100%;
                margin-top: 10px;
            }
            
            .month-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            
            .month-title {
                font-size: 16px;
            }
            
            .file-item {
                padding: 12px;
            }
            
            .file-icon {
                width: 40px;
                height: 40px;
                font-size: 20px;
            }
            
            .file-name {
                font-size: 14px;
            }
            
            .file-meta {
                font-size: 12px;
            }
            
            .file-actions {
                margin-top: 8px;
            }
            
            .file-btn {
                padding: 6px 10px;
                font-size: 12px;
            }
            
            .material-details {
                padding: 12px;
            }
            
            .material-meta {
                font-size: 12px;
            }
            
            .preview-image {
                max-height: 150px;
            }
            
            .empty-state {
                padding: 30px 15px;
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
                    <h1>Class Materials</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1><?= htmlspecialchars($class['name']) ?></h1>
                    <p>Class materials and resources</p>
                </div>
                <a href="view_classes.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Classes
                </a>
            </div>
            
            <!-- Class Overview -->
            <div class="class-overview">
                <div class="overview-header">
                    <div class="overview-icon">
                        <i class="fas fa-chalkboard"></i>
                    </div>
                    <h2 class="overview-title">Class Overview</h2>
                </div>
                
                <div class="class-info">
                    <div class="info-card">
                        <h4>Subject</h4>
                        <p><?= htmlspecialchars($class['subject'] ?? 'Not specified') ?></p>
                    </div>
                    
                    <div class="info-card">
                        <h4>Class Time</h4>
                        <p><?= htmlspecialchars($class['class_time'] ?? 'Not set') ?></p>
                    </div>
                    
                    <div class="info-card">
                        <h4>Class Method</h4>
                        <p><?= htmlspecialchars($class['class_method'] ?? 'Not specified') ?></p>
                    </div>
                    
                    <div class="info-card">
                        <h4>Start Date</h4>
                        <p>
                            <?php 
                            if (!empty($class['start_date']) && $class['start_date'] != '0000-00-00') {
                                echo date('M d, Y', strtotime($class['start_date']));
                            } else {
                                echo '<span class="no-date">Not set</span>';
                            }
                            ?>
                        </p>
                    </div>
                    
                    <div class="info-card">
                        <h4>Status</h4>
                        <p>
                            <span class="status-badge status-<?= $class['status'] ?>">
                                <?= ucfirst($class['status']) ?>
                            </span>
                        </p>
                    </div>
                </div>
                
                <?php if (!empty($class['description'])): ?>
                    <div class="class-description">
                        <h4><i class="fas fa-info-circle"></i> Description</h4>
                        <p><?= htmlspecialchars($class['description']) ?></p>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($class['class_fee']) && $class['class_fee'] > 0): ?>
                    <div class="fee-info">
                        <div class="fee-amount">Rs. <?= number_format($class['class_fee'], 2) ?></div>
                        <div class="fee-method"><?= htmlspecialchars($class['fee_payment_method'] ?? 'Not specified') ?></div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Tabs Container -->
            <div class="tabs-container">
                <div class="tabs-nav">
                    <button class="tab-btn active" data-tab="materials">
                        <i class="fas fa-book"></i> Materials
                    </button>
                </div>
                
                <!-- Materials Tab -->
                <div id="materials" class="tab-content active">
                    <div class="section-header">
                        <div class="section-icon">
                            <i class="fas fa-book"></i>
                        </div>
                        <h3 class="section-title">Class Materials</h3>
                    </div>
                    
                    <!-- Filter Section -->
                    <?php if (!empty($available_months)): ?>
                        <div class="filter-section">
                            <div class="filter-group">
                                <label for="filter_month">Filter by Month:</label>
                                <select id="filter_month" name="filter_month" onchange="window.location.href='view_materials.php?class_id=<?= $class_id ?>&enrollment_id=<?= $enrollment_id ?>&filter_month='+this.value">
                                    <option value="">All Months</option>
                                    <?php foreach ($available_months as $month): ?>
                                        <option value="<?= $month ?>" <?= $filter_month == $month ? 'selected' : '' ?>>
                                            <?= date('F Y', strtotime($month . '-01')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <a href="view_materials.php?class_id=<?= $class_id ?>&enrollment_id=<?= $enrollment_id ?>" class="btn-reset">
                                <i class="fas fa-sync-alt"></i> Reset
                            </a>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (empty($materials)): ?>
                        <div class="empty-state">
                            <i class="fas fa-book"></i>
                            <p>No materials available for this class.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($materials_by_month as $month => $month_materials): ?>
                            <div class="month-section">
                                <div class="month-header">
                                    <div class="month-title">
                                        <i class="fas fa-calendar-alt"></i>
                                        <?= date('F Y', strtotime($month . '-01')) ?>
                                    </div>
                                    <div class="month-count">
                                        <?= count($month_materials) ?> materials
                                    </div>
                                </div>
                                
                                <div class="item-list">
                                    <?php foreach ($month_materials as $material): ?>
                                        <?php
                                        // Determine which month to use for fee payment check
                                        $materialMonth = date('Y-m', strtotime($material['effective_month'] ?? $material['upload_date']));
                                        $hasPaidForMaterialMonth = in_array($materialMonth, $paidMonths);
                                        
                                        // Check if material has a deadline and if it's expired
                                        $isExpired = false;
                                        if ($hasDeadlineColumn && !empty($material['access_deadline'])) {
                                            $deadline = new DateTime($material['access_deadline']);
                                            $now = new DateTime();
                                            $isExpired = $now > $deadline;
                                        }
                                        
                                        // Determine if the student can access this material
                                        $canAccess = !$classHasFee || ($hasPaidForMaterialMonth && !$isExpired);
                                        
                                        // Determine which month to display
                                        $display_month = $material['effective_month'] 
                                            ? date('F Y', strtotime($material['effective_month'])) 
                                            : date('F Y', strtotime($material['upload_date']));
                                        ?>
                                        <div class="file-item">
                                            <div class="file-icon">
                                                <?php
                                                // Set icon based on file type
                                                $fileType = strtolower(pathinfo($material['file_path'], PATHINFO_EXTENSION));
                                                switch($fileType) {
                                                    case 'pdf':
                                                        echo '<i class="fas fa-file-pdf"></i>';
                                                        break;
                                                    case 'doc':
                                                    case 'docx':
                                                        echo '<i class="fas fa-file-word"></i>';
                                                        break;
                                                    case 'xls':
                                                    case 'xlsx':
                                                        echo '<i class="fas fa-file-excel"></i>';
                                                        break;
                                                    case 'ppt':
                                                    case 'pptx':
                                                        echo '<i class="fas fa-file-powerpoint"></i>';
                                                        break;
                                                    case 'jpg':
                                                    case 'jpeg':
                                                    case 'png':
                                                    case 'gif':
                                                        echo '<i class="fas fa-file-image"></i>';
                                                        break;
                                                    case 'mp4':
                                                    case 'mov':
                                                    case 'avi':
                                                        echo '<i class="fas fa-file-video"></i>';
                                                        break;
                                                    case 'mp3':
                                                    case 'wav':
                                                        echo '<i class="fas fa-file-audio"></i>';
                                                        break;
                                                    default:
                                                        echo '<i class="fas fa-file-alt"></i>';
                                                }
                                                ?>
                                            </div>
                                            <div class="file-info">
                                                <div class="file-name">
                                                    <?= htmlspecialchars($material['title']) ?>
                                                    <?php if ($hasDeadlineColumn && !empty($material['access_deadline'])): ?>
                                                        <span class="deadline-badge <?= $isExpired ? 'deadline-expired' : 'deadline-active' ?>">
                                                            <i class="fas fa-<?= $isExpired ? 'lock' : 'clock' ?>"></i>
                                                            <?= $isExpired ? 'Access Expired' : 'Deadline: ' . date('M d, Y', strtotime($material['access_deadline'])) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <span class="fee-month-badge">
                                                        <i class="fas fa-calendar-alt"></i>
                                                        <?= $display_month ?>
                                                    </span>
                                                </div>
                                                <div class="file-meta">
                                                    Uploaded on <?= date('M d, Y', strtotime($material['upload_date'])) ?> 
                                                    | <?= htmlspecialchars($material['file_type']) ?> 
                                                    | <?= round($material['file_size'] / 1024, 2) ?> KB
                                                    <?php if ($hasEffectiveMonthColumn && !empty($material['effective_month'])): ?>
                                                        | Effective: <?= date('M d, Y', strtotime($material['effective_month'])) ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="file-actions">
                                                <?php if ($canAccess): ?>
                                                    <a href="<?= htmlspecialchars($material['file_path']) ?>" class="file-btn file-download" download>
                                                        <i class="fas fa-download"></i> Download
                                                    </a>
                                                    <a href="<?= htmlspecialchars($material['file_path']) ?>" target="_blank" class="file-btn file-view">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                <?php elseif ($isExpired): ?>
                                                    <button class="file-btn" disabled style="background: #f8d7da; color: #721c24;">
                                                        <i class="fas fa-lock"></i> Access Expired
                                                    </button>
                                                <?php elseif (!$hasPaidForMaterialMonth): ?>
                                                    <div class="fee-notice">
                                                        <i class="fas fa-exclamation-triangle"></i>
                                                        <span>Please pay the monthly fee for this class to access the learning materials.</span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <!-- Material Details Section -->
                                        <div class="material-details">
                                            <h4><i class="fas fa-info-circle"></i> Material Details</h4>
                                            <p><?= htmlspecialchars($material['description'] ?? 'No description available.') ?></p>
                                            
                                            <div class="material-meta">
                                                <div class="meta-item">
                                                    <i class="fas fa-calendar"></i>
                                                    Upload Date: <?= date('M d, Y', strtotime($material['upload_date'])) ?>
                                                </div>
                                                <?php if ($hasEffectiveMonthColumn && !empty($material['effective_month'])): ?>
                                                    <div class="meta-item">
                                                        <i class="fas fa-calendar-check"></i>
                                                        Effective Month: <?= date('F Y', strtotime($material['effective_month'])) ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($hasDeadlineColumn && !empty($material['access_deadline'])): ?>
                                                    <div class="meta-item">
                                                        <i class="fas fa-clock"></i>
                                                        Access Deadline: <?= date('M d, Y', strtotime($material['access_deadline'])) ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($classHasFee): ?>
                                                    <div class="meta-item">
                                                        <i class="fas fa-money-bill-wave"></i>
                                                        Fee Status: 
                                                        <?php if ($hasPaidForMaterialMonth): ?>
                                                            <span class="status-badge status-active">Paid</span>
                                                        <?php else: ?>
                                                            <span class="status-badge status-pending">Unpaid</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <!-- File Preview Section -->
                                            <div class="file-preview">
                                                <?php
                                                $fileType = strtolower(pathinfo($material['file_path'], PATHINFO_EXTENSION));
                                                if (in_array($fileType, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                                    <img src="<?= htmlspecialchars($material['file_path']) ?>" alt="Material Preview" class="preview-image">
                                                <?php elseif (in_array($fileType, ['pdf'])): ?>
                                                    <div class="preview-placeholder">
                                                        <i class="fas fa-file-pdf" style="font-size: 48px; color: #dc3545; margin-bottom: 10px;"></i>
                                                        <p>PDF Document Preview</p>
                                                        <p>Click "View" to open the document</p>
                                                    </div>
                                                <?php elseif (in_array($fileType, ['doc', 'docx'])): ?>
                                                    <div class="preview-placeholder">
                                                        <i class="fas fa-file-word" style="font-size: 48px; color: #0d6efd; margin-bottom: 10px;"></i>
                                                        <p>Word Document</p>
                                                        <p>Click "View" to open the document</p>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="preview-placeholder">
                                                        <i class="fas fa-file" style="font-size: 48px; color: #6c757d; margin-bottom: 10px;"></i>
                                                        <p>File Preview Not Available</p>
                                                        <p>Click "View" to open the file</p>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Mobile menu toggle
            const mobileMenuToggle = document.getElementById('mobileMenuToggle');
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');
            
            // Function to toggle sidebar
            function toggleSidebar() {
                sidebar.classList.toggle('active');
            }
            
            // Add event listeners to both toggle buttons
            if (mobileMenuToggle) {
                mobileMenuToggle.addEventListener('click', toggleSidebar);
            }
            
            if (menuToggle) {
                menuToggle.addEventListener('click', toggleSidebar);
            }
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const isClickInsideSidebar = sidebar.contains(event.target);
                const isClickOnToggle = (mobileMenuToggle && mobileMenuToggle.contains(event.target)) || 
                                       (menuToggle && menuToggle.contains(event.target));
                
                if (!isClickInsideSidebar && !isClickOnToggle && sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            });
            
            // Tab functionality
            const tabBtns = document.querySelectorAll('.tab-btn');
            const tabContents = document.querySelectorAll('.tab-content');
            
            tabBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    
                    // Remove active class from all tabs and contents
                    tabBtns.forEach(b => b.classList.remove('active'));
                    tabContents.forEach(c => c.classList.remove('active'));
                    
                    // Add active class to clicked tab and corresponding content
                    this.classList.add('active');
                    document.getElementById(tabId).classList.add('active');
                });
            });
        });
    </script>
</body>
</html>