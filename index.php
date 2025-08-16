<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

// NOWOŚĆ: Rozpoczynamy sesję na początku pliku, aby była dostępna wszędzie
start_secure_session();

function getWebsiteTitle($url) {
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_USERAGENT, 'KapsulaCzasu2112/1.0');
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        $content = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code >= 200 && $http_code < 300 && $content && preg_match('/<title[^>]*>(.*?)<\/title>/is', $content, $matches)) {
            $fetched_title = trim(htmlspecialchars_decode($matches[1], ENT_QUOTES));
            if (!empty($fetched_title)) {
                $fetched_title = preg_replace('/ \| (YouTube|Spotify)$/', '', $fetched_title);
                return $fetched_title;
            }
        }
    } catch (Exception $e) {
        return null;
    }
    return null;
}

function parseContent($text) {
    $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $text = preg_replace_callback(
        '/\[link:(.+?)\](.*?)\[\/link\]/',
        function ($matches) {
            $url = htmlspecialchars_decode($matches[1]);
            $title = $matches[2];
            return "<a href=\"{$url}\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"content-inline-link\"><strong>{$title}</strong></a>";
        },
        $text
    );
    return nl2br($text);
}

// --- Logika AJAX ---
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    switch ($_GET['ajax']) {
        case 'get_link_details':
            $bucket = $_GET['go'] ?? '';
            if (empty($bucket)) { http_response_code(400); echo json_encode(['error' => 'Missing bucket']); exit; }
            
            $stmt = db()->prepare('SELECT url FROM random_links WHERE bucket=:b AND active=1 ORDER BY RAND() LIMIT 1');
            $stmt->execute([':b' => $bucket]);
            $row = $stmt->fetch();

            if ($row && !empty($row['url'])) {
                $title = getWebsiteTitle($row['url']) ?? 'Brak tytułu (nie udało się wczytać)';
                echo json_encode(['success' => true, 'url' => $row['url'], 'title' => $title]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Brak linków w tej kategorii.']);
            }
            break;
        case 'vote':
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) { http_response_code(400); echo json_encode(['error' => 'Invalid ID']); exit; }
            if (!isset($_SESSION['voted_posts'])) { $_SESSION['voted_posts'] = []; }
            if (in_array($id, $_SESSION['voted_posts'])) { http_response_code(403); echo json_encode(['error' => 'Already voted']); exit; }
            $stmt = db()->prepare('UPDATE entries SET votes = votes + 1 WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $_SESSION['voted_posts'][] = $id;
            $stmt = db()->prepare('SELECT votes FROM entries WHERE id = :id');
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'new_votes' => $stmt->fetchColumn()]);
            break;
        case 'entries':
            $category = trim($_GET['category'] ?? 'Wszystkie');
            $sort = trim($_GET['sort'] ?? 'newest');
            $orderBy = ($sort === 'popular') ? 'e.votes DESC, e.created_at DESC' : 'e.created_at DESC';

            // NOWOŚĆ: Zmodyfikowane zapytanie, aby pobierać też nazwę użytkownika (author_username)
            $baseQuery = "SELECT e.*, c.name as category, u.username as author_username FROM entries e LEFT JOIN categories c ON c.id=e.category_id LEFT JOIN users u ON u.id = e.user_id WHERE e.approved=1";
            
            if ($category === 'Wszystkie') {
                $q = db()->query("$baseQuery ORDER BY $orderBy LIMIT 200");
                echo json_encode($q->fetchAll());
            } else {
                $stmt = db()->prepare("$baseQuery AND c.name = :name ORDER BY $orderBy LIMIT 200");
                $stmt->execute([':name' => $category]);
                echo json_encode($stmt->fetchAll());
            }
            break;
    }
    exit;
}

