<?php
session_start(); // Start session to store temporary data
include("database.php");
include("main.php");

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    $username = filter_input(INPUT_POST, "username", FILTER_SANITIZE_SPECIAL_CHARS);
    $password = filter_input(INPUT_POST, "password", FILTER_SANITIZE_SPECIAL_CHARS);

    if (empty($username)) {
        $_SESSION['message'] = "❌ Please enter a username.";
    } elseif (empty($password)) {
        $_SESSION['message'] = "❌ Please enter a password.";
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $sql = "INSERT INTO user (name, password) VALUES ('$username', '$hash')";

        if (mysqli_query($conn, $sql)) {
            $_SESSION['message'] = "✅ You are now registered!";
        } else {
            $_SESSION['message'] = "❌ Registration failed: " . mysqli_error($conn);
        }

        header("Location: " . $_SERVER['PHP_SELF']); // Redirect to clear POST data
        exit(); // Stop script execution after redirect
    }
}

mysqli_close($conn);

// Retrieve and clear the message (so it disappears after being shown once)
$message = isset($_SESSION['message']) ? $_SESSION['message'] : "";
unset($_SESSION['message']); // Remove message after use
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register</title>
    <link rel="stylesheet" href="styles1.css">
</head>
<body>
    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
        <h2>Welcome to DB Project</h2>

        <label for="username">Username:</label>
        <input type="text" name="username" id="username" required>

        <label for="password">Password:</label>
        <input type="password" name="password" id="password" required>

        <input type="submit" name="submit" value="Register">
    </form>

    <!-- Show message only if it's set -->
    <?php if (!empty($message)): ?>
        <p class="message"><?php echo $message; ?></p>
    <?php endif; ?>
</body>
</html>
