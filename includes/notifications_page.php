<?php
declare(strict_types=1);

$user = current_user();
if (!$user) {
    redirect('index.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Your session expired. Refresh the page and try again.');
    } elseif (isset($_POST['mark_all_read'])) {
        $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :id AND is_read = 0');
        $stmt->execute([':id' => $user['id']]);
        flash('success', 'All notifications marked as read.');
    } elseif (isset($_POST['mark_read'])) {
        $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = :notification_id AND user_id = :user_id');
        $stmt->execute([':notification_id' => (int) ($_POST['notification_id'] ?? 0), ':user_id' => $user['id']]);
        flash('success', 'Notification marked as read.');
    }
    redirect($user['role'] . '/notifications.php');
}

$filter = (($_GET['filter'] ?? '') === 'unread') ? 'unread' : 'all';
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 20;
$condition = $filter === 'unread' ? ' AND is_read = 0' : '';
$count = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :id' . $condition);
$count->execute([':id' => $user['id']]);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$stmt = db()->prepare(
    'SELECT id, task_id, title, message, type, is_read, created_at
     FROM notifications WHERE user_id = :id' . $condition . '
     ORDER BY is_read ASC, created_at DESC LIMIT ' . $pageSize . ' OFFSET ' . (($page - 1) * $pageSize)
);
$stmt->execute([':id' => $user['id']]);
$notifications = $stmt->fetchAll();

render_header('Notifications');
render_page_title('Notifications', 'Task assignments, progress changes, and account updates.');
?>
<form method="post" action=""><?php echo csrf_input(); ?><button class="btn btn-outline-primary" type="submit" name="mark_all_read">Mark all as read</button></form>
<?php render_page_title_end(); ?>
<section class="panel-card">
  <div class="filter-tabs"><a class="<?php echo $filter === 'all' ? 'selected' : ''; ?>" href="<?php echo e(url($user['role'] . '/notifications.php')); ?>">All</a><a class="<?php echo $filter === 'unread' ? 'selected' : ''; ?>" href="?filter=unread">Unread</a></div>
  <div class="notification-list">
  <?php foreach ($notifications as $notice): ?>
    <article class="notification-item <?php echo (int) $notice['is_read'] === 0 ? 'unread' : ''; ?>">
      <span class="notification-icon"><i class="bi <?php echo $notice['type'] === 'task_assigned' ? 'bi-person-check' : ($notice['type'] === 'task_progress' ? 'bi-activity' : 'bi-bell'); ?>"></i></span>
      <div class="notification-copy"><strong><?php echo e($notice['title']); ?></strong><p><?php echo e($notice['message']); ?></p><time><?php echo e(date('M j, Y g:i a', strtotime($notice['created_at']))); ?></time></div>
      <div class="notification-actions">
        <?php if ($notice['task_id']): ?><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url($user['role'] . '/task.php?id=' . (int) $notice['task_id'])); ?>">Open task</a><?php endif; ?>
        <?php if (!(int) $notice['is_read']): ?><form method="post" action=""><?php echo csrf_input(); ?><input type="hidden" name="notification_id" value="<?php echo (int) $notice['id']; ?>"><button class="btn btn-sm btn-light" type="submit" name="mark_read">Mark read</button></form><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  <?php if (!$notifications): ?><p class="empty-state">No <?php echo $filter === 'unread' ? 'unread ' : ''; ?>notifications.</p><?php endif; ?>
  </div>
  <?php if ($pages > 1): ?><nav class="pagination-row"><span>Page <?php echo $page; ?> of <?php echo $pages; ?></span><div><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?filter=<?php echo e($filter); ?>&page=<?php echo $page - 1; ?>">Previous</a><?php endif; ?> <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="?filter=<?php echo e($filter); ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<?php render_footer(); ?>
