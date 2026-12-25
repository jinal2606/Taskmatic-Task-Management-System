<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('admin');
$service = new TaskmaticService(db());

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_task'])) {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Your session expired. Refresh the page and try again.');
    } else {
        $result = $service->createTask($_POST, $user['id']);
        if ($result['ok']) {
            $mail = $result['email'];
            flash($mail['sent'] ? 'success' : 'warning', $mail['sent']
                ? 'Task created, assigned, and email notification delivered.'
                : 'Task created and assigned. Email notification was not delivered: ' . $mail['message']);
        } else {
            flash('danger', $result['message']);
        }
    }
    redirect('admin/tasks.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_task'])) {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Your session expired. Refresh the page and try again.');
    } else {
        $result = $service->deleteTask((int) ($_POST['task_id'] ?? 0));
        flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Task deleted.' : $result['message']);
    }
    redirect('admin/tasks.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$priority = (string) ($_GET['priority'] ?? '');
$employeeId = (int) ($_GET['employee_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 10;
$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = '(t.title LIKE :title OR t.description LIKE :description OR u.full_name LIKE :employee)';
    $term = '%' . $search . '%';
    $params += [':title' => $term, ':description' => $term, ':employee' => $term];
}
if (in_array($status, ['Pending', 'In Progress', 'Completed'], true)) {
    $conditions[] = 't.status = :status';
    $params[':status'] = $status;
}
if (in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true)) {
    $conditions[] = 't.priority = :priority';
    $params[':priority'] = $priority;
}
if ($employeeId > 0) {
    $conditions[] = 't.assigned_employee_id = :employee_id';
    $params[':employee_id'] = $employeeId;
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$count = db()->prepare('SELECT COUNT(*) FROM tasks t JOIN users u ON u.id = t.assigned_employee_id' . $where);
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$stmt = db()->prepare(
    'SELECT t.*, u.full_name AS employee_name FROM tasks t JOIN users u ON u.id = t.assigned_employee_id'
    . $where . ' ORDER BY t.updated_at DESC LIMIT ' . $pageSize . ' OFFSET ' . (($page - 1) * $pageSize)
);
$stmt->execute($params);
$tasks = $stmt->fetchAll();
$employees = db()->query("SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id ORDER BY u.full_name")->fetchAll();

render_header('Tasks');
render_page_title('Task management', 'Create, assign, and track your team’s work.');
?>
<a class="btn btn-outline-secondary" href="#task-list"><i class="bi bi-list-check"></i> View all tasks</a>
<?php render_page_title_end(); ?>
<section class="panel-card">
  <div class="card-heading"><div><h2>Assign a new task</h2><p>Assignments are saved to the database and notify the employee in-app and by email when SMTP is configured.</p></div></div>
  <form method="post" action="" class="row g-3">
    <?php echo csrf_input(); ?>
    <div class="col-lg-6"><label class="form-label" for="title">Task title</label><input class="form-control" id="title" name="title" maxlength="180" required></div>
    <div class="col-lg-3"><label class="form-label" for="assigned_employee_id">Assign to</label><select class="form-select" id="assigned_employee_id" name="assigned_employee_id" required><option value="">Choose employee</option><?php foreach ($employees as $employee): ?><option value="<?php echo (int) $employee['id']; ?>"><?php echo e($employee['full_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-3"><label class="form-label" for="priority">Priority</label><select class="form-select" id="priority" name="priority"><?php foreach (['Low', 'Medium', 'High', 'Urgent'] as $value): ?><option value="<?php echo e($value); ?>" <?php echo $value === 'Medium' ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="20000"></textarea></div>
    <div class="col-md-4"><label class="form-label" for="start_date">Start date</label><input class="form-control" id="start_date" name="start_date" type="datetime-local"></div>
    <div class="col-md-4"><label class="form-label" for="due_date">Due date</label><input class="form-control" id="due_date" name="due_date" type="datetime-local"></div>
    <div class="col-md-4 d-flex align-items-end"><button class="btn btn-primary" type="submit" name="create_task"><i class="bi bi-send"></i> Assign task</button></div>
  </form>
</section>
<section class="panel-card" id="task-list">
  <div class="card-heading"><div><h2>All tasks</h2><p><?php echo $total; ?> task<?php echo $total === 1 ? '' : 's'; ?></p></div></div>
  <form class="filter-form row g-2 mb-3" method="get" action="">
    <div class="col-lg-4"><label class="visually-hidden" for="q">Search tasks</label><input class="form-control" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Search title, description, employee"></div>
    <div class="col-sm-4 col-lg-2"><select class="form-select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (['Pending', 'In Progress', 'Completed'] as $value): ?><option <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-4 col-lg-2"><select class="form-select" name="priority" aria-label="Filter by priority"><option value="">All priorities</option><?php foreach (['Low', 'Medium', 'High', 'Urgent'] as $value): ?><option <?php echo $priority === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-4 col-lg-2"><select class="form-select" name="employee_id" aria-label="Filter by employee"><option value="0">All employees</option><?php foreach ($employees as $employee): ?><option value="<?php echo (int) $employee['id']; ?>" <?php echo $employeeId === (int) $employee['id'] ? 'selected' : ''; ?>><?php echo e($employee['full_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-2 d-flex gap-2"><button class="btn btn-outline-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="<?php echo e(url('admin/tasks.php')); ?>">Reset</a></div>
  </form>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Task</th><th>Assigned to</th><th>Priority</th><th>Due date</th><th>Progress</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($tasks as $task): ?>
    <tr><td><a class="table-primary-link" href="<?php echo e(url('admin/task.php?id=' . (int) $task['id'])); ?>"><?php echo e($task['title']); ?></a><small class="table-subtext">Updated <?php echo e(date('M j', strtotime($task['updated_at']))); ?></small></td>
    <td><?php echo e($task['employee_name']); ?></td><td><?php echo priority_badge($task['priority']); ?></td><td><?php echo $task['due_date'] ? e(date('M j, Y', strtotime($task['due_date']))) : '—'; ?></td>
    <td><div class="progress-track"><span style="width:<?php echo (int) $task['progress']; ?>%"></span></div><small><?php echo (int) $task['progress']; ?>%</small></td><td><?php echo status_badge($task['status']); ?></td>
    <td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('admin/task.php?id=' . (int) $task['id'])); ?>">Details</a>
      <form class="d-inline" method="post" action="" data-confirm="Delete this task and its activity history?"><?php echo csrf_input(); ?><input type="hidden" name="task_id" value="<?php echo (int) $task['id']; ?>"><button class="btn btn-sm btn-outline-danger" name="delete_task" type="submit" aria-label="Delete task"><i class="bi bi-trash"></i></button></form>
    </td></tr>
  <?php endforeach; ?>
  <?php if (!$tasks): ?><tr><td class="empty-state" colspan="7">No tasks match these filters.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav class="pagination-row"><span>Page <?php echo $page; ?> of <?php echo $pages; ?></span><div><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?q=<?php echo rawurlencode($search); ?>&status=<?php echo rawurlencode($status); ?>&priority=<?php echo rawurlencode($priority); ?>&employee_id=<?php echo $employeeId; ?>&page=<?php echo $page - 1; ?>">Previous</a><?php endif; ?> <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="?q=<?php echo rawurlencode($search); ?>&status=<?php echo rawurlencode($status); ?>&priority=<?php echo rawurlencode($priority); ?>&employee_id=<?php echo $employeeId; ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<?php render_footer(); ?>
