<?php
// Set the timezone to match your local timezone (e.g., 'Asia/Colombo' for Sri Lanka)
date_default_timezone_set('Asia/Colombo');
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Check if students table has approval tracking columns
try {
    $stmt = $pdo->query("DESCRIBE students");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Add approval tracking columns if they don't exist
    if (!in_array('approved_by', $columns)) {
        $pdo->exec("ALTER TABLE students ADD COLUMN approved_by INT");
    }
    if (!in_array('approved_at', $columns)) {
        $pdo->exec("ALTER TABLE students ADD COLUMN approved_at DATETIME");
    }
    if (!in_array('rejected_by', $columns)) {
        $pdo->exec("ALTER TABLE students ADD COLUMN rejected_by INT");
    }
    if (!in_array('rejected_at', $columns)) {
        $pdo->exec("ALTER TABLE students ADD COLUMN rejected_at DATETIME");
    }
} catch (PDOException $e) {
    // Table might not exist, handle error
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: approve_students.php");
    exit();
}
// Check if student_history table exists
$tableExists = false;
try {
    $stmt = $pdo->query("DESCRIBE student_history");
    $tableExists = true;
    
    // Check and fix the type column definition
    $stmt = $pdo->query("SHOW COLUMNS FROM student_history LIKE 'type'");
    $typeColumn = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // If type column exists but is too small, modify it
    if ($typeColumn && strpos($typeColumn['Type'], 'varchar') !== false) {
        preg_match('/varchar\((\d+)\)/i', $typeColumn['Type'], $matches);
        if (isset($matches[1]) && (int)$matches[1] < 20) {
            $pdo->exec("ALTER TABLE student_history MODIFY COLUMN type VARCHAR(20) NOT NULL");
        }
    }
} catch (PDOException $e) {
    // Table doesn't exist, create it
    $pdo->exec("CREATE TABLE IF NOT EXISTS student_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        user_id INT NOT NULL,
        student_number VARCHAR(50) NOT NULL,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        nic VARCHAR(20),
        phone VARCHAR(20),
        address TEXT,
        stream VARCHAR(50),
        subjects TEXT,
        image_path VARCHAR(255),
        approved TINYINT(1) DEFAULT 0,
        deleted_at DATETIME,
        deleted_by INT,
        edited_at DATETIME,
        edited_by INT,
        type VARCHAR(20) NOT NULL,
        created_at DATETIME NOT NULL,
        created_by INT,
        INDEX (student_id),
        INDEX (type)
    )");
    $tableExists = true;
}
// Approve student
if (isset($_GET['approve'])) {
    $student_id = $_GET['approve'];
    
    try {
        // Get current timestamp with correct timezone
        $current_time = date('Y-m-d H:i:s');
        
        // Update student record with approval details
        $stmt = $pdo->prepare("UPDATE students SET approved = 1, approved_by = ?, approved_at = ? WHERE id = ?");
        $stmt->execute([$_SESSION['user_id'], $current_time, $student_id]);
        
        $_SESSION['success'] = "Student approved successfully";
    } catch (PDOException $e) {
        $_SESSION['error'] = "Error approving student: " . $e->getMessage();
    }
    
    header("Location: approve_students.php");
    exit();
}
// Reject student
if (isset($_GET['reject'])) {
    $student_id = $_GET['reject'];
    
    try {
        $pdo->beginTransaction();
        
        // Get current timestamp with correct timezone
        $current_time = date('Y-m-d H:i:s');
        
        // Get complete student record before rejection
        $stmt = $pdo->prepare("SELECT s.*, u.username, u.id as user_id 
                               FROM students s 
                               JOIN users u ON s.user_id = u.id 
                               WHERE s.id = ?");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($student) {
            // Update student record with rejection details before deletion
            $stmt = $pdo->prepare("UPDATE students SET rejected_by = ?, rejected_at = ? WHERE id = ?");
            $stmt->execute([$_SESSION['user_id'], $current_time, $student_id]);
            
            // Save student record to history table before deletion
            if ($tableExists) {
                // Build query based on available columns
                $insertColumns = ['student_id', 'user_id', 'student_number', 'first_name', 'last_name', 'email', 
                                 'nic', 'phone', 'address', 'stream', 'subjects', 'image_path', 'approved', 
                                 'type', 'created_at', 'created_by'];
                
                $insertValues = [
                    $student['id'], 
                    $student['user_id'], 
                    $student['student_number'], 
                    $student['first_name'], 
                    $student['last_name'], 
                    $student['email'],
                    $student['nic'],
                    $student['phone'], 
                    $student['address'], 
                    $student['stream'], 
                    $student['subjects'], 
                    $student['image_path'], 
                    $student['approved'],
                    'rejected',  // Changed from 'reject' to 'rejected'
                    $student['created_at'], // Original created_at
                    $student['created_by']  // Original created_by
                ];
                
                // Add rejection columns if they exist
                if (in_array('rejected_at', $columns)) {
                    $insertColumns[] = 'rejected_at';
                    $insertValues[] = $current_time; // Current timestamp for rejected_at
                }
                
                if (in_array('rejected_by', $columns)) {
                    $insertColumns[] = 'rejected_by';
                    $insertValues[] = $_SESSION['user_id']; // Current admin who is rejecting
                }
                
                // Always add edited_at and edited_by if they exist
                if (in_array('edited_at', $columns)) {
                    $insertColumns[] = 'edited_at';
                    $insertValues[] = $current_time; // Current timestamp for edited_at
                }
                
                if (in_array('edited_by', $columns)) {
                    $insertColumns[] = 'edited_by';
                    $insertValues[] = $_SESSION['user_id']; // Current admin who is rejecting
                }
                
                // Build the query
                $columnList = implode(', ', $insertColumns);
                $valuePlaceholders = implode(', ', array_fill(0, count($insertValues), '?'));
                
                $stmt = $pdo->prepare("INSERT INTO student_history ($columnList) VALUES ($valuePlaceholders)");
                $stmt->execute($insertValues);
            }
            
            // Delete from students table
            $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
            $stmt->execute([$student_id]);
            
            // Delete from users table
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$student['user_id']]);
            
            // Delete image file if exists
            if (!empty($student['image_path'])) {
                $image_path = "../uploads/students/" . $student['image_path'];
                if (file_exists($image_path)) {
                    unlink($image_path);
                }
            }
            
            $pdo->commit();
            $_SESSION['success'] = "Student rejected successfully at " . date('h:i A', strtotime($current_time)) . "! Record saved to history.";
        } else {
            $_SESSION['error'] = "Student not found.";
        }
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Error rejecting student: " . $e->getMessage();
    }
    
    header("Location: approve_students.php");
    exit();
}
// Get pending students with additional details
$stmt = $pdo->query("SELECT s.id, s.student_number, s.first_name, s.last_name, s.nic, s.email, s.phone, s.created_at 
                    FROM students s 
                    WHERE s.approved = 0 
                    ORDER BY s.created_at DESC");
$pending_students = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Students - Admin Panel</title>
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
            color: #667eea;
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
        
        .students-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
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
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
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
        .student-list {
            list-style: none;
        }
        .student-item {
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
        }
        .student-item:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .student-info {
            flex: 1;
        }
        .student-info h3 {
            font-size: 16px;
            color: #333;
            margin-bottom: 5px;
        }
        .student-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 8px;
            margin-top: 8px;
        }
        .detail-item {
            display: flex;
            align-items: center;
            font-size: 13px;
            color: #666;
        }
        .detail-item i {
            width: 16px;
            margin-right: 8px;
            color: #667eea;
        }
        .detail-label {
            font-weight: 600;
            margin-right: 5px;
        }
        .student-actions {
            display: flex;
            gap: 10px;
        }
        .btn-approve, .btn-reject {
            padding: 8px 16px;
            border: none;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-approve {
            background: #6bcf7f;
            color: white;
        }
        .btn-approve:hover {
            background: #5cb86e;
        }
        .btn-reject {
            background: #ff6b6b;
            color: white;
        }
        .btn-reject:hover {
            background: #ff5252;
        }
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #ddd;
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
        
        /* Media Queries */
        @media (max-width: 992px) {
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
                padding: 20px;
            }
            
            .students-card {
                padding: 20px;
            }
            
            .student-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .student-actions {
                margin-top: 15px;
                width: 100%;
                justify-content: flex-end;
            }
            
            .student-details {
                grid-template-columns: 1fr;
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
            
            .students-card {
                padding: 15px;
            }
            
            .section-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .student-item {
                padding: 12px;
            }
            
            .student-info h3 {
                font-size: 15px;
            }
            
            .btn-approve, .btn-reject {
                padding: 8px 14px;
                font-size: 13px;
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
                <div class="welcome-text">
                    <h1>Student Approvals</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Student Approvals</h1>
                    <p>Manage new student registration requests</p>
                </div>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span><?= $_SESSION['success'] ?></span>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $_SESSION['error'] ?></span>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            
            <div class="students-card">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-user-clock"></i>
                    </div>
                    <h2 class="section-title">Pending Approvals</h2>
                </div>
                
                <?php if (empty($pending_students)): ?>
                    <div class="empty-state">
                        <i class="fas fa-check-circle"></i>
                        <p>No pending student approvals</p>
                    </div>
                <?php else: ?>
                    <ul class="student-list">
                        <?php foreach ($pending_students as $student): ?>
                            <li class="student-item">
                                <div class="student-info">
                                    <h3><?= htmlspecialchars($student['first_name']) ?> <?= htmlspecialchars($student['last_name']) ?></h3>
                                    <div class="student-details">
                                        <div class="detail-item">
                                            <i class="fas fa-id-card"></i>
                                            <span class="detail-label">Student #:</span>
                                            <span><?= htmlspecialchars($student['student_number']) ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-id-badge"></i>
                                            <span class="detail-label">NIC:</span>
                                            <span><?= htmlspecialchars($student['nic'] ?: 'N/A') ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-envelope"></i>
                                            <span class="detail-label">Email:</span>
                                            <span><?= htmlspecialchars($student['email']) ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-phone"></i>
                                            <span class="detail-label">Mobile:</span>
                                            <span><?= htmlspecialchars($student['phone'] ?: 'N/A') ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-calendar"></i>
                                            <span class="detail-label">Registered:</span>
                                            <span><?= date('M d, Y h:i A', strtotime($student['created_at'])) ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="student-actions">
                                    <a href="?approve=<?= $student['id'] ?>" class="btn-approve">
                                        <i class="fas fa-check"></i> Approve
                                    </a>
                                    <a href="?reject=<?= $student['id'] ?>" class="btn-reject" onclick="return confirm('Are you sure you want to reject this student?')">
                                        <i class="fas fa-times"></i> Reject
                                    </a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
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