<?php
// payroll.php — Payroll Management (UI-first, fancy; minimal core)
// DEBUG (remove once stable)
ini_set('display_errors', 1); ini_set('display_startup_errors', 1); error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
if (empty($_SESSION['id']) || empty($_SESSION['username'])) { header('Location: login.php'); exit; }
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require __DIR__ . '/database.php';   // $conn (mysqli)
require __DIR__ . '/common_csrf.php';// csrf_token(), csrf_verify()

function h($s){ return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8'); }
function moneyf($n){ return number_format((float)$n, 2); }

// Inputs
$month = $_GET['month'] ?? ''; // format: YYYY-MM (UI picker)
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = max(10, min(50, (int)($_GET['per'] ?? 10)));
$offset = ($page - 1) * $perPage;

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="payroll-' . ($month ?: 'all') . '-page' . $page . '.csv"');
  $where = ''; $bind = ''; $params = [];
  if ($month) {
    $where = "WHERE DATE_FORMAT(month_year, '%Y-%m') = ?";
    $bind = 's'; $params[] = $month;
  }
  $sql = "SELECT id, employee_name, role, DATE_FORMAT(month_year, '%Y-%m') AS month, basic_pay, allowances, deductions, net_pay, status, paid_on, notes
          FROM payroll
          $where
          ORDER BY month_year DESC, employee_name ASC
          LIMIT $perPage OFFSET $offset";
  $stmt = $conn->prepare($sql);
  if ($bind) { $stmt->bind_param($bind, ...$params); }
  $stmt->execute();
  $res = $stmt->get_result();
  $out = fopen('php://output', 'w');
  fputcsv($out, ['ID','Employee','Role','Month','Basic','Allowances','Deductions','Net','Status','Paid On','Notes']);
  while ($row = $res->fetch_assoc()) fputcsv($out, $row);
  fclose($out);
  exit;
}

