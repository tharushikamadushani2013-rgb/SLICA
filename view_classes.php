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
// Get enrollment details with class information
$stmt = $pdo->prepare("SELECT e.id as enrollment_id, e.enrollment_date,
                             c.id as class_id, c.name, c.description, c.teacher, c.subject, c.status as class_status,
                             c.start_date, c.class_method, c.class_time, c.class_fee, c.fee_payment_method
                      FROM enrollments e
                      JOIN classes c ON e.class_id = c.id
                      WHERE e.student_id = ?
                      ORDER BY e.enrollment_date DESC");
$stmt->execute([$student['id']]);
$enrollments = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Classes - Student Portal</title>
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
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .page-title h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        .page-title p {
            color: #666;
            font-size: 14px;
        }
        .back-btn {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 14px;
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
            margin-right: 6px;
        }
        .enrollment-summary {
            background: white;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-around;
            text-align: center;
        }
        .summary-item {
            padding: 10px;
        }
        .summary-number {
            font-size: 24px;
            font-weight: 700;
            color: #4facfe;
            margin-bottom: 3px;
        }
        .summary-label {
            color: #666;
            font-size: 12px;
        }
        .classes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 15px;
        }
        .class-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        .class-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        .class-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 15px;
            position: relative;
        }
        .class-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .class-code {
            font-size: 12px;
            opacity: 0.9;
        }
        .status-badge {
            position: absolute;
            top: 12px;
            right: 15px;
            background: rgba(255,255,255,0.2);
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .class-body {
            padding: 15px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        .class-info {
            margin-bottom: 10px;
        }
        .info-item {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-size: 13px;
        }
        .info-item i {
            width: 16px;
            margin-right: 8px;
            color: #667eea;
            font-size: 14px;
        }
        .info-label {
            font-weight: 600;
            margin-right: 5px;
            color: #555;
        }
        .class-description {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            line-height: 1.4;
            color: #555;
            font-size: 12px;
            flex-shrink: 0;
            max-height: 60px;
            overflow: hidden;
            position: relative;
        }
        .class-description:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 20px;
            background: linear-gradient(to bottom, rgba(248,249,250,0), rgba(248,249,250,1));
        }
        .enrollment-details {
            background: #f0f8ff;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            border-left: 3px solid #4facfe;
        }
        .enrollment-details h4 {
            color: #4facfe;
            margin-bottom: 5px;
            font-size: 14px;
            display: flex;
            align-items: center;
        }
        .enrollment-details h4 i {
            margin-right: 5px;
            font-size: 12px;
        }
        .enrollment-meta {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        .enrollment-meta-item {
            font-size: 12px;
        }
        .enrollment-meta-label {
            color: #666;
            font-weight: 500;
        }
        .enrollment-meta-value {
            color: #333;
            font-weight: 600;
        }
        .fee-info {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 8px 10px;
            margin-top: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .fee-amount {
            font-size: 16px;
            font-weight: 600;
            color: #667eea;
        }
        .fee-method {
            font-size: 12px;
            color: #666;
            background: #e9ecef;
            padding: 3px 8px;
            border-radius: 10px;
        }
        .class-actions {
            display: flex;
            gap: 8px;
            margin-top: 12px;
        }
        .btn {
            flex: 1;
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn i {
            margin-right: 4px;
            font-size: 11px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        .btn-secondary {
            background: #f8f9fa;
            color: #667eea;
            border: 1px solid #e9ecef;
        }
        .btn-secondary:hover {
            background: #e9ecef;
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
        .status-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
            margin-left: 5px;
        }
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        .status-upcoming {
            background: #fff3cd;
            color: #856404;
        }
        .no-date {
            color: #999;
            font-style: italic;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .classes-grid {
                grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            }
            .page-title h1 {
                font-size: 22px;
            }
        }
        
        @media (max-width: 992px) {
            .classes-grid {
                grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            }
            .page-title h1 {
                font-size: 20px;
            }
            .summary-number {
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
                padding: 15px;
            }
            
            .back-btn {
                margin-top: 15px;
                align-self: stretch;
            }
            
            .enrollment-summary {
                flex-direction: column;
                gap: 10px;
            }
            
            .classes-grid {
                grid-template-columns: 1fr;
            }
            
            .class-header {
                padding: 10px 12px;
            }
            
            .class-title {
                font-size: 16px;
            }
            
            .class-body {
                padding: 12px;
            }
            
            .info-item {
                font-size: 12px;
            }
            
            .class-description {
                font-size: 11px;
                max-height: 50px;
            }
            
            .enrollment-details {
                padding: 8px;
            }
            
            .enrollment-details h4 {
                font-size: 12px;
            }
            
            .fee-info {
                padding: 6px 8px;
            }
            
            .fee-amount {
                font-size: 14px;
            }
            
            .class-actions {
                margin-top: 10px;
            }
            
            .btn {
                padding: 6px 10px;
                font-size: 11px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .page-header {
                padding: 12px;
            }
            
            .page-title h1 {
                font-size: 18px;
            }
            
            .enrollment-summary {
                padding: 10px;
            }
            
            .summary-number {
                font-size: 18px;
            }
            
            .class-card {
                margin-bottom: 15px;
            }
            
            .class-header {
                padding: 8px 10px;
            }
            
            .class-title {
                font-size: 15px;
            }
            
            .class-body {
                padding: 10px;
            }
            
            .info-item {
                flex-direction: column;
                align-items: flex-start;
                margin-bottom: 6px;
            }
            
            .info-item i {
                margin-bottom: 3px;
            }
            
            .class-description {
                font-size: 11px;
                max-height: 40px;
                margin-bottom: 8px;
            }
            
            .enrollment-details {
                padding: 6px;
                margin-bottom: 8px;
            }
            
            .enrollment-details h4 {
                font-size: 11px;
            }
            
            .enrollment-meta {
                flex-direction: column;
                gap: 3px;
            }
            
            .fee-info {
                flex-direction: column;
                gap: 5px;
                align-items: flex-start;
            }
            
            .fee-method {
                align-self: flex-start;
            }
            
            .class-actions {
                flex-direction: column;
                gap: 6px;
            }
            
            .btn {
                width: 100%;
            }
            
            .empty-state {
                padding: 40px 15px;
            }
            
            .empty-state i {
                font-size: 48px;
            }
            
            .empty-state h3 {
                font-size: 18px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
        // Set active page for sidebar
        $active_page = 'classes';
        require_once '../student/student_sidebar.php'; 
        ?>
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
                    <p>View all your enrolled classes and enrollment details</p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <!-- Enrollment Summary -->
            <div class="enrollment-summary">
                <div class="summary-item">
                    <div class="summary-number"><?= count($enrollments) ?></div>
                    <div class="summary-label">Total Enrollments</div>
                </div>
                <div class="summary-item">
                    <?php 
                    $activeClasses = 0;
                    foreach ($enrollments as $enrollment) {
                        if ($enrollment['class_status'] == 'active') $activeClasses++;
                    }
                    ?>
                    <div class="summary-number"><?= $activeClasses ?></div>
                    <div class="summary-label">Active Classes</div>
                </div>
                <div class="summary-item">
                    <?php 
                    $upcomingClasses = 0;
                    foreach ($enrollments as $enrollment) {
                        if ($enrollment['class_status'] == 'upcoming') $upcomingClasses++;
                    }
                    ?>
                    <div class="summary-number"><?= $upcomingClasses ?></div>
                    <div class="summary-label">Upcoming Classes</div>
                </div>
            </div>
            
            <!-- Classes Grid -->
            <?php if (empty($enrollments)): ?>
                <div class="empty-state">
                    <i class="fas fa-chalkboard"></i>
                    <h3>No Classes Found</h3>
                    <p>You are not enrolled in any classes yet. Please contact your administrator for enrollment.</p>
                </div>
            <?php else: ?>
                <div class="classes-grid">
                    <?php foreach ($enrollments as $enrollment): ?>
                        <div class="class-card">
                            <div class="class-header">
                                <div>
                                    <div class="class-title"><?= htmlspecialchars($enrollment['name']) ?></div>
                                </div>
                                <span class="status-badge status-<?= $enrollment['class_status'] ?>">
                                    <?= ucfirst($enrollment['class_status']) ?>
                                </span>
                            </div>
                            
                            <div class="class-body">
                                <div class="class-info">
                                    <div class="info-item">
                                        <i class="fas fa-user-tie"></i>
                                        <span class="info-label">Teacher:</span>
                                        <span><?= htmlspecialchars($enrollment['teacher'] ?? 'Not assigned') ?></span>
                                    </div>
                                    
                                    <div class="info-item">
                                        <i class="fas fa-book"></i>
                                        <span class="info-label">Subject:</span>
                                        <span><?= htmlspecialchars($enrollment['subject'] ?? 'Not specified') ?></span>
                                    </div>
                                    
                                    <div class="info-item">
                                        <i class="fas fa-clock"></i>
                                        <span class="info-label">Time:</span>
                                        <span><?= htmlspecialchars($enrollment['class_time'] ?? 'Not set') ?></span>
                                    </div>
                                    
                                    <div class="info-item">
                                        <i class="fas fa-calendar-alt"></i>
                                        <span class="info-label">Start Date:</span>
                                        <span>
                                            <?php 
                                            if (!empty($enrollment['start_date']) && $enrollment['start_date'] != '0000-00-00') {
                                                echo date('M d, Y', strtotime($enrollment['start_date']));
                                            } else {
                                                echo '<span class="no-date">Not set</span>';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    
                                    <div class="info-item">
                                        <i class="fas fa-chalkboard-teacher"></i>
                                        <span class="info-label">Method:</span>
                                        <span><?= htmlspecialchars($enrollment['class_method'] ?? 'Not specified') ?></span>
                                    </div>
                                </div>
                                
                                <?php if (!empty($enrollment['description'])): ?>
                                    <div class="class-description">
                                        <?= htmlspecialchars(substr($enrollment['description'], 0, 100)) . (strlen($enrollment['description']) > 100 ? '...' : '') ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="enrollment-details">
                                    <h4><i class="fas fa-clipboard-check"></i> Enrollment Details</h4>
                                    <div class="enrollment-meta">
                                        <div class="enrollment-meta-item">
                                            <span class="enrollment-meta-label">Enrollment Date:</span>
                                            <span class="enrollment-meta-value">
                                                <?php 
                                                if (!empty($enrollment['enrollment_date']) && $enrollment['enrollment_date'] != '0000-00-00') {
                                                    echo date('M d, Y', strtotime($enrollment['enrollment_date']));
                                                } else {
                                                    echo 'Not recorded';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php if (!empty($enrollment['class_fee']) && $enrollment['class_fee'] > 0): ?>
                                    <div class="fee-info">
                                        <div class="fee-amount">Rs. <?= number_format($enrollment['class_fee'], 2) ?></div>
                                        <div class="fee-method"><?= htmlspecialchars($enrollment['fee_payment_method'] ?? 'Not specified') ?></div>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="class-actions">
                                    <a href="class_details.php?class_id=<?= $enrollment['class_id'] ?>&enrollment_id=<?= $enrollment['enrollment_id'] ?>" class="btn btn-primary">
                                        <i class="fas fa-info-circle"></i> Details
                                    </a>
                                    <a href="view_schedule.php" class="btn btn-secondary">
                                        <i class="fas fa-calendar-alt"></i> Schedule
                                    </a>
                                </div>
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