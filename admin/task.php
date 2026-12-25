<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('admin');
$service = new TaskmaticService(db());
$id = max(0, (int) ($_GET['id'] ?? 0));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (isset($_POST['delete_task'])) {
        $result = $service->deleteTask($id);
        if ($result['ok']) {
            flash('success', 'Task and activity history deleted.');
            redirect('admin/tasks.php');
        }
        $error = $result['message'];
    } else {
        $result = $service->updateTaskAsAdmin($id, $_POST);
        if ($result['ok']) {
            $mail = $result['email'];
            flash($mail['sent'] ? 'success' : 'warning', $mail['sent']
                ? 'Task updated and email notification delivered.'
                : 'Task updated. Email notification was not delivered: ' . $mail['message']);
            redirect('admin/task.php?id=' . $id);
        }
        $error = $result['message'];
    }
}
$stmt = db()->prepare(
    'SELECT t.*, u.full_name AS employee_name FROM tasks t JOIN users u ON u.id = t.assigned_employee_id WHERE t.id = :id'
);
$stmt->execute([':id' => $id]);
$task = $stmt->fetch();
if (!$task) {
    flash('danger', 'Task was not found.');
    redirect('admin/tasks.php');
}
$employees = db()->query("SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id ORDER BY u.full_name")->fetchAll();
$history = db()->prepare(
    'SELECT l.*, u.full_name FROM task_activity_logs l JOIN users u ON u.id = l.actor_user_id WHERE l.task_id = :id ORDER BY l.created_at DESC'
);
$history->execute([':id' => $id]);
$historyRows = $history->fetchAll();

render_header('Task details');
render_page_title($task['title'], 'Task #' . $id . ' · assigned to ' . $task['employee_name']);
?>
<a class="btn btn-outline-secondary" href="<?php echo e(url('admin/tasks.php')); ?>"><i class="bi bi-arrow-left"></i> All tasks</a>
<?php render_page_title_end(); ?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
<div class="content-grid">
  <section class="panel-card">
    <div class="card-heading"><div><h2>Edit task</h2><p>Created <?php echo e(date('M j, Y g:i a', strtotime($task['created_at']))); ?> · Updated <?php echo e(date('M j, Y g:i a', strtotime($task['updated_at']))); ?></p></div><?php echo status_badge($task['status']); ?></div>
    <form method="post" action="" class="row g-3">
      <?php echo csrf_input(); ?>
      <div class="col-md-8"><label class="form-label" for="title">Title</label><input class="form-control" id="title" name="title" value="<?php echo e($task['title']); ?>" maxlength="180" required></div>
      <div class="col-md-4"><label class="form-label" for="priority">Priority</label><select class="form-select" id="priority" name="priority"><?php foreach (['Low', 'Medium', 'High', 'Urgent'] as $value): ?><option <?php echo $task['priority'] === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="20000"><?php echo e($task['description']); ?></textarea></div>
      <div class="col-md-6"><label class="form-label" for="assigned_employee_id">Assigned employee</label><select class="form-select" id="assigned_employee_id" name="assigned_employee_id" required><?php foreach ($employees as $employee): ?><option value="<?php echo (int) $employee['id']; ?>" <?php echo (int) $employee['id'] === (int) $task['assigned_employee_id'] ? 'selected' : ''; ?>><?php echo e($employee['full_name']); ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label" for="start_date">Start date</label><input class="form-control" id="start_date" name="start_date" type="datetime-local" value="<?php echo $task['start_date'] ? e(date('Y-m-d\TH:i', strtotime($task['start_date']))) : ''; ?>"></div>
      <div class="col-md-3"><label class="form-label" for="due_date">Due date</label><input class="form-control" id="due_date" name="due_date" type="datetime-local" value="<?php echo $task['due_date'] ? e(date('Y-m-d\TH:i', strtotime($task['due_date']))) : ''; ?>"></div>
      <div class="col-md-4"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach (['Pending', 'In Progress', 'Completed'] as $value): ?><option <?php echo $task['status'] === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
      <div class="col-md-8"><label class="form-label" for="progress">Progress <output id="progressValue"><?php echo (int) $task['progress']; ?>%</output></label><input class="form-range" id="progress" name="progress" type="range" min="0" max="100" step="1" value="<?php echo (int) $task['progress']; ?>" data-progress-output="progressValue"></div>
      <div class="col-12"><label class="form-label" for="remarks">Latest remarks</label><textarea class="form-control" id="remarks" name="remarks" rows="3" maxlength="5000"><?php echo e($task['remarks']); ?></textarea></div>
      <div class="col-12"><button class="btn btn-primary" type="submit">Save task</button></div>
    </form>
    <hr class="section-rule">
    <form method="post" action="" data-confirm="Delete this task and its activity history?"><?php echo csrf_input(); ?><button class="btn btn-outline-danger" type="submit" name="delete_task">Delete task</button></form>
  </section>
  <section class="panel-card">
    <div class="card-heading"><div><h2>Task activity</h2><p>Status and progress history</p></div></div>
    <ul class="activity-list">
    <?php foreach ($historyRows as $item): ?>
      <li><span class="activity-dot"></span><div><strong><?php echo e($item['action']); ?></strong><p><?php echo e($item['full_name']); ?><?php if ($item['new_status']): ?> · <?php echo e($item['new_status']); ?><?php endif; ?><?php if ($item['progress'] !== null): ?> · <?php echo (int) $item['progress']; ?>%<?php endif; ?></p><?php if ($item['remarks']): ?><small><?php echo e($item['remarks']); ?></small><?php endif; ?><time><?php echo e(date('M j, Y g:i a', strtotime($item['created_at']))); ?></time></div></li>
    <?php endforeach; ?>
    <?php if (!$historyRows): ?><li class="empty-state">No task activity recorded yet.</li><?php endif; ?>
    </ul>
    <?php if ($task['completed_at']): ?><p class="muted-note mt-3">Completed <?php echo e(date('M j, Y g:i a', strtotime($task['completed_at']))); ?></p><?php endif; ?>
  </section>
</div>
<?php render_footer(); ?>
