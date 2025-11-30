<?php
session_start();

$conn = new mysqli('localhost', 'root', '', 'bahaba');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch current user data
$stmt = $conn->prepare("SELECT nickname, profile_pic, password FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$userResult = $stmt->get_result();
$user = $userResult->fetch_assoc();
$stmt->close();

$nickname = $user['nickname'] ?? "User";
$profile_pic = $user['profile_pic'] ?: "default_pfp.png";

// Handle Profile Update
if (isset($_POST['update_profile'])) {
    $new_nickname = $_POST['nickname'];
    $new_pic = $profile_pic;

    // Handle profile picture upload
    if (!empty($_FILES['profile_pic']['name'])) {
        if (!is_dir('pfp')) mkdir('pfp');
        $new_pic = 'pfp/' . basename($_FILES['profile_pic']['name']);
        // Delete old profile picture if it's not the default one
        if ($profile_pic != "default_pfp.png" && file_exists($profile_pic)) {
            unlink($profile_pic);
        }
        move_uploaded_file($_FILES['profile_pic']['tmp_name'], $new_pic);
    }

    $stmt = $conn->prepare("UPDATE users SET nickname = ?, profile_pic = ? WHERE id = ?");
    $stmt->bind_param("ssi", $new_nickname, $new_pic, $user_id);
    $stmt->execute();
    $stmt->close();

    // Update session nickname immediately
    $_SESSION['nickname'] = $new_nickname; 

    header("Location: profile.php");
    exit();
}

// Handle Change Password
if (isset($_POST['change_password'])) {
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Retrieve the user's current hashed password from the fetched data
    $user_hashed_password = $user['password'];

    if (password_verify($old_password, $user_hashed_password)) {
        if ($new_password === $confirm_password) {
            // Hash new password and update
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed_password, $user_id);
            $stmt->execute();
            $stmt->close();

            header("Location: profile.php?password_change=success");
            exit();
        } else {
            $password_error = "New password and confirm password do not match.";
        }
    } else {
        $password_error = "Old password is incorrect.";
    }
}

// Handle Deactivate Account
if (isset($_POST['deactivate_account'])) {
    $stmt = $conn->prepare("UPDATE users SET active = 0 WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();

    session_destroy();
    header("Location: login.php?account_deactivated=success");
    exit();
}

// Handle Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile</title>
    <link rel="stylesheet" href="editcs.css">
</head>
<body>

<div class="sidebar">
    <h2>Baha Ba</h2>
    <a href="index.php">Home</a>
    <a href="profile.php">Profile</a>
    <a href="edit_profile.php"><strong>Edit Profile</strong></a>
    <a href="?logout=true">Logout</a>
</div>

<div class="main">
    <div class="profile-header">
        <h1>Edit Profile</h1>
        <img src="<?= htmlspecialchars($profile_pic) ?>" class="profile-picture" id="profilePreview">
    </div>
    
    <?php if (isset($_GET['password_change']) && $_GET['password_change'] == 'success'): ?>
        <div class="success">Password updated successfully!</div>
    <?php endif; ?>
    <?php if (isset($password_error)): ?>
        <div class='error'><?= htmlspecialchars($password_error) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <div class="input-field">
            <label for="nickname">Nickname:</label>
            <input type="text" name="nickname" value="<?= htmlspecialchars($nickname) ?>" required>
        </div>

        <div class="input-field">
            <label for="profile_pic">Profile Picture:</label>
            <input type="file" name="profile_pic" accept="image/*" onchange="previewImage(event)">
        </div>

        <button type="submit" name="update_profile">Save Profile</button>
    </form>

    <h3 style="margin-top: 30px;">Change Password</h3>
    <form method="POST">
        <div class="input-field">
            <label for="old_password">Old Password:</label>
            <input type="password" name="old_password" required>
        </div>

        <div class="input-field">
            <label for="new_password">New Password:</label>
            <input type="password" name="new_password" required>
        </div>

        <div class="input-field">
            <label for="confirm_password">Confirm New Password:</label>
            <input type="password" name="confirm_password" required>
        </div>

        <button type="submit" name="change_password">Change Password</button>
    </form>

    <h3 style="margin-top: 30px;">Deactivate Account</h3>
    <form method="POST">
        <div class="input-field">
            <button type="submit" name="deactivate_account" onclick="return confirm('Are you sure you want to deactivate your account? This cannot be undone.');">
                Deactivate Account
            </button>
        </div>
    </form>
</div>

<script>
function previewImage(event) {
    const reader = new FileReader();
    reader.onload = function() {
        document.getElementById('profilePreview').src = reader.result;
    };
    reader.readAsDataURL(event.target.files[0]);
}
</script>

</body>
</html>