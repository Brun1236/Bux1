<?php
require __DIR__.'/header.php';

if (!$me) {
    echo '<div class="card empty">Рекламный кабинет доступен после входа. <a href="login.php">Войти</a></div>';
    require __DIR__.'/footer.php';
    exit;
}

$allowed_types = array(
    'like', 'repost', 'subscribe', 'views', 'social5', 'social15',
    'app_install', 'app_rate', 'app_review',
    'comment_short', 'comment_long',
    'video1', 'video3', 'video6', 'video10', 'video20',
    'act5', 'act10',
);
$max_exec = max(1, intval(setting($pdo, 'max_exec_hours', 24)));
$max_check = max(1, intval(setting($pdo, 'max_check_hours', 24)));
$fee = max(0, floatval(setting($pdo, 'screenshot_fee', 1)));

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_task'])) {
    $edit_id = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $type = isset($_POST['type']) ? $_POST['type'] : '';
    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $descr = isset($_POST['description']) ? trim($_POST['description']) : '';
    $url = isset($_POST['url']) ? trim($_POST['url']) : '';
    $question = isset($_POST['question']) ? trim($_POST['question']) : '';
    $price = round(floatval(str_replace(',', '.', $_POST['price'])), 2);
    $count = max(1, intval($_POST['count']));
    $exec_h = min($max_exec, max(1, intval($_POST['exec_hours'])));
    $check_h = min($max_check, max(1, intval($_POST['check_hours'])));
    $repeat = isset($_POST['repeat_hours']) ? intval($_POST['repeat_hours']) : 0;
    if (!in_array($repeat, array(0, 24, 168), true)) { $repeat = 0; }
    $need_shot = !empty($_POST['need_screenshot']) ? 1 : 0;

    if (!in_array($type, $allowed_types, true)) {
        $err = 'Выберите тип задания.';
    } elseif (mb_strlen($title) < 5 || mb_strlen($title) > 100) {
        $err = 'Название — от 5 до 100 символов.';
    } elseif (mb_strlen($descr) < 10) {
        $err = 'Опишите задание — минимум 10 символов.';
    } elseif ($price < minPriceFor($pdo, $type)) {
        $err = 'Минимальная цена для этого типа — '.number_format(minPriceFor($pdo, $type), 2, '.', ' ').' ₽ за выполнение.';
    } elseif ($count > 1000) {
        $err = 'Не более 1000 выполнений на задание.';
    } else {
        $budget = round($price * $count + ($need_shot ? $fee * $count : 0), 2);
        try {
            $pdo->beginTransaction();
            if ($edit_id) {
                $st = $pdo->prepare("SELECT id FROM tasks WHERE id = ? AND user_id = ? AND status = 'rejected' FOR UPDATE");
                $st->execute(array($edit_id, $me['id']));
                if (!$st->fetch()) { throw new Exception('Задание не найдено или уже не подлежит исправлению.'); }
            }
            $st = $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?');
            $st->execute(array($budget, $me['id'], $budget));
            if (!$st->rowCount()) { throw new Exception('Недостаточно средств на балансе: нужно '.$budget.' ₽.'); }
            if ($edit_id) {
                $st = $pdo->prepare('UPDATE tasks SET type = ?, title = ?, description = ?, url = ?, question = ?, price = ?, budget = ?, status = ?, exec_hours = ?, check_hours = ?, repeat_hours = ?, need_screenshot = ?, reject_reason = ? WHERE id = ?');
                $st->execute(array($type, $title, $descr, $url, $question, $price, $budget, 'pending', $exec_h, $check_h, $repeat, $need_shot, '', $edit_id));
                $msg = 'Задание исправлено и снова отправлено на модерацию. Списано '.$budget.' ₽.';
            } else {
                $st = $pdo->prepare('INSERT INTO tasks (user_id, type, title, description, url, question, price, budget, status, created, exec_hours, check_hours, repeat_hours, need_screenshot) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute(array($me['id'], $type, $title, $descr, $url, $question, $price, $budget, 'pending', date('Y-m-d H:i:s'), $exec_h, $check_h, $repeat, $need_shot));
                $msg = 'Задание отправлено на модерацию. Списано '.$budget.' ₽.';
            }
            $pdo->commit();
            $_SESSION['msg'] = $msg;
            header('Location: advertiser.php');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $err = $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_task'])) {
    $tid = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM tasks WHERE id = ? AND user_id = ? AND status IN ('pending','active','paused','rejected') FOR UPDATE");
        $st->execute(array($tid, $me['id']));
        $t = $st->fetch();
        if (!$t) { throw new Exception('Задание не найдено или уже выполнено.'); }

        // возвращаем остаток бюджета: у активного задания это неизрасходованная часть
        $refund = floatval($t['budget']);
        if ($refund > 0) {
            $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
            $st->execute(array($refund, $me['id']));
        }

        // удаляем файлы скриншотов вместе с отчётами
        $st = $pdo->prepare("SELECT screenshot FROM submissions WHERE task_id = ? AND screenshot <> ''");
        $st->execute(array($tid));
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $shots) {
            foreach (explode(',', $shots) as $sn) {
                $sn = trim($sn);
                if ($sn !== '') {
                    $path = __DIR__.'/'.scr_url($sn);
                    if (is_file($path)) { @unlink($path); }
                }
            }
        }

        $st = $pdo->prepare('DELETE FROM submissions WHERE task_id = ?');
        $st->execute(array($tid));
        $st = $pdo->prepare('DELETE FROM tasks WHERE id = ?');
        $st->execute(array($tid));
        $pdo->commit();
        $_SESSION['msg'] = $refund > 0
            ? 'Задание удалено, остаток бюджета '.$refund.' ₽ возвращён на баланс.'
            : 'Задание удалено.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $_SESSION['err'] = $e->getMessage();
    }
    header('Location: advertiser.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sub_approve'])) {
    $sid = isset($_POST['sub_id']) ? intval($_POST['sub_id']) : 0;
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT s.*, t.price, t.budget, t.user_id AS adv_id FROM submissions s JOIN tasks t ON t.id = s.task_id WHERE s.id = ? AND s.status = ? FOR UPDATE');
        $st->execute(array($sid, 'pending'));
        $sub = $st->fetch();
        if (!$sub || $sub['adv_id'] != $me['id']) { throw new Exception('Отчёт не найден или уже обработан.'); }
        if (floatval($sub['budget']) < floatval($sub['price'])) { throw new Exception('Недостаточно бюджета на задании для выплаты.'); }

        // комиссия сервиса: исполнителю — цена минус процент, разница — доход сервиса
        $percent = servicePercent($pdo);
        $payout = round(floatval($sub['price']) * (100 - $percent) / 100, 2);
        $commission = round(floatval($sub['price']) - $payout, 2);

        $st = $pdo->prepare('UPDATE submissions SET status = ?, payout = ?, commission = ? WHERE id = ?');
        $st->execute(array('approved', $payout, $commission, $sid));
        $st = $pdo->prepare('UPDATE tasks SET budget = budget - ? WHERE id = ?');
        $st->execute(array($sub['price'], $sub['task_id']));
        // бюджет исчерпан — задание само закрывается
        $st = $pdo->prepare("UPDATE tasks SET status = 'completed' WHERE id = ? AND status = 'active' AND budget < ?");
        $st->execute(array($sub['task_id'], $sub['price']));
        $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
        $st->execute(array($payout, $sub['user_id']));
        $pdo->commit();
        $_SESSION['msg'] = 'Отчёт одобрен: исполнителю '.$payout.' ₽, комиссия сервиса '.$commission.' ₽.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $_SESSION['err'] = $e->getMessage();
    }
    header('Location: advertiser.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sub_reject'])) {
    $sid = isset($_POST['sub_id']) ? intval($_POST['sub_id']) : 0;
    $reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';
    if (mb_strlen($reason) < 3) {
        $_SESSION['err'] = 'Укажите причину отказа — минимум 3 символа.';
    } else {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT s.*, t.user_id AS adv_id FROM submissions s JOIN tasks t ON t.id = s.task_id WHERE s.id = ? AND s.status = ? FOR UPDATE');
            $st->execute(array($sid, 'pending'));
            $sub = $st->fetch();
            if (!$sub || $sub['adv_id'] != $me['id']) { throw new Exception('Отчёт не найден или уже обработан.'); }
            $st = $pdo->prepare('UPDATE submissions SET status = ?, reject_reason = ? WHERE id = ?');
            $st->execute(array('rejected', $reason, $sid));
            $pdo->commit();
            if ((string)$sub['screenshot'] !== '') {
                foreach (explode(',', $sub['screenshot']) as $sn) {
                    $sn = trim($sn);
                    if ($sn !== '') {
                        $path = __DIR__.'/'.scr_url($sn);
                        if (is_file($path)) { @unlink($path); }
                    }
                }
            }
            $_SESSION['msg'] = 'Отчёт отправлен на доработку.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $_SESSION['err'] = $e->getMessage();
        }
    }
    header('Location: advertiser.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle'])) {
    $tid = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $st = $pdo->prepare('SELECT status FROM tasks WHERE id = ? AND user_id = ?');
    $st->execute(array($tid, $me['id']));
    $t = $st->fetch();
    if ($t) {
        $new = $t['status'] == 'active' ? 'paused' : 'active';
        $st = $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ? AND status IN (?, ?)');
        $st->execute(array($new, $tid, 'active', 'paused'));
    }
    header('Location: advertiser.php');
    exit;
}

