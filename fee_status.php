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
// Check and add required columns to fees table
try {
    $stmt = $pdo->query("DESCRIBE fees");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $required_columns = [
        'approved' => "TINYINT(1) DEFAULT 0",
        'receipt_path' => "VARCHAR(255) DEFAULT NULL",
        'created_at' => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'updated_at' => "DATETIME NULL",
        'updated_by' => "INT NULL"
    ];
    
    foreach ($required_columns as $column => $definition) {
        if (!in_array($column, $columns)) {
            $pdo->exec("ALTER TABLE fees ADD COLUMN $column $definition");
        }
    }
} catch (PDOException $e) {
    error_log("Error checking/altering fees table: " . $e->getMessage());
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
// Get current month and year
$currentMonth = date('Y-m');
// Get enrolled classes with fee information
$stmt = $pdo->prepare("SELECT e.id as enrollment_id, e.enrollment_date,
                             c.id as class_id, c.name, c.class_fee, c.fee_payment_method,
                             c.status as class_status
                      FROM enrollments e
                      JOIN classes c ON e.class_id = c.id
                      WHERE e.student_id = ? AND c.status = 'active'");
$stmt->execute([$studentId]);
$enrolledClasses = $stmt->fetchAll();
// Pagination and search for fee records
$recordsPerPage = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $recordsPerPage;
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
// Build the base query
$countQuery = "SELECT COUNT(*) as total 
                FROM fees f 
                JOIN classes c ON f.class_id = c.id 
                WHERE f.student_id = ?";
$query = "SELECT f.*, c.name as class_name 
           FROM fees f 
           JOIN classes c ON f.class_id = c.id 
           WHERE f.student_id = ?";
$params = [$studentId];
// Add search conditions if search term is provided
if (!empty($searchTerm)) {
    $query .= " AND (c.name LIKE ? OR f.fee_month LIKE ? OR f.status LIKE ?)";
    $countQuery .= " AND (c.name LIKE ? OR f.fee_month LIKE ? OR f.status LIKE ?)";
    $searchPattern = "%{$searchTerm}%";
    $params[] = $searchPattern;
    $params[] = $searchPattern;
    $params[] = $searchPattern;
}
// Add order by and pagination
$query .= " ORDER BY f.fee_month DESC, f.created_at DESC LIMIT " . (int)$recordsPerPage . " OFFSET " . (int)$offset;
// Get total records count
$countStmt = $pdo->prepare($countQuery);
if (!empty($searchTerm)) {
    $countStmt->execute([$studentId, $searchPattern, $searchPattern, $searchPattern]);
} else {
    $countStmt->execute([$studentId]);
}
$totalRecords = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalRecords / $recordsPerPage);
// Get fee records for current page
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$fees = $stmt->fetchAll();
// Get unpaid classes based on payment method
$unpaidClasses = [];
foreach ($enrolledClasses as $class) {
    if ($class['fee_payment_method'] == 'monthly') {
        // For monthly payments, get all unpaid months from enrollment date to current month
        $enrollmentDate = new DateTime($class['enrollment_date']);
        $currentDate = new DateTime();
        
        // Get all months that should be paid
        $interval = DateInterval::createFromDateString('1 month');
        $period = new DatePeriod($enrollmentDate, $interval, $currentDate);
        
        $unpaidMonths = [];
        foreach ($period as $dt) {
            $monthYear = $dt->format('Y-m');
            
            // Check if this month has been paid
            $stmt = $pdo->prepare("SELECT id FROM fees 
                                  WHERE student_id = ? AND class_id = ? AND fee_month = ? AND status = 'paid'");
            $stmt->execute([$studentId, $class['class_id'], $monthYear]);
            $paid = $stmt->fetch();
            
            if (!$paid) {
                $unpaidMonths[] = $monthYear;
            }
        }
        
        if (!empty($unpaidMonths)) {
            $unpaidClasses[] = [
                'class_id' => $class['class_id'],
                'name' => $class['name'],
                'class_fee' => $class['class_fee'],
                'fee_payment_method' => $class['fee_payment_method'],
                'unpaid_months' => $unpaidMonths
            ];
        }
    } else if ($class['fee_payment_method'] == 'one_time') {
        // For one-time payments, check if any payment exists
        $stmt = $pdo->prepare("SELECT id FROM fees 
                              WHERE student_id = ? AND class_id = ? AND status = 'paid'");
        $stmt->execute([$studentId, $class['class_id']]);
        $paid = $stmt->fetch();
        
        if (!$paid) {
            $unpaidClasses[] = [
                'class_id' => $class['class_id'],
                'name' => $class['name'],
                'class_fee' => $class['class_fee'],
                'fee_payment_method' => $class['fee_payment_method'],
                'unpaid_months' => [date('Y-m')] // Current month for one-time payment
            ];
        }
    }
}
// Calculate fee statistics
$totalFees = 0; // Total of enrolled classes' fees for current month
$paidFees = 0;   // Paid fees for current month
$overdueFees = 0; // Total of all unpaid classes
// Calculate total fees from enrolled classes for current month
foreach ($enrolledClasses as $class) {
    // For monthly classes, add the fee for current month
    if ($class['fee_payment_method'] == 'monthly') {
        $totalFees += $class['class_fee'];
    } 
    // For one-time classes, add the fee only if enrolled in current month or earlier and not paid
    else if ($class['fee_payment_method'] == 'one_time') {
        $enrollmentMonth = date('Y-m', strtotime($class['enrollment_date']));
        if ($enrollmentMonth <= $currentMonth) {
            // Check if already paid
            $stmt = $pdo->prepare("SELECT id FROM fees 
                                  WHERE student_id = ? AND class_id = ? AND status = 'paid'");
            $stmt->execute([$studentId, $class['class_id']]);
            $paid = $stmt->fetch();
            
            if (!$paid) {
                $totalFees += $class['class_fee'];
            }
        }
    }
}
// Calculate paid fees for current month from fees table
foreach ($fees as $fee) {
    // Only consider fees for the current month
    if (!empty($fee['fee_month']) && $fee['fee_month'] == $currentMonth) {
        if ($fee['status'] == 'paid') {
            $paidFees += $fee['amount'];
        }
    }
}
// Calculate overdue fees from all unpaid classes
foreach ($unpaidClasses as $unpaidClass) {
    // For monthly payments, count each unpaid month
    if ($unpaidClass['fee_payment_method'] == 'monthly') {
        // Count all unpaid months
        $overdueFees += $unpaidClass['class_fee'] * count($unpaidClass['unpaid_months']);
    } else {
        // For one-time payments, add the full fee
        $overdueFees += $unpaidClass['class_fee'];
    }
}
// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_payment'])) {
    $class_id = $_POST['class_id'];
    $amount = $_POST['amount'];
    $payment_month = $_POST['payment_month'];
    $payment_type = $_POST['payment_type']; // 'direct' or 'request'
    $created_by = $_SESSION['user_id'];
    
    // Validate receipt upload
    if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] != UPLOAD_ERR_OK) {
        $_SESSION['error'] = "Receipt upload is required. Please upload a receipt image or PDF.";
        header("Location: fee_status.php");
        exit();
    }
    
    $file = $_FILES['receipt'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        $_SESSION['error'] = "Invalid file type. Only JPG, PNG, GIF, and PDF files are allowed.";
        header("Location: fee_status.php");
        exit();
    }
    
    if ($file['size'] > $maxSize) {
        $_SESSION['error'] = "File size exceeds the maximum limit of 5MB.";
        header("Location: fee_status.php");
        exit();
    }
    
    // Handle receipt upload
    $receipt_path = null;
    $uploadDir = '../uploads/receipts/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $fileName = uniqid() . '_' . $file['name'];
    $filePath = $uploadDir . $fileName;
    
    if (!move_uploaded_file($file['tmp_name'], $filePath)) {
        $_SESSION['error'] = "Error uploading receipt. Please try again.";
        header("Location: fee_status.php");
        exit();
    }
    
    $receipt_path = $filePath;
    
    try {
        // Check if payment already exists for this class and month
        $stmt = $pdo->prepare("SELECT id FROM fees 
                              WHERE student_id = ? AND class_id = ? AND fee_month = ?");
        $stmt->execute([$studentId, $class_id, $payment_month]);
        $existingPayment = $stmt->fetch();
        
        if ($existingPayment) {
            $_SESSION['error'] = "Payment already recorded for this class and month.";
        } else {
            // Set payment status to paid (same as admin process)
            $status = 'paid';
            $payment_date = date('Y-m-d'); // Current date as payment date
            $approved = 0; // Requires admin approval
            $updated_by = $created_by; // Student is also the updater
            
            // Insert into fees table with all required fields
            try {
                $stmt = $pdo->prepare("INSERT INTO fees 
                                      (student_id, class_id, amount, fee_month, payment_date, status, receipt_path, approved, created_by, updated_by, created_at, updated_at) 
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([$studentId, $class_id, $amount, $payment_month, $payment_date, $status, $receipt_path, $approved, $created_by, $updated_by]);
            } catch (PDOException $e) {
                // If columns don't exist, try without them
                if (strpos($e->getMessage(), 'receipt_path') !== false || strpos($e->getMessage(), 'approved') !== false || 
                    strpos($e->getMessage(), 'created_at') !== false || strpos($e->getMessage(), 'updated_at') !== false || 
                    strpos($e->getMessage(), 'updated_by') !== false) {
                    $stmt = $pdo->prepare("INSERT INTO fees 
                                          (student_id, class_id, amount, fee_month, payment_date, status, created_by) 
                                          VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$studentId, $class_id, $amount, $payment_month, $payment_date, $status, $created_by]);
                } else {
                    throw $e; // Re-throw if it's a different error
                }
            }
            
            $_SESSION['success'] = "Payment submitted successfully! Waiting for admin approval.";
        }
        header("Location: fee_status.php");
        exit();
    } catch (PDOException $e) {
        $error = "Error processing payment: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Status - Student Portal</title>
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
        .fee-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        .summary-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            text-align: center;
            transition: transform 0.3s ease;
        }
        .summary-card:hover {
            transform: translateY(-5px);
        }
        .summary-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 24px;
        }
        .total-icon {
            background: rgba(79, 172, 254, 0.1);
            color: #4facfe;
        }
        .paid-icon {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
        }
        .overdue-icon {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
        }
        .summary-amount {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .total-amount {
            color: #4facfe;
        }
        .paid-amount {
            color: #28a745;
        }
        .overdue-amount {
            color: #dc3545;
        }
        .summary-label {
            color: #666;
            font-size: 14px;
        }
        .summary-sublabel {
            color: #888;
            font-size: 12px;
            margin-top: 5px;
        }
        .content-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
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
            font-size: 22px;
            font-weight: 600;
            color: #333;
        }
        .class-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        .class-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e9ecef;
            transition: transform 0.3s ease;
        }
        .class-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .class-name {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        .class-fee {
            font-size: 24px;
            font-weight: 700;
            color: #4facfe;
            margin-bottom: 15px;
        }
        .payment-type {
            font-size: 14px;
            color: #666;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
        }
        .payment-type i {
            margin-right: 8px;
            color: #4facfe;
        }
        .payment-status {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            font-weight: 500;
        }
        .status-paid {
            color: #28a745;
        }
        .status-unpaid {
            color: #dc3545;
        }
        .unpaid-months {
            margin-bottom: 15px;
        }
        .unpaid-months label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #555;
        }
        .month-select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s ease;
            background: white;
        }
        .month-select:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .payment-form {
            margin-top: 15px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #555;
        }
        .required {
            color: #e74c3c;
            font-weight: bold;
        }
        .form-control {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }
        .form-control:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .file-upload {
            position: relative;
            display: inline-block;
            width: 100%;
        }
        .file-upload input[type=file] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .file-upload-label {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px;
            border: 1px dashed #ddd;
            border-radius: 8px;
            background: #f8f9fa;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .file-upload-label:hover {
            background: #e9ecef;
            border-color: #4facfe;
        }
        .file-upload-label i {
            margin-right: 8px;
            color: #4facfe;
        }
        .file-name {
            margin-top: 5px;
            font-size: 12px;
            color: #666;
            text-align: center;
        }
        .btn {
            color: white;
            border: none;
            border-radius: 8px;
            padding: 10px 15px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
        }
        .btn:hover {
            transform: translateY(-2px);
        }
        .btn-pay {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        .btn-pay:hover {
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
        }
        .btn-request {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }
        .btn-request:hover {
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .fee-table {
            width: 100%;
            border-collapse: collapse;
        }
        .fee-table th {
            text-align: left;
            padding: 15px;
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            border-bottom: 2px solid #e9ecef;
        }
        .fee-table td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .fee-table tr:last-child td {
            border-bottom: none;
        }
        .fee-amount {
            font-weight: 600;
            color: #333;
        }
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .status-overdue {
            background: #f8d7da;
            color: #721c24;
        }
        .approved-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .approved-yes {
            background: #d4edda;
            color: #155724;
        }
        .approved-no {
            background: #f8d7da;
            color: #721c24;
        }
        .approved-pending {
            background: #fff3cd;
            color: #856404;
        }
        .payment-method {
            display: flex;
            align-items: center;
            color: #666;
        }
        .payment-method i {
            margin-right: 8px;
            color: #4facfe;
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
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .success-message i {
            margin-right: 10px;
        }
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .error-message i {
            margin-right: 10px;
        }
        .no-date {
            color: #999;
            font-style: italic;
        }
        .payment-tabs {
            display: flex;
            margin-bottom: 20px;
            border-bottom: 1px solid #e9ecef;
        }
        .payment-tab {
            padding: 10px 20px;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            font-weight: 500;
            color: #666;
            transition: all 0.3s ease;
        }
        .payment-tab.active {
            color: #4facfe;
            border-bottom-color: #4facfe;
        }
        .payment-tab:hover {
            color: #4facfe;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background-color: white;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .modal-header h2 {
            font-size: 22px;
            color: #333;
        }
        .close {
            font-size: 28px;
            font-weight: bold;
            color: #aaa;
            cursor: pointer;
        }
        .close:hover {
            color: #333;
        }
        .receipt-preview {
            max-width: 100%;
            margin-top: 15px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .receipt-preview img {
            width: 100%;
            height: auto;
            display: block;
        }
        .search-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .search-box {
            position: relative;
            flex: 1;
            max-width: 400px;
        }
        .search-box input {
            width: 100%;
            padding: 10px 40px 10px 15px;
            border: 1px solid #ddd;
            border-radius: 25px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .search-box input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .search-box button {
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #4facfe;
            cursor: pointer;
            padding: 5px;
        }
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
        }
        .pagination a, .pagination span {
            display: inline-block;
            padding: 8px 16px;
            margin: 0 4px;
            border-radius: 5px;
            text-decoration: none;
            color: #4facfe;
            border: 1px solid #ddd;
            transition: all 0.3s ease;
        }
        .pagination a:hover {
            background: #4facfe;
            color: white;
            border-color: #4facfe;
        }
        .pagination .active {
            background: #4facfe;
            color: white;
            border-color: #4facfe;
        }
        .pagination .disabled {
            color: #ccc;
            cursor: not-allowed;
        }
        .records-info {
            text-align: right;
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .fee-summary {
                grid-template-columns: repeat(3, 1fr);
            }
        }
        
        @media (max-width: 992px) {
            .fee-summary {
                grid-template-columns: repeat(2, 1fr);
            }
            .class-grid {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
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
            }
            
            .back-btn {
                margin-top: 15px;
            }
            
            .fee-summary {
                grid-template-columns: 1fr;
            }
            
            .class-grid {
                grid-template-columns: 1fr;
            }
            
            .fee-table {
                font-size: 14px;
            }
            
            .fee-table th,
            .fee-table td {
                padding: 10px;
            }
            
            .search-container {
                flex-direction: column;
                gap: 15px;
            }
            
            .search-box {
                max-width: 100%;
            }
            
            .section-title {
                font-size: 20px;
            }
            
            .section-header {
                margin-bottom: 15px;
            }
            
            .content-section {
                padding: 20px;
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
                font-size: 22px;
            }
            
            .content-section {
                padding: 15px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .summary-amount {
                font-size: 24px;
            }
            
            .class-card {
                padding: 15px;
            }
            
            .class-name {
                font-size: 16px;
            }
            
            .class-fee {
                font-size: 20px;
            }
            
            .fee-table {
                font-size: 12px;
            }
            
            .fee-table th,
            .fee-table td {
                padding: 8px;
            }
            
            .pagination {
                flex-wrap: wrap;
            }
            
            .pagination a, .pagination span {
                padding: 6px 12px;
                margin: 2px;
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
                    <h1>Fee Status</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Fee Status</h1>
                    <p>View your fee payments and outstanding balances</p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo $_SESSION['success']; ?></span>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $_SESSION['error']; ?></span>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            <?php endif; ?>
            
            <!-- Fee Summary Cards -->
            <div class="fee-summary">
                <div class="summary-card">
                    <div class="summary-icon total-icon">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div class="summary-amount total-amount">Rs. <?php echo number_format($totalFees, 2); ?></div>
                    <div class="summary-label">Total Fees</div>
                    <div class="summary-sublabel">Enrolled Classes - <?php echo date('F Y'); ?></div>
                </div>
                
                <div class="summary-card">
                    <div class="summary-icon paid-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="summary-amount paid-amount">Rs. <?php echo number_format($paidFees, 2); ?></div>
                    <div class="summary-label">Paid</div>
                    <div class="summary-sublabel"><?php echo date('F Y'); ?></div>
                </div>
                
                <div class="summary-card">
                    <div class="summary-icon overdue-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="summary-amount overdue-amount">Rs.<?php echo number_format($overdueFees, 2); ?></div>
                    <div class="summary-label">Overdue</div>
                    <div class="summary-sublabel">All Unpaid Classes</div>
                </div>
            </div>
            
            <!-- Enrolled Classes Section -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-chalkboard"></i>
                    </div>
                    <h2 class="section-title">Enrolled Classes</h2>
                </div>
                
                <?php if (empty($enrolledClasses)): ?>
                    <div class="empty-state">
                        <i class="fas fa-chalkboard"></i>
                        <p>You are not enrolled in any classes</p>
                    </div>
                <?php else: ?>
                    <div class="class-grid">
                        <?php foreach ($enrolledClasses as $class): ?>
                            <?php 
                            // Check if this class has unpaid fees
                            $hasUnpaid = false;
                            $unpaidClassData = null;
                            
                            foreach ($unpaidClasses as $unpaidClass) {
                                if ($unpaidClass['class_id'] == $class['class_id']) {
                                    $hasUnpaid = true;
                                    $unpaidClassData = $unpaidClass;
                                    break;
                                }
                            }
                            ?>
                            
                            <div class="class-card">
                                <div class="class-name"><?php echo htmlspecialchars($class['name']); ?></div>
                                <div class="class-fee">Rs. <?php echo number_format($class['class_fee'], 2); ?></div>
                                
                                <div class="payment-type">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php echo ucfirst($class['fee_payment_method']); ?> Payment
                                </div>
                                
                                <div class="payment-status">
                                    <?php if ($hasUnpaid): ?>
                                        <i class="fas fa-exclamation-circle status-unpaid"></i>
                                        <span class="status-unpaid">Payment Due</span>
                                    <?php else: ?>
                                        <i class="fas fa-check-circle status-paid"></i>
                                        <span class="status-paid">Fully Paid</span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($hasUnpaid): ?>
                                    <?php if ($unpaidClassData['fee_payment_method'] == 'monthly' && count($unpaidClassData['unpaid_months']) > 1): ?>
                                        <div class="unpaid-months">
                                            <label for="month_<?php echo $unpaidClassData['class_id']; ?>">Select Month</label>
                                            <select id="month_<?php echo $unpaidClassData['class_id']; ?>" class="month-select" name="payment_month" required>
                                                <?php foreach ($unpaidClassData['unpaid_months'] as $month): ?>
                                                    <option value="<?php echo $month; ?>">
                                                        <?php echo date('F Y', strtotime($month . '-01')); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php else: ?>
                                        <input type="hidden" name="payment_month" value="<?php echo $unpaidClassData['unpaid_months'][0]; ?>">
                                    <?php endif; ?>
                                
                                    
                                    <div id="pay-now-<?php echo $unpaidClassData['class_id']; ?>" class="tab-content active">
                                        <form method="POST" class="payment-form" enctype="multipart/form-data">
                                            <input type="hidden" name="class_id" value="<?php echo $unpaidClassData['class_id']; ?>">
                                            <input type="hidden" name="amount" value="<?php echo $unpaidClassData['class_fee']; ?>">
                                            <input type="hidden" name="payment_month" value="<?php echo $unpaidClassData['unpaid_months'][0]; ?>">
                                            <input type="hidden" name="payment_type" value="direct">
                                            
                                            <?php if ($unpaidClassData['fee_payment_method'] == 'monthly' && count($unpaidClassData['unpaid_months']) > 1): ?>
                                            <div class="form-group">
                                                <label for="pay_month_<?php echo $unpaidClassData['class_id']; ?>">Payment Month</label>
                                                <select name="payment_month" id="pay_month_<?php echo $unpaidClassData['class_id']; ?>" 
                                                        class="form-control" required>
                                                    <?php foreach ($unpaidClassData['unpaid_months'] as $month): ?>
                                                        <option value="<?php echo $month; ?>">
                                                            <?php echo date('F Y', strtotime($month . '-01')); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <div class="form-group">
                                                <label>Upload Receipt <span class="required">*</span></label>
                                                <div class="file-upload">
                                                    <input type="file" id="receipt_<?php echo $unpaidClassData['class_id']; ?>" name="receipt" accept="image/*,.pdf" required>
                                                    <label for="receipt_<?php echo $unpaidClassData['class_id']; ?>" class="file-upload-label">
                                                        <i class="fas fa-cloud-upload-alt"></i>
                                                        <span>Choose Receipt</span>
                                                    </label>
                                                </div>
                                                <div id="file-name-<?php echo $unpaidClassData['class_id']; ?>" class="file-name"></div>
                                            </div>
                                            
                                            <button type="submit" name="submit_payment" class="btn btn-pay">
                                                <i class="fas fa-credit-card"></i> Pay Now
                                            </button>
                                        </form>
                                    </div>
                                    
                                    <div id="request-<?php echo $unpaidClassData['class_id']; ?>" class="tab-content">
                                        <form method="POST" class="payment-form" enctype="multipart/form-data">
                                            <input type="hidden" name="class_id" value="<?php echo $unpaidClassData['class_id']; ?>">
                                            <input type="hidden" name="amount" value="<?php echo $unpaidClassData['class_fee']; ?>">
                                            <input type="hidden" name="payment_month" value="<?php echo $unpaidClassData['unpaid_months'][0]; ?>">
                                            <input type="hidden" name="payment_type" value="request">
                                            
                                            <?php if ($unpaidClassData['fee_payment_method'] == 'monthly' && count($unpaidClassData['unpaid_months']) > 1): ?>
                                            <div class="form-group">
                                                <label for="req_month_<?php echo $unpaidClassData['class_id']; ?>">Payment Month</label>
                                                <select name="payment_month" id="req_month_<?php echo $unpaidClassData['class_id']; ?>" 
                                                        class="form-control" required>
                                                    <?php foreach ($unpaidClassData['unpaid_months'] as $month): ?>
                                                        <option value="<?php echo $month; ?>">
                                                            <?php echo date('F Y', strtotime($month . '-01')); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <div class="form-group">
                                                <label>Upload Receipt <span class="required">*</span></label>
                                                <div class="file-upload">
                                                    <input type="file" id="receipt_req_<?php echo $unpaidClassData['class_id']; ?>" name="receipt" accept="image/*,.pdf" required>
                                                    <label for="receipt_req_<?php echo $unpaidClassData['class_id']; ?>" class="file-upload-label">
                                                        <i class="fas fa-cloud-upload-alt"></i>
                                                        <span>Choose Receipt</span>
                                                    </label>
                                                </div>
                                                <div id="file-name-req-<?php echo $unpaidClassData['class_id']; ?>" class="file-name"></div>
                                            </div>
                                            
                                            <button type="submit" name="submit_payment" class="btn btn-request">
                                                <i class="fas fa-paper-plane"></i> Submit Payment Request
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Fee Records -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-list-alt"></i>
                    </div>
                    <h2 class="section-title">Fee Records</h2>
                </div>
                
                <?php if (empty($fees)): ?>
                    <div class="empty-state">
                        <i class="fas fa-money-bill-wave"></i>
                        <p>No fee records found</p>
                    </div>
                <?php else: ?>
                    <!-- Search Box -->
                    <div class="search-container">
                        <div class="search-box">
                            <form method="GET" action="">
                                <input type="text" name="search" placeholder="Search by class name, month, or status..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                                <button type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Records Info -->
                    <div class="records-info">
                        Showing <?php echo min($recordsPerPage, $totalRecords - ($page - 1) * $recordsPerPage); ?> of <?php echo $totalRecords; ?> records
                    </div>
                    
                    <!-- Fee Table -->
                    <div class="table-responsive">
                        <table class="fee-table">
                            <thead>
                                <tr>
                                    <th>Class</th>
                                    <th>Month</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Payment Date</th>
                                    <th>Approval Status</th>
                                    <th>Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fees as $fee): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($fee['class_name']); ?></td>
                                        <td>
                                            <?php 
                                            if (!empty($fee['fee_month']) && $fee['fee_month'] != '0000-00-00') {
                                                echo date('F Y', strtotime($fee['fee_month'] . '-01'));
                                            } else {
                                                echo '<span class="no-date">Not specified</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="fee-amount">Rs. <?php echo number_format($fee['amount'], 2); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $fee['status']; ?>">
                                                <?php echo ucfirst($fee['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            if (!empty($fee['payment_date']) && $fee['payment_date'] != '0000-00-00') {
                                                echo date('M d, Y', strtotime($fee['payment_date']));
                                            } else {
                                                echo '<span class="no-date">Not paid</span>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                            // Check if approved column exists and has a value
                                            if (isset($fee['approved'])) {
                                                if ($fee['approved'] == 1) {
                                                    echo '<span class="approved-badge approved-yes">Approved</span>';
                                                } else {
                                                    echo '<span class="approved-badge approved-no">Not Approved</span>';
                                                }
                                            } else {
                                                // If approved column doesn't exist, show based on status
                                                if ($fee['status'] == 'paid') {
                                                    echo '<span class="approved-badge approved-yes">Approved</span>';
                                                } else {
                                                    echo '<span class="approved-badge approved-pending">Pending</span>';
                                                }
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($fee['receipt_path'])): ?>
                                                <a href="<?php echo htmlspecialchars($fee['receipt_path']); ?>" target="_blank" class="receipt-link">
                                                    <i class="fas fa-file-alt"></i> View Receipt
                                                </a>
                                            <?php else: ?>
                                                <span class="no-date">No receipt</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page - 1; ?><?php echo !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : ''; ?>">
                                <i class="fas fa-chevron-left"></i> Previous
                            </a>
                        <?php else: ?>
                            <span class="disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php if ($i == $page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?page=<?php echo $i; ?><?php echo !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?php echo $page + 1; ?><?php echo !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : ''; ?>">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="disabled">Next <i class="fas fa-chevron-right"></i></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>
        // Mobile menu toggle
        document.addEventListener('DOMContentLoaded', function() {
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
            
            // Payment tabs functionality
            const tabs = document.querySelectorAll('.payment-tab');
            
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    const parent = this.closest('.class-card');
                    
                    // Remove active class from all tabs and contents in this card
                    parent.querySelectorAll('.payment-tab').forEach(t => t.classList.remove('active'));
                    parent.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
                    
                    // Add active class to clicked tab and corresponding content
                    this.classList.add('active');
                    document.getElementById(tabId).classList.add('active');
                });
            });
            
            // Update hidden payment month when month select changes
            const monthSelects = document.querySelectorAll('.month-select');
            monthSelects.forEach(select => {
                select.addEventListener('change', function() {
                    const parent = this.closest('.class-card');
                    const hiddenInputs = parent.querySelectorAll('input[name="payment_month"]');
                    hiddenInputs.forEach(input => {
                        input.value = this.value;
                    });
                });
            });
            
            // Handle file upload display
            const fileInputs = document.querySelectorAll('input[type="file"]');
            fileInputs.forEach(input => {
                input.addEventListener('change', function() {
                    const fileName = this.files[0]?.name || '';
                    const fileNameDisplay = document.getElementById('file-name-' + this.id.replace('receipt_', '').replace('receipt_req_', 'req_'));
                    
                    if (fileNameDisplay) {
                        if (fileName) {
                            fileNameDisplay.textContent = `Selected: ${fileName}`;
                        } else {
                            fileNameDisplay.textContent = '';
                        }
                    }
                });
            });
        });
    </script>
</body>
</html>