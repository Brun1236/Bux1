<?php
require __DIR__.'/header.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$st = $pdo->prepare('SELECT t.*, u.login FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
$st->execute(array($id));
$task = $st->fetch();

function notFound() {
    echo '<div class="card empty">Задание не найдено.</div>';
    require __DIR__.'/footer.php';
    exit;
}
if (!$task) { notFound(); }

// pending и rejected видят только автор и админ
$isOwner = $me && intval($me['id']) == intval($task['user_id']);
$isAdmin = $me && !empty($me['is_admin']);
if (in_array($task['status'], array('pending', 'rejected'), true) && !$isOwner && !$isAdmin) { notFound(); }

$MAX_SHOTS = 5;
$MAX_FILE_SIZE = 5 * 1024 * 1024;      // 5 МБ на файл (после сжатия в браузере таковыми и будут)
$MAX_TOTAL_SIZE = 15 * 1024 * 1024;    // 15 МБ суммарно

// сохранить загруженные скриншоты, вернуть имена через запятую или null при ошибке (текст ошибки в $err)
function saveShots($files, $uid, $task_id, $max_count, $max_file, $max_total, &$err) {
    $names = array();
    if (!is_dir(__DIR__.'/uploads')) { @mkdir(__DIR__.'/uploads', 0755, true); }
    $ok_ext = array('png', 'jpg', 'jpeg', 'gif', 'webp');
    $count = count($files['name']);
    $total = 0;
    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) { continue; }
        if ($files['error'][$i] !== UPLOAD_ERR_OK) { $err = 'Не удалось загрузить скриншот №'.($i+1).'.'; return null; }
        if ($files['size'][$i] > $max_file) { $err = 'Скриншот №'.($i+1).' больше 5 МБ.'; return null; }
        $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        if (!in_array($ext, $ok_ext, true)) { $err = 'Скриншот №'.($i+1).': только png, jpg, gif или webp.'; return null; }
        $name = 'shot_' . $uid . '_' . $task_id . '_' . time() . '_' . $i . '.' . $ext;
        if (!move_uploaded_file($files['tmp_name'][$i], __DIR__.'/uploads/'.$name)) {
            $err = 'Не удалось сохранить скриншот №'.($i+1).'.';
            return null;
        }
        $names[] = $name;
        $total += $files['size'][$i];
    }
    if (!count($names)) { $err = 'Для этого задания нужен хотя бы один скриншот.'; return null; }
    if (count($names) > $max_count) { $err = 'Не более '.$max_count.' скриншотов.'; return null; }
    if ($total > $max_total) { $err = 'Суммарный размер скриншотов — до 15 МБ.'; return null; }
    return implode(',', $names);
}

// вставка отчёта с защитой от дубликата (уникальный ключ uq_report: задача+пользователь+день)
// возвращает true при успехе; при гонке двух одинаковых отправок — false
function insertSubmission($pdo, $id, $uid, $answer, $screenshot) {
    try {
        $st = $pdo->prepare('INSERT INTO submissions (task_id, user_id, answer, screenshot, status, created, day) VALUES (?,?,?,?,?,?,CURDATE())');
        $st->execute(array($id, $uid, $answer, $screenshot, 'pending', date('Y-m-d H:i:s')));
        return true;
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') { return false; } // дубликат по uq_report
        throw $e;
    }
}

// POST превысил post_max_size — PHP обнулил $_POST и $_FILES; нужно объяснить, а не молчать
$postOversized = ($_SERVER['REQUEST_METHOD'] == 'POST'
    && !isset($_POST['submit_work'])
    && empty($_FILES)
    && isset($_SERVER['CONTENT_LENGTH']) && intval($_SERVER['CONTENT_LENGTH']) > 0);

