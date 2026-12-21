<?php
header('Content-Type: text/html; charset=utf-8');
echo '<html><head><meta charset="utf-8"><title>Диагностика базы</title></head>';
echo '<body style="font-family:monospace;font-size:13px">';

try {
    $pdo = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '123456789', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die('Ошибка подключения к базе: ' . htmlspecialchars($e->getMessage()));
}

$pdo->exec('SET NAMES utf8mb4');

// Находим базу проекта: ту, где есть таблица users
$dbs = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
$skip = ['information_schema','mysql','performance_schema','sys','phpmyadmin'];
$proj = null;
foreach ($dbs as $d) {
    if (in_array($d, $skip, true)) continue;
    $has = $pdo->query('SHOW TABLES FROM `' . str_replace('`','',$d) . '` LIKE "users"')->fetch();
    if ($has) { $proj = $d; break; }
}

if (!$proj) {
    die('<h3>Не нашёл базу проекта — таблица users не найдена ни в одной базе.</h3></body></html>');
}

echo '<h3>База проекта: ' . htmlspecialchars($proj) . '</h3>';

foreach (['users','tasks','submissions','views'] as $t) {
    echo '<h4>Таблица ' . $t . '</h4><pre>';
    try {
        $rows = $pdo->query('DESCRIBE `' . $proj . '`.`' . $t . '`')->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { echo 'таблицы нет'; }
        foreach ($rows as $r) {
            echo $r['Field'] . ' | ' . $r['Type'] . ' | Null=' . $r['Null'] . ' | Default=' . var_export($r['Default'], true) . "\n";
        }
    } catch (PDOException $e) {
        echo 'Ошибка: ' . htmlspecialchars($e->getMessage());
    }
    echo '</pre>';
}

foreach (['tasks','submissions'] as $t) {
    echo '<h4>Данные ' . $t . ' (последние 10 строк)</h4><pre>';
    try {
        $rows = $pdo->query('SELECT * FROM `' . $proj . '`.`' . $t . '` ORDER BY 1 DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { echo 'строк нет'; }
        foreach ($rows as $r) {
            echo htmlspecialchars(json_encode($r, JSON_UNESCAPED_UNICODE)) . "\n";
        }
    } catch (PDOException $e) {
        echo 'Ошибка: ' . htmlspecialchars($e->getMessage());
    }
    echo '</pre>';
}

echo '<h4>Статусы заданий</h4><pre>';
try {
    foreach ($pdo->query('SELECT status, COUNT(*) FROM `' . $proj . '`.`tasks` GROUP BY status') as $r) {
        echo htmlspecialchars(print_r($r, true)) . "\n";
    }
} catch (PDOException $e) {
    echo 'Ошибка: ' . htmlspecialchars($e->getMessage());
}
echo '</pre></body></html>';