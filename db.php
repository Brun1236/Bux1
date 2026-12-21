<?php
function db() {
    static $pdo = null;
    if ($pdo === null) {
        ensureDatabase();
        $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8', DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        migrate($pdo);
    }
    return $pdo;
}

function ensureDatabase() {
    try {
        $tmp = new PDO('mysql:host='.DB_HOST.';charset=utf8', DB_USER, DB_PASS);
        $tmp->exec('CREATE DATABASE IF NOT EXISTS `'.DB_NAME.'` CHARACTER SET utf8');
    } catch (PDOException $e) {
    }
}

function addCol($pdo, $table, $col, $def) {
    try {
        $st = $pdo->prepare('SHOW COLUMNS FROM `'.$table.'` LIKE ?');
        $st->execute(array($col));
        if (!$st->fetch()) {
            $pdo->exec('ALTER TABLE `'.$table.'` ADD '.$def);
        }
    } catch (PDOException $e) {
    }
}

function migrate($pdo) {
    if (!is_dir(__DIR__.'/uploads')) { @mkdir(__DIR__.'/uploads', 0777, true); }

    $pdo->exec('CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        login VARCHAR(50) NULL,
        password VARCHAR(255) NULL,
        balance DECIMAL(10,2) NULL DEFAULT 0,
        ref_by INT NULL DEFAULT 0,
        is_admin TINYINT(1) NULL DEFAULT 0,
        created DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');

    $oldpw = array('pass_hash', 'pass', 'pwd', 'password_md5', 'passw');
    foreach ($oldpw as $old) {
        try {
            $st = $pdo->prepare('SHOW COLUMNS FROM users LIKE ?');
            $st->execute(array($old));
            if ($st->fetch()) {
                try {
                    $pdo->exec('UPDATE users SET password = `'.$old.'` WHERE (password IS NULL OR password = \'\') AND `'.$old.'` IS NOT NULL AND `'.$old.'` <> \'\'');
                } catch (PDOException $e) {
                }
                try { $pdo->exec('ALTER TABLE users DROP COLUMN `'.$old.'`'); } catch (PDOException $e) {
                }
            }
        } catch (PDOException $e) {
        }
    }

    try {
        $st = $pdo->prepare('SHOW COLUMNS FROM users LIKE ?');
        $st->execute(array('username'));
        if ($st->fetch()) {
            try {
                $pdo->exec('UPDATE users SET login = username WHERE (login IS NULL OR login = \'\') AND username IS NOT NULL AND username <> \'\'');
            } catch (PDOException $e) {
            }
            try { $pdo->exec('ALTER TABLE users DROP COLUMN username'); } catch (PDOException $e) {
            }
        }
    } catch (PDOException $e) {
    }

    addCol($pdo, 'users', 'login', '`login` VARCHAR(50) NULL');
    addCol($pdo, 'users', 'password', '`password` VARCHAR(255) NULL');
    addCol($pdo, 'users', 'balance', '`balance` DECIMAL(10,2) NULL DEFAULT 0');
    addCol($pdo, 'users', 'ref_by', '`ref_by` INT NULL DEFAULT 0');
    addCol($pdo, 'users', 'is_admin', '`is_admin` TINYINT(1) NULL DEFAULT 0');
    addCol($pdo, 'users', 'created', '`created` DATETIME NULL');

    $pdo->exec('CREATE TABLE IF NOT EXISTS tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL DEFAULT 0,
        title VARCHAR(200) NULL,
        description TEXT NULL,
        question VARCHAR(300) NULL,
        type VARCHAR(20) NULL DEFAULT \'other\',
        price DECIMAL(10,2) NULL DEFAULT 0,
        budget DECIMAL(10,2) NULL DEFAULT 0,
        status VARCHAR(20) NULL DEFAULT \'active\',
        url VARCHAR(300) NULL,
        created DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');

    addCol($pdo, 'tasks', 'user_id', '`user_id` INT NULL DEFAULT 0');
    addCol($pdo, 'tasks', 'title', '`title` VARCHAR(200) NULL');
    addCol($pdo, 'tasks', 'description', '`description` TEXT NULL');
    addCol($pdo, 'tasks', 'question', '`question` VARCHAR(300) NULL');
    addCol($pdo, 'tasks', 'type', '`type` VARCHAR(20) NULL DEFAULT \'other\'');
    addCol($pdo, 'tasks', 'price', '`price` DECIMAL(10,2) NULL DEFAULT 0');
    addCol($pdo, 'tasks', 'budget', '`budget` DECIMAL(10,2) NULL DEFAULT 0');
    addCol($pdo, 'tasks', 'status', '`status` VARCHAR(20) NULL DEFAULT \'active\'');
    addCol($pdo, 'tasks', 'url', '`url` VARCHAR(300) NULL');
    addCol($pdo, 'tasks', 'created', '`created` DATETIME NULL');

    $pdo->exec('CREATE TABLE IF NOT EXISTS submissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT NULL DEFAULT 0,
        user_id INT NULL DEFAULT 0,
        answer TEXT NULL,
        screenshot VARCHAR(255) NULL,
        status VARCHAR(20) NULL DEFAULT \'pending\',
        reject_reason VARCHAR(300) NULL,
        created DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');

    addCol($pdo, 'submissions', 'task_id', '`task_id` INT NULL DEFAULT 0');
    addCol($pdo, 'submissions', 'user_id', '`user_id` INT NULL DEFAULT 0');
    addCol($pdo, 'submissions', 'answer', '`answer` TEXT NULL');
    addCol($pdo, 'submissions', 'screenshot', '`screenshot` VARCHAR(255) NULL');
    addCol($pdo, 'submissions', 'status', '`status` VARCHAR(20) NULL DEFAULT \'pending\'');
    addCol($pdo, 'submissions', 'reject_reason', '`reject_reason` VARCHAR(300) NULL');
    addCol($pdo, 'submissions', 'created', '`created` DATETIME NULL');

    $pdo->exec('CREATE TABLE IF NOT EXISTS views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT NULL DEFAULT 0,
        user_id INT NULL DEFAULT 0,
        day DATE NULL,
        created DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');

    addCol($pdo, 'views', 'task_id', '`task_id` INT NULL DEFAULT 0');
    addCol($pdo, 'views', 'user_id', '`user_id` INT NULL DEFAULT 0');
    addCol($pdo, 'views', 'day', '`day` DATE NULL');
    addCol($pdo, 'views', 'created', '`created` DATETIME NULL');

    try {
        $st = $pdo->query('SELECT COUNT(*) AS c FROM users WHERE is_admin = 1');
        $r = $st->fetch();
        if (!$r || intval($r['c']) == 0) {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            $st = $pdo->prepare('INSERT INTO users (login, password, balance, ref_by, is_admin, created) VALUES (?, ?, 0, 0, 1, NOW())');
            $st->execute(array('admin', $hash));
        }
    } catch (PDOException $e) {
    }
}
if (!function_exists('setting')) {
    function setting($pdo, $key, $default) {
        static $cache = array();
        if (isset($cache[$key])) return $cache[$key];
        $st = $pdo->prepare('SELECT value FROM settings WHERE name = ?');
        $st->execute(array($key));
        $v = $st->fetchColumn();
        $val = ($v === false || $v === null) ? $default : $v;
        $cache[$key] = $val;
        return $val;
    }
}
if (file_exists(__DIR__.'/cron.php')) require __DIR__.'/cron.php';
