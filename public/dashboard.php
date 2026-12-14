<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';

$user = require_login($pdo);
redirect(home_url($user['role']));