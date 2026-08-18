<?php
require_once __DIR__ . '/../config/config.php';
require_login();
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;
use PhpOffice\PhpWord\Style\Language;

$user = current_user();
$companyId = $user['company_id'];
$type = $_GET['type'] ?? '';

$companyStmt = db()->prepare('SELECT * FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$company = $companyStmt->fetch();

$phpWord = new PhpWord();
$section = $phpWord->addSection();

$headerStyle = ['bold' => true, 'size' => 16];
$muted = ['color' => '6b7280', 'size' => 10];
$totalStyle = ['bold' => true, 'size' => 14, 'color' => '0b5c56'];

if ($type === 'receipt') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM receipts WHERE id = ? AND company_id = ?');
    $stmt->execute([$id, $companyId]);
    $r = $stmt->fetch();
    if (!$r) { die('Receipt not found.'); }

    // Resolve the logo to a local filesystem path — PhpWord needs a real
    // file on disk (or a reachable URL), not just BASE_URL used for HTML.
    $logoPath = null;
    if (!empty($company['logo_path'])) {
        $candidate = realpath(__DIR__ . '/../public/' . ltrim($company['logo_path'], '/'));
        if ($candidate && is_file($candidate)) {
            $logoPath = $candidate;
        }
    }
    if (!$logoPath) {
        $default = realpath(__DIR__ . '/../public/assets/images/logo.png');
        if ($default && is_file($default)) {
            $logoPath = $default;
        }
    }

    $phones = array_filter(array_map('trim', explode(',', $company['phone'] ?? '')));
    $phoneLine = $phones ? implode('   ', $phones) : '+256 773 078860   +256 783 261162';
    $tagline = $company['tagline'] ?? "BUILDING TOMORROW'S SOLUTIONS TODAY";
    $servicesLine = $company['services_line']
        ?? "Computer Systems, Development, Management, Maintenance\nAdministration And Consultive Support";
    $addressLine = $company['address'] ?? "Mug House One, Kanjokya Street,\nKamwokya, Kampala district";
    $emailLine = $company['email'] ?? "codecatalystug@gmail.com\ninfo@codecatalystug.com";
    $companyName = strtoupper($company['name'] ?? 'CODE CATALYST LABS');

    // --- Header: logo/tagline on the left, contact block on the right ---
    $headerTable = $section->addTable(['borderSize' => 0, 'cellMargin' => 0]);
    $headerTable->addRow();

    $logoCell = $headerTable->addCell(5500, ['valign' => 'top']);
    if ($logoPath) {
        $logoCell->addImage($logoPath, ['width' => 160, 'height' => 65]);
    } else {
        $logoCell->addText($companyName, $headerStyle);
    }
    $logoCell->addText(strtoupper($tagline), ['bold' => true, 'size' => 8, 'name' => 'Arial']);

    $contactCell = $headerTable->addCell(4000, [
        'valign' => 'top',
        'borderLeftSize' => 6, 'borderLeftColor' => '333333',
    ]);
    $contactStyle = ['size' => 8, 'name' => 'Arial'];
    $contactParaRight = ['alignment' => Jc::END];
    $contactCell->addText($phoneLine, $contactStyle, $contactParaRight);
    foreach (explode("\n", $addressLine) as $line) {
        $contactCell->addText($line, $contactStyle, $contactParaRight);
    }
    foreach (explode("\n", $emailLine) as $line) {
        $contactCell->addText($line, $contactStyle, $contactParaRight);
    }

    // --- Services line ---
    $servicesStyle = ['bold' => true, 'italic' => true, 'color' => '1f5fa8', 'size' => 10, 'name' => 'Arial'];
    foreach (explode("\n", $servicesLine) as $line) {
        $section->addText($line, $servicesStyle, ['alignment' => Jc::CENTER]);
    }

    // --- Thick divider bar ---
    $section->addText('', [], ['spaceAfter' => 40]);
    $barTable = $section->addTable(['borderSize' => 0, 'cellMargin' => 0]);
    $barTable->addRow(60);
    $barTable->addCell(9500, ['bgColor' => '111111']);
    $section->addTextBreak(1);

    // --- No. / RECEIPT / Date row ---
    $topRow = $section->addTable(['borderSize' => 0, 'cellMargin' => 60, 'alignment' => JcTable::CENTER]);
    $topRow->addRow();

    $noCell = $topRow->addCell(3000, ['borderSize' => 12, 'borderColor' => '111111', 'valign' => 'center']);
    $noCell->addText('No.   ' . $r['number'], ['bold' => true, 'color' => 'c0392b', 'italic' => true, 'size' => 13]);

    $pillCell = $topRow->addCell(3000, ['valign' => 'center']);
    $pillCell->addText('RECEIPT', ['bold' => true, 'color' => 'FFFFFF', 'size' => 13, 'name' => 'Arial'], [
        'alignment' => Jc::CENTER, 'shading' => ['fill' => '111111'],
    ]);

    $dateCell = $topRow->addCell(3000, ['borderSize' => 12, 'borderColor' => '111111', 'valign' => 'center']);
    $dateCell->addText('Date:  ' . date('d M Y', strtotime($r['issued_date'])), ['size' => 12]);

    $section->addTextBreak(1);

    // --- Body fields ---
    $fieldLabel = ['size' => 12];
    $fieldValue = ['size' => 12, 'underline' => 'single'];

    $section->addText('Received with thanks from:  ' . $r['client_name'], $fieldValue);
    $section->addTextBreak(1);
    $section->addText('Telephone:  ' . ($r['client_contact'] ?? ''), $fieldValue);
    $section->addTextBreak(1);
    $section->addText('The amount of Shillings Shs/USD:  ' . money((float) $r['amount']), $fieldValue);
    $section->addTextBreak(1);
    $section->addText('Being payment of:  ' . ($r['description'] ?? ''), $fieldValue);
    $section->addTextBreak(1);
    $section->addText('Cash/Cheque No.:  ' . ($r['reference_no'] ?? ''), $fieldValue);
    $section->addTextBreak(2);

    // --- Amount box, "With thanks", and blank signature line ---
    $bottomRow = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
    $bottomRow->addRow();

    $amountCell = $bottomRow->addCell(3200, ['borderSize' => 12, 'borderColor' => '111111', 'valign' => 'center']);
    $amountCell->addText(money((float) $r['amount']), ['bold' => true, 'color' => 'c0392b', 'size' => 13], ['alignment' => Jc::CENTER]);

    $spacerCell = $bottomRow->addCell(3200);
    $spacerCell->addText('');

    $sigCell = $bottomRow->addCell(3200, ['valign' => 'bottom']);
    $sigCell->addText('Signature: ____________________', ['size' => 11]);

    $section->addTextBreak(1);
    $section->addText('With thanks', ['italic' => true, 'size' => 12], ['alignment' => Jc::CENTER]);
    $section->addTextBreak(1);
    $section->addText('for; ' . $companyName, ['bold' => true, 'size' => 9, 'name' => 'Arial'], ['alignment' => Jc::END]);

    $filename = 'receipt-' . $r['number'] . '.docx';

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
    $section->addText($company['name'] ?? '', $headerStyle);
    $section->addText(($company['address'] ?? '') . '  ' . ($company['phone'] ?? ''), $muted);
    $section->addTextBreak(1);
    $section->addText($title . ' ' . $inv['number'], ['bold' => true, 'size' => 13]);
    $section->addText('Billed to: ' . $inv['client_name']);
    $section->addTextBreak(1);

    $table = $section->addTable(['borderSize' => 6, 'borderColor' => 'e5e7eb', 'cellMargin' => 80]);
    $table->addRow();
    foreach (['Description', 'Qty', 'Unit price', 'Total'] as $h) {
        $table->addCell(2500)->addText($h, ['bold' => true]);
    }
    foreach ($items as $item) {
        $table->addRow();
        $table->addCell(2500)->addText($item['description']);
        $table->addCell(2500)->addText(rtrim(rtrim(number_format((float) $item['quantity'], 2), '0'), '.'));
        $table->addCell(2500)->addText(money((float) $item['unit_price']));
        $table->addCell(2500)->addText(money((float) $item['line_total']));
    }

    $section->addTextBreak(1);
    $section->addText('Total: ' . money((float) $inv['grand_total']), $totalStyle);
    $filename = 'invoice-' . $inv['number'] . '.docx';

} else {
    die('Unknown document type.');
}

header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = IOFactory::createWriter($phpWord, 'Word2007');
$writer->save('php://output');
exit;