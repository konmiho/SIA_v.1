<?php
session_start();

// Prevent caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['is_admin']) && (int)$_SESSION['is_admin'] === 1) { 
        header("Location: admin.php");
        exit();
    }
    header("Location: index.php");
    exit();
}

$conn = mysqli_connect('localhost', 'root', '', 'bahaba');
if (!$conn) {
    error_log("Database connection failed: " . mysqli_connect_error());
    die("A critical server error occurred. Please try again later.");
}

if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // Using prepared statements to prevent SQL Injection (Good practice)
    $stmt = $conn->prepare("SELECT id, username, password, is_admin FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    // Verify password using password_verify() (Good practice)
    if ($user && password_verify($password, $user['password'])) {
        // Secure session: regenerate ID to prevent Session Fixation (Good practice)
        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['is_admin'] = (int)$user['is_admin']; // Cast to integer

        if ($_SESSION['is_admin'] === 1) {
            header("Location: admin.php");
            exit();
        }
        header("Location: index.php");
        exit();
    } else {
        $error = "Invalid username or password.";
    }

    $stmt->close();
}

$conn->close();
?> 

<!DOCTYPE html>
<html>
<head>
    <title>Login - Baha Ba</title>
    <link rel="stylesheet" href="logincs.css">
</head>
<body>
<div class="gradient-background"></div>

<div class="login-card">
    <h1 style="color: var(--accent); margin-bottom: 5px; font-size: 32px;">Baha Ba</h1>
    <h2>Login</h2>
    <?php if(isset($error)): ?>
        <p class="form-error"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="POST">
        <input type="text" name="username" placeholder="Username" required>
        <input type="password" name="password" placeholder="Password" required>
        <input type="submit" name="login" value="Login">
    </form>

    <p class="muted">
        Don’t have an account? 
        <a href="register.php">Register</a>
    </p>
</div>
</body>
</html>