<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$validTabs = ['tasks', 'completed', 'pending', 'attendance'];
$tab = (string) ($_GET['tab'] ?? 'tasks');
if (!in_array($tab, $validTabs, true)) {
    $tab = 'tasks';
}

$month = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}

$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$isValidDate = static function (string $value): bool {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $err = DateTimeImmutable::getLastErrors();
    return $dt !== false && ($err === false || ($err['warning_count'] === 0 && $err['error_count'] === 0));
};

if ($from !== '' && $isValidDate($from) && $to !== '' && $isValidDate($to)) {
    if ($to < $from) {
        [$from, $to] = [$to, $from];
    }
    $rangeStart = $from;
    $rangeEndExclusive = date('Y-m-d', strtotime($to . ' +1 day'));
    $rangeLabel = date('M j, Y', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to));
    $usingCustomRange = true;
} else {
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $rangeStart = $from;
    $rangeEndExclusive = date('Y-m-d', strtotime($from . ' +1 month'));
    $rangeLabel = date('F Y', strtotime($from));
    $usingCustomRange = false;
}

$rangeStartDt = $rangeStart . ' 00:00:00';
$rangeEndDt = $rangeEndExclusive . ' 00:00:00';

$summaryStmt = db()->prepare(
    "SELECT COUNT(*) AS total,
        COALESCE(SUM(status = 'Pending'), 0) AS pending,
        COALESCE(SUM(status = 'In Progress'), 0) AS in_progress,
        COALESCE(SUM(status = 'Completed'), 0) AS completed,
        COALESCE(ROUND(AVG(progress)), 0) AS avg_progress
     FROM tasks
     WHERE created_at >= :start AND created_at < :end"
);
$summaryStmt->execute([':start' => $rangeStartDt, ':end' => $rangeEndDt]);
$summary = $summaryStmt->fetch() ?: ['total' => 0, 'pending' => 0, 'in_progress' => 0, 'completed' => 0, 'avg_progress' => 0];

$taskRows = [];
$completedRows = [];
$pendingRows = [];
$attendanceRows = [];

if ($tab === 'tasks') {
    $tasks = db()->prepare(
        "SELECT u.id, u.full_name, e.department,
            COUNT(t.id) AS total_tasks,
            COALESCE(SUM(t.status = 'Pending'), 0) AS pending,
            COALESCE(SUM(t.status = 'In Progress'), 0) AS in_progress,
            COALESCE(SUM(t.status = 'Completed'), 0) AS completed,
            COALESCE(ROUND(AVG(t.progress)), 0) AS average_progress
         FROM users u JOIN employees e ON e.user_id = u.id
         LEFT JOIN tasks t ON t.assigned_employee_id = u.id
            AND t.created_at >= :task_start AND t.created_at < :task_end
         GROUP BY u.id, u.full_name, e.department ORDER BY u.full_name"
    );
    $tasks->execute([':task_start' => $rangeStartDt, ':task_end' => $rangeEndDt]);
    $taskRows = $tasks->fetchAll();
} elseif ($tab === 'completed') {
    $stmt = db()->prepare(
        "SELECT t.id, t.title, t.priority, t.progress, t.start_date, t.due_date, t.completed_at, t.remarks,
            u.full_name AS employee_name, e.department
         FROM tasks t
         JOIN users u ON u.id = t.assigned_employee_id
         JOIN employees e ON e.user_id = u.id
         WHERE t.status = 'Completed'
            AND COALESCE(t.completed_at, t.updated_at) >= :start
            AND COALESCE(t.completed_at, t.updated_at) < :end
         ORDER BY COALESCE(t.completed_at, t.updated_at) DESC"
    );
    $stmt->execute([':start' => $rangeStartDt, ':end' => $rangeEndDt]);
    $completedRows = $stmt->fetchAll();
} elseif ($tab === 'pending') {
    $stmt = db()->prepare(
        "SELECT t.id, t.title, t.priority, t.status, t.progress, t.start_date, t.due_date, t.created_at, t.remarks,
            u.full_name AS employee_name, e.department
         FROM tasks t
         JOIN users u ON u.id = t.assigned_employee_id
         JOIN employees e ON e.user_id = u.id
         WHERE t.status IN ('Pending', 'In Progress')
            AND t.created_at >= :start
            AND t.created_at < :end
         ORDER BY (t.status = 'Pending') DESC, t.due_date IS NULL, t.due_date ASC"
    );
    $stmt->execute([':start' => $rangeStartDt, ':end' => $rangeEndDt]);
    $pendingRows = $stmt->fetchAll();
} else {
    $attendance = db()->prepare(
        "SELECT u.id, u.full_name, e.department, COUNT(a.id) AS shifts,
            COALESCE(SUM(a.check_out_at IS NOT NULL), 0) AS completed_shifts,
            COALESCE(SUM(a.working_seconds), 0) AS working_seconds,
            COALESCE(SUM(a.status = 'Present'), 0) AS present_shifts,
            COALESCE(SUM(a.status = 'Late'), 0) AS late_shifts,
            COALESCE(SUM(a.status = 'Half Day'), 0) AS half_days
         FROM users u JOIN employees e ON e.user_id = u.id
         LEFT JOIN attendance a ON a.employee_id = u.id
            AND a.attendance_date >= :attendance_start AND a.attendance_date < :attendance_end
         GROUP BY u.id, u.full_name, e.department ORDER BY u.full_name"
    );
    $attendance->execute([':attendance_start' => $rangeStart, ':attendance_end' => $rangeEndExclusive]);
    $attendanceRows = $attendance->fetchAll();
}

