<?php
// Buffer everything so we can strip any accidental leading whitespace/BOM
// coming from config.php or other includes — that whitespace can push the
// sidebar/app-shell out of position or trip quirks-mode rendering even
// though the CSS itself correctly pins the sidebar off-canvas.
ob_start();

require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$companyId = $user['company_id'];
$error = '';

// True when this request came from the index.php modal via fetch().
$isModal = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch';

$editId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $editId > 0;

$entry = [
    'entry_date' => date('Y-m-d'),
    'description' => '',
    'folio' => '',
    'discount_allowed' => '',
    'type' => 'debit',
    'amount' => '',
];

// Renders a small styled result banner for AJAX modal responses — used so
// the response is always human-readable markup (green success / red error),
// never bare JSON, no matter what the front-end JS does with it.
function render_result_fragment(bool $success, string $message): void
{
    ?>
    <div class="modal-result" data-cashbook-result="<?= $success ? 'success' : 'error' ?>">
        <div class="alert <?= $success ? 'alert--success' : 'alert--error' ?>"><?= e($message) ?></div>
    </div>
    <?php
}

// Load the existing entry for editing (GET, first load) so the form isn't
// blank when opened from the Edit icon.
if ($isEdit && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = db()->prepare('SELECT * FROM cashbooks WHERE id = ? AND company_id = ?');
    $stmt->execute([$editId, $companyId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        $isEdit = false;
        $editId = 0;
    } else {
        $entry['entry_date'] = $existing['entry_date'];
        $entry['description'] = $existing['description'];
        $entry['folio'] = $existing['folio'] ?? '';
        $entry['discount_allowed'] = $existing['discount_allowed'] ?? '';
        $entry['type'] = $existing['type'];
        $entry['amount'] = $existing['amount'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $entry['entry_date'] = $_POST['entry_date'] ?? date('Y-m-d');
    $entry['description'] = trim($_POST['description'] ?? '');
    $entry['folio'] = trim($_POST['folio'] ?? '');
    $entry['discount_allowed'] = $_POST['discount_allowed'] ?? '';
    $entry['type'] = $_POST['type'] ?? 'debit';
    $entry['amount'] = $_POST['amount'] ?? '';

    if (!$entry['description'] || !is_numeric($entry['amount']) || (float) $entry['amount'] <= 0) {
        $error = 'Please provide particulars and a valid cash amount.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();

        $amount = (float) $entry['amount'];
        $discountAllowed = $entry['discount_allowed'] !== '' && is_numeric($entry['discount_allowed'])
            ? (float) $entry['discount_allowed']
            : 0.0;

        if ($isEdit) {
            // Reverse the old entry's effect, then re-apply the new amount,
            // based on the running balance immediately before this entry.
            $prevStmt = $pdo->prepare('SELECT balance_after FROM cashbooks WHERE company_id = ? AND id < ? ORDER BY id DESC LIMIT 1');
            $prevStmt->execute([$companyId, $editId]);
            $baseBalance = (float) ($prevStmt->fetch()['balance_after'] ?? 0);

            $newBalance = $entry['type'] === 'debit' ? $baseBalance + $amount : $baseBalance - $amount;

            $pdo->prepare('UPDATE cashbooks SET entry_date = ?, description = ?, folio = ?, discount_allowed = ?, type = ?, amount = ?, balance_after = ? WHERE id = ? AND company_id = ?')
                ->execute([$entry['entry_date'], $entry['description'], $entry['folio'], $discountAllowed, $entry['type'], $amount, $newBalance, $editId, $companyId]);

            // Recompute balance_after for every later entry so the running
            // total stays correct after an edit.
            $laterStmt = $pdo->prepare('SELECT id, type, amount FROM cashbooks WHERE company_id = ? AND id > ? ORDER BY id ASC');
            $laterStmt->execute([$companyId, $editId]);
            $running = $newBalance;
            foreach ($laterStmt->fetchAll() as $later) {
                $running = $later['type'] === 'debit' ? $running + (float) $later['amount'] : $running - (float) $later['amount'];
                $pdo->prepare('UPDATE cashbooks SET balance_after = ? WHERE id = ?')->execute([$running, $later['id']]);
            }
        } else {
            // Running balance is based on the last entry chronologically (by id, since entries are sequential).
            $lastStmt = $pdo->prepare('SELECT balance_after FROM cashbooks WHERE company_id = ? ORDER BY id DESC LIMIT 1');
            $lastStmt->execute([$companyId]);
            $lastBalance = (float) ($lastStmt->fetch()['balance_after'] ?? 0);

            $newBalance = $entry['type'] === 'debit' ? $lastBalance + $amount : $lastBalance - $amount;
            $number = next_document_number('cashbook', $companyId);

            $pdo->prepare('INSERT INTO cashbooks (company_id, number, entry_date, description, folio, discount_allowed, type, amount, balance_after, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$companyId, $number, $entry['entry_date'], $entry['description'], $entry['folio'], $discountAllowed, $entry['type'], $amount, $newBalance, $user['id']]);
        }

        $pdo->commit();

        if ($isModal) {
            $successMessage = $isEdit ? 'Cash book entry updated.' : 'Cash book entry recorded.';
            render_result_fragment(true, $successMessage);
            echo ltrim(ob_get_clean());
            exit;
        }

        flash('success', $isEdit ? 'Cash book entry updated.' : 'Cash book entry recorded.');
        redirect('cashbooks/index.php');
    }

    // Validation failed — if this was a modal POST, fall through and
    // re-render just the fragment (with the error) instead of the full page.
    if ($isModal) {
        render_form_fragment($entry, $error, $isEdit, $editId);
        exit;
    }
}

$pageTitle = $isEdit ? 'Edit Cash Entry' : 'New Cash Entry';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));

$companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$companyName = $companyStmt->fetch()['name'] ?? APP_NAME;

// Renders just the form card — used both for the initial modal GET and for
// re-rendering after a failed modal POST.
function render_form_fragment(array $entry, string $error, bool $isEdit, int $editId): void
{
    ?>
    <h2 class="modal-title"><?= $isEdit ? 'Edit Cash Entry' : 'New Cash Entry' ?></h2>
    <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="form.php" data-modal-form novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $editId ?>"><?php endif; ?>

        <div class="form-group">
            <label for="entry_date">Date</label>
            <input class="input" type="date" id="entry_date" name="entry_date" value="<?= e($entry['entry_date']) ?>" required>
        </div>
        <div class="form-group">
            <label for="description">Particulars</label>
            <input class="input" type="text" id="description" name="description" value="<?= e($entry['description']) ?>" required>
        </div>
        <div class="form-group">
            <label for="folio">Folio</label>
            <input class="input" type="text" id="folio" name="folio" value="<?= e($entry['folio']) ?>">
        </div>
        <div class="form-group">
            <label for="type">Type</label>
            <select id="type" name="type">
                <option value="debit" <?= $entry['type'] === 'debit' ? 'selected' : '' ?>>Debit</option>
                <option value="credit" <?= $entry['type'] === 'credit' ? 'selected' : '' ?>>Credit</option>
            </select>
        </div>
        <div class="form-group">
            <label for="discount_allowed">Discount Allowed (<?= APP_CURRENCY ?>)</label>
            <input class="input" type="number" step="0.01" min="0" id="discount_allowed" name="discount_allowed" value="<?= e((string) $entry['discount_allowed']) ?>">
        </div>
        <div class="form-group">
            <label for="amount">Cash (<?= APP_CURRENCY ?>)</label>
            <input class="input" type="number" step="0.01" min="0" id="amount" name="amount" value="<?= e((string) $entry['amount']) ?>" required>
        </div>

        <div class="form-actions">
            <button class="btn" type="submit">Save entry</button>
            <button type="button" class="btn btn--ghost" onclick="window.__cashbookModalClose && window.__cashbookModalClose()">Cancel</button>
        </div>
    </form>
    <?php
}

// ---------- MODAL FRAGMENT (GET request opening the modal) ----------
if ($isModal) {
    render_form_fragment($entry, $error, $isEdit, $editId);
    // Flush and stop — no sidebar/topbar/doctype needed inside the modal.
    echo ltrim(ob_get_clean());
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=JetBrains+Mono:wght@400;500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  /* Hard reset — guards against any global/framework CSS leaking margin,
     padding, radius or shadow onto this page, and keeps the sidebar from
     ever rendering "open" or misaligned on first paint. */
  *, *::before, *::after {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }
  html, body {
    width: 100%;
    height: 100%;
    border-radius: 0 !important;
    box-shadow: none !important;
    background: none;
  }

  :root {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --brand-blue-dark: #1558b0;
    --brand-blue-tint: #e8f0fe;
    --brand-orange: #ffa726;
    --success: #1e9e6a;
    --danger: #d64545;
    --line: #dde6f5;
    --radius: 12px;
    --sidebar-w: 240px;
  }

  body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: var(--bg);
    color: var(--ink);
  }
  a { color: inherit; text-decoration: none; }

  .app-shell {
    display: flex;
    align-items: stretch;
    position: fixed;
    inset: 0;
    background: var(--bg);
    overflow-y: auto;
    margin: 0 !important;
    padding: 0 !important;
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  .app-shell::-webkit-scrollbar { display: none; }

  .sidebar {
    width: var(--sidebar-w);
    background: var(--surface);
    border-right: 1px solid var(--line);
    border-radius: 0 !important;
    box-shadow: none !important;
    margin: 0 !important;
    display: flex;
    flex-direction: column;
    position: fixed;
    top: 0 !important;
    left: 0 !important;
    bottom: 0;
    align-self: stretch;
    transform: translateX(-100%);
    transition: transform .2s ease;
    z-index: 40;
    overflow-y: auto;
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  .sidebar::-webkit-scrollbar { display: none; }
  .sidebar.open { transform: translateX(0); }

  .sidebar__brand {
    display: flex;
    align-items: center;
    padding: 1.15rem 1.2rem;
    border-bottom: 1px solid var(--line);
  }
  .brand-logo { max-height: 34px; max-width: 100%; object-fit: contain; display: block; }

  .sidebar__nav { padding: .75rem; display: flex; flex-direction: column; gap: .15rem; flex: 1; }
  .nav-link {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: .6rem .75rem;
    border-radius: 8px;
    color: var(--ink-soft);
    font-size: .89rem;
    font-weight: 500;
  }
  .nav-link:hover { background: var(--bg); color: var(--ink); }
  .nav-link.active { background: var(--brand-blue-tint); color: var(--brand-blue); }

  .sidebar__profile {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: 1rem 1.2rem;
    border-top: 1px solid var(--line);
  }
  .sidebar__profile:hover { background: var(--bg); }
  .profile-avatar {
    width: 34px; height: 34px; border-radius: 50%;
    background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: .82rem; flex-shrink: 0;
  }
  .profile-meta { min-width: 0; }
  .profile-name {
    font-size: .85rem; font-weight: 600;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .profile-sub { font-size: .74rem; color: var(--ink-soft); }

  .topbar {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .85rem 1.1rem;
    background: var(--surface);
    border-bottom: 1px solid var(--line);
    position: sticky;
    top: 0;
    z-index: 20;
  }
  .topbar__brand { display: flex; align-items: center; }
  .topbar__brand .brand-logo { max-height: 28px; }
  .topbar__right { margin-left: auto; display: flex; align-items: center; gap: .6rem; }
  .topbar__avatar {
    width: 32px; height: 32px; border-radius: 50%;
    background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: .8rem; flex-shrink: 0;
  }
  .topbar__menu {
    background: none; border: none; cursor: pointer; padding: .3rem;
    display: inline-flex; color: var(--ink);
  }

  .sidebar-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(30,35,40,.35);
    z-index: 30;
  }
  .sidebar-overlay.open { display: block; }

  .main { flex: 1; width: 100%; min-width: 0; }
  .content {
    max-width: 1000px;
    margin: 0 auto;
    padding: 1.5rem 1.25rem 3rem;
  }
  .greeting {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.4rem;
    margin: 0 0 .2rem;
  }
  .subgreeting { color: var(--ink-soft); font-size: .9rem; margin: 0 0 1.5rem; }

  .card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.2rem 1.3rem;
  }

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .5rem .9rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .82rem;
    cursor: pointer; transition: background .15s ease; white-space: nowrap;
  }
  .btn:hover { background: var(--brand-blue-dark); }
  .btn--ghost { background: transparent; color: var(--brand-blue); border: 1px solid var(--line); }
  .btn--ghost:hover { background: var(--brand-blue-tint); }
  .btn svg { flex-shrink: 0; }

  @media (min-width: 860px) {
    .sidebar {
      transform: translateX(0);
      position: sticky;
      top: 0 !important;
      height: 100vh;
    }
    .topbar { display: none; }
    .sidebar-overlay { display: none !important; }
  }
  @media (prefers-reduced-motion: reduce) {
    .btn, .sidebar { transition: none; }
  }

  .form-group { margin-bottom: 1rem; }
  .form-group label {
    display: block;
    font-size: .8rem;
    font-weight: 600;
    color: var(--ink-soft);
    margin-bottom: .35rem;
  }
  .input, select {
    width: 100%;
    padding: .6rem .75rem;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--bg);
    font-family: 'Inter', sans-serif;
    font-size: .88rem;
    color: var(--ink);
    transition: border-color .15s ease, box-shadow .15s ease;
  }
  .input:focus, select:focus {
    outline: none;
    border-color: var(--brand-blue);
    box-shadow: 0 0 0 3px var(--brand-blue-tint);
  }
  select {
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%236b6b6b' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right .7rem center;
    padding-right: 2.2rem;
  }

  .form-actions {
    display: flex;
    gap: .6rem;
    padding-top: 1rem;
    border-top: 1px solid var(--line);
    margin-top: 1.2rem;
  }

  .alert {
    padding: .8rem 1rem;
    border-radius: 8px;
    font-size: .85rem;
    margin-bottom: 1.25rem;
  }
  .alert--error {
    background: #fdeaea;
    color: var(--danger);
    border: 1px solid #f3c6c6;
  }
  .alert--success {
    background: #e5f6ee;
    color: #146c48;
    border: 1px solid #bfe8d5;
  }

  @media (max-width: 640px) {
    .content { padding: .85rem .7rem 1.75rem; }

    .greeting { font-size: 1rem; margin: 0 0 .1rem; }
    .subgreeting { font-size: .7rem; margin: 0 0 .75rem; }

    .card { padding: .75rem; border-radius: 9px; }

    .form-group { margin-bottom: .6rem; }
    .form-group label { font-size: .68rem; margin-bottom: .22rem; }
    .input, select { padding: .45rem .55rem; font-size: .78rem; border-radius: 7px; }
    select {
      background-size: 11px 11px;
      background-position: right .5rem center;
      padding-right: 1.8rem;
    }

    .form-actions { gap: .4rem; padding-top: .65rem; margin-top: .8rem; }
    .form-actions .btn { padding: .45rem .7rem; font-size: .74rem; border-radius: 7px; flex: 1 1 auto; justify-content: center; }

    .alert { padding: .5rem .65rem; font-size: .72rem; margin-bottom: .75rem; border-radius: 7px; }
  }
</style>
</head>
<body>

<div class="app-shell">

  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <aside class="sidebar" id="sidebar">
    <div class="sidebar__brand">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
    </div>
    <nav class="sidebar__nav">
      <a href="<?= BASE_URL ?>dashboard/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/><rect x="14" y="3" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/><rect x="3" y="14" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/><rect x="14" y="14" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/></svg>
        Dashboard
      </a>
      <a href="<?= BASE_URL ?>receipts/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        Receipts
      </a>
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        Invoices
      </a>
      <a href="<?= BASE_URL ?>cashbooks/index.php" class="nav-link active">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
        Cash Books
      </a>
      <a href="<?= BASE_URL ?>analytics/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M4 20V10M12 20V4M20 20v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        Analytics
      </a>
      <a href="<?= BASE_URL ?>settings/company-profile.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 11-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 110-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 114 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 110 4h-.09a1.7 1.7 0 00-1.55 1z" stroke="currentColor" stroke-width="1.5"/></svg>
        Settings
      </a>
    </nav>
    <a href="<?= BASE_URL ?>settings/profile.php" class="sidebar__profile">
      <div class="profile-avatar"><?= e($initial) ?></div>
      <div class="profile-meta">
        <div class="profile-name"><?= e($user['name'] ?? '') ?></div>
        <div class="profile-sub">View profile</div>
      </div>
    </a>
  </aside>

  <div class="main">
    <div class="topbar">
      <div class="topbar__brand">
        <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
      </div>
      <div class="topbar__right">
        <a href="<?= BASE_URL ?>settings/profile.php" class="topbar__avatar" aria-label="View profile"><?= e($initial) ?></a>
        <button class="topbar__menu" id="menuToggle" aria-label="Toggle menu">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </div>
    </div>

    <div class="content">
      <h1 class="greeting"><?= e($pageTitle) ?></h1>
      <p class="subgreeting"><?= e($companyName) ?> &middot; <?= $isEdit ? 'update this cash entry' : 'record a new cash in/out entry' ?></p>

      <div class="card" style="max-width:480px;">
        <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="form.php" novalidate>
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $editId ?>"><?php endif; ?>

          <div class="form-group">
            <label for="entry_date">Date</label>
            <input class="input" type="date" id="entry_date" name="entry_date" value="<?= e($entry['entry_date']) ?>" required>
          </div>
          <div class="form-group">
            <label for="description">Particulars</label>
            <input class="input" id="description" name="description" value="<?= e($entry['description']) ?>" required>
          </div>
          <div class="form-group">
            <label for="folio">Folio</label>
            <input class="input" id="folio" name="folio" value="<?= e($entry['folio']) ?>">
          </div>
          <div class="form-group">
            <label for="type">Type</label>
            <select id="type" name="type">
              <option value="debit" <?= $entry['type'] === 'debit' ? 'selected' : '' ?>>Debit</option>
              <option value="credit" <?= $entry['type'] === 'credit' ? 'selected' : '' ?>>Credit</option>
            </select>
          </div>
          <div class="form-group">
            <label for="discount_allowed">Discount Allowed (<?= APP_CURRENCY ?>)</label>
            <input class="input" type="number" step="0.01" min="0" id="discount_allowed" name="discount_allowed" value="<?= e((string) $entry['discount_allowed']) ?>">
          </div>
          <div class="form-group">
            <label for="amount">Cash (<?= APP_CURRENCY ?>)</label>
            <input class="input" type="number" step="0.01" min="0" id="amount" name="amount" value="<?= e((string) $entry['amount']) ?>" required>
          </div>

          <div class="form-actions">
            <button class="btn" type="submit">Save entry</button>
            <a href="<?= BASE_URL ?>cashbooks/index.php" class="btn btn--ghost">Cancel</a>
          </div>
        </form>
      </div>

    </div>
  </div>

</div>

<script>
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebarOverlay');
  var menuToggle = document.getElementById('menuToggle');

  function openSidebar() { sidebar.classList.add('open'); overlay.classList.add('open'); }
  function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('open'); }
  menuToggle.addEventListener('click', function () {
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
  });
  overlay.addEventListener('click', closeSidebar);
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());