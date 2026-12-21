<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$pdo = db();

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function uid() { return isset($_SESSION['uid']) ? intval($_SESSION['uid']) : 0; }
function me($pdo) {
    if (!uid()) { return null; }
    static $row = null;
    if ($row === null) {
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute(array(uid()));
        $row = $st->fetch();
    }
    return $row;
}
function statusLabel($s) {
    $map = array(
        'active' => 'активно',
        'pending' => 'на модерации',
        'paused' => 'на паузе',
        'rejected' => 'отклонено',
        'approved' => 'одобрено',
        'deleted' => 'удалено',
        'cancelled' => 'отменено',
        'completed' => 'выполнено'
    );
    return isset($map[$s]) ? $map[$s] : $s;
}
function typeLabel($t) {
    $map = array(
        'like' => 'Лайк',
        'repost' => 'Репост',
        'subscribe' => 'Подписка',
        'views' => 'Просмотры',
        'social5' => 'Активность в соцсетях (до 5 действий)',
        'social15' => 'Активность в соцсетях (до 15 действий)',
        'app_install' => 'Приложения: установка приложения',
        'app_rate' => 'Приложения: оценка без отзыва',
        'app_review' => 'Приложения: отзыв в магазине приложений',
        'comment_short' => 'Комментарий в соцсети (до 150 слов)',
        'comment_long' => 'Комментарий в соцсети (от 150 слов)',
        'video1' => 'Просмотр видео (до 1 мин.)',
        'video3' => 'Просмотр видео (до 3 мин.)',
        'video6' => 'Просмотр видео (до 6 мин.)',
        'video10' => 'Просмотр видео (до 10 мин.)',
        'video20' => 'Просмотр видео (до 20 мин.)',
        'act5' => 'Активность 5 мин.',
        'act10' => 'Активность 10 мин.',
    );
    return isset($map[$t]) ? $map[$t] : $t;
}

function minPriceFor($pdo, $type) {
    $map = array(
        'like' => 1, 'repost' => 2, 'subscribe' => 1.6, 'views' => 0.5,
        'social5' => 3.5, 'social15' => 10,
        'app_install' => 19, 'app_rate' => 23, 'app_review' => 28,
        'comment_short' => 8, 'comment_long' => 13,
        'video1' => 1.5, 'video3' => 3, 'video6' => 6, 'video10' => 9, 'video20' => 14,
        'act5' => 5.5, 'act10' => 9,
    );
    $key = isset($map[$type]) ? 'min_price_'.$type : '';
    return $key ? floatval(setting($pdo, $key, $map[$type])) : 0;
}

function servicePercent($pdo) {
    return max(0, floatval(setting($pdo, 'service_percent', 15)));
}


// Цена для исполнителя: полная цена минус комиссия сервиса
function workerPrice($pdo, $price) {
    return round(floatval($price) * (100 - servicePercent($pdo)) / 100, 2);
}

function scr_url($n) {
    $n = (string)$n;
    if ($n === '') { return ''; }
    return preg_match('#^https?://#', $n) ? $n : 'uploads/' . ltrim($n, '/');
}

function flash() {
    if (!empty($_SESSION['msg'])) { echo '<div class="msg ok">'.h($_SESSION['msg']).'</div>'; unset($_SESSION['msg']); }
    if (!empty($_SESSION['err'])) { echo '<div class="msg err">'.h($_SESSION['err']).'</div>'; unset($_SESSION['err']); }
}

$me = me($pdo);
if (!$me && uid()) { unset($_SESSION['uid']); $me = null; }
$page = basename($_SERVER['PHP_SELF']);

// SEO: заголовок и описание можно задать на странице до подключения header.php
$page_title = isset($page_title) ? $page_title : 'BUX — задания за деньги';
$meta_desc = isset($meta_desc) ? $meta_desc : 'Зарабатывайте на простых заданиях: лайки, подписки, отзывы и комментарии. Быстрая регистрация, честные выплаты.';
$canon_proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$canon_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$canon_path = isset($_SERVER['REQUEST_URI']) ? strtok($_SERVER['REQUEST_URI'], '?') : '/';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($page_title); ?></title>
<meta name="description" content="<?php echo h($meta_desc); ?>">
<link rel="canonical" href="<?php echo h($canon_proto.'://'.$canon_host.$canon_path); ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?php echo h($page_title); ?>">
<meta property="og:description" content="<?php echo h($meta_desc); ?>">
<meta property="og:url" content="<?php echo h($canon_proto.'://'.$canon_host.$canon_path); ?>">
<link rel="stylesheet" href="style.css?v=2">
<?php if ($me && $page == 'admin.php') { ?><meta name="robots" content="noindex, nofollow"><?php } ?>
</head>
<body>
<header class="topbar">
    <div class="wrap topbar-in">
        <a class="logo" href="index.php">BUX</a>
        <nav class="nav">
            <a class="<?php echo $page == 'index.php' ? 'active' : ''; ?>" href="index.php">Задания</a>
            <?php if ($me) { ?>
                <a class="<?php echo $page == 'advertiser.php' ? 'active' : ''; ?>" href="advertiser.php">Кабинет рекламодателя</a>
                <a class="<?php echo $page == 'profile.php' ? 'active' : ''; ?>" href="profile.php">Профиль</a>
                <?php if ($me['is_admin']) { ?>
                    <a class="<?php echo $page == 'admin.php' ? 'active' : ''; ?>" href="admin.php">Админка</a>
                <?php } ?>
                <a href="logout.php">Выход (<?php echo h($me['login']); ?>)</a>
            <?php } else { ?>
                <a class="<?php echo $page == 'login.php' ? 'active' : ''; ?>" href="login.php">Вход</a>
                <a class="<?php echo $page == 'register.php' ? 'active' : ''; ?>" href="register.php">Регистрация</a>
            <?php } ?>
        </nav>
    </div>
</header>
<div class="wrap">
<?php flash(); ?>

