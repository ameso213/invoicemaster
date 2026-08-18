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
$id = (int) ($_GET['id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM invoices WHERE id = ? AND company_id = ?');
$stmt->execute([$id, $companyId]);
$invoice = $stmt->fetch();
if (!$invoice) {
    redirect('invoices/index.php');
}

$itemStmt = db()->prepare('SELECT * FROM invoice_items WHERE invoice_id = ?');
$itemStmt->execute([$id]);
$items = $itemStmt->fetchAll();

$companyStmt = db()->prepare('SELECT * FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$company = $companyStmt->fetch();

$isProforma = $invoice['status'] === 'proforma';
$title = $isProforma ? 'PROFORMA INVOICE' : 'INVOICE';
$pageTitle = $title . ' ' . $invoice['number'];
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));

/**
 * Converts a number to words (used for the "Amount in words" line).
 * Supports whole shillings/dollars up to billions.
 */
function number_to_words(float $number, string $currencyLabel = 'Shillings'): string
{
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    $toWords = function (int $num) use (&$toWords, $ones, $tens): string {
        if ($num < 20) return $ones[$num];
        if ($num < 100) return trim($tens[intdiv($num, 10)] . ' ' . $ones[$num % 10]);
        if ($num < 1000) return trim($ones[intdiv($num, 100)] . ' Hundred ' . $toWords($num % 100));
        if ($num < 1000000) return trim($toWords(intdiv($num, 1000)) . ' Thousand ' . $toWords($num % 1000));
        if ($num < 1000000000) return trim($toWords(intdiv($num, 1000000)) . ' Million ' . $toWords($num % 1000000));
        return trim($toWords(intdiv($num, 1000000000)) . ' Billion ' . $toWords($num % 1000000000));
    };

    $whole = (int) floor($number);
    $words = $whole === 0 ? 'Zero' : $toWords($whole);
    return trim($words) . ' ' . $currencyLabel . ' Only';
}

