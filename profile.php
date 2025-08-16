<?php
// Plik: profile.php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

// Pobierz nazwę użytkownika z adresu URL
$username = trim($_GET['user'] ?? '');
if (empty($username)) {
    http_response_code(404);
    die('Nie podano nazwy użytkownika.');
}

$pdo = db();

// 1. Pobierz podstawowe dane użytkownika
$stmt_user = $pdo->prepare('SELECT id, username, points, created_at FROM users WHERE username = :u');
$stmt_user->execute([':u' => $username]);
$user = $stmt_user->fetch();

if (!$user) {
    http_response_code(404);
    die('Użytkownik o podanej nazwie nie istnieje.');
}

// 2. Pobierz historię punktów użytkownika
$stmt_history = $pdo->prepare(
    'SELECT h.points_awarded, h.reason, h.awarded_at, h.related_entry_id, e.content 
     FROM point_history h
     LEFT JOIN entries e ON e.id = h.related_entry_id
     WHERE h.user_id = :user_id ORDER BY h.awarded_at DESC'
);
$stmt_history->execute([':user_id' => $user['id']]);
$point_history = $stmt_history->fetchAll();

// 3. Pobierz wszystkie zatwierdzone wpisy użytkownika
$stmt_entries = $pdo->prepare(
    'SELECT e.*, c.name as category 
     FROM entries e 
     LEFT JOIN categories c ON c.id = e.category_id 
     WHERE e.user_id = :user_id AND e.approved = 1 
     ORDER BY e.created_at DESC'
);
$stmt_entries->execute([':user_id' => $user['id']]);
$user_entries = $stmt_entries->fetchAll();


// Ustaw tytuł strony i załaduj header
$page_title = 'Profil użytkownika ' . e($user['username']);
$is_single_view = true; // Potrzebne, żeby header wiedział, że to podstrona
require_once __DIR__ . '/_header.php';
?>

<main class="panel">
    
    <section>
        <h2>Profil: <?= e($user['username']) ?></h2>
        <div style="text-align: center; opacity: 0.8; margin-bottom: 40px;">
            W Kapsule od: <?= date('d.m.Y', strtotime($user['created_at'])) ?>
            <span style="margin: 0 10px;">•</span>
            Łączna liczba punktów: <strong class="points-plus"><?= (int)$user['points'] ?></strong>
        </div>
    </section>

    <section>
        <h3 style="text-align:center; font-weight: 400;">Dziennik Aktywności</h3>
        <?php if (empty($point_history)): ?>
            <p style="text-align: center; opacity: 0.7;">Brak historii punktów.</p>
        <?php else: ?>
            <div style="max-width: 700px; margin: 0 auto;">
                <?php foreach ($point_history as $item): ?>
                    <div class="history-item">
                        <strong class="points-plus">+<?= (int)$item['points_awarded'] ?> pkt</strong>
                        <span style="opacity: 0.6; margin: 0 8px;">•</span>
                        <?= e($item['reason']) ?>
                        <?php if ($item['related_entry_id']): ?>
                            : <a href="/?wpis=<?= (int)$item['related_entry_id'] ?>" class="content-inline-link" style="opacity: 0.8;">"<?= e(mb_strimwidth($item['content'], 0, 50, '...')) ?>"</a>
                        <?php endif; ?>
                        <div style="font-size: 12px; opacity: 0.5; margin-top: 4px;"><?= date('d.m.Y, H:i', strtotime($item['awarded_at'])) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section style="margin-top: 40px;">
        <h3 style="text-align:center; font-weight: 400;">Wpisy użytkownika (<?= count($user_entries) ?>)</h3>
        <?php if (empty($user_entries)): ?>
             <p style="text-align: center; opacity: 0.7;">Ten użytkownik nie ma jeszcze publicznych wpisów.</p>
        <?php else: ?>
            <div id="entries" class="list" data-entries='<?= e(json_encode($user_entries)) ?>'>
                </div>
        <?php endif; ?>
    </section>

</main>

<script>
// Skrypt do dynamicznego renderowania wpisów na stronie profilu
document.addEventListener('DOMContentLoaded', function() {
    const entriesContainer = document.getElementById('entries');
    if (entriesContainer && entriesContainer.dataset.entries) {
        const entriesData = JSON.parse(entriesContainer.dataset.entries);
        if (typeof buildEntryHtml === 'function') {
            entriesContainer.innerHTML = entriesData.map(entry => buildEntryHtml(entry)).join('');
        } else {
            entriesContainer.innerHTML = '<p>Błąd podczas ładowania wpisów. Spróbuj odświeżyć stronę.</p>';
            console.error('Funkcja buildEntryHtml nie jest zdefiniowana. Upewnij się, że app.js jest poprawnie załadowany.');
        }
    }
});
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>