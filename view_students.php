<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Handle search
$search = isset($_GET['search']) ? $_GET['search'] : '';
$search_condition = '';
$params = [];
if (!empty($search)) {
    $search_condition = "WHERE (s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_number LIKE ? OR s.email LIKE ?)";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param, $search_param];
}
// Handle delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $student_id = $_GET['delete'];
    
    try {
        // First check if student has enrollments
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE student_id = ?");
        $stmt->execute([$student_id]);
        $enrollment_count = $stmt->fetchColumn();
        
        if ($enrollment_count > 0) {
            $_SESSION['error'] = "Cannot delete student: The student has enrollment records.";
            header("Location: view_students.php");
            exit();
        }
        
        // Get complete student record before deletion
        $stmt = $pdo->prepare("SELECT s.*, u.username, u.id as user_id 
                              FROM students s 
                              JOIN users u ON s.user_id = u.id 
                              WHERE s.id = ?");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$student) {
            $_SESSION['error'] = "Student not found.";
            header("Location: view_students.php");
            exit();
        }
        
        // Ensure student_history table exists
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
            type VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL,
            created_by INT,
            INDEX (student_id),
            INDEX (type)
        )");
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Prepare data for history table
        $historyData = [
            'student_id' => $student['id'],
            'user_id' => $student['user_id'],
            'student_number' => $student['student_number'],
            'first_name' => $student['first_name'],
            'last_name' => $student['last_name'],
            'email' => $student['email'],
            'nic' => $student['nic'],
            'phone' => $student['phone'],
            'address' => $student['address'],
            'stream' => $student['stream'],
            'subjects' => $student['subjects'],
            'image_path' => $student['image_path'],
            'approved' => $student['approved'],
            'deleted_at' => date('Y-m-d H:i:s'),
            'deleted_by' => $_SESSION['user_id'],
            'type' => 'delete',
            'created_at' => $student['created_at'],
            'created_by' => $student['created_by']
        ];
        
        // Build column and value placeholders
        $columns = implode(', ', array_keys($historyData));
        $placeholders = ':' . implode(', :', array_keys($historyData));
        
        // Insert into history table
        $stmt = $pdo->prepare("INSERT INTO student_history ($columns) VALUES ($placeholders)");
        $stmt->execute($historyData);
        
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
                @unlink($image_path); // Use @ to suppress warnings if deletion fails
            }
        }
        
        // Commit transaction
        $pdo->commit();
        $_SESSION['success'] = "Student deleted successfully! Record saved to history with deletion details.";
    } catch (Exception $e) {
        // Rollback only if transaction is active
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = "Error deleting student: " . $e->getMessage();
    }
    
    header("Location: view_students.php");
    exit();
}
// Get all students
$stmt = $pdo->prepare("SELECT s.*, u.username 
                        FROM students s 
                        JOIN users u ON s.user_id = u.id 
                        $search_condition 
                        ORDER BY s.created_at DESC");
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Students - Admin Panel</title>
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
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .search-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .search-form {
            display: flex;
            gap: 10px;
        }
        .search-input {
            flex: 1;
            padding: 10px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 13px;
        }
        .search-input:focus {
            outline: none;
            border-color: #667eea;
        }
        .btn-search {
            padding: 10px 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-search:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .students-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        .students-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .students-header h2 {
            font-size: 18px;
            font-weight: 600;
        }
        .students-count {
            background: rgba(255,255,255,0.2);
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 14px;
        }
        .table-container {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e1e5eb;
        }
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        td {
            font-size: 13px;
        }
        tr:hover {
            background: #f8f9fa;
        }
        .student-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            margin-right: 10px;
            overflow: hidden;
        }
        .student-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .student-info {
            display: flex;
            align-items: center;
        }
        .student-details h3 {
            font-size: 15px;
            margin-bottom: 3px;
            color: #333;
        }
        .student-details p {
            font-size: 13px;
            color: #666;
        }
        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .status-approved {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .action-icons {
            display: flex;
            gap: 10px;
        }
        .action-icon {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .action-icon.view {
            background: #e3f2fd;
            color: #1976d2;
        }
        .action-icon.edit {
            background: #e8f5e9;
            color: #388e3c;
        }
        .action-icon.delete {
            background: #ffebee;
            color: #d32f2f;
        }
        .action-icon:hover {
            transform: scale(1.1);
        }
        .no-students {
            text-align: center;
            padding: 40px;
            color: #666;
        }
        .no-students i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #ccc;
        }
        .no-students h3 {
            margin-bottom: 5px;
            color: #555;
        }
        /* Confirmation Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            animation: fadeIn 0.3s ease;
        }
        .modal-content {
            background-color: white;
            margin: 15% auto;
            padding: 25px;
            border-radius: 15px;
            width: 90%;
            max-width: 400px;
            text-align: center;
            animation: slideIn 0.3s ease;
        }
        .modal-icon {
            font-size: 48px;
            color: #d32f2f;
            margin-bottom: 15px;
        }
        .modal h3 {
            margin-bottom: 10px;
            color: #333;
        }
        .modal p {
            margin-bottom: 20px;
            color: #666;
        }
        .modal-buttons {
            display: flex;
            gap: 10px;
            justify-content: center;
        }
        .btn-cancel {
            padding: 8px 20px;
            background: #e1e5eb;
            color: #555;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
        }
        .btn-confirm {
            padding: 8px 20px;
            background: #d32f2f;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
        }
        /* Alert Styles */
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 14px;
        }
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        /* Enrolled indicator */
        .enrolled-indicator {
            display: inline-block;
            padding: 3px 8px;
            background-color: #e3f2fd;
            color: #1976d2;
            border-radius: 4px;
            font-size: 11px;
            margin-left: 5px;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes slideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        /* Mobile Responsiveness */
        @media (min-width: 769px) {
            .search-form {
                flex-direction: row;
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
            
            .search-form {
                flex-direction: column;
            }
            
            .table-container {
                font-size: 12px;
            }
            
            th, td {
                padding: 10px 5px;
            }
            
            .student-info {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .student-avatar {
                margin-bottom: 5px;
                margin-right: 0;
            }
            
            .action-icons {
                flex-direction: column;
                gap: 5px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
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
            
            .search-container {
                padding: 15px;
            }
            
            .students-header {
                padding: 12px 15px;
            }
            
            .students-header h2 {
                font-size: 16px;
            }
            
            .students-count {
                font-size: 12px;
                padding: 4px 10px;
            }
            
            .table-container {
                font-size: 11px;
            }
            
            th, td {
                padding: 8px 4px;
            }
            
            .student-avatar {
                width: 32px;
                height: 32px;
            }
            
            .student-details h3 {
                font-size: 13px;
            }
            
            .student-details p {
                font-size: 11px;
            }
            
            .status-badge {
                font-size: 10px;
                padding: 3px 8px;
            }
            
            .enrolled-indicator {
                font-size: 9px;
                padding: 2px 6px;
            }
            
            .action-icon {
                width: 28px;
                height: 28px;
            }
            
            .action-icon i {
                font-size: 12px;
            }
            
            .modal-content {
                padding: 20px;
                margin: 20% auto;
            }
            
            .modal-icon {
                font-size: 36px;
            }
            
            .modal h3 {
                font-size: 18px;
            }
            
            .modal p {
                font-size: 14px;
            }
            
            .btn-cancel, .btn-confirm {
                padding: 6px 15px;
                font-size: 13px;
            }
            
            .alert {
                padding: 12px;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?PHP require_once 'admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>Student Profiles</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Student Profiles</h1>
                    <p>View and manage all student accounts</p>
                </div>
                <div class="action-buttons">
                    <a href="add_student.php" class="btn btn-primary">
                        <i class="fas fa-user-plus"></i> Add New Student
                    </a>
                </div>
            </div>
            
            <!-- Alert Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <?= $_SESSION['success'] ?>
                    <?php unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger">
                    <?= $_SESSION['error'] ?>
                    <?php unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>
            
            <!-- Search Container -->
            <div class="search-container">
                <form class="search-form" method="GET">
                    <input type="text" class="search-input" name="search" placeholder="Search by name, student number, or email..." value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn-search">
                        <i class="fas fa-search"></i> Search
                    </button>
                </form>
            </div>
            
            <!-- Students Container -->
            <div class="students-container">
                <div class="students-header">
                    <h2>All Students</h2>
                    <div class="students-count"><?= count($students) ?> Students</div>
                </div>
                
                <?php if (count($students) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Student Number</th>
                                    <th>Contact</th>
                                    <th>Stream</th>
                                    <th>Status</th>
                                    <th>Account Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $student): ?>
                                    <?php
                                    // Check if student has enrollments
                                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE student_id = ?");
                                    $stmt->execute([$student['id']]);
                                    $hasEnrollments = $stmt->fetchColumn() > 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="student-info">
                                                <div class="student-avatar">
                                                    <?php if (!empty($student['image_path'])): ?>
                                                        <img src="../uploads/students/<?= htmlspecialchars($student['image_path']) ?>" alt="<?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>">
                                                    <?php else: ?>
                                                        <?= strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="student-details">
                                                    <h3><?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></h3>
                                                    <p>@<?= htmlspecialchars($student['username']) ?>
                                                    <?php if ($hasEnrollments): ?>
                                                        <span class="enrolled-indicator">Enrolled</span>
                                                    <?php endif; ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= htmlspecialchars($student['student_number']) ?></td>
                                        <td>
                                            <div><?= htmlspecialchars($student['email']) ?></div>
                                            <?php if (!empty($student['phone'])): ?>
                                                <div><?= htmlspecialchars($student['phone']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($student['stream'] ?: 'N/A') ?></td>
                                        <td>
                                            <span class="status-badge <?= $student['approved'] ? 'status-approved' : 'status-pending' ?>">
                                                <?= $student['approved'] ? 'Approved' : 'Pending' ?>
                                            </span>
                                        </td>
                                        <td><?= date('M d, Y', strtotime($student['created_at'])) ?></td>
                                        <td>
                                            <div class="action-icons">
                                                <a href="view_student.php?id=<?= $student['id'] ?>" class="action-icon view" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="edit_student.php?id=<?= $student['id'] ?>" class="action-icon edit" title="Edit Student">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <?php if (!$hasEnrollments): ?>
                                                    <a href="javascript:void(0);" class="action-icon delete" title="Delete Student" onclick="confirmDelete(<?= $student['id'] ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <div class="action-icon delete" style="opacity: 0.5; cursor: not-allowed;" title="Cannot delete enrolled student">
                                                        <i class="fas fa-trash"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="no-students">
                        <i class="fas fa-user-graduate"></i>
                        <h3>No students found</h3>
                        <p><?= empty($search) ? 'There are no students registered yet.' : 'No students match your search criteria.' ?></p>
                        <?php if (empty($search)): ?>
                            <a href="add_student.php" class="btn btn-primary" style="margin-top: 15px;">
                                <i class="fas fa-user-plus"></i> Add First Student
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3>Confirm Deletion</h3>
            <p>Are you sure you want to delete this student? This action cannot be undone, but a record will be saved to history.</p>
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeModal()">Cancel</button>
                <button id="deleteConfirm" class="btn-confirm">Delete</button>
            </div>
        </div>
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
        
        // Delete confirmation
        let studentIdToDelete = null;
        
        function confirmDelete(studentId) {
            studentIdToDelete = studentId;
            document.getElementById('deleteModal').style.display = 'block';
        }
        
        function closeModal() {
            document.getElementById('deleteModal').style.display = 'none';
            studentIdToDelete = null;
        }
        
        // Handle delete confirmation
        document.getElementById('deleteConfirm').addEventListener('click', function() {
            if (studentIdToDelete) {
                // Redirect to delete URL
                window.location.href = 'view_students.php?delete=' + studentIdToDelete;
            }
        });
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('deleteModal');
            if (event.target == modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>