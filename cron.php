<?php
// Автоматика: автозачёт отчётов по истечении времени проверки, отмена заданий по истечении времени исполнения.
// Подключается из db.php в самом конце файла, когда $pdo уже создан.
if (!isset($pdo)) { return; }

$mark = __DIR__ . '/uploads/.cron_last';
if (is_file($mark) && time() - (int)file_get_contents($mark) < 300) { return; }
file_put_contents($mark, (string)time());

// 1. Автозачёт: отчёты, которые висят дольше времени проверки задания
$rows = $pdo->query("SELECT s.id, s.task_id, s.user_id, t.price FROM submissions s JOIN tasks t ON t.id = s.task_id WHERE s.status = 'pending' AND t.check_hours > 0 AND s.created <= DATE_SUB(NOW(), INTERVAL t.check_hours HOUR)")->fetchAll();
foreach ($rows as $rep) {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT status FROM submissions WHERE id = ? FOR UPDATE");
        $st->execute(array($rep['id']));
        if ($st->fetchColumn() !== 'pending') { $pdo->rollBack(); continue; }
        $st = $pdo->prepare('UPDATE tasks SET budget = budget - ? WHERE id = ? AND budget >= ?');
        $st->execute(array($rep['price'], $rep['task_id'], $rep['price']));
        if (!$st->rowCount()) { throw new Exception('budget'); }
        $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
        $st->execute(array($rep['price'], $rep['user_id']));
        $st = $pdo->prepare('SELECT ref_by FROM users WHERE id = ?');
        $st->execute(array($rep['user_id']));
        $w = $st->fetch();
        if ($w && intval($w['ref_by']) > 0) {
            $bonus = round(floatval($rep['price']) * 0.2, 2);
            $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
            $st->execute(array($bonus, $w['ref_by']));
        }
        $st = $pdo->prepare("UPDATE submissions SET status = 'approved' WHERE id = ? AND status = 'pending'");
        $st->execute(array($rep['id']));
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}

// 2. Отмена заданий с истёкшим временем исполнения
$pdo->exec("UPDATE tasks SET status = 'cancelled' WHERE status = 'active' AND exec_hours > 0 AND COALESCE(active_at, created) <= DATE_SUB(NOW(), INTERVAL exec_hours HOUR)");