$editTask = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    $st = $pdo->prepare("SELECT * FROM tasks WHERE id = ? AND user_id = ? AND status = 'rejected'");
    $st->execute(array($eid, $me['id']));
    $editTask = $st->fetch();
}

$st = $pdo->prepare('SELECT s.*, u.login, t.title AS task_title, t.price AS task_price FROM submissions s JOIN tasks t ON t.id = s.task_id JOIN users u ON u.id = s.user_id WHERE t.user_id = ? AND s.status = ? ORDER BY s.id ASC');
$st->execute(array($me['id'], 'pending'));
$reviewQueue = $st->fetchAll();

$st = $pdo->prepare("SELECT t.*,
    (SELECT COUNT(*) FROM submissions s WHERE s.task_id = t.id AND s.status = 'approved') AS done_cnt,
    (SELECT COUNT(*) FROM submissions s WHERE s.task_id = t.id AND s.status = 'pending') AS pend_cnt
    FROM tasks t WHERE t.user_id = ? AND t.status IN ('pending','active','paused','rejected','completed') ORDER BY t.id DESC");
$st->execute(array($me['id']));
$myTasks = $st->fetchAll();
?>
<h1>Рекламный кабинет</h1>
<div class="balance-card">
    <div class="bc-label">Баланс</div>
    <div class="bc-value"><?php echo h(number_format(floatval($me['balance']), 2, '.', ' ')); ?><span class="bc-cur">₽</span></div>
</div>
<?php if (isset($err) && $err) { ?><div class="msg err"><?php echo h($err); ?></div><?php } ?>

<details<?php echo $editTask ? ' open' : ''; ?> class="settings-group">
    <summary><?php echo $editTask ? '✏️ Исправление задания' : '➕ Новое задание'; ?></summary>
    <?php if ($editTask) { ?>
    <div class="card" style="border-left:4px solid #e67e22;margin:8px 0">
        <strong>Причина отказа:</strong> <?php echo h($editTask['reject_reason'] ? $editTask['reject_reason'] : 'не указана'); ?> ·
        бюджет будет списан заново. <a href="advertiser.php">Отменить</a>
    </div>
    <?php } ?>
    <form method="post">
        <input type="hidden" name="create_task" value="1">
        <?php if ($editTask) { ?><input type="hidden" name="task_id" value="<?php echo intval($editTask['id']); ?>"><?php } ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px 16px">
            <div style="grid-column:1/-1">
                <label>Тип задания</label>
                <select name="type" id="f-type" required>
                    <optgroup label="Соцсети">
                        <option value="like" <?php echo ($editTask && $editTask['type'] == 'like') ? 'selected' : ''; ?>>Лайк — от <?php echo h(number_format(minPriceFor($pdo, 'like'), 2, '.', ' ')); ?> ₽</option>
                        <option value="repost" <?php echo ($editTask && $editTask['type'] == 'repost') ? 'selected' : ''; ?>>Репост — от <?php echo h(number_format(minPriceFor($pdo, 'repost'), 2, '.', ' ')); ?> ₽</option>
                        <option value="subscribe" <?php echo ($editTask && $editTask['type'] == 'subscribe') ? 'selected' : ''; ?>>Подписка — от <?php echo h(number_format(minPriceFor($pdo, 'subscribe'), 2, '.', ' ')); ?> ₽</option>
                        <option value="views" <?php echo ($editTask && $editTask['type'] == 'views') ? 'selected' : ''; ?>>Просмотры — от <?php echo h(number_format(minPriceFor($pdo, 'views'), 2, '.', ' ')); ?> ₽</option>
                        <option value="social5" <?php echo ($editTask && $editTask['type'] == 'social5') ? 'selected' : ''; ?>>Активность (до 5 действий) — от <?php echo h(number_format(minPriceFor($pdo, 'social5'), 2, '.', ' ')); ?> ₽</option>
                        <option value="social15" <?php echo ($editTask && $editTask['type'] == 'social15') ? 'selected' : ''; ?>>Активность (до 15 действий) — от <?php echo h(number_format(minPriceFor($pdo, 'social15'), 2, '.', ' ')); ?> ₽</option>
                    </optgroup>
                    <optgroup label="Приложения">
                        <option value="app_install" <?php echo ($editTask && $editTask['type'] == 'app_install') ? 'selected' : ''; ?>>Установка приложения — от <?php echo h(number_format(minPriceFor($pdo, 'app_install'), 2, '.', ' ')); ?> ₽</option>
                        <option value="app_rate" <?php echo ($editTask && $editTask['type'] == 'app_rate') ? 'selected' : ''; ?>>Оценка без отзыва — от <?php echo h(number_format(minPriceFor($pdo, 'app_rate'), 2, '.', ' ')); ?> ₽</option>
                        <option value="app_review" <?php echo ($editTask && $editTask['type'] == 'app_review') ? 'selected' : ''; ?>>Отзыв в магазине — от <?php echo h(number_format(minPriceFor($pdo, 'app_review'), 2, '.', ' ')); ?> ₽</option>
                    </optgroup>
                    <optgroup label="Комментарии">
                        <option value="comment_short" <?php echo ($editTask && $editTask['type'] == 'comment_short') ? 'selected' : ''; ?>>Короткий (до 150 слов) — от <?php echo h(number_format(minPriceFor($pdo, 'comment_short'), 2, '.', ' ')); ?> ₽</option>
                        <option value="comment_long" <?php echo ($editTask && $editTask['type'] == 'comment_long') ? 'selected' : ''; ?>>Длинный (от 150 слов) — от <?php echo h(number_format(minPriceFor($pdo, 'comment_long'), 2, '.', ' ')); ?> ₽</option>
                    </optgroup>
                    <optgroup label="Видео">
                        <option value="video1" <?php echo ($editTask && $editTask['type'] == 'video1') ? 'selected' : ''; ?>>До 1 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'video1'), 2, '.', ' ')); ?> ₽</option>
                        <option value="video3" <?php echo ($editTask && $editTask['type'] == 'video3') ? 'selected' : ''; ?>>До 3 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'video3'), 2, '.', ' ')); ?> ₽</option>
                        <option value="video6" <?php echo ($editTask && $editTask['type'] == 'video6') ? 'selected' : ''; ?>>До 6 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'video6'), 2, '.', ' ')); ?> ₽</option>
                        <option value="video10" <?php echo ($editTask && $editTask['type'] == 'video10') ? 'selected' : ''; ?>>До 10 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'video10'), 2, '.', ' ')); ?> ₽</option>
                        <option value="video20" <?php echo ($editTask && $editTask['type'] == 'video20') ? 'selected' : ''; ?>>До 20 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'video20'), 2, '.', ' ')); ?> ₽</option>
                    </optgroup>
                    <optgroup label="Прочее">
                        <option value="act5" <?php echo ($editTask && $editTask['type'] == 'act5') ? 'selected' : ''; ?>>Активность 5 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'act5'), 2, '.', ' ')); ?> ₽</option>
                        <option value="act10" <?php echo ($editTask && $editTask['type'] == 'act10') ? 'selected' : ''; ?>>Активность 10 мин. — от <?php echo h(number_format(minPriceFor($pdo, 'act10'), 2, '.', ' ')); ?> ₽</option>
                    </optgroup>
                </select>
            </div>
            <div style="grid-column:1/-1"><label>Название</label><input type="text" name="title" maxlength="100" required value="<?php echo $editTask ? h($editTask['title']) : ''; ?>"></div>
            <div style="grid-column:1/-1"><label>Описание задания</label><textarea name="description" required rows="3"><?php echo $editTask ? h($editTask['description']) : ''; ?></textarea></div>
            <div><label>Ссылка (необяз.)</label><input type="url" name="url" placeholder="https://..." value="<?php echo $editTask ? h($editTask['url']) : ''; ?>"></div>
            <div><label>Вопрос для отчёта (необяз.)</label><input type="text" name="question" value="<?php echo $editTask ? h($editTask['question']) : ''; ?>"></div>
            <div>
                <label>Цена за выполнение, ₽</label>
                <input type="number" name="price" id="f-price" min="0.01" step="0.01" required value="<?php echo $editTask ? h(number_format(floatval($editTask['price']), 2, '.', '')) : ''; ?>">
            </div>
            <div><label>Выполнений (1–1000)</label>
                <?php
                $editCount = 10;
                if ($editTask && floatval($editTask['price']) > 0) {
                    $editCount = intval(round(floatval($editTask['budget']) / floatval($editTask['price'])));
                    if ($editCount < 1) { $editCount = 1; }
                    if ($editCount > 1000) { $editCount = 1000; }
                }
                ?>
                <input type="number" name="count" id="f-count" min="1" max="1000" value="<?php echo $editTask ? $editCount : 10; ?>" required>
            </div>
            <div style="grid-column:1/-1"><label class="checkline" style="margin:0"><input type="checkbox" name="need_screenshot" id="f-shot" value="1" <?php echo ($editTask && intval($editTask['need_screenshot'])) ? 'checked' : ''; ?>> Скриншот (+<?php echo h(number_format($fee, 2, '.', ' ')); ?> ₽)</label></div>
            <div><label>На выполнение, ч (1–<?php echo h($max_exec); ?>)</label><input type="number" name="exec_hours" min="1" max="<?php echo h($max_exec); ?>" value="<?php echo $editTask ? intval($editTask['exec_hours']) : 24; ?>" required></div>
            <div><label>На проверку, ч (1–<?php echo h($max_check); ?>)</label><input type="number" name="check_hours" min="1" max="<?php echo h($max_check); ?>" value="<?php echo $editTask ? intval($editTask['check_hours']) : 24; ?>" required></div>
            <div style="grid-column:1/-1">
                <label>Повтор</label>
                <select name="repeat_hours">
                    <option value="0" <?php echo ($editTask && intval($editTask['repeat_hours']) == 0) ? 'selected' : ''; ?>>Однократное</option>
                    <option value="24" <?php echo ($editTask && intval($editTask['repeat_hours']) == 24) ? 'selected' : ''; ?>>Раз в сутки</option>
                    <option value="168" <?php echo ($editTask && intval($editTask['repeat_hours']) == 168) ? 'selected' : ''; ?>>Раз в неделю</option>
                </select>
            </div>
        </div>
        <p class="muted">Бюджет: <span class="price" id="budget-est">—</span> ₽</p>
        <button class="btn" type="submit"><?php echo $editTask ? 'Сохранить и отправить' : 'Отправить на модерацию'; ?></button>
    </form>
