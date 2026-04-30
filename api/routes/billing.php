<?php
// routes/billing.php — Billing settings CRUD + PDF generation
$u = auth_user();
$pdo = db();

// Ensure table exists
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS billing_settings (
        id INT PRIMARY KEY DEFAULT 1,
        company_name VARCHAR(255),
        company_logo TEXT,
        company_address TEXT,
        company_gst VARCHAR(50),
        company_email VARCHAR(255),
        company_website VARCHAR(255),
        company_phone VARCHAR(50),
        invoice_prefix VARCHAR(20) DEFAULT 'INV',
        invoice_footer TEXT,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("INSERT IGNORE INTO billing_settings (id) VALUES (1)");
} catch(Exception $e) {}

if ($method === 'GET') {
    $action = $_GET['action'] ?? '';

    // Generate PDF invoice
    if ($action === 'pdf') {
        $orderId   = $_GET['order_id'] ?? null;
        $customerId = $_GET['customer_id'] ?? null;
        $billing = $pdo->query('SELECT * FROM billing_settings WHERE id=1')->fetch() ?: [];

        // Build line items from request or order
        $items = [];
        if ($orderId) {
            try {
                $stmt = $pdo->prepare('SELECT * FROM orders WHERE id=?');
                $stmt->execute([$orderId]);
                $order = $stmt->fetch();
                if ($order) {
                    $items[] = [
                        'name'  => $order['product_name'] ?? 'Product',
                        'qty'   => $order['qty'] ?? 1,
                        'price' => $order['price'] ?? 0,
                    ];
                }
            } catch(Exception $e) {}
        }

        // Customer info
        $customer = [];
        if ($customerId) {
            try {
                $stmt = $pdo->prepare('SELECT * FROM customers WHERE wa_user_id=?');
                $stmt->execute([$customerId]);
                $customer = $stmt->fetch() ?: [];
            } catch(Exception $e) {}
        }

        // Get GST rate
        try {
            $gst = $pdo->query('SELECT gst_rate FROM gst_settings WHERE id=1')->fetch();
            $gstRate = (float)($gst['gst_rate'] ?? 5);
        } catch(Exception $e) {
            $gstRate = 5;
        }

        $invoiceNo = ($billing['invoice_prefix'] ?? 'INV') . '-' . date('Ymd') . '-' . rand(1000, 9999);
        $date = date('d M Y');

        // Calculate totals
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += ($item['qty'] * $item['price']);
        }
        $gstAmt = round($subtotal * $gstRate / 100);
        $total  = $subtotal + $gstAmt;
        $formattedSubtotal = number_format($subtotal, 2);
        $formattedGst      = number_format($gstAmt, 2);
        $formattedTotal    = number_format($total, 2);

        // Output HTML (printable as PDF)
        header('Content-Type: text/html; charset=utf-8');
        echo generateInvoiceHTML($billing, $customer, $items, $invoiceNo, $date, $subtotal, $gstAmt, $gstRate, $total, $formattedSubtotal, $formattedGst, $formattedTotal);
        exit;
    }

    // Return settings
    $s = $pdo->query('SELECT * FROM billing_settings WHERE id=1')->fetch() ?: [];
    json_ok($s);
}

if ($method === 'POST') {
    $b = body();
    $allowed = ['company_name','company_logo','company_address','company_gst','company_email','company_website','company_phone','invoice_prefix','invoice_footer'];
    $fields = []; $vals = [];
    foreach ($allowed as $col) {
        if (array_key_exists($col, $b)) {
            $fields[] = "$col=?";
            $vals[] = $b[$col];
        }
    }
    if ($fields) {
        $vals[] = 1;
        $pdo->prepare('UPDATE billing_settings SET ' . implode(',', $fields) . ' WHERE id=?')->execute($vals);
    }
    json_ok($pdo->query('SELECT * FROM billing_settings WHERE id=1')->fetch());
}

