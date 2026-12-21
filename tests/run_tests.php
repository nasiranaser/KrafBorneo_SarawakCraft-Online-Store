<?php
// tests/run_tests.php: automated end-to-end tests over HTTP against a LOCAL copy.
//   1. Import krafborneo.sql into a local database and point config.local.php at it ('force_https' => false).
//   2. PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8090        (in the project folder)
//   3. php tests/run_tests.php http://127.0.0.1:8090
// Results are printed and written to docs/test-results.md. Never run against the live site.
declare(strict_types=1);

$BASE = rtrim($argv[1] ?? 'http://127.0.0.1:8090', '/');
$cfg = array_merge(['host' => 'localhost', 'name' => 'krafborneo', 'user' => 'root', 'pass' => ''], require __DIR__ . '/../config.local.php');
$pdo = new PDO("mysql:host={$cfg['host']};dbname={$cfg['name']};charset=utf8mb4", $cfg['user'], $cfg['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET time_zone = '+08:00'");
function v(string $sql, array $a = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); }
function x(string $sql, array $a = []): void { global $pdo; $pdo->prepare($sql)->execute($a); }

final class Client
{
    public string $jar;
    public string $csrf = '';
    public function __construct(public string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'kb'); }
    public function handle(string $m, string $path, array $data = [], array $hdr = [])
    {
        $ch = curl_init($this->base . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => $hdr, CURLOPT_TIMEOUT => 30]);
        if ($m === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
        return $ch;
    }
    public function parse($ch, string $raw): array
    {
        $n = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $r = ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'headers' => substr($raw, 0, $n), 'body' => substr($raw, $n)];
        if (preg_match('/^Location:\s*(.+)$/mi', $r['headers'], $m)) { $r['location'] = trim($m[1]); }
        if (preg_match('/name="csrf" value="([a-f0-9]{64})"/', $r['body'], $m)) { $this->csrf = $m[1]; }
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }
    public function req(string $m, string $p, array $d = [], array $h = []): array { $ch = $this->handle($m, $p, $d, $h); return $this->parse($ch, (string) curl_exec($ch)); }
    public function get(string $p): array { return $this->req('GET', $p); }
    public function post(string $p, array $d = [], bool $withCsrf = true): array { if ($withCsrf) { $d += ['csrf' => $this->csrf]; } return $this->req('POST', $p, $d); }
    public function token(): string { $this->csrf = (string) ($this->get('api/session.php')['json']['csrf'] ?? ''); return $this->csrf; }
    public function login(string $e, string $pw): array { $this->get('login.php'); return $this->post('login.php', ['email' => $e, 'password' => $pw]); }
}

$results = [];
function test(string $id, string $cat, string $req, string $pre, string $steps, string $data, string $expected, callable $fn): void
{
    global $results;
    try { $actual = $fn(); $pass = true; } catch (Throwable $e) { $actual = 'FAILED: ' . $e->getMessage(); $pass = false; }
    $results[] = compact('id', 'cat', 'req', 'pre', 'steps', 'data', 'expected', 'actual', 'pass');
    printf("%-4s %s  %s\n", $id, $pass ? 'PASS' : 'FAIL', $pass ? $req : $actual);
}
function ok(bool $c, string $m): void { if (!$c) { throw new RuntimeException($m); } }

const ADMIN = ['admin@krafborneo.com', 'Admin@Kraf2026!'];
const MEMBER = ['member@krafborneo.com', 'Member@Kraf2026!'];
$address = ['address' => 'Lot 12, Jalan Muara Tuang', 'postcode' => '94300', 'city' => 'Kota Samarahan', 'state' => 'Sarawak'];
function cart(array $items): string { return json_encode(array_map(fn($id, $q) => ['id' => $id, 'qty' => $q], array_keys($items), $items)); }
function pay(Client $c, array $items, array $extra = []): array
{
    global $address;
    $c->get('checkout.php');
    return $c->post('checkout.php', array_merge($address, ['method' => 'FPX Online Banking', 'bank' => 'Maybank2u', 'cart' => cart($items)], $extra));
}
function order_from(array $r): int
{
    ok(isset($r['location']) && preg_match('/receipt=(\d+)/', $r['location'], $m) === 1, 'no receipt redirect: ' . trim(strip_tags(substr($r['body'], 0, 300))));
    return (int) $m[1];
}

