<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'connect.php';
invex_require_auth(['admin', 'employee']);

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

while (ob_get_level() > 0) {
    @ob_end_clean();
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="inventory_report.csv"');
header('Cache-Control: max-age=0');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['ID', 'Item Name', 'Category', 'Supplier', 'Quantity In Stock', 'Price Per Unit (RM)', 'Last Restocked Date']);
foreach ($reportData as $data) {
    fputcsv($out, [
        '#' . (int)$data['product_id'],
        (string)($data['product_name'] ?? ''),
        (string)($data['category'] ?? 'General'),
        (string)($data['supplier_name'] ?? 'General Supplier'),
        (int)($data['quantity_in_stock'] ?? 0),
        number_format((float)($data['price_per_unit'] ?? 0), 2, '.', ''),
        (string)($data['last_restocked_date'] ?? ''),
    ]);
}
fclose($out);
exit();
?>
