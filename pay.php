<?php
require __DIR__.'/header.php';

if (!$me) {
    echo '<div class="card empty">Пополнение доступно после входа. <a href="login.php">Войти</a></div>';
    require __DIR__.'/footer.php';
    exit;
}

$pay_enabled = intval(setting($pdo, 'pay_enabled', 0));
$provider = setting($pdo, 'pay_provider', 'demo');

if (!$pay_enabled) {
    echo '<div class="card empty">Пополнение баланса сейчас отключено.</div>';
    require __DIR__.'/footer.php';
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $amount = round(floatval(str_replace(',', '.', $_POST['amount'])), 2);
    if ($amount < 10) {
        $err = 'Минимальная сумма пополнения — 10 ₽.';
    } elseif ($amount > 50000) {
        $err = 'Максимальная сумма — 50 000 ₽.';
    } else {
        $st = $pdo->prepare('INSERT INTO deposits (user_id, amount, status, provider) VALUES (?, ?, ?, ?)');
        $st->execute(array($me['id'], $amount, 'new', $provider));
        $depId = intval($pdo->lastInsertId());

        if ($provider == 'yookassa') {
            $shopid = setting($pdo, 'yookassa_shopid', '');
            $secret = setting($pdo, 'yookassa_secret', '');
            if ($shopid === '' || $secret === '') {
                $err = 'Платёжная система настроена не полностью — сообщите администратору.';
            } else {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') ? 'https' : 'http';
                $base = $scheme.'://'.$_SERVER['HTTP_HOST'].rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/');
                $return = $base.'/pay_return.php?dep='.$depId;
                $payload = json_encode(array(
                    'amount' => array('value' => number_format($amount, 2, '.', ''), 'currency' => 'RUB'),
                    'capture' => true,
                    'description' => 'Пополнение баланса №'.$depId,
                    'confirmation' => array('type' => 'redirect', 'return_url' => $return),
                    'metadata' => array('deposit_id' => $depId, 'user_id' => $me['id']),
                ));
                $ch = curl_init('https://api.yookassa.ru/v3/payments');
                curl_setopt_array($ch, array(
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POSTFIELDS => $payload,
                    CURLOPT_USERPWD => $shopid.':'.$secret,
                    CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Idempotence-Key: dep'.$depId.'-'.time()),
                    CURLOPT_TIMEOUT => 15,
                ));
                $res = curl_exec($ch);
                $cerr = curl_errno($ch) ? curl_error($ch) : '';
                curl_close($ch);
                $resp = $res ? json_decode($res, true) : null;
                if ($cerr || empty($resp['id'])) {
                    $err = 'Не удалось создать платёж: '.($cerr ? $cerr : (isset($resp['description']) ? $resp['description'] : 'нет ответа'));
                } else {
                    $st = $pdo->prepare('UPDATE deposits SET provider_payment_id = ? WHERE id = ?');
                    $st->execute(array($resp['id'], $depId));
                    if (!empty($resp['confirmation']['confirmation_url'])) {
                        header('Location: '.$resp['confirmation']['confirmation_url']);
                        exit;
                    }
                    $err = 'Платёж создан, но ссылка на оплату не получена.';
                }
            }
        } else {
            // демо-режим: мгновенное зачисление для проверки механики без реальных денег
            $pdo->beginTransaction();
            $st = $pdo->prepare('UPDATE deposits SET status = ?, paid_at = NOW() WHERE id = ? AND status = ?');
            $st->execute(array('paid', $depId, 'new'));
            $st = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
            $st->execute(array($amount, $me['id']));
            $pdo->commit();
            $_SESSION['msg'] = 'Баланс пополнен на '.number_format($amount, 2, '.', ' ').' ₽ (демо-режим).';
            header('Location: profile.php');
            exit;
        }
    }
}
?>
<h1>Пополнение баланса</h1>
<div class="card">
    <?php if ($err) { ?><div class="msg err"><?php echo h($err); ?></div><?php } ?>
    <?php if ($provider == 'yookassa') { ?>
        <p>Оплата картой или через СБП. После оплаты вы вернётесь на сайт, и баланс пополнится автоматически.</p>
    <?php } else { ?>
        <p class="muted">Демо-режим: зачисление мгновенное, без реальных денег. Используется для проверки механики, пока не подключён платёжный провайдер.</p>
    <?php } ?>
    <form method="post">
        <label>Сумма пополнения, ₽ (от 10 до 50 000)</label>
        <input type="text" name="amount" value="100">
        <button class="btn" type="submit">Перейти к оплате</button>
    </form>
</div>
<?php require __DIR__.'/footer.php'; ?>