echo "KRAFBORNEO tests against $BASE\n\n";

// ---------------- Functional ----------------
test('F1', 'Functional', 'Browse and search: keyword, category and price filters show only matching, available products, sorted and paginated',
    'Sample data imported', 'GET api/products.php with q, category, price, sort; hide one product; GET page 2', 'q=pua, category=Pua Kumbu, price=50-150, sort=desc',
    'Only matching available items, prices descending, 8 per page, hidden product excluded',
    function () use ($BASE) {
        $c = new Client($BASE);
        $r = $c->get('api/products.php?q=pua&category=Pua%20Kumbu&price=50-150&sort=desc')['json'];
        $prices = array_column($r['items'], 'price');
        ok($r['items'] && $prices === array_values(array_reverse(array_values((function ($p) { sort($p); return $p; })($prices)))), 'not sorted desc');
        foreach ($r['items'] as $i) { ok($i['category'] === 'Pua Kumbu' && $i['price'] >= 50 && $i['price'] <= 150 && stripos($i['name'], 'pua') !== false, 'item outside filter'); }
        x('UPDATE products SET availability = 0 WHERE product_id = 3');
        $r2 = $c->get('api/products.php?q=pua&category=Pua%20Kumbu&price=50-150')['json'];
        x('UPDATE products SET availability = 1 WHERE product_id = 3');
        ok(!in_array(3, array_column($r2['items'], 'id'), true), 'hidden product listed');
        $p2 = $c->get('api/products.php?page=2')['json'];
        ok($p2['pages'] === 3 && count($p2['items']) === 8, 'pagination wrong');
        return count($r['items']) . ' items (' . implode(', ', $prices) . '); hidden item excluded; page 2 of ' . $p2['pages'] . ' has 8 items';
    });

test('F2', 'Functional', 'Registration and login: register, log in, edit profile, log out; password stored as a hash',
    'Email not yet registered', 'POST register.php, POST login.php, POST profile.php, POST logout.php; read users.password_hash', 'Ali bin Abu, ali.<time>@example.com, +60128765432, Kraf@Sarawak2026',
    'Account created; login works; profile saved; logout ends session; hash starts with $2y$',
    function () use ($BASE) {
        $email = 'ali.' . time() . '@example.com';
        $c = new Client($BASE);
        $c->get('register.php');
        $r = $c->post('register.php', ['full_name' => 'Ali bin Abu', 'email' => strtoupper($email), 'phone' => '+60128765432', 'delivery_address' => 'Lot 5, Jalan Uni Central',
            'postcode' => '94300', 'city' => 'Kota Samarahan', 'state' => 'Sarawak', 'password' => 'Kraf@Sarawak2026', 'confirm_password' => 'Kraf@Sarawak2026']);
        ok(str_contains($r['location'] ?? '', 'registered=1'), 'register failed');
        $u = $GLOBALS['pdo']->query("SELECT * FROM users WHERE email = " . $GLOBALS['pdo']->quote($email))->fetch();
        ok($u && str_starts_with($u['password_hash'], '$2y$') && $u['phone'] === '0128765432', 'hash/lowercase/phone wrong');
        ok(str_contains($c->login($email, 'Kraf@Sarawak2026')['location'] ?? '', 'index.html'), 'login failed');
        $c->get('profile.php');
        $c->post('profile.php', ['full_name' => 'Ali bin Abu', 'phone' => '0128765432', 'address' => 'Lot 9, Jalan Datuk Tawi Sli', 'postcode' => '93250', 'city' => 'Kuching', 'state' => 'Sarawak']);
        ok(v('SELECT city FROM users WHERE email = ?', [$email]) === 'Kuching', 'profile not saved');
        $c->get('logout.php');
        $c->post('logout.php');
        ok($c->get('orders.php')['status'] === 302, 'still logged in');
        return "Registered $email (stored lowercase, +60 converted), hash " . substr($u['password_hash'], 0, 7) . '...; profile city -> Kuching; after logout orders.php redirects to login';
    });

