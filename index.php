<?php
session_start();
require_once 'config.php';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_form'])) {
    // CSRF проверка
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error_message = "Ошибка безопасности. Пожалуйста, обновите страницу и попробуйте снова.";
    } else {
        $full_name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $birth_date = $_POST['birth_date'] ?? '';
        $gender = $_POST['gender'] ?? '';
        $biography = trim($_POST['biography'] ?? '');
        $contract_accepted = isset($_POST['contract_accepted']) ? 1 : 0;
        $languages = $_POST['languages'] ?? [];
        
        $errors = [];
        
        // Валидация
        if (empty($full_name)) $errors[] = "ФИО обязательно";
        if (empty($phone)) $errors[] = "Телефон обязателен";
        if (!preg_match('/^[0-9\+\-\s\(\)]+$/', $phone)) $errors[] = "Некорректный формат телефона";
        if (empty($email)) $errors[] = "Email обязателен";
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Некорректный email";
        if (empty($birth_date)) $errors[] = "Дата рождения обязательна";
        if (empty($gender)) $errors[] = "Выберите пол";
        if (!$contract_accepted) $errors[] = "Необходимо согласие на обработку данных";
        if (empty($languages)) $errors[] = "Выберите хотя бы один язык";
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                
                $login = generateLogin($full_name);
                $password = generatePassword();
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("INSERT INTO users (login, password_hash) VALUES (?, ?)");
                $stmt->execute([$login, $password_hash]);
                $user_id = $pdo->lastInsertId();
                
                $stmt = $pdo->prepare("
                    INSERT INTO applications (full_name, phone, email, birth_date, gender, biography, contract_accepted, user_id) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$full_name, $phone, $email, $birth_date, $gender, $biography, $contract_accepted, $user_id]);
                $application_id = $pdo->lastInsertId();
                
                $lang_stmt = $pdo->prepare("INSERT INTO application_languages (application_id, language_id) VALUES (?, ?)");
                foreach ($languages as $lang_name) {
                    $lang_id_stmt = $pdo->prepare("SELECT id FROM programming_languages WHERE name = ?");
                    $lang_id_stmt->execute([$lang_name]);
                    $lang_id = $lang_id_stmt->fetchColumn();
                    if ($lang_id) {
                        $lang_stmt->execute([$application_id, $lang_id]);
                    }
                }
                
                $pdo->commit();
                
                $_SESSION['temp_login'] = $login;
                $_SESSION['temp_password'] = $password;
                $_SESSION['temp_full_name'] = $full_name;
                
                header('Location: success.php');
                exit;
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                logError('Application submission error', ['message' => $e->getMessage(), 'user' => $full_name]);
                $errors[] = "Ошибка при сохранении. Пожалуйста, попробуйте позже.";
            }
        }
        
        $error_message = implode("<br>", array_map('h', $errors));
    }
}

// Обновляем CSRF токен
generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрационная анкета</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        .container { max-width: 700px; margin: 0 auto; background: white; border-radius: 15px; padding: 35px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        h1 { color: #333; margin-bottom: 25px; text-align: center; }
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
        .checkbox { display: flex; align-items: center; gap: 10px; }
        .checkbox input { width: auto; }
        button { width: 100%; padding: 14px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer; transition: transform 0.2s; margin-top: 10px; }
        button:hover { transform: translateY(-2px); }
        .error-message { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        .admin-link { text-align: center; margin-top: 20px; }
        .admin-link a { color: #667eea; text-decoration: none; }
        .field-hint { color: #888; font-size: 12px; margin-top: 5px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>📝 Регистрационная анкета</h1>
        
        <?php if ($error_message): ?>
            <div class="error-message"><?= $error_message ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <?= getCsrfField() ?>
            
            <div class="form-group">
                <label class="required">ФИО:</label>
                <input type="text" name="full_name" required value="<?= h($_POST['full_name'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="required">Телефон:</label>
                <input type="tel" name="phone" required value="<?= h($_POST['phone'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="required">Email:</label>
                <input type="email" name="email" required value="<?= h($_POST['email'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="required">Дата рождения:</label>
                <input type="date" name="birth_date" required value="<?= h($_POST['birth_date'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label class="required">Пол:</label>
                <div class="radio-group">
                    <div><input type="radio" name="gender" value="male" <?= ($_POST['gender'] ?? '') === 'male' ? 'checked' : '' ?>> <label>Мужской</label></div>
                    <div><input type="radio" name="gender" value="female" <?= ($_POST['gender'] ?? '') === 'female' ? 'checked' : '' ?>> <label>Женский</label></div>
                </div>
            </div>
            
            <div class="form-group">
                <label class="required">Любимые языки программирования:</label>
                <select name="languages[]" multiple size="6" required>
                    <?php foreach ($languages_list as $value => $label): ?>
                        <option value="<?= h($value) ?>" <?= (isset($_POST['languages']) && in_array($value, $_POST['languages'])) ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="field-hint">Удерживайте Ctrl для выбора нескольких языков</div>
            </div>
            
            <div class="form-group">
                <label>Биография:</label>
                <textarea name="biography" rows="5"><?= h($_POST['biography'] ?? '') ?></textarea>
            </div>
            
            <div class="form-group">
                <div class="checkbox">
                    <input type="checkbox" name="contract_accepted" value="1" required>
                    <label>Я согласен на обработку персональных данных</label>
                </div>
            </div>
            
            <button type="submit" name="submit_form">📨 Отправить заявку</button>
        </form>
        
        <div class="admin-link">
            <a href="login.php">🔐 Вход для редактирования</a> | 
            <a href="admin_login.php">👑 Админ-панель</a>
        </div>
    </div>
</body>
</html>