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
// Get enrolled classes with schedule details
$stmt = $pdo->prepare("SELECT e.id as enrollment_id, e.enrollment_date,
                             c.id as class_id, c.name, c.description, c.teacher, c.subject, 
                             c.status as class_status, c.start_date, c.class_method, c.class_time, c.class_days
                      FROM enrollments e
                      JOIN classes c ON e.class_id = c.id
                      WHERE e.student_id = ? AND c.status = 'active'
                      ORDER BY c.class_time ASC");
$stmt->execute([$student['id']]);
$classes = $stmt->fetchAll();
// Initialize weekly schedule array
$weeklySchedule = [];
$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
// Only initialize days that have classes
foreach ($classes as $class) {
    if (!empty($class['class_days'])) {
        $classDays = explode(',', $class['class_days']);
        
        // Add class to each day it occurs
        foreach ($classDays as $day) {
            $day = trim($day);
            if (in_array($day, $daysOfWeek) && !isset($weeklySchedule[$day])) {
                $weeklySchedule[$day] = [];
            }
            if (in_array($day, $daysOfWeek)) {
                $weeklySchedule[$day][] = $class;
            }
        }
    }
}
// Sort classes within each day by time
foreach ($weeklySchedule as $day => &$dayClasses) {
    usort($dayClasses, function($a, $b) {
        // Convert time to comparable format
        $timeA = date('H:i', strtotime($a['class_time']));
        $timeB = date('H:i', strtotime($b['class_time']));
        return strcmp($timeA, $timeB);
    });
}
// Get current day of week
$currentDay = date('l');
// Get unique class names for filtering
$classNames = [];
foreach ($classes as $class) {
    if (!empty($class['name']) && !in_array($class['name'], $classNames)) {
        $classNames[] = $class['name'];
    }
}
// Get filter parameters
$filterClass = isset($_GET['class']) ? $_GET['class'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule - Student Portal</title>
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
        
        /* Filter Section */
        .filter-container {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .filter-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .filter-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: rgba(79, 172, 254, 0.1);
            color: #4facfe;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 16px;
        }
        .filter-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        .filter-controls {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .filter-btn {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 1px solid #e1e5eb;
            background: white;
            color: #555;
        }
        .filter-btn:hover {
            border-color: #4facfe;
            color: #4facfe;
        }
        .filter-btn.active {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border-color: #4facfe;
        }
        .schedule-summary {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-around;
            text-align: center;
        }
        .summary-item {
            padding: 15px;
        }
        .summary-number {
            font-size: 32px;
            font-weight: 700;
            color: #4facfe;
            margin-bottom: 5px;
        }
        .summary-label {
            color: #666;
            font-size: 14px;
        }
        .weekly-schedule {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .schedule-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .schedule-icon {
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
        .schedule-title {
            font-size: 22px;
            font-weight: 600;
            color: #333;
        }
        .days-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        .day-column {
            background: #f8f9fa;
            border-radius: 12px;
            overflow: hidden;
        }
        .day-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            text-align: center;
            font-weight: 600;
            font-size: 16px;
        }
        .day-content {
            padding: 15px;
            min-height: 200px;
        }
        .class-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border-left: 4px solid #667eea;
        }
        .class-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .class-card:last-child {
            margin-bottom: 0;
        }
        .class-time {
            font-weight: 600;
            color: #667eea;
            margin-bottom: 8px;
            font-size: 14px;
            display: flex;
            align-items: center;
        }
        .class-time i {
            margin-right: 5px;
            font-size: 12px;
        }
        .class-name {
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
            font-size: 16px;
        }
        .class-details {
            font-size: 13px;
            color: #666;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
        }
        .class-details i {
            width: 14px;
            margin-right: 5px;
            color: #667eea;
            font-size: 12px;
        }
        .class-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
            background: #e8f5e9;
            color: #2e7d32;
        }
        .online-badge {
            background: #e3f2fd;
            color: #1565c0;
        }
        .empty-day {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }
        .empty-day i {
            font-size: 32px;
            margin-bottom: 10px;
            opacity: 0.5;
        }
        .empty-state {
            background: white;
            border-radius: 15px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .empty-state i {
            font-size: 64px;
            color: #ddd;
            margin-bottom: 20px;
        }
        .empty-state h3 {
            font-size: 22px;
            color: #666;
            margin-bottom: 10px;
        }
        .empty-state p {
            color: #999;
            max-width: 400px;
            margin: 0 auto;
        }
        .today {
            position: relative;
        }
        .today::before {
            content: "Today";
            position: absolute;
            top: -10px;
            right: -10px;
            background: #ff6b6b;
            color: white;
            font-size: 10px;
            padding: 3px 8px;
            border-radius: 10px;
            font-weight: 600;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .days-container {
                grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .schedule-title {
                font-size: 20px;
            }
            .days-container {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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
                padding: 20px;
            }
            
            .schedule-summary {
                flex-direction: column;
                gap: 15px;
            }
            
            .days-container {
                grid-template-columns: 1fr;
            }
            
            .filter-controls {
                justify-content: center;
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
            
            .filter-container {
                padding: 15px;
            }
            
            .filter-header {
                margin-bottom: 10px;
            }
            
            .filter-title {
                font-size: 16px;
            }
            
            .filter-btn {
                padding: 6px 12px;
                font-size: 13px;
            }
            
            .schedule-summary {
                padding: 15px;
            }
            
            .summary-number {
                font-size: 24px;
            }
            
            .weekly-schedule {
                padding: 15px;
            }
            
            .schedule-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .schedule-title {
                font-size: 18px;
            }
            
            .day-header {
                padding: 12px;
                font-size: 14px;
            }
            
            .day-content {
                padding: 12px;
            }
            
            .class-card {
                padding: 12px;
            }
            
            .class-time {
                font-size: 13px;
            }
            
            .class-name {
                font-size: 15px;
            }
            
            .class-details {
                font-size: 12px;
            }
            
            .empty-day {
                padding: 30px 15px;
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
                    <h1>My Schedule</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>My Schedule</h1>
                    <p>View your weekly class schedule</p>
                </div>
            </div>
            
            <!-- Schedule Summary -->
            <div class="schedule-summary">
                <div class="summary-item">
                    <div class="summary-number"><?= count($classes) ?></div>
                    <div class="summary-label">Total Classes</div>
                </div>
                <div class="summary-item">
                    <?php 
                    $busyDays = 0;
                    foreach ($weeklySchedule as $day => $dayClasses) {
                        if (!empty($dayClasses)) $busyDays++;
                    }
                    ?>
                    <div class="summary-number"><?= $busyDays ?></div>
                    <div class="summary-label">Days per Week</div>
                </div>
                <div class="summary-item">
                    <?php 
                    $onlineClasses = 0;
                    foreach ($classes as $class) {
                        if (strtolower($class['class_method']) == 'online') $onlineClasses++;
                    }
                    ?>
                    <div class="summary-number"><?= $onlineClasses ?></div>
                    <div class="summary-label">Online Classes</div>
                </div>
            </div>
            
            <!-- Filter Section -->
            <div class="filter-container">
                <div class="filter-header">
                    <div class="filter-icon">
                        <i class="fas fa-filter"></i>
                    </div>
                    <h3 class="filter-title">Filter by Class Name</h3>
                </div>
                <div class="filter-controls">
                    <a href="view_schedule.php" class="filter-btn <?= empty($filterClass) ? 'active' : '' ?>">
                        All Classes
                    </a>
                    <?php foreach ($classNames as $className): ?>
                        <a href="view_schedule.php?class=<?= urlencode($className) ?>" class="filter-btn <?= $filterClass == $className ? 'active' : '' ?>">
                            <?= htmlspecialchars($className) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Weekly Schedule -->
            <?php if (empty($classes)): ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <h3>No Schedule Found</h3>
                    <p>You don't have any active classes scheduled. Please check your enrollments.</p>
                </div>
            <?php else: ?>
                <div class="weekly-schedule">
                    <div class="schedule-header">
                        <div class="schedule-icon">
                            <i class="fas fa-calendar-week"></i>
                        </div>
                        <h2 class="schedule-title">Weekly Schedule</h2>
                    </div>
                    
                    <div class="days-container">
                        <?php 
                        // Only show days that have classes
                        foreach ($weeklySchedule as $day => $dayClasses): 
                            // Add 'today' class if this is the current day
                            $todayClass = ($day == $currentDay) ? 'today' : '';
                        ?>
                            <div class="day-column <?= $todayClass ?>">
                                <div class="day-header">
                                    <?= $day ?>
                                </div>
                                <div class="day-content">
                                    <?php if (empty($dayClasses)): ?>
                                        <div class="empty-day">
                                            <i class="fas fa-coffee"></i>
                                            <p>No classes</p>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($dayClasses as $class): 
                                            // Skip if filter is applied and doesn't match
                                            if (!empty($filterClass) && $class['name'] != $filterClass) {
                                                continue;
                                            }
                                        ?>
                                            <div class="class-card">
                                                <div class="class-time">
                                                    <i class="fas fa-clock"></i>
                                                    <?php 
                                                    // Format time for display
                                                    if (!empty($class['class_time'])) {
                                                        echo date('h:i A', strtotime($class['class_time']));
                                                    } else {
                                                        echo 'Time not set';
                                                    }
                                                    ?>
                                                </div>
                                                <div class="class-name">
                                                    <?= htmlspecialchars($class['name']) ?>
                                                    <?php if (strtolower($class['class_method']) == 'online'): ?>
                                                        <span class="class-badge online-badge">Online</span>
                                                    <?php else: ?>
                                                        <span class="class-badge">In-Person</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="class-details">
                                                    <i class="fas fa-user-tie"></i>
                                                    <?= htmlspecialchars($class['teacher'] ?? 'Not assigned') ?>
                                                </div>
                                                <div class="class-details">
                                                    <i class="fas fa-book"></i>
                                                    <?= htmlspecialchars($class['subject'] ?? 'Not specified') ?>
                                                </div>
                                                <div class="class-details">
                                                    <i class="fas fa-chalkboard-teacher"></i>
                                                    <?= htmlspecialchars($class['class_method'] ?? 'Not specified') ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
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
        
        // Auto-refresh the schedule every hour
        setTimeout(function() {
            location.reload();
        }, 3600000); // 1 hour in milliseconds
            
        // Highlight current day
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toLocaleDateString('en-US', { weekday: 'long' });
            const dayColumns = document.querySelectorAll('.day-column');
            
            dayColumns.forEach(column => {
                const dayHeader = column.querySelector('.day-header').textContent;
                if (dayHeader === today) {
                    column.classList.add('today');
                    
                    // Scroll to today's schedule on mobile
                    if (window.innerWidth <= 768) {
                        setTimeout(() => {
                            column.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }, 500);
                    }
                }
            });
        });
    </script>
</body>
</html>