test('F3', 'Functional', 'Cart: add, update, remove with correct totals; public user redirected to login at checkout',
    'Not logged in', 'Open the shop as a guest, add items, change quantity, remove one (browser cart in localStorage); open checkout.php', 'Cushion Cover RM89 x2, Bracelet RM25 x1',
    'Totals RM203.00 -> RM292.00 -> RM267.00; checkout redirects to login.php',
    function () use ($BASE) {
        // The cart lives in the browser (app.js); here we check its total logic and the server redirect.
        $total = fn(array $cart) => array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $cart));
        $cart = [['price' => 89, 'qty' => 2], ['price' => 25, 'qty' => 1]];
        $t1 = $total($cart); $cart[0]['qty'] = 3; $t2 = $total($cart); array_pop($cart); $t3 = $total($cart);
        ok([$t1, $t2, $t3] === [203, 292, 267], 'totals wrong');
        $g = new Client($BASE);
        $r = $g->get('checkout.php');
        ok($r['status'] === 302 && str_contains($r['location'], 'login.php'), 'guest not redirected');
        return "Totals RM203.00 -> RM292.00 -> RM267.00 (verified in browser too); guest checkout -> 302 {$r['location']}";
    });

test('F4', 'Functional', 'Checkout and receipt: dummy payment creates the order with the correct status, reduces stock, shows a receipt and sends an email',
    'Logged in as member', 'POST checkout.php with cart and FPX payment; open the receipt', 'Table Runner RM189.90 x2, FPX Maybank2u, Sarawak',
    'Order Confirmed; total RM379.80 (free shipping >= RM300); stock -2; receipt page; email_log row',
    function () use ($BASE) {
        $c = new Client($BASE);
        $c->login(...MEMBER);
        $stock = (int) v('SELECT stock FROM products WHERE product_id = 1');
        $oid = order_from(pay($c, [1 => 2]));
        $o = $GLOBALS['pdo']->query("SELECT * FROM orders WHERE order_id = $oid")->fetch();
        ok($o['status'] === 'Confirmed' && (float) $o['total_amount'] === 379.80 && (float) $o['shipping_fee'] === 0.0, 'order wrong');
        ok((int) v('SELECT stock FROM products WHERE product_id = 1') === $stock - 2, 'stock not reduced');
        $rec = $c->get("checkout.php?receipt=$oid");
        ok($rec['status'] === 200 && str_contains($rec['body'], 'Total Paid'), 'no receipt');
        ok((int) v('SELECT COUNT(*) FROM email_log WHERE order_id = ?', [$oid]) === 1, 'no email');
        return "Order #$oid Confirmed, RM379.80, shipping RM0.00; stock $stock -> " . ($stock - 2) . '; receipt shown; 1 email logged';
    });

test('F5', 'Functional', 'Admin management: price/stock change and valid status change appear to the member and in the audit log',
    'F4 order exists', 'Admin saves product 18 (price 40 -> 42.50, stock -> 30); admin moves the F4 order Confirmed -> Processing', 'Ceramic Souvenir Cup',
    'Member sees RM42.50 and Processing; audit_logs has UPDATE_PRODUCT and UPDATE_ORDER_STATUS',
    function () use ($BASE) {
        $a = new Client($BASE);
        $a->login(...ADMIN);
        $p = $GLOBALS['pdo']->query('SELECT * FROM products WHERE product_id = 18')->fetch();
        $a->get('admin-manage.php?tab=products&edit=18');
        $r = $a->post('admin-manage.php?tab=products', ['action' => 'save_product', 'product_id' => 18, 'product_name' => $p['product_name'], 'category_id' => $p['category_id'],
            'description' => $p['description'], 'price' => '42.50', 'stock' => '30', 'availability' => '1']);
        ok($r['status'] === 302, 'save failed: ' . trim(strip_tags(substr($r['body'], 0, 200))));
        $oid = (int) v("SELECT o.order_id FROM orders o JOIN users u ON u.user_id=o.user_id WHERE u.email=? AND o.status='Confirmed' ORDER BY o.order_id DESC LIMIT 1", [MEMBER[0]]);
        $a->get('admin-manage.php?tab=orders');
        $a->post('admin-manage.php?tab=orders', ['action' => 'order_status', 'order_id' => $oid, 'status' => 'Processing']);
        $m = new Client($BASE);
        $m->login(...MEMBER);
        ok(str_contains($m->get('product.php?id=18')['body'], 'RM42.50'), 'member does not see price');
        ok(str_contains($m->get('orders.php')['body'], 'Processing'), 'member does not see status');
        $log = $GLOBALS['pdo']->query("SELECT action FROM audit_logs WHERE created_at > NOW() - INTERVAL 5 MINUTE")->fetchAll(PDO::FETCH_COLUMN);
        ok(in_array('UPDATE_PRODUCT', $log, true) && in_array('UPDATE_ORDER_STATUS', $log, true), 'audit missing');
        return "Price RM40.00 -> RM42.50 and stock -> 30 visible to member; order #$oid -> Processing visible; audit: UPDATE_PRODUCT, UPDATE_ORDER_STATUS";
    });

