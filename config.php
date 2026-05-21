<?php
$db_host = 'localhost';
$db_user = 'u82194';
$db_pass = '8381502';
$db_name = 'u82194';

// Настройки безопасности
define('DEBUG_MODE', false); // Включить false на продакшене
define('LOG_FILE', __DIR__ . '/logs/error.log');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf']);

// Создание директории для логов
if (!is_dir(__DIR__ . '/logs')) {
    mkdir(__DIR__ . '/logs', 0755, true);
}

// Функция логирования ошибок
function logError($message, $context = []) {
    $logEntry = date('[Y-m-d H:i:s]') . ' ' . $message;
    if (!empty($context)) {
        $logEntry .= ' ' . json_encode($context);
    }
    $logEntry .= PHP_EOL;
    file_put_contents(LOG_FILE, $logEntry, FILE_APPEND);
}

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false); // Доп. защита от SQL инъекций
} catch (PDOException $e) {
    logError('Database connection error', ['message' => $e->getMessage()]);
    if (DEBUG_MODE) {
        die("Ошибка подключения к базе данных: " . $e->getMessage());
    } else {
        die("Извините, возникла техническая проблема. Пожалуйста, попробуйте позже.");
    }
}

// Функция для безопасного вывода
function h($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

// CSRF защита
session_start();

function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        return false;
    }
    return true;
}

function getCsrfField() {
    return '<input type="hidden" name="csrf_token" value="' . h(generateCsrfToken()) . '">';
}

// Функция для генерации логина пользователя
function generateLogin($full_name) {
    $clean_name = preg_replace('/[^a-zA-Z]/', '', $full_name);
    if (strlen($clean_name) < 4) {
        $clean_name = 'user';
    }
    $login = substr($clean_name, 0, 4);
    $login .= rand(100, 999);
    return strtolower($login);
}

// Функция для генерации пароля пользователя
function generatePassword($length = 10) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
    $password = '';
    $max = strlen($chars) - 1;
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, $max)];
    }
    return $password;
}

// Функция для получения всех языков
function getAllLanguages($pdo) {
    $stmt = $pdo->query("SELECT id, name FROM programming_languages ORDER BY name");
    return $stmt->fetchAll();
}

// Функция для получения языков пользователя по application_id
function getUserLanguages($pdo, $application_id) {
    $stmt = $pdo->prepare("
        SELECT pl.name FROM application_languages al
        JOIN programming_languages pl ON al.language_id = pl.id
        WHERE al.application_id = ?
    ");
    $stmt->execute([$application_id]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Функция для получения всех заявок
function getAllApplications($pdo) {
    $stmt = $pdo->query("
        SELECT a.* FROM applications a 
        ORDER BY a.id DESC
    ");
    return $stmt->fetchAll();
}

// Функция для статистики по языкам
function getLanguageStats($pdo) {
    $stmt = $pdo->query("
        SELECT pl.name, COUNT(al.language_id) as count
        FROM programming_languages pl
        LEFT JOIN application_languages al ON pl.id = al.language_id
        GROUP BY pl.id
        ORDER BY count DESC, pl.name
    ");
    return $stmt->fetchAll();
}

// Функция проверки администратора
function checkAdminAuth($pdo, $login, $password) {
    $stmt = $pdo->prepare("SELECT id, login, password_hash FROM admin_users WHERE login = ?");
    $stmt->execute([$login]);
    $admin = $stmt->fetch();
    
    if ($admin && password_verify($password, $admin['password_hash'])) {
        return true;
    }
    return false;
}

// Безопасная загрузка файла
function uploadFile($file, $allowedExtensions = ALLOWED_EXTENSIONS, $maxSize = MAX_FILE_SIZE) {
    $errors = [];
    
    // Проверка на ошибки загрузки
    if ($file['error'] !== UPLOAD_ERR_OK) {
        switch ($file['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $errors[] = "Файл слишком большой. Максимальный размер: " . ($maxSize / 1024 / 1024) . " MB";
                break;
            default:
                $errors[] = "Ошибка при загрузке файла";
        }
        return ['success' => false, 'errors' => $errors];
    }
    
    // Проверка размера
    if ($file['size'] > $maxSize) {
        $errors[] = "Файл слишком большой. Максимальный размер: " . ($maxSize / 1024 / 1024) . " MB";
    }
    
    // Проверка типа файла
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions)) {
        $errors[] = "Недопустимый тип файла. Разрешены: " . implode(', ', $allowedExtensions);
    }
    
    // Проверка MIME-типа (дополнительная защита)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    $allowedMimes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'pdf' => 'application/pdf'
    ];
    
    if (isset($allowedMimes[$extension]) && $mimeType !== $allowedMimes[$extension]) {
        $errors[] = "Файл поврежден или имеет неверный тип";
    }
    
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    // Создание безопасного имени файла
    $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
    $uploadPath = UPLOAD_DIR . $safeName;
    
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return ['success' => true, 'filename' => $safeName];
    } else {
        $errors[] = "Ошибка при сохранении файла";
        return ['success' => false, 'errors' => $errors];
    }
}

$languages_list = [
    'pascal' => 'Pascal', 'c' => 'C', 'cpp' => 'C++', 'javascript' => 'JavaScript',
    'php' => 'PHP', 'python' => 'Python', 'java' => 'Java', 'haskell' => 'Haskell',
    'clojure' => 'Clojure', 'prolog' => 'Prolog', 'scala' => 'Scala'
];
?>