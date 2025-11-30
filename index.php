<?php
session_start();

// ----------------------------------------------------
// Prevent browser from caching pages
// ----------------------------------------------------
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Redirect to login if session is gone
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// ----------------------------------------------------
// Database Connection (Improved Error Handling)
// ----------------------------------------------------
$conn = new mysqli('localhost', 'root', '', 'bahaba');
if ($conn->connect_error) {
    error_log("Database Connection Failed: " . $conn->connect_error);
    die("A critical server error has occurred. Please try again later.");
}

$user_id = $_SESSION['user_id'];

/* ----------------------------------------------------
    POST UPLOAD (File Security Check Added)
---------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    $barangay = $_POST['barangay'] ?? '';
    $desc = $_POST['description'] ?? '';
    $image = '';

    // Image upload handling
    if (!empty($_FILES['image']['name'])) {
        $allowed = ['image/png', 'image/jpeg', 'image/gif']; // Added .gif for completeness
        $file_type = $_FILES['image']['type'];

        if (in_array($file_type, $allowed)) {
            $upload_dir = 'uploads';
            if (!is_dir($upload_dir)) {
                // Creates directory if it doesn't exist.
                mkdir($upload_dir, 0755, true);
                
                // IMPORTANT: Create a .htaccess file inside 'uploads' to prevent script execution
                // This is a crucial security step.
                $htaccess_content = "<Files *.php>\n  Deny from all\n</Files>\nAddType text/plain .php .php5 .phtml .html .htm .js .css";
                file_put_contents($upload_dir . '/.htaccess', $htaccess_content);
            }
            
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $new_name = $upload_dir . '/' . time() . "_" . rand(1000, 9999) . "." . $file_ext;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $new_name)) {
                $image = $new_name;
            }
        } else {
             // Handle case where file type is not allowed (optional: set an error message)
        }
    }

    $stmt = $conn->prepare("INSERT INTO posts (barangay, description, image, votes, created_at, user_id, archived, approved)
                             VALUES (?, ?, ?, 0, NOW(), ?, 0, 0)");
    $stmt->bind_param("sssi", $barangay, $desc, $image, $user_id);
    $stmt->execute();
    $stmt->close();

    header("Location: index.php");
    exit();
}

/* ----------------------------------------------------
    VOTING
---------------------------------------------------- */
if (isset($_GET['vote'], $_GET['id'])) {
    $post_id = (int)$_GET['id'];
    $vote_type = ($_GET['vote'] === 'up') ? 1 : -1;

    // 1. Check existing vote
    $check = $conn->prepare("SELECT vote_type FROM post_votes WHERE user_id=? AND post_id=?");
    $check->bind_param("ii", $user_id, $post_id);
    $check->execute();
    $vote = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$vote) {
        // New vote
        $stmt = $conn->prepare("UPDATE posts SET votes = votes + ? WHERE id=?");
        $stmt->bind_param("ii", $vote_type, $post_id);
        $stmt->execute();
        $stmt->close();

        $insert = $conn->prepare("INSERT INTO post_votes (user_id, post_id, vote_type) VALUES (?, ?, ?)");
        $insert->bind_param("iii", $user_id, $post_id, $vote_type);
        $insert->execute();
        $insert->close();
    } elseif ((int)$vote['vote_type'] === $vote_type) {
        // Unvote (same vote type clicked again)
        $stmt = $conn->prepare("UPDATE posts SET votes = votes - ? WHERE id=?");
        // Use the absolute value of vote_type for subtraction to ensure votes are removed correctly
        $unvote_amount = ($vote_type > 0) ? 1 : -1;
        $stmt->bind_param("ii", $unvote_amount, $post_id);
        $stmt->execute();
        $stmt->close();

        $del = $conn->prepare("DELETE FROM post_votes WHERE user_id=? AND post_id=?");
        $del->bind_param("ii", $user_id, $post_id);
        $del->execute();
        $del->close();
    } else {
        // Change vote (up to down, or vice versa)
        $change = $vote_type * 2; // e.g., if changing from -1 to 1, change is 2. If 1 to -1, change is -2.
        $stmt = $conn->prepare("UPDATE posts SET votes = votes + ? WHERE id=?");
        $stmt->bind_param("ii", $change, $post_id);
        $stmt->execute();
        $stmt->close();

        $update = $conn->prepare("UPDATE post_votes SET vote_type=? WHERE user_id=? AND post_id=?");
        $update->bind_param("iii", $vote_type, $user_id, $post_id);
        $update->execute();
        $update->close();
    }

    header("Location: index.php");
    exit();
}