$err = '';
if ($postOversized) {
    $err = 'Слишком большой объём данных. Уменьшите количество или размер скриншотов.';
} elseif ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_work'])) {
    if (!$me) {
        $err = 'Войдите, чтобы выполнять задания.';
    } elseif ($isOwner) {
        $err = 'Своё задание выполнить нельзя.';
    } elseif ($task['status'] != 'active') {
        $err = 'Задание сейчас не принимает отчёты.';
    } else {
        $answer = isset($_POST['answer']) ? trim($_POST['answer']) : '';
        if (mb_strlen($answer) < 5) {
            $err = 'Опишите, что сделано — минимум 5 символов.';
        } else {
            // не отправлять повторно, пока прошлый отчёт на проверке
            $st = $pdo->prepare("SELECT id FROM submissions WHERE task_id = ? AND user_id = ? AND status = 'pending'");
            $st->execute(array($id, $me['id']));
            if ($st->fetch()) {
                $err = 'Ваш прошлый отчёт ещё на проверке — дождитесь решения.';
            } else {
                // для повторяющихся заданий разрешаем новый отчёт после одобрения, иначе блокируем
                $st = $pdo->prepare("SELECT id FROM submissions WHERE task_id = ? AND user_id = ? AND status = 'approved'");
                $st->execute(array($id, $me['id']));
                $alreadyApproved = (bool)$st->fetch();
                if ($alreadyApproved && !intval($task['repeat_hours'])) {
                    $err = 'Это задание однократное — вы уже выполнили его.';
                } elseif (intval($task['need_screenshot'])) {
                    $screenshot = saveShots($_FILES['screenshot'], $me['id'], $id, $MAX_SHOTS, $MAX_FILE_SIZE, $MAX_TOTAL_SIZE, $err);
                    if ($screenshot !== null) {
                        if (insertSubmission($pdo, $id, $me['id'], $answer, $screenshot)) {
                            $_SESSION['msg'] = 'Отчёт отправлен рекламодателю на проверку.';
                            header('Location: task.php?id='.$id);
                            exit;
                        }
                        $err = 'Вы уже отправляли отчёт по этому заданию сегодня.';
                    }
                } else {
                    if (insertSubmission($pdo, $id, $me['id'], $answer, '')) {
                        $_SESSION['msg'] = 'Отчёт отправлен рекламодателю на проверку.';
                        header('Location: task.php?id='.$id);
                        exit;
                    }
                    $err = 'Вы уже отправляли отчёт по этому заданию сегодня.';
                }
            }
        }
    }
}

