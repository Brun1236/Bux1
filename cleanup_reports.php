<?php
header('Content-Type: text/html; charset=utf-8');
echo '<html><head><meta charset="utf-8"><title>Уборка выполненных отчётов</title></head>';
echo '<body style="font-family:monospace;font-size:13px">';

try {
    $pdo = new PDO('mysql:host=localhost;charset=utf8mb4;dbname=bux', 'root', '123456789', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die('Ошибка подключения: ' . htmlspecialchars($e->getMessage()));
}

if (!function_exists('scr_url')) { function scr_url($n) { return preg_replace('#^(uploads/)+#', 'uploads/', (string)$n); } }

$keep = max(0, intval(setting($pdo, 'report_keep_days', 7)));
if ($keep == 0) {
    echo '<p>Хранение настроено «вечно» — удалять нечего.</p>';
} else {
    $pdo->beginTransaction();
    // блокируем строки, чтобы не снести отчёт, который одобряют прямо сейчас
    $st = $pdo->prepare("SELECT id, screenshot FROM submissions WHERE status = 'approved' AND created < DATE_SUB(NOW(), INTERVAL ? DAY) FOR UPDATE");
    $st->execute(array($keep));
    $rows = $st->fetchAll();

    $deletedFiles = 0;
    foreach ($rows as $r) {
        if ((string)$r['screenshot'] !== '') {
            $path = __DIR__ . '/' . scr_url($r['screenshot']);
            if (is_file($path)) { @unlink($path); $deletedFiles++; }
        }
    }
    $st = $pdo->prepare("DELETE FROM submissions WHERE status = 'approved' AND created < DATE_SUB(NOW(), INTERVAL ? DAY)");
    $st->execute(array($keep));
    $deleted = $st->rowCount();
    $pdo->commit();

    echo '<p><b>Готово.</b> Удалено отчётов: ' . intval($deleted) . ', скриншотов: ' . intval($deletedFiles) . '. Хранение: ' . intval($keep) . ' дн.</p>';
}
echo '</body></html>';