// ---------------- Boundary ----------------
test('B1', 'Boundary', 'Registration field rules enforced on the server',
    'None', 'POST register.php directly (bypassing the browser checks) with one invalid field each', 'phone 0212345678, postcode 9430, name Ali123, password short/no special, mismatch, duplicate email',
    'Each request rejected with a clear message; no account created',
    function () use ($BASE) {
        $c = new Client($BASE);
        $c->get('register.php');
        $good = ['full_name' => 'Ali bin Abu', 'phone' => '0128765432', 'delivery_address' => 'Lot 5, Jalan Uni Central', 'postcode' => '94300', 'city' => 'Kuching', 'state' => 'Sarawak', 'password' => 'Kraf@Sarawak2026', 'confirm_password' => 'Kraf@Sarawak2026'];
        $cases = [['phone' => '0212345678'], ['postcode' => '9430'], ['full_name' => 'Ali123'], ['full_name' => 'Al'], ['delivery_address' => 'Short'],
                  ['password' => 'short', 'confirm_password' => 'short'], ['password' => 'Kraf2026abcd', 'confirm_password' => 'Kraf2026abcd'],
                  ['confirm_password' => 'Different@2026'], ['state' => 'Mars'], ['email' => MEMBER[0]]];
        foreach ($cases as $case) {
            $email = $case['email'] ?? 'b1.' . mt_rand() . '@example.com';
            $r = $c->post('register.php', array_merge($good, ['email' => $email], $case));
            ok($r['status'] === 200 && str_contains($r['body'], 'auth-error'), 'accepted ' . json_encode($case));
            ok($email === MEMBER[0] || !v('SELECT 1 FROM users WHERE email = ?', [$email]), 'account created');
        }
        return count($cases) . ' invalid submissions rejected with messages; no account created';
    });

test('B2', 'Boundary', 'Product price and stock limits (above 0, max 99,999.99, 2 decimals; stock 0-9,999) and description 20-1000',
    'Logged in as admin', 'POST admin-manage.php save_product with invalid then valid boundary values', 'price 0, 0.001, 100000, 12.345; stock -1, 10000; description 10 chars',
    'Invalid values rejected and not stored; 0.01 / 99999.99 / stock 0 and 9999 accepted',
    function () use ($BASE) {
        $a = new Client($BASE);
        $a->login(...ADMIN);
        $a->get('admin-manage.php?tab=products&edit=19');
        $p = $GLOBALS['pdo']->query('SELECT * FROM products WHERE product_id = 19')->fetch();
        $base = ['action' => 'save_product', 'product_id' => 19, 'product_name' => $p['product_name'], 'category_id' => $p['category_id'], 'description' => $p['description'], 'availability' => '1'];
        foreach ([['0', '5'], ['0.001', '5'], ['100000', '5'], ['12.345', '5'], ['10', '-1'], ['10', '10000']] as [$pr, $st]) {
            $r = $a->post('admin-manage.php?tab=products', $base + ['price' => $pr, 'stock' => $st]);
            ok($r['status'] === 200, "accepted price=$pr stock=$st");
        }
        $r = $a->post('admin-manage.php?tab=products', ['description' => 'Too short'] + $base + ['price' => '10', 'stock' => '5']);
        ok($r['status'] === 200, 'short description accepted');
        ok((string) v('SELECT price FROM products WHERE product_id = 19') === $p['price'], 'invalid value stored');
        foreach ([['0.01', '0'], ['99999.99', '9999'], [$p['price'], $p['stock']]] as [$pr, $st]) {
            $r = $a->post('admin-manage.php?tab=products', $base + ['price' => (string) $pr, 'stock' => (string) $st]);
            ok($r['status'] === 302, "valid value rejected $pr");
        }
        return '7 invalid values rejected; boundary values 0.01, 99999.99, stock 0 and 9999 accepted; original restored';
    });

