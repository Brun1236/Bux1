<?php
header('Content-Type: text/html; charset=utf-8');
echo '<html><head><meta charset="utf-8"><title>Починка колонки day</title></head><body>';

try {
    $pdo = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '123456789', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die('Ошибка подключения к базе: ' . htmlspecialchars($e->getMessage()));
}

// Ищем ВСЕ строгие колонки day (NOT NULL без значения по умолчанию) во всех базах
$cols = $pdo->query(
    "SELECT TABLE_SCHEMA, TABLE_NAME, COLUMN_TYPE
     FROM information_schema.COLUMNS
     WHERE COLUMN_NAME = 'day'
       AND IS_NULLABLE = 'NO'
       AND COLUMN_DEFAULT IS NULL"
)->fetchAll(PDO::FETCH_ASSOC);

$skip = ['information_schema', 'mysql', 'performance_schema', 'sys'];
$fixed = [];
$failed = [];

foreach ($cols as $c) {
    if (in_array($c['TABLE_SCHEMA'], $skip, true)) {
        continue;
    }
    $table = '`' . str_replace('`', '', $c['TABLE_SCHEMA']) . '`.`' . str_replace('`', '', $c['TABLE_NAME']) . '`';
    $type  = $c['COLUMN_TYPE'];
    try {
        $pdo->exec('ALTER TABLE ' . $table . ' MODIFY `day` ' . $type . ' NULL DEFAULT NULL');
        $fixed[] = $c['TABLE_SCHEMA'] . '.' . $c['TABLE_NAME'];
    } catch (PDOException $e) {
        $failed[] = $c['TABLE_SCHEMA'] . '.' . $c['TABLE_NAME'] . ': ' . $e->getMessage();
    }
}

if ($fixed) {
    echo '<h3>Исправленные таблицы:</h3><ul>';
    foreach ($fixed as $f) {
        echo '<li>' . htmlspecialchars($f) . '</li>';
    }
    echo '</ul><p>Теперь колонка <b>day</b> допускает пустые значения. Файл можно удалить.</p>';
} else {
    echo '<p>Строгих колонок <b>day</b> не найдено — база уже в порядке.</p>';
}

if ($failed) {
    echo '<h3>Не удалось исправить:</h3><ul>';
    foreach ($failed as $f) {
        echo '<li>' . htmlspecialchars($f) . '</li>';
    }
    echo '</ul><p>Пришлите этот список целиком — разберусь.</p>';
}

echo '</body></html>';
