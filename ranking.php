<?php
// Plik: ranking.php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

// Pobierz wszystkich użytkowników, posortowanych po liczbie punktów
$stmt = db()->prepare('SELECT username, points, created_at FROM users ORDER BY points DESC, created_at ASC');
$stmt->execute();
$users = $stmt->fetchAll();

$page_title = 'Ranking Użytkowników';
$is_single_view = true;
require_once __DIR__ . '/_header.php';
?>

<main class="panel">
    <section>
        <h2>Ranking Użytkowników</h2>
        <p style="text-align: center; opacity: 0.8; margin-top: -10px; margin-bottom: 40px;">Użytkownicy z największym wkładem w archiwum Kapsuły Czasu.</p>
        
        <div style="max-width: 800px; margin: 0 auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="border-bottom: 1px solid var(--dark-border);">
                        <th style="padding: 12px; text-align: left; width: 60px;">#</th>
                        <th style="padding: 12px; text-align: left;">Użytkownik</th>
                        <th style="padding: 12px; text-align: right;">Punkty</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $index => $user): ?>
                        <tr style="border-bottom: 1px solid var(--dark-border);">
                            <td style="padding: 15px 12px; font-weight: bold;"><?= $index + 1 ?></td>
                            <td style="padding: 15px 12px;">
                                <a href="/profile.php?user=<?= e($user['username']) ?>" class="content-inline-link" style="font-weight: bold; font-size: 16px;">
                                    <?= e($user['username']) ?>
                                </a>
                            </td>
                            <td style="padding: 15px 12px; text-align: right; font-weight: bold; font-size: 18px;" class="points-plus">
                                <?= (int)$user['points'] ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (empty($users)): ?>
                <p style="text-align: center; padding: 40px 0; opacity: 0.7;">Ranking jest jeszcze pusty.</p>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/_footer.php'; ?>