/* ----------------------------------------------------
    DISPLAY POSTS (Reading Data)
---------------------------------------------------- */
$filter = $_GET['filter'] ?? '';

$sql = "
    SELECT posts.*, users.nickname, users.profile_pic 
    FROM posts 
    JOIN users ON posts.user_id = users.id
    WHERE posts.archived = 0
";

if ($filter !== '') $sql .= " AND posts.barangay = ?";
$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if ($filter !== '') {
    $stmt->bind_param("s", $filter);
}
$stmt->execute();
$result = $stmt->get_result();
$posts = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Close the main connection after all data is fetched
$conn->close(); 
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Baha Ba</title>
    <link rel="stylesheet" href="indexcs.css">
    <script>
        // Use server-side session check instead of overly aggressive JS history manipulation
        window.history.replaceState(null, null, window.location.href);
    </script>
</head>
<body>

<div class="sidebar">
    <h2>Baha Ba</h2>
    <a href="index.php">Home</a>
    <a href="profile.php">Profile</a>
    <a href="#">About</a>
    <a href="logout.php">Logout</a>
    <button class="post-box-btn" onclick="openPost()">Post Update</button>
</div>

<div class="main">

        <div id="postOverlay" style="display:none;">
        <div id="postBox">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload">

                <label>Barangay:</label><br>
                <select name="barangay" required>
                    <option value="Baclaran">Baclaran</option>
                    <option value="BF Homes">BF Homes</option>
                    <option value="Don Bosco">Don Bosco</option>
                    <option value="Don Galo">Don Galo</option>
                    <option value="La Huerta">La Huerta</option>
                    <option value="Marcelo Green">Marcelo Green</option>
                    <option value="Merville">Merville</option>
                    <option value="Moonwalk">Moonwalk</option>
                    <option value="San Antonio">San Antonio</option>
                    <option value="San Dionisio">San Dionisio</option>
                    <option value="San Isidro">San Isidro</option>
                    <option value="San Martin de Porres">San Martin de Porres</option>
                    <option value="Santo Nino">Santo Nino</option>
                    <option value="Sun Valley">Sun Valley</option>
                    <option value="Tambo">Tambo</option>
                    <option value="Vitalez">Vitalez</option>
                </select><br><br>

                <label>Description:</label><br>
                <textarea name="description" rows="4" required></textarea><br><br>

                <label>Image:</label><br>
                <input type="file" name="image" accept="image/*"><br><br>

                <button type="button" onclick="closePost()">Close</button>
                <button type="submit">Upload</button>
            </form>
        </div>
    </div>

        <div id="filterPanel">
        <h3>Filter</h3>
        
        <a href="index.php" class="filter-link <?= empty($_GET['filter']) ? 'filter-active' : '' ?>">Show All</a>
        
        <?php 
        $barangays = ["Baclaran","BF Homes","Don Bosco","Don Galo","La Huerta","Marcelo Green",
            "Merville","Moonwalk","San Antonio","San Dionisio","San Isidro","San Martin de Porres",
            "Santo Niño","Sun Valley","Tambo", "Vitalez"
        ];          
        $max_visible = 5; // Set the maximum number of visible filters

        // 1. Display the first 5 filters
        for ($i = 0; $i < count($barangays) && $i < $max_visible; $i++):
            $b = $barangays[$i];
        ?>
            <a href="?filter=<?= urlencode($b) ?>" 
                class="filter-link <?= (($_GET['filter'] ?? '') == $b) ? 'filter-active' : '' ?>">
                <?= $b ?>
            </a>
        <?php endfor; ?>

                <div id="moreFilters" style="display:none;">
            <?php 
            // Display the remaining filters
            for ($i = $max_visible; $i < count($barangays); $i++):
                $b = $barangays[$i];
            ?>
                <a href="?filter=<?= urlencode($b) ?>" 
                    class="filter-link <?= (($_GET['filter'] ?? '') == $b) ? 'filter-active' : '' ?>">
                    <?= $b ?>
                </a>
            <?php endfor; ?>
        </div>

                <?php if (count($barangays) > $max_visible): ?>
            <a href="javascript:void(0)" onclick="toggleFilters(this)" class="show-more-btn">
                Show More...
            </a>
        <?php endif; ?>
    </div>

        <div id="feed">
        <?php foreach ($posts as $p): ?>

            <?php
                $pfp = $p['profile_pic'] ?: "default_pfp.png";
                $nickname = $p['nickname'] ?: "User";
                            
                $temp_conn = new mysqli('localhost', 'root', '', 'bahaba');
                if (!$temp_conn->connect_error) {
                    $vote_check = $temp_conn->prepare("SELECT vote_type FROM post_votes WHERE user_id=? AND post_id=?");
                    $vote_check->bind_param("ii", $user_id, $p['id']);
                    $vote_check->execute();
                    $vote = $vote_check->get_result()->fetch_assoc();
                    $vote_check->close();
                    $temp_conn->close();
                } else {
                    $vote = null;
                }

                $up_active = ($vote && (int)$vote['vote_type'] === 1);
                $down_active = ($vote && (int)$vote['vote_type'] === -1);
            ?>

            <div class="feed-card">
                <div class="post-header">
                    <?php
                        // Correctly set profile link
                        $profile_link = ($p['user_id'] == $user_id)
                            ? "profile.php"
                            : "user.php?id=" . $p['user_id'];
                    ?>
                    <a href="<?= $profile_link ?>">
                        <img src="<?= htmlspecialchars($pfp) ?>" class="post-pfp">
                    </a>
                    <a href="<?= $profile_link ?>" class="username-link">
                        <?= htmlspecialchars($nickname) ?>
                    </a>
                </div>

                <h3><?= htmlspecialchars($p['barangay']) ?></h3>
                <p><?= htmlspecialchars($p['description']) ?></p>

                <?php if ($p['image']): ?>
                    <img src="<?= htmlspecialchars($p['image']) ?>" class="main-post-image" onclick="openImageModal(this)">
                <?php endif; ?>

                <br>

                <span class="badge" style="background-color: <?= $p['approved'] ? '#2ecc71' : '#e67e22' ?>">
                    <?= $p['approved'] ? 'Approved' : 'Pending Approval' ?>
                </span>

                <br><br>

                <a href="?vote=up&id=<?= $p['id'] ?>" class="vote-btn" style="color: <?= $up_active ? 'orange' : '#777'; ?>">⬆</a>
                <?= $p['votes'] ?>
                <a href="?vote=down&id=<?= $p['id'] ?>" class="vote-btn" style="color: <?= $down_active ? 'blue' : '#777'; ?>">⬇</a>
            </div>

        <?php endforeach; ?>
    </div>
    <div id="imageModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; 
     background: rgba(0,0,0,0.8); justify-content:center; align-items:center; z-index:2000; padding:20px;">
    <span onclick="closeImageModal()" 
           style="position:absolute; top:20px; right:30px; font-size:36px; color:white; cursor:pointer;">&times;</span>
    <img id="modalImg" src="" style="max-width:90%; max-height:90%; border-radius:12px; box-shadow:0 8px 30px rgba(0,0,0,0.7);">
</div>

</div>

<script>
function openPost() { document.getElementById("postOverlay").style.display = "block"; }
function closePost() { document.getElementById("postOverlay").style.display = "none"; }

document.addEventListener("keydown", function(e) {
    if (e.key === "Escape") closePost();
});

function openImageModal(img) {
    document.getElementById('modalImg').src = img.src;
    document.getElementById('imageModal').style.display = 'flex';
}

function closeImageModal() {
    document.getElementById('imageModal').style.display = 'none';
}

function toggleFilters(button) {
    const moreFilters = document.getElementById('moreFilters');
    
    if (moreFilters.style.display === 'none') {
        moreFilters.style.display = 'block';
        button.textContent = 'Show Less';
    } else {
        moreFilters.style.display = 'none';
        button.textContent = 'Show More...';
    }
}
</script>

</body>
</html>