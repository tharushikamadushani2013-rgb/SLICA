<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) {
    $_SESSION['error'] = "Student profile not found";
    header("Location: dashboard.php");
    exit();
}
// Get student's enrolled classes
$stmt = $pdo->prepare("
    SELECT e.id as enrollment_id, e.class_id, c.name as class_name, c.subject, c.class_time
    FROM enrollments e 
    JOIN classes c ON e.class_id = c.id 
    WHERE e.student_id = ?
");
$stmt->execute([$student['id']]);
$enrollments = $stmt->fetchAll();
// Process attendance submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
    // Automatically use today's date
    $attendance_date = date('Y-m-d');
    
    // Validate input
    if ($class_id <= 0) {
        $_SESSION['error'] = "Please select a class";
    } else {
        // Verify student is enrolled in this class
        $valid_class = false;
        foreach ($enrollments as $enrollment) {
            if ($enrollment['class_id'] == $class_id) {
                $valid_class = true;
                break;
            }
        }
        
        if (!$valid_class) {
            $_SESSION['error'] = "You are not enrolled in this class";
        } else {
            // Check if attendance already exists for this class and date
            $stmt = $pdo->prepare("
                SELECT id FROM attendance 
                WHERE class_id = ? AND student_id = ? AND date = ?
            ");
            $stmt->execute([$class_id, $student['id'], $attendance_date]);
            $existing_attendance = $stmt->fetch();
            
            try {
                if ($existing_attendance) {
                    // Update existing attendance record
                    $stmt = $pdo->prepare("
                        UPDATE attendance 
                        SET status = 'present', updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$existing_attendance['id']]);
                    $_SESSION['success'] = "Attendance updated successfully!";
                } else {
                    // Insert new attendance record
                    $stmt = $pdo->prepare("
                        INSERT INTO attendance 
                        (class_id, student_id, date, status, marked_at) 
                        VALUES (?, ?, ?, 'present', NOW())
                    ");
                    $stmt->execute([$class_id, $student['id'], $attendance_date]);
                    $_SESSION['success'] = "Attendance marked successfully!";
                }
                
                header("Location: update_attendance.php");
                exit();
            } catch (PDOException $e) {
                $_SESSION['error'] = "Error saving attendance: " . $e->getMessage();
            }
        }
    }
}
// Get current month and year for attendance history
$current_month = date('m');
$current_year = date('Y');
// Get attendance history for current month only
$stmt = $pdo->prepare("
    SELECT a.*, c.name as class_name, c.subject
    FROM attendance a
    JOIN classes c ON a.class_id = c.id
    WHERE a.student_id = ?
    AND MONTH(a.date) = ? AND YEAR(a.date) = ?
    ORDER BY a.date DESC
");
$stmt->execute([$student['id'], $current_month, $current_year]);
$attendance_history = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mark Attendance - Student Portal</title>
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
        .content-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }
        .form-container, .history-container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .section-title {
            font-size: 22px;
            color: #333;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
        }
        .section-title i {
            margin-right: 12px;
            color: #4facfe;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
        }
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s ease;
        }
        .form-control:focus {
            border-color: #4facfe;
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.2);
        }
        .btn-submit {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-submit i {
            margin-right: 8px;
        }
        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .attendance-table th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #555;
            border-bottom: 2px solid #eee;
        }
        .attendance-table td {
            padding: 12px;
            border-bottom: 1px solid #eee;
        }
        .attendance-table tr:hover {
            background: #f8f9fa;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-present {
            background: #d4edda;
            color: #155724;
        }
        .status-absent {
            background: #f8d7da;
            color: #721c24;
        }
        .status-late {
            background: #fff3cd;
            color: #856404;
        }
        .status-excused {
            background: #d1ecf1;
            color: #0c5460;
        }
        .error-message {
            background: #ffe6e6;
            color: #d63031;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .error-message i {
            margin-right: 10px;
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
        .class-info {
            background: #f0f8ff;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 15px;
            border-left: 4px solid #4facfe;
        }
        .class-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }
        .class-time {
            font-size: 14px;
            color: #666;
        }
        .attendance-summary {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-top: 20px;
            text-align: center;
        }
        .summary-stat {
            display: inline-block;
            margin: 0 15px;
            text-align: center;
        }
        .stat-number {
            font-size: 24px;
            font-weight: 700;
            color: #4facfe;
        }
        .stat-label {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
        }
        .month-indicator {
            display: inline-block;
            background: #4facfe;
            color: white;
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 14px;
            font-weight: 600;
            margin-left: 10px;
        }
        .date-display {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 20px;
            text-align: center;
            font-size: 16px;
            color: #555;
            border: 1px solid #e9ecef;
        }
        .date-display strong {
            color: #4facfe;
        }
        .date-display i {
            margin-right: 8px;
            color: #4facfe;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .page-title h1 {
                font-size: 24px;
            }
            .section-title {
                font-size: 20px;
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 22px;
            }
            .section-title {
                font-size: 18px;
            }
            .form-container, .history-container {
                padding: 20px;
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
            
            .content-container {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .form-container, .history-container {
                padding: 20px;
            }
            
            .month-indicator {
                margin-left: 0;
                margin-top: 10px;
            }
            
            .attendance-table {
                font-size: 14px;
            }
            
            .attendance-table th, .attendance-table td {
                padding: 8px;
            }
            
            .summary-stat {
                display: block;
                margin: 10px 0;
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
            
            .form-container, .history-container {
                padding: 15px;
            }
            
            .section-title {
                font-size: 18px;
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .form-group {
                margin-bottom: 15px;
            }
            
            .form-control {
                padding: 10px 12px;
                font-size: 14px;
            }
            
            .btn-submit {
                padding: 10px 15px;
                font-size: 14px;
            }
            
            .date-display {
                padding: 10px;
                font-size: 14px;
            }
            
            .attendance-table {
                font-size: 12px;
            }
            
            .attendance-table th, .attendance-table td {
                padding: 6px;
            }
            
            .status-badge {
                padding: 2px 8px;
                font-size: 10px;
            }
            
            .stat-number {
                font-size: 20px;
            }
            
            .stat-label {
                font-size: 12px;
            }
            
            .error-message, .success-message {
                padding: 10px 15px;
                font-size: 14px;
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
        <?php require_once '../student/student_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Mark Attendance</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Mark Attendance</h1>
                    <p>Mark your attendance for enrolled classes</p>
                </div>
            </div>
            
            <div class="content-container">
                <!-- Attendance Form -->
                <div class="form-container">
                    <h2 class="section-title">
                        <i class="fas fa-calendar-check"></i> Mark Attendance
                    </h2>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <span><?= $_SESSION['error'] ?></span>
                        </div>
                        <?php unset($_SESSION['error']); ?>
                    <?php endif; ?>
                    
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="success-message">
                            <i class="fas fa-check-circle"></i>
                            <span><?= $_SESSION['success'] ?></span>
                        </div>
                        <?php unset($_SESSION['success']); ?>
                    <?php endif; ?>
                    
                    <div class="date-display">
                        <i class="fas fa-calendar-day"></i> Marking attendance for: <strong><?= date('F d, Y') ?></strong>
                    </div>
                    
                    <form method="post">
                        <div class="form-group">
                            <label class="form-label" for="class_id">Select Class</label>
                            <select name="class_id" id="class_id" class="form-control" required>
                                <option value="">Choose a class...</option>
                                <?php foreach ($enrollments as $enrollment): ?>
                                    <option value="<?= $enrollment['class_id'] ?>">
                                        <?= htmlspecialchars($enrollment['class_name']) ?> (<?= htmlspecialchars($enrollment['subject']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-check"></i> Mark as Present
                        </button>
                    </form>
                </div>
                
                <!-- Attendance History -->
                <div class="history-container">
                    <h2 class="section-title">
                        <i class="fas fa-history"></i> Current Month Attendance
                        <span class="month-indicator"><?= date('F Y') ?></span>
                    </h2>
                    
                    <?php if (empty($attendance_history)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-times"></i>
                            <p>No attendance records found for this month</p>
                        </div>
                    <?php else: ?>
                        <table class="attendance-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Class</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance_history as $record): ?>
                                    <tr>
                                        <td><?= date('M d, Y', strtotime($record['date'])) ?></td>
                                        <td>
                                            <div class="class-name"><?= htmlspecialchars($record['class_name']) ?></div>
                                            <div class="class-time"><?= htmlspecialchars($record['subject']) ?></div>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $record['status'] ?>">
                                                <?= ucfirst($record['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <!-- Attendance Summary -->
                        <div class="attendance-summary">
                            <?php
                            // Calculate attendance statistics for current month
                            $total_records = count($attendance_history);
                            $present_count = 0;
                            foreach ($attendance_history as $record) {
                                if ($record['status'] === 'present') {
                                    $present_count++;
                                }
                            }
                            $attendance_percentage = $total_records > 0 ? round(($present_count / $total_records) * 100, 1) : 0;
                            ?>
                            <div class="summary-stat">
                                <div class="stat-number"><?= $present_count ?></div>
                                <div class="stat-label">Days Present</div>
                            </div>
                            <div class="summary-stat">
                                <div class="stat-number"><?= $attendance_percentage ?>%</div>
                                <div class="stat-label">Attendance Rate</div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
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
        });
    </script>
</body>
</html>