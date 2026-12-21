<?php
$isGuest = !isset($_SESSION['uid']);
if ($isGuest) {
    $page_title = 'BUX — заработок на простых заданиях: лайки, подписки, отзывы';
    $meta_desc = 'Выполняйте простые задания за деньги: лайки, репосты, подписки, отзывы на приложения и комментарии. Быстрая регистрация и честные выплаты.';
}
require __DIR__.'/header.php';

if (!$me) { ?>
<section class="hero">
    <h1>Зарабатывайте на простых заданиях</h1>
    <p class="hero-sub">Лайк, подписка, отзыв или короткий комментарий — и деньги уже на вашем балансе. Старт занимает минуту.</p>
    <div class="hero-cta">
        <a class="btn btn-big" href="register.php">Начать зарабатывать</a>
        <a class="btn btn-big btn-outline" href="login.php">У меня есть аккаунт</a>
    </div>
</section>

<section class="steps">
    <div class="step">
        <div class="step-num">1</div>
        <h2>Зарегистрируйтесь</h2>
        <p>Только логин и пароль — без документов и подтверждений.</p>
    </div>
    <div class="step">
        <div class="step-num">2</div>
        <h2>Выполняйте задания</h2>
        <p>Выбирайте то, что вам по душе: соцсети, приложения, видео. Смотрите сроки и цену заранее.</p>
    </div>
    <div class="step">
        <div class="step-num">3</div>
        <h2>Получайте деньги</h2>
        <p>Рекламодатель проверил — оплата сразу на баланс. Выводите удобным способом.</p>
    </div>
</section>

<section class="landing-types">
    <h2>Какие задания бывают</h2>
    <ul>
        <li>Лайки, репосты и подписки в соцсетях</li>
        <li>Установка и оценка приложений, отзывы</li>
        <li>Комментарии — короткие и развёрнутые</li>
        <li>Просмотр видео от одной минуты до двадцати</li>
        <li>Активность в сервисах — 5 и 10 минут</li>
    </ul>
</section>

<section class="advertiser-teaser">
    <h2>У вас проект? Привлеките живую аудиторию</h2>
    <p>Создайте задание, установите цену и количество выполнений — деньги спишутся в бюджет заранее и вернутся, если модерация не пропустит. Проверяйте отчёты со скриншотами и платите только за результат.</p>
    <a class="btn" href="register.php">Создать задание</a>
</section>
<?php require __DIR__.'/footer.php'; exit; }

$sort = isset($_GET['sort']) ? $_GET['sort'] : 'new';
if ($sort === 'price') {
    $order = 't.price DESC';
} elseif ($sort === 'price_asc') {
    $order = 't.price ASC';
} else {
    $order = 't.created DESC';
    $sort = 'new';
}

$perPage = 10;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
if ($page < 1) { $page = 1; }
$offset = ($page - 1) * $perPage;

$sql = "SELECT t.*, u.login FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.status = 'active'";
$countSql = "SELECT COUNT(*) FROM tasks t WHERE t.status = 'active'";
$params = array();
if ($me) {
    // свои задания и задания с вашим активным или одобренным отчётом не показываем
    $sql .= " AND t.user_id <> ?";
    $countSql .= " AND t.user_id <> ?";
    $params[] = $me['id'];
    $sql .= " AND NOT EXISTS (SELECT 1 FROM submissions s WHERE s.task_id = t.id AND s.user_id = ? AND s.status IN ('approved','pending'))";
    $countSql .= " AND NOT EXISTS (SELECT 1 FROM submissions s WHERE s.task_id = t.id AND s.user_id = ? AND s.status IN ('approved','pending'))";
    $params[] = $me['id'];
}

// общее число заданий для расчёта страниц
$st = $pdo->prepare($countSql);
$st->execute($params);
$total = intval($st->fetchColumn());
$pages = max(1, (int)ceil($total / $perPage));
if ($page > $pages) { $page = $pages; $offset = ($page - 1) * $perPage; }

$sql .= " ORDER BY $order LIMIT $perPage OFFSET $offset";
$st = $pdo->prepare($sql);
$st->execute($params);
$tasks = $st->fetchAll();

// ссылка с сохранением сортировки
function pageUrl($p, $sort) {
    return 'index.php?sort=' . urlencode($sort) . '&page=' . $p;
}
?>
<h1>Задания</h1>
<div class="sortline">
    Сортировка:
    <a class="<?php echo $sort == 'new' ? 'on' : ''; ?>" href="index.php?sort=new">Новые</a>
    <a class="<?php echo $sort == 'price' ? 'on' : ''; ?>" href="index.php?sort=price">Дорогие</a>
    <a class="<?php echo $sort == 'price_asc' ? 'on' : ''; ?>" href="index.php?sort=price_asc">Дешёвые</a>
</div>
<?php if (!count($tasks)) { ?>
    <div class="card empty">Активных заданий пока нет. Загляните чуть позже.</div>
<?php } ?>
<?php foreach ($tasks as $t) { ?>
    <article class="card">
        <div class="task-top">
            <a class="task-title" href="task.php?id=<?php echo intval($t['id']); ?>"><?php echo h($t['title']); ?></a>
            <span class="price"><?php echo h(number_format(workerPrice($pdo, $t['price']), 2, '.', ' ')); ?> ₽</span>
        </div>
        <div class="task-meta">
            <?php echo h(typeLabel($t['type'])); ?> · на выполнение <?php echo intval($t['exec_hours']); ?> ч
            <?php if (intval($t['repeat_hours']) == 24) { ?>· повтор: раз в сутки<?php } elseif (intval($t['repeat_hours']) == 168) { ?>· повтор: раз в неделю<?php } ?>
        </div>
        <div class="task-desc"><?php echo h(mb_substr($t['description'], 0, 140)) . (mb_strlen($t['description']) > 140 ? '…' : ''); ?></div>
        <div class="actions"><a class="btn btn-mini" href="task.php?id=<?php echo intval($t['id']); ?>">Открыть</a></div>
    </article>
<?php } ?>

<?php if ($pages > 1) { ?>
<nav class="pagination" aria-label="Страницы заданий">
    <?php if ($page > 1) { ?><a href="<?php echo h(pageUrl($page - 1, $sort)); ?>">← Назад</a><?php } ?>
    <?php
    $start = max(1, $page - 2);
    $end = min($pages, $start + 4);
    if ($start > 1) {
        echo '<a href="' . h(pageUrl(1, $sort)) . '">1</a>';
        if ($start > 2) { echo '<span>…</span>'; }
    }
    for ($i = $start; $i <= $end; $i++) {
        echo $i == $page
            ? '<span class="cur">' . $i . '</span>'
            : '<a href="' . h(pageUrl($i, $sort)) . '">' . $i . '</a>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) { echo '<span>…</span>'; }
        echo '<a href="' . h(pageUrl($pages, $sort)) . '">' . $pages . '</a>';
    }
    ?>
    <?php if ($page < $pages) { ?><a href="<?php echo h(pageUrl($page + 1, $sort)); ?>">Вперёд →</a><?php } ?>
</nav>
<?php } ?>
<?php require __DIR__.'/footer.php'; ?>


