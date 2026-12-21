<?php
header('Content-Type: text/html; charset=utf-8');
echo '<html><head><meta charset="utf-8"><title>Проверка проекта</title></head>';
echo '<body style="font-family:monospace;font-size:13px">';

try {
    $pdo = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '123456789', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die('Ошибка подключения: ' . htmlspecialchars($e->getMessage()));
}

// Находим базу проекта (ту, где есть таблица users)
$dbs = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
$skip = ['information_schema','mysql','performance_schema','sys','phpmyadmin'];
$proj = null;
foreach ($dbs as $d) {
    if (in_array($d, $skip, true)) continue;
    $has = $pdo->query('SHOW TABLES FROM `' . str_replace('`','',$d) . '` LIKE "users"')->fetch();
    if ($has) { $proj = $d; break; }
}
if (!$proj) die('База проекта не найдена');

echo '<h3>База: ' . htmlspecialchars($proj) . '</h3>';

// 1. Применился ли UPDATE: смотрим ключевые колонки всех заданий
echo '<h3>1. Текущее состояние tasks</h3><pre>';
try {
    foreach ($pdo->query('SELECT id, owner_id, user_id, price, budget, status, created, created_at FROM `' . $proj . '`.`tasks` ORDER BY id') as $r) {
        echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
    }
} catch (PDOException $e) {
    echo 'Ошибка: ' . htmlspecialchars($e->getMessage()) . "\n";
}
echo '</pre>';

// 2. Все SQL-запросы к tasks/submissions в файлах проекта
echo '<h3>2. SQL-запросы в файлах проекта (tasks / submissions)</h3><pre>';
$dir = __DIR__;
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($rii as $f) {
    if ($f->getExtension() !== 'php') continue;
    if (strtolower($f->getBasename()) === strtolower(basename(__FILE__))) continue;
    $n = 0;
    $lines = @file($f->getPathname());
    if (!$lines) continue;
    foreach ($lines as $i => $line) {
        if (preg_match('/(FROM|INTO|UPDATE)\s+`?[a-z_]*`?(tasks|submissions)\b/i', $line)) {
            echo htmlspecialchars($f->getBasename() . ':' . ($i + 1) . ': ' . trim($line)) . "\n";
            $n++;
            if ($n >= 12) { echo '... (дальше обрезано)' . "\n"; break; }
        }
    }
}
echo '</pre>';

echo '<p>Пришлите весь вывод этой страницы.</p>';
echo '</body></html>';