// Handle add/update status
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $token = $_POST['csrf_token'] ?? '';
  if (!csrf_verify($token)) {
    $msg = 'Invalid request. Please refresh and try again.';
  } elseif (isset($_POST['add'])) {
    $emp = trim($_POST['employee_name'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $month_in = trim($_POST['month_year'] ?? ''); // YYYY-MM
    $basic = (float)($_POST['basic_pay'] ?? 0);
    $allow = (float)($_POST['allowances'] ?? 0);
    $ded = (float)($_POST['deductions'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    if ($emp === '' || $month_in === '') {
      $msg = 'Employee & Month are required.';
    } else {
      $month_date = $month_in . '-01';
      $net = max(0, $basic + $allow - $ded);
      $stmt = $conn->prepare("INSERT INTO payroll (employee_name, role, month_year, basic_pay, allowances, deductions, net_pay, status, notes)
                              VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
      $stmt->bind_param('sssdddss', $emp, $role, $month_date, $basic, $allow, $ded, $net, $notes);
      if ($stmt->execute()) { $msg = 'Added payroll row for ' . h($emp) . '.'; } else { $msg = 'Insert failed.'; }
      $stmt->close();
    }
  } elseif (isset($_POST['mark_paid'])) {
    $id = (int)($_POST['id'] ?? 0);
    $upd = $conn->prepare("UPDATE payroll SET status='paid', paid_on=NOW() WHERE id=?");
    $upd->bind_param('i', $id);
    if ($upd->execute()) { $msg = 'Marked as paid.'; } else { $msg = 'Update failed.'; }
    $upd->close();
  } elseif (isset($_POST['delete'])) {
    $id = (int)($_POST['id'] ?? 0);
    $del = $conn->prepare("DELETE FROM payroll WHERE id=?");
    $del->bind_param('i', $id);
    if ($del->execute()) { $msg = 'Deleted payroll row.'; } else { $msg = 'Delete failed.'; }
    $del->close();
  }
  // Redirect to avoid resubmits
  $redir = 'payroll.php';
  if ($month) $redir .= '?month=' . urlencode($month);
  header('Location: ' . $redir);
  exit;
}

// Query list
$where = ''; $bind = ''; $params = [];
if ($month) { $where = "WHERE DATE_FORMAT(month_year, '%Y-%m') = ?"; $bind = 's'; $params[] = $month; }

$countSql = "SELECT COUNT(*) AS c FROM payroll $where";
$cstmt = $conn->prepare($countSql);
if ($bind) { $cstmt->bind_param($bind, ...$params); }
$cstmt->execute();
$cres = $cstmt->get_result();
$totalRows = ($row = $cres->fetch_assoc()) ? (int)$row['c'] : 0;
$cstmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min(max(1,$page), $totalPages);
$offset = ($page - 1) * $perPage;

$listSql = "SELECT id, employee_name, role, DATE_FORMAT(month_year, '%b %Y') AS month_label,
                   basic_pay, allowances, deductions, net_pay, status, paid_on, notes
            FROM payroll
            $where
            ORDER BY month_year DESC, employee_name ASC
            LIMIT $perPage OFFSET $offset";
$lstmt = $conn->prepare($listSql);
if ($bind) { $lstmt->bind_param($bind, ...$params); }
$lstmt->execute();
$lres = $lstmt->get_result();
$rows = [];
while ($r = $lres->fetch_assoc()) { $rows[] = $r; }
$lstmt->close();

// Totals for visible page
$tot_basic = $tot_allow = $tot_ded = $tot_net = 0.0;
foreach ($rows as $r) {
  $tot_basic += (float)$r['basic_pay'];
  $tot_allow += (float)$r['allowances'];
  $tot_ded   += (float)$r['deductions'];
  $tot_net   += (float)$r['net_pay'];
}
$prevPage = max(1, $page - 1);
$nextPage = min($totalPages, $page + 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Payroll</title>
  <link rel="stylesheet" href="styles1.css">
  <?php if (file_exists(__DIR__.'/styles-extra.css')): ?><link rel="stylesheet" href="styles-extra.css"><?php endif; ?>
  <style>
    html, body { height: auto !important; overflow-y: auto !important; }
    .topbar {
      position: fixed; top: 0; left: 0; right: 0; z-index: 999;
      display:flex; align-items:center; gap:10px; padding:12px 16px;
      background: rgba(0,0,0,0.45); backdrop-filter: blur(8px);
      border-bottom: 1px solid rgba(255,255,255,0.2);
    }
    .wrap { max-width: 1100px; margin: 0 auto; padding: 76px 16px 40px; }
    .btn { padding:8px 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.35); text-decoration:none; }
    .pill { display:inline-block; padding:6px 10px; border-radius:999px; border:1px solid rgba(255,255,255,0.3); margin:6px 6px 0 0; text-decoration:none; }
    .muted { opacity:.85; }
    .cardish { background: rgba(255,255,255,0.07); border: 1px solid rgba(255,255,255,0.18); border-radius: 16px; backdrop-filter: blur(8px); padding: 14px; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border-bottom: 1px solid rgba(255,255,255,0.15); padding: 10px 8px; text-align: left; vertical-align: top; }
    thead th { position: sticky; top: 0; background: rgba(0,0,0,0.25); backdrop-filter: blur(6px); }
    tbody tr:nth-child(even) { background: rgba(255,255,255,0.04); }
    .right { margin-left:auto; display:flex; gap:8px; align-items:center; }
    .notice{padding:10px 12px;border:1px solid rgba(255,255,255,0.35);border-radius:10px;margin-bottom:12px;}
    .status.pending{color:#ffd37a;} .status.paid{color:#a8ffbf;}
    .totalbar { display:flex; gap:18px; flex-wrap:wrap; }
    .totalbar div { padding:8px 10px; border-radius:12px; border:1px solid rgba(255,255,255,0.25); }
    .grid { display:grid; grid-template-columns: repeat(auto-fit,minmax(180px,1fr)); gap:10px; }
    input, select { padding:8px 10px; border-radius:10px; border:1px solid rgba(255,255,255,0.35); background: transparent; color: inherit; }
  </style>
</head>
<body>
  <div class="topbar">
    <div class="brand">Payroll</div>
    <div class="spacer"></div><div class="btn-group">
      <a class="btn btn-ghost" href="show.php">Data</a>
      <a class="btn btn-ghost" href="main.php">Main</a>
      <a class="btn btn-primary" href="logout.php">Logout</a>
    </div>
  </div>

  <div class="wrap">
    <?php if ($msg): ?><div class="notice"><?php echo h($msg); ?></div><?php endif; ?>

    <div class="cardish">
      <form method="get" action="payroll.php" class="toolbar">
        <label>Month</label>
        <input type="month" name="month" value="<?php echo h($month); ?>">
        <label>Rows</label>
        <select name="per" onchange="this.form.submit()">
          <?php foreach ([10,20,30,50] as $opt): ?>
            <option value="<?php echo $opt; ?>" <?php echo $perPage==$opt?'selected':''; ?>><?php echo $opt; ?></option>
          <?php endforeach; ?>
        </select>
        <div class="btn-group"><button class="btn btn-primary" type="submit">Filter</button> <a class="btn btn-ghost" href="?<?php echo $month?'month='.urlencode($month).'&':''; ?>per=<?php echo $perPage; ?>&page=<?php echo $page; ?>&export=csv">Export CSV</a></div>
        
      </form>
    </div>

    <div class="cardish" style="margin-top:12px;">
      <h3 style="margin:4px 0 10px;">Add Payroll Row</h3>
      <form method="post" action="payroll.php<?php echo $month?('?month='.urlencode($month)) : '';?>">
        <div class="grid">
          <div>
            <label>Employee</label>
            <input type="text" name="employee_name" required>
          </div>
          <div>
            <label>Role</label>
            <input type="text" name="role">
          </div>
          <div>
            <label>Month</label>
            <input type="month" name="month_year" value="<?php echo h($month); ?>" required>
          </div>
          <div>
            <label>Basic Pay</label>
            <input type="number" step="0.01" name="basic_pay" value="0">
          </div>
          <div>
            <label>Allowances</label>
            <input type="number" step="0.01" name="allowances" value="0">
          </div>
          <div>
            <label>Deductions</label>
            <input type="number" step="0.01" name="deductions" value="0">
          </div>
          <div style="grid-column: 1 / -1;">
            <label>Notes</label>
            <input type="text" name="notes" placeholder="Optional">
          </div>
        </div>
        <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
        <div style="margin-top:10px;">
          <button class="btn" type="submit" name="add" value="1">Add</button>
        </div>
      </form>
    </div>

    <div style="display:flex; align-items:center; gap:12px; margin-top:12px;">
      <div class="totalbar">
        <div>Basic: <strong><?php echo moneyf($tot_basic); ?></strong></div>
        <div>Allow: <strong><?php echo moneyf($tot_allow); ?></strong></div>
        <div>Deduct: <strong><?php echo moneyf($tot_ded); ?></strong></div>
        <div>Net: <strong><?php echo moneyf($tot_net); ?></strong></div>
      </div>
      <div class="muted" style="margin-left:auto;">Page <?php echo $page; ?> / <?php echo $totalPages; ?> (<?php echo $totalRows; ?> rows)</div>
    </div>

    <div class="cardish" style="margin-top:10px;">
      <div class="scroll-x">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Employee</th>
              <th>Role</th>
              <th>Month</th>
              <th>Basic</th>
              <th>Allowances</th>
              <th>Deductions</th>
              <th>Net</th>
              <th>Status</th>
              <th>Paid On</th>
              <th>Notes</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $i = $offset + 1;
            foreach ($rows as $r):
            ?>
              <tr>
                <td><?php echo $i++; ?></td>
                <td><?php echo h($r['employee_name']); ?></td>
                <td><?php echo h($r['role']); ?></td>
                <td><?php echo h($r['month_label']); ?></td>
                <td><?php echo moneyf($r['basic_pay']); ?></td>
                <td><?php echo moneyf($r['allowances']); ?></td>
                <td><?php echo moneyf($r['deductions']); ?></td>
                <td><strong><?php echo moneyf($r['net_pay']); ?></strong></td>
                <td class="status <?php echo h($r['status']); ?>"><?php echo h(ucfirst($r['status'])); ?></td>
                <td><?php echo h($r['paid_on'] ?: '—'); ?></td>
                <td><?php echo h($r['notes'] ?: ''); ?></td>
                <td>
                  <form method="post" action="payroll.php<?php echo $month?('?month='.urlencode($month)) : '';?>"
                        style="display:inline" onsubmit="return confirm('Proceed?');">
                    <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                    <?php if ($r['status'] !== 'paid'): ?>
                      <button class="btn btn-primary" type="submit" name="mark_paid" value="1">Mark Paid</button>
                    <?php endif; ?>
                    <button class="btn btn-danger" type="submit" name="delete" value="1">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
              <tr><td colspan="12">No payroll rows found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="toolbar" style="margin-top:10px;">
        <a class="btn btn-ghost" href="?<?php echo ($month?'month='.urlencode($month).'&':''); ?>per=<?php echo $perPage; ?>&page=<?php echo max(1,$page-1); ?>">&larr; Prev</a>
        <span>Page <?php echo $page; ?> / <?php echo $totalPages; ?></span>
        <a class="btn btn-ghost" href="?<?php echo ($month?'month='.urlencode($month).'&':''); ?>per=<?php echo $perPage; ?>&page=<?php echo min($totalPages,$page+1); ?>">Next &rarr;</a>
      </div>
    </div>
  </div>

  <?php if (file_exists(__DIR__.'/ui.js')): ?><script src="ui.js"></script><?php endif; ?>
</body>
</html>
