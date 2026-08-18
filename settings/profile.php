<?php
// Buffer everything so we can strip any accidental leading whitespace/BOM
// coming from config.php or other includes — that whitespace renders as a
// blank strip above the page and pushes the sidebar down, even though the
// CSS itself correctly pins it to top:0.
ob_start();

require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$error = '';

// Fetch the full row up front — used both for the POST validation below
// and to render the profile summary/account info further down the page.
$stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$user['id']]);
$fullUser = $stmt->fetch();

$companyName = null;
if (!empty($user['company_id'])) {
    $companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
    $companyStmt->execute([$user['company_id']]);
    $companyName = $companyStmt->fetch()['name'] ?? null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!$name || !$email) {
        $error = 'Name and email are required.';
    } elseif ($newPassword) {
        if (!password_verify($currentPassword, $fullUser['password_hash'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($newPassword) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'New password and confirmation do not match.';
        }
    }

    if (!$error) {
        if ($newPassword) {
            db()->prepare('UPDATE users SET name=?, email=?, password_hash=? WHERE id=?')
                ->execute([$name, $email, password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]);
        } else {
            db()->prepare('UPDATE users SET name=?, email=? WHERE id=?')
                ->execute([$name, $email, $user['id']]);
        }
        flash('success', 'Profile updated.');
        redirect('settings/profile.php');
    }
}

$successMsg = flash('success');
$pageTitle = 'My Profile';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));
$memberSince = !empty($fullUser['created_at']) ? date('M Y', strtotime($fullUser['created_at'])) : null;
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

    /* Hide scrollbar (Firefox / legacy Edge) */
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  /* Hide scrollbar (Chrome, Safari, Opera) */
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
  }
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
    max-width: 640px;
    margin: 0 auto;
    padding: 1.75rem 1.25rem 3rem;
  }
  .page-heading {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.5rem;
    margin: 0 0 .2rem;
  }
  .page-sub { color: var(--ink-soft); font-size: .9rem; margin: 0 0 1.4rem; }

  .alert {
    padding: .7rem .9rem;
    border-radius: 8px;
    margin-bottom: 1.1rem;
    font-size: .86rem;
  }
  .alert--error { background: var(--danger-tint); color: var(--danger); border: 1px solid rgba(214,69,69,0.2); }
  .alert--success { background: var(--success-tint); color: var(--success); border: 1px solid rgba(30,158,106,0.2); }

  /* ---------- PROFILE SUMMARY HERO ---------- */
  .profile-hero {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.4rem;
    margin-bottom: 1.1rem;
    display: flex;
    align-items: center;
    gap: 1rem;
  }
  .profile-hero__avatar {
    width: 58px; height: 58px; border-radius: 50%;
    background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 1.4rem; flex-shrink: 0;
    font-family: 'Sora', sans-serif;
  }
  .profile-hero__name {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.1rem;
    margin-bottom: .15rem;
  }
  .profile-hero__email { color: var(--ink-soft); font-size: .86rem; margin-bottom: .5rem; }
  .profile-hero__meta {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem .5rem;
  }
  .meta-chip {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .25rem .6rem;
    border-radius: 999px;
    background: var(--bg);
    color: var(--ink-soft);
    font-size: .74rem;
    font-weight: 600;
  }
  .meta-chip svg { flex-shrink: 0; }

  /* ---------- CARDS / FORM ---------- */
  .card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.4rem;
    margin-bottom: 1.1rem;
  }
  .card-heading {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1rem;
    margin-bottom: .2rem;
  }
  .card-subheading {
    color: var(--ink-soft);
    font-size: .82rem;
    margin-bottom: 1.2rem;
  }

  .field { margin-bottom: 1.05rem; }
  .field:last-child { margin-bottom: 0; }
  .field label {
    font-size: .74rem; font-weight: 600; text-transform: uppercase;
    letter-spacing: .06em; color: var(--ink-soft); margin-bottom: .4rem; display: block;
  }
  .field-input {
    width: 100%;
    padding: .68rem .8rem;
    border-radius: 8px;
    border: 1px solid var(--line);
    font-size: .95rem;
    background: var(--bg);
    font-family: inherit;
    color: var(--ink);
    transition: border-color .15s ease, background .15s ease;
  }
  .field-input:focus {
    outline: none;
    border-color: var(--brand-blue);
    background: var(--surface);
    box-shadow: 0 0 0 3px rgba(26, 115, 232, 0.14);
  }
  .field-hint { font-size: .78rem; color: var(--ink-soft); margin-top: .35rem; }

  .password-field { position: relative; }
  .password-field .field-input { padding-right: 2.6rem; }
  .password-toggle {
    position: absolute;
    right: .5rem;
    top: 50%;
    transform: translateY(-50%);
    width: 28px; height: 28px;
    border: none;
    background: none;
    color: var(--ink-soft);
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    border-radius: 6px;
  }
  .password-toggle:hover { background: var(--bg); color: var(--ink); }

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .68rem 1.3rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .9rem;
    cursor: pointer; transition: background .15s ease;
  }
  .btn:hover { background: var(--brand-blue-dark); }

  .danger-card {
    background: var(--danger-tint);
    border: 1px solid rgba(214,69,69,0.2);
    border-radius: var(--radius);
    padding: 1.2rem 1.4rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
  }
  .danger-card p { margin: 0; font-size: .85rem; color: var(--ink-soft); }
  .danger-card strong { display: block; color: var(--ink); font-size: .92rem; margin-bottom: .15rem; }
  .btn--danger {
    background: transparent;
    color: var(--danger);
    border: 1px solid var(--danger);
    padding: .55rem 1.1rem;
    border-radius: 8px;
    font-weight: 600;
    font-size: .85rem;
    cursor: pointer;
    white-space: nowrap;
  }
  .btn--danger:hover { background: rgba(214,69,69,0.08); }

  /* ---------- MOBILE: shrink everything down a notch ---------- */
  @media (max-width: 640px) {
    .content { padding: 1.1rem .9rem 2.2rem; }

    .page-heading { font-size: 1.15rem; margin: 0 0 .15rem; }
    .page-sub { font-size: .78rem; margin: 0 0 1rem; }

    .alert { padding: .55rem .7rem; font-size: .78rem; margin-bottom: .85rem; }

    .profile-hero { padding: 1rem; gap: .75rem; margin-bottom: .85rem; }
    .profile-hero__avatar { width: 46px; height: 46px; font-size: 1.1rem; }
    .profile-hero__name { font-size: .95rem; }
    .profile-hero__email { font-size: .78rem; margin-bottom: .4rem; }
    .meta-chip { font-size: .68rem; padding: .2rem .5rem; }
    .meta-chip svg { width: 11px; height: 11px; }

    .card { padding: 1rem; margin-bottom: .85rem; }
    .card-heading { font-size: .92rem; }
    .card-subheading { font-size: .76rem; margin-bottom: .9rem; }

    .field { margin-bottom: .8rem; }
    .field label { font-size: .68rem; margin-bottom: .3rem; }
    .field-input { padding: .55rem .7rem; font-size: .85rem; }
    .field-hint { font-size: .72rem; }
    .password-toggle { width: 24px; height: 24px; }
    .password-toggle svg { width: 15px; height: 15px; }

    .btn { padding: .55rem 1.05rem; font-size: .82rem; width: 100%; justify-content: center; }

    .danger-card { padding: .9rem 1rem; gap: .7rem; }
    .danger-card p { font-size: .76rem; }
    .danger-card strong { font-size: .84rem; }
    .btn--danger { padding: .5rem 1rem; font-size: .78rem; }
  }

  @media (max-width: 480px) {
    .profile-hero { flex-direction: column; align-items: flex-start; }
    .danger-card { flex-direction: column; align-items: flex-start; }
    .btn--danger { width: 100%; justify-content: center; }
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
      <h1 class="page-heading">My Profile</h1>
      <p class="page-sub">Manage your name, email, and password.</p>

      <?php if ($successMsg): ?><div class="alert alert--success"><?= e($successMsg) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>

      <div class="profile-hero">
        <div class="profile-hero__avatar"><?= e($initial) ?></div>
        <div>
          <div class="profile-hero__name"><?= e($user['name'] ?? '') ?></div>
          <div class="profile-hero__email"><?= e($user['email'] ?? $fullUser['email'] ?? '') ?></div>
          <div class="profile-hero__meta">
            <?php if ($companyName): ?>
              <span class="meta-chip">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><rect x="4" y="3" width="16" height="18" rx="1.5" stroke="currentColor" stroke-width="2"/><path d="M9 8h6M9 12h6M9 16h3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                <?= e($companyName) ?>
              </span>
            <?php endif; ?>
            <?php if ($memberSince): ?>
              <span class="meta-chip">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="2"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                Member since <?= e($memberSince) ?>
              </span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <form method="post" id="profileForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="card">
          <div class="card-heading">Account details</div>
          <div class="card-subheading">Your name and email are shown on receipts and invoices you issue.</div>

          <div class="field">
            <label for="name">Name</label>
            <input class="field-input" id="name" name="name" value="<?= e($user['name']) ?>" required>
          </div>
          <div class="field">
            <label for="email">Email</label>
            <input class="field-input" type="email" id="email" name="email" value="<?= e($user['email']) ?>" required>
          </div>
        </div>

        <div class="card">
          <div class="card-heading">Change password</div>
          <div class="card-subheading">Leave these blank if you don't want to change your password.</div>

          <div class="field">
            <label for="current_password">Current password</label>
            <div class="password-field">
              <input class="field-input" type="password" id="current_password" name="current_password" autocomplete="current-password">
              <button type="button" class="password-toggle" data-toggle-for="current_password" aria-label="Show current password">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
              </button>
            </div>
          </div>
          <div class="field">
            <label for="new_password">New password</label>
            <div class="password-field">
              <input class="field-input" type="password" id="new_password" name="new_password" minlength="6" autocomplete="new-password">
              <button type="button" class="password-toggle" data-toggle-for="new_password" aria-label="Show new password">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
              </button>
            </div>
            <div class="field-hint">At least 6 characters.</div>
          </div>
          <div class="field">
            <label for="confirm_password">Confirm new password</label>
            <div class="password-field">
              <input class="field-input" type="password" id="confirm_password" name="confirm_password" minlength="6" autocomplete="new-password">
              <button type="button" class="password-toggle" data-toggle-for="confirm_password" aria-label="Show password confirmation">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
              </button>
            </div>
          </div>
        </div>

        <button class="btn" type="submit">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
          Save changes
        </button>
      </form>

      <div class="danger-card" style="margin-top: 1.4rem;">
        <p><strong>Log out</strong>End your current session on this device.</p>
        <a href="<?= BASE_URL ?>auth/logout.php" class="btn--danger">Log out</a>
      </div>
    </div>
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
    var pwToggle = e.target.closest('.password-toggle');

    if (pwToggle) {
      var targetInput = document.getElementById(pwToggle.getAttribute('data-toggle-for'));
      if (targetInput) {
        var showing = targetInput.type === 'text';
        targetInput.type = showing ? 'password' : 'text';
        pwToggle.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
      }
      return;
    }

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

  // Client-side password checks mirror the server-side validation, so the
  // person finds out before submitting rather than after a round trip.
  document.getElementById('profileForm').addEventListener('submit', function (e) {
    var newPassword = document.getElementById('new_password').value;
    var currentPassword = document.getElementById('current_password').value;
    var confirmPassword = document.getElementById('confirm_password').value;

    if (newPassword && !currentPassword) {
      e.preventDefault();
      document.getElementById('current_password').focus();
      alert('Enter your current password to set a new one.');
    } else if (newPassword && newPassword.length < 6) {
      e.preventDefault();
      document.getElementById('new_password').focus();
      alert('New password must be at least 6 characters.');
    } else if (newPassword && newPassword !== confirmPassword) {
      e.preventDefault();
      document.getElementById('confirm_password').focus();
      alert('New password and confirmation do not match.');
    }
  });
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());