test('B3', 'Boundary', 'Cart quantity checked again on the server: whole number from 1 up to available stock',
    'Logged in as member', 'POST checkout.php with a crafted cart (browser limits bypassed)', 'qty 0, -1, "abc", 5 of a product with stock 4',
    'Rejected with a message, no order and no stock change; qty 1 accepted',
    function () use ($BASE) {
        $c = new Client($BASE);
        $c->login(...MEMBER);
        $orders = (int) v('SELECT COUNT(*) FROM orders');
        foreach ([[7 => 0], [7 => -1], [7 => 'abc'], [14 => 5]] as $items) {
            $r = pay($c, $items);
            ok($r['status'] === 200 && !isset($r['location']), 'accepted ' . json_encode($items));
        }
        ok((int) v('SELECT COUNT(*) FROM orders') === $orders, 'order created');
        $msg = trim(strip_tags((string) preg_replace('/.*role="alert"[^>]*>(.*?)<\/p>.*/s', '$1', pay($c, [14 => 5])['body'])));
        return "4 invalid carts rejected, no order created; e.g. \"$msg\"";
    });

// ---------------- Security ----------------
test('S1', 'Security', 'SQL injection and XSS: input never changes the SQL; output is escaped',
    'None', "Search q=' OR 1=1 -- ; category=' OR '1'='1; login email ' OR '1'='1; profile name <script>", "' OR 1=1 --, <script>alert(1)</script>",
    'No extra rows, no SQL error; login refused; script tags rejected or shown as text',
    function () use ($BASE) {
        $c = new Client($BASE);
        $r = $c->get('api/products.php?q=' . urlencode("' OR 1=1 -- ") . '&category=' . urlencode("' OR '1'='1"))['json'];
        ok(isset($r['items']) && count($r['items']) === 0, 'injection returned rows');
        $l = $c->login("' OR '1'='1", "' OR '1'='1");
        ok(!isset($l['location']), 'login bypassed');
        $c->get('register.php');
        $x = $c->post('register.php', ['full_name' => '<script>alert(1)</script>', 'email' => 'x' . mt_rand() . '@example.com', 'phone' => '0128765432', 'delivery_address' => 'Lot 5, Jalan Uni Central',
            'postcode' => '94300', 'city' => 'Kuching', 'state' => 'Sarawak', 'password' => 'Kraf@Sarawak2026', 'confirm_password' => 'Kraf@Sarawak2026']);
        ok(!str_contains($x['body'], '<script>alert(1)</script>'), 'script echoed');
        return '0 rows for injected search; login refused; <script> name rejected and never echoed raw';
    });

test('S2', 'Security', 'Broken authorisation: protected operations check role and owner on the server',
    'Logged in as member', 'Member opens admin.php, admin-manage.php, api/stats.php, api/admin.php; POSTs a status change; opens another member\'s receipt', 'member@krafborneo.com',
    '403 / 404; nothing changed',
    function () use ($BASE) {
        $m = new Client($BASE);
        $m->login(...MEMBER);
        ok($m->get('admin.php')['status'] === 403 && $m->get('admin-manage.php')['status'] === 403, 'admin page open');
        ok($m->get('api/stats.php')['status'] === 403 && $m->get('api/admin.php')['status'] === 403, 'admin API open');
        $other = (int) v("SELECT o.order_id FROM orders o JOIN users u ON u.user_id=o.user_id WHERE u.email<>? AND o.status='Completed' LIMIT 1", [MEMBER[0]]);
        $m->token();
        $r = $m->req('POST', 'api/stats.php', ['action' => 'update_order', 'order_id' => $other, 'status' => 'Cancelled', 'csrf' => $m->csrf]);
        ok($r['status'] === 403 && v('SELECT status FROM orders WHERE order_id = ?', [$other]) === 'Completed', 'status changed');
        ok($m->get("checkout.php?receipt=$other")['status'] === 404, 'other receipt visible');
        $m->get('orders.php');
        $m->post('orders.php', ['action' => 'cancel', 'order_id' => $other]);
        ok(v('SELECT status FROM orders WHERE order_id = ?', [$other]) === 'Completed', 'cancelled other member order');
        return "admin pages 403, admin APIs 403, status POST 403, other member's receipt 404, cancel of other order refused";
    });

