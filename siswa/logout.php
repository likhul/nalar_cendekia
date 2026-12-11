<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

unset($_SESSION['siswa_id']);
set_flash('info', 'Anda telah keluar dari Portal Siswa.');
redirect('siswa/login.php');
