<?php
// Set session cookie to expire when browser closes
session_set_cookie_params(0); 
session_start();

// --- 🛑 CRITICAL AUTHENTICATION CHECK 🛑 ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if ((int)($_SESSION['is_admin'] ?? 0) !== 1) {
    header("Location: index.php"); // 👈 IMPORTANT
    exit();
}

// --- --------------------------------- ---

$conn = new mysqli('localhost', 'root', '', 'bahaba');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// CURRENT PAGE
$page = isset($_GET['page']) ? $_GET['page'] : "posts";
$view_archived = isset($_GET['view']) && $_GET['view'] === 'archived';

/* ---------------------------- POST ACTIONS ---------------------------- */

if (isset($_GET['approve_post'])) {
    $id = intval($_GET['approve_post']);
    $stmt = $conn->prepare("UPDATE posts SET approved = 1 WHERE id = ?");
    if ($stmt) { $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close(); }
    header("Location: admin.php?page=posts");
    exit();
}

if (isset($_GET['cancel_approval'])) {
    $id = intval($_GET['cancel_approval']);
    $stmt = $conn->prepare("UPDATE posts SET approved = 0 WHERE id = ?");
    if ($stmt) { $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close(); }
    header("Location: admin.php?page=posts");
    exit();
}

if (isset($_GET['delete_post'])) {
    $id = intval($_GET['delete_post']);
    $stmt = $conn->prepare("DELETE FROM posts WHERE id = ?");
    if ($stmt) { $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close(); }
    header("Location: admin.php?page=posts");
    exit();
}

// Archive / Unarchive
if (isset($_GET['archive_post'])) {
    $id = intval($_GET['archive_post']);
    $stmt = $conn->prepare("UPDATE posts SET archived = 1 WHERE id = ?");
    if ($stmt) { $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close(); }
    header("Location: admin.php?page=posts");
    exit();
}

if (isset($_GET['unarchive_post'])) {
    $id = intval($_GET['unarchive_post']);
    $stmt = $conn->prepare("UPDATE posts SET archived = 0 WHERE id = ?");
    if ($stmt) { $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close(); }
    header("Location: admin.php?page=posts&view=archived");
    exit();
}

/* ---------------------------- USER ACTIONS ---------------------------- */

if (isset($_GET['delete_user'])) {
    $id = intval($_GET['delete_user']);
    if ($id == $_SESSION['user_id']) {
        header("Location: admin.php?page=users&error=self_delete");
        exit();
    }
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND is_admin = 0");
    if ($stmt) { $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close(); }
    header("Location: admin.php?page=users");
    exit();
}

/* ---------------------------- FETCH DATA ---------------------------- */