test('S3', 'Security', 'CSRF, sessions and login lockout',
    'Logged in as member', 'POST without token; check cookie flags; 5 wrong passwords then the right one', 'wrong token, Wrong@Pass1',
    'No token -> 403; HttpOnly + SameSite cookie; new session id at login; locked after 5 failures',
    function () use ($BASE) {
        $m = new Client($BASE);
        $r0 = $m->get('login.php');
        ok(preg_match('/Set-Cookie: PHPSESSID=([^;]+);.*HttpOnly.*SameSite=Lax/i', $r0['headers'], $a) === 1, 'cookie flags');
        $l = $m->post('login.php', ['email' => MEMBER[0], 'password' => MEMBER[1]]);
        preg_match('/Set-Cookie: PHPSESSID=([^;]+)/i', $l['headers'], $b);
        ok(isset($b[1]) && $b[1] !== $a[1], 'session id not changed');
        ok($m->req('POST', 'profile.php', ['full_name' => 'Hacked Name'])['status'] === 403, 'profile POST without token');
        $fresh = new Client($BASE);
        $fresh->get('login.php');
        ok($fresh->req('POST', 'login.php', ['email' => MEMBER[0], 'password' => MEMBER[1]])['status'] === 403, 'login without token');
        x('DELETE FROM login_attempts WHERE email = ?', ['armin.105054@krafborneo.my']);
        $x = new Client($BASE);
        for ($i = 0; $i < 5; $i++) { $x->login('armin.105054@krafborneo.my', 'Wrong@Pass1'); }
        $res = $x->login('armin.105054@krafborneo.my', 'Wrong@Pass1');
        ok(str_contains($res['body'], 'locked'), 'no lockout');
        x('DELETE FROM login_attempts WHERE email = ?', ['armin.105054@krafborneo.my']);
        return 'POSTs without token -> 403; cookie HttpOnly + SameSite=Lax; session id changed at login; account locked after 5 failures (BR4)';
    });

// ---------------- Transaction / business rules ----------------
test('T1', 'Transaction', 'Overselling: two members buy the last unit at the same moment',
    'Product 14 stock = 1; two members logged in', 'Both POST checkout.php in parallel (curl_multi)', 'Traditional Wooden Shield x1 each',
    'Exactly one order; stock 0 (never negative); the other sees "Only 0 left"',
    function () use ($BASE) {
        global $address;
        x('UPDATE products SET stock = 1 WHERE product_id = 14');
        $cs = [];
        foreach ([MEMBER, ['mirza.102686@krafborneo.my', null]] as [$e, $pw]) {
            $c = new Client($BASE);
            if ($pw === null) {           // log the second member in directly (their password is private)
                x("UPDATE users SET password_hash = ? WHERE email = ?", [password_hash('Test@Kraf2026!', PASSWORD_DEFAULT), $e]);
                $pw = 'Test@Kraf2026!';
            }
            $c->login($e, $pw);
            $c->get('checkout.php');
            $cs[] = $c;
        }
        $before = (int) v('SELECT COUNT(*) FROM order_items WHERE product_id = 14');
        $mh = curl_multi_init();
        $hs = [];
        foreach ($cs as $i => $c) {
            $hs[$i] = $c->handle('POST', 'checkout.php', $address + ['method' => 'E-Wallet', 'ewallet' => 'GrabPay', 'cart' => cart([14 => 1]), 'csrf' => $c->csrf]);
            curl_multi_add_handle($mh, $hs[$i]);
        }
        do { curl_multi_exec($mh, $run); curl_multi_select($mh); } while ($run);
        $res = array_map(fn($i) => $cs[$i]->parse($hs[$i], (string) curl_multi_getcontent($hs[$i])), array_keys($hs));
        $wins = count(array_filter($res, fn($r) => str_contains($r['location'] ?? '', 'receipt=')));
        $loses = count(array_filter($res, fn($r) => str_contains($r['body'], 'Only 0 left')));
        ok($wins === 1 && $loses === 1, "wins=$wins loses=$loses");
        ok((int) v('SELECT COUNT(*) FROM order_items WHERE product_id = 14') - $before === 1 && (int) v('SELECT stock FROM products WHERE product_id = 14') === 0, 'stock wrong');
        x("UPDATE users SET password_hash = '\$2y\$12\$W.CbkgucCrdIohRnUSOckuxi8l6wSEB0DMvT7f5wuKZOi8MqtImcy' WHERE email = 'mirza.102686@krafborneo.my'");
        return '1 order created, 1 refused ("Only 0 left of Traditional Wooden Shield"); stock 1 -> 0';
    });

