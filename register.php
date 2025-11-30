<?php
session_start();
$conn = mysqli_connect('localhost', 'root', '', 'bahaba'); // adjust as needed

if(isset($_POST['register'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];

    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // Check if username already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if($stmt->num_rows > 0) {
        $error = "Username already taken";
    } else {

        // Insert new user (excluding admin role by default)
        $stmt2 = $conn->prepare("INSERT INTO users (username, password, is_admin, active) VALUES (?, ?, 0, 1)");
        $stmt2->bind_param("ss", $username, $hashed_password);
        $stmt2->execute();

        $_SESSION['user_id'] = $stmt2->insert_id;
        $_SESSION['username'] = $username;

        header('Location: index.php');
        exit();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Register - Baha Ba</title>
    <link rel="stylesheet" href="registercs.css">
</head>
<body>

<!-- ✅ ADD THIS (same as login) -->
<div class="gradient-background"></div>

<div class="register-card">
    <h1 style="color: var(--accent); margin-bottom: 5px; font-size: 32px;">Baha Ba</h1>
    <h2>Register</h2>

    <?php if(isset($error)): ?>
        <div class="form-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="text" name="username" placeholder="Username" required>
        <input type="password" name="password" placeholder="Password" required>
        <input type="submit" name="register" value="Register">
    </form>

    <p class="muted">
        Already have an account?
        <a href="login.php">Login</a>
    </p>
</div>

</body>
</html>
