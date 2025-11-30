<?php
session_start();
$conn = new mysqli('localhost', 'root', '', 'bahaba');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Determine the current view: 'active' (default) or 'archived'
$view = $_GET['view'] ?? 'active'; // Default view is 'active'

// ---------------------
// Handle Voting
// ---------------------
if (isset($_GET['vote'], $_GET['id'])) {
    $post_id = (int)$_GET['id'];
    $vote_type = ($_GET['vote'] === 'up') ? 1 : -1;

    $check = $conn->prepare("SELECT vote_type FROM post_votes WHERE user_id=? AND post_id=?");
    $check->bind_param("ii", $user_id, $post_id);
    $check->execute();
    $vote = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$vote) {
        $stmt = $conn->prepare("UPDATE posts SET votes = votes + ? WHERE id=?");
        $stmt->bind_param("ii", $vote_type, $post_id);
        $stmt->execute();
        $stmt->close();

        $insert = $conn->prepare("INSERT INTO post_votes (user_id, post_id, vote_type) VALUES (?, ?, ?)");
        $insert->bind_param("iii", $user_id, $post_id, $vote_type);
        $insert->execute();
        $insert->close();
    } elseif ($vote['vote_type'] === $vote_type) {
        // Remove vote
        $stmt = $conn->prepare("UPDATE posts SET votes = votes - ? WHERE id=?");
        $stmt->bind_param("ii", $vote_type, $post_id);
        $stmt->execute();
        $stmt->close();

        $del = $conn->prepare("DELETE FROM post_votes WHERE user_id=? AND post_id=?");
        $del->bind_param("ii", $user_id, $post_id);
        $del->execute();
        $del->close();
    } else {
        // Switch vote
        $change = $vote_type * 2;
        $stmt = $conn->prepare("UPDATE posts SET votes = votes + ? WHERE id=?");
        $stmt->bind_param("ii", $change, $post_id);
        $stmt->execute();
        $stmt->close();

        $update = $conn->prepare("UPDATE post_votes SET vote_type=? WHERE user_id=? AND post_id=?");
        $update->bind_param("iii", $vote_type, $user_id, $post_id);
        $update->execute();
        $update->close();
    }
    // Redirect back to the correct view after voting
    header("Location: profile.php?view=" . $view); 
    exit();
}

// ---------------------
// Handle Archiving/Deleting
// ---------------------
if (isset($_GET['delete'])) {
    $post_id = (int)$_GET['delete'];

    // Check if the post belongs to the current user (important for security)
    $check_owner = $conn->prepare("SELECT id FROM posts WHERE id=? AND user_id=?");
    $check_owner->bind_param("ii", $post_id, $user_id);
    $check_owner->execute();
    
    // Only archive if the post belongs to the user
    if ($check_owner->get_result()->num_rows > 0) {
        // Set the 'archived' column to 1
        $archive_stmt = $conn->prepare("UPDATE posts SET archived=1 WHERE id=? AND user_id=?");
        $archive_stmt->bind_param("ii", $post_id, $user_id);
        $archive_stmt->execute();
        $archive_stmt->close();
    }
    $check_owner->close();

    // Redirect to the profile page to refresh the list (will default to active view)
    header("Location: profile.php");
    exit();
}

// ---------------------
// Handle Unarchiving (New feature)
// ---------------------
if (isset($_GET['unarchive'])) {
    $post_id = (int)$_GET['unarchive'];

    // Check if the post belongs to the current user (important for security)
    $check_owner = $conn->prepare("SELECT id FROM posts WHERE id=? AND user_id=?");
    $check_owner->bind_param("ii", $post_id, $user_id);
    $check_owner->execute();
    
    // Only unarchive if the post belongs to the user
    if ($check_owner->get_result()->num_rows > 0) {
        // Set the 'archived' column back to 0
        $unarchive_stmt = $conn->prepare("UPDATE posts SET archived=0 WHERE id=? AND user_id=?");
        $unarchive_stmt->bind_param("ii", $post_id, $user_id);
        $unarchive_stmt->execute();
        $unarchive_stmt->close();
    }
    $check_owner->close();

    // Redirect back to the archived posts view
    header("Location: profile.php?view=archived");
    exit();
}