// мой текущий отчёт по этому заданию
$mySub = null;
if ($me && !$isOwner) {
    $st = $pdo->prepare("SELECT * FROM submissions WHERE task_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute(array($id, $me['id']));
    $mySub = $st->fetch();
}
?>
<h1><?php echo h($task['title']); ?></h1>
<div class="card">
    <div class="task-top">
        <span class="badge b-<?php echo h($task['status']); ?>"><?php echo h(statusLabel($task['status'])); ?></span>
        <span class="price"><?php echo h(number_format(workerPrice($pdo, $task['price']), 2, '.', ' ')); ?> ₽ за выполнение</span>
    </div>
    <div class="task-meta"><?php echo h(typeLabel($task['type'])); ?></div>
    <div class="task-desc"><?php echo nl2br(h($task['description'])); ?></div>
    <?php if ($task['url']) { ?><p><a href="<?php echo h($task['url']); ?>" target="_blank" rel="noopener nofollow">Перейти по ссылке</a></p><?php } ?>
    <div class="task-timings">
        <div class="timing-block">На выполнение: <strong><?php echo intval($task['exec_hours']); ?> ч</strong></div>
        <div class="timing-block">На проверку: <strong><?php echo intval($task['check_hours']); ?> ч</strong></div>
        <?php if (intval($task['repeat_hours'])) { ?>
            <div class="timing-block">Повтор: <strong>раз в <?php echo intval($task['repeat_hours']) == 24 ? 'сутки' : 'неделю'; ?></strong></div>
        <?php } ?>
    </div>
</div>

<?php if ($isOwner) { ?>
    <div class="card">Это ваше задание. Управление — в <a href="advertiser.php">кабинете рекламодателя</a>.</div>
<?php } elseif ($task['status'] == 'active' && $me) { ?>
    <?php if ($mySub && $mySub['status'] == 'pending') { ?>
        <div class="card">Ваш отчёт на проверке. Рекламодатель решит в течение <?php echo intval($task['check_hours']); ?> ч.</div>
    <?php } elseif ($mySub && $mySub['status'] == 'approved' && !intval($task['repeat_hours'])) { ?>
        <div class="card msg ok">Выполнено, оплата начислена.</div>
    <?php } else { ?>
        <?php if ($mySub && $mySub['status'] == 'rejected') { ?>
            <div class="msg err">Прошлый отчёт отклонён<?php echo $mySub['reject_reason'] ? ': ' . h($mySub['reject_reason']) : ''; ?>. Можно отправить заново.</div>
        <?php } ?>
        <div class="card">
            <h2>Выполнить задание</h2>
            <?php if ($err) { ?><div class="msg err"><?php echo h($err); ?></div><?php } ?>
            <form method="post" enctype="multipart/form-data" id="work-form">
                <input type="hidden" name="submit_work" value="1">
                <?php if ($task['question']) { ?>
                    <label>Ответ на вопрос: <?php echo h($task['question']); ?></label>
                <?php } ?>
                <label>Отчёт о выполнении</label>
                <textarea name="answer" required rows="3" placeholder="Что именно сделано"></textarea>
                <?php if (intval($task['need_screenshot'])) { ?>
                    <label>Скриншоты — до <?php echo $MAX_SHOTS; ?> шт. (png, jpg, gif, webp; большие фото сожму автоматически)</label>
                    <input type="file" name="screenshot[]" id="f-shots" accept="image/*" multiple required>
                <?php } ?>
                <button class="btn" type="submit" id="f-submit">Отправить отчёт</button>
            </form>
        </div>
    <?php } ?>
<?php } elseif (!$me) { ?>
    <div class="card"><a href="login.php">Войдите</a>, чтобы выполнять задания.</div>
<?php } ?>
<?php require __DIR__.'/footer.php'; ?>
<?php if (intval($task['need_screenshot']) && $task['status'] == 'active' && $me && !$isOwner
        && !($mySub && $mySub['status'] == 'pending')
        && !($mySub && $mySub['status'] == 'approved' && !intval($task['repeat_hours']))) { ?>
<script>
// сжатие скриншотов в браузере перед отправкой: до 1600 px по длинной стороне, JPEG 85%
function compressShot(file) {
    return new Promise(function (resolve) {
        if (file.type !== 'image/gif' && file.type.indexOf('image/') !== 0) { resolve(file); return; }
        if (file.type === 'image/gif' || file.size < 1024 * 512) { resolve(file); return; } // гифы и мелкие — как есть
        var img = new Image();
        var url = URL.createObjectURL(file);
        img.onload = function () {
            URL.revokeObjectURL(url);
            var MAX = 1600;
            var scale = Math.min(1, MAX / Math.max(img.width, img.height));
            if (scale === 1 && file.size < 2 * 1024 * 1024) { resolve(file); return; }
            var c = document.createElement('canvas');
            c.width = Math.round(img.width * scale);
            c.height = Math.round(img.height * scale);
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            c.toBlob(function (blob) {
                if (!blob) { resolve(file); return; }
                var name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                resolve(new File([blob], name, { type: 'image/jpeg' }));
            }, 'image/jpeg', 0.85);
        };
        img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
        img.src = url;
    });
}
document.getElementById('work-form').addEventListener('submit', function (e) {
    var inp = document.getElementById('f-shots');
    if (!inp || !inp.files.length) { return; } // отправится как есть (required проверит пустоту)
    e.preventDefault();
    var btn = document.getElementById('f-submit');
    btn.disabled = true;
    btn.textContent = 'Обработка скриншотов…';
    var form = this;
    var dt = new DataTransfer();
    var queue = [];
    for (var i = 0; i < inp.files.length; i++) { queue.push(compressShot(inp.files[i])); }
    Promise.all(queue).then(function (files) {
        for (var j = 0; j < files.length; j++) { dt.items.add(files[j]); }
        inp.files = dt.files;
        form.submit(); // обычная отправка, форма уже проходит валидацию
    }).catch(function () {
        btn.disabled = false;
        btn.textContent = 'Отправить отчёт';
    });
});
</script>
<?php } ?>




