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

$company = current_company();
$companyName = $company['name'] ?? APP_NAME;
$accentColor = $company['accent_color'] ?? '#1a73e8';
$density = $company['density'] ?? 'comfortable';

$receiptsTotal = db()->prepare('SELECT COUNT(*) c, COALESCE(SUM(amount),0) s FROM receipts WHERE company_id = ?');
$receiptsTotal->execute([$companyId]);
$receiptsRow = $receiptsTotal->fetch();

$invoicesOutstanding = db()->prepare("SELECT COUNT(*) c, COALESCE(SUM(grand_total),0) s FROM invoices WHERE company_id = ? AND status IN ('sent','overdue')");
$invoicesOutstanding->execute([$companyId]);
$invoicesRow = $invoicesOutstanding->fetch();

$cashIn = db()->prepare("SELECT COALESCE(SUM(amount),0) s FROM cashbooks WHERE company_id = ? AND type = 'in'");
$cashIn->execute([$companyId]);
$cashInTotal = (float) $cashIn->fetch()['s'];

$cashOut = db()->prepare("SELECT COALESCE(SUM(amount),0) s FROM cashbooks WHERE company_id = ? AND type = 'out'");
$cashOut->execute([$companyId]);
$cashOutTotal = (float) $cashOut->fetch()['s'];
$cashBalance = $cashInTotal - $cashOutTotal;

// Used to scale the cash flow bars against whichever side is larger
$cashFlowMax = max($cashInTotal, $cashOutTotal, 1);
$cashInPct = round(($cashInTotal / $cashFlowMax) * 100, 1);
$cashOutPct = round(($cashOutTotal / $cashFlowMax) * 100, 1);

