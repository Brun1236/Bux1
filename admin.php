<?php
require __DIR__.'/header.php';

if (!$me) {
    echo '<div class="card empty">Админка доступна после входа. <a href="login.php">Войти</a></div>';
    require __DIR__.'/footer.php';
    exit;
}
if (!$me['is_admin']) {
    echo '<div class="card empty">Раздел доступен только администратору.</div>';
    require __DIR__.'/footer.php';
    exit;
}

if (isset($_POST['save_settings'])) {
    $smb = max(1, intval($_POST['max_screenshot_mb']));
    $mch = max(1, intval($_POST['max_check_hours']));
    $meh = max(1, intval($_POST['max_exec_hours']));
    $fee = max(0, floatval(str_replace(',', '.', $_POST['screenshot_fee'])));
    $rkd = max(0, intval($_POST['report_keep_days']));
    $pct = max(0, min(50, floatval(str_replace(',', '.', $_POST['service_percent']))));
    $pen = !empty($_POST['pay_enabled']) ? 1 : 0;
    $prov = (isset($_POST['pay_provider']) && $_POST['pay_provider'] == 'yookassa') ? 'yookassa' : 'demo';
    $shopid = isset($_POST['yookassa_shopid']) ? trim($_POST['yookassa_shopid']) : '';
    $ysec = isset($_POST['yookassa_secret']) ? trim($_POST['yookassa_secret']) : '';
    $wen = !empty($_POST['withdraw_enabled']) ? 1 : 0;
    $mw = max(1, floatval(str_replace(',', '.', $_POST['min_withdraw'])));
    $st = $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    foreach (array('max_screenshot_mb' => $smb, 'max_check_hours' => $mch, 'max_exec_hours' => $meh, 'screenshot_fee' => $fee, 'report_keep_days' => $rkd, 'service_percent' => $pct, 'pay_enabled' => $pen, 'pay_provider' => $prov, 'yookassa_shopid' => $shopid, 'withdraw_enabled' => $wen, 'min_withdraw' => $mw) as $k => $v) {
        $st->execute(array($k, (string)$v));
    }
    // секретный ключ: пустое поле не затирает сохранённый
    if ($ysec !== '') {
        $st->execute(array('yookassa_secret', $ysec));
    }
    $_SESSION['msg'] = 'Настройки сохранены.';
    header('Location: admin.php');
    exit;
}

if (isset($_POST['edit_price'])) {
    $types = array('like', 'repost', 'subscribe', 'views', 'social5', 'social15',
        'app_install', 'app_rate', 'app_review', 'comment_short', 'comment_long',
        'video1', 'video3', 'video6', 'video10', 'video20', 'act5', 'act10');
    $ptype = (isset($_POST['ptype']) && in_array($_POST['ptype'], $types, true)) ? $_POST['ptype'] : '';
    if ($ptype === '') {
        $_SESSION['err'] = 'Выберите тип задания.';
    } else {
        $v = max(0.01, floatval(str_replace(',', '.', $_POST['pvalue'])));
        $st = $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
        $st->execute(array('min_price_'.$ptype, (string)$v));
        $_SESSION['msg'] = 'Минимальная цена обновлена.';
    }
    header('Location: admin.php');
    exit;
}

if (isset($_POST['approve_task'])) {
    $tid = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $st = $pdo->prepare('UPDATE tasks SET status = ?, active_at = NOW() WHERE id = ? AND status = ?');
    $st->execute(array('active', $tid, 'pending'));
    $_SESSION['msg'] = 'Задание одобрено и опубликовано.';
    header('Location: admin.php');
    exit;
}

if (isset($_POST['reject_task'])) {
    $tid = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';
    if (mb_strlen($reason) < 3) {
        $_SESSION['err'] = 'Укажите причину отказа — минимум 3 символа.';
    } else {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT * FROM tasks WHERE id = ? AND status = ? FOR UPDATE');
            $st->execute(array($tid, 'pending'));
            $t = $st->fetch();
            if (!$t) { throw new Exception('Задание не найдено или уже обработано.'); }
            $st = $pdo->prepare('UPDATE tasks SET status = ?, reject_reason = ? WHERE id = ? AND status = ?');
            $st->execute(array('rejected', $reason, $tid, 'pending'));
            $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
            $st->execute(array($t['budget'], $t['user_id']));
            $pdo->commit();
            $_SESSION['msg'] = 'Задание отклонено, бюджет возвращён владельцу.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $_SESSION['err'] = $e->getMessage();
        }
    }
    header('Location: admin.php');
    exit;
}

