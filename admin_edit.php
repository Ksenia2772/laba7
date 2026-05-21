<?php
session_start(); 
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

$app_id = $_GET['id'] ?? 0;
if (!$app_id) {
    die('Не указан ID заявки');
}

try {
    $stmt = $pdo->prepare("SELECT * FROM applications WHERE id = ?");
    $stmt->execute([$app_id]);
    $app = $stmt->fetch();
    if (!$app) {
        die('Заявка не найдена');
    }
} catch (PDOException $e) {
    logError('Admin edit fetch error', ['message' => $e->getMessage()]);
    die('Ошибка при загрузке данных');
}

$user_languages = getUserLanguages($pdo, $app_id);

$success = '';
$error = '';

// Генерация CSRF токена
generateCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF проверка
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = "Ошибка безопасности. Неверный CSRF токен.";
    } else {
        $full_name = trim($_POST['full_name']);
        $phone = trim($_POST['phone']);
        $email = trim($_POST['email']);
        $birth_date = trim($_POST['birth_date']);
        $gender = $_POST['gender'];
        $biography = trim($_POST['biography']);
        $selected_languages = $_POST['languages'] ?? [];

        if (empty($full_name)) $error = 'ФИО обязательно';
        elseif (empty($phone)) $error = 'Телефон обязателен';
        elseif (!preg_match('/^[0-9\+\-\s\(\)]+$/', $phone)) $error = 'Некорректный формат телефона';
        elseif (empty($email)) $error = 'Email обязателен';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Некорректный email';
        elseif (empty($birth_date)) $error = 'Дата рождения обязательна';
        elseif (empty($gender)) $error = 'Выберите пол';
        elseif (empty($selected_languages)) $error = 'Выберите хотя бы один язык';

        if (!$error) {
            try {
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("
                    UPDATE applications 
                    SET full_name=?, phone=?, email=?, birth_date=?, gender=?, biography=?
                    WHERE id=?
                ");
                $stmt->execute([$full_name, $phone, $email, $birth_date, $gender, $biography, $app_id]);

                $stmt = $pdo->prepare("DELETE FROM application_languages WHERE application_id = ?");
                $stmt->execute([$app_id]);

                foreach ($selected_languages as $lang_name) {
                    $stmt = $pdo->prepare("SELECT id FROM programming_languages WHERE name = ?");
                    $stmt->execute([$lang_name]);
                    $lang_id = $stmt->fetchColumn();
                    if ($lang_id) {
                        $stmt = $pdo->prepare("INSERT INTO application_languages (application_id, language_id) VALUES (?, ?)");
                        $stmt->execute([$app_id, $lang_id]);
                    }
                }

                $pdo->commit();
                $success = '✅ Заявка успешно обновлена';
                logError("Application updated", ['id' => $app_id, 'admin' => $_SESSION['admin_login']]);
                
                $app['full_name'] = $full_name;
                $app['phone'] = $phone;
                $app['email'] = $email;
                $app['birth_date'] = $birth_date;
                $app['gender'] = $gender;
                $app['biography'] = $biography;
                $user_languages = $selected_languages;
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                logError('Admin edit save error', ['message' => $e->getMessage()]);
                $error = 'Ошибка при сохранении';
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
    <title>Редактирование заявки #<?= h($app_id) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        .container {
            max-width: 700px; margin: 0 auto; background: white; border-radius: 15px;
            padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .admin-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid #667eea; }
        .admin-header h2 { color: #333; margin: 0; }
        .back-link { color: #667eea; text-decoration: none; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; color: #2c3e50; }
        .required::after { content: " *"; color: #e74c3c; }
        input, select, textarea { width: 100%; padding: 12px; border: 2px solid #e1e1e1; border-radius: 8px; font-size: 16px; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #667eea; }
        select[multiple] { height: 150px; }
        textarea { resize: vertical; min-height: 100px; }
        .radio-group { display: flex; gap: 20px; align-items: center; }
        .radio-group div { display: flex; align-items: center; gap: 5px; }
        .radio-group input { width: auto; }
        .buttons { display: flex; gap: 15px; margin-top: 25px; }
        button { flex: 1; padding: 14px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer; }
        .cancel-btn { background: #6c757d; text-align: center; text-decoration: none; display: flex; align-items: center; justify-content: center; color: white; }
        .success-message { background: #d4edda; color: #155724; padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745; }
        .error-message { background: #f8d7da; color: #721c24; padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        .field-hint { color: #888; font-size: 12px; margin-top: 5px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="admin-header">
            <h2>✏️ Редактирование заявки #<?= h($app_id) ?></h2>
            <a href="admin.php" class="back-link">← Назад</a>
        </div>
        
        <?php if ($success): ?>
            <div class="success-message"><?= h($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="error-message"><?= h($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <?= getCsrfField() ?>
            
            <div class="form-group">
                <label class="required">ФИО:</label>
                <input type="text" name="full_name" value="<?= h($app['full_name']) ?>" required>
            </div>
            <div class="form-group">
                <label class="required">Телефон:</label>
                <input type="tel" name="phone" value="<?= h($app['phone']) ?>" required>
            </div>
            <div class="form-group">
                <label class="required">Email:</label>
                <input type="email" name="email" value="<?= h($app['email']) ?>" required>
            </div>
            <div class="form-group">
                <label class="required">Дата рождения:</label>
                <input type="date" name="birth_date" value="<?= h($app['birth_date']) ?>" required>
            </div>
            <div class="form-group">
                <label class="required">Пол:</label>
                <div class="radio-group">
                    <div><input type="radio" name="gender" value="male" <?= $app['gender'] === 'male' ? 'checked' : '' ?>> <label>Мужской</label></div>
                    <div><input type="radio" name="gender" value="female" <?= $app['gender'] === 'female' ? 'checked' : '' ?>> <label>Женский</label></div>
                </div>
            </div>
            <div class="form-group">
                <label class="required">Языки программирования:</label>
                <select name="languages[]" multiple size="6" required>
                    <?php foreach ($languages_list as $value => $label): ?>
                        <option value="<?= h($value) ?>" <?= in_array($value, $user_languages) ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="field-hint">Удерживайте Ctrl для выбора нескольких языков</div>
            </div>
            <div class="form-group">
                <label>Биография:</label>
                <textarea name="biography" rows="5"><?= h($app['biography'] ?? '') ?></textarea>
            </div>
            <div class="buttons">
                <button type="submit">💾 Сохранить изменения</button>
                <a href="admin.php" class="cancel-btn">❌ Отмена</a>
            </div>
        </form>
    </div>
</body>
</html>