$currencyLabel = defined('CURRENCY_LABEL') ? CURRENCY_LABEL : 'UGX';
$amountInWords = number_to_words((float) $invoice['grand_total'], $currencyLabel);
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

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .5rem .9rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .82rem;
    cursor: pointer; transition: background .15s ease; white-space: nowrap;
  }
  .btn:hover { background: var(--brand-blue-dark); color: #fff; }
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

  .actions-bar {
    display: flex;
    gap: .6rem;
    flex-wrap: wrap;
    margin-bottom: 1.25rem;
  }

  /* ---------- INVOICE SHEET (Code Catalyst Labs template, wired to real data) ---------- */
  /* Fixed, print-faithful layout (850px wide with several fixed-px boxes:
     date-info-table, doc-no, status-tag, etc.) so it can't be made
     "responsive" by shrinking fonts alone — those boxes would still
     overflow a phone screen. Instead .sheet-wrap scales the whole sheet
     down as one unit via a JS-computed transform (fitSheet, see script
     at the bottom), the same approach used on the receipt view, so the
     invoice keeps its exact print design at any screen size. */
  .sheet-wrap {
    max-width: 850px;
    margin: 0 auto;
    overflow: hidden;
  }
  .sheet {
    width: 850px;
    background: #ffffff;
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 28px 30px;
    font-family: Arial, Helvetica, sans-serif;
    color: #111;
    transform-origin: top left;
  }
  .sheet table { border-collapse: collapse; width: 100%; }

  .header-table td { vertical-align: top; padding: 0; }
  .header-table td.divider { width: 6px; padding: 0; }
  .header-table td.divider .vline { width: 2px; background: #222; height: 100%; min-height: 90px; margin: 0 auto; }
  .logo-block img { max-width: 260px; max-height: 110px; object-fit: contain; display: block; }
  .tagline { font-weight: bold; font-size: 11px; margin-top: 4px; letter-spacing: .2px; color: #444; }

  .contact-block { text-align: left; font-size: 12.5px; line-height: 1.5; }
  .contact-block .row { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
  .contact-icon {
    display: inline-flex; align-items: center; justify-content: center;
    width: 20px; height: 20px; flex: 0 0 20px; border-radius: 50%;
    border: 1.5px solid var(--brand-blue); color: var(--brand-blue); margin-top: 1px;
  }
  .contact-icon svg { width: 11px; height: 11px; fill: none; stroke: var(--brand-blue); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

  .doc-no-row { position: relative; margin-top: 14px; min-height: 30px; }
  .doc-no {
    position: absolute; left: 0; top: 50%; transform: translateY(-50%);
    font-size: 22px; font-weight: bold; font-family: 'Sora', Arial, sans-serif;
  }
  .doc-no span { color: var(--danger); }
  .doc-status-title {
    text-align: center; font-style: italic; font-weight: bold; font-size: 14px;
    line-height: 1.35; color: var(--brand-blue-dark);
  }

  .status-wrap { text-align: right; margin: 12px 0 0; }
  .status-tag {
    display: inline-block; background: #1a1a1a; color: #fff;
    font-style: italic; font-weight: bold; font-size: 15px;
    padding: 6px 22px; border: 1px solid #000; border-radius: 8px;
    text-transform: capitalize;
  }
  .status-tag--paid { background: var(--success); border-color: var(--success); }
  .status-tag--overdue { background: var(--danger); border-color: var(--danger); }

  .ms-date-table td { vertical-align: top; padding: 0; }
  .ms-box { border: 1px solid #000; min-height: 90px; padding: 10px 12px; font-size: 13px; }
  .ms-box .label { font-weight: bold; }
  .ms-box .ms-value { margin-top: 8px; font-size: 13.5px; }
  .ms-box .ms-sub { color: var(--ink-soft); font-size: 12px; margin-top: 2px; }

  .date-info-table { width: 260px; margin-left: auto; border-collapse: collapse; }
  .date-info-table td { border: 1px solid #000; padding: 5px 8px; font-size: 12.5px; }
  .date-info-table td.label { font-weight: bold; width: 55%; }
  .date-info-table td.value { width: 45%; }

  .particulars-table { margin-top: 18px; border: 1px solid #000; }
  .particulars-table th, .particulars-table td { border: 1px solid #000; padding: 6px 8px; font-size: 13px; height: 26px; }
  .particulars-table th { font-size: 14px; text-align: center; padding: 8px; background: var(--brand-blue-tint); color: var(--brand-blue-dark); }
  .particulars-table td.qty, .particulars-table td.rate, .particulars-table td.amount,
  .particulars-table th.qty, .particulars-table th.rate, .particulars-table th.amount { text-align: center; font-family: 'JetBrains Mono', monospace; }
  .particulars-table .total-row td { font-weight: bold; text-align: center; font-family: 'JetBrains Mono', monospace; }
  .particulars-table .total-row td:first-child { text-align: left; font-family: Arial, sans-serif; }

  .footer-row { display: flex; justify-content: space-between; font-style: italic; font-size: 12px; margin-top: 8px; color: var(--ink-soft); }

  .amount-words { margin-top: 18px; }
  .amount-words .label { font-weight: bold; text-decoration: underline; font-size: 13px; }
  .amount-words .value { margin-top: 8px; font-size: 13.5px; border-bottom: 1px dotted #333; padding-bottom: 6px; }

  /* ---------- MOBILE: shrink the app chrome around the sheet ---------- */
  @media (max-width: 640px) {
    .content { padding: 1.1rem .9rem 2.2rem; }

    .greeting { font-size: 1.1rem; margin: 0 0 .15rem; }
    .subgreeting { font-size: .78rem; margin: 0 0 1rem; }

    .actions-bar { gap: .45rem; margin-bottom: 1rem; }
    .btn { padding: .45rem .7rem; font-size: .76rem; flex: 1 1 auto; justify-content: center; }
    .btn svg { width: 13px; height: 13px; }

    /* The sheet itself keeps its true design (fonts/box sizes) and is
       scaled down as a whole by fitSheet() below — see JS. No sheet-level
       font/box overrides here, since partial overrides would break the
       invoice's fixed-width table alignment. */
    .sheet-wrap { margin: 0 -.9rem; max-width: none; }
  }

  @media print {
    .sidebar, .topbar, .sidebar-overlay, .actions-bar { display: none !important; }
    body { background: #fff; }
    .content { padding: 0; max-width: none; }
    .sheet-wrap { max-width: none; overflow: visible; margin: 0; }
    .sheet { border: none; box-shadow: none; padding: 0; transform: none !important; }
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
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link active">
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
      <h1 class="greeting"><?= e($pageTitle) ?></h1>
      <p class="subgreeting"><?= e($company['name'] ?? '') ?> &middot; invoice preview</p>

      <div class="actions-bar">
        <a class="btn" href="<?= BASE_URL ?>documents/pdf_generator.php?type=invoice&id=<?= $id ?>">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          Download PDF
        </a>
        <a class="btn btn--ghost" href="<?= BASE_URL ?>documents/docx_export.php?type=invoice&id=<?= $id ?>">Download Word</a>
        <button class="btn btn--ghost" onclick="window.print()">Print</button>
        <a class="btn btn--ghost" href="form.php?id=<?= $id ?>">Edit</a>
      </div>

      <!-- The sheet keeps its fixed 850px print-faithful design; fitSheet()
           below scales it as one unit to fit narrower screens instead of
           reflowing/shrinking individual elements (which would break the
           invoice's exact table alignment). -->
      <div class="sheet-wrap" id="sheetWrap">
        <div class="sheet" id="printable">

          <!-- Header: logo + contact (fixed Code Catalyst Labs branding) -->
          <table class="header-table">
            <tr>
              <td style="width: 45%;">
                <div class="logo-block">
                  <img src="<?= BASE_URL ?>assets/images/logo.png" alt="Code Catalyst Labs logo">
                </div>
                <div class="tagline">BUILDING TOMOROW'S SOLUTIONS TODAY</div>
              </td>
              <td style="width: 22%;"></td>
              <td class="divider"><div class="vline"></div></td>
              <td style="width: 33%; padding-left: 14px;">
                <div class="contact-block">
                  <div class="row">
                    <span class="contact-icon"><svg viewBox="0 0 24 24"><path d="M4 3h4l2 5-2.5 1.5a11 11 0 0 0 5 5L14 12l5 2v4a2 2 0 0 1-2 2c-8 0-15-7-15-15a2 2 0 0 1 2-2z"/></svg></span>
                    +256 773 078860&nbsp;&nbsp;+256 783261162
                  </div>
                  <div class="row">
                    <span class="contact-icon"><svg viewBox="0 0 24 24"><path d="M12 21s7-6.5 7-12a7 7 0 0 0-14 0c0 5.5 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg></span>
                    Mug House One, Kanjokya Street,<br>&nbsp;&nbsp;&nbsp;&nbsp;Kamwokya, Kampala district
                  </div>
                  <div class="row">
                    <span class="contact-icon"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="1.5"/><path d="M3 6l9 7 9-7"/></svg></span>
                    codecatalystug@gmail.com<br>&nbsp;&nbsp;&nbsp;&nbsp;info@codecatalystug.com
                  </div>
                </div>
              </td>
            </tr>
          </table>

          <!-- No. and service description (fixed) -->
          <div class="doc-no-row">
          <div class="doc-no">No. <span><?= e(substr($invoice['number'], -4)) ?></span></div>
            <div class="doc-status-title">
              Computer Systems, Development, Managment, Maintenance<br>
              Administration And Conslutive Support
            </div>
          </div>

          <!-- Status tag -->
          <div class="status-wrap">
            <span class="status-tag status-tag--<?= e($invoice['status']) ?>"><?= e(ucfirst($invoice['status'])) ?></span>
          </div>

          <!-- M/S box and Date info -->
          <table class="ms-date-table">
            <tr>
              <td style="width: 60%; padding-right: 16px;">
                <div class="ms-box">
                  <div class="label">M/S:</div>
                  <div class="ms-value"><?= e($invoice['client_name']) ?></div>
                  <?php if (!empty($invoice['client_contact'])): ?>
                    <div class="ms-sub"><?= e($invoice['client_contact']) ?></div>
                  <?php endif; ?>
                </div>
              </td>
              <td style="width: 40%; vertical-align: bottom;">
                <table class="date-info-table">
                  <tr>
                    <td class="label">Date:</td>
                    <td class="value"><?= e(date('d M Y', strtotime($invoice['issued_date']))) ?></td>
                  </tr>
                  <tr>
                    <td class="label">Due date</td>
                    <td class="value"><?= $invoice['due_date'] ? e(date('d M Y', strtotime($invoice['due_date']))) : '—' ?></td>
                  </tr>
                  <tr>
                    <td class="label">Status</td>
                    <td class="value"><?= e(ucfirst($invoice['status'])) ?></td>
                  </tr>
                </table>
              </td>
            </tr>
          </table>

          <!-- Particulars table -->
          <table class="particulars-table">
            <thead>
              <tr>
                <th style="width: 52%; text-align:left; padding-left: 12px;">PARTICULARS</th>
                <th class="qty" style="width: 14%;">QTY</th>
                <th class="rate" style="width: 14%;">RATE</th>
                <th class="amount" style="width: 20%;">AMOUNT</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td><?= e($item['description']) ?></td>
                  <td class="qty"><?= rtrim(rtrim(number_format((float) $item['quantity'], 2), '0'), '.') ?></td>
                  <td class="rate"><?= money((float) $item['unit_price']) ?></td>
                  <td class="amount"><?= money((float) $item['line_total']) ?></td>
                </tr>
              <?php endforeach; ?>
              <tr class="total-row">
                <td>Subtotal</td>
                <td colspan="2">TOTAL &middot; <?= e($currencyLabel) ?></td>
                <td><?= money((float) $invoice['grand_total']) ?></td>
              </tr>
            </tbody>
          </table>

          <div class="footer-row">
            <span>E&amp; O.E</span>
            <span><?= $invoice['due_date'] ? 'Payment due ' . e(date('d M Y', strtotime($invoice['due_date']))) : 'Accounts are due on demand' ?></span>
            <span></span>
          </div>

          <div class="amount-words">
            <div class="label">AMOUNT IN WORDS</div>
            <div class="value"><?= e($amountInWords) ?></div>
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

  function openSidebar() { sidebar.classList.add('open'); overlay.classList.add('open'); }
  function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('open'); }
  menuToggle.addEventListener('click', function () {
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
  });
  overlay.addEventListener('click', closeSidebar);

  // Scale the fixed-width, print-faithful invoice sheet to fit the
  // available width as a single unit (transform: scale), rather than
  // trying to reflow its fixed-px boxes (date-info-table, doc-no,
  // status-tag, etc). This keeps the invoice looking identical to the
  // printed/PDF version at every screen size — it just shrinks
  // proportionally on narrow screens instead of overflowing or forcing
  // horizontal scroll. Same approach used on the receipt view.
  (function () {
    var wrap = document.getElementById('sheetWrap');
    var sheet = document.getElementById('printable');
    if (!wrap || !sheet) return;

    var naturalWidth = null;

    function measureNaturalWidth() {
      // Only needs measuring once — the sheet's authored width never changes.
      if (naturalWidth) return naturalWidth;
      var prevTransform = sheet.style.transform;
      sheet.style.transform = 'none';
      naturalWidth = sheet.offsetWidth;
      sheet.style.transform = prevTransform;
      return naturalWidth;
    }

    function fitSheet() {
      var w = measureNaturalWidth();
      if (!w) return;

      var available = wrap.clientWidth;
      var scale = Math.min(1, available / w);

      sheet.style.transform = 'scale(' + scale + ')';

      // Because a CSS transform doesn't affect layout flow, the wrapper
      // needs its height set explicitly to the *scaled* height, otherwise
      // it would keep the full unscaled height and leave a large gap
      // below the shrunk invoice.
      var naturalHeight = sheet.offsetHeight; // offsetHeight ignores the scale transform
      wrap.style.height = (naturalHeight * scale) + 'px';
    }

    window.addEventListener('resize', fitSheet);
    window.addEventListener('load', fitSheet);
    // Logo image loading can change offsetHeight after first paint.
    var logoImg = sheet.querySelector('.logo-block img');
    if (logoImg && !logoImg.complete) {
      logoImg.addEventListener('load', fitSheet);
    }

    // Print should always use the true, unscaled design.
    window.addEventListener('beforeprint', function () {
      sheet.style.transform = 'none';
      wrap.style.height = 'auto';
    });
    window.addEventListener('afterprint', fitSheet);

    fitSheet();
  })();
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());