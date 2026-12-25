<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('employee');
$service = new TaskmaticService(db());
$id = max(0, (int) ($_GET['id'] ?? 0));
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $result = $service->updateTaskAsEmployee($id, $user['id'], $_POST);
        if ($result['ok']) {
            $failed = count(array_filter($result['email_results'], static function ($item) {
                return empty($item['sent']);
            }));
            flash($failed ? 'warning' : 'success', $failed
                ? 'Progress saved and Admins were notified in-app. ' . $failed . ' email notification(s) were not delivered.'
                : 'Progress saved. Admins were notified in-app' . (!empty($result['email_results']) ? ' and by email.' : '.'));
            redirect('employee/task.php?id=' . $id);
        }
        $error = $result['message'];
    }
}
$stmt = db()->prepare('SELECT * FROM tasks WHERE id = :id AND assigned_employee_id = :employee_id');
$stmt->execute([':id' => $id, ':employee_id' => $user['id']]);
$task = $stmt->fetch();
if (!$task) {
    flash('danger', 'Task not found in your assignments.');
    redirect('employee/tasks.php');
}
$history = db()->prepare(
    'SELECT l.action, l.old_status, l.new_status, l.progress, l.remarks, l.created_at, u.full_name
     FROM task_activity_logs l JOIN users u ON u.id = l.actor_user_id
     WHERE l.task_id = :id ORDER BY l.created_at DESC'
);
$history->execute([':id' => $id]);
$historyRows = $history->fetchAll();

render_header('Task details');
render_page_title($task['title'], 'Assigned to you · Task #' . $id);
?>
<a class="btn btn-outline-secondary" href="<?php echo e(url('employee/tasks.php')); ?>"><i class="bi bi-arrow-left"></i> My tasks</a>
<?php render_page_title_end(); ?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
<div class="content-grid">
  <section class="panel-card">
    <div class="card-heading"><div><h2>Task overview</h2><p><?php echo priority_badge($task['priority']); ?> · <?php echo status_badge($task['status']); ?></p></div></div>
    <p class="task-description"><?php echo $task['description'] ? nl2br(e($task['description'])) : 'No description provided.'; ?></p>
    <div class="detail-grid"><div><small>Start date</small><strong><?php echo $task['start_date'] ? e(date('M j, Y g:i a', strtotime($task['start_date']))) : 'Not set'; ?></strong></div><div><small>Due date</small><strong><?php echo $task['due_date'] ? e(date('M j, Y g:i a', strtotime($task['due_date']))) : 'Not set'; ?></strong></div><div><small>Created</small><strong><?php echo e(date('M j, Y', strtotime($task['created_at']))); ?></strong></div><div><small>Completed</small><strong><?php echo $task['completed_at'] ? e(date('M j, Y g:i a', strtotime($task['completed_at']))) : '—'; ?></strong></div></div>
    <div class="progress-summary"><div class="d-flex justify-content-between"><strong>Progress</strong><strong><?php echo (int) $task['progress']; ?>%</strong></div><div class="progress-track progress-track-lg"><span style="width:<?php echo (int) $task['progress']; ?>%"></span></div></div>
    <div class="remarks-box"><strong>Latest remarks</strong><p><?php echo $task['remarks'] ? nl2br(e($task['remarks'])) : 'No remarks have been added.'; ?></p></div>
    <?php if ($task['status'] !== 'Completed'): ?>
    <hr class="section-rule">
    <div class="card-heading"><div><h2>Update progress</h2><p>Admins can see your status, progress, and remarks.</p></div></div>
    <form method="post" action="" class="row g-3">
      <?php echo csrf_input(); ?>
      <div class="col-md-5"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach (['Pending', 'In Progress', 'Completed'] as $value): ?><option <?php echo $task['status'] === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select></div>
      <div class="col-md-7"><label class="form-label" for="progress">Progress <output id="progressValue"><?php echo (int) $task['progress']; ?>%</output></label><input class="form-range" id="progress" name="progress" type="range" min="0" max="100" step="1" value="<?php echo (int) $task['progress']; ?>" data-progress-output="progressValue"></div>
      <div class="col-12"><label class="form-label" for="remarks">Remarks</label><textarea class="form-control" id="remarks" name="remarks" rows="3" maxlength="5000" placeholder="Share an update or explain a blocker"><?php echo e($task['remarks']); ?></textarea></div>
      <div class="col-12"><button class="btn btn-primary" type="submit">Save update</button></div>
    </form>
    <?php endif; ?>
  </section>
  <section class="panel-card">
    <div class="card-heading"><div><h2>Task history</h2><p>Recent status changes and remarks</p></div></div>
    <ul class="activity-list">
    <?php foreach ($historyRows as $item): ?><li><span class="activity-dot"></span><div><strong><?php echo e($item['action']); ?></strong><p><?php echo e($item['full_name']); ?><?php if ($item['new_status']): ?> · <?php echo e($item['new_status']); ?><?php endif; ?><?php if ($item['progress'] !== null): ?> · <?php echo (int) $item['progress']; ?>%<?php endif; ?></p><?php if ($item['remarks']): ?><small><?php echo e($item['remarks']); ?></small><?php endif; ?><time><?php echo e(date('M j, Y g:i a', strtotime($item['created_at']))); ?></time></div></li><?php endforeach; ?>
    <?php if (!$historyRows): ?><li class="empty-state">No task updates have been recorded.</li><?php endif; ?>
    </ul>
  </section>
</div>
<?php render_footer(); ?>
