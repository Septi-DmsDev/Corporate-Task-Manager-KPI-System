<?php
// config/database.php

$host = 'localhost';
$db_name = 'tasks_maneger';
$username = 'root';     // Sesuaikan dengan user local Anda
$password = '';         // Sesuaikan password local Anda

try {
    $conn = new PDO("mysql:host=$host;dbname=$db_name", $username, $password);
    
    // Set error mode ke Exception agar mudah debugging
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Set default fetch mode ke Associative Array
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
} catch(PDOException $e) {
    // Jika koneksi gagal, stop script dan tampilkan pesan
    die("Connection Error: " . $e->getMessage());
}
?>