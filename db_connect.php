<?php
/*
 * RouteWise - InfinityFree database connection
 *
 * Before uploading:
 * 1. Replace the password placeholder below with your InfinityFree MySQL password.
 * 2. Upload this file to the website's htdocs directory as db_connect.php.
 * 3. Keep your local XAMPP db_connect.php unchanged as a backup.
 */

$host = "localhost";  // change it to your values
$user = "student"; //change it to your values
$password = "root"; // change it to your values
$database = "routewise"; // change it to your values

$conn = mysqli_connect($host, $user, $password, $database);

if (!$conn) {
    // Avoid exposing database credentials or server details to website visitors.
    error_log("RouteWise database connection failed: " . mysqli_connect_error());
    http_response_code(500);
    die("The website is temporarily unable to connect to its database. Please try again later.");
}

if (!mysqli_set_charset($conn, "utf8mb4")) {
    error_log("RouteWise could not set the database character set: " . mysqli_error($conn));
}
?>
