<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);
invex_load_fpdf();

date_default_timezone_set('Asia/Kuala_Lumpur');

function fetchReportData($con) {
    $sql = "SELECT product.*, COALESCE(supplier.supplier_name, product.supplier_name, 'General Supplier') AS supplier_name
            FROM product
            LEFT JOIN supplier ON product.supplier_id = supplier.supplier_id
            ORDER BY product.product_id ASC";
    $result = invex_query($con, $sql);

    $data = [];
    if ($result) {
        while ($row = invex_fetch_assoc($result)) {
            $data[] = $row;
        }
    }
    return $data;
}

$reportData = fetchReportData($con);

$pdf = new FPDF();
$pdf->AddPage();

$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'Invex Product Inventory Report', 0, 1, 'C');
$pdf->Ln(4);

$currentDateTime = date("Y-m-d H:i:s");
$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 8, 'Generated on: ' . $currentDateTime, 0, 1, 'C');
$pdf->Ln(6);

$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(22, 9, 'Product ID', 1, 0, 'C');
$pdf->Cell(68, 9, 'Product Name', 1, 0, 'C');
$pdf->Cell(25, 9, 'Quantity', 1, 0, 'C');
$pdf->Cell(30, 9, 'Price (RM)', 1, 0, 'C');
$pdf->Cell(45, 9, 'Last Restocked', 1, 1, 'C');

$pdf->SetFont('Arial', '', 10);
foreach ($reportData as $row) {
    $pdf->Cell(22, 9, '#' . (int)$row['product_id'], 1, 0, 'C');
    $pdf->Cell(68, 9, substr((string)($row['product_name'] ?? ''), 0, 32), 1, 0, 'L');
    $pdf->Cell(25, 9, (string)((int)($row['quantity_in_stock'] ?? 0)), 1, 0, 'C');
    $pdf->Cell(30, 9, number_format((float)($row['price_per_unit'] ?? 0), 2), 1, 0, 'R');
    $pdf->Cell(45, 9, substr((string)($row['last_restocked_date'] ?? date('Y-m-d')), 0, 16), 1, 1, 'C');
}

$isDownload = (isset($_GET['download']) && $_GET['download'] === 'pdf');
invex_stream_pdf($pdf, 'product_inventory_report.pdf', !$isDownload);
?>
