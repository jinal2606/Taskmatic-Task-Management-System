<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

function csv_safe_cell(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

$source = (string) ($_GET['source'] ?? 'demo');

if ($source === 'session') {
    $rows = $_SESSION['recent_employee_credentials'] ?? [];
    if (!is_array($rows) || !$rows) {
        flash('warning', 'There are no recently created employee credentials in this session.');
        redirect('admin/employees.php');
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="taskmatic_new_employee_credentials_' . date('Ymd_His') . '.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Full Name', 'Username', 'Email', 'Phone', 'Department', 'Designation', 'Temporary Password', 'Must Change Password', 'Created At']);
    foreach ($rows as $row) {
        fputcsv($out, [
            csv_safe_cell((string) ($row['full_name'] ?? '')),
            csv_safe_cell((string) ($row['username'] ?? '')),
            csv_safe_cell((string) ($row['email'] ?? '')),
            csv_safe_cell((string) ($row['phone'] ?? '')),
            csv_safe_cell((string) ($row['department'] ?? '')),
            csv_safe_cell((string) ($row['designation'] ?? '')),
            csv_safe_cell((string) ($row['temporary_password'] ?? '')),
            'Yes',
            csv_safe_cell((string) ($row['created_at'] ?? '')),
        ]);
    }
    fclose($out);
    exit;
}

$csvPath = TASKMATIC_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'demo_employee_credentials.csv';
if (!is_file($csvPath) || !is_readable($csvPath)) {
    flash('warning', 'Demo employee credentials CSV was not found. Run database/seed_demo.php from the command line first.');
    redirect('admin/employees.php');
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="taskmatic_demo_employee_credentials.csv"');
header('Content-Length: ' . (string) filesize($csvPath));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
readfile($csvPath);
exit;
