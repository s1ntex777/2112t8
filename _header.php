<?php
// Plik: _header.php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/security.php';
    start_secure_session();
}
?><!doctype html>
<html lang="pl" data-theme="dark">
<head>
<meta charset="utf--8">
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Kapsuła Czasu 2112<?= isset($page_title) ? ' - ' . e($page_title) : '' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Roboto+Condensed:wght@300;400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div id="star-bg"></div>
<div id="star-bg2"></div>
<div class="wrap">
  
  <header class="main-header">
      
      <div class="top-bar">
          <div class="user-info">
              <?php if (isset($_SESSION['user_id'])): ?>
                  <span>Cześć, <a href="/profile.php?user=<?= e($_SESSION['username']) ?>"><?= e($_SESSION['username']) ?></a>!</span>
                  <a href="/logout.php">Wyloguj</a>
              <?php else: ?>
                  <a href="/login.php">Zaloguj</a>
                  <a href="/register.php" class="btn-register">Zarejestruj</a>
              <?php endif; ?>
          </div>
          <button id="theme" class="theme-toggle" aria-label="Przełącz motyw">
            <svg class="icon icon-sun" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" /></svg>
            <svg class="icon icon-moon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25c0 5.385 4.365 9.75 9.75 9.75 2.572 0 4.92-.99 6.752-2.648z" /></svg>
          </button>
      </div>

      <div class="brand">
          <h1><a href="/">Ocalmy to, co ma wartość</a></h1>
          <?php if(!($is_single_view ?? false)): ?>
          <p>Internet zalewają miliardy treści, które jutro przepadną bez śladu. Komisja poszukuje tych, które powinny przetrwać do 2112 roku – słów, obrazów, dźwięków i pomysłów wartych ocalenia.</p>
          <?php endif; ?>
      </div>
      
      <nav class="main-nav">
          <a href="/misja.php">O Misji</a>
          <a href="/ranking.php">Ranking</a>
      </nav>
  </header>