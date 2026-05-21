<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

$admin_login = $_SESSION['admin_login'];

$message = '';
$error = '';

// CSRF защита для удаления
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    // Проверка CSRF токена для GET запроса
    if (!isset($_GET['csrf_token']) || !verifyCsrfToken($_GET['csrf_token'])) {
        $error = "Ошибка безопасности. Неверный CSRF токен.";
    } else {
        $id = (int)$_GET['delete'];
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("DELETE FROM application_languages WHERE application_id = ?");
            $stmt->execute([$id]);
            $stmt = $pdo->prepare("DELETE FROM applications WHERE id = ?");
            $stmt->execute([$id]);
            $pdo->commit();
            $message = "Запись #$id успешно удалена";
            logError("Application deleted", ['id' => $id, 'admin' => $admin_login]);
        } catch (PDOException $e) {
            $pdo->rollBack();
            logError('Delete error', ['message' => $e->getMessage()]);
            $error = "Ошибка при удалении";
        }
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin_login.php');
    exit;
}

function truncateText($text, $length = 50) {
    if (empty($text)) return '';
    if (strlen($text) <= $length) return $text;
    return h(substr($text, 0, $length)) . '...';
}

$applications = getAllApplications($pdo);
$total_count = count($applications);
$language_stats = getLanguageStats($pdo);
$csrf_token = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель администратора</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        .header {
            background: white; padding: 20px 30px; border-radius: 15px; margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2); display: flex; justify-content: space-between;
            align-items: center; flex-wrap: wrap; gap: 15px;
        }
        .header h1 { color: #333; font-size: 1.8em; }
        .admin-info { color: #666; }
        .admin-info strong { color: #667eea; }
        .logout-btn {
            background: #dc3545;
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            margin-left: 15px;
        }
        .logout-btn:hover { background: #c82333; }
        .stats-container {
            background: white; padding: 20px 30px; border-radius: 15px; margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .stats-container h2 { color: #333; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #667eea; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 15px; }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px;
            border-radius: 10px; text-align: center; transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-card .lang-name { font-size: 16px; font-weight: bold; margin-bottom: 8px; }
        .stat-card .lang-count { font-size: 28px; font-weight: bold; }
        .total-card { background: #2c3e50; }
        .message { background: #d4edda; color: #155724; padding: 15px 20px; border-radius: 10px; margin-bottom: 20px; border-left: 4px solid #28a745; }
        .error { background: #f8d7da; color: #721c24; padding: 15px 20px; border-radius: 10px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        .table-container { background: white; border-radius: 15px; overflow-x: auto; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e1e1e1; }
        th { background: #f8f9fa; color: #333; font-weight: 600; }
        tr:hover { background: #f5f5f5; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { display: inline-block; padding: 6px 12px; border-radius: 5px; text-decoration: none; font-size: 13px; transition: all 0.2s; }
        .btn-edit { background: #ffc107; color: #333; }
        .btn-edit:hover { background: #e0a800; }
        .btn-delete { background: #dc3545; color: white; }
        .btn-delete:hover { background: #c82333; }
        .back-link { display: inline-block; margin-top: 20px; padding: 12px 24px; background: #6c757d; color: white; text-decoration: none; border-radius: 8px; }
        .badge { display: inline-block; padding: 3px 8px; background: #e9ecef; border-radius: 12px; font-size: 12px; margin: 2px; }
        .admin-menu { margin-top: 20px; text-align: center; }
        .admin-menu a { display: inline-block; margin: 0 10px; padding: 10px 20px; background: #28a745; color: white; text-decoration: none; border-radius: 8px; }
        .empty-row td { text-align: center; padding: 40px; color: #999; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>👑 Панель администратора</h1>
            <div class="admin-info">
                Вы вошли как: <strong><?= h($admin_login) ?></strong>
                <a href="?logout=1" class="logout-btn" onclick="return confirm('Выйти из админ-панели?')">🚪 Выход</a>
            </div>
        </div>
        
        <?php if ($message): ?>
            <div class="message"><?= h($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="error"><?= h($error) ?></div>
        <?php endif; ?>
        
        <div class="stats-container">
            <h2>📊 Статистика по языкам программирования</h2>
            <div class="stats-grid">
                <?php foreach ($language_stats as $stat): ?>
                    <div class="stat-card">
                        <div class="lang-name"><?= h($stat['name']) ?></div>
                        <div class="lang-count"><?= h($stat['count']) ?></div>
                        <div style="font-size: 12px;">пользователей</div>
                    </div>
                <?php endforeach; ?>
                <div class="stat-card total-card">
                    <div class="lang-name">📋 Всего</div>
                    <div class="lang-count"><?= h($total_count) ?></div>
                    <div style="font-size: 12px;">заявок</div>
                </div>
            </div>
        </div>
        
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ФИО</th>
                        <th>Телефон</th>
                        <th>Email</th>
                        <th>Дата рождения</th>
                        <th>Пол</th>
                        <th>Языки</th>
                        <th>Биография</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($applications)): ?>
                        <tr class="empty-row">
                            <td colspan="9">Нет данных для отображения</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($applications as $app): ?>
                            <?php $user_langs = getUserLanguages($pdo, $app['id']); ?>
                            <tr>
                                <td><?= h($app['id']) ?></td>
                                <td><?= h($app['full_name']) ?></td>
                                <td><?= h($app['phone']) ?></td>
                                <td><?= h($app['email']) ?></td>
                                <td><?= h($app['birth_date']) ?></td>
                                <td><?= $app['gender'] === 'male' ? 'Мужской' : 'Женский' ?></td>
                                <td>
                                    <?php foreach ($user_langs as $lang): ?>
                                        <span class="badge"><?= h($lang) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td><?= truncateText($app['biography'] ?? '', 50) ?></td>
                                <td class="actions">
                                    <a href="admin_edit.php?id=<?= h($app['id']) ?>" class="btn btn-edit">✏️ Ред.</a>
                                    <a href="?delete=<?= h($app['id']) ?>&csrf_token=<?= h($csrf_token) ?>" class="btn btn-delete" onclick="return confirm('Удалить запись?')">🗑️ Удалить</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="admin-menu">
            <a href="create_admin.php">👥 Управление администраторами</a>
        </div>
        
        <a href="index.php" class="back-link">← Вернуться на главную</a>
    </div>
</body>
</html>