<?php
session_start();
require_once 'connect.php';
invex_require_auth(['admin']);

$channels = [
    'cafe'     => ['label' => 'Cafe Bot',     'env' => 'INVEX_TG_CAFE_TOKEN',     'chat_env' => 'INVEX_TG_CAFE_CHAT_ID'],
    'supplier' => ['label' => 'Supplier Bot', 'env' => 'INVEX_TG_SUPPLIER_TOKEN', 'chat_env' => 'INVEX_TG_SUPPLIER_CHAT_ID'],
    'order'    => ['label' => 'Order Bot',    'env' => 'INVEX_TG_ORDER_TOKEN',    'chat_env' => 'INVEX_TG_ORDER_CHAT_ID'],
];

$defaultChat = invex_config('INVEX_TG_CHAT_ID', '');
$testResults = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_test'])) {
    foreach ($channels as $chKey => $meta) {
        $token = invex_config($meta['env'], '');
        $chatId = invex_config($meta['chat_env'], $defaultChat);
        if ($token === '' || $chatId === '') {
            $testResults[$chKey] = ['ok' => false, 'detail' => 'Missing token or chat_id in Render Environment Variables'];
            continue;
        }
        $safeToken = preg_replace('/[^A-Za-z0-9:_-]/', '', trim($token));
        $endpoint = "https://api.telegram.org/bot{$safeToken}/sendMessage";
        $payload = [
            'chat_id' => trim($chatId),
            'text'    => "[Render Live Test] {$meta['label']} is working from Render!",
        ];

        $detail = '';
        $ok = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            if (defined('CURL_HTTP_VERSION_1_1')) {
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
            }
            if (defined('CURL_IPRESOLVE_V4')) {
                curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            }
            $res = curl_exec($ch);
            $err = curl_error($ch);
            $ch = null;
            if ($res !== false) {
                $decoded = json_decode($res, true);
                if ($decoded['ok'] ?? false) {
                    $ok = true;
                    $detail = 'Delivered via cURL (OK)';
                } else {
                    $detail = 'Telegram API error: ' . ($decoded['description'] ?? $res);
                }
            } else {
                $detail = 'cURL error: ' . $err;
            }
        }
        if (!$ok && strpos($detail, 'Telegram API error:') !== 0) {
            $url = $endpoint . '?' . http_build_query($payload);
            $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
            $res = @file_get_contents($url, false, $ctx);
            if ($res !== false) {
                $decoded = json_decode($res, true);
                if ($decoded['ok'] ?? false) {
                    $ok = true;
                    $detail = 'Delivered via HTTP stream (OK)';
                } else {
                    $detail = 'Telegram API error: ' . ($decoded['description'] ?? $res);
                }
            } else {
                $detail .= ' | Stream fallback also failed';
            }
        }
        $testResults[$chKey] = ['ok' => $ok, 'detail' => $detail];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telegram Diagnostics - Invex</title>
    <link rel="stylesheet" href="invex.css?v=8">
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="container">
    <div class="invex-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; flex-wrap:wrap; gap:10px;">
            <h1 style="margin:0; font-size:1.5rem;">Telegram Bot Diagnostics</h1>
            <a href="/admin" class="btn btn-secondary">Back to Admin Dashboard</a>
        </div>

        <p style="color:#475569;">Default Chat ID (<code>INVEX_TG_CHAT_ID</code>): <strong><?php echo $defaultChat !== '' ? htmlspecialchars($defaultChat) : '<span style="color:#dc2626;">NOT SET</span>'; ?></strong></p>

        <table>
            <thead>
                <tr>
                    <th>Bot</th>
                    <th>Env Variable</th>
                    <th>Token Status</th>
                    <th>Effective Chat ID</th>
                    <th>Live Test Result</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($channels as $chKey => $meta):
                $tok = invex_config($meta['env'], '');
                $cid = invex_config($meta['chat_env'], $defaultChat);
                $res = $testResults[$chKey] ?? null;
            ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($meta['label']); ?></strong></td>
                    <td><code><?php echo htmlspecialchars($meta['env']); ?></code></td>
                    <td>
                        <?php if ($tok !== ''): ?>
                            <span style="color:#047857; font-weight:700;">SET (<?php echo strlen($tok); ?> chars)</span>
                        <?php else: ?>
                            <span style="color:#dc2626; font-weight:700;">NOT SET</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $cid !== '' ? htmlspecialchars($cid) : '<span style="color:#dc2626;">NOT SET</span>'; ?></td>
                    <td>
                        <?php if ($res): ?>
                            <span style="color:<?php echo $res['ok'] ? '#047857' : '#dc2626'; ?>; font-weight:700;">
                                <?php echo htmlspecialchars($res['detail']); ?>
                            </span>
                        <?php else: ?>
                            <span style="color:#64748b;">Click button below to test</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <form method="POST" action="/telegram_status" style="margin-top:18px; max-width:100%; padding:0; border:none; box-shadow:none; background:transparent;">
            <button type="submit" name="run_test" value="1" class="btn btn-primary">Send Test Message from Render (All 3 Bots)</button>
        </form>
    </div>
</div>
</body>
</html>
