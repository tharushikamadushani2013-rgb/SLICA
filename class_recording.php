<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get the student's ID from the students table using the user_id from session
try {
    $stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    $student_id = $student['id'];
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
// Get student's enrolled classes
try {
    $stmt = $pdo->prepare("SELECT c.id, c.name, c.teacher, c.subject 
                          FROM enrollments se 
                          JOIN classes c ON se.class_id = c.id 
                          WHERE se.student_id = ?");
    $stmt->execute([$student_id]);
    $enrolled_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
// Get student's fee payments
try {
    $stmt = $pdo->prepare("SELECT DISTINCT fee_month 
                          FROM fees 
                          WHERE student_id = ? AND status = 'paid'");
    $stmt->execute([$student_id]);
    $paid_months = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
// Get all available recordings (both accessible and non-accessible)
try {
    $sql = "SELECT cr.*, c.name as class_name, c.teacher, c.subject
            FROM class_recordings cr
            JOIN classes c ON cr.class_id = c.id
            ORDER BY cr.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $recordings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
// Helper function to check if a recording is accessible
function isRecordingAccessible($recording, $enrolled_classes, $paid_months) {
    // Check if student is enrolled in the class
    $enrolled = false;
    foreach ($enrolled_classes as $class) {
        if ($class['id'] == $recording['class_id']) {
            $enrolled = true;
            break;
        }
    }
    
    // If enrolled, check if access deadline hasn't passed
    if ($enrolled) {
        if (!$recording['access_deadline'] || new DateTime($recording['access_deadline']) > new DateTime()) {
            return true;
        }
    }
    
    // Check if student has paid for the month the recording was created
    $recording_month = date('Y-m', strtotime($recording['created_at']));
    if (in_array($recording_month, $paid_months)) {
        return true;
    }
    
    return false;
}
// Helper function to get access reason
function getAccessReason($recording, $enrolled_classes, $paid_months) {
    // Check if student is enrolled in the class
    $enrolled = false;
    foreach ($enrolled_classes as $class) {
        if ($class['id'] == $recording['class_id']) {
            $enrolled = true;
            break;
        }
    }
    
    if ($enrolled) {
        // Check if deadline has passed
        if ($recording['access_deadline'] && new DateTime($recording['access_deadline']) <= new DateTime()) {
            return "Access Expired";
        }
        
        // Check if student has paid for the month
        $recording_month = date('Y-m', strtotime($recording['created_at']));
        if (!in_array($recording_month, $paid_months)) {
            return "Payment Required";
        }
    } else {
        // Not enrolled - check if student has paid for the month
        $recording_month = date('Y-m', strtotime($recording['created_at']));
        if (!in_array($recording_month, $paid_months)) {
            return "Payment Required";
        }
    }
    
    return "Access Denied";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Recordings - Student Portal</title>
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
        
        .content-wrapper {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .content-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .content-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(102, 126, 234, 0.1);
            color: #4facfe;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
        }
        .content-title {
            font-size: 22px;
            font-weight: 600;
            color: #333;
        }
        
        /* Filter Section */
        .filter-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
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
            background: rgba(102, 126, 234, 0.1);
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
            gap: 15px;
        }
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        .filter-group label {
            display: block;
            font-weight: 600;
            color: #555;
            margin-bottom: 5px;
        }
        .filter-group select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: white;
        }
        .btn-filter {
            background: #4facfe;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            align-self: flex-end;
            display: flex;
            align-items: center;
        }
        .btn-filter:hover {
            background: #4facfe;
        }
        .btn-filter i {
            margin-right: 5px;
        }
        
        /* Recording Grid */
        .recordings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
        }
        .recording-card {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s ease;
            background: white;
        }
        .recording-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .recording-thumbnail {
            position: relative;
            padding-bottom: 56.25%; /* 16:9 aspect ratio */
            height: 0;
            overflow: hidden;
            background: #f0f0f0;
        }
        .recording-thumbnail img {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .recording-duration {
            position: absolute;
            bottom: 8px;
            right: 8px;
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }
        .recording-content {
            padding: 15px;
        }
        .recording-title {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
            line-height: 1.4;
        }
        .recording-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
            font-size: 12px;
            color: #666;
        }
        .meta-item {
            display: flex;
            align-items: center;
        }
        .meta-item i {
            margin-right: 4px;
            color: #4facfe;
        }
        .recording-actions {
            display: flex;
            gap: 10px;
        }
        .btn-watch {
            flex: 1;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-watch:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(102, 126, 234, 0.3);
        }
        .btn-watch i {
            margin-right: 5px;
        }
        .btn-watch:disabled {
            background: #6c757d;
            cursor: not-allowed;
            opacity: 0.7;
        }
        .btn-watch:disabled:hover {
            transform: none;
            box-shadow: none;
        }
        .access-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }
        .access-badge.enrollment {
            background: #d4edda;
            color: #155724;
        }
        .access-badge.payment {
            background: #cce5ff;
            color: #004085;
        }
        .access-badge.locked {
            background: #f8d7da;
            color: #721c24;
        }
        .deadline-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
            background: #fff3cd;
            color: #856404;
        }
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #999;
        }
        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            color: #ddd;
        }
        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: #666;
        }
        .empty-state p {
            font-size: 14px;
            max-width: 400px;
            margin: 0 auto;
            line-height: 1.6;
        }
        
        /* Video Modal */
        .video-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.9);
            z-index: 2000;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .video-modal.active {
            display: flex;
        }
        .video-container {
            width: 100%;
            max-width: 900px;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        .video-header {
            padding: 15px 20px;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .video-title {
            font-size: 18px;
            font-weight: 600;
        }
        .close-video {
            background: none;
            border: none;
            color: white;
            font-size: 20px;
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        .close-video:hover {
            transform: rotate(90deg);
        }
        .video-player {
            position: relative;
            padding-bottom: 56.25%; /* 16:9 aspect ratio */
            height: 0;
            overflow: hidden;
        }
        .video-player iframe {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
        }
        .video-info {
            padding: 15px 20px;
            border-top: 1px solid #eee;
        }
        .video-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 10px;
            font-size: 14px;
            color: #666;
        }
        .video-meta-item {
            display: flex;
            align-items: center;
        }
        .video-meta-item i {
            margin-right: 5px;
            color: #4facfe;
        }
        
        /* Video Controls Overlay */
        .video-controls {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            background: linear-gradient(transparent, rgba(0,0,0,0.7));
            padding: 20px;
            display: flex;
            justify-content: center;
            gap: 15px;
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        .video-player:hover .video-controls {
            opacity: 1;
        }
        .video-control-btn {
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .video-control-btn:hover {
            background: rgba(255,255,255,0.3);
            transform: scale(1.1);
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .recordings-grid {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .content-title {
                font-size: 20px;
            }
            .recordings-grid {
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
                padding: 20px;
            }
            
            .content-wrapper {
                padding: 20px;
            }
            
            .recordings-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-controls {
                flex-direction: column;
                gap: 10px;
            }
            
            .filter-group {
                min-width: 100%;
            }
            
            .btn-filter {
                width: 100%;
                justify-content: center;
            }
            
            .video-container {
                max-width: 100%;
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
            
            .content-wrapper {
                padding: 15px;
            }
            
            .content-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .content-title {
                font-size: 18px;
            }
            
            .filter-section {
                padding: 12px;
            }
            
            .filter-header {
                margin-bottom: 10px;
            }
            
            .filter-title {
                font-size: 16px;
            }
            
            .recording-card {
                margin-bottom: 15px;
            }
            
            .recording-content {
                padding: 12px;
            }
            
            .recording-title {
                font-size: 15px;
            }
            
            .btn-watch {
                padding: 10px;
                font-size: 13px;
            }
            
            .video-header {
                padding: 12px 15px;
            }
            
            .video-title {
                font-size: 16px;
            }
            
            .video-info {
                padding: 12px 15px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php require_once 'student_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Class Recordings</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Class Recordings</h1>
                    <p>Access video lectures from your enrolled classes</p>
                </div>
            </div>
            
            <div class="content-wrapper">
                <div class="content-header">
                    <div class="content-icon">
                        <i class="fab fa-youtube"></i>
                    </div>
                    <h2 class="content-title">Available Recordings</h2>
                </div>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <div class="filter-header">
                        <div class="filter-icon">
                            <i class="fas fa-filter"></i>
                        </div>
                        <h3 class="filter-title">Filter Recordings</h3>
                    </div>
                    <div class="filter-controls">
                        <div class="filter-group">
                            <label for="class_filter">Class:</label>
                            <select id="class_filter" onchange="filterRecordings()">
                                <option value="">All Classes</option>
                                <?php foreach ($enrolled_classes as $class): ?>
                                    <option value="<?= $class['id'] ?>"><?= htmlspecialchars($class['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="month_filter">Month:</label>
                            <select id="month_filter" onchange="filterRecordings()">
                                <option value="">All Months</option>
                                <?php 
                                // Get unique months from recordings
                                $months = [];
                                foreach ($recordings as $recording) {
                                    $month = date('Y-m', strtotime($recording['created_at']));
                                    $months[$month] = date('F Y', strtotime($recording['created_at']));
                                }
                                ksort($months);
                                foreach ($months as $key => $value): ?>
                                    <option value="<?= $key ?>"><?= $value ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="access_filter">Access Type:</label>
                            <select id="access_filter" onchange="filterRecordings()">
                                <option value="">All</option>
                                <option value="accessible">Accessible</option>
                                <option value="locked">Payment Required</option>
                            </select>
                        </div>
                        <button type="button" class="btn-filter" onclick="resetFilters()">
                            <i class="fas fa-sync-alt"></i> Reset
                        </button>
                    </div>
                </div>
                
                <?php if (empty($recordings)): ?>
                    <div class="empty-state">
                        <i class="fas fa-video-slash"></i>
                        <h3>No Recordings Available</h3>
                        <p>You don't have access to any class recordings at the moment. Make sure you're enrolled in classes and have paid the required fees.</p>
                    </div>
                <?php else: ?>
                    <div class="recordings-grid" id="recordingsGrid">
                        <?php foreach ($recordings as $recording): ?>
                            <?php
                            $accessible = isRecordingAccessible($recording, $enrolled_classes, $paid_months);
                            $accessReason = getAccessReason($recording, $enrolled_classes, $paid_months);
                            $recordingMonth = date('Y-m', strtotime($recording['created_at']));
                            
                            // Check if student is enrolled in this class
                            $enrolledInClass = false;
                            foreach ($enrolled_classes as $class) {
                                if ($class['id'] == $recording['class_id']) {
                                    $enrolledInClass = true;
                                    break;
                                }
                            }
                            
                            // Check if student has paid for this month
                            $paidForMonth = in_array($recordingMonth, $paid_months);
                            ?>
                            
                            <div class="recording-card" 
                                 data-class-id="<?= $recording['class_id'] ?>" 
                                 data-access-type="<?= $accessible ? 'accessible' : 'locked' ?>"
                                 data-month="<?= $recordingMonth ?>">
                                <div class="recording-thumbnail">
                                    <img src="https://img.youtube.com/vi/<?= htmlspecialchars($recording['video_id']) ?>/maxresdefault.jpg" alt="Video thumbnail">
                                    <div class="recording-duration">
                                        <i class="fas fa-clock"></i> Live
                                    </div>
                                </div>
                                <div class="recording-content">
                                    <div class="recording-title">
                                        <?= htmlspecialchars($recording['title']) ?>
                                        <?php if ($accessible): ?>
                                            <?php if ($enrolledInClass): ?>
                                                <span class="access-badge enrollment">
                                                    <i class="fas fa-graduation-cap"></i>
                                                    Enrolled
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($paidForMonth): ?>
                                                <span class="access-badge payment">
                                                    <i class="fas fa-credit-card"></i>
                                                    Paid
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="access-badge locked">
                                                <i class="fas fa-lock"></i>
                                                <?= $accessReason ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($recording['access_deadline'] && new DateTime($recording['access_deadline']) > new DateTime()): ?>
                                            <span class="deadline-badge">
                                                <i class="fas fa-clock"></i>
                                                <?= date('M d', strtotime($recording['access_deadline'])) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="recording-meta">
                                        <div class="meta-item">
                                            <i class="fas fa-chalkboard"></i>
                                            <?= htmlspecialchars($recording['class_name']) ?>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fas fa-user-tie"></i>
                                            <?= htmlspecialchars($recording['teacher']) ?>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fas fa-calendar-alt"></i>
                                            <?= date('M d, Y', strtotime($recording['created_at'])) ?>
                                        </div>
                                    </div>
                                    <div class="recording-actions">
                                        <?php if ($accessible): ?>
                                            <button class="btn-watch" onclick="openVideoModal('<?= htmlspecialchars($recording['video_id']) ?>', '<?= htmlspecialchars($recording['title']) ?>', '<?= htmlspecialchars($recording['class_name']) ?>', '<?= htmlspecialchars($recording['teacher']) ?>', '<?= date('M d, Y', strtotime($recording['created_at'])) ?>')">
                                                <i class="fas fa-play"></i> 
                                                Watch Now
                                            </button>
                                        <?php else: ?>
                                            <button class="btn-watch" disabled>
                                                <i class="fas fa-lock"></i> 
                                                <?= $accessReason ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <!-- Video Modal -->
    <div class="video-modal" id="videoModal">
        <div class="video-container">
            <div class="video-header">
                <h3 class="video-title" id="videoModalTitle">Video Title</h3>
                <button class="close-video" id="closeVideoModal">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="video-player">
                <iframe id="videoPlayer" src="" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                <div class="video-controls">
                    <button class="video-control-btn" id="playPauseBtn" title="Play/Pause">
                        <i class="fas fa-play"></i>
                    </button>
                    <button class="video-control-btn" id="muteBtn" title="Mute/Unmute">
                        <i class="fas fa-volume-up"></i>
                    </button>
                    <button class="video-control-btn" id="fullscreenBtn" title="Fullscreen">
                        <i class="fas fa-expand"></i>
                    </button>
                </div>
            </div>
            <div class="video-info">
                <div class="video-meta">
                    <div class="video-meta-item">
                        <i class="fas fa-chalkboard"></i>
                        <span id="videoClass">Class Name</span>
                    </div>
                    <div class="video-meta-item">
                        <i class="fas fa-user-tie"></i>
                        <span id="videoTeacher">Teacher</span>
                    </div>
                    <div class="video-meta-item">
                        <i class="fas fa-calendar-alt"></i>
                        <span id="videoDate">Date</span>
                    </div>
                </div>
            </div>
        </div>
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
        
        function filterRecordings() {
            const classFilter = document.getElementById('class_filter').value;
            const monthFilter = document.getElementById('month_filter').value;
            const accessFilter = document.getElementById('access_filter').value;
            const cards = document.querySelectorAll('.recording-card');
            
            cards.forEach(card => {
                const classId = card.getAttribute('data-class-id');
                const month = card.getAttribute('data-month');
                const accessType = card.getAttribute('data-access-type');
                
                let showCard = true;
                
                // Filter by class
                if (classFilter && classId !== classFilter) {
                    showCard = false;
                }
                
                // Filter by month
                if (monthFilter && month !== monthFilter) {
                    showCard = false;
                }
                
                // Filter by access type
                if (accessFilter && accessType !== accessType) {
                    showCard = false;
                }
                
                card.style.display = showCard ? 'block' : 'none';
            });
        }
        
        function resetFilters() {
            document.getElementById('class_filter').value = '';
            document.getElementById('month_filter').value = '';
            document.getElementById('access_filter').value = '';
            document.querySelectorAll('.recording-card').forEach(card => {
                card.style.display = 'block';
            });
        }
        
        // Video Modal Functions
        let player = null;
        
        function openVideoModal(videoId, title, className, teacher, date) {
            const modal = document.getElementById('videoModal');
            const playerElement = document.getElementById('videoPlayer');
            const titleElement = document.getElementById('videoModalTitle');
            const classElement = document.getElementById('videoClass');
            const teacherElement = document.getElementById('videoTeacher');
            const dateElement = document.getElementById('videoDate');
            
            // Set video source with restrictive parameters
            const embedUrl = `https://www.youtube.com/embed/${videoId}?` +
                'rel=0&' +                    // Don't show related videos
                'modestbranding=1&' +         // Minimize YouTube branding
                'showinfo=0&' +               // Hide video title and uploader info
                'iv_load_policy=3&' +         // Hide annotations
                'controls=0&' +                // Hide YouTube controls
                'disablekb=1&' +              // Disable keyboard controls
                'fs=0&' +                     // Disable fullscreen button
                'playsinline=1&' +            // Play inline on iOS
                'widget_referrer=' + encodeURIComponent(window.location.href) + '&' +
                'origin=' + encodeURIComponent(window.location.origin) + '&' +
                'enablejsapi=1';              // Enable JavaScript API
            
            playerElement.src = embedUrl;
            
            // Set video information
            titleElement.textContent = title;
            classElement.textContent = className;
            teacherElement.textContent = teacher;
            dateElement.textContent = date;
            
            // Show modal
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
            
            // Initialize YouTube API
            if (typeof YT !== 'undefined') {
                player = new YT.Player('videoPlayer', {
                    events: {
                        'onReady': onPlayerReady,
                        'onStateChange': onPlayerStateChange
                    }
                });
            }
        }
        
        function onPlayerReady(event) {
            // Auto-play the video
            event.target.playVideo();
        }
        
        function onPlayerStateChange(event) {
            // Update play/pause button
            const playPauseBtn = document.getElementById('playPauseBtn');
            if (event.data == YT.PlayerState.PLAYING) {
                playPauseBtn.innerHTML = '<i class="fas fa-pause"></i>';
            } else {
                playPauseBtn.innerHTML = '<i class="fas fa-play"></i>';
            }
        }
        
        function closeVideoModal() {
            const modal = document.getElementById('videoModal');
            const playerElement = document.getElementById('videoPlayer');
            
            // Stop video playback
            if (player) {
                player.stopVideo();
            }
            playerElement.src = '';
            
            // Hide modal
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
        
        // Custom video controls
        document.addEventListener('DOMContentLoaded', function() {
            // Play/Pause button
            const playPauseBtn = document.getElementById('playPauseBtn');
            if (playPauseBtn) {
                playPauseBtn.addEventListener('click', function() {
                    if (player) {
                        if (player.getPlayerState() === YT.PlayerState.PLAYING) {
                            player.pauseVideo();
                        } else {
                            player.playVideo();
                        }
                    }
                });
            }
            
            // Mute/Unmute button
            const muteBtn = document.getElementById('muteBtn');
            if (muteBtn) {
                muteBtn.addEventListener('click', function() {
                    if (player) {
                        if (player.isMuted()) {
                            player.unMute();
                            muteBtn.innerHTML = '<i class="fas fa-volume-up"></i>';
                        } else {
                            player.mute();
                            muteBtn.innerHTML = '<i class="fas fa-volume-mute"></i>';
                        }
                    }
                });
            }
            
            // Fullscreen button
            const fullscreenBtn = document.getElementById('fullscreenBtn');
            if (fullscreenBtn) {
                fullscreenBtn.addEventListener('click', function() {
                    const modal = document.getElementById('videoModal');
                    if (modal.requestFullscreen) {
                        modal.requestFullscreen();
                    } else if (modal.webkitRequestFullscreen) {
                        modal.webkitRequestFullscreen();
                    } else if (modal.msRequestFullscreen) {
                        modal.msRequestFullscreen();
                    }
                });
            }
        });
        
        // Event listeners for modal
        document.getElementById('closeVideoModal').addEventListener('click', closeVideoModal);
        
        // Close modal when clicking outside the video container
        document.getElementById('videoModal').addEventListener('click', function(event) {
            if (event.target === this) {
                closeVideoModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeVideoModal();
            }
        });
        
        // Load YouTube IFrame API
        const tag = document.createElement('script');
        tag.src = "https://www.youtube.com/iframe_api";
        const firstScriptTag = document.getElementsByTagName('script')[0];
        firstScriptTag.parentNode.insertBefore(tag, firstScriptTag);
    </script>
</body>
</html>