$pageTitle = 'Dashboard';
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));
$todayLabel = date('l, j F Y');
?>
<!DOCTYPE html>
<html lang="en" data-density="<?= e($density) ?>">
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
    --brand-orange-tint: #fff4e5;
    --green: #1e9e63;
    --green-tint: #e6f7ee;
    --red: #e5484d;
    --red-tint: #fdeceb;
    --line: #dde6f5;
    --radius: 12px;
    --sidebar-w: 240px;
  }

  /* ---------- APPEARANCE: accent, density ---------- */
  :root {
    --brand-blue: <?= e($accentColor) ?>;
    --brand-blue-dark: <?= e($accentColor) ?>;
    --brand-blue-tint: color-mix(in srgb, <?= e($accentColor) ?> 12%, white);
  }

  html[data-density="compact"] .stat-card,
  html[data-density="compact"] .panel,
  html[data-density="compact"] .action-tile,
  html[data-density="compact"] .flow-row {
    padding-top: .6rem;
    padding-bottom: .6rem;
  }
  html[data-density="compact"] .stat-grid,
  html[data-density="compact"] .lower-grid,
  html[data-density="compact"] .actions-grid {
    gap: .55rem;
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
  .topbar__brand {
    display: flex;
    align-items: center;
  }
  .topbar__brand .brand-logo { max-height: 28px; }
  .topbar__right {
    margin-left: auto;
    display: flex;
    align-items: center;
    gap: .6rem;
  }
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
    max-width: 1080px;
    margin: 0 auto;
    padding: 1.5rem 1.25rem 3rem;
  }

  /* ---------- HEADER ---------- */
  .page-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.75rem;
    flex-wrap: nowrap;
  }
  .greeting-block { min-width: 0; }
  .eyebrow {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    font-size: .72rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .07em;
    color: var(--brand-blue);
    margin-bottom: .35rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
  }
  .eyebrow-dot {
    width: 6px; height: 6px; border-radius: 50%;
    background: var(--green);
    box-shadow: 0 0 0 3px var(--green-tint);
    flex-shrink: 0;
  }
  .greeting {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.55rem;
    margin-bottom: .25rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .subgreeting {
    color: var(--ink-soft);
    font-size: .9rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .header-date {
    flex-shrink: 0;
    text-align: right;
    font-size: .78rem;
    color: var(--ink-soft);
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: .55rem .85rem;
  }
  .header-date strong {
    display: block;
    font-family: 'JetBrains Mono', monospace;
    font-size: .82rem;
    color: var(--ink);
    font-weight: 600;
  }

  /* ---------- STAT GRID ---------- */
  .stat-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: .9rem;
    margin-bottom: 1.1rem;
  }
  .stat-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.1rem 1.2rem;
    position: relative;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    gap: .7rem;
  }
  .stat-card::before {
    content: "";
    position: absolute;
    top: 0; left: 0; bottom: 0;
    width: 3px;
    background: var(--brand-blue);
  }
  .stat-card.accent::before { background: var(--brand-orange); }
  .stat-card.positive::before { background: var(--green); }
  .stat-card__icon {
    width: 34px; height: 34px;
    border-radius: 9px;
    display: flex; align-items: center; justify-content: center;
    background: var(--brand-blue-tint); color: var(--brand-blue);
  }
  .stat-card.accent .stat-card__icon { background: var(--brand-orange-tint); color: #c77700; }
  .stat-card.positive .stat-card__icon { background: var(--green-tint); color: var(--green); }
  .stat-card__label {
    font-size: .74rem; text-transform: uppercase; letter-spacing: .06em;
    color: var(--ink-soft); font-weight: 600;
  }
  .stat-card__value {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 700; font-size: 1.5rem;
  }
  .stat-card__foot {
    font-size: .76rem;
    color: var(--ink-soft);
  }

  /* ---------- TWO-COLUMN LOWER SECTION ---------- */
  .lower-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: .9rem;
    margin-bottom: 1.75rem;
  }

  .panel {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.3rem;
  }
  .panel__title {
    margin-bottom: .2rem;
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: .98rem;
  }
  .panel__subtitle {
    margin-bottom: 1.1rem;
    font-size: .78rem;
    color: var(--ink-soft);
  }

  /* cash flow bars */
  .flow-row { margin-bottom: 1rem; }
  .flow-row:last-child { margin-bottom: 0; }
  .flow-row__head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-bottom: .4rem;
    font-size: .82rem;
  }
  .flow-row__label { display: flex; align-items: center; gap: .45rem; font-weight: 600; }
  .flow-dot { width: 8px; height: 8px; border-radius: 50%; }
  .flow-dot.in { background: var(--green); }
  .flow-dot.out { background: var(--red); }
  .flow-row__value { font-family: 'JetBrains Mono', monospace; color: var(--ink-soft); }
  .flow-track {
    height: 8px;
    border-radius: 999px;
    background: var(--bg);
    overflow: hidden;
  }
  .flow-bar { height: 100%; border-radius: 999px; }
  .flow-bar.in { background: var(--green); }
  .flow-bar.out { background: var(--red); }

  .flow-balance {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 1.2rem;
    padding-top: 1.1rem;
    border-top: 1px dashed var(--line);
  }
  .flow-balance__label { font-size: .82rem; color: var(--ink-soft); font-weight: 600; }
  .flow-balance__value {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 700;
    font-size: 1.15rem;
  }

  /* quick actions as tiles */
  .actions-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: .7rem;
  }
  .action-tile {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .85rem .9rem;
    border-radius: 10px;
    border: 1px solid var(--line);
    background: var(--bg);
    transition: border-color .15s ease, background .15s ease;
  }
  .action-tile:hover { border-color: var(--brand-blue); background: var(--brand-blue-tint); }
  .action-tile__icon {
    width: 36px; height: 36px;
    border-radius: 9px;
    background: var(--surface);
    border: 1px solid var(--line);
    display: flex; align-items: center; justify-content: center;
    color: var(--brand-blue);
    flex-shrink: 0;
  }
  .action-tile__text { min-width: 0; }
  .action-tile__title { font-size: .87rem; font-weight: 600; }
  .action-tile__sub { font-size: .75rem; color: var(--ink-soft); }

  /* ---------- MOBILE: shrink everything down a notch ---------- */
  @media (max-width: 640px) {
    .content { padding: 1.1rem .9rem 2.2rem; }

    .page-header { margin-bottom: 1.25rem; gap: .6rem; }
    .eyebrow { font-size: .62rem; margin-bottom: .25rem; }
    .eyebrow-dot { width: 5px; height: 5px; }
    .greeting { font-size: 1.05rem; margin-bottom: .12rem; }
    .subgreeting { font-size: .76rem; }
    .header-date { font-size: .58rem; padding: .3rem .5rem; border-radius: 7px; }
    .header-date strong { font-size: .62rem; }

    .stat-grid { gap: .6rem; margin-bottom: .8rem; }
    .stat-card { padding: .8rem .85rem; gap: .5rem; }
    .stat-card__icon { width: 28px; height: 28px; border-radius: 7px; }
    .stat-card__icon svg { width: 14px; height: 14px; }
    .stat-card__label { font-size: .66rem; }
    .stat-card__value { font-size: 1.15rem; }
    .stat-card__foot { font-size: .68rem; }

    .lower-grid { gap: .6rem; margin-bottom: 1.25rem; }
    .panel { padding: .95rem; }
    .panel__title { font-size: .88rem; }
    .panel__subtitle { font-size: .72rem; margin-bottom: .85rem; }

    .flow-row { margin-bottom: .75rem; }
    .flow-row__head { font-size: .74rem; margin-bottom: .3rem; }
    .flow-track { height: 6px; }
    .flow-balance { margin-top: .9rem; padding-top: .85rem; }
    .flow-balance__label { font-size: .74rem; }
    .flow-balance__value { font-size: .98rem; }

    .actions-grid { gap: .5rem; }
    .action-tile { padding: .65rem .7rem; gap: .6rem; }
    .action-tile__icon { width: 30px; height: 30px; border-radius: 8px; }
    .action-tile__icon svg { width: 14px; height: 14px; }
    .action-tile__title { font-size: .8rem; }
    .action-tile__sub { font-size: .68rem; }
  }

  @media (min-width: 640px) {
    .stat-grid { grid-template-columns: repeat(4, 1fr); }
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
    .lower-grid { grid-template-columns: 1.2fr .8fr; align-items: stretch; }
  }

  @media (prefers-reduced-motion: reduce) {
    .btn, .sidebar, .flow-bar, .action-tile { transition: none; }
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
      <a href="<?= BASE_URL ?>dashboard/index.php" class="nav-link active">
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
        <button class="topbar__menu" id="menuToggle" aria-label="Toggle menu">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </div>
    </div>

    <div class="content">

      <div class="page-header">
        <div class="greeting-block">
          <div class="eyebrow"><span class="eyebrow-dot"></span> All systems up to date</div>
          <h1 class="greeting"><?= e($greeting) ?>, <?= e(explode(' ', $user['name'])[0]) ?></h1>
          <p class="subgreeting"><?= e($companyName) ?> · here's where things stand today</p>
        </div>
        <div class="header-date">
          Today
          <strong><?= e($todayLabel) ?></strong>
        </div>
      </div>

      <div class="stat-grid">
        <div class="stat-card">
          <div class="stat-card__icon">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
          </div>
          <div>
            <div class="stat-card__label">Receipts issued</div>
            <div class="stat-card__value" data-count="<?= (int) $receiptsRow['c'] ?>">0</div>
          </div>
          <div class="stat-card__foot">Total count on record</div>
        </div>
        <div class="stat-card">
          <div class="stat-card__icon">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M12 2v20M17 6.5c0-1.9-2.2-3.5-5-3.5s-5 1.6-5 3.5S9.2 10 12 10s5 1.6 5 3.5-2.2 3.5-5 3.5-5-1.6-5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
          </div>
          <div>
            <div class="stat-card__label">Receipts total</div>
            <div class="stat-card__value" data-money data-count="<?= (float) $receiptsRow['s'] ?>">UGX 0</div>
          </div>
          <div class="stat-card__foot">Collected to date</div>
        </div>
        <div class="stat-card accent">
          <div class="stat-card__icon">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
          </div>
          <div>
            <div class="stat-card__label">Outstanding invoices</div>
            <div class="stat-card__value" data-money data-count="<?= (float) $invoicesRow['s'] ?>">UGX 0</div>
          </div>
          <div class="stat-card__foot"><?= (int) $invoicesRow['c'] ?> awaiting payment</div>
        </div>
        <div class="stat-card positive">
          <div class="stat-card__icon">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
          </div>
          <div>
            <div class="stat-card__label">Cash balance</div>
            <div class="stat-card__value" data-money data-count="<?= $cashBalance ?>">UGX 0</div>
          </div>
          <div class="stat-card__foot">Across all cash books</div>
        </div>
      </div>

      <div class="lower-grid">
        <div class="panel">
          <h2 class="panel__title">Cash flow</h2>
          <p class="panel__subtitle">Money in versus money out, all time</p>

          <div class="flow-row">
            <div class="flow-row__head">
              <span class="flow-row__label"><span class="flow-dot in"></span> Cash in</span>
              <span class="flow-row__value">UGX <?= number_format($cashInTotal) ?></span>
            </div>
            <div class="flow-track"><div class="flow-bar in" style="width: <?= $cashInPct ?>%"></div></div>
          </div>

          <div class="flow-row">
            <div class="flow-row__head">
              <span class="flow-row__label"><span class="flow-dot out"></span> Cash out</span>
              <span class="flow-row__value">UGX <?= number_format($cashOutTotal) ?></span>
            </div>
            <div class="flow-track"><div class="flow-bar out" style="width: <?= $cashOutPct ?>%"></div></div>
          </div>

          <div class="flow-balance">
            <span class="flow-balance__label">Net balance</span>
            <span class="flow-balance__value">UGX <?= number_format($cashBalance) ?></span>
          </div>
        </div>

        <div class="panel">
          <h2 class="panel__title">Quick actions</h2>
          <p class="panel__subtitle">Jump straight into a new record</p>
          <div class="actions-grid">
            <a class="action-tile" href="<?= BASE_URL ?>receipts/form.php">
              <span class="action-tile__icon">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
              </span>
              <span class="action-tile__text">
                <div class="action-tile__title">New receipt</div>
                <div class="action-tile__sub">Record a payment received</div>
              </span>
            </a>
            <a class="action-tile" href="<?= BASE_URL ?>invoices/form.php">
              <span class="action-tile__icon">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
              </span>
              <span class="action-tile__text">
                <div class="action-tile__title">New invoice</div>
                <div class="action-tile__sub">Bill a client for work done</div>
              </span>
            </a>
            <a class="action-tile" href="<?= BASE_URL ?>cashbooks/form.php">
              <span class="action-tile__icon">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
              </span>
              <span class="action-tile__text">
                <div class="action-tile__title">New cash entry</div>
                <div class="action-tile__sub">Log cash moving in or out</div>
              </span>
            </a>
          </div>
        </div>
      </div>

    </div>
  </div>

</div>

<script>
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebarOverlay');
  var menuToggle = document.getElementById('menuToggle');

  function openSidebar() {
    sidebar.classList.add('open');
    overlay.classList.add('open');
  }
  function closeSidebar() {
    sidebar.classList.remove('open');
    overlay.classList.remove('open');
  }

  menuToggle.addEventListener('click', function () {
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
  });
  overlay.addEventListener('click', closeSidebar);

  // Count-up animation for stat card values
  var prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  document.querySelectorAll('.stat-card__value[data-count]').forEach(function (el) {
    var target = parseFloat(el.getAttribute('data-count')) || 0;
    var isMoney = el.hasAttribute('data-money');

    function format(n) {
      var rounded = Math.round(n);
      var formatted = rounded.toLocaleString('en-US');
      return isMoney ? 'UGX ' + formatted : formatted;
    }

    if (prefersReducedMotion || target === 0) {
      el.textContent = format(target);
      return;
    }

    var start = null;
    var duration = 700;

    function step(timestamp) {
      if (!start) start = timestamp;
      var progress = Math.min((timestamp - start) / duration, 1);
      var eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = format(target * eased);
      if (progress < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  });

  // Animate cash flow bars in on load
  document.querySelectorAll('.flow-bar').forEach(function (bar) {
    var width = bar.style.width;
    if (prefersReducedMotion) return;
    bar.style.width = '0%';
    requestAnimationFrame(function () {
      bar.style.transition = 'width .8s cubic-bezier(.22,.61,.36,1)';
      requestAnimationFrame(function () { bar.style.width = width; });
    });
  });
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());