<?php require __DIR__.'/header.php';

if ($me) {
    header('Location: index.php');
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $login = isset($_POST['login']) ? trim($_POST['login']) : '';
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    if ($login === '' || $pass === '') {
        $err = 'Заполните логин и пароль.';
    } else {
        $st = $pdo->prepare('SELECT * FROM users WHERE login = ?');
        $st->execute(array($login));
        $u = $st->fetch();
        $ok = false;
        if ($u && $u['password'] !== null && (string)$u['password'] !== '') {
            if (password_verify($pass, (string)$u['password'])) {
                $ok = true;
            } elseif (md5($pass) === (string)$u['password'] || $pass === (string)$u['password']) {
                $ok = true;
                $st = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $st->execute(array(password_hash($pass, PASSWORD_DEFAULT), $u['id']));
            }
        }
        if ($ok) {
            $_SESSION['uid'] = intval($u['id']);
            header('Location: index.php');
            exit;
        }
        $err = 'Неверный логин или пароль.';
    }
}
?>
<h1>Вход</h1>
<form method="post" class="card">
    <label>Логин</label>
    <input type="text" name="login" required>
    <label>Пароль</label>
    <input type="password" name="password" required>
    <button class="btn" type="submit">Войти</button>
    <?php if ($err) { ?><div class="msg err"><?php echo h($err); ?></div><?php } ?>
    <p class="muted">Нет аккаунта? <a href="register.php">Зарегистрируйтесь</a>.</p>
</form>
<?php require __DIR__.'/footer.php'; ?>
