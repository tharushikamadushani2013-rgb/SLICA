<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get student ID
$student_id = isset($_GET['id']) ? $_GET['id'] : 0;
if (!$student_id || !is_numeric($student_id)) {
    $_SESSION['error'] = "Invalid student ID";
    header("Location: view_students.php");
    exit();
}
// Get student details
$stmt = $pdo->prepare("SELECT s.*, u.username
                        FROM students s 
                        JOIN users u ON s.user_id = u.id 
                        WHERE s.id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student) {
    $_SESSION['error'] = "Student not found";
    header("Location: view_students.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Details - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            background: #f5f7fa;
            color: #333;
        }
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        /* Sidebar Styles */
        .sidebar {
            width: 260px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        .sidebar-header i {
            font-size: 40px;
            margin-bottom: 10px;
        }
        .sidebar-header h2 {
            font-size: 20px;
            font-weight: 600;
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
            padding: 15px;
            transition: margin-left 0.3s ease;
        }
        
        /* Mobile Menu Toggle Button */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1001;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        
        .mobile-header h1 {
            font-size: 20px;
            color: #333;
        }
        
        .menu-toggle {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .top-bar {
            background: white;
            padding: 15px 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .welcome-text h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        .welcome-text p {
            color: #666;
            font-size: 14px;
        }
        .action-buttons {
            display: flex;
            gap: 10px;
        }
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            text-decoration: none;
        }
        .btn i {
            margin-right: 5px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-secondary {
            background: #e1e5eb;
            color: #555;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .btn-secondary:hover {
            background: #d1d5db;
        }
        .student-profile {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        .profile-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            padding: 25px;
            flex: 1;
        }
        .profile-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
        }
        .profile-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
            font-weight: 600;
            margin-right: 20px;
            overflow: hidden;
        }
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .profile-info h2 {
            font-size: 22px;
            margin-bottom: 5px;
        }
        .profile-info p {
            color: #666;
            font-size: 14px;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            margin-top: 5px;
        }
        .status-approved {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .profile-section {
            margin-bottom: 25px;
        }
        .profile-section h3 {
            font-size: 16px;
            margin-bottom: 15px;
            color: #555;
            display: flex;
            align-items: center;
        }
        .profile-section h3 i {
            margin-right: 8px;
            color: #667eea;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }
        .info-item {
            display: flex;
            flex-direction: column;
        }
        .info-label {
            font-size: 13px;
            color: #666;
            margin-bottom: 5px;
        }
        .info-value {
            font-size: 13px;
            font-weight: 500;
        }
        .subjects-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .subject-tag {
            background: #f0f2f5;
            color: #555;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
        }
        .empty-state {
            text-align: center;
            padding: 20px;
            color: #666;
            font-style: italic;
        }
        .nic-value {
            font-family: monospace;
            background: #f8f9fa;
            padding: 3px 6px;
            border-radius: 4px;
            display: inline-block;
        }
        
        /* Mobile Responsiveness */
        @media (min-width: 769px) {
            .student-profile {
                flex-direction: row;
            }
            .info-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .action-buttons {
                flex-direction: row;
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
            
            .profile-card {
                padding: 15px;
            }
            
            .student-profile {
                flex-direction: column;
            }
            
            .profile-header {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }
            
            .profile-avatar {
                margin-right: 0;
                margin-bottom: 15px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .top-bar {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .action-buttons {
                width: 100%;
                justify-content: space-between;
            }
            
            .btn {
                flex: 1;
                justify-content: center;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .profile-card {
                padding: 12px;
            }
            
            .top-bar {
                padding: 12px 15px;
            }
            
            .welcome-text h1 {
                font-size: 20px;
            }
            
            .welcome-text p {
                font-size: 13px;
            }
            
            .profile-header {
                margin-bottom: 15px;
            }
            
            .profile-avatar {
                width: 60px;
                height: 60px;
                font-size: 20px;
            }
            
            .profile-info h2 {
                font-size: 18px;
            }
            
            .profile-section {
                margin-bottom: 15px;
            }
            
            .profile-section h3 {
                font-size: 14px;
            }
            
            .info-label {
                font-size: 12px;
            }
            
            .info-value {
                font-size: 12px;
            }
            
            .subject-tag {
                font-size: 12px;
                padding: 4px 10px;
            }
            
            .btn {
                padding: 8px 12px;
                font-size: 13px;
            }
            
            .status-badge {
                font-size: 11px;
                padding: 4px 10px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php require_once '../admin/admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>Student Profile</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Student Profile</h1>
                    <p>View detailed information about the student</p>
                </div>
                <div class="action-buttons">
                    <a href="edit_student.php?id=<?= $student['id'] ?>" class="btn btn-primary">
                        <i class="fas fa-edit"></i> Edit Student
                    </a>
                    <a href="view_students.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Students
                    </a>
                </div>
            </div>
            
            <!-- Student Profile -->
            <div class="student-profile">
                <!-- Personal Information -->
                <div class="profile-card">
                    <div class="profile-header">
                        <div class="profile-avatar">
                            <?php if (!empty($student['image_path'])): ?>
                                <img src="../uploads/students/<?= htmlspecialchars($student['image_path']) ?>" alt="<?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>">
                            <?php else: ?>
                                <?= strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)) ?>
                            <?php endif; ?>
                        </div>
                        <div class="profile-info">
                            <h2><?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></h2>
                            <p>@<?= htmlspecialchars($student['username']) ?></p>
                            <span class="status-badge <?= $student['approved'] ? 'status-approved' : 'status-pending' ?>">
                                <?= $student['approved'] ? 'Approved' : 'Pending Approval' ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="profile-section">
                        <h3><i class="fas fa-id-card"></i> Personal Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">First Name</span>
                                <span class="info-value"><?= htmlspecialchars($student['first_name']) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Last Name</span>
                                <span class="info-value"><?= htmlspecialchars($student['last_name']) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Student Number</span>
                                <span class="info-value"><?= htmlspecialchars($student['student_number']) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Status</span>
                                <span class="info-value"><?= $student['approved'] ? 'Approved' : 'Pending' ?></span>
                            </div>
                            <!-- NIC Field Added Here -->
                            <div class="info-item">
                                <span class="info-label">NIC Number</span>
                                <span class="info-value nic-value"><?= htmlspecialchars($student['nic'] ?: 'Not provided') ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="profile-section">
                        <h3><i class="fas fa-envelope"></i> Contact Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Email Address</span>
                                <span class="info-value"><?= htmlspecialchars($student['email']) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Phone Number</span>
                                <span class="info-value"><?= htmlspecialchars($student['phone'] ?: 'Not provided') ?></span>
                            </div>
                            <div class="info-item" style="grid-column: span 2;">
                                <span class="info-label">Address</span>
                                <span class="info-value"><?= htmlspecialchars($student['address'] ?: 'Not provided') ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Academic Information -->
                <div class="profile-card">
                    <div class="profile-section">
                        <h3><i class="fas fa-graduation-cap"></i> Academic Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">A/L Stream</span>
                                <span class="info-value"><?= htmlspecialchars($student['stream'] ?: 'Not selected') ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="profile-section">
                        <h3><i class="fas fa-book"></i> Subjects</h3>
                        <?php if (!empty($student['subjects'])): ?>
                            <div class="subjects-list">
                                <?php foreach (explode(',', $student['subjects']) as $subject): ?>
                                    <span class="subject-tag"><?= htmlspecialchars(trim($subject)) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">No subjects selected</div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="profile-section">
                        <h3><i class="fas fa-info-circle"></i> Account Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Username</span>
                                <span class="info-value"><?= htmlspecialchars($student['username']) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Account Created</span>
                                <span class="info-value"><?= date('F d, Y', strtotime($student['created_at'])) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // Mobile menu toggle functionality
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