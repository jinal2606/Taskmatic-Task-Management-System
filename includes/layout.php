<?php
declare(strict_types=1);

function render_document_head(string $title): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' · ' . e(APP_NAME) . '</title>'
        . '<link rel="preconnect" href="https://fonts.googleapis.com">'
        . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">'
        . '<link href="' . e(url('assets/css/app.css')) . '" rel="stylesheet"></head>';
}

function render_auth_start(string $title): void
{
    render_document_head($title);
    echo '<body class="auth-page"><main class="auth-shell"><a class="brand brand-auth" href="' . e(url('index.php')) . '">'
        . '<span class="brand-mark"><i class="bi bi-check2-square"></i></span><span>Taskmatic</span></a>';
}

function render_auth_end(): void
{
    echo '</main><script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>'
        . '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>'
        . '<script src="' . e(url('assets/js/app.js')) . '"></script></body></html>';
}

function render_header(string $title): void
{
    $user = current_user();
    if ($user === null) {
        redirect('index.php');
    }
    $prefix = $user['role'];
    $items = $prefix === 'admin'
        ? [
            ['index.php', 'Overview', 'bi-grid-1x2'],
            ['employees.php', 'Employees', 'bi-people'],
            ['tasks.php', 'Tasks', 'bi-check2-circle'],
            ['attendance.php', 'Attendance', 'bi-calendar2-check'],
            ['reports.php', 'Reports', 'bi-bar-chart'],
            ['notifications.php', 'Notifications', 'bi-bell'],
            ['admins.php', 'Admin accounts', 'bi-shield-lock'],
            ['profile.php', 'My profile', 'bi-person-gear'],
        ]
        : [
            ['index.php', 'Overview', 'bi-grid-1x2'],
            ['tasks.php', 'My tasks', 'bi-check2-circle'],
            ['attendance.php', 'Attendance', 'bi-calendar2-check'],
            ['notifications.php', 'Notifications', 'bi-bell'],
            ['profile.php', 'My profile', 'bi-person-gear'],
        ];
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $reminderDate = date('Y-m-d');
    if (($_SESSION['deadline_reminders_date'] ?? '') !== $reminderDate) {
        (new TaskmaticService(db()))->syncDeadlineReminders($user);
        $_SESSION['deadline_reminders_date'] = $reminderDate;
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :id AND is_read = 0');
    $stmt->execute([':id' => $user['id']]);
    $unread = (int) $stmt->fetchColumn();

    render_document_head($title);
    echo '<body class="app-page"><div class="app-frame">'
        . '<aside class="app-sidebar" id="appSidebar"><a class="brand" href="' . e(url($prefix . '/index.php')) . '">'
        . '<span class="brand-mark"><i class="bi bi-check2-square"></i></span><span>Taskmatic</span></a>'
        . '<div class="sidebar-label">' . ($prefix === 'admin' ? 'WORKSPACE' : 'MY WORKSPACE') . '</div><nav class="side-nav">';
    foreach ($items as $item) {
        $active = $script === $item[0] ? ' active' : '';
        $count = $item[0] === 'notifications.php' && $unread > 0
            ? '<span class="nav-count">' . ($unread > 99 ? '99+' : $unread) . '</span>'
            : '';
        echo '<a class="side-link' . $active . '" href="' . e(url($prefix . '/' . $item[0])) . '">'
            . '<i class="bi ' . e($item[2]) . '"></i><span>' . e($item[1]) . '</span>' . $count . '</a>';
    }
    echo '</nav><div class="sidebar-bottom"><span class="avatar avatar-small">' . e(strtoupper(substr($user['name'], 0, 1))) . '</span>'
        . '<span class="sidebar-user"><strong>' . e($user['name']) . '</strong><small>' . e(ucfirst($prefix)) . '</small></span>'
        . '</div></aside><section class="app-main"><header class="topbar"><button class="menu-toggle" type="button" data-sidebar-toggle aria-label="Open navigation"><i class="bi bi-list"></i></button>'
        . '<div class="topbar-title">' . e($title) . '</div><div class="topbar-actions">'
        . '<a class="icon-button" href="' . e(url($prefix . '/notifications.php')) . '" aria-label="Notifications"><i class="bi bi-bell"></i>'
        . ($unread > 0 ? '<span class="notification-dot"></span>' : '') . '</a>'
        . '<span class="topbar-user">' . e($user['name']) . '</span>'
        . '<form method="post" action="' . e(url('logout.php')) . '">' . csrf_input()
        . '<button class="icon-button" type="submit" aria-label="Sign out" title="Sign out"><i class="bi bi-box-arrow-right"></i></button></form>'
        . '</div></header><main class="page-content">';
    render_alerts();
}

function render_page_title(string $title, string $subtitle = ''): void
{
    echo '<div class="page-heading"><div><h1>' . e($title) . '</h1>';
    if ($subtitle !== '') {
        echo '<p>' . e($subtitle) . '</p>';
    }
    echo '</div>';
}

function render_page_title_end(): void
{
    echo '</div>';
}

function render_footer(): void
{
    echo '</main><footer class="app-footer">Taskmatic · Task Management System</footer></section></div>'
        . '<div class="sidebar-scrim" data-sidebar-close></div>'
        . '<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>'
        . '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>'
        . '<script src="' . e(url('assets/js/app.js')) . '"></script></body></html>';
}

function status_badge(string $status): string
{
    $class = [
        'Pending' => 'badge-pending',
        'In Progress' => 'badge-progress',
        'Completed' => 'badge-completed',
    ][$status] ?? 'badge-pending';
    return '<span class="status-badge ' . $class . '">' . e($status) . '</span>';
}

function priority_badge(string $priority): string
{
    $class = strtolower($priority);
    return '<span class="priority-badge priority-' . e($class) . '">' . e($priority) . '</span>';
}

