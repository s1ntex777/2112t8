<?php
// Plik: register.php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

start_secure_session();

// Jeśli użytkownik jest już zalogowany, przekieruj go na stronę główną
if (!empty($_SESSION['user_id'])) {
    header('Location: /');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    // --- Walidacja ---
    if (empty($username) || empty($email) || empty($password)) {
        $errors[] = 'Wszystkie pola są wymagane.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Proszę podać poprawny adres e-mail.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Hasło musi mieć co najmniej 8 znaków.';
    }
    if ($password !== $password_confirm) {
        $errors[] = 'Hasła nie są identyczne.';
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = 'Nazwa użytkownika może zawierać tylko litery, cyfry i podkreślenia.';
    }

    // Jeśli nie ma błędów walidacji, sprawdź, czy użytkownik już istnieje
    if (empty($errors)) {
        $stmt = db()->prepare('SELECT id FROM users WHERE username = :u OR email = :e');
        $stmt->execute([':u' => $username, ':e' => $email]);
        if ($stmt->fetch()) {
            $errors[] = 'Użytkownik o tej nazwie lub adresie e-mail już istnieje.';
        } else {
            // Użytkownik jest unikalny - można go dodać do bazy
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $insert_stmt = db()->prepare('INSERT INTO users (username, email, password_hash) VALUES (:u, :e, :p)');
            $insert_stmt->execute([':u' => $username, ':e' => $email, ':p' => $password_hash]);

            // Przekieruj na stronę logowania z komunikatem o sukcesie
            header('Location: login.php?registered=1');
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="pl" data-theme="dark">
<head>
    <meta charset="utf-8">
    <title>Rejestracja — Kapsuła Czasu 2112</title>
    <link rel="stylesheet" href="/assets/style.css">
    <style>
        /* Te same style co w login.php */
        .auth-form { max-width: 400px; margin: 80px auto; padding: 24px; background: var(--dark-card-bg); border: 1px solid var(--dark-border); border-radius: var(--radius); }
        .auth-form h2 { text-align: center; margin-top: 0; }
        .form-group { margin-bottom: 16px; }
        .form-group input { width: 100%; }
        .form-error { color: #fca5a5; background: rgba(153, 27, 27, 0.3); padding: 12px; border-radius: 8px; margin-bottom: 16px; list-style-type: none; padding-left: 12px;}
        .form-link { text-align: center; margin-top: 16px; opacity: 0.8; }
        .form-link a { color: inherit; }
    </style>
</head>
<body>
    <div class="wrap">
        <form method="post" class="auth-form">
            <h2>Stwórz konto</h2>

            <?php if (!empty($errors)): ?>
                <ul class="form-error">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <div class="form-group">
                <input type="text" name="username" placeholder="Nazwa użytkownika" value="<?= e($username ?? '') ?>" required>
            </div>
            <div class="form-group">
                <input type="email" name="email" placeholder="E-mail" value="<?= e($email ?? '') ?>" required>
            </div>
            <div class="form-group">
                <input type="password" name="password" placeholder="Hasło (min. 8 znaków)" required>
            </div>
            <div class="form-group">
                <input type="password" name="password_confirm" placeholder="Powtórz hasło" required>
            </div>
            <button type="submit" class="btn">Zarejestruj</button>
            <div class="form-link">
                Masz już konto? <a href="login.php">Zaloguj się</a>
            </div>
        </form>
    </div>
</body>
</html>