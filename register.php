<?php require __DIR__.'/header.php';

if ($me) {
    header('Location: index.php');
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $login = isset($_POST['login']) ? trim($_POST['login']) : '';
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $pass2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
    $ref = isset($_GET['ref']) ? intval($_GET['ref']) : 0;

    if (strlen($login) < 3) {
        $err = 'Логин — минимум 3 символа.';
    } elseif (strlen($pass) < 5) {
        $err = 'Пароль — минимум 5 символов.';
    } elseif ($pass !== $pass2) {
        $err = 'Пароли не совпадают.';
    } else {
        $st = $pdo->prepare('SELECT id FROM users WHERE login = ?');
        $st->execute(array($login));
        if ($st->fetch()) {
            $err = 'Такой логин уже занят.';
        } else {
            if ($ref > 0) {
                $st = $pdo->prepare('SELECT id FROM users WHERE id = ?');
                $st->execute(array($ref));
                if (!$st->fetch()) { $ref = 0; }
            }
            $st = $pdo->prepare('INSERT INTO users (login, password, balance, ref_by, is_admin, created) VALUES (?,?,0,?,0,NOW())');
            try {
                $st->execute(array($login, password_hash($pass, PASSWORD_DEFAULT), $ref));
                $_SESSION['uid'] = intval($pdo->lastInsertId());
                header('Location: index.php');
                exit;
            } catch (PDOException $e) {
                $err = 'Не удалось создать аккаунт: '.$e->getMessage();
            }
        }
    }
}
?>
<h1>Регистрация</h1>
<form method="post" class="card">
    <label>Логин</label>
    <input type="text" name="login" required>
    <label>Пароль (минимум 5 символов)</label>
    <input type="password" name="password" required>
    <label>Повторите пароль</label>
    <input type="password" name="password2" required>
    <button class="btn" type="submit">Создать аккаунт</button>
    <?php if ($err) { ?><div class="msg err"><?php echo h($err); ?></div><?php } ?>
    <p class="muted">Уже есть аккаунт? <a href="login.php">Войдите</a>.</p>
</form>
<?php require __DIR__.'/footer.php'; ?>
