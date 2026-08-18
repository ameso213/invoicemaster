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

$companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$companyName = $companyStmt->fetch()['name'] ?? APP_NAME;

// Find the actual span of data for this company (earliest to latest
// activity across both receipts and invoices) instead of assuming any
// fixed lookback window.
$rangeStmt = db()->prepare("
    SELECT MIN(d) AS min_d, MAX(d) AS max_d FROM (
        SELECT issued_date AS d FROM receipts WHERE company_id = ?
        UNION ALL
        SELECT issued_date AS d FROM invoices WHERE company_id = ?
    ) t
");
$rangeStmt->execute([$companyId, $companyId]);
$range = $rangeStmt->fetch();

$hasAnyRecords = !empty($range['min_d']) && !empty($range['max_d']);

$months = [];
if ($hasAnyRecords) {
    $minYm = date('Y-m', strtotime($range['min_d']));
    $maxYm = date('Y-m', strtotime($range['max_d']));

    // Cap the window so a company with years of history doesn't render
    // an unreadably wide chart — show at most the most recent 24 months
    // of activity, but never manufacture months where none exist.
    $maxMonthsToShow = 24;
    $cursor = new DateTime($maxYm . '-01');
    $earliest = new DateTime($minYm . '-01');
    $monthsBack = ((int)$cursor->format('Y') - (int)$earliest->format('Y')) * 12
                + ((int)$cursor->format('n') - (int)$earliest->format('n'));
    if ($monthsBack >= $maxMonthsToShow) {
        $earliest = (clone $cursor)->modify('-' . ($maxMonthsToShow - 1) . ' months');
    }

    $walk = clone $earliest;
    while ($walk <= $cursor) {
        $months[] = $walk->format('Y-m');
        $walk->modify('+1 month');
    }
}

$stmt = db()->prepare("
    SELECT DATE_FORMAT(issued_date, '%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total
    FROM receipts WHERE company_id = ?
    GROUP BY ym ORDER BY ym ASC
");
$stmt->execute([$companyId]);
$receiptsByMonth = $stmt->fetchAll();

$stmt2 = db()->prepare("
    SELECT DATE_FORMAT(issued_date, '%Y-%m') AS ym, COALESCE(SUM(grand_total),0) AS total
    FROM invoices WHERE company_id = ?
    GROUP BY ym ORDER BY ym ASC
");
$stmt2->execute([$companyId]);
$invoicesByMonth = $stmt2->fetchAll();

$receiptMap = [];
foreach ($receiptsByMonth as $row) {
    $receiptMap[$row['ym']] = (float) $row['total'];
}
$invoiceMap = [];
foreach ($invoicesByMonth as $row) {
    $invoiceMap[$row['ym']] = (float) $row['total'];
}

$labels = [];
$receiptSeries = [];
$invoiceSeries = [];
foreach ($months as $ym) {
    $labels[] = date('M Y', strtotime($ym . '-01'));
    $receiptSeries[] = round($receiptMap[$ym] ?? 0, 2);
    $invoiceSeries[] = round($invoiceMap[$ym] ?? 0, 2);
}

$hasData = array_sum($receiptSeries) > 0 || array_sum($invoiceSeries) > 0;

$rangeLabel = $hasAnyRecords
    ? date('M Y', strtotime(reset($months) . '-01')) . ' – ' . date('M Y', strtotime(end($months) . '-01'))
    : 'no activity yet';

$pageTitle = 'Analytics';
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
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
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

  .card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.2rem 1.3rem;
  }

  .chart-card { margin-bottom: 1.25rem; }
  .chart-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .6rem;
    flex-wrap: wrap;
    margin-bottom: 1rem;
  }
  .chart-card__title {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1rem;
    margin: 0;
  }
  .chart-card__sub {
    font-size: .78rem;
    color: var(--ink-soft);
    margin: .15rem 0 0;
  }
  .chart-card__actions { display: flex; gap: .5rem; }
  .chart-wrap { position: relative; height: 280px; }
  .chart-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 280px;
    color: var(--ink-soft);
    font-size: .87rem;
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

  .summary-row {
    display: flex;
    gap: .8rem;
    flex-wrap: wrap;
    margin-bottom: 1.25rem;
  }
  .summary-card { flex: 1; min-width: 150px; }
  .summary-card__label {
    font-size: .74rem; text-transform: uppercase; letter-spacing: .06em;
    color: var(--ink-soft); font-weight: 600;
  }
  .summary-card__value {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 700; font-size: 1.25rem; margin-top: .4rem;
  }
  .summary-card__value.receipts { color: var(--success); }
  .summary-card__value.invoices { color: var(--brand-blue); }
  .summary-card__value.net { color: var(--ink); }

  /* ---------- MOBILE: shrink everything down a notch ---------- */
  @media (max-width: 640px) {
    .content { padding: 1.1rem .9rem 2.2rem; }

    .greeting { font-size: 1.15rem; margin: 0 0 .15rem; }
    .subgreeting { font-size: .78rem; margin: 0 0 1rem; }

    .card { padding: .9rem 1rem; }

    .summary-row { gap: .6rem; margin-bottom: .9rem; }
    .summary-card { min-width: 105px; }
    .summary-card__label { font-size: .64rem; }
    .summary-card__value { font-size: 1rem; margin-top: .3rem; }

    .chart-card { margin-bottom: .9rem; }
    .chart-card__head { margin-bottom: .75rem; gap: .5rem; }
    .chart-card__title { font-size: .9rem; }
    .chart-card__sub { font-size: .72rem; }
    .chart-card__actions { width: 100%; }
    .chart-card__actions .btn { flex: 1; justify-content: center; }

    .btn { padding: .45rem .7rem; font-size: .76rem; }
    .btn svg { width: 12px; height: 12px; }

    .chart-wrap { height: 220px; }
    .chart-empty { height: 220px; font-size: .8rem; }
  }

  @media (max-width: 420px) {
    .summary-row { flex-direction: column; }
    .summary-card { min-width: 0; }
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
    .btn, .sidebar { transition: none; }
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
      <a href="<?= BASE_URL ?>analytics/index.php" class="nav-link active">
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
      <h1 class="greeting">Analytics</h1>
      <p class="subgreeting"><?= e($companyName) ?> &middot; receipts and invoicing, <?= e($rangeLabel) ?></p>

      <div class="summary-row">
        <div class="card summary-card">
          <div class="summary-card__label">Total received</div>
          <div class="summary-card__value receipts"><?= money(array_sum($receiptSeries)) ?></div>
        </div>
        <div class="card summary-card">
          <div class="summary-card__label">Total invoiced</div>
          <div class="summary-card__value invoices"><?= money(array_sum($invoiceSeries)) ?></div>
        </div>
        <div class="card summary-card">
          <div class="summary-card__label">Net</div>
          <div class="summary-card__value net"><?= money(array_sum($receiptSeries) - array_sum($invoiceSeries)) ?></div>
        </div>
      </div>

      <div class="card chart-card">
        <div class="chart-card__head">
          <div>
            <h3 class="chart-card__title">Receipts vs Invoiced</h3>
            <p class="chart-card__sub">Monthly totals, side by side</p>
          </div>
          <div class="chart-card__actions">
            <button class="btn btn--ghost" onclick="downloadChartPng('barChart', 'receipts-vs-invoiced')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
              PNG
            </button>
          </div>
        </div>
        <?php if ($hasData): ?>
          <div class="chart-wrap"><canvas id="barChart"></canvas></div>
        <?php else: ?>
          <div class="chart-empty">No data yet.</div>
        <?php endif; ?>
      </div>

      <div class="card chart-card">
        <div class="chart-card__head">
          <div>
            <h3 class="chart-card__title">Cash trend</h3>
            <p class="chart-card__sub">Receipts vs invoiced over time</p>
          </div>
          <div class="chart-card__actions">
            <button class="btn btn--ghost" onclick="downloadChartPng('lineChart', 'cash-trend')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
              PNG
            </button>
          </div>
        </div>
        <?php if ($hasData): ?>
          <div class="chart-wrap"><canvas id="lineChart"></canvas></div>
        <?php else: ?>
          <div class="chart-empty">No data yet.</div>
        <?php endif; ?>
      </div>

      <div class="card chart-card" style="margin-bottom:0;">
        <div class="chart-card__head" style="margin-bottom:0;">
          <div>
            <h3 class="chart-card__title">Export data</h3>
            <p class="chart-card__sub">Download the underlying monthly totals</p>
          </div>
          <div class="chart-card__actions">
            <button class="btn" onclick="downloadCsv()">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
              Download CSV
            </button>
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

  var labels = <?= json_encode($labels) ?>;
  var receiptSeries = <?= json_encode($receiptSeries) ?>;
  var invoiceSeries = <?= json_encode($invoiceSeries) ?>;

  var css = getComputedStyle(document.documentElement);
  var colorSuccess = css.getPropertyValue('--success').trim();
  var colorBlue = css.getPropertyValue('--brand-blue').trim();
  var colorInk = css.getPropertyValue('--ink-soft').trim();
  var colorLine = css.getPropertyValue('--line').trim();

  Chart.defaults.font.family = "'Inter', sans-serif";
  Chart.defaults.color = colorInk;

  // Slightly smaller chart fonts/legend on narrow screens so labels don't
  // crowd the shrunken chart-wrap height set in the mobile media query.
  var isNarrow = window.matchMedia('(max-width: 640px)').matches;
  if (isNarrow) {
    Chart.defaults.font.size = 10;
  }

  var barCanvas = document.getElementById('barChart');
  if (barCanvas) {
    new Chart(barCanvas, {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [
          { label: 'Receipts', data: receiptSeries, backgroundColor: colorSuccess, borderRadius: 6, maxBarThickness: isNarrow ? 20 : 34 },
          { label: 'Invoiced', data: invoiceSeries, backgroundColor: colorBlue, borderRadius: 6, maxBarThickness: isNarrow ? 20 : 34 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom', labels: { boxWidth: isNarrow ? 8 : 10, boxHeight: isNarrow ? 8 : 10, usePointStyle: true, pointStyle: 'circle' } },
          tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + formatMoney(ctx.parsed.y) } }
        },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, grid: { color: colorLine }, ticks: { callback: (v) => formatMoney(v, true) } }
        }
      }
    });
  }

  var lineCanvas = document.getElementById('lineChart');
  if (lineCanvas) {
    new Chart(lineCanvas, {
      type: 'line',
      data: {
        labels: labels,
        datasets: [
          { label: 'Receipts', data: receiptSeries, borderColor: colorSuccess, backgroundColor: colorSuccess + '22', fill: true, tension: 0.35, pointRadius: isNarrow ? 2 : 3 },
          { label: 'Invoiced', data: invoiceSeries, borderColor: colorBlue, backgroundColor: colorBlue + '22', fill: true, tension: 0.35, pointRadius: isNarrow ? 2 : 3 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom', labels: { boxWidth: isNarrow ? 8 : 10, boxHeight: isNarrow ? 8 : 10, usePointStyle: true, pointStyle: 'circle' } },
          tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + formatMoney(ctx.parsed.y) } }
        },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, grid: { color: colorLine }, ticks: { callback: (v) => formatMoney(v, true) } }
        }
      }
    });
  }

  function formatMoney(v, compact) {
    if (compact && Math.abs(v) >= 1000) {
      return (v / 1000).toFixed(1).replace(/\.0$/, '') + 'k';
    }
    return Number(v).toLocaleString();
  }

  function downloadChartPng(canvasId, filename) {
    var canvas = document.getElementById(canvasId);
    if (!canvas) return;
    var link = document.createElement('a');
    link.href = canvas.toDataURL('image/png', 1.0);
    link.download = filename + '.png';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  }

  function downloadCsv() {
    var rows = [['Month', 'Receipts', 'Invoiced']];
    for (var i = 0; i < labels.length; i++) {
      rows.push([labels[i], receiptSeries[i], invoiceSeries[i]]);
    }
    var csv = rows.map(function (r) {
      return r.map(function (cell) {
        var s = String(cell);
        return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
      }).join(',');
    }).join('\n');

    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var url = URL.createObjectURL(blob);
    var link = document.createElement('a');
    link.href = url;
    link.download = 'analytics-full-history.csv';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  }
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());