// ---------------------
// Fetch user info
// ---------------------
$stmt = $conn->prepare("SELECT nickname, profile_pic FROM users WHERE id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$userResult = $stmt->get_result();
$user = $userResult->fetch_assoc();
$stmt->close();

$nickname = $user['nickname'] ?? "User";
$profile_pic = $user['profile_pic'] ?: "default_pfp.png";

// ---------------------
// Fetch user posts (Updated based on $view)
// ---------------------
$archived_status = ($view === 'archived') ? 1 : 0;
$stmt = $conn->prepare("SELECT * FROM posts WHERE user_id=? AND archived=? ORDER BY created_at DESC");
$stmt->bind_param("ii", $user_id, $archived_status);
$stmt->execute();
$posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>My Profile</title>
<link rel="stylesheet" href="profilecs.css">
</head>
<body>
<div class="sidebar">
    <h2>Baha Ba</h2>
    <a href="index.php">Home</a>
    <a href="profile.php"><strong>Profile</strong></a>
    <a href="edit_profile.php">Edit Profile</a>
    <a href="logout.php">Logout</a>
</div>

<div class="main">
    <div class="profile-header">
        <img src="<?= $profile_pic ?>" class="profile-picture">
        <h1><?= htmlspecialchars($nickname) ?></h1>
    </div>

    <div class="posts-nav">
        <a href="profile.php?view=active" class="post-tab <?= $view === 'active' ? 'active-tab' : '' ?>">Active Posts</a>
        <a href="profile.php?view=archived" class="post-tab <?= $view === 'archived' ? 'active-tab' : '' ?>">Archived Posts</a>
    </div>
    <div class="profile-posts-title">
        <h3><?= $view === 'archived' ? 'Archived Posts' : 'Your Active Posts' ?></h3>
    </div>

    <?php if (count($posts) === 0): ?>
        <p>You have no <?= $view === 'archived' ? 'archived' : 'active' ?> posts.</p>
    <?php endif; ?>

    <?php foreach ($posts as $p):
        $vote_check = $conn->prepare("SELECT vote_type FROM post_votes WHERE user_id=? AND post_id=?");
        $vote_check->bind_param("ii", $user_id, $p['id']);
        $vote_check->execute();
        $vote = $vote_check->get_result()->fetch_assoc();
        $vote_check->close();
        $up_active = ($vote && $vote['vote_type'] == 1);
        $down_active = ($vote && $vote['vote_type'] == -1);
    ?>
        <div class="feed-card profile-card">
            <h3><?= htmlspecialchars($p['barangay']) ?></h3>
            <p><?= htmlspecialchars($p['description']) ?></p>
            <?php if ($p['image']): ?>
                <img src="<?= $p['image'] ?>" class="post-image">
            <?php endif; ?>
            <br>
            <span>Votes: <?= $p['votes'] ?></span>
            <br><br>

            <?php if ($view === 'active'): ?>
                <a href="profile.php?delete=<?= $p['id'] ?>" onclick="return confirm('Archive this post?');" class="delete-btn">🗑 Archive</a>
            <?php else: ?>
                <a href="profile.php?unarchive=<?= $p['id'] ?>" onclick="return confirm('Unarchive this post?');" class="unarchive-btn">📦 Unarchive</a>
            <?php endif; ?>
            <br><br>

            <a href="?vote=up&id=<?= $p['id'] ?>&view=<?= $view ?>" class="vote-btn" style="color: <?= $up_active ? 'orange' : '#777'; ?>">⬆</a>
            <?= $p['votes'] ?>
            <a href="?vote=down&id=<?= $p['id'] ?>&view=<?= $view ?>" class="vote-btn" style="color: <?= $down_active ? 'blue' : '#777'; ?>">⬇</a>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>