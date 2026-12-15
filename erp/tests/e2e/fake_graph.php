<?php
// Tiny stand-in for graph.facebook.com used by saas_flow.sh (php -S host:port fake_graph.php).
header('Content-Type: application/json');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = preg_replace('~^/v\d+\.\d+~', '', $path);
$m    = $_SERVER['REQUEST_METHOD'];
$q    = $_GET + $_POST;
if ($m === 'DELETE') {
    parse_str(file_get_contents('php://input'), $body);
    $q += $body;
}
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$json = json_decode((string) file_get_contents('php://input'), true) ?: [];
$out = match (true) {
    // WhatsApp Cloud API
    $path === '/777001' && str_contains((string) ($q['fields'] ?? ''), 'display_phone_number') => str_contains($auth, 'SYSTOKEN') ? ['display_phone_number' => '+91 90000 77700', 'verified_name' => 'Sun A Solar', 'id' => '777001'] : ['error' => ['message' => 'Invalid OAuth access token']],
    $path === '/777100/subscribed_apps' => ['success' => true],
    $path === '/777001/messages' => ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.OUT' . substr(md5(json_encode($json) . microtime()), 0, 10)]]],
    $path === '/888001' => ['url' => 'http://' . $_SERVER['HTTP_HOST'] . '/media/888001', 'mime_type' => 'image/jpeg'],
    $path === '/media/888001' => null,

    $path === '/oauth/access_token' && ($q['code'] ?? '') === 'bad' => ['error' => ['message' => 'Invalid verification code']],
    $path === '/oauth/access_token' => ['access_token' => isset($q['fb_exchange_token']) ? 'LONGUSER' : 'SHORTUSER'],
    $path === '/me/accounts' && ($q['access_token'] ?? '') === 'LONGUSER' => ['data' => [['id' => '555001', 'name' => 'Sun A Solar Page', 'access_token' => 'PAGETOKEN555']]],
    $path === '/me/businesses' => ['data' => [['id' => '900']]],
    $path === '/900/owned_pages' => ['data' => [['id' => '555002', 'name' => 'Sun A Business Page', 'access_token' => 'PAGETOKEN556']]],
    $path === '/900/client_pages' => ['data' => []],
    // owner's own Page: fetch missed leads
    $path === '/me' && ($q['access_token'] ?? '') === 'OWNERPAGE' => ['id' => '100684679463366', 'name' => 'Dailikart'],
    $path === '/100684679463366/subscribed_apps' => ['success' => ($q['access_token'] ?? '') === 'OWNERPAGE'],
    $path === '/100684679463366/leadgen_forms' => ['data' => [['id' => '6601', 'name' => 'Solar enquiry']]],
    $path === '/6601/leads' => ['data' => [
        ['id' => '424200222', 'created_time' => date('c'), 'field_data' => [['name' => 'full_name', 'values' => ['Already Here']], ['name' => 'phone_number', 'values' => ['+91 98400 22222']]]],
        ['id' => '424200333', 'created_time' => date('c', strtotime('-3 days 10:15')), 'campaign_name' => 'Dec campaign', 'field_data' => [['name' => 'full_name', 'values' => ['Missed Lead Kumar']], ['name' => 'phone_number', 'values' => ['+91 98400 33333']], ['name' => 'city', 'values' => ['Erode']]]],
    ]],
    // Messenger / Instagram
    preg_match('~^/55500\d$~', $path) === 1 && str_contains((string) ($q['fields'] ?? ''), 'instagram_business_account') => $path === '/555001' ? ['id' => '555001', 'instagram_business_account' => ['id' => '17841400001', 'username' => 'sunasolar']] : ['id' => substr($path, 1)],
    $path === '/9001001' => ['first_name' => 'Kavin', 'last_name' => 'R', 'id' => '9001001'],
    $path === '/7001001' => ['name' => 'Insta Priya', 'username' => 'priya.ig', 'id' => '7001001'],
    preg_match('~^/55500\d/messages$~', $path) === 1 => str_starts_with((string) ($q['access_token'] ?? ''), 'PAGETOKEN') ? ['recipient_id' => json_decode((string) ($q['recipient'] ?? '{}'), true)['id'] ?? '', 'message_id' => 'm_OUT' . substr(md5(json_encode($q) . microtime()), 0, 10)] : ['error' => ['message' => 'bad token']],
    preg_match('~^/55500\d/subscribed_apps$~', $path) === 1 => ['success' => str_starts_with((string) ($q['access_token'] ?? ''), 'PAGETOKEN')],
    preg_match('~^/(\d+)$~', $path, $mm) === 1 && ($q['access_token'] ?? '') === 'PAGETOKEN555' => ['id' => $mm[1], 'created_time' => date('c'), 'ad_name' => 'Rooftop ad', 'campaign_name' => 'Dec campaign', 'platform' => 'fb',
        'field_data' => [['name' => 'full_name', 'values' => ['Meta Customer ' . $mm[1]]], ['name' => 'phone_number', 'values' => ['+91 98400 ' . substr($mm[1], -5)]], ['name' => 'city', 'values' => ['Erode']], ['name' => 'monthly_bill', 'values' => ['3000']]]],
    default => ['error' => ['message' => 'fake graph: unknown ' . $m . ' ' . $path]],
};
if ($out === null) {
    header('Content-Type: image/jpeg');
    echo "\xFF\xD8\xFF\xE0fake-jpeg-bill";
    exit;
}
echo json_encode($out);
