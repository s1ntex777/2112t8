<?php
// Plik: logout.php
require_once __DIR__ . '/security.php';

start_secure_session();

// Wyczyść wszystkie zmienne sesji
$_SESSION = [];

// Zniszcz sesję
session_destroy();

// Przekieruj na stronę główną
header('Location: /');
exit;