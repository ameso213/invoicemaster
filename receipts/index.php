<?php
// Buffer everything so we can strip any accidental leading whitespace/BOM
// coming from config.php or other includes — that whitespace renders as a
// blank strip above the page and pushes the sidebar down, even though the
// CSS itself correctly pins it to top:0.
ob_start();

require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$companyId = $user['company_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    db()->prepare('DELETE FROM receipts WHERE id = ? AND company_id = ?')
        ->execute([$id, $companyId]);
    flash('success', 'Receipt deleted.');
    redirect('receipts/index.php');
}

$companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$companyName = $companyStmt->fetch()['name'] ?? APP_NAME;

$search = trim($_GET['q'] ?? '');

$sql = 'SELECT * FROM receipts WHERE company_id = ?';
$params = [$companyId];
if ($search !== '') {
    $sql .= ' AND (client_name LIKE ? OR number LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sql .= ' ORDER BY issued_date DESC, id DESC LIMIT 100';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$receipts = $stmt->fetchAll();

// ---- Summary strip (scoped to the rows currently loaded above) ----
$receiptCount = count($receipts);
$totalCollected = array_sum(array_map(static fn ($r) => (float) $r['amount'], $receipts));
$avgReceipt = $receiptCount > 0 ? $totalCollected / $receiptCount : 0.0;

// ---- Payment-method badge styling ----
function receipt_method_variant(string $method): string
{
    $method = strtolower($method);
    if (str_contains($method, 'cash')) return 'success';
    if (str_contains($method, 'card')) return 'blue';
    if (str_contains($method, 'bank') || str_contains($method, 'transfer')) return 'orange';
    if (str_contains($method, 'mobile') || str_contains($method, 'momo')) return 'orange';
    return 'neutral';
}

$pageTitle = 'Receipts';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));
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
  /* Hard reset — guards against any global/framework CSS (e.g. from
     config.php's layout, a shared header include, or a CSS framework like
     Bootstrap) leaking margin, padding, radius or shadow onto this page. */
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
    --brand-orange-tint: #fff4e2;
    --success: #1e9e6a;
    --success-tint: #e5f6ee;
    --danger: #d64545;
    --danger-tint: #fbe9e9;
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
    /* Fixed to the viewport, not the document flow — this means the shell
       always starts at the true top/left of the screen no matter what
       (invisible) content might be sitting above it in the HTML output,
       e.g. stray whitespace or a BOM we haven't been able to track down. */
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

  /* ---------- SIDEBAR ---------- */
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
    position: relative;
    transition: background .12s ease, color .12s ease;
  }
  .nav-link:hover { background: var(--bg); color: var(--ink); }
  .nav-link.active { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .nav-link.active::before {
    content: "";
    position: absolute;
    left: -0.75rem;
    top: 50%;
    transform: translateY(-50%);
    width: 3px;
    height: 18px;
    border-radius: 0 3px 3px 0;
    background: var(--brand-blue);
  }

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

  /* ---------- MOBILE TOPBAR ---------- */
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

  /* ---------- MAIN ---------- */
  .main { flex: 1; width: 100%; min-width: 0; }
  .content {
    max-width: 1440px;
    margin: 0 auto;
    padding: 1.75rem 1.5rem 3rem;
  }

  .page-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    margin-bottom: 1.4rem;
  }
  .greeting {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.5rem;
    margin: 0 0 .2rem;
  }
  .subgreeting { color: var(--ink-soft); font-size: .9rem; }
  .page-head .btn { flex-shrink: 0; }

  /* ---------- SUMMARY STRIP ---------- */
  .stats-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: .9rem;
    margin-bottom: 1.4rem;
  }
  .stat-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1rem 1.15rem;
    display: flex;
    align-items: center;
    gap: .8rem;
  }
  .stat-icon {
    width: 38px; height: 38px;
    border-radius: 9px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
  }
  .stat-icon--blue { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .stat-icon--orange { background: var(--brand-orange-tint); color: #c97a12; }
  .stat-icon--success { background: var(--success-tint); color: var(--success); }
  .stat-label {
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--ink-soft);
    font-weight: 600;
    margin-bottom: .1rem;
  }
  .stat-value {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 700;
    font-size: 1.05rem;
  }

  /* ---------- RECEIPT CARD (toolbar + table as one torn ticket) ---------- */
  .receipt-card {
    position: relative;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    overflow: hidden;
  }

  .receipt-card__top {
    display: flex;
    gap: .6rem;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    padding: 1.1rem 1.3rem;
  }
  .search-form { display: flex; gap: .5rem; flex: 1; min-width: 220px; }
  .input {
    flex: 1;
    padding: .6rem .8rem;
    border-radius: 8px;
    border: 1px solid var(--line);
    background: var(--bg);
    font-family: 'Inter', sans-serif;
    font-size: .87rem;
    color: var(--ink);
  }
  .input:focus { outline: none; border-color: var(--brand-blue); background: var(--surface); }

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .6rem 1.1rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .87rem;
    cursor: pointer; transition: background .15s ease; white-space: nowrap;
  }
  .btn:hover { background: var(--brand-blue-dark); }
  .btn--ghost { background: transparent; color: var(--brand-blue); border: 1px solid var(--line); }
  .btn--ghost:hover { background: var(--brand-blue-tint); }

  /* the perforated tear between the toolbar and the line items */
  .receipt-tear {
    position: relative;
    height: 0;
    border-top: 2px dashed var(--line);
    margin: 0 1.5rem;
  }
  .receipt-tear::before,
  .receipt-tear::after {
    content: "";
    position: absolute;
    top: -11px;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: var(--bg);
  }
  .receipt-tear::before { left: calc(-1.5rem - 11px); }
  .receipt-tear::after { right: calc(-1.5rem - 11px); }

  .table-scroll {
    overflow-x: auto;
    scrollbar-width: none;      /* Firefox */
    -ms-overflow-style: none;   /* old Edge/IE */
  }
  .table-scroll::-webkit-scrollbar { display: none; } /* Chrome/Safari */
  table { width: 100%; border-collapse: collapse; font-size: .87rem; }
  thead th {
    text-align: left;
    padding: .95rem 1.3rem .8rem;
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--ink-soft);
    font-weight: 600;
    white-space: nowrap;
  }
  tbody td {
    padding: .8rem 1.3rem;
    border-top: 1px solid var(--line);
    white-space: nowrap;
  }
  tbody tr:hover td { background: var(--bg); }

  .receipt-number { font-family: 'JetBrains Mono', monospace; font-weight: 600; color: var(--ink-soft); }
  .amount-balance { font-family: 'JetBrains Mono', monospace; font-weight: 700; }

  .badge {
    display: inline-flex;
    align-items: center;
    padding: .28rem .65rem;
    border-radius: 999px;
    font-size: .76rem;
    font-weight: 600;
  }
  .badge--success { background: var(--success-tint); color: var(--success); }
  .badge--blue { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .badge--orange { background: var(--brand-orange-tint); color: #c97a12; }
  .badge--neutral { background: var(--bg); color: var(--ink-soft); }

  .row-actions { display: flex; align-items: center; gap: .25rem; }
  .icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border-radius: 7px;
    color: var(--brand-orange);
    border: 0;
    background: none;
    cursor: pointer;
    font: inherit;
    transition: background .12s ease, color .12s ease;
  }
  .icon-btn svg { display: block; }
  .icon-btn:hover { background: var(--brand-orange-tint); color: #c97a12; }
  .row-actions form { display: inline; margin: 0; }
  .icon-btn--danger:hover { background: var(--danger-tint); color: var(--danger); }

  .empty-row { text-align: center; padding: 3rem 1rem !important; white-space: normal; }
  .empty-state { display: flex; flex-direction: column; align-items: center; gap: .6rem; color: var(--ink-soft); }
  .empty-state svg { color: var(--line); }
  .empty-state strong { color: var(--ink); font-size: .95rem; }

  /* ---------- MOBILE: shrink everything down a notch ---------- */
  @media (max-width: 640px) {
    .content { padding: .85rem .7rem 1.75rem; }

    .page-head { margin-bottom: .75rem; gap: .5rem; align-items: center; }
    .greeting {
      font-size: 1rem;
      margin: 0 0 .1rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .subgreeting {
      font-size: .7rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .stats-row { grid-template-columns: 1fr; gap: .45rem; margin-bottom: .75rem; }
    .stat-card { padding: .6rem .7rem; gap: .5rem; border-radius: 9px; }
    .stat-icon { width: 26px; height: 26px; border-radius: 7px; }
    .stat-icon svg { width: 13px; height: 13px; }
    .stat-label { font-size: .58rem; }
    .stat-value { font-size: .82rem; }

    .receipt-card { border-radius: 9px; }
    .receipt-card__top { padding: .65rem .7rem; gap: .4rem; }
    .search-form { min-width: 0; gap: .35rem; }
    .input { padding: .42rem .55rem; font-size: .74rem; border-radius: 7px; }
    .btn { padding: .42rem .65rem; font-size: .74rem; border-radius: 7px; }

    .receipt-tear { margin: 0 .7rem; }
    .receipt-tear::before { left: calc(-.7rem - 7px); }
    .receipt-tear::after { right: calc(-.7rem - 7px); }
    .receipt-tear::before, .receipt-tear::after { width: 14px; height: 14px; top: -7px; }

    table { font-size: .7rem; }
    thead th { padding: .5rem .65rem .45rem; font-size: .58rem; }
    tbody td { padding: .5rem .65rem; }
    .badge { padding: .18rem .42rem; font-size: .62rem; }
    .icon-btn { width: 22px; height: 22px; border-radius: 6px; }
    .icon-btn svg { width: 12px; height: 12px; }
    .row-actions { gap: .1rem; }

    .btn--new {
      width: 26px;
      height: 26px;
      padding: 0;
      border-radius: 6px;
      justify-content: center;
    }
    .btn--new svg { width: 11px; height: 11px; }
    .btn--new__label { display: none; }
  }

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
    .btn, .sidebar, .nav-link { transition: none; }
  }

  /* ---------- MODAL (Add / Edit / View) ---------- */
  body.modal-lock { overflow: hidden; }
  .modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(20, 26, 33, .45);
    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
    z-index: 100;
    align-items: flex-start;
    justify-content: center;
    padding: 3.5vh 1.25rem;
    overflow-y: auto;
  }
  .modal-overlay.open { display: flex; }
  .modal-panel {
    position: relative;
    width: 100%;
    max-width: 960px;
    max-height: 93vh;
    overflow-y: auto;
    border-radius: var(--radius);
    background: var(--bg);
    box-shadow: 0 20px 60px -12px rgba(15, 20, 30, .35);
    animation: modalPop .16s ease-out;
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  .modal-panel::-webkit-scrollbar { display: none; }
  @keyframes modalPop {
    from { opacity: 0; transform: translateY(10px) scale(.98); }
    to   { opacity: 1; transform: none; }
  }
  .modal-close {
    position: absolute;
    top: .7rem;
    right: .7rem;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: none;
    background: var(--surface);
    color: var(--ink-soft);
    font-size: 1.4rem;
    line-height: 1;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 10px rgba(15,20,30,.15);
    z-index: 5;
    transition: background .12s ease, color .12s ease;
  }
  .modal-close:hover { background: var(--danger-tint); color: var(--danger); }
  .modal-loading, .modal-error {
    padding: 4rem 2rem;
    text-align: center;
    color: var(--ink-soft);
    font-size: .9rem;
  }
  .modal-error { color: var(--danger); }

  @media (max-width: 640px) {
    .modal-overlay { padding: 0; align-items: flex-end; }
    .modal-panel { max-width: none; max-height: 92vh; border-radius: 14px 14px 0 0; }
  }

  @media (prefers-reduced-motion: reduce) {
    .modal-panel { animation: none; }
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
      <a href="<?= BASE_URL ?>receipts/index.php" class="nav-link active">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        Receipts
      </a>
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        Invoices
      </a>
      <a href="<?= BASE_URL ?>cashbooks/index.php" class="nav-link">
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
        <button class="topbar__menu" id="menuToggle" type="button" aria-label="Toggle menu" aria-expanded="false" aria-controls="sidebar">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </div>
    </div>

    <div class="content">

      <div class="page-head">
        <div>
          <h1 class="greeting">Receipts</h1>
          <p class="subgreeting"><?= e($companyName) ?> &middot; every payment received, in one place</p>
        </div>
        <a class="btn btn--new" href="form.php" data-modal-url="form.php?ajax=1" aria-label="New receipt" title="New receipt">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
          <span class="btn--new__label">New receipt</span>
        </a>
      </div>

      <div class="stats-row">
        <div class="stat-card">
          <div class="stat-icon stat-icon--blue">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
          </div>
          <div>
            <div class="stat-label">Receipts shown</div>
            <div class="stat-value"><?= (int) $receiptCount ?></div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon stat-icon--success">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 2v20M17 7c0-2-2.5-3-5-3s-5 1-5 3 2 3 5 3 5 1 5 3-2.5 3-5 3-5-1-5-3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
          </div>
          <div>
            <div class="stat-label">Total collected</div>
            <div class="stat-value"><?= money($totalCollected) ?></div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon stat-icon--orange">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 20V10M12 20V4M20 20v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
          </div>
          <div>
            <div class="stat-label">Average receipt</div>
            <div class="stat-value"><?= money($avgReceipt) ?></div>
          </div>
        </div>
      </div>

      <div class="receipt-card">
        <div class="receipt-card__top">
          <form method="get" class="search-form">
            <input class="input" type="text" name="q" placeholder="Search by client or number" value="<?= e($search) ?>">
            <button class="btn btn--ghost" type="submit">Search</button>
          </form>
        </div>

        <div class="receipt-tear"></div>

        <div class="table-scroll">
          <table>
            <thead>
              <tr><th>Number</th><th>Received with thanks from</th><th>Amount</th><th>Payment method</th><th>Date issued</th><th>Actions</th></tr>
            </thead>
            <tbody>
            <?php if (!$receipts): ?>
              <tr>
                <td colspan="6" class="empty-row">
                  <div class="empty-state">
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                    <strong><?= $search !== '' ? 'No receipts match your search.' : 'No receipts yet.' ?></strong>
                    <span><?= $search !== '' ? 'Try a different client name or receipt number.' : 'New receipts you record will show up here.' ?></span>
                  </div>
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach ($receipts as $r): ?>
              <?php $variant = receipt_method_variant((string) $r['payment_method']); ?>
              <tr>
                <td class="receipt-number"><?= e($r['number']) ?></td>
                <td><?= e($r['client_name']) ?></td>
                <td class="amount-balance"><?= money((float) $r['amount']) ?></td>
                <td><span class="badge badge--<?= $variant ?>"><?= e(ucwords(str_replace('_', ' ', $r['payment_method']))) ?></span></td>
                <td><?= e(date('d M Y', strtotime($r['issued_date']))) ?></td>
                <td>
                  <div class="row-actions">
                    <a class="icon-btn" href="preview.php?id=<?= (int) $r['id'] ?>" data-modal-url="preview.php?id=<?= (int) $r['id'] ?>&ajax=1" title="View" aria-label="View receipt <?= e($r['number']) ?>">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
                    </a>
                    <a class="icon-btn" href="form.php?id=<?= (int) $r['id'] ?>" data-modal-url="form.php?id=<?= (int) $r['id'] ?>&ajax=1" title="Edit" aria-label="Edit receipt <?= e($r['number']) ?>">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 20h9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4 12.5-12.5z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                    </a>
                    <a class="icon-btn" href="<?= BASE_URL ?>documents/pdf_generator.php?type=receipt&id=<?= (int) $r['id'] ?>" download title="Download" aria-label="Download receipt <?= e($r['number']) ?>">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    </a>
                    <form method="post" onsubmit="return confirm('Delete this receipt? This cannot be undone.');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <button type="submit" class="icon-btn icon-btn--danger" title="Delete" aria-label="Delete receipt <?= e($r['number']) ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M4 7h16M9 7V4h6v3M6 7l1 13a2 2 0 002 2h6a2 2 0 002-2l1-13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

</div>

<!-- Add / Edit / View modal. Content is fetched from form.php / preview.php
     (with ?ajax=1) and injected here, so those actions never navigate to a
     new page — the receipts list stays mounted underneath, blurred. -->
<div class="modal-overlay" id="modalOverlay" aria-hidden="true">
  <div class="modal-panel" id="modalPanel" role="dialog" aria-modal="true">
    <button class="modal-close" id="modalClose" type="button" aria-label="Close">&times;</button>
    <div id="modalBody"></div>
  </div>
</div>

<script>
  // Event-delegated toggle: instead of grabbing element references once at
  // load (which silently breaks if this page is later wrapped in a shared
  // layout/header include that introduces a duplicate id="menuToggle" or
  // id="sidebar" elsewhere on the rendered page), every click is resolved
  // fresh from the actual tapped element. This keeps working even if the
  // page markup around this component changes.
  document.addEventListener('click', function (e) {
    var toggleBtn = e.target.closest('#menuToggle');
    var overlayEl = e.target.closest('#sidebarOverlay');

    if (!toggleBtn && !overlayEl) return;

    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var menuToggle = document.getElementById('menuToggle');

    if (!sidebar || !overlay || !menuToggle) {
      console.warn('Sidebar toggle: missing element(s)', { sidebar: !!sidebar, overlay: !!overlay, menuToggle: !!menuToggle });
      return;
    }

    if (toggleBtn) {
      e.preventDefault();
      var isOpen = sidebar.classList.toggle('open');
      overlay.classList.toggle('open', isOpen);
      menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      return;
    }

    if (overlayEl) {
      sidebar.classList.remove('open');
      overlay.classList.remove('open');
      menuToggle.setAttribute('aria-expanded', 'false');
    }
  });
</script>

<script>
  // ---------- Add / Edit / View modal ----------
  (function () {
    var modalOverlay = document.getElementById('modalOverlay');
    var modalPanel = document.getElementById('modalPanel');
    var modalBody = document.getElementById('modalBody');
    var modalClose = document.getElementById('modalClose');

    // <script> tags inserted via innerHTML don't execute automatically —
    // clone each into a fresh <script> element so the browser runs it.
    function runScripts(container) {
      var scripts = container.querySelectorAll('script');
      scripts.forEach(function (oldScript) {
        var newScript = document.createElement('script');
        for (var i = 0; i < oldScript.attributes.length; i++) {
          var attr = oldScript.attributes[i];
          newScript.setAttribute(attr.name, attr.value);
        }
        newScript.textContent = oldScript.textContent;
        oldScript.parentNode.replaceChild(newScript, oldScript);
      });
    }

    function openModal(url) {
      modalBody.innerHTML = '<div class="modal-loading">Loading…</div>';
      modalOverlay.classList.add('open');
      modalOverlay.setAttribute('aria-hidden', 'false');
      document.body.classList.add('modal-lock');
      modalPanel.scrollTop = 0;

      fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (res) {
          if (!res.ok) throw new Error('Request failed');
          return res.text();
        })
        .then(function (html) {
          modalBody.innerHTML = html;
          bindForm();
          runScripts(modalBody);
        })
        .catch(function () {
          modalBody.innerHTML = '<div class="modal-error">Couldn\'t load this receipt. Please try again.</div>';
        });
    }

    function closeModal() {
      modalOverlay.classList.remove('open');
      modalOverlay.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('modal-lock');
      modalBody.innerHTML = '';
    }

    // Wire up the receipt form (if the loaded fragment contains one) so
    // submitting it saves via fetch instead of doing a full page POST.
    function bindForm() {
      var form = modalBody.querySelector('#receiptForm');
      if (!form) return;

      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = form.querySelector('.submit-btn');
        var originalLabel = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Saving…'; }

        fetch(form.getAttribute('action') || window.location.href, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            if (data.success) {
              closeModal();
              window.location.reload();
            } else {
              var alertEl = modalBody.querySelector('.alert');
              if (!alertEl) {
                alertEl = document.createElement('div');
                alertEl.className = 'alert';
                form.parentNode.insertBefore(alertEl, form);
              }
              alertEl.textContent = data.error || 'Something went wrong. Please check the form and try again.';
              if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = originalLabel; }
            }
          })
          .catch(function () {
            if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = originalLabel; }
            alert('Something went wrong saving the receipt. Please try again.');
          });
      });
    }

    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-modal-url]');
      if (trigger) {
        e.preventDefault();
        openModal(trigger.getAttribute('data-modal-url'));
        return;
      }

      if (e.target.closest('[data-modal-close]') || e.target.closest('#modalClose')) {
        closeModal();
        return;
      }

      // Click on the dimmed backdrop itself (not the panel) closes it.
      if (e.target === modalOverlay) {
        closeModal();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modalOverlay.classList.contains('open')) {
        closeModal();
      }
    });
  })();
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());