<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('admin');

$stats = db()->query(
    "SELECT COUNT(*) AS total,
        SUM(status = 'Pending') AS pending,
        SUM(status = 'In Progress') AS in_progress,
        SUM(status = 'Completed') AS completed,
        COALESCE(ROUND(AVG(progress)), 0) AS average_progress
     FROM tasks"
)->fetch();
$employeeCount = (int) db()->query("SELECT COUNT(*) FROM employees")->fetchColumn();
$recent = db()->query(
    "SELECT t.id, t.title, t.status, t.priority, t.progress, t.due_date, u.full_name AS employee
     FROM tasks t JOIN users u ON u.id = t.assigned_employee_id
     ORDER BY t.updated_at DESC LIMIT 8"
)->fetchAll();
$activity = db()->query(
    'SELECT l.action, l.remarks, l.created_at, u.full_name, t.id AS task_id, t.title
     FROM task_activity_logs l JOIN users u ON u.id = l.actor_user_id
     JOIN tasks t ON t.id = l.task_id ORDER BY l.created_at DESC LIMIT 6'
)->fetchAll();
$completion = (int) $stats['total'] > 0 ? (int) round(((int) $stats['completed'] / (int) $stats['total']) * 100) : 0;

render_header('Overview');
render_page_title('Good ' . ((int) date('G') < 12 ? 'morning' : 'day') . ', ' . $user['name'], 'Here is what is happening across your team today.');
?>
<a class="btn btn-primary" href="<?php echo e(url('admin/tasks.php')); ?>"><i class="bi bi-plus-lg"></i> Create task</a>
<?php render_page_title_end(); ?>
<section class="stat-grid stat-grid-5">
  <a class="stat-card" href="<?php echo e(url('admin/employees.php')); ?>"><span class="stat-icon stat-violet"><i class="bi bi-people"></i></span><span class="stat-label">Employees</span><strong><?php echo $employeeCount; ?></strong><small>Team members</small></a>
  <a class="stat-card" href="<?php echo e(url('admin/tasks.php')); ?>"><span class="stat-icon stat-blue"><i class="bi bi-check2-square"></i></span><span class="stat-label">All tasks</span><strong><?php echo (int) $stats['total']; ?></strong><small><?php echo $completion; ?>% complete</small></a>
  <a class="stat-card" href="<?php echo e(url('admin/tasks.php?status=Pending')); ?>"><span class="stat-icon stat-slate"><i class="bi bi-hourglass-split"></i></span><span class="stat-label">Pending</span><strong><?php echo (int) $stats['pending']; ?></strong><small>Awaiting start</small></a>
  <a class="stat-card" href="<?php echo e(url('admin/tasks.php?status=In%20Progress')); ?>"><span class="stat-icon stat-amber"><i class="bi bi-arrow-repeat"></i></span><span class="stat-label">In progress</span><strong><?php echo (int) $stats['in_progress']; ?></strong><small>Actively moving</small></a>
  <a class="stat-card" href="<?php echo e(url('admin/tasks.php?status=Completed')); ?>"><span class="stat-icon stat-green"><i class="bi bi-check2-circle"></i></span><span class="stat-label">Completed</span><strong><?php echo (int) $stats['completed']; ?></strong><small><?php echo (int) $stats['average_progress']; ?>% avg progress</small></a>
</section>
<section class="panel-card completion-strip">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div><strong>Overall Task Completion</strong><span class="muted-note ms-2"><?php echo (int) $stats['completed']; ?> of <?php echo (int) $stats['total']; ?> tasks completed</span></div>
    <strong class="completion-percent"><?php echo $completion; ?>%</strong>
  </div>
  <div class="progress-track progress-track-lg"><span style="width:<?php echo $completion; ?>%"></span></div>
</section>
<section class="content-grid">
  <div class="panel-card">
    <div class="card-heading"><div><h2>Recent tasks</h2><p>Latest updates from across the team</p></div><a class="text-link" href="<?php echo e(url('admin/tasks.php')); ?>">View all <i class="bi bi-arrow-up-right"></i></a></div>
    <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Task</th><th>Assignee</th><th>Priority</th><th>Progress</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($recent as $task): ?>
      <tr><td><a class="table-primary-link" href="<?php echo e(url('admin/task.php?id=' . (int) $task['id'])); ?>"><?php echo e($task['title']); ?></a><small class="table-subtext"><?php echo $task['due_date'] ? 'Due ' . e(date('M j', strtotime($task['due_date']))) : 'No due date'; ?></small></td>
      <td><?php echo e($task['employee']); ?></td><td><?php echo priority_badge($task['priority']); ?></td>
      <td><div class="progress-track"><span style="width:<?php echo (int) $task['progress']; ?>%"></span></div><small><?php echo (int) $task['progress']; ?>%</small></td>
      <td><?php echo status_badge($task['status']); ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td class="empty-state" colspan="5">No tasks yet. Create a task to get started.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
  <div class="panel-card activity-card">
    <div class="card-heading"><div><h2>Activity</h2><p>Recent changes and updates</p></div></div>
    <ul class="activity-list">
    <?php foreach ($activity as $item): ?>
      <li><span class="activity-dot"></span><div><strong><?php echo e($item['action']); ?></strong><p><?php echo e($item['full_name']); ?> · <a href="<?php echo e(url('admin/task.php?id=' . (int) $item['task_id'])); ?>"><?php echo e($item['title']); ?></a></p><?php if ($item['remarks']): ?><small><?php echo e($item['remarks']); ?></small><?php endif; ?><time><?php echo e(date('M j, g:i a', strtotime($item['created_at']))); ?></time></div></li>
    <?php endforeach; ?>
    <?php if (!$activity): ?><li class="empty-state">Updates will appear here as tasks change.</li><?php endif; ?>
    </ul>
  </div>
</section>
<?php render_footer(); ?>
