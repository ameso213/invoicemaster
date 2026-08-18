<?php
require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$companyId = $user['company_id'];
$id = (int) ($_GET['id'] ?? 0);

// True when fetched to fill the View modal on receipts/index.php.
$isAjax = isset($_GET['ajax']) || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

$stmt = db()->prepare('SELECT * FROM receipts WHERE id = ? AND company_id = ?');
$stmt->execute([$id, $companyId]);
$receipt = $stmt->fetch();
if (!$receipt) {
    if ($isAjax) {
        http_response_code(404);
        header('Content-Type: text/plain');
        echo 'Receipt not found.';
        exit;
    }
    redirect('receipts/index.php');
}

$companyStmt = db()->prepare('SELECT * FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$company = $companyStmt->fetch();

$logoSrc = BASE_URL . 'assets/images/logo.png';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));
$pageTitle = 'Receipt ' . $receipt['number'];

// Fixed Code Catalyst Labs branding — matches the invoice template exactly.
$tagline = "BUILDING TOMOROW'S SOLUTIONS TODAY";
$servicesLine = "Computer Systems, Development, Managment, Maintenance\nAdministration And Conslutive Support";
$addressLine = "Mug House One, Kanjokya Street,\nKamwokya, Kampala district";
$emailLine = "codecatalystug@gmail.com\ninfo@codecatalystug.com";
$phoneLine = '+256 773 078860 &nbsp; +256 783261162';

/* -------------------------------------------------------------------
 * Shared fragment: the receipt sheet + its action bar. Rendered once,
 * reused for both the modal (ajax) and full-page views.
 * ------------------------------------------------------------------- */
