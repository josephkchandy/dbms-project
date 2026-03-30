<?php
// payroll_api.php — JSON endpoint for payroll list (for potential charts, etc.)
header('Content-Type: application/json; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (empty($_SESSION['id']) || empty($_SESSION['username'])) { http_response_code(401); echo json_encode(['error'=>'auth']); exit; }
require __DIR__ . '/database.php';

$month = $_GET['month'] ?? '';
$per = max(10, min(100, (int)($_GET['per'] ?? 50)));
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1)*$per;

$where = ''; $bind = ''; $params = [];
if ($month) { $where = "WHERE DATE_FORMAT(month_year, '%Y-%m') = ?"; $bind = 's'; $params[] = $month; }

$sql = "SELECT id, employee_name, role, DATE_FORMAT(month_year, '%Y-%m') AS month, basic_pay, allowances, deductions, net_pay, status, paid_on, notes
        FROM payroll $where ORDER BY month_year DESC, employee_name ASC LIMIT $per OFFSET $offset";
$stmt = $conn->prepare($sql);
if ($bind) $stmt->bind_param($bind, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$data = [];
while ($row = $res->fetch_assoc()) $data[] = $row;
echo json_encode(['ok'=>true,'data'=>$data]);