function generateInvoiceHTML($billing, $customer, $items, $invoiceNo, $date, $subtotal, $gstAmt, $gstRate, $total, $formattedSubtotal = null, $formattedGst = null, $formattedTotal = null) {
    $formattedSubtotal = $formattedSubtotal ?? number_format($subtotal, 2);
    $formattedGst      = $formattedGst      ?? number_format($gstAmt, 2);
    $formattedTotal    = $formattedTotal    ?? number_format($total, 2);
    $logo = !empty($billing['company_logo']) ? '<img src="' . htmlspecialchars($billing['company_logo']) . '" style="height:70px;object-fit:contain;">' : '';
    $companyName = htmlspecialchars($billing['company_name'] ?? 'Your Company');
    $address     = nl2br(htmlspecialchars($billing['company_address'] ?? ''));
    $gstNo       = htmlspecialchars($billing['company_gst'] ?? '');
    $email       = htmlspecialchars($billing['company_email'] ?? '');
    $website     = htmlspecialchars($billing['company_website'] ?? '');
    $phone       = htmlspecialchars($billing['company_phone'] ?? '');
    $footer      = htmlspecialchars($billing['invoice_footer'] ?? 'Thank you for your business!');

    $custName  = htmlspecialchars($customer['name'] ?? 'Customer');
    $custPhone = htmlspecialchars($customer['phone'] ?? $customer['wa_user_id'] ?? '');
    $custCity  = htmlspecialchars(($customer['city'] ?? '') . (isset($customer['state']) ? ', ' . $customer['state'] : ''));

    $itemsHtml = '';
    $i = 1;
    foreach ($items as $item) {
        $lineTotal = $item['qty'] * $item['price'];
        $itemsHtml .= "<tr>
            <td style='padding:10px;border-bottom:1px solid #f0f0f0;'>{$i}</td>
            <td style='padding:10px;border-bottom:1px solid #f0f0f0;'>" . htmlspecialchars($item['name']) . "</td>
            <td style='padding:10px;border-bottom:1px solid #f0f0f0;text-align:center;'>" . intval($item['qty']) . "</td>
            <td style='padding:10px;border-bottom:1px solid #f0f0f0;text-align:right;'>₹" . number_format($item['price'], 2) . "</td>
            <td style='padding:10px;border-bottom:1px solid #f0f0f0;text-align:right;'>₹" . number_format($lineTotal, 2) . "</td>
        </tr>";
        $i++;
    }
    if (empty($items)) {
        $itemsHtml = "<tr><td colspan='5' style='padding:20px;text-align:center;color:#999;'>No items</td></tr>";
    }

    $gstHtml     = $gstNo ? 'GST: '.$gstNo.'<br>' : '';

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Invoice {$invoiceNo}</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'Segoe UI',Arial,sans-serif; background:#f5f5f5; color:#333; }
  .page { max-width:800px; margin:0 auto; background:#fff; min-height:100vh; }
  .header { background:linear-gradient(135deg,#1a1a2e 0%,#16213e 50%,#0f3460 100%); color:#fff; padding:40px; display:flex; justify-content:space-between; align-items:center; }
  .company-info h1 { font-size:24px; font-weight:700; margin-bottom:4px; }
  .company-info p { font-size:12px; opacity:0.8; line-height:1.6; }
  .invoice-badge { text-align:right; }
  .invoice-badge .label { font-size:11px; opacity:0.7; text-transform:uppercase; letter-spacing:1px; }
  .invoice-badge .number { font-size:20px; font-weight:700; color:#e94560; }
  .invoice-badge .date { font-size:12px; opacity:0.8; margin-top:4px; }
  .body { padding:40px; }
  .bill-to-section { display:flex; justify-content:space-between; margin-bottom:36px; }
  .bill-to h3 { font-size:11px; text-transform:uppercase; letter-spacing:1px; color:#e94560; margin-bottom:8px; font-weight:700; }
  .bill-to p { font-size:13px; color:#555; line-height:1.7; }
  .bill-to strong { color:#1a1a2e; }
  table { width:100%; border-collapse:collapse; margin-bottom:24px; }
  thead th { background:#1a1a2e; color:#fff; padding:12px 10px; font-size:12px; text-align:left; text-transform:uppercase; letter-spacing:0.5px; }
  thead th:nth-child(3), thead th:nth-child(4), thead th:nth-child(5) { text-align:right; }
  thead th:nth-child(3) { text-align:center; }
  tbody tr:nth-child(even) { background:#f9f9f9; }
  .totals { margin-left:auto; width:280px; }
  .totals-row { display:flex; justify-content:space-between; padding:8px 0; font-size:13px; border-bottom:1px solid #f0f0f0; }
  .totals-row.total { font-size:16px; font-weight:700; color:#1a1a2e; border-top:2px solid #1a1a2e; border-bottom:none; padding-top:12px; }
  .totals-row span:last-child { font-weight:600; }
  .gst-badge { display:inline-block; background:#e94560; color:#fff; font-size:10px; padding:2px 6px; border-radius:4px; margin-left:6px; }
  .footer { background:#f9f9f9; border-top:2px solid #f0f0f0; padding:24px 40px; text-align:center; font-size:12px; color:#888; }
  .footer strong { color:#1a1a2e; }
  .print-btn { position:fixed; bottom:24px; right:24px; background:#e94560; color:#fff; border:none; padding:14px 28px; border-radius:50px; font-size:14px; font-weight:600; cursor:pointer; box-shadow:0 4px 20px rgba(233,69,96,0.4); }
  @media print { .print-btn { display:none; } body { background:#fff; } .page { max-width:100%; } }
</style>
</head>
<body>
<div class="page">
  <div class="header">
    <div class="company-info">
      {$logo}
      <h1 style="margin-top:8px;">{$companyName}</h1>
      <p>{$address}<br>
      {$gstHtml}{$phone} {$email} {$website}</p>
    </div>
    <div class="invoice-badge">
      <div class="label">Tax Invoice</div>
      <div class="number">{$invoiceNo}</div>
      <div class="date">Date: {$date}</div>
    </div>
  </div>

  <div class="body">
    <div class="bill-to-section">
      <div class="bill-to">
        <h3>Bill To</h3>
        <p><strong>{$custName}</strong><br>{$custPhone}<br>{$custCity}</p>
      </div>
      <div class="bill-to" style="text-align:right;">
        <h3>Payment Status</h3>
        <p><strong style="color:#f59e0b;">⏳ Pending</strong><br>
        <span style="font-size:12px;">Please pay within 7 days</span></p>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th style="width:40px;">#</th>
          <th>Product / Description</th>
          <th style="width:60px;text-align:center;">Qty</th>
          <th style="width:100px;text-align:right;">Rate</th>
          <th style="width:100px;text-align:right;">Amount</th>
        </tr>
      </thead>
      <tbody>{$itemsHtml}</tbody>
    </table>

    <div class="totals">
      <div class="totals-row">
        <span>Subtotal</span>
        <span>₹{$formattedSubtotal}</span>
      </div>
      <div class="totals-row">
        <span>GST ({$gstRate}%) <span class="gst-badge">CGST+SGST</span></span>
        <span>₹{$formattedGst}</span>
      </div>
      <div class="totals-row total">
        <span>Total</span>
        <span>₹{$formattedTotal}</span>
      </div>
    </div>
  </div>

  <div class="footer">
    <strong>{$footer}</strong><br>
    {$website} | {$email} | {$phone}
  </div>
</div>
<button class="print-btn" onclick="window.print()">🖨️ Print / Save PDF</button>
</body>
</html>
HTML;
}

json_err('Not found', 404);
