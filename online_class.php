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
// Get student information from database using user_id
try {
    $stmt = $pdo->prepare("SELECT s.id, s.first_name, s.last_name, s.student_number, s.image_path, u.username 
                          FROM students s 
                          JOIN users u ON s.user_id = u.id 
                          WHERE s.user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
    
    if (!$student) {
        die("Student record not found. Please contact the administrator.");
    }
    
    $student_id = $student['id'];
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
// Fetch only upcoming classes with schedule info
try {
    $current_time = date('Y-m-d H:i:s');
    $sql = "SELECT c.id as class_id, 
                   c.name as class_name, 
                   s.id as schedule_id,
                   s.title as schedule_title,
                   s.description as schedule_description,
                   s.class_time as schedule,
                   s.link as class_link
            FROM classes c
            JOIN enrollments e ON c.id = e.class_id
            LEFT JOIN schedules s ON c.id = s.class_id
            WHERE e.student_id = ? AND s.class_time >= ?
            ORDER BY s.class_time ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$student_id, $current_time]);
    $upcoming_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // For each class, check if student has paid for the month
    foreach ($upcoming_classes as &$class) {
        $class_month = date('Y-m', strtotime($class['schedule']));
        
        // Check if fee is paid for this class and month
        $fee_check = $pdo->prepare("SELECT id FROM fees 
                                   WHERE student_id = ? AND class_id = ? AND fee_month = ? AND status = 'paid'");
        $fee_check->execute([$student_id, $class['class_id'], $class_month]);
        $fee_paid = $fee_check->fetch();
        
        $class['fee_paid'] = ($fee_paid !== false);
    }
} catch (PDOException $e) {
    die("Error fetching classes: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Online Classes</title>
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
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            overflow: hidden;
            border: 3px solid rgba(255,255,255,0.3);
        }
        .user-avatar i {
            font-size: 36px;
            color: #6c757d;
        }
        .avatar-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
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
        .classes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }
        .class-card {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid #f0f0f0;
            position: relative;
        }
        .class-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.12);
        }
        .class-card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            position: relative;
            overflow: hidden;
        }
        .class-card-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: rgba(255, 255, 255, 0.1);
            transform: rotate(45deg);
        }
        .class-status {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            z-index: 2;
        }
        .class-name {
            color: white;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 5px;
            position: relative;
            z-index: 2;
        }
        .class-subtitle {
            color: rgba(255, 255, 255, 0.8);
            font-size: 14px;
            position: relative;
            z-index: 2;
        }
        .class-body {
            padding: 20px;
        }
        .class-info {
            margin-bottom: 15px;
            font-size: 13px;
            font-weight: 600;
        }
        .class-info-item {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
            color: #555;
        }
        .class-info-item i {
            width: 20px;
            margin-right: 10px;
            color: #667eea;
        }
        .time-remaining {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            color: #e74c3c;
            font-weight: 500;
        }
        .time-remaining i {
            margin-right: 10px;
            font-size: 16px;
        }
        .class-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .join-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .join-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        .join-btn:disabled {
            background: #e9ecef;
            color: #6c757d;
            cursor: not-allowed;
            transform: none;
        }
        .fee-warning {
            background: #fff8e1;
            border-left: 4px solid #ffc107;
            border-radius: 8px;
            padding: 12px;
            display: flex;
            align-items: flex-start;
            color: #856404;
        }
        .fee-warning i {
            margin-right: 10px;
            font-size: 18px;
            margin-top: 2px;
        }
        .fee-content {
            flex: 1;
        }
        .fee-title {
            font-weight: 600;
            margin-bottom: 5px;
        }
        .fee-message {
            font-size: 14px;
            line-height: 1.4;
        }
        .fee-link {
            color: #856404;
            text-decoration: underline;
            font-weight: 500;
        }
        .no-classes {
            text-align: center;
            padding: 60px 20px;
            color: #7f8c8d;
        }
        .no-classes i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        .no-classes h3 {
            font-size: 24px;
            margin-bottom: 10px;
            color: #95a5a6;
        }
        .no-classes p {
            font-size: 16px;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .classes-grid {
                grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .classes-grid {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
            .page-title h1 {
                font-size: 24px;
            }
            .section-title {
                font-size: 20px;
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
            }
            
            .classes-grid {
                grid-template-columns: 1fr;
            }
            
            .content-section {
                padding: 20px;
            }
            
            .section-header {
                margin-bottom: 15px;
            }
            
            .class-card {
                margin-bottom: 20px;
            }
            
            .class-card-header {
                padding: 15px;
            }
            
            .class-name {
                font-size: 18px;
            }
            
            .class-body {
                padding: 15px;
            }
            
            .time-remaining {
                padding: 10px;
                font-size: 14px;
            }
            
            .join-btn {
                padding: 10px 15px;
                font-size: 14px;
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
            
            .section-header {
                margin-bottom: 10px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .class-card-header {
                padding: 12px;
            }
            
            .class-name {
                font-size: 16px;
            }
            
            .class-body {
                padding: 12px;
            }
            
            .class-info-item {
                font-size: 12px;
            }
            
            .time-remaining {
                padding: 8px;
                font-size: 13px;
            }
            
            .join-btn {
                padding: 8px 12px;
                font-size: 13px;
            }
            
            .fee-warning {
                padding: 10px;
            }
            
            .fee-title {
                font-size: 14px;
            }
            
            .fee-message {
                font-size: 13px;
            }
            
            .no-classes {
                padding: 40px 15px;
            }
            
            .no-classes i {
                font-size: 48px;
            }
            
            .no-classes h3 {
                font-size: 20px;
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
                    <h1>Online Classes</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Online Classes</h1>
                    <p>View your upcoming online classes</p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <!-- Upcoming Classes Section -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h2 class="section-title">Upcoming Classes</h2>
                </div>
                
                <?php if (count($upcoming_classes) > 0): ?>
                    <div class="classes-grid">
                        <?php foreach ($upcoming_classes as $class): ?>
                            <?php
                                $class_time = new DateTime($class['schedule']);
                                $now = new DateTime();
                                $interval = $now->diff($class_time);
                                $time_remaining = "";
                                
                                if ($interval->days > 0) {
                                    $time_remaining = $interval->days . " day" . ($interval->days > 1 ? "s" : "") . " remaining";
                                } elseif ($interval->h > 0) {
                                    $time_remaining = $interval->h . " hour" . ($interval->h > 1 ? "s" : "") . " remaining";
                                } elseif ($interval->i > 0) {
                                    $time_remaining = $interval->i . " minute" . ($interval->i > 1 ? "s" : "") . " remaining";
                                } else {
                                    $time_remaining = "Starting soon";
                                }
                                
                                $class_month = date('F Y', strtotime($class['schedule']));
                            ?>
                            <div class="class-card">
                                <div class="class-card-header">
                                    <span class="class-status">Upcoming</span>
                                    <h3 class="class-name"><?= htmlspecialchars($class['class_name']) ?></h3>
                                    <?php if (!empty($class['schedule_title'])): ?>
                                        <p class="class-subtitle"><?= htmlspecialchars($class['schedule_title']) ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="class-body">
                                    <div class="class-info">
                                        <div class="class-info-item">
                                            <i class="fas fa-calendar-alt"></i>
                                            <span><?= $class_time->format('l, F j, Y') ?></span>
                                        </div>
                                        <div class="class-info-item">
                                            <i class="fas fa-clock"></i>
                                            <span><?= $class_time->format('g:i A') ?></span>
                                        </div>
                                        <?php if (!empty($class['schedule_description'])): ?>
                                            <div class="class-info-item">
                                                <i class="fas fa-info-circle"></i>
                                                <span><?= htmlspecialchars($class['schedule_description']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="time-remaining">
                                        <i class="fas fa-hourglass-half"></i>
                                        <span><?= $time_remaining ?></span>
                                    </div>
                                    
                                    <div class="class-actions">
                                        <?php if ($class['fee_paid']): ?>
                                            <?php if (!empty($class['class_link'])): ?>
                                                <a href="<?= htmlspecialchars($class['class_link']) ?>" class="join-btn" target="_blank">
                                                    <i class="fas fa-sign-in-alt"></i>
                                                    Join Class
                                                </a>
                                            <?php else: ?>
                                                <button class="join-btn" disabled>
                                                    <i class="fas fa-link-slash"></i>
                                                    No Link Available
                                                </button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <button class="join-btn" disabled>
                                                <i class="fas fa-lock"></i>
                                                Fee Not Paid
                                            </button>
                                            <div class="fee-warning">
                                                <i class="fas fa-exclamation-triangle"></i>
                                                <div class="fee-content">
                                                    <div class="fee-title">Payment Required</div>
                                                    <div class="fee-message">
                                                        Please pay the fee for <?= $class_month ?> to access this class. 
                                                        <a href="fee_status.php" class="fee-link">Pay Now</a>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-classes">
                        <i class="fas fa-calendar-times"></i>
                        <h3>No Upcoming Classes</h3>
                        <p>You don't have any scheduled classes at the moment.</p>
                    </div>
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
        });
    </script>
</body>
</html>