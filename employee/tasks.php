<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('employee');
$search = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 10;
$conditions = ['assigned_employee_id = :employee_id'];
$params = [':employee_id' => $user['id']];
if ($search !== '') {
    $conditions[] = '(title LIKE :title OR description LIKE :description)';
    $params[':title'] = '%' . $search . '%';
    $params[':description'] = '%' . $search . '%';
}
if (in_array($status, ['Pending', 'In Progress', 'Completed'], true)) {
    $conditions[] = 'status = :status';
    $params[':status'] = $status;
}
$where = implode(' AND ', $conditions);
$count = db()->prepare('SELECT COUNT(*) FROM tasks WHERE ' . $where);
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$stmt = db()->prepare(
    'SELECT id, title, priority, status, progress, due_date, updated_at FROM tasks WHERE ' . $where
    . ' ORDER BY (status = \'Completed\'), due_date IS NULL, due_date LIMIT ' . $pageSize . ' OFFSET ' . (($page - 1) * $pageSize)
);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

render_header('My tasks');
render_page_title('My tasks', 'Review your assignments and update your progress.');
render_page_title_end();
?>
<section class="panel-card">
  <form class="filter-form row g-2 mb-3" method="get" action="">
    <div class="col-md-6"><label class="visually-hidden" for="q">Search tasks</label><input class="form-control" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Search my tasks"></div>
    <div class="col-md-3"><select class="form-select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (['Pending', 'In Progress', 'Completed'] as $value): ?><option <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3 d-flex gap-2"><button class="btn btn-outline-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="<?php echo e(url('employee/tasks.php')); ?>">Reset</a></div>
  </form>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Task</th><th>Priority</th><th>Due date</th><th>Progress</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($tasks as $task): ?><tr><td><a class="table-primary-link" href="<?php echo e(url('employee/task.php?id=' . (int) $task['id'])); ?>"><?php echo e($task['title']); ?></a><small class="table-subtext">Updated <?php echo e(date('M j', strtotime($task['updated_at']))); ?></small></td><td><?php echo priority_badge($task['priority']); ?></td><td><?php echo $task['due_date'] ? e(date('M j, Y', strtotime($task['due_date']))) : '—'; ?></td><td><div class="progress-track"><span style="width:<?php echo (int) $task['progress']; ?>%"></span></div><small><?php echo (int) $task['progress']; ?>%</small></td><td><?php echo status_badge($task['status']); ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('employee/task.php?id=' . (int) $task['id'])); ?>">Details</a></td></tr><?php endforeach; ?>
  <?php if (!$tasks): ?><tr><td class="empty-state" colspan="6">No tasks match these filters.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav class="pagination-row"><span>Page <?php echo $page; ?> of <?php echo $pages; ?></span><div><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?q=<?php echo rawurlencode($search); ?>&status=<?php echo rawurlencode($status); ?>&page=<?php echo $page - 1; ?>">Previous</a><?php endif; ?> <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="?q=<?php echo rawurlencode($search); ?>&status=<?php echo rawurlencode($status); ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<?php render_footer(); ?>