</details>

<details class="settings-group"<?php echo count($reviewQueue) ? ' open' : ''; ?>>
    <summary>Отчёты на проверке (<?php echo count($reviewQueue); ?>)</summary>
    <?php if (!count($reviewQueue)) { ?>
        <div class="muted" style="padding:6px 0">Пока пусто.</div>
    <?php } ?>
    <?php foreach ($reviewQueue as $s) { $wp = workerPrice($pdo, $s['task_price']); ?>
        <div class="card" style="margin:6px 0">
            <div class="task-top">
                <strong><?php echo h($s['task_title']); ?></strong>
                <span class="price"><?php echo h(number_format($wp, 2, '.', ' ')); ?> ₽ исполнителю</span>
                <span class="muted">комиссия <?php echo h(number_format(floatval($s['task_price']) - $wp, 2, '.', ' ')); ?> ₽</span>
            </div>
            <div class="task-meta"><?php echo h($s['login']); ?> · <?php echo h(date('d.m.Y H:i', $s['created'] ? strtotime($s['created']) : time())); ?></div>
            <div class="ref-box"><?php echo h($s['answer']); ?></div>
            <?php if ($s['screenshot']) {
                $shots = explode(',', $s['screenshot']);
                foreach ($shots as $si => $sn) { ?>
                    <a href="<?php echo h(scr_url(trim($sn))); ?>" target="_blank" rel="noopener">Скриншот <?php echo $si+1; ?></a>&nbsp;
            <?php } } ?>
            <form method="post" class="actions">
                <input type="hidden" name="sub_id" value="<?php echo intval($s['id']); ?>">
                <button class="btn btn-mini" type="submit" name="sub_approve" value="1">✓ Оплатить <?php echo h(number_format($wp, 2, '.', ' ')); ?> ₽</button>
                <input type="text" name="reason" placeholder="Причина отказа">
                <button class="btn btn-mini btn-danger" type="submit" name="sub_reject" value="1">✕ Отклонить</button>
            </form>
        </div>
    <?php } ?>