if (isset($_POST['toggle'])) {
    $tid = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $st = $pdo->prepare('SELECT status FROM tasks WHERE id = ?');
    $st->execute(array($tid));
    $t = $st->fetch();
    if ($t) {
        $new = $t['status'] == 'active' ? 'paused' : 'active';
        $st = $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ? AND status IN (?, ?)');
        $st->execute(array($new, $tid, 'active', 'paused'));
    }
    header('Location: admin.php');
    exit;
}

if (isset($_POST['topup'])) {
    $login = isset($_POST['ulogin']) ? trim($_POST['ulogin']) : '';
    $amt = isset($_POST['amount']) ? floatval(str_replace(',', '.', $_POST['amount'])) : 0;
    if ($login === '' || $amt <= 0) {
        $_SESSION['err'] = 'Укажите логин и сумму больше нуля.';
    } else {
        $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE login = ?');
        $st->execute(array($amt, $login));
        if ($st->rowCount()) {
            $_SESSION['msg'] = 'Баланс '.$login.' пополнен на '.$amt.' ₽.';
        } else {
            $_SESSION['err'] = 'Пользователь '.$login.' не найден.';
        }
    }
    header('Location: admin.php');
    exit;
}

if (isset($_POST['wd_done'])) {
    $wid = isset($_POST['wd_id']) ? intval($_POST['wd_id']) : 0;
    $st = $pdo->prepare("UPDATE withdrawals SET status = ?, done_at = NOW() WHERE id = ? AND status = ?");
    $st->execute(array('paid', $wid, 'pending'));
    $_SESSION['msg'] = $st->rowCount() ? 'Заявка отмечена выплаченной.' : 'Заявка уже обработана.';
    header('Location: admin.php');
    exit;
}

if (isset($_POST['wd_cancel'])) {
    $wid = isset($_POST['wd_id']) ? intval($_POST['wd_id']) : 0;
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM withdrawals WHERE id = ? AND status = ? FOR UPDATE");
        $st->execute(array($wid, 'pending'));
        $w = $st->fetch();
        if (!$w) { throw new Exception('Заявка уже обработана.'); }
        $st = $pdo->prepare('UPDATE withdrawals SET status = ?, note = ? WHERE id = ?');
        $st->execute(array('canceled', isset($_POST['note']) ? trim($_POST['note']) : '', $wid));
        $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
        $st->execute(array($w['amount'], $w['user_id']));
        $pdo->commit();
        $_SESSION['msg'] = 'Заявка отклонена, сумма возвращена на баланс.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $_SESSION['err'] = $e->getMessage();
    }
    header('Location: admin.php');
    exit;
}

$pend = $pdo->prepare('SELECT t.*, u.login AS owner FROM tasks t LEFT JOIN users u ON u.id = t.user_id WHERE t.status = ? ORDER BY t.id ASC');
$pend->execute(array('pending'));
$pendTasks = $pend->fetchAll();

$st = $pdo->prepare('SELECT t.*, u.login AS owner FROM tasks t LEFT JOIN users u ON u.id = t.user_id WHERE t.status IN (?, ?) ORDER BY t.id DESC');
$st->execute(array('active', 'paused'));
$allTasks = $st->fetchAll();

$st = $pdo->prepare('SELECT login, balance, is_admin FROM users ORDER BY balance DESC LIMIT 50');
$st->execute();
$users = $st->fetchAll();

$st = $pdo->prepare('SELECT d.*, u.login FROM deposits d JOIN users u ON u.id = d.user_id ORDER BY d.id DESC LIMIT 20');
$st->execute();
$deposits = $st->fetchAll();

$st = $pdo->prepare("SELECT w.*, u.login FROM withdrawals w JOIN users u ON u.id = w.user_id WHERE w.status = ? ORDER BY w.id ASC");
$st->execute(array('pending'));
$wdQueue = $st->fetchAll();

// ===== Финансовая сводка =====
$st = $pdo->query("SELECT COALESCE(SUM(payout),0) AS paid, COALESCE(SUM(commission),0) AS commission, COUNT(*) AS cnt FROM submissions WHERE status = 'approved'");
$fin = $st->fetch();

$st = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM withdrawals WHERE status = 'paid'");
$paidOut = floatval($st->fetchColumn());

