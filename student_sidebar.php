<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Authentication check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

// Database connection
require_once '../config/db.php';

// Get student information
try {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        header("Location: ../auth/login.php");
        exit();
    }
} catch (PDOException $e) {
    // Log error and redirect
    error_log("Database error: " . $e->getMessage());
    header("Location: ../auth/login.php");
    exit();
}
?>
<style>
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
    .sidebar {
        width: 260px;
        background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        color: black;
        padding: 20px 0;
        position: fixed;
        height: 100vh;
        overflow-y: auto;
        z-index: 1000;
        box-shadow: 4px 0 15px rgba(0,0,0,0.1);
        font-size: 14px;
    }
    .sidebar-header {
        padding: 0 20px 30px;
        text-align: center;
        border-bottom: 1px solid rgba(255,255,255,0.1);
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
        color: black;
        text-decoration: none;
        transition: all 0.3s ease;
    }
    .nav-link:hover {
        background: rgba(255,255,255,0.1);
        color: white;
    }
    .nav-link.active {
        background: rgba(255,255,255,0.2);
        color: black;
    }
    .nav-link i {
        width: 20px;
        margin-right: 15px;
    }
</style>
<!-- Sidebar -->
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="user-avatar">
            <?php if (!empty($student['image_path'])): ?>
                <img src="../uploads/students/<?= htmlspecialchars($student['image_path']) ?>" alt="Student Avatar" class="avatar-img">
            <?php else: ?>
                <i class="fas fa-user"></i>
            <?php endif; ?>
        </div>
        <h2><?= htmlspecialchars($student['first_name']) ?> <?= htmlspecialchars($student['last_name']) ?></h2>
        <p>
            <?php if (!empty($student['student_number'])): ?>
                Student #: <?= htmlspecialchars($student['student_number']) ?>
            <?php else: ?>
                Student ID: <?= htmlspecialchars($student['id']) ?>
            <?php endif; ?>
        </p>
    </div>
    <ul class="nav-menu">
        <li class="nav-item">
            <a href="dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt"></i>
                Dashboard
            </a>
        </li>
        <li class="nav-item">
            <a href="attendance.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'attendance.php' ? 'active' : '' ?>">
                <i class="fas fa-clock"></i>
                Attendance
            </a>
        </li>
        <li class="nav-item">
            <a href="view_classes.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'view_classes.php' ? 'active' : '' ?>">
                <i class="fas fa-chalkboard"></i>
                My Classes
            </a>
        </li>
        <li class="nav-item">
            <a href="view_schedule.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'view_schedule.php' ? 'active' : '' ?>">
                <i class="fas fa-calendar-alt"></i>
                Class Days
            </a>
        </li>
        <li class="nav-item">
            <a href="online_class.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'online_class.php' ? 'active' : '' ?>">
                <i class="fas fa-globe"></i>
                Online Classes
            </a>
        </li>
        <li class="nav-item">
            <a href="student_materials.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'student_materials.php' ? 'active' : '' ?>">
                <i class="fas fa-book"></i>
                My Materials
            </a>
        </li>
        <li class="nav-item">
            <a href="my_assignments.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'my_assignments.php' ? 'active' : '' ?>">
                <i class="fas fa-tasks"></i>
                My Assignments
            </a>
        </li>
        <li class="nav-item">
            <a href="fee_status.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'fee_status.php' ? 'active' : '' ?>">
                <i class="fas fa-money-bill-wave"></i>
                Fee Status
            </a>
        </li>
        <li class="nav-item">
            <a href="quizzes.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'quizzes.php' ? 'active' : '' ?>">
                <i class="fas fa-question-circle"></i>
                All Quizzes
            </a>
        </li>
        <li class="nav-item">
            <a href="quiz_results.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'quiz_results.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-bar"></i>
                Quiz Results
            </a>
        </li>
        <li class="nav-item">
            <a href="class_recording.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'class_recording.php' ? 'active' : '' ?>">
                <i class="fas fa-video"></i>
                Class Recordings
            </a>
        </li>
        <li class="nav-item">
            <a href="profile.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'profile.php' ? 'active' : '' ?>">
                <i class="fas fa-user-cog"></i>
                My Profile
            </a>
        </li>
        <li class="nav-item">
            <a href="../auth/logout.php" class="nav-link">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </li>
    </ul>
</aside>