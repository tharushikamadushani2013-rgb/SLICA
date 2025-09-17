<style>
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
            font-size: 14px;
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
</style>
<!-- Sidebar -->
<aside class="sidebar">
    <div class="sidebar-header">
        <i class="fas fa-graduation-cap"></i>
        <h2>Admin Panel</h2>
    </div>
    <ul class="nav-menu">
        <?php
        // Get the current page filename
        $current_page = basename($_SERVER['PHP_SELF']);
        
        // Define navigation items
        $nav_items = [
            ['href' => 'dashboard.php', 'icon' => 'fas fa-tachometer-alt', 'text' => 'Dashboard'],
            ['href' => 'add_student.php', 'icon' => 'fas fa-user-plus', 'text' => 'Add Student'],
            ['href' => 'view_students.php', 'icon' => 'fas fa-users', 'text' => 'Manage Students'],
            ['href' => 'approve_students.php', 'icon' => 'fas fa-user-check', 'text' => 'Approve Students'],
            ['href' => 'allocate_class.php', 'icon' => 'fas fa-users', 'text' => 'Allocate Class'],
            ['href' => 'manage_fees.php', 'icon' => 'fas fa-money-bill-wave', 'text' => 'Manage Fees'],
            ['href' => 'attendance.php', 'icon' => 'fas fa-clock', 'text' => 'Student Attendance'],
            ['href' => 'create_class.php', 'icon' => 'fas fa-chalkboard', 'text' => 'Manage Classes'],
            ['href' => 'schedule_class.php', 'icon' => 'fas fa-calendar-alt', 'text' => 'Schedule Class'],
            ['href' => 'schedule_assignments.php', 'icon' => 'fas fa-tasks', 'text' => 'Assignments'],
            ['href' => 'review_submissions.php', 'icon' => 'fas fa-clipboard-check', 'text' => 'Review Submissions'],
            ['href' => 'create_quiz.php', 'icon' => 'fas fa-question-circle', 'text' => 'Create Quiz'],
            ['href' => 'manage_quizzes.php', 'icon' => 'fas fa-question', 'text' => 'Manage Quizzes'],
            ['href' => 'view_quiz_results.php', 'icon' => 'far fa-question-circle', 'text' => 'View Quiz Results'],
            ['href' => 'manage_class_materials.php', 'icon' => 'fas fa-file-alt', 'text' => 'Class Materials'],
            ['href' => 'manage_class_recordings.php', 'icon' => 'fas fa-video', 'text' => 'Class Recordings'],
            ['href' => 'users.php', 'icon' => 'fas fa-user', 'text' => 'Create Users'],
            ['href' => '../auth/logout.php', 'icon' => 'fas fa-sign-out-alt', 'text' => 'Logout']
        ];
        
        // Generate navigation items
        foreach ($nav_items as $item):
            $active_class = ($current_page == $item['href']) ? 'active' : '';
        ?>
            <li class="nav-item">
                <a href="<?= $item['href'] ?>" class="nav-link <?= $active_class ?>">
                    <i class="<?= $item['icon'] ?>"></i>
                    <?= $item['text'] ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</aside>