$tabQueryBase = $usingCustomRange
    ? '&from=' . rawurlencode($from) . '&to=' . rawurlencode($to)
    : '&month=' . rawurlencode($month);

$titles = [
    'tasks' => 'Employee-wise task summary',
    'completed' => 'Completed tasks report',
    'pending' => 'Pending & open tasks report',
    'attendance' => 'Attendance report',
];

render_header('Reports');
render_page_title('Reports', 'Task performance, completed/pending task logs, and date-wise attendance reports.');
?>
<button class="btn btn-outline-secondary no-print" type="button" data-print><i class="bi bi-printer"></i> Print report</button>
<?php render_page_title_end(); ?>

<section class="panel-card no-print">
  <form class="filter-form row g-2 align-items-end" method="get" action="">
    <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
    <div class="col-sm-6 col-lg-3"><label class="form-label" for="from">From date (optional)</label><input class="form-control" id="from" name="from" type="date" value="<?php echo $usingCustomRange ? e($from) : ''; ?>"></div>
    <div class="col-sm-6 col-lg-3"><label class="form-label" for="to">To date (optional)</label><input class="form-control" id="to" name="to" type="date" value="<?php echo $usingCustomRange ? e($to) : ''; ?>"></div>
    <div class="col-sm-6 col-lg-3"><label class="form-label" for="month">Or month</label><input class="form-control" id="month" name="month" type="month" value="<?php echo e($month); ?>"></div>
    <div class="col-sm-6 col-lg-3 d-flex gap-2"><button class="btn btn-primary" type="submit">Run report</button><a class="btn btn-outline-secondary" href="<?php echo e(url('admin/reports.php?tab=' . rawurlencode($tab))); ?>">Reset</a></div>
  </form>
</section>

<section class="stat-grid">
  <div class="stat-card"><span class="stat-icon stat-blue"><i class="bi bi-check2-square"></i></span><span class="stat-label">Tasks in range</span><strong><?php echo (int) $summary['total']; ?></strong><small><?php echo e($rangeLabel); ?></small></div>
  <div class="stat-card"><span class="stat-icon stat-slate"><i class="bi bi-hourglass-split"></i></span><span class="stat-label">Pending</span><strong><?php echo (int) $summary['pending']; ?></strong><small>Not started yet</small></div>
  <div class="stat-card"><span class="stat-icon stat-amber"><i class="bi bi-arrow-repeat"></i></span><span class="stat-label">In progress</span><strong><?php echo (int) $summary['in_progress']; ?></strong><small>Actively worked on</small></div>
  <div class="stat-card"><span class="stat-icon stat-green"><i class="bi bi-check2-circle"></i></span><span class="stat-label">Completed</span><strong><?php echo (int) $summary['completed']; ?></strong><small><?php echo (int) $summary['avg_progress']; ?>% avg progress</small></div>
</section>

