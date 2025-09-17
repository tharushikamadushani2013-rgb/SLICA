<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
if ($student_id <= 0 || $class_id <= 0) {
    echo '<div class="error-message">Invalid request</div>';
    exit();
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch();
if (!$student) {
    echo '<div class="error-message">Student not found</div>';
    exit();
}
// Get class info
$stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();
if (!$class) {
    echo '<div class="error-message">Class not found</div>';
    exit();
}
// Get attendance records for this class and student
$stmt = $pdo->prepare("
    SELECT * FROM attendance 
    WHERE student_id = ? AND class_id = ?
    ORDER BY date DESC
");
$stmt->execute([$student_id, $class_id]);
$attendance_records = $stmt->fetchAll();
// Calculate attendance statistics
$total_classes = count($attendance_records);
$present_count = 0;
$absent_count = 0;
$late_count = 0;
$excused_count = 0;
foreach ($attendance_records as $record) {
    switch ($record['status']) {
        case 'present':
            $present_count++;
            break;
        case 'absent':
            $absent_count++;
            break;
        case 'late':
            $late_count++;
            break;
        case 'excused':
            $excused_count++;
            break;
    }
}
$attendance_percentage = $total_classes > 0 ? round(($present_count / $total_classes) * 100) : 0;
?>
<div class="modal-header">
    <h2>Attendance Details</h2>
    <h3><?= htmlspecialchars($class['name']) ?> - <?= htmlspecialchars($class['subject']) ?></h3>
    <p>Student: <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></p>
</div>
<div class="attendance-summary">
    <div class="summary-stats">
        <div class="stat-item">
            <div class="stat-value"><?= $total_classes ?></div>
            <div class="stat-label">Total Classes</div>
        </div>
        <div class="stat-item">
            <div class="stat-value"><?= $present_count ?></div>
            <div class="stat-label">Present</div>
        </div>
        <div class="stat-item">
            <div class="stat-value"><?= $absent_count ?></div>
            <div class="stat-label">Absent</div>
        </div>
        <div class="stat-item">
            <div class="stat-value"><?= $late_count ?></div>
            <div class="stat-label">Late</div>
        </div>
        <div class="stat-item">
            <div class="stat-value"><?= $excused_count ?></div>
            <div class="stat-label">Excused</div>
        </div>
    </div>
    
    <div class="attendance-percentage">
        <div class="attendance-percentage-fill" style="width: <?= $attendance_percentage ?>%"></div>
    </div>
    <div style="text-align: center; margin-top: 5px; font-size: 14px; color: #666;">
        Attendance: <?= $attendance_percentage ?>%
    </div>
</div>
<div class="attendance-records">
    <h3>Attendance Records</h3>
    <?php if (empty($attendance_records)): ?>
        <div class="empty-state">
            <i class="fas fa-calendar-times"></i>
            <p>No attendance records found for this class</p>
        </div>
    <?php else: ?>
        <div class="table-container">
            <table class="attendance-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Reason</th>
                        <th>Marked At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendance_records as $record): ?>
                        <tr>
                            <td data-label="Date"><?= date('M d, Y', strtotime($record['date'])) ?></td>
                            <td data-label="Status">
                                <span class="status-badge status-<?= $record['status'] ?>">
                                    <?= ucfirst($record['status']) ?>
                                </span>
                            </td>
                            <td data-label="Reason"><?= htmlspecialchars($record['reason'] ?: '-') ?></td>
                            <td data-label="Marked At"><?= date('M d, Y H:i', strtotime($record['marked_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<style>
    .modal-header {
        margin-bottom: 20px;
        border-bottom: 1px solid #eee;
        padding-bottom: 15px;
        text-align: center;
    }
    .modal-header h2 {
        font-size: 24px;
        color: #333;
        margin-bottom: 5px;
    }
    .modal-header h3 {
        font-size: 18px;
        color: #4facfe;
        margin-bottom: 5px;
    }
    .modal-header p {
        color: #666;
        font-size: 16px;
    }
    .attendance-summary {
        margin-bottom: 25px;
    }
    .summary-stats {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        margin-bottom: 15px;
        gap: 10px;
    }
    .stat-item {
        flex: 1;
        min-width: 100px;
        text-align: center;
        padding: 10px;
        background: #f8f9fa;
        border-radius: 8px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }
    .stat-value {
        font-size: 24px;
        font-weight: bold;
        color: #4facfe;
    }
    .stat-label {
        font-size: 14px;
        color: #666;
        margin-top: 5px;
    }
    .attendance-records h3 {
        font-size: 18px;
        margin-bottom: 15px;
        color: #333;
        text-align: center;
    }
    .attendance-percentage {
        background: #e9ecef;
        height: 8px;
        border-radius: 4px;
        margin: 15px 0;
        overflow: hidden;
    }
    .attendance-percentage-fill {
        height: 100%;
        background: linear-gradient(90deg, #4facfe 0%, #00f2fe 100%);
        border-radius: 4px;
    }
    .empty-state {
        text-align: center;
        padding: 30px;
        color: #666;
    }
    .empty-state i {
        font-size: 48px;
        margin-bottom: 15px;
        color: #ccc;
    }
    .table-container {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        margin-bottom: 20px;
    }
    .attendance-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 14px;
    }
    .attendance-table th,
    .attendance-table td {
        padding: 12px 15px;
        text-align: left;
        border-bottom: 1px solid #eee;
    }
    .attendance-table th {
        background-color: #f8f9fa;
        font-weight: 600;
        color: #333;
    }
    .attendance-table tr:last-child td {
        border-bottom: none;
    }
    .status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 500;
    }
    .status-present {
        background-color: #d4edda;
        color: #155724;
    }
    .status-absent {
        background-color: #f8d7da;
        color: #721c24;
    }
    .status-late {
        background-color: #fff3cd;
        color: #856404;
    }
    .status-excused {
        background-color: #d1ecf1;
        color: #0c5460;
    }
    
    /* Media Queries for Mobile Responsiveness */
    @media (max-width: 768px) {
        .modal-header {
            text-align: left;
        }
        .modal-header h2 {
            font-size: 20px;
        }
        .modal-header h3 {
            font-size: 16px;
        }
        .modal-header p {
            font-size: 14px;
        }
        .summary-stats {
            justify-content: center;
        }
        .stat-item {
            min-width: 80px;
            padding: 8px;
        }
        .stat-value {
            font-size: 20px;
        }
        .stat-label {
            font-size: 12px;
        }
        .attendance-records h3 {
            font-size: 16px;
        }
        .table-container {
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .attendance-table {
            font-size: 13px;
        }
        .attendance-table th,
        .attendance-table td {
            padding: 10px;
        }
    }
    
    @media (max-width: 480px) {
        .modal-header h2 {
            font-size: 18px;
        }
        .modal-header h3 {
            font-size: 15px;
        }
        .modal-header p {
            font-size: 13px;
        }
        .stat-item {
            min-width: 70px;
            padding: 6px;
        }
        .stat-value {
            font-size: 18px;
        }
        .attendance-table {
            font-size: 12px;
        }
        .attendance-table th,
        .attendance-table td {
            padding: 8px 5px;
        }
        
        /* Make table more mobile-friendly */
        .attendance-table {
            border: 0;
        }
        .attendance-table thead {
            display: none;
        }
        .attendance-table tr {
            display: block;
            margin-bottom: 15px;
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 10px;
            background: #fff;
        }
        .attendance-table td {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border: none;
            border-bottom: 1px solid #eee;
        }
        .attendance-table td:last-child {
            border-bottom: none;
        }
        .attendance-table td:before {
            content: attr(data-label);
            font-weight: bold;
            color: #4facfe;
            margin-right: 10px;
        }
        .status-badge {
            padding: 3px 6px;
            font-size: 11px;
        }
    }
</style>