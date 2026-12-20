<?php
$host = "fdb1029.awardspace.net";
$username = "4809792_krafborneo";
$password = "TMN3223_Project4436";
$database = "4809792_krafborneo";

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    die("Database connection failed.");
}
?>