$st = $pdo->query('SELECT COALESCE(SUM(balance),0) FROM users');
$usersTotal = floatval($st->fetchColumn());

$st = $pdo->query("SELECT COALESCE(SUM(budget),0) FROM tasks WHERE status = 'active'");
$budgetsActive = floatval($st->fetchColumn());

$st = $pdo->query('SELECT COALESCE(SUM(balance),0) FROM users WHERE is_admin = 1');
$adminBalance = floatval($st->fetchColumn());

$pct = servicePercent($pdo);
?>
<h1>Админка</h1>

<h2>Финансы</h2>
<div class="card">
    <table>
        <tr><th>Одобрено выполнений</th><td><?php echo h($fin['cnt']); ?> на <?php echo h(number_format($fin['cnt'] > 0 ? ($fin['paid'] + $fin['commission']) / $fin['cnt'] : 0, 2, '.', ' ')); ?> ₽ средний чек</td></tr>
        <tr><th>Выплачено исполнителям</th><td><?php echo h(number_format(floatval($fin['paid']), 2, '.', ' ')); ?> ₽</td></tr>
        <tr><th>Комиссия сервиса (ваш доход)</th><td class="big"><?php echo h(number_format(floatval($fin['commission']), 2, '.', ' ')); ?> ₽</td></tr>
        <tr><th>Выведено пользователям</th><td><?php echo h(number_format($paidOut, 2, '.', ' ')); ?> ₽</td></tr>
        <tr><th>Балансы пользователей всего</th><td><?php echo h(number_format($usersTotal, 2, '.', ' ')); ?> ₽</td></tr>
        <tr><th>Баланс администратора</th><td><?php echo h(number_format($adminBalance, 2, '.', ' ')); ?> ₽</td></tr>
        <tr><th>Заложено в бюджетах активных заданий</th><td><?php echo h(number_format($budgetsActive, 2, '.', ' ')); ?> ₽</td></tr>
    </table>
    <p class="muted">Ориентир: бюджеты активных заданий ≈ остатки у исполнителей + будущие комиссии. Заметная разница — повод проверить транзакции.</p>
</div>

<h2>Настройки</h2>
<form method="post" class="card">
    <input type="hidden" name="save_settings" value="1">
    <details open class="settings-group">
        <summary>Общие лимиты и наценка</summary>
        <label>Комиссия сервиса с одобренных заданий, %</label>
        <input type="number" name="service_percent" value="<?php echo h($pct); ?>" min="0" max="50" step="0.5">
        <label>Максимальный размер скриншота, МБ</label>
        <input type="number" name="max_screenshot_mb" value="<?php echo h(setting($pdo, 'max_screenshot_mb', 3)); ?>" min="1" max="20">
        <label>Максимальное время на исполнение, часов</label>
        <input type="number" name="max_exec_hours" value="<?php echo h(setting($pdo, 'max_exec_hours', 24)); ?>" min="1" max="720">
        <label>Максимальное время на проверку, часов</label>
        <input type="number" name="max_check_hours" value="<?php echo h(setting($pdo, 'max_check_hours', 24)); ?>" min="1" max="720">
        <label>Наценка за скриншот, ₽</label>
        <input type="number" name="screenshot_fee" value="<?php echo h(setting($pdo, 'screenshot_fee', 1)); ?>" min="0" max="100" step="0.1">
        <label>Хранить выполненные отчёты, дней (0 — вечно)</label>
        <input type="number" name="report_keep_days" value="<?php echo h(setting($pdo, 'report_keep_days', 7)); ?>" min="0" max="365">
    </details>
    <details class="settings-group">
        <summary>Платёжные системы</summary>
        <label class="checkline"><input type="checkbox" name="pay_enabled" value="1" <?php echo intval(setting($pdo, 'pay_enabled', 0)) ? 'checked' : ''; ?>> Пополнение баланса включено</label>
        <label>Режим оплаты</label>
        <select name="pay_provider">
            <option value="demo" <?php echo setting($pdo, 'pay_provider', 'demo') == 'demo' ? 'selected' : ''; ?>>Демо (без реальных денег)</option>
            <option value="yookassa" <?php echo setting($pdo, 'pay_provider', 'demo') == 'yookassa' ? 'selected' : ''; ?>>ЮKassa</option>
        </select>
        <label>ЮKassa: shopId</label>
        <input type="text" name="yookassa_shopid" value="<?php echo h(setting($pdo, 'yookassa_shopid', '')); ?>">
        <label>ЮKassa: секретный ключ (пусто — не менять)</label>
        <input type="password" name="yookassa_secret" value="">
    </details>
    <details class="settings-group">
        <summary>Вывод средств</summary>
        <label class="checkline"><input type="checkbox" name="withdraw_enabled" value="1" <?php echo intval(setting($pdo, 'withdraw_enabled', 0)) ? 'checked' : ''; ?>> Вывод средств включён</label>
        <label>Минимальная сумма вывода, ₽</label>
        <input type="number" name="min_withdraw" value="<?php echo h(setting($pdo, 'min_withdraw', 100)); ?>" min="1" step="0.01">
    </details>
    <button class="btn" type="submit">Сохранить настройки</button>
