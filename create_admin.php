<?php
session_start();
require_once 'config.php';

// Проверяем авторизацию администратора
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

$message = '';
$error = '';

// Генерация CSRF токена
generateCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF проверка
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = "Ошибка безопасности. Неверный CSRF токен.";
    } elseif (isset($_POST['create'])) {
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        
        if (empty($login)) $error = "Введите логин";
        elseif (strlen($login) < 3) $error = "Логин должен быть не менее 3 символов";
        elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $login)) $error = "Логин может содержать только буквы, цифры и подчеркивание";
        elseif (empty($password)) $error = "Введите пароль";
        elseif ($password !== $confirm) $error = "Пароли не совпадают";
        elseif (strlen($password) < 6) $error = "Пароль должен быть не менее 6 символов";
        else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO admin_users (login, password_hash) VALUES (?, ?)");
                $stmt->execute([$login, $password_hash]);
                $message = "✅ Администратор '$login' успешно создан!";
                logError("Admin created", ['login' => $login, 'created_by' => $_SESSION['admin_login']]);
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) $error = "❌ Администратор с логином '$login' уже существует";
                else {
                    logError('Admin creation error', ['message' => $e->getMessage()]);
                    $error = "❌ Ошибка при создании администратора";
                }
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $login = trim($_POST['login'] ?? '');
        $new_password = $_POST['new_password'] ?? '';
        $confirm_new = $_POST['confirm_new'] ?? '';
        
        if (empty($login)) $error = "Введите логин";
        elseif (empty($new_password)) $error = "Введите новый пароль";
        elseif ($new_password !== $confirm_new) $error = "Пароли не совпадают";
        elseif (strlen($new_password) < 6) $error = "Пароль должен быть не менее 6 символов";
        else {
            $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE admin_users SET password_hash = ? WHERE login = ?");
            $stmt->execute([$password_hash, $login]);
            if ($stmt->rowCount() > 0) {
                $message = "✅ Пароль для '$login' успешно изменён";
                logError("Password changed", ['login' => $login, 'changed_by' => $_SESSION['admin_login']]);
            } else $error = "❌ Администратор '$login' не найден";
        }
    }
}

if (isset($_GET['delete']) && isset($_GET['csrf_token'])) {
    if (!verifyCsrfToken($_GET['csrf_token'])) {
        $error = "Ошибка безопасности. Неверный CSRF токен.";
    } else {
        $login_to_delete = $_GET['delete'];
        if ($login_to_delete === 'admin') $error = "❌ Нельзя удалить основного администратора 'admin'";
        else {
            try {
                $stmt = $pdo->prepare("DELETE FROM admin_users WHERE login = ?");
                $stmt->execute([$login_to_delete]);
                $message = "✅ Администратор '$login_to_delete' удалён";
                logError("Admin deleted", ['login' => $login_to_delete, 'deleted_by' => $_SESSION['admin_login']]);
            } catch (PDOException $e) {
                logError('Admin deletion error', ['message' => $e->getMessage()]);
                $error = "❌ Ошибка при удалении администратора";
            }
        }
    }
}

$admins = $pdo->query("SELECT id, login, created_at FROM admin_users ORDER BY id")->fetchAll();
$csrf_token = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление администраторами</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        .container { max-width: 1000px; margin: 0 auto; }
        .card { background: white; border-radius: 15px; padding: 30px; margin-bottom: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        h1, h2 { color: #333; margin-bottom: 20px; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
        .message { background: #d4edda; color: #155724; padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745; }
        .error { background: #f8d7da; color: #721c24; padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: 600; color: #2c3e50; }
        input { width: 100%; padding: 10px; border: 2px solid #e1e1e1; border-radius: 8px; font-size: 14px; }
        input:focus { outline: none; border-color: #667eea; }
        button { padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e1e1e1; }
        th { background: #f8f9fa; }
        .delete-link { color: #dc3545; text-decoration: none; padding: 4px 8px; border-radius: 4px; background: #fee; }
        hr { margin: 20px 0; border: none; border-top: 1px solid #e1e1e1; }
        .back-link { display: inline-block; margin-top: 15px; color: #667eea; text-decoration: none; }
        .note { background: #fff3cd; padding: 10px; border-radius: 8px; margin-top: 20px; font-size: 13px; color: #856404; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; }
        @media (max-width: 768px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>👑 Управление администраторами</h1>
            
            <?php if ($message): ?>
                <div class="message"><?= h($message) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="error"><?= h($error) ?></div>
            <?php endif; ?>
            
            <div class="grid-2">
                <div>
                    <h2>➕ Создать администратора</h2>
                    <form method="POST">
                        <?= getCsrfField() ?>
                        <div class="form-group"><label>Логин:</label><input type="text" name="login" required pattern="[a-zA-Z0-9_]+"></div>
                        <div class="form-group"><label>Пароль:</label><input type="password" name="password" required minlength="6"></div>
                        <div class="form-group"><label>Подтверждение:</label><input type="password" name="confirm_password" required></div>
                        <button type="submit" name="create">Создать</button>
                    </form>
                </div>
                <div>
                    <h2>🔄 Сменить пароль</h2>
                    <form method="POST">
                        <?= getCsrfField() ?>
                        <div class="form-group"><label>Логин:</label><input type="text" name="login" required></div>
                        <div class="form-group"><label>Новый пароль:</label><input type="password" name="new_password" required minlength="6"></div>
                        <div class="form-group"><label>Подтверждение:</label><input type="password" name="confirm_new" required></div>
                        <button type="submit" name="change_password">Сменить пароль</button>
                    </form>
                </div>
            </div>
            
            <hr>
            
            <h2>📋 Список администраторов</h2>
            <table>
                <thead><tr><th>ID</th><th>Логин</th><th>Дата создания</th><th>Действия</th></tr></thead>
                <tbody>
                    <?php foreach ($admins as $admin): ?>
                        <tr>
                            <td><?= h($admin['id']) ?></td>
                            <td><?= h($admin['login']) ?></td>
                            <td><?= h($admin['created_at']) ?></td>
                            <td>
                                <?php if ($admin['login'] !== 'admin'): ?>
                                    <a href="?delete=<?= urlencode($admin['login']) ?>&csrf_token=<?= h($csrf_token) ?>" class="delete-link" onclick="return confirm('Удалить администратора?')">🗑️ Удалить</a>
                                <?php else: ?>
                                    <span style="color: #999;">(основной)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div class="note"><strong>⚠️ Внимание:</strong> Пользователь <strong>admin</strong> является основным и не может быть удалён.</div>
            <a href="admin.php" class="back-link">← Вернуться в админ-панель</a>
        </div>
    </div>
</body>
</html>