<?php
require_once __DIR__ . '/../config/config.php';
require_login();
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$user = current_user();
$companyId = $user['company_id'];

$type = $_GET['type'] ?? '';
$companyStmt = db()->prepare('SELECT * FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$company = $companyStmt->fetch();

$html = '<style>
  body { font-family: sans-serif; font-size: 13px; color: #111827; }
  h2 { margin: 0; }
  .muted { color: #6b7280; font-size: 12px; }
  table { width: 100%; border-collapse: collapse; margin-top: 12px; }
  th, td { text-align: left; padding: 6px 4px; border-bottom: 1px solid #e5e7eb; }
  .right { text-align: right; }
  .total { font-size: 18px; font-weight: bold; color: #0b5c56; }
  .header { display: flex; justify-content: space-between; }
</style>';

if ($type === 'receipt') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM receipts WHERE id = ? AND company_id = ?');
    $stmt->execute([$id, $companyId]);
    $r = $stmt->fetch();
    if (!$r) { die('Receipt not found.'); }

    $logoSrc = !empty($company['logo_path']) ? BASE_URL . $company['logo_path'] : BASE_URL . 'assets/images/logo.png';
    $phones = array_filter(array_map('trim', explode(',', $company['phone'] ?? '')));
    $phoneLine = implode(' &nbsp; ', array_map('htmlspecialchars', $phones));
    $phoneLine = $phoneLine ?: '+256 773 078860 &nbsp; +256 783 261162';
    $tagline = $company['tagline'] ?? "BUILDING TOMORROW'S SOLUTIONS TODAY";
    $servicesLine = $company['services_line']
        ?? "Computer Systems, Development, Management, Maintenance<br>Administration And Consultive Support";
    $addressLine = nl2br(htmlspecialchars($company['address'] ?? "Mug House One, Kanjokya Street,\nKamwokya, Kampala district"));
    $emailLine = nl2br(htmlspecialchars($company['email'] ?? "codecatalystug@gmail.com\ninfo@codecatalystug.com"));
    $companyName = htmlspecialchars(strtoupper($company['name'] ?? 'CODE CATALYST LABS'));

    $html = '<style>
      @page { margin: 24px 34px; }
      body { font-family: Georgia, "Times New Roman", serif; font-size: 13px; color: #111; margin: 0; }
      table { border-collapse: collapse; width: 100%; }
      .header-table td { vertical-align: top; }
      .logo-img { max-width: 220px; max-height: 90px; }
      .tagline { font-family: Arial, sans-serif; font-weight: bold; font-size: 10px; letter-spacing: 1px; margin-top: 6px; }
      .contact { font-family: Arial, sans-serif; font-size: 10px; text-align: right; line-height: 1.5; border-left: 1px solid #333; padding-left: 14px; }
      .services { text-align: center; color: #1f5fa8; font-weight: bold; font-style: italic; font-family: Arial, sans-serif; font-size: 12px; margin-top: 8px; line-height: 1.4; }
      .thickbar { height: 3px; background: #111; margin: 6px 0 14px 0; }
      .top-row td { vertical-align: middle; padding: 4px 0; }
      .no-box, .date-box { border: 2px solid #111; }
      .no-box td, .date-box td { padding: 6px 10px; font-size: 15px; }
      .no-label, .date-label { background: #111; color: #fff; font-size: 15px; white-space: nowrap; }
      .no-box .no-label { background: #fff; color: #111; border-right: 2px solid #111; }
      .no-value { color: #c0392b; font-style: italic; font-size: 16px; text-align: center; }
      .receipt-pill { background: #111; color: #fff; font-family: Arial, sans-serif; font-weight: bold; font-size: 15px; letter-spacing: 2px; text-align: center; padding: 10px 22px; border: 2px solid #111; border-radius: 6px; }
      .field-line { font-size: 14px; margin-bottom: 18px; }
      .field-label { white-space: nowrap; padding-right: 6px; }
      .field-fill { border-bottom: 1.3px solid #111; padding-bottom: 2px; }
      .shs-box { border: 2px solid #111; width: 220px; height: 40px; text-align: center; vertical-align: middle; font-size: 16px; font-weight: bold; color: #c0392b; }
      .with-thanks { font-style: italic; font-size: 14px; text-align: center; padding-top: 4px; }
      .signature-fill { border-bottom: 1.3px solid #111; width: 180px; }
      .for-line { text-align: right; font-family: Arial, sans-serif; font-weight: bold; font-size: 10px; margin-top: 14px; }
    </style>';

    $html .= '<table class="header-table"><tr>
        <td style="width:55%;">
          <img class="logo-img" src="' . htmlspecialchars($logoSrc) . '"><br>
          <div class="tagline">' . htmlspecialchars($tagline) . '</div>
        </td>
        <td class="contact" style="width:45%;">
          ' . $phoneLine . '<br>
          ' . $addressLine . '<br>
          ' . $emailLine . '
        </td>
      </tr></table>';

    $html .= '<div class="services">' . $servicesLine . '</div>';
    $html .= '<div class="thickbar"></div>';

    $html .= '<table class="top-row"><tr>
        <td style="width:33%;">
          <table class="no-box"><tr>
            <td class="no-label">No.</td>
            <td class="no-value">' . htmlspecialchars($r['number']) . '</td>
          </tr></table>
        </td>
        <td style="width:34%; text-align:center;">
          <span class="receipt-pill">RECEIPT</span>
        </td>
        <td style="width:33%;">
          <table class="date-box"><tr>
            <td class="date-label">Date</td>
            <td>' . date('d M Y', strtotime($r['issued_date'])) . '</td>
          </tr></table>
        </td>
      </tr></table>';

    $html .= '<table style="margin-top:22px;">
        <tr class="field-line"><td class="field-label">Received with thanks from</td><td class="field-fill">' . htmlspecialchars($r['client_name']) . '</td></tr>
        <tr class="field-line"><td class="field-label">Telephone</td><td class="field-fill">' . htmlspecialchars($r['client_contact'] ?? '') . '</td></tr>
        <tr class="field-line"><td class="field-label" style="width:230px;">The amount of&nbsp;Shillings Shs/USD</td><td class="field-fill">' . htmlspecialchars(money((float) $r['amount'])) . '</td></tr>
        <tr class="field-line"><td class="field-label">Being payment of</td><td class="field-fill">' . htmlspecialchars($r['description'] ?? '') . '</td></tr>
        <tr class="field-line"><td class="field-label">Cash/Cheque No.</td><td class="field-fill">' . htmlspecialchars($r['reference_no'] ?? '') . '</td></tr>
      </table>';

    $html .= '<table style="margin-top:16px;"><tr>
        <td style="width:40%; text-align:center;">
          <table style="margin:0 auto;"><tr><td class="shs-box">' . htmlspecialchars(money((float) $r['amount'])) . '</td></tr></table>
          <div class="with-thanks">With thanks</div>
        </td>
        <td style="width:30%;"></td>
        <td style="width:30%; vertical-align:bottom;">
          Signature: <span class="signature-fill">&nbsp;</span>
        </td>
      </tr></table>';

    $html .= '<div class="for-line">for; ' . $companyName . '</div>';

    $filename = 'receipt-' . $r['number'] . '.pdf';

} elseif ($type === 'invoice') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM invoices WHERE id = ? AND company_id = ?');
    $stmt->execute([$id, $companyId]);
    $inv = $stmt->fetch();
    if (!$inv) { die('Invoice not found.'); }

    $itemStmt = db()->prepare('SELECT * FROM invoice_items WHERE invoice_id = ?');
    $itemStmt->execute([$id]);
    $items = $itemStmt->fetchAll();

    $title = $inv['status'] === 'proforma' ? 'PROFORMA INVOICE' : 'INVOICE';
    $html .= '<h2>' . htmlspecialchars($company['name'] ?? '') . '</h2>';
    $html .= '<p class="muted">' . htmlspecialchars($company['address'] ?? '') . '<br>' . htmlspecialchars($company['phone'] ?? '') . '</p>';
    $html .= '<h3>' . $title . ' ' . htmlspecialchars($inv['number']) . '</h3>';
    $html .= '<p class="muted">Issued: ' . date('d M Y', strtotime($inv['issued_date']));
    if ($inv['due_date']) $html .= ' &nbsp;&middot;&nbsp; Due: ' . date('d M Y', strtotime($inv['due_date']));
    $html .= '</p>';
    $html .= '<p><strong>Billed to:</strong> ' . htmlspecialchars($inv['client_name']) . '</p>';
    $html .= '<table><tr><th>Description</th><th>Qty</th><th class="right">Unit price</th><th class="right">Total</th></tr>';
    foreach ($items as $item) {
        $html .= '<tr><td>' . htmlspecialchars($item['description']) . '</td><td>' . rtrim(rtrim(number_format((float) $item['quantity'], 2), '0'), '.') . '</td>'
               . '<td class="right">' . money((float) $item['unit_price']) . '</td><td class="right">' . money((float) $item['line_total']) . '</td></tr>';
    }
    $html .= '</table>';
    $html .= '<p class="right total">Total: ' . money((float) $inv['grand_total']) . '</p>';
    $filename = 'invoice-' . $inv['number'] . '.pdf';

} elseif ($type === 'cashbook') {
    // A single ledger entry, downloaded on its own — not the whole cash book.
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM cashbooks WHERE id = ? AND company_id = ?');
    $stmt->execute([$id, $companyId]);
    $en = $stmt->fetch();
    if (!$en) { die('Cash book entry not found.'); }

    $logoSrc = !empty($company['logo_path']) ? BASE_URL . $company['logo_path'] : BASE_URL . 'assets/images/logo.png';
    $phones = array_filter(array_map('trim', explode(',', $company['phone'] ?? '')));
    $phoneLine = implode('  ', array_map('htmlspecialchars', $phones));
    $phoneLine = $phoneLine ?: '+256 773 078860  +256 783261162';
    $tagline = $company['tagline'] ?? "Building Tomorrow's Solutions Today";
    $servicesLine = $company['services_line']
        ?? "Computer Systems, Development , Managment, Maintenance<br>Administration And Conslutive Support";
    $addressLine = htmlspecialchars($company['address'] ?? 'Mug House One, Kanjokya Street, Kamwokya, Kampala district');
    $emailLines = htmlspecialchars($company['email'] ?? "codecatalystug@gmail.com\ninfo@codecatalystug.com");
    $emailLines = nl2br($emailLines);

    // Page/folio number shown beside DEBIT. Uses the entry's folio if set,
    // otherwise falls back to the last 3 digits of the entry number
    // (e.g. CB-2026-0002 -> 002), matching the app's existing numbering pattern.
    $pageNo = trim((string) ($en['folio'] ?? ''));
    if ($pageNo === '') {
        $digits = preg_replace('/\D/', '', $en['number'] ?? '');
        $pageNo = $digits !== '' ? str_pad(substr($digits, -3), 3, '0', STR_PAD_LEFT) : '';
    }

    // In this schema: 'debit' = cash in (left/DEBIT side), 'credit' = cash out (right/CREDIT side).
    $isDebit = $en['type'] === 'debit';
    $entryDate = date('d/m/y', strtotime($en['entry_date']));
    $particulars = htmlspecialchars($en['description']);
    $folioCell = htmlspecialchars($en['folio'] ?? '');
    $discount = isset($en['discount_allowed']) && (float) $en['discount_allowed'] > 0
        ? number_format((float) $en['discount_allowed']) : '';
    $cashAmount = 'UGX ' . money((float) $en['amount']);

    $filledCells = '<td>' . $entryDate . '</td><td style="text-align:left;">' . $particulars . '</td><td>' . $folioCell . '</td><td>' . $discount . '</td><td>' . $cashAmount . '</td>';
    $emptyCells = '<td></td><td></td><td></td><td></td><td></td>';

    $debitCells = $isDebit ? $filledCells : $emptyCells;
    $creditCells = !$isDebit ? $filledCells : $emptyCells;

    // First row carries the entry (whichever side it belongs to); 17 more
    // blank rows follow to mirror the original 18-row ruled page.
    $rowsHtml = '<tr><td class="divider"></td></tr>'; // placeholder replaced below
    $rowsHtml = '';
    $rowsHtml .= '<tr>' . $debitCells . '<td class="divider"></td>' . $creditCells . '</tr>';
    for ($i = 0; $i < 17; $i++) {
        $rowsHtml .= '<tr><td></td><td></td><td></td><td></td><td></td><td class="divider"></td><td></td><td></td><td></td><td></td><td></td></tr>';
    }

    $html = '<style>
      @page { margin: 20px 24px; }
      body { font-family: "Times New Roman", Times, serif; font-size: 12px; color: #111; margin: 0; }
      table { border-collapse: collapse; width: 100%; }

      .header-table td { vertical-align: top; padding: 0; }
      .logo-img { max-width: 220px; max-height: 90px; object-fit: contain; }
      .logo-tagline { font-size: 11px; font-weight: bold; margin-top: 4px; font-family: Arial, sans-serif; }

      .title-block { text-align: center; padding-top: 5px; }
      .cashbook-badge { display: inline-block; background: #111; color: #fff; padding: 7px 26px; font-size: 24px; font-weight: bold; letter-spacing: 2px; font-family: Georgia, serif; margin-bottom: 6px; }
      .title-tagline { font-style: italic; font-weight: bold; font-size: 12px; margin-top: 3px; line-height: 1.3; color: #1f5fa8; }

      .contact-block { font-size: 11px; border-left: 1px solid #333; padding-left: 12px; }
      .contact-block .crow { padding-bottom: 5px; }
      .contact-block .icon { display: inline-block; width: 18px; height: 18px; border-radius: 50%; border: 1.3px solid #1a5bb8; text-align: center; line-height: 15px; color: #1a5bb8; font-size: 10px; font-family: Arial, sans-serif; margin-right: 5px; }

      .header-rule { border-bottom: 2px dashed #999; padding-bottom: 8px; margin-bottom: 6px; }

      .subheader-table td { vertical-align: middle; padding: 3px 0; }
      .debit-label { font-size: 19px; font-weight: bold; letter-spacing: 1px; font-family: Georgia, serif; }
      .page-no { color: #b23b1f; font-size: 17px; font-weight: bold; padding-left: 26px; font-family: Georgia, serif; }
      .credit-label { font-size: 19px; font-weight: bold; letter-spacing: 2px; text-align: right; font-family: Georgia, serif; }

      .ledger th, .ledger td { border: 1px solid #333; font-size: 11px; text-align: center; padding: 4px 3px; }
      .ledger th { font-family: Georgia, serif; font-weight: bold; font-size: 11px; padding: 5px 3px; }
      .ledger td { height: 22px; }
      .ledger td.divider, .ledger th.divider { background: #222; border: none; padding: 0; width: 5px; }
    </style>';

    $html .= '<table class="header-table header-rule"><tr>
        <td style="width:26%;">
          <img class="logo-img" src="' . htmlspecialchars($logoSrc) . '"><br>
          <div class="logo-tagline">' . htmlspecialchars($tagline) . '</div>
        </td>
        <td style="width:42%;" class="title-block">
          <div class="cashbook-badge">CASH BOOK</div>
          <div class="title-tagline">' . $servicesLine . '</div>
        </td>
        <td style="width:32%;" class="contact-block">
          <div class="crow"><span class="icon">&#9742;</span>' . $phoneLine . '</div>
          <div class="crow"><span class="icon">&#9679;</span>' . $addressLine . '</div>
          <div class="crow"><span class="icon">&#9993;</span>' . $emailLines . '</div>
        </td>
      </tr></table>';

    $html .= '<table class="subheader-table"><tr>
        <td style="width:50%;"><span class="debit-label">DEBIT</span><span class="page-no">' . htmlspecialchars($pageNo) . '</span></td>
        <td style="width:50%;" class="credit-label">CREDIT</td>
      </tr></table>';

    $html .= '<table class="ledger">
        <colgroup>
          <col style="width:6%;"><col style="width:27%;"><col style="width:6%;"><col style="width:8%;"><col style="width:8%;">
          <col style="width:0.5%;">
          <col style="width:6%;"><col style="width:27%;"><col style="width:6%;"><col style="width:8%;"><col style="width:8%;">
        </colgroup>
        <thead><tr>
          <th>DATE</th><th>PARTICULARS</th><th>FOLIO</th><th>DISCOUNT<br>ALLOWED</th><th>CASH</th>
          <th class="divider"></th>
          <th>DATE</th><th>PARTICULARS</th><th>FOLIO</th><th>DISCOUNT<br>RECEIVED</th><th>CASH</th>
        </tr></thead>
        <tbody>' . $rowsHtml . '</tbody>
      </table>';

    $filename = 'cashbook-' . $en['number'] . '.pdf';

} else {
    die('Unknown document type.');
}

$options = new Options();
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();
$dompdf->stream($filename, ['Attachment' => true]);