</form>

<h2>Минимальные цены по типам заданий</h2>
<div class="card">
    <?php
    $priceLabels = array(
        'like' => 'Лайки', 'repost' => 'Репост', 'subscribe' => 'Подписчики', 'views' => 'Просмотры',
        'social5' => 'Активность в соцсетях (до 5 действий)', 'social15' => 'Активность в соцсетях (до 15 действий)',
        'app_install' => 'Приложения: установка', 'app_rate' => 'Приложения: оценка без отзыва', 'app_review' => 'Приложения: отзыв в магазине',
        'comment_short' => 'Комментарий (до 150 слов)', 'comment_long' => 'Комментарий (от 150 слов)',
        'video1' => 'Просмотр видео (до 1 мин.)', 'video3' => 'Просмотр видео (до 3 мин.)',
        'video6' => 'Просмотр видео (до 6 мин.)', 'video10' => 'Просмотр видео (до 10 мин.)', 'video20' => 'Просмотр видео (до 20 мин.)',
        'act5' => 'Активность 5 мин.', 'act10' => 'Активность 10 мин.',
    );
    $priceVals = array();
    foreach ($priceLabels as $k => $lbl) { $priceVals[$k] = floatval(setting($pdo, 'min_price_'.$k, 0)); }
    ?>
    <form method="post">
        <input type="hidden" name="edit_price" value="1">
        <label>Тип задания</label>
        <select name="ptype" id="ptype" onchange="pfUpdate()">
            <?php foreach ($priceLabels as $k => $lbl) { ?>
            <option value="<?php echo h($k); ?>"><?php echo h($lbl); ?></option>
            <?php } ?>
        </select>
        <label>Минимальная цена, ₽</label>
        <input type="number" name="pvalue" id="pvalue" min="0.01" step="0.01">
        <button class="btn" type="submit">Сохранить цену</button>
    </form>
    <script>
    var pfVals = <?php echo json_encode($priceVals); ?>;
    function pfUpdate() {
        var t = document.getElementById('ptype').value;
        document.getElementById('pvalue').value = pfVals[t] !== undefined ? pfVals[t] : '';
    }
    pfUpdate();
    </script>
</div>

<h2>Заявки на вывод</h2>
<?php if (!count($wdQueue)) { ?>
    <div class="card empty">Заявок на вывод нет.</div>
<?php } ?>
<?php foreach ($wdQueue as $w) { $ts = $w['created'] ? strtotime($w['created']) : time(); ?>
    <div class="card">
        <div class="task-top">
            <strong class="task-title"><?php echo h($w['login']); ?></strong>
            <span class="price"><?php echo h(number_format(floatval($w['amount']), 2, '.', ' ')); ?> ₽</span>
        </div>
        <div class="task-meta"><?php echo h($w['method'] == 'card' ? 'Карта' : 'СБП'); ?>: <?php echo h($w['account']); ?> · <?php echo h($w['fio']); ?> · <?php echo h(date('d.m.Y H:i', $ts)); ?></div>
        <form method="post" class="actions">
            <input type="hidden" name="wd_id" value="<?php echo intval($w['id']); ?>">
            <button class="btn" type="submit" name="wd_done" value="1">Выплачено</button>
            <input type="text" name="note" placeholder="Причина отказа (для отмены)">
            <button class="btn btn-danger" type="submit" name="wd_cancel" value="1">Отклонить</button>
        </form>
    </div>
<?php } ?>

