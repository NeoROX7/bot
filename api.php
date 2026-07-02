<?php
if (!file_exists(__DIR__ . '/install.lock')) {
    http_response_code(503);
    die(json_encode(['error' => 'Not installed']));
}
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');

$headers = getallheaders();
$api_key = $headers['X-API-Key'] ?? ($_GET['api_key'] ?? '');
$cfg = cfg();
$valid_key = md5($cfg['token'] . $cfg['admin_id']);

if ($api_key !== $valid_key) {
    http_response_code(401);
    die(json_encode(['error' => 'Unauthorized']));
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input'), true) ?: [];

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

switch ($action) {
    case 'stats':
        respond(getStats());
    case 'users':
        respond(['users' => users(), 'count' => count(users())]);
    case 'user':
        $id = $_GET['id'] ?? '';
        $u = getUser($id);
        if (!$u) respond(['error' => 'Not found'], 404);
        respond($u);
    case 'ban_user':
        $id = $body['user_id'] ?? '';
        $u = getUser($id);
        if (!$u) respond(['error' => 'Not found'], 404);
        $u['status'] = 'banned';
        saveUser($id, $u);
        respond(['success' => true]);
    case 'unban_user':
        $id = $body['user_id'] ?? '';
        $u = getUser($id);
        if (!$u) respond(['error' => 'Not found'], 404);
        $u['status'] = 'active';
        saveUser($id, $u);
        respond(['success' => true]);
    case 'add_balance':
        $id = $body['user_id'] ?? '';
        $amount = (int)($body['amount'] ?? 0);
        $u = getUser($id);
        if (!$u) respond(['error' => 'Not found'], 404);
        $u['balance'] = ($u['balance'] ?? 0) + $amount;
        saveUser($id, $u);
        sendMessage($id, "💰 مبلغ " . formatBalance($amount) . " به کیف پول شما اضافه شد.");
        respond(['success' => true, 'new_balance' => $u['balance']]);
    case 'products':
        respond(['products' => products()]);
    case 'add_product':
        $prods = products();
        $pid = 'PROD-' . strtoupper(substr(md5(uniqid()), 0, 6));
        $body['id'] = $pid;
        $body['created_at'] = date('Y-m-d H:i:s');
        $prods[$pid] = $body;
        saveProducts($prods);
        respond(['success' => true, 'product_id' => $pid]);
    case 'delete_product':
        $pid = $body['product_id'] ?? '';
        $prods = products();
        if (!isset($prods[$pid])) respond(['error' => 'Not found'], 404);
        unset($prods[$pid]);
        saveProducts($prods);
        respond(['success' => true]);
    case 'orders':
        respond(['orders' => orders(), 'count' => count(orders())]);
    case 'approve_order':
        $oid = $body['order_id'] ?? '';
        $ords = orders();
        if (!isset($ords[$oid])) respond(['error' => 'Not found'], 404);
        $ords[$oid]['status'] = 'paid';
        $ords[$oid]['approved_at'] = date('Y-m-d H:i:s');
        $u_id = $ords[$oid]['user_id'];
        $amount = $ords[$oid]['amount'] ?? 0;
        saveOrders($ords);
        $u = getUser($u_id);
        if ($u) {
            $u['balance'] = ($u['balance'] ?? 0) + $amount;
            saveUser($u_id, $u);
            sendMessage($u_id, "✅ پرداخت شما تأیید شد! " . formatBalance($amount) . " به کیف پول افزوده شد.");
        }
        respond(['success' => true]);
    case 'settings':
        respond(settings());
    case 'update_settings':
        $s = settings();
        foreach ($body as $k => $v) $s[$k] = $v;
        saveSettings($s);
        respond(['success' => true]);
    case 'send_message':
        $to = $body['user_id'] ?? '';
        $msg = $body['message'] ?? '';
        if (!$to || !$msg) respond(['error' => 'Missing fields'], 400);
        $r = sendMessage($to, $msg);
        respond(['success' => true, 'result' => $r]);
    case 'broadcast':
        $msg = $body['message'] ?? '';
        if (!$msg) respond(['error' => 'Missing message'], 400);
        $all = users();
        $sent = 0;
        $failed = 0;
        foreach ($all as $uid => $u) {
            if (($u['status'] ?? '') === 'banned') continue;
            $r = sendMessage($uid, $msg);
            if ($r['ok'] ?? false) $sent++; else $failed++;
            usleep(50000);
        }
        respond(['success' => true, 'sent' => $sent, 'failed' => $failed]);
    case 'discounts':
        respond(['discounts' => discounts()]);
    case 'admins':
        respond(['owner' => $cfg['admin_id'], 'admin_ids' => settings('admin_ids') ?? []]);
    case 'add_admin':
        $id = (int)($body['user_id'] ?? 0);
        respond(['success' => addAdmin($id)]);
    case 'remove_admin':
        $id = (int)($body['user_id'] ?? 0);
        respond(['success' => removeAdmin($id)]);
    default:
        respond([
            'api' => 'SasanianEmpire Bot API',
            'version' => '1.0',
            'actions' => ['stats','users','user','ban_user','unban_user','add_balance','products','add_product','delete_product','orders','approve_order','settings','update_settings','send_message','broadcast'],
            'auth' => 'X-API-Key header or ?api_key= param (md5(token+admin_id))',
        ]);
}
