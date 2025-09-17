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
// Check if database connection is established
if (!isset($pdo) || $pdo === null) {
    die("Database connection not established.");
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Check if student record exists
if (!$student) {
    die("Student record not found. Please contact the administrator.");
}
// Ensure student ID is available
if (!isset($student['id'])) {
    die("Student ID is missing in the student record. Please contact the administrator.");
}
$studentId = $student['id'];
// Get enrolled classes
$stmt = $pdo->prepare("SELECT c.id, c.name FROM enrollments e JOIN classes c ON e.class_id = c.id WHERE e.student_id = ? AND c.status = 'active'");
$stmt->execute([$studentId]);
$enrolledClasses = $stmt->fetchAll();
// Create an array of class IDs for easier lookup
$classIds = array_column($enrolledClasses, 'id');
// Get assignments for enrolled classes (excluding overdue assignments)
$assignments = [];
if (!empty($classIds)) {
    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $stmt = $pdo->prepare("SELECT a.*, c.name as class_name 
                          FROM assignments a 
                          JOIN classes c ON a.class_id = c.id 
                          WHERE a.class_id IN ($placeholders) 
                          AND a.due_date >= NOW()
                          ORDER BY a.due_date ASC");
    $stmt->execute($classIds);
    $assignments = $stmt->fetchAll();
}
// Get submission status for each assignment
$submissionStatus = [];
// Check if assignment_submissions table exists
$submissionsTableExists = false;
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'assignment_submissions'");
    $submissionsTableExists = $stmt->rowCount() > 0;
} catch (PDOException $e) {
    // Table doesn't exist or error occurred
}
if ($submissionsTableExists) {
    foreach ($assignments as $assignment) {
        $stmt = $pdo->prepare("SELECT * FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
        $stmt->execute([$assignment['id'], $studentId]);
        $submission = $stmt->fetch();
        
        // Store submission status if it exists
        if ($submission) {
            $submissionStatus[$assignment['id']] = [
                'status' => $submission['status'],
                'grade' => $submission['grade'] ?? null,
                'submission_date' => $submission['submission_date'] ?? null,
                'feedback' => $submission['feedback'] ?? null
            ];
        } else {
            $submissionStatus[$assignment['id']] = null;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assignments - Student Portal</title>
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
        .filter-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .filter-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 15px;
            color: #333;
        }
        .filter-options {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        .filter-btn {
            padding: 8px 16px;
            border: 2px solid #e9ecef;
            border-radius: 20px;
            background: white;
            color: #666;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .filter-btn:hover {
            border-color: #4facfe;
            color: #4facfe;
        }
        .filter-btn.active {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            border-color: #4facfe;
            color: white;
        }
        .assignments-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
        }
        .assignment-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s ease;
            overflow: hidden;
        }
        .assignment-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        .assignment-header {
            padding: 20px;
            border-bottom: 1px solid #e9ecef;
        }
        .assignment-class {
            font-size: 14px;
            color: #4facfe;
            font-weight: 600;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
        }
        .assignment-class i {
            margin-right: 6px;
        }
        .assignment-title {
            font-size: 18px;
            font-weight: 700;
            color: #333;
            margin-bottom: 10px;
        }
        .assignment-description {
            color: #666;
            font-size: 14px;
            line-height: 1.5;
        }
        .assignment-body {
            padding: 20px;
        }
        .assignment-meta {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            color: #666;
            font-size: 14px;
        }
        .meta-item i {
            margin-right: 6px;
            color: #4facfe;
        }
        .assignment-status {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        .status-badge i {
            margin-right: 5px;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .status-submitted {
            background: #d4edda;
            color: #155724;
        }
        .status-graded {
            background: #d1ecf1;
            color: #0c5460;
        }
        .assignment-actions {
            display: flex;
            gap: 10px;
        }
        .action-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .action-btn i {
            margin-right: 5px;
        }
        .btn-view {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-view:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-submit {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
        }
        .btn-resubmit {
            background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);
            color: white;
        }
        .btn-resubmit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 152, 0, 0.4);
        }
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
            color: #4facfe;
        }
        .empty-state h3 {
            font-size: 22px;
            margin-bottom: 10px;
            color: #333;
        }
        .empty-state p {
            font-size: 16px;
            color: #666;
            max-width: 500px;
            margin: 0 auto;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .assignments-container {
                grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .assignments-container {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
            .page-title h1 {
                font-size: 24px;
            }
            .filter-title {
                font-size: 16px;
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
            
            .assignments-container {
                grid-template-columns: 1fr;
            }
            
            .filter-section {
                padding: 15px;
            }
            
            .filter-options {
                justify-content: center;
            }
            
            .assignment-card {
                margin-bottom: 15px;
            }
            
            .assignment-header {
                padding: 15px;
            }
            
            .assignment-body {
                padding: 15px;
            }
            
            .assignment-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }
            
            .assignment-actions {
                flex-direction: column;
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
            
            .filter-section {
                padding: 12px;
            }
            
            .filter-btn {
                padding: 6px 12px;
                font-size: 13px;
            }
            
            .assignment-header {
                padding: 12px;
            }
            
            .assignment-title {
                font-size: 16px;
            }
            
            .assignment-body {
                padding: 12px;
            }
            
            .status-badge {
                padding: 4px 10px;
                font-size: 11px;
            }
            
            .action-btn {
                padding: 8px;
                font-size: 13px;
            }
            
            .empty-state {
                padding: 40px 15px;
            }
            
            .empty-state i {
                font-size: 48px;
            }
            
            .empty-state h3 {
                font-size: 20px;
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
                    <h1>My Assignments</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>My Assignments</h1>
                    <p>View and submit your assignments</p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <!-- Filter Section -->
            <div class="filter-section">
                <h2 class="filter-title">Filter Assignments</h2>
                <div class="filter-options">
                    <button class="filter-btn active" data-filter="all">All</button>
                    <button class="filter-btn" data-filter="pending">Pending</button>
                    <button class="filter-btn" data-filter="submitted">Submitted</button>
                    <button class="filter-btn" data-filter="graded">Graded</button>
                </div>
            </div>
            
            <!-- Assignments Container -->
            <?php if (empty($assignments)): ?>
                <div class="empty-state">
                    <i class="fas fa-clipboard-list"></i>
                    <h3>No Assignments Found</h3>
                    <p>You don't have any active assignments at the moment. Check back later for new assignments from your teachers.</p>
                </div>
            <?php else: ?>
                <div class="assignments-container">
                    <?php foreach ($assignments as $assignment): ?>
                        <?php 
                        // Initialize status variables
                        $status = 'pending';
                        $statusClass = 'status-pending';
                        $statusIcon = 'fas fa-clock';
                        $statusText = 'Pending';
                        
                        // Check if student has submitted
                        $submission = $submissionStatus[$assignment['id']] ?? null;
                        
                        if ($submission) {
                            // Use actual submission status from database
                            $dbStatus = $submission['status'];
                            
                            // Debug output - remove after testing
                            // echo "<!-- Assignment ID: " . $assignment['id'] . ", DB Status: " . $dbStatus . " -->";
                            
                            switch ($dbStatus) {
                                case 'submitted':
                                    $status = 'submitted';
                                    $statusClass = 'status-submitted';
                                    $statusIcon = 'fas fa-check-circle';
                                    $statusText = 'Submitted';
                                    break;
                                case 'graded':
                                    $status = 'graded';
                                    $statusClass = 'status-graded';
                                    $statusIcon = 'fas fa-star';
                                    $statusText = 'Graded';
                                    break;
                                default:
                                    // If status exists but is not recognized, treat as submitted
                                    $status = 'submitted';
                                    $statusClass = 'status-submitted';
                                    $statusIcon = 'fas fa-check-circle';
                                    $statusText = 'Submitted';
                            }
                        }
                        
                        // Format due date
                        $dueDate = date('M d, Y', strtotime($assignment['due_date']));
                        $dueTime = date('h:i A', strtotime($assignment['due_date']));
                        ?>
                        <div class="assignment-card" data-status="<?php echo $status; ?>">
                            <div class="assignment-header">
                                <div class="assignment-class">
                                    <i class="fas fa-chalkboard-teacher"></i>
                                    <?php echo htmlspecialchars($assignment['class_name']); ?>
                                </div>
                                <h3 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h3>
                                <p class="assignment-description"><?php echo htmlspecialchars($assignment['description']); ?></p>
                            </div>
                            <div class="assignment-body">
                                <div class="assignment-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-calendar-alt"></i>
                                        <?php echo $dueDate; ?>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-clock"></i>
                                        <?php echo $dueTime; ?>
                                    </div>
                                    <!-- Add grade display if graded -->
                                    <?php if ($status === 'graded' && !empty($submission['grade'])): ?>
                                        <div class="meta-item">
                                            <i class="fas fa-star"></i>
                                            Grade: <?php echo htmlspecialchars($submission['grade']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="assignment-status">
                                    <span class="status-badge <?php echo $statusClass; ?>">
                                        <i class="<?php echo $statusIcon; ?>"></i>
                                        <?php 
                                        if ($status === 'graded' && !empty($submission['grade'])) {
                                            echo $statusText . ': ' . htmlspecialchars($submission['grade']);
                                        } else {
                                            echo $statusText;
                                        }
                                        ?>
                                    </span>
                                </div>
                                <div class="assignment-actions">
                                    <a href="view_assignment.php?id=<?php echo $assignment['id']; ?>" class="action-btn btn-view">
                                        <i class="fas fa-eye"></i> View Details
                                    </a>
                                    <?php if (!$submission): ?>
                                        <a href="submit_assignment.php?id=<?php echo $assignment['id']; ?>" class="action-btn btn-submit">
                                            <i class="fas fa-upload"></i> Submit
                                        </a>
                                    <?php else: ?>
                                        <a href="submit_assignment.php?id=<?php echo $assignment['id']; ?>" class="action-btn btn-resubmit">
                                            <i class="fas fa-redo"></i> Resubmit
                                        </a>
                                    <?php endif; ?>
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
            
            // Filter functionality
            const filterButtons = document.querySelectorAll('.filter-btn');
            const assignmentCards = document.querySelectorAll('.assignment-card');
            
            filterButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Update active button
                    filterButtons.forEach(btn => btn.classList.remove('active'));
                    this.classList.add('active');
                    
                    const filter = this.getAttribute('data-filter');
                    
                    // Show/hide assignments based on filter
                    assignmentCards.forEach(card => {
                        if (filter === 'all' || card.getAttribute('data-status') === filter) {
                            card.style.display = 'block';
                        } else {
                            card.style.display = 'none';
                        }
                    });
                });
            });
        });
    </script>
</body>
</html>