ob_start();
?>
<style>
  .rcpt-preview, .rcpt-preview *, .rcpt-preview *::before, .rcpt-preview *::after { box-sizing: border-box; }

  .rcpt-preview {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --brand-blue-dark: #1558b0;
    --brand-orange: #ffa726;
    --line: #dde6f5;
    --radius: 12px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: var(--ink);
    background: var(--bg);
    padding: 1.5rem 1.25rem 1.75rem;
    border-radius: var(--radius);
  }
  .rcpt-preview a { color: inherit; text-decoration: none; }

  .rcpt-preview .greeting {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.3rem;
    margin: 0 0 .2rem;
    padding-right: 2.25rem; /* room for the modal's own close button */
  }
  .rcpt-preview .subgreeting { color: var(--ink-soft); font-size: .88rem; margin: 0 0 1.25rem; }

  .rcpt-preview .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .5rem .9rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .82rem;
    cursor: pointer; transition: background .15s ease; white-space: nowrap;
  }
  .rcpt-preview .btn:hover { background: var(--brand-blue-dark); color: #fff; }
  .rcpt-preview .btn--ghost { background: transparent; color: var(--brand-blue); border: 1px solid var(--line); }
  .rcpt-preview .btn--ghost:hover { background: #e8f0fe; }
  .rcpt-preview .btn svg { flex-shrink: 0; }

  .rcpt-preview .actions-bar {
    display: flex;
    gap: .6rem;
    flex-wrap: wrap;
    margin-bottom: 1.25rem;
  }

  /* ---------- RECEIPT SHEET (unchanged, original receipt design) ---------- */
  .rcpt-preview .sheet-wrap {
    max-width: 850px;
    margin: 0 auto;
    overflow: hidden;
  }
  .rcpt-preview .sheet {
    width: 850px;
    background: #ffffff;
    border: 1px solid var(--line);
    border-radius: var(--radius);
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
    padding: 30px 40px 40px;
    font-family: Georgia, 'Times New Roman', serif;
    color: #111;
    transform-origin: top left;
  }

  .rcpt-preview .header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 1px solid #000;
    padding-bottom: 8px;
  }

  .rcpt-preview .logo-block { display: flex; flex-direction: column; }
  .rcpt-preview .logo-img { max-width: 260px; max-height: 110px; object-fit: contain; display: block; }
  .rcpt-preview .tagline {
    font-family: Arial, Helvetica, sans-serif;
    font-weight: 700;
    font-size: 13px;
    letter-spacing: 1px;
    color: #1a1a1a;
    margin-top: 8px;
  }

  .rcpt-preview .contact-block {
    display: flex;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
    color: #111;
    border-left: 1px solid #333;
    padding-left: 24px;
    gap: 10px;
  }
  .rcpt-preview .contact-icons { display: flex; flex-direction: column; gap: 14px; align-items: center; padding-top: 2px; }
  .rcpt-preview .icon-circle {
    width: 26px; height: 26px; border-radius: 50%;
    border: 2px solid var(--brand-blue);
    display: flex; align-items: center; justify-content: center;
    color: var(--brand-blue); font-size: 13px;
  }
  .rcpt-preview .contact-lines { display: flex; flex-direction: column; gap: 10px; line-height: 1.3; }
  .rcpt-preview .contact-lines .line1 { padding-top: 3px; }

  .rcpt-preview .services {
    text-align: center;
    color: var(--brand-blue-dark);
    font-weight: bold;
    font-style: italic;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 16px;
    margin-top: 10px;
    line-height: 1.5;
  }

  .rcpt-preview .thickbar { height: 4px; background: #111; margin-top: 6px; margin-bottom: 18px; }

  .rcpt-preview .top-row {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 12px;
    margin-bottom: 26px;
  }
  .rcpt-preview .top-row .no-box { justify-self: start; }
  .rcpt-preview .top-row .receipt-pill-wrap { justify-self: center; }
  .rcpt-preview .top-row .date-box { justify-self: end; }

  .rcpt-preview .no-box { display: flex; align-items: stretch; border: 2px solid #111; width: 230px; height: 46px; }
  .rcpt-preview .no-label {
    background: #fff; font-family: Georgia, serif; font-size: 20px;
    padding: 0 14px; border-right: 2px solid #111; white-space: nowrap;
    display: flex; align-items: center;
  }
  .rcpt-preview .no-value {
    flex: 1; display: flex; align-items: center; justify-content: center;
    color: #d64545; font-family: Georgia, serif; font-size: 22px; font-style: italic;
  }

  .rcpt-preview .receipt-pill-wrap { border: 2px solid #111; border-radius: 10px; padding: 1px; display: inline-flex; }
  .rcpt-preview .receipt-pill {
    display: flex; align-items: center; justify-content: center; height: 46px;
    background: #111; color: #fff; font-family: Arial, Helvetica, sans-serif;
    font-weight: 800; font-size: 20px; letter-spacing: 2px; padding: 0 30px;
    border-radius: 6px; border: 2px solid #fff; box-sizing: border-box;
  }

  .rcpt-preview .date-box { display: flex; align-items: stretch; border: 2px solid #111; width: 230px; height: 46px; }
  .rcpt-preview .date-label {
    background: #111; color: #fff; font-family: Georgia, serif; font-size: 20px;
    padding: 0 20px; white-space: nowrap; display: flex; align-items: center;
  }
  .rcpt-preview .date-value { flex: 1; display: flex; align-items: center; padding: 0 10px; font-size: 18px; }

  .rcpt-preview .field-line {
    display: flex; align-items: baseline; font-size: 19px; color: #111;
    margin-bottom: 28px; gap: 8px;
  }
  .rcpt-preview .field-label { white-space: nowrap; }
  .rcpt-preview .field-fill { flex: 1; border-bottom: 1.5px solid #111; padding-bottom: 2px; align-self: end; }
  .rcpt-preview .field-fill.short { flex: 0 0 55%; }
  .rcpt-preview .field-fill .value { display: inline-block; padding: 0 4px; }

  .rcpt-preview .telephone-row .field-line { width: 45%; }

  .rcpt-preview .shs-usd-row { display: flex; align-items: flex-end; gap: 12px; margin-top: 18px; }
  .rcpt-preview .shs-usd-label { font-size: 20px; align-self: center; transform: translateY(-70%); }
  .rcpt-preview .shs-usd-box {
    border: 2px solid #111; width: 300px; height: 55px;
    display: flex; align-items: center; justify-content: center;
    font-size: 22px; font-weight: 700; color: #d64545;
  }
  .rcpt-preview .shs-usd-col { display: flex; flex-direction: column; align-items: center; width: 300px; }

  .rcpt-preview .for-line {
    text-align: right; font-family: Arial, Helvetica, sans-serif;
    font-weight: 700; font-size: 13px; margin-top: 18px;
  }
  .rcpt-preview .for-line .company { font-weight: 900; }

  .rcpt-preview .with-thanks { font-style: italic; font-size: 20px; margin-top: 10px; text-align: center; }

  .rcpt-preview .signature-fill {
    flex: 0 0 30%; border-bottom: 1.5px solid #111; height: 1px;
    align-self: end; margin-bottom: 4px;
  }

  @media (max-width: 640px) {
    .rcpt-preview { padding: 1.1rem .9rem 1.25rem; }
    .rcpt-preview .greeting { font-size: 1.05rem; margin: 0 0 .15rem; }
    .rcpt-preview .subgreeting { font-size: .78rem; margin: 0 0 1rem; }
    .rcpt-preview .actions-bar { gap: .45rem; margin-bottom: 1rem; }
    .rcpt-preview .btn { padding: .45rem .7rem; font-size: .76rem; flex: 1 1 auto; justify-content: center; }
    .rcpt-preview .btn svg { width: 13px; height: 13px; }
    .rcpt-preview .sheet-wrap { margin: 0 -.9rem; max-width: none; }
  }

  @media print {
    .rcpt-preview .actions-bar { display: none !important; }
    .rcpt-preview { background: #fff; padding: 0; }
    .rcpt-preview .sheet-wrap { max-width: none; overflow: visible; margin: 0; }
    .rcpt-preview .sheet { border: none; box-shadow: none; padding: 0; transform: none !important; }
  }
</style>

<div class="rcpt-preview">
  <h1 class="greeting"><?= e($pageTitle) ?></h1>
  <p class="subgreeting"><?= e($company['name'] ?? '') ?> &middot; receipt preview</p>

  <div class="actions-bar">
    <a class="btn" href="<?= BASE_URL ?>documents/pdf_generator.php?type=receipt&id=<?= $id ?>" download>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      Download PDF
    </a>
    <a class="btn btn--ghost" href="<?= BASE_URL ?>documents/docx_export.php?type=receipt&id=<?= $id ?>" download>Download Word</a>
    <button class="btn btn--ghost" type="button" onclick="window.print()">Print</button>
    <?php if ($isAjax): ?>
      <a class="btn btn--ghost" href="form.php?id=<?= $id ?>" data-modal-url="form.php?id=<?= $id ?>&ajax=1">Edit</a>
      <button type="button" class="btn btn--ghost" data-modal-close>Close</button>
    <?php else: ?>
      <a class="btn btn--ghost" href="form.php?id=<?= $id ?>">Edit</a>
      <a class="btn btn--ghost" href="index.php">Back</a>
    <?php endif; ?>
  </div>

  <!-- The sheet keeps its fixed 850px print-faithful design; fitSheet()
       below scales it as one unit to fit narrower screens instead of
       reflowing/shrinking individual elements (which would break the
       receipt's exact box alignment). -->
  <div class="sheet-wrap" id="sheetWrap-<?= $id ?>">
    <div class="sheet" id="printable-<?= $id ?>">

      <!-- Header (unchanged receipt design, fixed Code Catalyst Labs branding) -->
      <div class="header">
        <div class="logo-block">
          <img class="logo-img" src="<?= e($logoSrc) ?>" alt="Code Catalyst Labs logo">
          <div class="tagline"><?= e($tagline) ?></div>
        </div>

        <div class="contact-block">
          <div class="contact-icons">
            <div class="icon-circle">&#9742;</div>
            <div class="icon-circle">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="#1a73e8">
                <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/>
              </svg>
            </div>
            <div class="icon-circle">&#9993;</div>
          </div>
          <div class="contact-lines">
            <div class="line1"><?= $phoneLine ?></div>
            <div><?= nl2br(e($addressLine)) ?></div>
            <div><?= nl2br(e($emailLine)) ?></div>
          </div>
        </div>
      </div>

      <div class="services"><?= nl2br(e($servicesLine)) ?></div>

      <div class="thickbar"></div>

      <!-- No / Receipt / Date -->
      <div class="top-row">
        <div class="no-box">
          <div class="no-label">No.</div>
          <div class="no-value"><?= e(substr($receipt['number'], -4)) ?></div>
        </div>

        <div class="receipt-pill-wrap">
          <div class="receipt-pill">RECEIPT</div>
        </div>

        <div class="date-box">
          <div class="date-label">Date</div>
          <div class="date-value"><?= e(date('d M Y', strtotime($receipt['issued_date']))) ?></div>
        </div>
      </div>

      <!-- Fields -->
      <div class="field-line">
        <span class="field-label">Received with thanks from</span>
        <span class="field-fill"><span class="value"><?= e($receipt['client_name']) ?></span></span>
      </div>

      <div class="field-line telephone-row">
        <span class="field-fill short"></span>
        <span class="field-label">Telephone</span>
        <span class="field-fill"><span class="value"><?= e($receipt['client_contact'] ?? '') ?></span></span>
      </div>

      <div class="field-line">
        <span class="field-label">The amount of &nbsp;Shillings Shs/USD</span>
        <span class="field-fill"><span class="value"><?= e(money((float) $receipt['amount'])) ?></span></span>
      </div>

      <div class="field-line">
        <span class="field-label">Being payment of</span>
        <span class="field-fill"><span class="value"><?= e($receipt['description'] ?? '') ?></span></span>
      </div>

      <!-- Bottom section -->
      <div class="field-line">
        <span class="field-label">Cash/Cheque No.</span>
        <span class="field-fill short"><span class="value"><?= e($receipt['reference_no'] ?? '') ?></span></span>
        <span class="field-label" style="margin-left:40px;">Balance:</span>
        <span class="field-fill"><span class="value"><?= e($receipt['balance'] ?? '') ?></span></span>
      </div>

      <div class="shs-usd-row">
        <span class="shs-usd-label">SHS/USD</span>
        <div class="shs-usd-col">
          <div class="shs-usd-box"><?= e(money((float) $receipt['amount'])) ?></div>
          <div class="with-thanks">With thanks</div>
        </div>
        <div style="flex:1;"></div>
        <span class="field-label" style="margin-right:8px;">Signature:</span>
        <span class="signature-fill"></span>
      </div>

      <div class="for-line">for; <span class="company">CODE CATALYST LABS</span></div>

    </div>
  </div>
</div>

<script>
  // Scale the fixed-width, print-faithful receipt sheet to fit the
  // available width as a single unit (transform: scale), rather than
  // trying to reflow its fixed-px boxes. IDs are suffixed with the
  // receipt id so this still works if a preview is ever shown more than
  // once in the same DOM.
  (function () {
    var wrap = document.getElementById('sheetWrap-<?= $id ?>');
    var sheet = document.getElementById('printable-<?= $id ?>');
    if (!wrap || !sheet) return;

    var naturalWidth = null;

    function measureNaturalWidth() {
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

      var naturalHeight = sheet.offsetHeight; // ignores the scale transform
      wrap.style.height = (naturalHeight * scale) + 'px';
    }

    window.addEventListener('resize', fitSheet);
    var logoImg = sheet.querySelector('.logo-img');
    if (logoImg && !logoImg.complete) {
      logoImg.addEventListener('load', fitSheet);
    }

    window.addEventListener('beforeprint', function () {
      sheet.style.transform = 'none';
      wrap.style.height = 'auto';
    });
    window.addEventListener('afterprint', fitSheet);

    fitSheet();
  })();
</script>
<?php
$fragment = ob_get_clean();

if ($isAjax) {
    echo $fragment;
    exit;
}

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=JetBrains+Mono:wght@400;500;700&family=Inter:wght@400;500;600&family=Georgia&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }

  :root {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --line: #dde6f5;
    --sidebar-w: 240px;
  }
  body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; background: var(--bg); color: var(--ink); }
  a { color: inherit; text-decoration: none; }

  .app-shell {
    display: flex; align-items: stretch; position: fixed; inset: 0;
    background: var(--bg); overflow-y: auto; margin: 0 !important; padding: 0 !important;
    scrollbar-width: none; -ms-overflow-style: none;
  }
  .app-shell::-webkit-scrollbar { display: none; }

  .sidebar {
    width: var(--sidebar-w); background: var(--surface); border-right: 1px solid var(--line);
    display: flex; flex-direction: column; position: fixed; top: 0 !important; left: 0 !important; bottom: 0;
    transform: translateX(-100%); transition: transform .2s ease; z-index: 40;
    overflow-y: auto; scrollbar-width: none; -ms-overflow-style: none;
  }
  .sidebar::-webkit-scrollbar { display: none; }
  .sidebar.open { transform: translateX(0); }
  .sidebar__brand { display: flex; align-items: center; padding: 1.15rem 1.2rem; border-bottom: 1px solid var(--line); }
  .brand-logo { max-height: 34px; max-width: 100%; object-fit: contain; display: block; }
  .sidebar__nav { padding: .75rem; display: flex; flex-direction: column; gap: .15rem; flex: 1; }
  .nav-link { display: flex; align-items: center; gap: .65rem; padding: .6rem .75rem; border-radius: 8px; color: var(--ink-soft); font-size: .89rem; font-weight: 500; }
  .nav-link:hover { background: var(--bg); color: var(--ink); }
  .nav-link.active { background: #e8f0fe; color: var(--brand-blue); }
  .sidebar__profile { display: flex; align-items: center; gap: .65rem; padding: 1rem 1.2rem; border-top: 1px solid var(--line); }
  .profile-avatar { width: 34px; height: 34px; border-radius: 50%; background: var(--brand-blue); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .82rem; flex-shrink: 0; }
  .profile-meta { min-width: 0; }
  .profile-name { font-size: .85rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .profile-sub { font-size: .74rem; color: var(--ink-soft); }

  .topbar { display: flex; align-items: center; gap: .75rem; padding: .85rem 1.1rem; background: var(--surface); border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 20; }
  .topbar__brand .brand-logo { max-height: 28px; }
  .topbar__right { margin-left: auto; display: flex; align-items: center; gap: .6rem; }
  .topbar__avatar { width: 32px; height: 32px; border-radius: 50%; background: var(--brand-blue); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .8rem; flex-shrink: 0; }
  .topbar__menu { background: none; border: none; cursor: pointer; padding: .3rem; display: inline-flex; color: var(--ink); }
  .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(30,35,40,.35); z-index: 30; }
  .sidebar-overlay.open { display: block; }

  .main { flex: 1; width: 100%; min-width: 0; }
  .content { max-width: 1000px; margin: 0 auto; padding: 1.5rem 1.25rem 3rem; }
  .content .rcpt-preview { background: none; padding: 0; }

  @media (min-width: 860px) {
    .sidebar { transform: translateX(0); position: sticky; top: 0 !important; height: 100vh; }
    .topbar { display: none; }
    .sidebar-overlay { display: none !important; }
  }
  @media print {
    .sidebar, .topbar, .sidebar-overlay { display: none !important; }
    body { background: #fff; }
    .content { padding: 0; max-width: none; }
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
      <a href="<?= BASE_URL ?>dashboard/index.php" class="nav-link">Dashboard</a>
      <a href="<?= BASE_URL ?>receipts/index.php" class="nav-link active">Receipts</a>
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link">Invoices</a>
      <a href="<?= BASE_URL ?>cashbooks/index.php" class="nav-link">Cash Books</a>
      <a href="<?= BASE_URL ?>analytics/index.php" class="nav-link">Analytics</a>
      <a href="<?= BASE_URL ?>settings/company-profile.php" class="nav-link">Settings</a>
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
      <?= $fragment ?>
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
echo ltrim(ob_get_clean());