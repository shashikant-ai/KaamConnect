
<?php

$conn = mysqli_connect(
    "127.0.0.1",
    "kaam_user",
    "KaamConnect@123",
    "kaamconnect_db",
    3306
);

if (!$conn) {
    die("Connection Failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

?>