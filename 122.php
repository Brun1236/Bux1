<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$pdo = db();
header('Content-Type: text/plain; charset=utf-8');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
    $row = $pdo->query('SHOW CREATE TABLE `'.$tbl.'`')->fetch(PDO::FETCH_NUM);
    echo $row[1].";\n\n";
}