// --- Logika POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_message') {
    if (!csrf_check($_POST['csrf'] ?? '')) { http_response_code(400); die('CSRF'); }
    $content = trim($_POST['content'] ?? '');
    $author  = trim($_POST['author'] ?? '');
    $cat     = (int)($_POST['category_id'] ?? 0);

    // NOWOŚĆ: Pobieramy ID zalogowanego użytkownika z sesji
    $userId = $_SESSION['user_id'] ?? null;

    if ($content === '' || $cat <= 0) { http_response_code(422); die('Brak treści lub kategorii'); }

    $url_regex = '/(https?:\/\/[^\s]+)/';

    if (preg_match($url_regex, $content, $matches)) {
        $url = $matches[0];
        $title = getWebsiteTitle($url);
        
        if ($title) {
            $link_block = "[link:" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "]" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "[/link]";
            $content = str_replace($url, $link_block, $content);
        }
    }

    // NOWOŚĆ: Zmodyfikowane zapytanie, aby zapisywać user_id
    $stmt = db()->prepare('INSERT INTO entries (user_id, category_id, content, author, approved) VALUES (:user_id, :cat, :content, NULLIF(:author, ""), 0)');
    $stmt->execute([':user_id' => $userId, ':cat' => $cat, ':content' => $content, ':author' => $author]);
    
    header('Location: ' . base_url() . '/?posted=1');
    exit;
}

$csrf = csrf_token();
$single_entry = null;
$is_single_view = false;
$page_title = '';

if (isset($_GET['wpis']) && is_numeric($_GET['wpis'])) {
    $is_single_view = true;
    $id = (int)$_GET['wpis'];
    $stmt = db()->prepare("SELECT e.*, c.name as category FROM entries e LEFT JOIN categories c ON c.id=e.category_id WHERE e.approved=1 AND e.id = :id");
    $stmt->execute([':id' => $id]);
    $single_entry = $stmt->fetch();
    if($single_entry) {
        $page_title = 'Wpis #' . (int)$single_entry['id'];
    }
}

$featured_entries = [];
if (!$is_single_view) {
    // NOWOŚĆ: Poprawione zapytanie, by pobierało też nazwę użytkownika dla wyróżnionych wpisów
    $featured_entries = db()->query("SELECT e.*, c.name as category, u.username as author_username FROM entries e LEFT JOIN categories c ON c.id=e.category_id LEFT JOIN users u ON u.id = e.user_id WHERE e.approved=1 AND e.is_featured=1 ORDER BY e.created_at DESC LIMIT 10")->fetchAll();
}

require_once __DIR__ . '/_header.php';
?>