</details>

<details class="settings-group" open>
    <summary>Мои задания (<?php echo count($myTasks); ?>)</summary>
    <?php if (!count($myTasks)) { ?>
        <div class="muted" style="padding:6px 0">Вы ещё не создавали заданий.</div>
    <?php } ?>
    <?php foreach ($myTasks as $t) { ?>
        <div class="task-card">
            <div class="tc-head">
                <a href="task.php?id=<?php echo intval($t['id']); ?>"><?php echo h($t['title']); ?></a>
                <span class="badge b-<?php echo h($t['status']); ?>"><?php echo h(statusLabel($t['status'])); ?></span>
            </div>
            <div class="tc-meta">
                <?php echo h(typeLabel($t['type'])); ?> · <?php echo h(number_format(floatval($t['price']), 2, '.', ' ')); ?> ₽ ·
                бюджет <?php echo h(number_format(floatval($t['budget']), 2, '.', ' ')); ?> ₽ ·
                выполнено <?php echo intval($t['done_cnt']); ?><?php echo $t['pend_cnt'] ? ' (+' . intval($t['pend_cnt']) . ' на проверке)' : ''; ?>
            </div>
            <?php echo $t['status'] == 'rejected' && !empty($t['reject_reason']) ? '<div class="tc-meta">Причина: '.h($t['reject_reason']).'</div>' : ''; ?>
            <div class="tc-actions">
                <?php if ($t['status'] == 'completed') { ?>
                <span class="muted">Бюджет исчерпан, приём отчётов закрыт.</span>
                <?php } elseif (in_array($t['status'], array('active', 'paused'), true)) { ?>
                <form method="post" class="inline">
                    <input type="hidden" name="task_id" value="<?php echo intval($t['id']); ?>">
                    <button class="btn btn-mini" type="submit" name="toggle" value="1"><?php echo $t['status'] == 'active' ? 'Пауза' : 'Включить'; ?></button>
                </form>
                <form method="post" class="inline" onsubmit="return confirm('Удалить задание? Остаток бюджета вернётся на баланс.');">
                    <input type="hidden" name="task_id" value="<?php echo intval($t['id']); ?>">
                    <button class="btn btn-mini btn-danger" type="submit" name="delete_task" value="1">Удалить</button>
                </form>
                <?php } elseif ($t['status'] == 'rejected') { ?>
                <a class="btn btn-mini" href="advertiser.php?edit=<?php echo intval($t['id']); ?>">Исправить</a>
                <form method="post" class="inline" onsubmit="return confirm('Удалить задание? Бюджет вернётся на баланс.');">
                    <input type="hidden" name="task_id" value="<?php echo intval($t['id']); ?>">
                    <button class="btn btn-mini btn-danger" type="submit" name="delete_task" value="1">Удалить</button>
                </form>
                <?php } elseif ($t['status'] == 'pending') { ?>
                <form method="post" class="inline" onsubmit="return confirm('Удалить задание? Бюджет вернётся на баланс.');">
                    <input type="hidden" name="task_id" value="<?php echo intval($t['id']); ?>">
                    <button class="btn btn-mini btn-danger" type="submit" name="delete_task" value="1">Удалить</button>
                </form>
                <?php } ?>
            </div>
        </div>
    <?php } ?>
</details>
<script>
(function () {
    var t = document.getElementById('f-type'),
        p = document.getElementById('f-price'),
        c = document.getElementById('f-count'),
        s = document.getElementById('f-shot'),
        out = document.getElementById('budget-est');
    function feeOf(val) {
        var m = val.match(/от ([0-9.,]+) ₽/);
        return m ? parseFloat(m[1].replace(',', '.')) : 0;
    }
    function upd() {
        if (!out) { return; }
        var price = parseFloat(p.value) || 0,
            cnt = parseInt(c.value, 10) || 0,
            fee = s && s.checked ? <?php echo json_encode($fee); ?> : 0;
        var min = feeOf(t.options[t.selectedIndex] ? t.options[t.selectedIndex].text : '');
        if (min > 0 && price < min) { out.textContent = 'цена ниже минимума (' + min.toFixed(2) + ')'; return; }
        out.textContent = (price * cnt + fee * cnt).toFixed(2);
    }
    [t, p, c, s].forEach(function (el) { if (el) { el.addEventListener('change', upd); el.addEventListener('input', upd); } });
    upd();
})();
</script>
<?php require __DIR__.'/footer.php'; ?>






