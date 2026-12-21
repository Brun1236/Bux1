<?php require __DIR__.'/header.php';

if (!$me) {
    echo '<div class="card empty">Профиль доступен после входа. <a href="login.php">Войти</a> или <a href="register.php">зарегистрироваться</a>.</div>';
    require __DIR__.'/footer.php';
    exit;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') ? 'https' : 'http';
$reflink = $scheme.'://'.$_SERVER['HTTP_HOST'].rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/').'/register.php?ref='.intval($me['id']);

$keep_days = max(0, intval(setting($pdo, 'report_keep_days', 7)));
$pay_enabled = intval(setting($pdo, 'pay_enabled', 0));
$w_enabled = intval(setting($pdo, 'withdraw_enabled', 0));
$min_wd = max(1, floatval(setting($pdo, 'min_withdraw', 100)));

$st = $pdo->prepare('SELECT s.*, t.title, t.price FROM submissions s JOIN tasks t ON t.id = s.task_id WHERE s.user_id = ? ORDER BY s.id DESC LIMIT 5');
$st->execute(array($me['id']));
$myReports = $st->fetchAll();

// сводка: считаем по фактическому payout, для старых записей без payout — через workerPrice
$st = $pdo->prepare("SELECT s.payout, t.price FROM submissions s JOIN tasks t ON t.id = s.task_id WHERE s.user_id = ? AND s.status = ?");
$st->execute(array($me['id'], 'approved'));
$approvedRows = $st->fetchAll();
$stat = array('cnt' => count($approvedRows), 'earned' => 0);
foreach ($approvedRows as $ar) {
    $stat['earned'] += ($ar['payout'] !== null && $ar['payout'] !== '') ? floatval($ar['payout']) : workerPrice($pdo, $ar['price']);
}

$st = $pdo->prepare("SELECT COUNT(*) FROM submissions WHERE user_id = ? AND status = ?");
$st->execute(array($me['id'], 'pending'));
$pendCnt = intval($st->fetchColumn());

// сколько человек пришло по вашей ссылке
$st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE ref_by = ?');
$st->execute(array($me['id']));
$refCnt = intval($st->fetchColumn());

// активная заявка на вывод, если есть
$wPending = null;
if ($w_enabled) {
    $st = $pdo->prepare("SELECT * FROM withdrawals WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $st->execute(array($me['id']));
    $wPending = $st->fetch();
}
?>
<div class="pf-hero">
    <div class="pf-avatar"><?php echo h(mb_substr($me['login'] ? $me['login'] : '?', 0, 1)); ?></div>
    <div class="pf-hello">
        <div class="pf-name"><?php echo h($me['login']); ?></div>
        <div class="pf-sub"><?php echo $pay_enabled ? 'Пополнения включены' : 'Аккаунт'; ?></div>
    </div>
    <div class="pf-balance">
        <div class="pf-sub">Баланс</div>
        <div class="pf-sum"><?php echo h(number_format(floatval($me['balance']), 2, '.', ' ')); ?><span class="pf-cur">₽</span></div>
    </div>
</div>

<div class="actions" style="margin-bottom:14px">
    <?php if ($pay_enabled) { ?><a class="btn" href="pay.php">Пополнить баланс</a><?php } ?>
    <?php if ($w_enabled) { ?><a class="btn" href="withdraw.php">Вывод средств</a><?php } ?>
</div>

<?php if ($w_enabled) { ?>
    <?php if ($wPending) { ?>
    <div class="msg ok">Заявка на вывод <?php echo h(number_format(floatval($wPending['amount']), 2, '.', ' ')); ?> ₽ — на рассмотрении у администратора.</div>
    <?php } elseif (floatval($me['balance']) < $min_wd) { ?>
    <div class="pf-note" style="margin-bottom:14px">Минимальная сумма вывода — <?php echo h(number_format($min_wd, 2, '.', ' ')); ?> ₽.</div>
    <?php } ?>
<?php } ?>

<div class="pf-tiles">
    <div class="pf-tile t-earned">
        <div class="pf-val"><?php echo h(number_format(floatval($stat['earned']), 2, '.', ' ')); ?> ₽</div>
        <div class="pf-cap">Заработано по хранящимся отчётам</div>
    </div>
    <div class="pf-tile">
        <div class="pf-val"><?php echo h(intval($stat['cnt'])); ?></div>
        <div class="pf-cap">Одобрено отчётов</div>
    </div>
    <div class="pf-tile t-warn">
        <div class="pf-val"><?php echo h($pendCnt); ?></div>
        <div class="pf-cap">На проверке</div>
    </div>
    <div class="pf-tile">
        <div class="pf-val"><?php echo h($refCnt); ?></div>
        <div class="pf-cap">Приглашено людей</div>
    </div>
</div>

<div class="pf-block">
    <h3>Реферальная программа</h3>
    <div class="pf-refrow">
        <div class="pf-refbox" id="pf-ref"><?php echo h($reflink); ?></div>
        <button class="btn" type="button" onclick="pfCopy()">Скопировать</button>
    </div>
    <div class="pf-note">20% с каждой выплаты ваших приглашённых. Приглашено: <strong><?php echo h($refCnt); ?></strong>.</div>
</div>

<?php if ($keep_days > 0) { ?>
<div class="pf-note" style="margin-bottom:14px">Выполненные отчёты хранятся <?php echo h($keep_days); ?> дн., затем удаляются вместе со скриншотами — старые строки пропадут из списка ниже.</div>
<?php } ?>

<div class="pf-block">
    <h3>Последние отчёты</h3>
    <?php if (!count($myReports)) { ?>
        <div class="pf-note">Вы пока не отправляли отчётов.</div>
    <?php } else { ?>
        <div class="pf-reports">
            <?php foreach ($myReports as $r) { $ts = $r['created'] ? strtotime($r['created']) : time(); ?>
            <div class="pf-report">
                <span class="badge b-<?php echo h($r['status']); ?>"><?php echo h(statusLabel($r['status'])); ?></span>
                <span class="pf-rtitle"><a href="task.php?id=<?php echo intval($r['task_id']); ?>"><?php echo h($r['title']); ?></a></span>
                <?php if ($r['status'] == 'approved') {
                    $p = ($r['payout'] !== null && $r['payout'] !== '') ? floatval($r['payout']) : workerPrice($pdo, $r['price']); ?>
                    <span class="pf-rmoney"><?php echo h(number_format($p, 2, '.', ' ')); ?> ₽</span>
                <?php } else { ?>
                    <span class="pf-rmoney m-dash">—</span>
                <?php } ?>
                <span class="pf-rdate"><?php echo h(date('d.m.Y', $ts)); ?></span>
                <?php if ($r['status'] == 'rejected' && $r['reject_reason']) { ?>
                    <span class="pf-reason">Причина: <?php echo h($r['reject_reason']); ?></span>
                <?php } ?>
            </div>
            <?php } ?>
        </div>
    <?php } ?>
</div>

<script>
function pfCopy() {
    var box = document.getElementById('pf-ref');
    var text = box.textContent;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text);
    } else {
        var r = document.createRange();
        r.selectNodeContents(box);
        var s = window.getSelection();
        s.removeAllRanges(); s.addRange(r);
        document.execCommand('copy');
        s.removeAllRanges();
    }
}
</script>
<?php require __DIR__.'/footer.php'; ?>


