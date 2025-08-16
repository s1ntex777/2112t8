<?php
// Plik: login.php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

start_secure_session();

// Jeśli użytkownik jest już zalogowany, przekieruj go na stronę główną
if (!empty($_SESSION['user_id'])) {
    header('Location: /');
    exit;
}

$error = null;
$success_message = null;

// Wyświetl komunikat po pomyślnej rejestracji
if (isset($_GET['registered'])) {
    $success_message = 'Rejestracja zakończona sukcesem! Możesz się teraz zalogować.';
}

// Sprawdź, czy formularz został wysłany
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Wszystkie pola są wymagane.';
    } else {
        // Znajdź użytkownika po nazwie lub emailu
        $stmt = db()->prepare('SELECT * FROM users WHERE username = :u OR email = :u');
        $stmt->execute([':u' => $username]);
        $user = $stmt->fetch();

        // Sprawdź, czy użytkownik istnieje i czy hasło jest poprawne
        if ($user && password_verify($password, $user['password_hash'])) {
            // Pomyślne logowanie: zregeneruj ID sesji i zapisz dane użytkownika
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];

            // Przekieruj na stronę główną
            header('Location: /');
            exit;
        } else {
            $error = 'Nieprawidłowa nazwa użytkownika, email lub hasło.';
        }
    }
}
?>
<!doctype html>
<html lang="pl" data-theme="dark">
<head>
    <meta charset="utf-8">
    <title>Logowanie — Kapsuła Czasu 2112</title>
    <link rel="stylesheet" href="/assets/style.css">
    <style>
        /* Proste style dla formularza, możesz je przenieść do style.css */
        .auth-form { max-width: 400px; margin: 80px auto; padding: 24px; background: var(--dark-card-bg); border: 1px solid var(--dark-border); border-radius: var(--radius); }
        .auth-form h2 { text-align: center; margin-top: 0; }
        .form-group { margin-bottom: 16px; }
        .form-group input { width: 100%; }
        .form-error { color: #fca5a5; background: rgba(153, 27, 27, 0.3); padding: 12px; border-radius: 8px; margin-bottom: 16px; }
        .form-success { color: #86efac; background: rgba(22, 101, 52, 0.3); padding: 12px; border-radius: 8px; margin-bottom: 16px; }
        .form-link { text-align: center; margin-top: 16px; opacity: 0.8; }
        .form-link a { color: inherit; }
    </style>
</head>
<body>
    <div class="wrap">
        <form method="post" class="auth-form">
            <h2>Zaloguj się</h2>

            <?php if ($error): ?>
                <div class="form-error"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($success_message): ?>
                <div class="form-success"><?= e($success_message) ?></div>
            <?php endif; ?>

            <div class="form-group">
                <input type="text" name="username" placeholder="Nazwa użytkownika lub e-mail" required>
            </div>
            <div class="form-group">
                <input type="password" name="password" placeholder="Hasło" required>
            </div>
            <button type="submit" class="btn">Zaloguj</button>
            <div class="form-link">
                Nie masz konta? <a href="register.php">Zarejestruj się</a>
            </div>
        </form>
    </div>
</body>
</html>