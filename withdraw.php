<?php
require __DIR__.'/header.php';

if (!$me) {
    echo '<div class="card empty">Вывод доступен после входа. <a href="login.php">Войти</a></div>';
    require __DIR__.'/footer.php';
    exit;
}

$w_enabled = intval(setting($pdo, 'withdraw_enabled', 0));
$min_wd = max(1, floatval(setting($pdo, 'min_withdraw', 100)));

if (!$w_enabled) {
    echo '<div class="card empty">Вывод средств сейчас отключён.</div>';
    require __DIR__.'/footer.php';
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $amount = round(floatval(str_replace(',', '.', $_POST['amount'])), 2);
    $method = isset($_POST['method']) && $_POST['method'] == 'card' ? 'card' : 'sbp';
    $account = isset($_POST['account']) ? trim($_POST['account']) : '';
    $fio = isset($_POST['fio']) ? trim($_POST['fio']) : '';

    // не больше одной заявки в очереди на пользователя
    $st = $pdo->prepare("SELECT COUNT(*) FROM withdrawals WHERE user_id = ? AND status = 'pending'");
    $st->execute(array($me['id']));
    $hasPending = intval($st->fetchColumn()) > 0;

    if ($amount < $min_wd) {
        $err = 'Минимальная сумма вывода — '.number_format($min_wd, 2, '.', ' ').' ₽.';
    } elseif ($account === '' || $fio === '') {
        $err = 'Укажите реквизиты и ФИО получателя.';
    } elseif ($hasPending) {
        $err = 'У вас уже есть заявка на рассмотрении — дождитесь её обработки.';
    } else {
        try {
            $pdo->beginTransaction();
            // списываем сразу и без ухода в минус — блокировка строки гарантирует
            $st = $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?');
            $st->execute(array($amount, $me['id'], $amount));
            if (!$st->rowCount()) { throw new Exception('Недостаточно средств на балансе.'); }
            $st = $pdo->prepare('INSERT INTO withdrawals (user_id, amount, method, account, fio) VALUES (?,?,?,?,?)');
            $st->execute(array($me['id'], $amount, $method, $account, $fio));
            $pdo->commit();
            $_SESSION['msg'] = 'Заявка на вывод '.number_format($amount, 2, '.', ' ').' ₽ отправлена.';
            header('Location: withdraw.php');
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $err = $e->getMessage();
        }
    }
}

$st = $pdo->prepare('SELECT * FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 30');
$st->execute(array($me['id']));
$myWd = $st->fetchAll();
?>
<h1>Вывод средств</h1>
<div class="card">
    <div class="muted">Доступно к выводу</div>
    <div class="big"><?php echo h(number_format(floatval($me['balance']), 2, '.', ' ')); ?> ₽</div>
    <p class="muted">Минимальная сумма — <?php echo h(number_format($min_wd, 2, '.', ' ')); ?> ₽. Заявка обрабатывается администратором: деньги списываются сразу, а при отказе возвращаются на баланс.</p>
    <?php if ($err) { ?><div class="msg err"><?php echo h($err); ?></div><?php } ?>
    <form method="post">
        <label>Сумма, ₽</label>
        <input type="text" name="amount">
        <label>Способ</label>
        <select name="method">
            <option value="sbp">СБП (по номеру телефона)</option>
            <option value="card">Карта</option>
        </select>
        <label>Реквизиты (телефон для СБП или номер карты)</label>
        <input type="text" name="account">
        <label>ФИО получателя</label>
        <input type="text" name="fio">
        <button class="btn" type="submit">Отправить заявку</button>
    </form>
</div>
<h2>Мои заявки</h2>
<?php if (!count($myWd)) { ?>
    <div class="card empty">Заявок пока не было.</div>
<?php } else { ?>
    <table>
        <tr><th>Сумма</th><th>Способ</th><th>Реквизиты</th><th>Статус</th><th>Дата</th></tr>
        <?php foreach ($myWd as $w) { $ts = $w['created'] ? strtotime($w['created']) : time(); ?>
        <tr>
            <td><?php echo h(number_format(floatval($w['amount']), 2, '.', ' ')); ?> ₽</td>
            <td><?php echo h($w['method'] == 'card' ? 'карта' : 'СБП'); ?></td>
            <td><?php echo h($w['account']); ?></td>
            <td><span class="badge b-<?php echo $w['status'] == 'paid' ? 'approved' : ($w['status'] == 'canceled' ? 'rejected' : 'pending'); ?>"><?php echo h(statusLabel($w['status'])); ?></span></td>
            <td><?php echo h(date('d.m.Y H:i', $ts)); ?></td>
        </tr>
        <?php } ?>
    </table>
<?php } ?>
<?php require __DIR__.'/footer.php'; ?>
