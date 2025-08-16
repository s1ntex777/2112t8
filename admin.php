<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
apply_security_headers();
start_secure_session();

// --- Logika logowania ---
if (!is_admin()) {
  if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['do']??'')==='login') {
    if (!csrf_check($_POST['csrf']??'')) die('CSRF');
    if (!rate_limit_login()) { die('Za dużo prób. Odczekaj chwilę.'); }
    $pass = $_POST['password'] ?? '';
    if (ADMIN_PASS_HASH === '') die('Skonfiguruj ADMIN_PASS_HASH w config.php');
    if (password_verify($pass, ADMIN_PASS_HASH)) {
      $_SESSION['admin']=true; session_regenerate_id(true);
      header('Location: admin.php'); exit;
    } else { $err = 'Błędne hasło'; }
  }
  $csrf = csrf_token();
  ?>
  <!doctype html><meta charset="utf-8"><title>Panel admina — logowanie</title>
  <style>
    body{font-family:-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;display:grid;place-items:center;height:100dvh;margin:0;background:#111827;color:#f9fafb}
    form{background:#1f2937;padding:32px;border-radius:12px;min-width:320px;box-shadow:0 20px 60px rgba(0,0,0,.5);border:1px solid #374151;}
    h2 { margin-top:0; }
    input,button{width:100%;padding:12px;border-radius:8px;border:1px solid #4b5563;background:#374151;color:#f9fafb; font-family: inherit; font-size: 16px; box-sizing: border-box;}
    button{margin-top:16px;background:#4f46e5;border:none;font-weight:700; cursor: pointer;}
    .err{color:#fca5a5;margin:16px 0;background:rgba(153, 27, 27, 0.3); padding: 12px; border-radius: 8px;}
  </style>
  <form method="post" action="admin.php">
    <h2>Panel administratora</h2>
    <?php if(!empty($err)) echo '<div class="err">'.e($err).'</div>'; ?>
    <input type="hidden" name="do" value="login">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input name="password" type="password" placeholder="Hasło" required>
    <button>Zaloguj</button>
  </form>
  <?php exit; }

$csrf = csrf_token();
$view = $_GET['view'] ?? 'dashboard';

// --- Działania POST ---
$redirect_url = $_POST['redirect_url'] ?? $_SERVER['HTTP_REFERER'] ?? 'admin.php?view=entries';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) die('CSRF');
    $action = $_POST['do'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    switch ($action) {
        case 'add_category':
            $name = trim($_POST['name'] ?? '');
            if ($name && $name !== 'Wszystkie') {
                $stmt = db()->prepare('INSERT IGNORE INTO categories(name) VALUES(:n)');
                $stmt->execute([':n' => $name]);
            }
            header('Location: admin.php?view=categories');
            exit;
        case 'del_category':
            if ($id) db()->prepare('DELETE FROM categories WHERE id=:id AND name<>"Wszystkie"')->execute([':id'=>$id]);
            header('Location: admin.php?view=categories');
            exit;
        case 'del_entry':
            if ($id) db()->prepare('DELETE FROM entries WHERE id=:id')->execute([':id'=>$id]);
            header('Location: ' . $redirect_url);
            exit;
        
        // #################################################################
        // ## NOWOŚĆ: Zmodyfikowana logika zatwierdzania wpisu
        // #################################################################
        case 'approve_entry':
            if ($id) {
                $pdo = db();
                // 1. Zatwierdź wpis
                $pdo->prepare('UPDATE entries SET approved=1 WHERE id=:id')->execute([':id'=>$id]);
                
                // 2. Znajdź autora wpisu
                $stmt = $pdo->prepare('SELECT user_id FROM entries WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $entry_user_id = $stmt->fetchColumn();
                
                // 3. Jeśli wpis ma autora (nie jest anonimowy), dodaj mu punkt i zapisz historię
                if ($entry_user_id) {
                    // Aktualizuj łączną liczbę punktów
                    $pdo->prepare('UPDATE users SET points = points + 1 WHERE id = :user_id')
                        ->execute([':user_id' => $entry_user_id]);

                    // Dodaj wpis do historii punktów
                    $pdo->prepare('INSERT INTO point_history (user_id, points_awarded, reason, related_entry_id) VALUES (:user_id, 1, "Zatwierdzenie wpisu", :entry_id)')
                        ->execute([':user_id' => $entry_user_id, ':entry_id' => $id]);
                }
            }
            header('Location: ' . $redirect_url);
            exit;
        // #################################################################
        // ## Koniec modyfikacji
        // #################################################################

        case 'hide_entry':
            if ($id) db()->prepare('UPDATE entries SET approved=0 WHERE id=:id')->execute([':id'=>$id]);
            header('Location: ' . $redirect_url);
            exit;
        case 'toggle_feature':
            $status = (int)($_POST['status'] ?? 0);
            if ($id) db()->prepare('UPDATE entries SET is_featured=:status WHERE id=:id')->execute([':status' => $status, ':id' => $id]);
            header('Location: ' . $redirect_url);
            exit;
        case 'update_entry':
            $content = trim($_POST['content'] ?? '');
            $author = trim($_POST['author'] ?? '');
            $category_id = (int)($_POST['category_id'] ?? 0);
            if ($id && $content && $category_id) {
                $stmt = db()->prepare('UPDATE entries SET content=:content, author=NULLIF(:author, ""), category_id=:cat_id WHERE id=:id');
                $stmt->execute([':content' => $content, ':author' => $author, ':cat_id' => $category_id, ':id' => $id]);
            }
            header('Location: admin.php?view=entries');
            exit;
        case 'add_links':
            $bucket = $_POST['bucket'] ?? 'read';
            $bulk = trim($_POST['bulk'] ?? '');
            $lines = array_filter(array_map('trim', preg_split('/\r?\n/', $bulk)));
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO random_links(bucket,url) VALUES(:b,:u)');
            foreach ($lines as $u) {
                if (!filter_var($u, FILTER_VALIDATE_URL)) continue;
                $stmt->execute([':b'=>$bucket, ':u'=>$u]);
            }
            $pdo->commit();
            header('Location: admin.php?view=links&ok=1');
            exit;
        case 'toggle_link':
            $active = (int)($_POST['active'] ?? 0);
            db()->prepare('UPDATE random_links SET active=:a WHERE id=:id')->execute([':a'=>$active, ':id'=>$id]);
            header('Location: ' . $redirect_url);
            exit;
        case 'del_link':
            db()->prepare('DELETE FROM random_links WHERE id=:id')->execute([':id'=>$id]);
            header('Location: ' . $redirect_url);
            exit;
    }
}

if (($_GET['logout'] ?? '')==='1') { session_destroy(); header('Location: admin.php'); exit; }

function render_pagination(int $total_items, int $per_page, int $current_page, string $base_url): string {
    $total_pages = ceil($total_items / $per_page);
    if ($total_pages <= 1) return '';
    $html = '<div class="pagination">';
    for ($i = 1; $i <= $total_pages; $i++) {
        $active_class = ($i === $current_page) ? 'active' : '';
        $html .= "<a href=\"{$base_url}&page={$i}\" class=\"{$active_class}\">{$i}</a> ";
    }
    $html .= '</div>';
    return $html;
}

?><!doctype html>
<html lang="pl">
<head>
<meta charset="utf-8">
<title>Admin — Kapsuła Czasu 2112</title>
<link rel="stylesheet" href="/assets/admin.css">
<style>
  .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; }
  .stat-card { background: #374151; padding: 20px; border-radius: 12px; }
  .stat-card .value { font-size: 36px; font-weight: bold; }
  .stat-card .label { font-size: 14px; opacity: 0.8; margin-top: 4px; }
  .pagination { margin-top: 24px; display: flex; justify-content: center; gap: 8px; }
  .pagination a { color: #e5e7eb; text-decoration: none; padding: 8px 14px; border-radius: 8px; background: #374151; }
  .pagination a:hover { background: #4b5563; }
  .pagination a.active { background: #4f46e5; color: #fff; font-weight: bold; }
  .edit-form { display: grid; gap: 16px; }
  .edit-form textarea { min-height: 150px; }
  .search-form { margin-bottom: 20px; }
  .state.featured { color: #f59e0b; border-color: #f59e0b; font-weight: bold; }
</style>
</head>
<body>
<nav>
  <a href="admin.php?view=dashboard" class="<?= $view==='dashboard'?'active':'' ?>">Dashboard</a>
  <a href="admin.php?view=entries" class="<?= $view==='entries'?'active':'' ?>">Wpisy</a>
  <a href="admin.php?view=links" class="<?= $view==='links'?'active':'' ?>">Losowe linki</a>
  <a href="admin.php?view=categories" class="<?= $view==='categories'?'active':'' ?>">Kategorie</a>
  <a href="admin.php?logout=1" style="margin-left:auto">Wyloguj</a>
</nav>
<div class="container">
<?php if ($view==='dashboard'):
    $stats = [
        'pending_entries' => db()->query('SELECT COUNT(*) FROM entries WHERE approved = 0')->fetchColumn(),
        'approved_entries' => db()->query('SELECT COUNT(*) FROM entries WHERE approved = 1')->fetchColumn(),
        'featured_entries' => db()->query('SELECT COUNT(*) FROM entries WHERE is_featured = 1')->fetchColumn(),
        'total_links' => db()->query('SELECT COUNT(*) FROM random_links')->fetchColumn(),
    ];
?>
<section>
  <h2>Dashboard</h2>
  <div class="dashboard-grid">
    <div class="stat-card">
      <div class="value"><?= $stats['pending_entries'] ?></div>
      <div class="label">Wpisów do moderacji</div>
    </div>
     <div class="stat-card">
      <div class="value"><?= $stats['featured_entries'] ?></div>
      <div class="label">Wyróżnionych wpisów</div>
    </div>
    <div class="stat-card">
      <div class="value"><?= $stats['approved_entries'] ?></div>
      <div class="label">Wszystkich zatwierdzonych</div>
    </div>
    <div class="stat-card">
      <div class="value"><?= $stats['total_links'] ?></div>
      <div class="label">Losowych linków</div>
    </div>
  </div>
</section>

<?php elseif ($view==='links'):
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $per_page = 25;
    $offset = ($page - 1) * $per_page;
    $total_links = db()->query('SELECT COUNT(*) FROM random_links')->fetchColumn();
    $links = db()->query("SELECT * FROM random_links ORDER BY created_at DESC LIMIT $per_page OFFSET $offset")->fetchAll();
?>
<section>
  <h2>Masowe dodawanie linków</h2>
  <form method="post">
    <input type="hidden" name="do" value="add_links"><input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Bucket:
      <select name="bucket"><option value="read">czytanie</option><option value="watch">oglądanie</option><option value="listen">słuchanie</option><option value="absurd">absurd</option></select>
    </label>
    <textarea name="bulk" rows="6" placeholder="Jeden URL w wierszu" required style="flex-grow: 1; min-width: 300px;"></textarea>
    <button>Dodaj</button>
  </form>
</section>
<section>
  <h3>Lista linków (Strona <?= $page ?>)</h3>
  <table>
    <thead><tr><th>ID</th><th>Bucket</th><th>URL</th><th>Status</th><th>Akcje</th></tr></thead>
    <tbody>
    <?php foreach ($links as $r): ?>
      <tr>
        <td><?= (int)$r['id'] ?></td>
        <td><span class="badge"><?= e($r['bucket']) ?></span></td>
        <td><a href="<?= e($r['url']) ?>" target="_blank" rel="noopener noreferrer" style="color:#a5b4fc;"><?= e($r['url']) ?></a></td>
        <td><?= $r['active']? 'aktywne':'wyłączone' ?></td>
        <td>
          <form method="post" style="display:inline-flex; gap: 8px;"><input type="hidden" name="do" value="toggle_link"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="active" value="<?= $r['active']?0:1 ?>"><button><?= $r['active']? 'Wyłącz':'Włącz' ?></button></form>
          <form method="post" style="display:inline-flex; gap: 8px;" onsubmit="return confirm('Usunąć link?')"><input type="hidden" name="do" value="del_link"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button style="background:#be123c;">Usuń</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?= render_pagination($total_links, $per_page, $page, 'admin.php?view=links') ?>
</section>

<?php elseif ($view==='entries'):
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $per_page = 20;
    $offset = ($page - 1) * $per_page;
    $search_query = trim($_GET['q'] ?? '');

    $where_clause = '';
    $params = [];
    if ($search_query) {
        $where_clause = "WHERE e.content LIKE :q OR e.author LIKE :q";
        $params[':q'] = '%' . $search_query . '%';
    }

    $total_entries = db()->prepare("SELECT COUNT(*) FROM entries e $where_clause");
    $total_entries->execute($params);
    $total_count = $total_entries->fetchColumn();

    $entries_stmt = db()->prepare("SELECT e.*, c.name AS cat FROM entries e LEFT JOIN categories c ON c.id=e.category_id $where_clause ORDER BY e.created_at DESC LIMIT $per_page OFFSET $offset");
    $entries_stmt->execute($params);
?>
<section>
  <h2>Wpisy / Wiadomości <?= $search_query ? '(Wyniki wyszukiwania)' : "(Strona {$page})" ?></h2>
  
  <form class="search-form">
      <input type="hidden" name="view" value="entries">
      <input type="text" name="q" placeholder="Szukaj w treści i autorach..." value="<?= e($search_query) ?>" style="min-width: 300px;">
      <button type="submit">Szukaj</button>
      <?php if ($search_query): ?>
        <a href="admin.php?view=entries" style="margin-left: 8px; color: #9ca3af;">Wyczyść</a>
      <?php endif; ?>
  </form>

  <table>
    <thead><tr><th>ID</th><th>Treść</th><th>Autor</th><th>Status</th><th>Akcje</th></tr></thead>
    <tbody>
    <?php foreach ($entries_stmt as $r): ?>
      <tr>
        <td><?= (int)$r['id'] ?></td>
        <td><?= e(mb_strimwidth($r['content'],0,100,'…')) ?></td>
        <td><?= e($r['author'] ?? '') ?></td>
        <td>
          <span class="state <?= $r['approved']?'approved':'pending' ?>"><?= $r['approved']?'zatwierdzony':'oczekuje' ?></span>
          <?php if($r['is_featured']): ?><span class="state featured">wyróżniony</span><?php endif; ?>
        </td>
        <td style="display: flex; gap: 8px; flex-wrap: wrap;">
          <form method="post" style="display:inline-flex">
            <input type="hidden" name="do" value="toggle_feature">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="status" value="<?= $r['is_featured'] ? 0 : 1 ?>">
            <input type="hidden" name="redirect_url" value="<?= e($_SERVER['REQUEST_URI']) ?>">
            <button type="submit" style="background: <?= $r['is_featured'] ? '#f59e0b' : '#6b7280' ?>;"><?= $r['is_featured'] ? 'Cofnij' : 'Wyróżnij' ?></button>
          </form>
          <a href="admin.php?view=edit_entry&id=<?= (int)$r['id'] ?>" style="display:inline-flex; text-decoration: none;"><button type="button" style="background: #52525b;">Edytuj</button></a>
          <?php if(!$r['approved']): ?><form method="post" style="display:inline-flex"><input type="hidden" name="do" value="approve_entry"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="redirect_url" value="<?= e($_SERVER['REQUEST_URI']) ?>"><button>Zatwierdź</button></form>
          <?php else: ?><form method="post" style="display:inline-flex"><input type="hidden" name="do" value="hide_entry"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="redirect_url" value="<?= e($_SERVER['REQUEST_URI']) ?>"><button>Ukryj</button></form><?php endif; ?>
          <form method="post" style="display:inline-flex" onsubmit="return confirm('Usunąć wpis?')"><input type="hidden" name="do" value="del_entry"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="redirect_url" value="<?= e($_SERVER['REQUEST_URI']) ?>"><button style="background:#be123c;">Usuń</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
   <?= render_pagination($total_count, $per_page, $page, 'admin.php?view=entries' . ($search_query ? '&q=' . urlencode($search_query) : '')) ?>
</section>

<?php elseif ($view==='edit_entry'):
    $id = (int)($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM entries WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $entry = $stmt->fetch();
    if (!$entry) { die('Nie znaleziono wpisu.'); }
    $categories = db()->query('SELECT * FROM categories WHERE name <> "Wszystkie" ORDER BY name')->fetchAll();
?>
<section>
  <h2>Edycja wpisu #<?= (int)$entry['id'] ?></h2>
  <form method="post" class="edit-form">
    <input type="hidden" name="do" value="update_entry">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">

    <div>
      <label for="content" style="display: block; margin-bottom: 8px;">Treść</label>
      <textarea id="content" name="content" required style="width: 100%;"><?= e($entry['content']) ?></textarea>
    </div>
    
    <div>
      <label for="author" style="display: block; margin-bottom: 8px;">Autor (opcjonalnie)</label>
      <input id="author" name="author" value="<?= e($entry['author'] ?? '') ?>" style="width: 100%;">
    </div>
    
    <div>
      <label for="category_id" style="display: block; margin-bottom: 8px;">Kategoria</label>
      <select id="category_id" name="category_id" required style="width: 100%;">
        <?php foreach($categories as $cat): ?>
          <option value="<?= (int)$cat['id'] ?>" <?= ($cat['id'] == $entry['category_id']) ? 'selected' : '' ?>>
            <?= e($cat['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="submit" style="width: auto; padding: 12px 24px;">Zapisz zmiany</button>
  </form>
</section>

<?php else: // Widok kategorii ?>
<section>
  <h2>Kategorie</h2>
  <form method="post">
    <input type="hidden" name="do" value="add_category"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input name="name" placeholder="Nowa kategoria" required><button>Dodaj</button>
  </form>
  <table>
    <thead><tr><th>ID</th><th>Nazwa</th><th>Akcje</th></tr></thead>
    <tbody>
    <?php $cats = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();
    foreach ($cats as $c): ?>
      <tr>
        <td><?= (int)$c['id'] ?></td><td><?= e($c['name']) ?></td>
        <td>
          <?php if ($c['name']!== 'Wszystkie'): ?><form method="post" onsubmit="return confirm('Usunąć kategorię? Wpisy pozostaną bez kategorii.')"><input type="hidden" name="do" value="del_category"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button style="background:#be123c;">Usuń</button></form><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
</div>
</body></html>