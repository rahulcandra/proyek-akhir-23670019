<?php
// Pengganti .htaccess bila memakai server bawaan PHP:  php -S localhost:8000 router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/') { header('Location: /client/'); return true; }
if (preg_match('#^/(client|docs)(/|$)#', $path)) return false;   // file statis
$_SERVER['SCRIPT_NAME'] = '/server/index.php';
require __DIR__ . '/server/index.php';
return true;
