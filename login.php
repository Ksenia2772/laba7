<?php
session_start();
require_once 'config.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header('Location: index.php');
    exit;
}

if (isset($_SESSION['user_id'])) {
    header('Location: edit.php');
    exit;
}

$error = '';

// Генерация CSRF токена
generateCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF проверка
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = 'Ошибка безопасности. Пожалуйста, обновите страницу.';
    } else {
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($login === '' || $password === '') {
            $error = 'Заполните логин и пароль';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id, login, password_hash FROM users WHERE login = ?");
                $stmt->execute([$login]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['login'] = $user['login'];
                    header('Location: edit.php');
                    exit;
                } else {
                    logError('Failed user login attempt', ['login' => $login]);
                    $error = 'Неверный логин или пароль';
                }
            } catch (PDOException $e) {
                logError('User login error', ['message' => $e->getMessage()]);
                $error = 'Ошибка при входе. Пожалуйста, попробуйте позже.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход для редактирования</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .login-container {
            max-width: 500px;
            width: 100%;
            background: white;
            border-radius: 15px;
            padding: 35px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        h2 { color: #333; margin-bottom: 25px; text-align: center; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #2c3e50; }
        .form-group input { width: 100%; padding: 12px; border: 2px solid #e1e1e1; border-radius: 8px; font-size: 16px; }
        .form-group input:focus { outline: none; border-color: #667eea; }
        button { width: 100%; padding: 14px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer; transition: transform 0.2s; margin-bottom: 15px; }
        button:hover { transform: translateY(-2px); }
        .back-link { display: block; text-align: center; color: #667eea; text-decoration: none; margin-top: 15px; }
        .error-message { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>🔐 Вход для редактирования</h2>
        
        <?php if ($error): ?>
            <div class="error-message"><?= h($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <?= getCsrfField() ?>
            
            <div class="form-group">
                <label>Логин:</label>
                <input type="text" name="login" required>
            </div>
            <div class="form-group">
                <label>Пароль:</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit">Войти</button>
        </form>
        
        <a href="index.php" class="back-link">← Вернуться к форме</a>
    </div>
</body>
</html>