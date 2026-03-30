<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// --- DEBUG ONLY: turn on error display while we fix the redirect ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Start output buffering BEFORE any output to allow header() redirects even if something echoes
if (ob_get_level() === 0) {
    ob_start();
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Expect database.php to define $conn as a mysqli connection.
$requirePath = __DIR__ . '/database.php';
if (!file_exists($requirePath)) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    echo "database.php not found at: " . $requirePath;
    exit;
}
require $requirePath;

if (!isset($conn) || !($conn instanceof mysqli)) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    echo "Database connection \$conn is not available. Check database.php to ensure it creates a mysqli connection in \$conn.";
    exit;
}

// Already logged in? send onward quickly
if (!empty($_SESSION['id']) && !empty($_SESSION['username'])) {
    // Clean any buffered output, then redirect safely
    if (ob_get_length()) { ob_end_clean(); }
    $target = is_readable(__DIR__ . '/show.php') ? 'show.php' : 'main.php';
    header('Location: ' . $target);
    // Fallback HTML for hosts that ignore header() redirects
    echo '<!DOCTYPE html><html><head><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">'
       . '<script>location.replace("' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '");</script></head>'
       . '<body><a href="' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">Continue</a></body></html>';
    exit;
}

// Pull and show any flash message
$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);

// Detect database name
$dbRes = $conn->query("SELECT DATABASE() AS db");
$dbRow = $dbRes ? $dbRes->fetch_assoc() : null;
$dbName = $dbRow ? $dbRow['db'] : null;
if (!$dbName) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    echo "No active database selected. In database.php, connect with mysqli_select_db or include db name in mysqli_connect.";
    exit;
}

// Candidate columns
$userCandidates = ['username','name','email','user','login'];
$passCandidates = ['password','password_hash','pass','pwd','passwd'];

// Find a table that has BOTH a user-like and pass-like column
$tableSql = "
SELECT TABLE_NAME, GROUP_CONCAT(LOWER(COLUMN_NAME)) AS cols
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = ?
GROUP BY TABLE_NAME
";
$tstmt = $conn->prepare($tableSql);
if (!$tstmt) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    echo "Cannot inspect schema: " . $conn->error;
    exit;
}
$tstmt->bind_param('s', $dbName);
$tstmt->execute();
$tres = $tstmt->get_result();

$bestTable = null;
$bestUserCol = null;
$bestPassCol = null;
$allTables = [];
while ($tres && ($r = $tres->fetch_assoc())) {
    $tbl = $r['TABLE_NAME'];
    $allTables[] = $tbl;
    $cols = explode(',', (string)$r['cols']);

    $uCol = null; $pCol = null;
    foreach ($userCandidates as $u) if (in_array($u, $cols, true)) { $uCol = $u; break; }
    foreach ($passCandidates as $p) if (in_array($p, $cols, true)) { $pCol = $p; break; }

    if ($uCol && $pCol) {
        $bestTable = $tbl;
        $bestUserCol = $uCol;
        $bestPassCol = $pCol;
        break;
    }
}
$tstmt->close();

if (!$bestTable) {
    // No perfect match; try table named 'users' with any columns present
    $bestTable = 'users';
    // Look up its columns
    $colStmt = $conn->prepare("SELECT LOWER(COLUMN_NAME) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?");
    if ($colStmt) {
        $colStmt->bind_param('ss', $dbName, $bestTable);
        $colStmt->execute();
        $cRes = $colStmt->get_result();
        $cols = [];
        while ($cRes && ($cr = $cRes->fetch_assoc())) { $cols[] = $cr['c']; }
        $colStmt->close();

        foreach ($userCandidates as $u) if (in_array($u, $cols, true)) { $bestUserCol = $u; break; }
        foreach ($passCandidates as $p) if (in_array($p, $cols, true)) { $bestPassCol = $p; break; }
    }
}

// If still missing, render a helpful message
if (!$bestTable || !$bestUserCol || !$bestPassCol) {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(500);
    echo "Could not auto-detect your users table.\n";
    echo "Looked in database: {$dbName}\n";
    echo "Found tables: " . implode(', ', $allTables) . "\n";
    echo "Make sure one table has BOTH a username-like column (username/name/email) and a password-like column (password/password_hash).";
    exit;
}

// Handle form POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $_SESSION['message'] = "❌ Please enter both username and password.";
        if (ob_get_length()) { ob_end_flush(); }
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    // Try to pick the id column (optional)
    $idCol = 'id';
    $idCheck = $conn->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME IN ('id','user_id','uid') LIMIT 1");
    if ($idCheck) {
        $idCheck->bind_param('ss', $dbName, $bestTable);
        $idCheck->execute();
        $idRes = $idCheck->get_result();
        if ($idRes && ($ir = $idRes->fetch_assoc())) { $idCol = $ir['COLUMN_NAME']; }
        $idCheck->close();
    }

    // Build query
    $sql = "SELECT `$idCol` AS uid, `$bestUserCol` AS uname, `$bestPassCol` AS pwhash
            FROM `$bestTable`
            WHERE `$bestUserCol` = ?
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt === false) {
        $err = mysqli_error($conn);
        $_SESSION['message'] = "❌ Server error (prep): " . $err . " [table=$bestTable usercol=$bestUserCol passcol=$bestPassCol idcol=$idCol]";
        if (ob_get_length()) { ob_end_flush(); }
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result && ($row = mysqli_fetch_assoc($result))) {
        $userId = (int)$row['uid'];
        $hash   = (string)$row['pwhash'];

        $isHashed = password_get_info($hash)['algo'] ? true : false;
        $ok = $isHashed ? password_verify($password, $hash) : hash_equals($hash, $password);

        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['id'] = $userId;
            $_SESSION['username'] = $row['uname'] ?: $username;

            // Clean any buffered output to avoid "headers already sent", then redirect
            if (ob_get_length()) { ob_end_clean(); }
            $target = is_readable(__DIR__ . '/show.php') ? 'show.php' : 'main.php';
            header('Location: ' . $target);
            // Fallback HTML for hosts that ignore header() redirects
            echo '<!DOCTYPE html><html><head><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">'
               . '<script>location.replace("' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '");</script></head>'
               . '<body><a href="' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">Continue</a></body></html>';
            exit;
        } else {
            $_SESSION['message'] = "❌ Invalid username or password.";
        }
    } else {
        $_SESSION['message'] = "❌ Invalid username or password.";
    }

    if (isset($stmt)) mysqli_stmt_close($stmt);
    if (ob_get_length()) { ob_end_flush(); }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login</title>
  <link rel="stylesheet" href="styles1.css">
</head>
<body>
  <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" autocomplete="off" novalidate>
    <h2>Login</h2>

    <?php if (!empty($message)): ?>
      <p class="message"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <label for="username">Username:</label>
    <input type="text" name="username" id="username" required>

    <label for="password">Password:</label>
    <input type="password" name="password" id="password" required>

    <input type="submit" value="Login">
  </form>
</body>
</html>
