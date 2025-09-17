<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get student info
$stmt = $pdo->prepare("SELECT s.* FROM students s WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Get enrolled classes with attendance
$stmt = $pdo->prepare("SELECT c.*, 
                      (SELECT COUNT(*) FROM attendance a WHERE a.class_id = c.id AND a.student_id = ? AND a.status = 'present') as attendance_count,
                      (SELECT COUNT(*) FROM attendance a WHERE a.class_id = c.id AND a.student_id = ?) as total_attendance_records
                      FROM classes c 
                      JOIN enrollments e ON c.id = e.class_id 
                      WHERE e.student_id = ?");
$stmt->execute([$student['id'], $student['id'], $student['id']]);
$classes = $stmt->fetchAll();
// Calculate attendance percentage
$totalPresent = 0;
$totalSessions = 0;
foreach ($classes as $class) {
    $totalPresent += $class['attendance_count'];
    $totalSessions += $class['total_attendance_records'];
}
$attendancePercentage = $totalSessions > 0 ? round(($totalPresent / $totalSessions) * 100) : 0;
// Get current month and year
$currentMonth = date('Y-m');
// Get enrolled classes with fee information
$stmt = $pdo->prepare("SELECT e.id as enrollment_id, e.enrollment_date,
                             c.id as class_id, c.name, c.class_fee, c.fee_payment_method,
                             c.status as class_status
                      FROM enrollments e
                      JOIN classes c ON e.class_id = c.id
                      WHERE e.student_id = ? AND c.status = 'active'");
$stmt->execute([$student['id']]);
$enrolledClasses = $stmt->fetchAll();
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
            $stmt->execute([$student['id'], $class['class_id'], $monthYear]);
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
        $stmt->execute([$student['id'], $class['class_id']]);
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
$pendingFees = 0;   // Pending fees for current month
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
            $stmt->execute([$student['id'], $class['class_id']]);
            $paid = $stmt->fetch();
            
            if (!$paid) {
                $totalFees += $class['class_fee'];
            }
        }
    }
}
// Calculate pending fees for current month
foreach ($enrolledClasses as $class) {
    // For monthly classes, check if current month is paid
    if ($class['fee_payment_method'] == 'monthly') {
        $stmt = $pdo->prepare("SELECT id FROM fees 
                              WHERE student_id = ? AND class_id = ? AND fee_month = ? AND status = 'paid'");
        $stmt->execute([$student['id'], $class['class_id'], $currentMonth]);
        $paid = $stmt->fetch();
        
        if (!$paid) {
            $pendingFees += $class['class_fee'];
        }
    } 
    // For one-time classes, check if any payment exists
    else if ($class['fee_payment_method'] == 'one_time') {
        $enrollmentMonth = date('Y-m', strtotime($class['enrollment_date']));
        if ($enrollmentMonth <= $currentMonth) {
            $stmt = $pdo->prepare("SELECT id FROM fees 
                                  WHERE student_id = ? AND class_id = ? AND status = 'paid'");
            $stmt->execute([$student['id'], $class['class_id']]);
            $paid = $stmt->fetch();
            
            if (!$paid) {
                $pendingFees += $class['class_fee'];
            }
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
// Get available quizzes with stats - only from enrolled classes and not expired
$stmt = $pdo->prepare("SELECT q.*, 
                      c.name as class_name,
                      (SELECT AVG(score) FROM quiz_results qr WHERE qr.quiz_id = q.id) as avg_score,
                      (SELECT COUNT(*) FROM quiz_results qr WHERE qr.quiz_id = q.id) as attempt_count
                      FROM quizzes q 
                      LEFT JOIN classes c ON q.class_id = c.id
                      JOIN enrollments e ON e.class_id = c.id AND e.student_id = ?
                      WHERE q.id NOT IN (SELECT quiz_id FROM quiz_results WHERE user_id = ?)
                      AND (q.deadline_date IS NULL OR q.deadline_date >= NOW())
                      ORDER BY q.created_at DESC");
$stmt->execute([$student['id'], $_SESSION['user_id']]);
$quizzes = $stmt->fetchAll();
$totalQuizzes = count($quizzes);
// Get assignments - only from enrolled classes
$stmt = $pdo->prepare("SELECT a.*, 
                      c.name as class_name,
                      (SELECT COUNT(*) FROM assignment_submissions ass WHERE ass.assignment_id = a.id AND ass.student_id = ?) as submission_count,
                      (SELECT status FROM assignment_submissions ass WHERE ass.assignment_id = a.id AND ass.student_id = ?) as submission_status
                      FROM assignments a 
                      LEFT JOIN classes c ON a.class_id = c.id
                      JOIN enrollments e ON e.class_id = c.id AND e.student_id = ?
                      WHERE (a.due_date IS NULL OR a.due_date >= CURDATE())
                      ORDER BY a.due_date ASC");
$stmt->execute([$student['id'], $student['id'], $student['id']]);
$assignments = $stmt->fetchAll();
// Get recent quiz results as grades - only from enrolled classes
$stmt = $pdo->prepare("SELECT qr.*, q.title as assessment_name, c.name as class_name
                      FROM quiz_results qr
                      JOIN quizzes q ON qr.quiz_id = q.id
                      LEFT JOIN classes c ON q.class_id = c.id
                      JOIN enrollments e ON e.class_id = c.id AND e.student_id = ?
                      WHERE qr.user_id = ?
                      ORDER BY qr.created_at DESC
                      LIMIT 5");
$stmt->execute([$student['id'], $_SESSION['user_id']]);
$recentGrades = $stmt->fetchAll();
// Get upcoming deadlines - only from enrolled classes
$stmt = $pdo->prepare("SELECT a.id, a.title, a.due_date, 'Assignment' as type, c.name as class_name
                      FROM assignments a
                      JOIN classes c ON a.class_id = c.id
                      JOIN enrollments e ON e.class_id = c.id AND e.student_id = ?
                      WHERE a.due_date >= CURDATE() 
                      ORDER BY a.due_date ASC
                      LIMIT 5");
$stmt->execute([$student['id']]);
$upcomingDeadlines = $stmt->fetchAll();
// Initialize other variables to prevent undefined variable errors
$fees = [];
// Calculate statistics
$totalClasses = count($classes);
// Calculate average grade from quiz results
$averageGrade = 0;
if (!empty($recentGrades)) {
    $totalGrade = 0;
    foreach ($recentGrades as $grade) {
        $totalGrade += $grade['score'];
    }
    $averageGrade = round($totalGrade / count($recentGrades));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* CSS styles remain unchanged */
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
        /* Main Content */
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
        .welcome-banner {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .welcome-text h1 {
            font-size: 28px;
            color: #333;
            margin-bottom: 5px;
        }
        .welcome-text p {
            color: #666;
            font-size: 16px;
        }
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .stat-card {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-card.attendance {
            background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
        }
        .stat-card.grades {
            background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        }
        .stat-card.fees {
            background: linear-gradient(135deg, #30cfd0 0%, #330867 100%);
        }
        .stat-card.quizzes {
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            color: #333;
        }
        .stat-card.assignments {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            color: #333;
        }
        .stat-icon {
            font-size: 24px;
            margin-bottom: 10px;
        }
        .stat-number {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        .card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s ease;
        }
        .card:hover {
            transform: translateY(-5px);
        }
        .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .card-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
        }
        .classes-icon {
            background: rgba(79, 172, 254, 0.1);
            color: #4facfe;
        }
        .fees-icon {
            background: rgba(255, 107, 107, 0.1);
            color: #ff6b6b;
        }
        .quizzes-icon {
            background: rgba(72, 219, 251, 0.1);
            color: #48dbfb;
        }
        .assignments-icon {
            background: rgba(255, 193, 7, 0.1);
            color: #ffc107;
        }
        .grades-icon {
            background: rgba(255, 195, 113, 0.1);
            color: #ffc371;
        }
        .deadlines-icon {
            background: rgba(155, 89, 182, 0.1);
            color: #9b59b6;
        }
        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        .card-content {
            min-height: 150px;
        }
        .empty-state {
            text-align: center;
            padding: 30px 20px;
            color: #666;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        .class-list {
            list-style: none;
        }
        .class-item {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s ease;
        }
        .class-item:hover {
            background: #e9ecef;
        }
        .class-info {
            flex: 1;
        }
        .class-name {
            font-weight: 500;
            margin-bottom: 5px;
        }
        .class-teacher {
            font-size: 14px;
            color: #666;
        }
        .attendance-bar {
            width: 100%;
            height: 6px;
            background: #e9ecef;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }
        .attendance-progress {
            height: 100%;
            background: #4facfe;
            border-radius: 3px;
        }
        .fee-summary {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        .fee-amount {
            font-size: 24px;
            font-weight: 700;
            color: #333;
        }
        .fee-status {
            display: inline-block;
            padding: 4px 12px;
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
        .fee-details {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
        }
        .progress-container {
            margin-top: 10px;
        }
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: #4facfe;
            border-radius: 4px;
        }
        .quiz-list {
            list-style: none;
        }
        .quiz-item {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 12px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s ease;
        }
        .quiz-item:hover {
            background: #e9ecef;
        }
        .quiz-info {
            flex: 1;
        }
        .quiz-title {
            font-weight: 500;
            margin-bottom: 5px;
        }
        .quiz-meta {
            font-size: 14px;
            color: #666;
        }
        .quiz-stats {
            display: flex;
            gap: 15px;
            margin-top: 5px;
        }
        .quiz-stat {
            font-size: 12px;
            color: #666;
        }
        .quiz-due-date {
            display: flex;
            align-items: center;
            color: #4facfe;
            font-size: 14px;
            margin-top: 5px;
        }
        .quiz-due-date i {
            margin-right: 5px;
        }
        .btn-attempt {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 20px;
            padding: 8px 16px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-attempt:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-attempt i {
            margin-left: 5px;
        }
        .assignment-list {
            list-style: none;
        }
        .assignment-item {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 12px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s ease;
        }
        .assignment-item:hover {
            background: #e9ecef;
        }
        .assignment-info {
            flex: 1;
        }
        .assignment-title {
            font-weight: 500;
            margin-bottom: 5px;
        }
        .assignment-meta {
            font-size: 14px;
            color: #666;
        }
        .assignment-due-date {
            display: flex;
            align-items: center;
            color: #4facfe;
            font-size: 14px;
            margin-top: 5px;
        }
        .assignment-due-date i {
            margin-right: 5px;
        }
        .assignment-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }
        .status-submitted {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .btn-submit {
            background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
            color: white;
            border: none;
            border-radius: 20px;
            padding: 8px 16px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(250, 112, 154, 0.4);
        }
        .btn-submit i {
            margin-left: 5px;
        }
        .grade-list {
            list-style: none;
        }
        .grade-item {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .grade-info {
            flex: 1;
        }
        .grade-title {
            font-weight: 500;
            margin-bottom: 5px;
        }
        .grade-meta {
            font-size: 14px;
            color: #666;
        }
        .grade-score {
            font-size: 20px;
            font-weight: 700;
            color: #333;
        }
        .grade-score.high {
            color: #28a745;
        }
        .grade-score.medium {
            color: #ffc107;
        }
        .grade-score.low {
            color: #dc3545;
        }
        .deadline-list {
            list-style: none;
        }
        .deadline-item {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 12px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            transition: all 0.3s ease;
        }
        .deadline-item:hover {
            background: #e9ecef;
        }
        .deadline-item.urgent {
            background: #fff5f5;
            border-left: 4px solid #ff6b6b;
        }
        .deadline-item.upcoming {
            background: #f0f7ff;
            border-left: 4px solid #4facfe;
        }
        .deadline-info {
            flex: 1;
        }
        .deadline-title {
            font-weight: 500;
            margin-bottom: 5px;
        }
        .deadline-meta {
            font-size: 14px;
            color: #666;
        }
        .deadline-date {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            text-align: right;
        }
        .deadline-date.urgent {
            color: #ff6b6b;
        }
        .deadline-date.upcoming {
            color: #4facfe;
        }
        .chart-container {
            height: 200px;
            margin-top: 15px;
            position: relative;
        }
        .chart-bar {
            position: absolute;
            bottom: 0;
            width: 30px;
            background: linear-gradient(to top, #4facfe, #00f2fe);
            border-radius: 4px 4px 0 0;
            transition: height 1s ease;
        }
        .chart-label {
            position: absolute;
            bottom: -25px;
            width: 30px;
            text-align: center;
            font-size: 12px;
            color: #666;
        }
        /* Mobile Responsiveness */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
            .mobile-header {
                display: flex;
            }
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            .stat-number {
                font-size: 24px;
            }
            .welcome-text h1 {
                font-size: 22px;
            }
            .card {
                padding: 15px;
            }
            .quiz-item, .assignment-item, .deadline-item {
                flex-direction: column;
                align-items: flex-start;
            }
            .quiz-info, .assignment-info, .deadline-info {
                width: 100%;
                margin-bottom: 10px;
            }
            .btn-attempt, .btn-submit {
                align-self: flex-end;
            }
            .fee-summary {
                flex-direction: column;
                align-items: flex-start;
            }
            .fee-status {
                margin-top: 10px;
            }
        }
        @media (max-width: 480px) {
            .stats-container {
                grid-template-columns: 1fr;
            }
            .stat-card {
                padding: 15px;
            }
            .stat-number {
                font-size: 20px;
            }
            .welcome-text h1 {
                font-size: 20px;
            }
            .card-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            .card-title {
                font-size: 16px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
        // Set active page for sidebar
        $active_page = 'dashboard';
        require_once '../student/student_sidebar.php';
        ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Welcome, <?= $student['first_name'] ?></h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Welcome Banner -->
            <div class="welcome-banner">
                <div class="welcome-text">
                    <h1>Welcome back, <?= $student['first_name'] ?>!</h1>
                    <p>Here's what's happening with your studies today.</p>
                </div>
                
                <!-- Stats Cards -->
                <div class="stats-container">
                    <div class="stat-card attendance">
                        <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                        <div class="stat-number"><?= $attendancePercentage ?>%</div>
                        <div class="stat-label">Attendance</div>
                    </div>
                    
                    <div class="stat-card fees">
                        <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
                        <div class="stat-number">Rs.<?= number_format($pendingFees, 2) ?></div>
                        <div class="stat-label">Pending Fees</div>
                    </div>
                    
                    <div class="stat-card quizzes">
                        <div class="stat-icon"><i class="fas fa-tasks"></i></div>
                        <div class="stat-number"><?= $totalQuizzes ?></div>
                        <div class="stat-label">Available Quizzes</div>
                    </div>
                    
                    <div class="stat-card assignments">
                        <div class="stat-icon"><i class="fas fa-clipboard-list"></i></div>
                        <div class="stat-number"><?= count($assignments) ?></div>
                        <div class="stat-label">Assignments</div>
                    </div>
                </div>
            </div>
            
            <!-- Dashboard Grid -->
            <div class="dashboard-grid">
                <!-- My Classes Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon classes-icon">
                            <i class="fas fa-chalkboard"></i>
                        </div>
                        <h3 class="card-title">My Classes</h3>
                    </div>
                    <div class="card-content">
                        <?php if (empty($classes)): ?>
                            <div class="empty-state">
                                <i class="fas fa-chalkboard"></i>
                                <p>You are not enrolled in any classes yet.</p>
                            </div>
                        <?php else: ?>
                            <ul class="class-list">
                                <?php foreach ($classes as $class): ?>
                                    <li class="class-item">
                                        <div class="class-info">
                                            <div class="class-name"><?= htmlspecialchars($class['name']) ?></div>
                                            <div class="class-teacher"><?= htmlspecialchars($class['teacher'] ?? 'N/A') ?></div>
                                            <?php if ($class['total_attendance_records'] > 0): ?>
                                                <div class="attendance-bar">
                                                    <div class="attendance-progress" style="width: <?= round(($class['attendance_count'] / $class['total_attendance_records']) * 100) ?>%"></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <i class="fas fa-chevron-right"></i>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Fee Status Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon fees-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <h3 class="card-title">Fee Status</h3>
                    </div>
                    <div class="card-content">
                        <?php if (empty($enrolledClasses)): ?>
                            <div class="empty-state">
                                <i class="fas fa-receipt"></i>
                                <p>No fee records found.</p>
                            </div>
                        <?php else: ?>
                            <div class="fee-summary">
                                <div>
                                    <div class="fee-amount">Rs.<?= number_format($pendingFees, 2) ?></div>
                                    <div class="fee-details">
                                        <span>Total: Rs.<?= number_format($totalFees, 2) ?></span>
                                        <span>Overdue: Rs.<?= number_format($overdueFees, 2) ?></span>
                                    </div>
                                </div>
                                <span class="fee-status status-<?= $overdueFees > 0 ? 'overdue' : ($pendingFees > 0 ? 'pending' : 'paid') ?>">
                                    <?= $overdueFees > 0 ? 'Overdue' : ($pendingFees > 0 ? 'Pending' : 'Paid') ?>
                                </span>
                            </div>
                            
                            <div class="progress-container">
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width: <?= $totalFees > 0 ? round((($totalFees - $pendingFees) / $totalFees) * 100) : 0 ?>%"></div>
                                </div>
                                <div class="fee-details" style="margin-top: 8px;">
                                    <span>Rs.<?= number_format($totalFees - $pendingFees, 2) ?> paid</span>
                                    <span><?= $totalFees > 0 ? round((($totalFees - $pendingFees) / $totalFees) * 100) : 0 ?>%</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Available Quizzes Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon quizzes-icon">
                            <i class="fas fa-question-circle"></i>
                        </div>
                        <h3 class="card-title">Available Quizzes</h3>
                    </div>
                    <div class="card-content">
                        <?php if (empty($quizzes)): ?>
                            <div class="empty-state">
                                <i class="fas fa-clipboard-list"></i>
                                <p>No quizzes available at the moment.</p>
                            </div>
                        <?php else: ?>
                            <ul class="quiz-list">
                                <?php foreach ($quizzes as $quiz): ?>
                                    <li class="quiz-item">
                                        <div class="quiz-info">
                                            <div class="quiz-title"><?= htmlspecialchars($quiz['title']) ?></div>
                                            <div class="quiz-meta">
                                                <?php if (!empty($quiz['class_name'])): ?>
                                                    <?= htmlspecialchars($quiz['class_name']) ?>
                                                <?php else: ?>
                                                    General Quiz
                                                <?php endif; ?>
                                            </div>
                                            <div class="quiz-stats">
                                                <span class="quiz-stat"><i class="fas fa-users"></i> <?= $quiz['attempt_count'] ?> attempts</span>
                                                <span class="quiz-stat"><i class="fas fa-chart-bar"></i> Avg: <?= round($quiz['avg_score'] ?: 0, 1) ?>%</span>
                                                <span class="quiz-stat"><i class="fas fa-hourglass-half"></i> <?= $quiz['duration'] ?> min</span>
                                            </div>
                                            <?php if (!empty($quiz['deadline_date'])): ?>
                                                <div class="quiz-due-date">
                                                    <i class="fas fa-calendar-alt"></i>
                                                    Due: <?= date('M d, Y', strtotime($quiz['deadline_date'])) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <a href="take_quiz.php?quiz_id=<?= $quiz['id'] ?>" class="btn-attempt">
                                            Attempt <i class="fas fa-arrow-right"></i>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Assignments Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon assignments-icon">
                            <i class="fas fa-clipboard-list"></i>
                        </div>
                        <h3 class="card-title">Assignments</h3>
                    </div>
                    <div class="card-content">
                        <?php if (empty($assignments)): ?>
                            <div class="empty-state">
                                <i class="fas fa-tasks"></i>
                                <p>No assignments available at the moment.</p>
                            </div>
                        <?php else: ?>
                            <ul class="assignment-list">
                                <?php foreach ($assignments as $assignment): 
                                    $isSubmitted = !empty($assignment['submission_status']) && $assignment['submission_status'] == 'submitted';
                                ?>
                                    <li class="assignment-item">
                                        <div class="assignment-info">
                                            <div class="assignment-title"><?= htmlspecialchars($assignment['title']) ?></div>
                                            <div class="assignment-meta">
                                                <?= htmlspecialchars($assignment['class_name']) ?>
                                                <?php if ($isSubmitted): ?>
                                                    <span class="assignment-status status-submitted">Submitted</span>
                                                <?php else: ?>
                                                    <span class="assignment-status status-pending">Pending</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($assignment['due_date'])): ?>
                                                <div class="assignment-due-date">
                                                    <i class="fas fa-calendar-alt"></i>
                                                    Due: <?= date('M d, Y', strtotime($assignment['due_date'])) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!$isSubmitted): ?>
                                            <a href="submit_assignment.php?assignment_id=<?= $assignment['id'] ?>" class="btn-submit">
                                                Submit <i class="fas fa-arrow-right"></i>
                                            </a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Recent Grades Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon grades-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3 class="card-title">Recent Grades</h3>
                    </div>
                    <div class="card-content">
                        <?php if (empty($recentGrades)): ?>
                            <div class="empty-state">
                                <i class="fas fa-chart-bar"></i>
                                <p>No grades available yet.</p>
                            </div>
                        <?php else: ?>
                            <ul class="grade-list">
                                <?php foreach ($recentGrades as $grade): ?>
                                    <li class="grade-item">
                                        <div class="grade-info">
                                            <div class="grade-title"><?= htmlspecialchars($grade['assessment_name']) ?></div>
                                            <div class="grade-meta"><?= htmlspecialchars($grade['class_name']) ?></div>
                                        </div>
                                        <div class="grade-score <?= $grade['score'] >= 80 ? 'high' : ($grade['score'] >= 60 ? 'medium' : 'low') ?>">
                                            <?= $grade['score'] ?>%
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Upcoming Deadlines Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon deadlines-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <h3 class="card-title">Upcoming Deadlines</h3>
                    </div>
                    <div class="card-content">
                        <?php if (empty($upcomingDeadlines)): ?>
                            <div class="empty-state">
                                <i class="fas fa-calendar-check"></i>
                                <p>No upcoming deadlines.</p>
                            </div>
                        <?php else: ?>
                            <ul class="deadline-list">
                                <?php foreach ($upcomingDeadlines as $deadline): 
                                    $daysUntil = floor((strtotime($deadline['due_date']) - time()) / (60 * 60 * 24));
                                    $isUrgent = $daysUntil <= 3;
                                ?>
                                    <li class="deadline-item <?= $isUrgent ? 'urgent' : 'upcoming' ?>">
                                        <div class="deadline-info">
                                            <div class="deadline-title"><?= htmlspecialchars($deadline['title']) ?></div>
                                            <div class="deadline-meta">
                                                <?= htmlspecialchars($deadline['class_name']) ?> • <?= htmlspecialchars($deadline['type']) ?>
                                            </div>
                                        </div>
                                        <div class="deadline-date <?= $isUrgent ? 'urgent' : 'upcoming' ?>">
                                            <?= date('M d', strtotime($deadline['due_date'])) ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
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
    </script>
</body>
</html>