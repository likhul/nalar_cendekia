<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

unset($_SESSION['tentor_id']);
set_flash('success', 'Anda telah berhasil keluar dari Portal Tentor.');
redirect('tentor/login.php');
