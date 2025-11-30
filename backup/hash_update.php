<?php
$conn = mysqli_connect("localhost", "root", "", "baha_ba");

// Get all users
$result = mysqli_query($conn, "SELECT id, password FROM users");

while ($row = mysqli_fetch_assoc($result)) {

    $id = $row['id'];
    $password = $row['password'];

    // detect plain text password (not hashed)
    if (strlen($password) < 50) {

        $hashed = password_hash($password, PASSWORD_DEFAULT);

        mysqli_query($conn, "UPDATE users SET password='$hashed' WHERE id=$id");

        echo "Updated user ID $id<br>";
    }
}

echo "<br>Done!";
?>