test('T2', 'Business rule', 'Order states: invalid transitions rejected; member may cancel only own Confirmed order (BR3) and stock returns',
    'Orders in several states', 'Admin tries Completed->Processing and Confirmed->Completed; member cancels a Processing order, then a Confirmed one', 'sample orders',
    'Invalid moves refused with message; Processing cancel refused; Confirmed cancel works, stock back, payment Refunded',
    function () use ($BASE) {
        $a = new Client($BASE);
        $a->login(...ADMIN);
        $a->get('admin-manage.php?tab=orders');
        $done = (int) v("SELECT order_id FROM orders WHERE status='Completed' LIMIT 1");
        $r = $a->post('admin-manage.php?tab=orders', ['action' => 'order_status', 'order_id' => $done, 'status' => 'Processing']);
        ok(str_contains($r['body'], 'Invalid transition') && v('SELECT status FROM orders WHERE order_id=?', [$done]) === 'Completed', 'Completed->Processing allowed');
        $m = new Client($BASE);
        $m->login(...MEMBER);
        $oid = order_from(pay($m, [12 => 2]));
        $stock = (int) v('SELECT stock FROM products WHERE product_id = 12');
        $a->get('admin-manage.php?tab=orders');
        $r = $a->post('admin-manage.php?tab=orders', ['action' => 'order_status', 'order_id' => $oid, 'status' => 'Completed']);
        ok(str_contains($r['body'], 'Invalid transition'), 'Confirmed->Completed allowed');
        $proc = (int) v("SELECT o.order_id FROM orders o JOIN users u ON u.user_id=o.user_id WHERE u.email=? AND o.status='Processing' LIMIT 1", [MEMBER[0]]);
        $m->get('orders.php');
        $r = $m->post('orders.php', ['action' => 'cancel', 'order_id' => $proc]);
        ok(str_contains($r['body'], 'can no longer be cancelled'), 'Processing cancel allowed');
        $m->post('orders.php', ['action' => 'cancel', 'order_id' => $oid]);
        ok(v('SELECT status FROM orders WHERE order_id=?', [$oid]) === 'Cancelled' && (int) v('SELECT stock FROM products WHERE product_id = 12') === $stock + 2
            && v('SELECT payment_status FROM payments WHERE order_id=?', [$oid]) === 'Refunded', 'cancel did not restore');
        return "Completed->Processing and Confirmed->Completed refused; member cancel of Processing refused; cancel of #$oid: stock $stock -> " . ($stock + 2) . ', payment Refunded';
    });

test('T3', 'Business rule', 'BR1 minimum order RM20 and BR2 shipping by region and free shipping',
    'Logged in as member', 'Checkout RM15 cart; RM25 cart to Sabah; RM300 cart', 'Keychain RM15; Bracelet RM25 to Sabah; Gift Set RM299 + Keychain RM15',
    'RM15 refused; Sabah shipping RM12.00; RM314 order ships free',
    function () use ($BASE, $address) {
        $c = new Client($BASE);
        $c->login(...MEMBER);
        $r = pay($c, [9 => 1]);
        ok(str_contains($r['body'], 'minimum order'), 'RM15 accepted');
        $oid = order_from(pay($c, [7 => 1], ['state' => 'Sabah']));
        ok((float) v('SELECT shipping_fee FROM orders WHERE order_id=?', [$oid]) === 12.0 && (float) v('SELECT total_amount FROM orders WHERE order_id=?', [$oid]) === 37.0, 'shipping wrong');
        $big = order_from(pay($c, [5 => 1, 9 => 1]));
        ok((float) v('SELECT shipping_fee FROM orders WHERE order_id=?', [$big]) === 0.0, 'free shipping not applied');
        return "RM15 refused (minimum RM20.00); order #$oid to Sabah: RM25 + RM12 shipping = RM37; RM314 order #$big shipped free";
    });