if ($page === "posts") {
    if ($view_archived) {
        $posts = $conn->query("
            SELECT p.*, u.username 
            FROM posts p
            JOIN users u ON p.user_id = u.id
            WHERE p.archived = 1
            ORDER BY p.id DESC
        ");
    } else {
        $posts = $conn->query("
            SELECT p.*, u.username 
            FROM posts p
            JOIN users u ON p.user_id = u.id
            WHERE p.archived = 0
            ORDER BY p.id DESC
        ");
    }
} elseif ($page === "users") {
    $users = $conn->query("
        SELECT id, username, created_at 
        FROM users 
        WHERE is_admin = 0 
        ORDER BY id DESC
    ");
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Panel</title>
    <link rel="stylesheet" href="admincs.css">
    <script>
        function confirmAction(msg) { return confirm(msg); }
    </script>
    <style>
        .logout-link { color:#ff4a4a; font-weight:bold; padding:10px 15px; display:block; text-decoration:none; border-radius:6px; margin-top:10px; }
        .logout-link:hover { background:#ff4a4a; color:#fff; }
        .status-approved { color: green; font-weight:bold; }
        .status-pending { color: orange; font-weight:bold; }
        .action-btn { margin-right:5px; padding:3px 6px; text-decoration:none; border-radius:4px; }
        .action-btn.approve { background:#4CAF50; color:white; }
        .action-btn.cancel { background:#FFA500; color:white; }
        .action-btn.delete { background:#f44336; color:white; }
        .action-btn.archive { background:#607D8B; color:white; }
        .action-btn.unarchive { background:#2196F3; color:white; }
        .thumb { width: 60px; height: auto; }
    </style>
</head>
<body>

<nav>
    <ul>
        <li><a href="admin.php?page=posts" <?= ($page=="posts" && !$view_archived ? 'style="background:#ff9a44;color:#1b1b25;"' : '') ?>>Posts</a></li>
        <li><a href="admin.php?page=users" <?= ($page=="users" ? 'style="background:#ff9a44;color:#1b1b25;"' : '') ?>>Users</a></li>
        <li><a href="logout.php" class="logout-link">Logout</a></li>
    </ul>
</nav>

<div class="main-content">

<?php if ($page == "posts"): ?>

    <h2>Post Management</h2>
    <p>
        <a href="admin.php?page=posts" <?= !$view_archived ? 'style="font-weight:bold;"' : '' ?>>Active Posts</a> | 
        <a href="admin.php?page=posts&view=archived" <?= $view_archived ? 'style="font-weight:bold;"' : '' ?>>Archived Posts</a>
    </p>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Barangay</th>
                <th>Description</th>
                <th>Image</th>
                <th>Votes</th>
                <th>Created</th>
                <th>User</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php while ($post = $posts->fetch_assoc()): ?>
            <tr>
                <td><?= $post['id'] ?></td>
                <td><?= htmlspecialchars($post['barangay']) ?></td>
                <td><?= htmlspecialchars($post['description']) ?></td>
                <td>
                    <?php if ($post['image']): ?>
                        <img src="<?= htmlspecialchars($post['image']) ?>" class="thumb">
                    <?php else: ?>
                        No image
                    <?php endif; ?>
                </td>
                <td><?= $post['votes'] ?></td>
                <td><?= $post['created_at'] ?></td>
                <td><?= htmlspecialchars($post['username']) ?></td>
                <td>
                    <?php if ($post['approved']): ?>
                        <span class="status-approved">Approved</span>
                    <?php else: ?>
                        <span class="status-pending">Pending</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!$post['approved']): ?>
                        <a class="action-btn approve" 
                            href="admin.php?page=posts&approve_post=<?= $post['id'] ?>" 
                            onclick="return confirmAction('Approve post?')">Approve</a>
                    <?php else: ?>
                        <a class="action-btn cancel" 
                            href="admin.php?page=posts&cancel_approval=<?= $post['id'] ?>" 
                            onclick="return confirmAction('Undo approval?')">Undo</a>
                    <?php endif; ?>

                    <?php if (!$view_archived): ?>
                        <a class="action-btn archive" 
                            href="admin.php?page=posts&archive_post=<?= $post['id'] ?>" 
                            onclick="return confirmAction('Archive post?')">Archive</a>
                    <?php else: ?>
                        <a class="action-btn unarchive" 
                            href="admin.php?page=posts&unarchive_post=<?= $post['id'] ?>" 
                            onclick="return confirmAction('Unarchive post?')">Unarchive</a>
                    <?php endif; ?>

                    <a class="action-btn delete" 
                        href="admin.php?page=posts&delete_post=<?= $post['id'] ?>" 
                        onclick="return confirmAction('Delete post?')">Delete</a>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>

<?php endif; ?>

<?php if ($page == "users"): ?>

    <h2>User Management</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Username</th>
                <th>Created</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php while ($user = $users->fetch_assoc()): ?>
            <tr>
                <td><?= $user['id'] ?></td>
                <td><?= htmlspecialchars($user['username']) ?></td>
                <td><?= $user['created_at'] ?></td>
                <td>
                    <a class="action-btn delete"
                        href="admin.php?page=users&delete_user=<?= $user['id'] ?>"
                        onclick="return confirmAction('Delete this user? Posts remain.')">
                        Delete
                    </a>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>

<?php endif; ?>

</div>
</body>
</html>
