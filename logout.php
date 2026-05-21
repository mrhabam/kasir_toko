<?php
require_once 'config.php';

// Hapus semua session
 $_SESSION = [];
session_destroy();

// Redirect ke login
header("Location: login.php");
exit();
?>