<?php
session_start();

// ----------------------------------------------------
// Redirect to login if no session
// ----------------------------------------------------
if (!isset($_SESSION['user_id'])) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

$conn = new mysqli('localhost', 'root', '', 'bahaba');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$viewer_id = $_SESSION['user_id'];
$uid = intval($_GET['id'] ?? 0);

// ----------------------------------------------------
// Fetch profile info
// ----------------------------------------------------
$stmt = $conn->prepare("SELECT nickname, profile_pic FROM users WHERE id = ?");
$stmt->bind_param("i", $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) die("User not found.");

$nickname = $user['nickname'] ?: "User";
$pfp = $user['profile_pic'] ?: "default_pfp.png";


if (isset($_GET['vote'], $_GET['post_id'])) {
    $post_id = (int)$_GET['post_id'];
    $vote_type = ($_GET['vote'] === 'up') ? 1 : -1;

    // Check existing vote
    $check = $conn->prepare("SELECT vote_type FROM post_votes WHERE user_id=? AND post_id=?");
    $check->bind_param("ii", $viewer_id, $post_id);
    $check->execute();
    $vote = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$vote) {
        // First time voting
        $stmt = $conn->prepare("UPDATE posts SET votes = votes + ? WHERE id=?");
        $stmt->bind_param("ii", $vote_type, $post_id);
        $stmt->execute();
        $stmt->close();

        $insert = $conn->prepare("INSERT INTO post_votes (user_id, post_id, vote_type) VALUES (?, ?, ?)");
        $insert->bind_param("iii", $viewer_id, $post_id, $vote_type);
        $insert->execute();
        $insert->close();

    } elseif ($vote['vote_type'] === $vote_type) {
        // Undo vote
        $stmt = $conn->prepare("UPDATE posts SET votes = votes - ? WHERE id=?");
        $stmt->bind_param("ii", $vote_type, $post_id);
        $stmt->execute();
        $stmt->close();

        $del = $conn->prepare("DELETE FROM post_votes WHERE user_id=? AND post_id=?");
        $del->bind_param("ii", $viewer_id, $post_id);
        $del->execute();
        $del->close();
    } else {
        // Change vote
        $change = $vote_type * 2;
        $stmt = $conn->prepare("UPDATE posts SET votes = votes + ? WHERE id=?");
        $stmt->bind_param("ii", $change, $post_id);
        $stmt->execute();
        $stmt->close();

        $update = $conn->prepare("UPDATE post_votes SET vote_type=? WHERE user_id=? AND post_id=?");
        $update->bind_param("iii", $vote_type, $viewer_id, $post_id);
        $update->execute();
        $update->close();
    }

    header("Location: user.php?id=$uid");
    exit();
}


// ----------------------------------------------------
// FETCH POSTS OF USER
// ----------------------------------------------------
$stmt = $conn->prepare("SELECT * FROM posts WHERE user_id=? AND archived=0 ORDER BY created_at DESC");
$stmt->bind_param("i", $uid);
$stmt->execute();
$posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($nickname) ?>'s Profile</title>
<link rel="stylesheet" href="usercs.css">
</head>
<body>

<div class="sidebar">
    <h2>Baha Ba</h2>
    <a href="index.php">Home</a>
    <a href="profile.php">Profile</a>
    <a href="#">About</a>
    <a href="logout.php">Logout</a>
</div>

<div class="main">

    <div class="profile-header">
        <img src="<?= $pfp ?>" class="profile-picture">
        <h1><?= htmlspecialchars($nickname) ?></h1>
        <p>Public Profile</p>
    </div>

    <div class="profile-posts-title"><?= htmlspecialchars($nickname) ?>'s Posts</div>

    <?php if (count($posts) === 0): ?>
        <p>No posts yet.</p>
    <?php endif; ?>

    <?php foreach ($posts as $p): ?>

        <?php
            // Check vote status
            $vote_check = $conn->prepare("SELECT vote_type FROM post_votes WHERE user_id=? AND post_id=?");
            $vote_check->bind_param("ii", $viewer_id, $p['id']);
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
                <img src="<?= htmlspecialchars($p['image']) ?>">
            <?php endif; ?>

            <br>

            <span class="badge" style="background-color: <?= $p['approved'] ? '#2ecc71' : '#e67e22'; ?>">
                <?= $p['approved'] ? "Approved" : "Pending Approval" ?>
            </span>

            <br><br>

            <a href="user.php?id=<?= $uid ?>&vote=up&post_id=<?= $p['id'] ?>"
               class="vote-btn"
               style="color: <?= $up_active ? 'orange' : '#777'; ?>">⬆</a>

            <?= $p['votes'] ?>

            <a href="user.php?id=<?= $uid ?>&vote=down&post_id=<?= $p['id'] ?>"
               class="vote-btn"
               style="color: <?= $down_active ? 'blue' : '#777'; ?>">⬇</a>

        </div>

    <?php endforeach; ?>

</div>

</body>
</html>
