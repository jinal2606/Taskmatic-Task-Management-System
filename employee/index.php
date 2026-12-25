<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('employee');
$stats = db()->prepare(
    "SELECT COUNT(*) AS total, SUM(status = 'Pending') AS pending,
        SUM(status = 'In Progress') AS in_progress, SUM(status = 'Completed') AS completed,
        COALESCE(ROUND(AVG(progress)), 0) AS average_progress
     FROM tasks WHERE assigned_employee_id = :id"
);
$stats->execute([':id' => $user['id']]);
$stats = $stats->fetch();
$tasks = db()->prepare(
    "SELECT id, title, status, priority, progress, due_date FROM tasks
     WHERE assigned_employee_id = :id ORDER BY (status = 'Completed'), due_date IS NULL, due_date LIMIT 6"
);
$tasks->execute([':id' => $user['id']]);
$active = db()->prepare('SELECT id, check_in_at FROM attendance WHERE employee_id = :id AND attendance_date = :today AND check_out_at IS NULL LIMIT 1');
$active->execute([':id' => $user['id'], ':today' => date('Y-m-d')]);
$shift = $active->fetch();
$taskRows = $tasks->fetchAll();

render_header('Overview');
render_page_title('Welcome back, ' . $user['name'], 'Here is your personal work overview.');
?>
<a class="btn btn-primary" href="<?php echo e(url('employee/tasks.php')); ?>"><i class="bi bi-list-check"></i> View my tasks</a>
<?php render_page_title_end(); ?>
<section class="stat-grid">
  <div class="stat-card"><span class="stat-icon stat-blue"><i class="bi bi-check2-square"></i></span><span class="stat-label">Assigned tasks</span><strong><?php echo (int) $stats['total']; ?></strong><small>Across all priorities</small></div>
  <div class="stat-card"><span class="stat-icon stat-violet"><i class="bi bi-hourglass-split"></i></span><span class="stat-label">Pending</span><strong><?php echo (int) $stats['pending']; ?></strong><small>Ready to begin</small></div>
  <div class="stat-card"><span class="stat-icon stat-amber"><i class="bi bi-arrow-repeat"></i></span><span class="stat-label">In progress</span><strong><?php echo (int) $stats['in_progress']; ?></strong><small>Currently active</small></div>
  <div class="stat-card"><span class="stat-icon stat-green"><i class="bi bi-check2-circle"></i></span><span class="stat-label">Completed</span><strong><?php echo (int) $stats['completed']; ?></strong><small><?php echo (int) $stats['average_progress']; ?>% average progress</small></div>
</section>
<section class="panel-card">
  <div class="card-heading"><div><h2>My tasks</h2><p>Tasks that need your attention</p></div><a class="text-link" href="<?php echo e(url('employee/tasks.php')); ?>">See all <i class="bi bi-arrow-up-right"></i></a></div>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Task</th><th>Priority</th><th>Due date</th><th>Progress</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($taskRows as $task): ?>
    <tr><td><a class="table-primary-link" href="<?php echo e(url('employee/task.php?id=' . (int) $task['id'])); ?>"><?php echo e($task['title']); ?></a></td><td><?php echo priority_badge($task['priority']); ?></td><td><?php echo $task['due_date'] ? e(date('M j, Y', strtotime($task['due_date']))) : '—'; ?></td><td><div class="progress-track"><span style="width:<?php echo (int) $task['progress']; ?>%"></span></div><small><?php echo (int) $task['progress']; ?>%</small></td><td><?php echo status_badge($task['status']); ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$taskRows): ?><tr><td class="empty-state" colspan="5">No tasks have been assigned to you yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="panel-card attendance-quick">
  <span class="stat-icon <?php echo $shift ? 'stat-amber' : 'stat-green'; ?>"><i class="bi bi-clock-history"></i></span>
  <div><h2>Today’s attendance</h2><p><?php echo $shift ? 'Checked in at ' . e(date('g:i a', strtotime($shift['check_in_at']))) . '. Remember to check out when you finish.' : 'You have not checked in today.'; ?></p></div>
  <a class="btn btn-outline-primary" href="<?php echo e(url('employee/attendance.php')); ?>"><?php echo $shift ? 'View attendance' : 'Check in'; ?></a>
</section>
<?php render_footer(); ?>
