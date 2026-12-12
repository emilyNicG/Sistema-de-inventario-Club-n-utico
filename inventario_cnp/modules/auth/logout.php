<?php
// modules/auth/logout.php
require_once __DIR__ . '/../../config/config.php';

session_unset();
session_destroy();
header('Location: ' . BASE_URL . '/modules/auth/login.php');
exit;
