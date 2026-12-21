<?php
require __DIR__.'/header.php';

if (!$me) {
    echo '<div class="card empty">Страница доступна после входа. <a href="login.php">Войти</a></div>';
    require __DIR__.'/footer.php';
    exit;
}

$depId = isset($_GET['dep']) ? intval($_GET['dep']) : 0;
$pid = isset($_GET['payment_id']) ? trim($_GET['payment_id']) : '';

$st = $pdo->prepare('SELECT * FROM deposits WHERE id = ? AND user_id = ?');
$st->execute(array($depId, $me['id']));
$dep = $st->fetch();

$done = false; $err = ''; $wait = false;
if (!$dep) {
    $err = 'Платёж не найден.';
} elseif ($dep['status'] == 'paid') {
    $done = true; // уже зачислен ранее
} elseif ($dep['status'] != 'new') {
    $err = 'Платёж был отменён.';
} elseif ($pid === '') {
    $err = 'Платёж не завершён.';
} else {
    $shopid = setting($pdo, 'yookassa_shopid', '');
    $secret = setting($pdo, 'yookassa_secret', '');
    $ch = curl_init('https://api.yookassa.ru/v3/payments/'.urlencode($pid));
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $shopid.':'.$secret,
        CURLOPT_TIMEOUT => 15,
    ));
    $res = curl_exec($ch);
    $cerr = curl_errno($ch) ? curl_error($ch) : '';
    curl_close($ch);
    $resp = $res ? json_decode($res, true) : null;

    if ($cerr || empty($resp['status'])) {
        $err = 'Не удалось получить статус платежа: '.($cerr ? $cerr : 'нет ответа');
    } elseif ($resp['status'] == 'succeeded') {
        $meta = isset($resp['metadata']['deposit_id']) ? intval($resp['metadata']['deposit_id']) : 0;
        $paidAmt = isset($resp['amount']['value']) ? round(floatval($resp['amount']['value']), 2) : 0;
        if ($meta != $depId) {
            $err = 'Платёж не соответствует счёту.';
        } elseif ($paidAmt < floatval($dep['amount']) - 0.01) {
            $err = 'Сумма платежа не совпадает со счётом.';
        } else {
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("UPDATE deposits SET status = ?, paid_at = NOW() WHERE id = ? AND status = 'new'");
                $st->execute(array('paid', $depId));
                if (!$st->rowCount()) {
                    throw new Exception('Платёж уже зачислен ранее.');
                }
                $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
                $st->execute(array($paidAmt, $me['id']));
                $pdo->commit();
                $done = true;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $err = $e->getMessage();
            }
        }
    } elseif ($resp['status'] == 'canceled') {
        $err = 'Платёж отменён — средства не списаны.';
    } else {
        $wait = true; // pending — платёж ещё идёт
    }
}
?>
<h1>Пополнение баланса</h1>
<div class="card">
    <?php if ($done) { ?>
        <div class="msg ok">Платёж получен. Баланс пополнен на <?php echo h(number_format(floatval($dep['amount']), 2, '.', ' ')); ?> ₽.</div>
        <p><a class="btn" href="profile.php">В профиль</a></p>
    <?php } elseif ($wait) { ?>
        <div class="msg ok">Платёж ещё обрабатывается. Обновите эту страницу через минуту — баланс зачислится автоматически.</div>
    <?php } else { ?>
        <div class="msg err"><?php echo h($err); ?></div>
        <p><a href="pay.php">Вернуться к пополнению</a></p>
    <?php } ?>
</div>
<?php require __DIR__.'/footer.php'; ?>
