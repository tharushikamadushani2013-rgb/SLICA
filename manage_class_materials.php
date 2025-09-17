<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get all classes
$classes = $pdo->query("SELECT * FROM classes ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Class Materials - Admin Panel</title>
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
            margin-bottom: 15px;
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
        .content-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            width: 100%;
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
        .classes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        .class-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e9ecef;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .class-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .class-name {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        .class-meta {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 15px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            font-size: 14px;
            color: #666;
        }
        .meta-item i {
            margin-right: 8px;
            color: #667eea;
            width: 16px;
            text-align: center;
        }
        .btn {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn i {
            margin-right: 8px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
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
        
        /* Media Queries */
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
                align-items: flex-start;
                gap: 15px;
            }
            
            .content-section {
                padding: 20px;
            }
            
            .section-header {
                margin-bottom: 15px;
            }
            
            .section-title {
                font-size: 20px;
            }
            
            .classes-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .class-card {
                padding: 15px;
            }
            
            .class-name {
                font-size: 16px;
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
            
            .content-section {
                padding: 15px;
            }
            
            .section-header {
                margin-bottom: 12px;
                padding-bottom: 10px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .section-icon {
                width: 36px;
                height: 36px;
                font-size: 16px;
            }
            
            .class-card {
                padding: 12px;
            }
            
            .class-name {
                font-size: 15px;
            }
            
            .meta-item {
                font-size: 13px;
            }
            
            .btn {
                padding: 8px;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Mobile Menu Toggle Button -->
        <button class="mobile-menu-toggle" id="mobileMenuToggle">
            <i class="fas fa-bars"></i>
        </button>
        
        <!-- Sidebar -->
        <?PHP require_once '../admin/admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>Manage Class Materials</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Manage Class Materials</h1>
                    <p>Select a class to manage its materials</p>
                </div>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-chalkboard"></i>
                    </div>
                    <h2 class="section-title">All Classes</h2>
                </div>
                
                <?php if (empty($classes)): ?>
                    <div class="empty-state">
                        <i class="fas fa-chalkboard"></i>
                        <p>No classes found. Please create a class first.</p>
                    </div>
                <?php else: ?>
                    <div class="classes-grid">
                        <?php foreach ($classes as $class): ?>
                            <div class="class-card">
                                <div class="class-name"><?= htmlspecialchars($class['name']) ?></div>
                                <div class="class-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-user-tie"></i>
                                        <span><?= htmlspecialchars($class['teacher']) ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-flask"></i>
                                        <span><?= htmlspecialchars($class['subject']) ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-info-circle"></i>
                                        <span><?= ucfirst($class['status']) ?></span>
                                    </div>
                                </div>
                                <a href="class_materials.php?class_id=<?= $class['id'] ?>" class="btn btn-primary">
                                    <i class="fas fa-file-alt"></i> Manage Materials
                                </a>
                            </div>
                        <?php endforeach; ?>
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