<h2>Задания на проверке</h2>
<?php if (!count($pendTasks)) { ?>
    <div class="card empty">Новых заданий на модерации нет.</div>
<?php } ?>
<?php foreach ($pendTasks as $t) { ?>
    <div class="card">
        <div class="task-top">
            <strong class="task-title"><?php echo h($t['title']); ?></strong>
            <span class="price"><?php echo h(number_format(floatval($t['price']), 2, '.', ' ')); ?> ₽</span>
        </div>
        <div class="task-meta">Рекламодатель: <?php echo h($t['owner'] ? $t['owner'] : '—'); ?> · бюджет <?php echo h(number_format(floatval($t['budget']), 2, '.', ' ')); ?> ₽</div>
        <div class="task-desc"><?php echo h($t['description']); ?></div>
        <form method="post" class="actions">
            <input type="hidden" name="task_id" value="<?php echo intval($t['id']); ?>">
            <button class="btn" type="submit" name="approve_task" value="1">Одобрить</button>
            <input type="text" name="reason" placeholder="Причина отказа (для отклонения)">
            <button class="btn btn-danger" type="submit" name="reject_task" value="1">Отклонить (вернуть бюджет)</button>
        </form>
    </div>
<?php } ?>

<h2>Все активные задания</h2>
<?php if (!count($allTasks)) { ?>
    <div class="card empty">Активных заданий нет.</div>
<?php } else { ?>
    <table>
        <tr><th>Задание</th><th>Рекламодатель</th><th>Статус</th><th>Бюджет</th><th></th></tr>
        <?php foreach ($allTasks as $t) { ?>
        <tr>
            <td><a href="task.php?id=<?php echo intval($t['id']); ?>"><?php echo h($t['title']); ?></a></td>
            <td><?php echo h($t['owner'] ? $t['owner'] : '—'); ?></td>
            <td><span class="badge b-<?php echo h($t['status']); ?>"><?php echo h(statusLabel($t['status'])); ?></span></td>
            <td><?php echo h(number_format(floatval($t['budget']), 2, '.', ' ')); ?> ₽</td>
            <td>
                <form method="post" class="inline">
                    <input type="hidden" name="task_id" value="<?php echo intval($t['id']); ?>">
                    <button class="btn btn-mini" type="submit" name="toggle" value="1"><?php echo $t['status'] == 'active' ? 'Пауза' : 'Включить'; ?></button>
                </form>
            </td>
        </tr>
        <?php } ?>
    </table>
<?php } ?>

<h2>Последние пополнения</h2>
<?php if (!count($deposits)) { ?>
    <div class="card empty">Пополнений пока не было.</div>
<?php } else { ?>
    <table>
        <tr><th>Пользователь</th><th>Сумма</th><th>Статус</th><th>Способ</th><th>Дата</th></tr>
        <?php foreach ($deposits as $d) { $ts = $d['created'] ? strtotime($d['created']) : time(); ?>
        <tr>
            <td><?php echo h($d['login']); ?></td>
            <td><?php echo h(number_format(floatval($d['amount']), 2, '.', ' ')); ?> ₽</td>
            <td><span class="badge b-<?php echo $d['status'] == 'paid' ? 'approved' : 'pending'; ?>"><?php echo $d['status'] == 'paid' ? 'оплачен' : h($d['status']); ?></span></td>
            <td><?php echo h($d['provider'] == 'yookassa' ? 'ЮKassa' : ($d['provider'] == 'demo' ? 'демо' : $d['provider'])); ?></td>
            <td><?php echo h(date('d.m.Y H:i', $ts)); ?></td>
        </tr>
        <?php } ?>
    </table>
<?php } ?>

<h2>Пополнить баланс вручную</h2>
<form method="post" class="card">
    <input type="hidden" name="topup" value="1">
    <label>Логин пользователя</label>
    <input type="text" name="ulogin">
    <label>Сумма, ₽</label>
    <input type="text" name="amount">
    <button class="btn" type="submit">Пополнить</button>
</form>

<h2>Пользователи</h2>
<table>
    <tr><th>Логин</th><th>Баланс</th><th>Роль</th></tr>
    <?php foreach ($users as $u) { ?>
    <tr>
        <td><?php echo h($u['login']); ?></td>
        <td><?php echo h(number_format(floatval($u['balance']), 2, '.', ' ')); ?> ₽</td>
        <td><?php echo $u['is_admin'] ? 'админ' : 'пользователь'; ?></td>
    </tr>
    <?php } ?>
</table>
<?php require __DIR__.'/footer.php'; ?>