<main>
    <?php if ($is_single_view): ?>
        <?php if ($single_entry): ?>
        <section class="panel">
            <h2>Wpis z kapsuły czasu</h2>
            <div id="entries" class="list">
                <div class="entry" data-id="<?= (int)$single_entry['id'] ?>">
                    <div class="entry-content"><?= parseContent($single_entry['content']) ?></div>
                    <div class="entry-footer">
                        <div class="entry-meta">
                            <?= $single_entry['author'] ? e($single_entry['author']) . ' • ' : '' ?><?= date('d.m.Y, H:i', strtotime($single_entry['created_at'])) ?><?= $single_entry['category'] ? ' • ' . e($single_entry['category']) : '' ?>
                        </div>
                        <div class="entry-actions">
                            <button class="copy-link-btn" data-action="copy" aria-label="Kopiuj link"></button>
                            <div class="vote-area">
                                <button class="vote-btn" data-action="vote" aria-label="Zagłosuj">
                                    <svg class="plus-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                </button>
                                <span class="vote-count" id="votes-<?= (int)$single_entry['id'] ?>"><?= (int)$single_entry['votes'] ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <p style="text-align: center; margin-top: 24px;"><a href="/" class="btn-secondary" style="text-decoration: none; display: inline-block; width: auto;">Zobacz wszystkie wpisy</a></p>
        </section>
        <?php else: ?>
        <section class="panel">
            <h2>Nie znaleziono takiego wpisu.</h2>
            <p style="text-align: center;"><a href="/" class="btn-secondary" style="text-decoration: none; display: inline-block; width: auto;">Wróć na stronę główną</a></p>
        </section>
        <?php endif; ?>
    <?php else: ?>
        <section class="time-card">
            <div class="title"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg><span>Pozostało czasu</span></div>
            <div id="countdown" class="countdown">
                <div><div class="value" id="c-years">—</div><div class="label">Lat</div></div>
                <div><div class="value" id="c-months">—</div><div class="label">Miesięcy</div></div>
                <div><div class="value" id="c-weeks">—</div><div class="label">Tygodni</div></div>
                <div><div class="value" id="c-days">—</div><div class="label">Dni</div></div>
            </div>
        </section>
        
        <?php if (!empty($featured_entries)): ?>
        <section class="featured-section" data-entries='<?= e(json_encode($featured_entries)) ?>'>
            <h3>Wybór Komisji</h3>
            <div id="featured-entry-container"></div>
            <div class="featured-nav">
                <button id="featured-prev" aria-label="Poprzedni wpis">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" /></svg>
                </button>
                <button id="featured-next" aria-label="Następny wpis">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" /></svg>
                </button>
            </div>
        </section>
        <?php endif; ?>

        <section class="actions-wrapper">
            <h3 class="actions-header">Odkryj losową treść z archiwum</h3>
            <div class="actions">
                <a class="action-btn" href="?go=read" data-bucket="read"><svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18c-2.305 0-4.408.867-6 2.292m0-14.25v14.25" /></svg><div class="text-content"><div class="text">Read</div></div></a>
                <a class="action-btn" href="?go=watch" data-bucket="watch"><svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639l4.433-7.48a1.012 1.012 0 011.636 0l4.434 7.48a1.012 1.012 0 010 .638l-4.433 7.48a1.012 1.012 0 01-1.636 0l-4.434-7.48z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg><div class="text-content"><div class="text">Watch</div></div></a>
                <a class="action-btn" href="?go=listen" data-bucket="listen"><svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z" /></svg><div class="text-content"><div class="text">Listen</div></div></a>
                <a class="action-btn" href="?go=absurd" data-bucket="absurd"><svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" /></svg><div class="text-content"><div class="text">Absurd</div></div></a>
            </div>
        </section>
        <section id="wall" class="panel">
            <h2>Wyślij wiadomość w przyszłość</h2>
            <form method="post">
                <input type="hidden" name="action" value="add_message">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <div class="row">
                    <textarea name="content" id="message-content" rows="4" placeholder="" required></textarea>
                    
                    <?php if (empty($_SESSION['user_id'])): ?>
                        <input name="author" placeholder="Autor (opcjonalnie)">
                    <?php endif; ?>
                    
                    <select name="category_id" required>
                        <option value="" selected disabled>Wybierz kategorię</option>
                        <?php $cats = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll(); foreach ($cats as $c): if ($c['name']==='Wszystkie') continue; ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn" type="submit">Wyślij</button>
                </div>
            </form>
            <div class="controls-container">
                <div class="tabs" id="tabs"><?php foreach ($cats as $c): ?><div class="tab" data-cat="<?= e($c['name']) ?>"><?= e($c['name']) ?></div><?php endforeach; ?></div>
                <div class="sort-options">
                  <button class="sort-btn active" data-sort="newest" title="Najnowsze">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                  </button>
                  <button class="sort-btn" data-sort="popular" title="Popularne">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" /></svg>
                  </button>
                </div>
            </div>
            <div id="entries" class="list" aria-live="polite"></div>
        </section>
    <?php endif; ?>
</main>

<div id="link-modal" class="modal-overlay" style="display: none;">
    <div class="modal-content">
        <h3 id="modal-title">Szukam ciekawego linku...</h3>
        <p class="modal-url"><a id="modal-url-link" href="#" target="_blank" rel="noopener noreferrer"></a></p>
        <div class="modal-actions">
            <button id="modal-cancel" class="btn-secondary">Anuluj</button>
            <a id="modal-confirm" href="#" target="_blank" rel="noopener noreferrer" class="btn-primary">Przejdź</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>