<section class="panel-card">
  <div class="filter-tabs">
    <a class="<?php echo $tab === 'tasks' ? 'selected' : ''; ?>" href="?tab=tasks<?php echo $tabQueryBase; ?>">Employee-wise tasks</a>
    <a class="<?php echo $tab === 'completed' ? 'selected' : ''; ?>" href="?tab=completed<?php echo $tabQueryBase; ?>">Completed tasks</a>
    <a class="<?php echo $tab === 'pending' ? 'selected' : ''; ?>" href="?tab=pending<?php echo $tabQueryBase; ?>">Pending tasks</a>
    <a class="<?php echo $tab === 'attendance' ? 'selected' : ''; ?>" href="?tab=attendance<?php echo $tabQueryBase; ?>">Attendance</a>
  </div>
  <div class="card-heading">
    <div><h2><?php echo e($titles[$tab]); ?></h2><p><?php echo e($rangeLabel); ?></p></div>
  </div>
  <div class="table-responsive">
  <?php if ($tab === 'tasks'): ?>
    <table class="table align-middle task-table"><thead><tr><th>Employee</th><th>Department</th><th>Total</th><th>Pending</th><th>In progress</th><th>Completed</th><th>Average progress</th></tr></thead><tbody>
    <?php foreach ($taskRows as $row): ?><tr><td><strong><?php echo e($row['full_name']); ?></strong></td><td><?php echo e($row['department'] ?: '—'); ?></td><td><?php echo (int) $row['total_tasks']; ?></td><td><?php echo (int) $row['pending']; ?></td><td><?php echo (int) $row['in_progress']; ?></td><td><?php echo (int) $row['completed']; ?></td><td><?php echo (int) $row['average_progress']; ?>%</td></tr><?php endforeach; ?>
    <?php if (!$taskRows): ?><tr><td class="empty-state" colspan="7">No employee task data for this date range.</td></tr><?php endif; ?>
    </tbody></table>
  <?php elseif ($tab === 'completed'): ?>
    <table class="table align-middle task-table"><thead><tr><th>Task</th><th>Employee</th><th>Department</th><th>Priority</th><th>Due date</th><th>Completed</th><th>Remarks</th></tr></thead><tbody>
    <?php foreach ($completedRows as $row): ?>
      <tr>
        <td><a class="table-primary-link" href="<?php echo e(url('admin/task.php?id=' . (int) $row['id'])); ?>"><?php echo e($row['title']); ?></a></td>
        <td><?php echo e($row['employee_name']); ?></td>
        <td><?php echo e($row['department'] ?: '—'); ?></td>
        <td><?php echo priority_badge($row['priority']); ?></td>
        <td><?php echo $row['due_date'] ? e(date('M j, Y', strtotime($row['due_date']))) : '—'; ?></td>
        <td><?php echo $row['completed_at'] ? e(date('M j, Y g:i a', strtotime($row['completed_at']))) : '—'; ?></td>
        <td><?php echo e($row['remarks'] ?: '—'); ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$completedRows): ?><tr><td class="empty-state" colspan="7">No completed tasks found for this date range.</td></tr><?php endif; ?>
    </tbody></table>
  <?php elseif ($tab === 'pending'): ?>
    <table class="table align-middle task-table"><thead><tr><th>Task</th><th>Employee</th><th>Department</th><th>Priority</th><th>Status</th><th>Progress</th><th>Due date</th></tr></thead><tbody>
    <?php foreach ($pendingRows as $row): ?>
      <tr>
        <td><a class="table-primary-link" href="<?php echo e(url('admin/task.php?id=' . (int) $row['id'])); ?>"><?php echo e($row['title']); ?></a></td>
        <td><?php echo e($row['employee_name']); ?></td>
        <td><?php echo e($row['department'] ?: '—'); ?></td>
        <td><?php echo priority_badge($row['priority']); ?></td>
        <td><?php echo status_badge($row['status']); ?></td>
        <td><div class="progress-track"><span style="width:<?php echo (int) $row['progress']; ?>%"></span></div><small><?php echo (int) $row['progress']; ?>%</small></td>
        <td><?php echo $row['due_date'] ? e(date('M j, Y', strtotime($row['due_date']))) : '—'; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$pendingRows): ?><tr><td class="empty-state" colspan="7">No pending or in-progress tasks found for this date range.</td></tr><?php endif; ?>
    </tbody></table>
  <?php else: ?>
    <table class="table align-middle task-table"><thead><tr><th>Employee</th><th>Department</th><th>Shifts</th><th>Completed</th><th>Present</th><th>Late</th><th>Half day</th><th>Working hours</th></tr></thead><tbody>
    <?php foreach ($attendanceRows as $row): $seconds = (int) $row['working_seconds']; ?><tr><td><strong><?php echo e($row['full_name']); ?></strong></td><td><?php echo e($row['department'] ?: '—'); ?></td><td><?php echo (int) $row['shifts']; ?></td><td><?php echo (int) $row['completed_shifts']; ?></td><td><?php echo (int) $row['present_shifts']; ?></td><td><?php echo (int) $row['late_shifts']; ?></td><td><?php echo (int) $row['half_days']; ?></td><td><?php echo sprintf('%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60)); ?></td></tr><?php endforeach; ?>
    <?php if (!$attendanceRows): ?><tr><td class="empty-state" colspan="8">No employee attendance data for this date range.</td></tr><?php endif; ?>
    </tbody></table>
  <?php endif; ?>
  </div>
</section>
<?php render_footer(); ?>