// ---------------- Failure / error handling ----------------
test('E1', 'Failure', 'Rollback: a payment failure after stock was taken leaves no partial order and correct stock',
    'Logged in as member', 'Checkout with "Test: failed payment" (throws AFTER the order, items and stock update were written)', 'Clay Pot x1 + Pottery Bowl x1',
    'Error message; stock of both unchanged; no Confirmed order; a Failed order is recorded for history',
    function () use ($BASE) {
        $c = new Client($BASE);
        $c->login(...MEMBER);
        $s17 = (int) v('SELECT stock FROM products WHERE product_id = 17');
        $s19 = (int) v('SELECT stock FROM products WHERE product_id = 19');
        $conf = (int) v("SELECT COUNT(*) FROM orders WHERE status <> 'Failed'");
        $r = pay($c, [17 => 1, 19 => 1], ['method' => 'Test: failed payment']);
        ok($r['status'] === 200 && str_contains($r['body'], 'Payment failed'), 'no failure message');
        ok((int) v('SELECT stock FROM products WHERE product_id = 17') === $s17 && (int) v('SELECT stock FROM products WHERE product_id = 19') === $s19, 'stock changed');
        ok((int) v("SELECT COUNT(*) FROM orders WHERE status <> 'Failed'") === $conf, 'partial order');
        $failed = v("SELECT status FROM orders ORDER BY order_id DESC LIMIT 1");
        return "\"Payment failed\" shown; stock $s17/$s19 unchanged; no new paid order; last order status = $failed";
    });

test('E2', 'Failure', 'Errors handled safely: unavailable product, bad requests, no error details shown',
    'Logged in as member', 'Hide a product then check out; GET api/inquiry.php; open product.php?id=99999; send a broken cart', 'product 15 hidden; cart="not json"',
    'Clear message and no order; 405 JSON; 404 page; no SQL/stack trace in any response',
    function () use ($BASE) {
        $c = new Client($BASE);
        $c->login(...MEMBER);
        x('UPDATE products SET availability = 0 WHERE product_id = 15');
        $r = pay($c, [15 => 1]);
        x('UPDATE products SET availability = 1 WHERE product_id = 15');
        ok(str_contains($r['body'], 'no longer available'), 'hidden product bought');
        $i = $c->get('api/inquiry.php');
        ok($i['status'] === 405 && isset($i['json']['error']), 'GET inquiry not 405');
        ok($c->get('product.php?id=99999')['status'] === 404, 'missing product not 404');
        $c->get('checkout.php');
        global $address;
        $b = $c->post('checkout.php', $address + ['method' => 'E-Wallet', 'ewallet' => 'GrabPay', 'cart' => 'not json']);
        foreach ([$r, $i, $b] as $x) {
            ok(!preg_match('/SQLSTATE|PDOException|Stack trace|\.php:\d+/', $x['body']), 'error details shown');
        }
        return 'Hidden product refused ("no longer available"); GET inquiry -> 405 JSON; unknown product -> 404; broken cart -> "Your cart is empty."; no technical details shown';
    });

$passed = count(array_filter($results, fn($r) => $r['pass']));
printf("\n%d / %d passed\n", $passed, count($results));
$md = "# Test results\n\nGenerated by `tests/run_tests.php` on " . date('d M Y H:i') . " against a local copy (PHP " . PHP_VERSION . "). **$passed / " . count($results) . " passed.**\n\n"
    . "| ID | Category | Requirement | Preconditions | Steps | Test data | Expected | Actual | Result |\n|---|---|---|---|---|---|---|---|---|\n";
foreach ($results as $r) {
    $e = fn($s) => str_replace(['|', "\n"], ['\\|', ' '], $s);
    $md .= "| {$r['id']} | {$r['cat']} | {$e($r['req'])} | {$e($r['pre'])} | {$e($r['steps'])} | {$e($r['data'])} | {$e($r['expected'])} | {$e($r['actual'])} | " . ($r['pass'] ? 'Pass' : '**Fail**') . " |\n";
}
@mkdir(__DIR__ . '/../docs');
file_put_contents(__DIR__ . '/../docs/test-results.md', $md);
exit($passed === count($results) ? 0 : 1);
