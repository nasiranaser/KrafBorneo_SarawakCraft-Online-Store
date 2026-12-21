<?php
// Generates the sample orders appended to krafborneo.sql (php tools/make_sample_orders.php).
// Dates are relative to NOW() so the dashboard always shows recent sales.
mt_srand(2026);
$prices = [1=>189.90,250,89,120,299,75,25,35,15,45,180,95,65,220,55,130,85,40,70,110];
$names = [1=>'Pua Kumbu Table Runner','Pua Kumbu Wall Hanging','Pua Kumbu Cushion Cover','Pua Kumbu Small Textile','Pua Kumbu Gift Set',
 'Traditional Beaded Necklace','Beaded Bracelet','Beaded Earrings','Beaded Keychain','Beaded Bag Decoration','Wooden Tribal Mask',
 'Hand-carved Wooden Bowl','Wooden Orangutan Figure','Traditional Wooden Shield','Wooden Key Holder','Handmade Pottery Vase',
 'Traditional Clay Pot','Ceramic Souvenir Cup','Decorative Pottery Bowl','Mini Pottery Set'];
// [user_id, address, postcode, city, state]
$buyers = [
 [3,'No. 9, Taman Desa Ilmu','94300','Kota Samarahan','Sarawak'],
 [4,'Lot 45, Jalan Tun Ahmad Zaidi','93100','Kuching','Sarawak'],
 [5,'No. 21, Lorong Stapok Utama','93250','Kuching','Sarawak'],
 [6,'Lot 7, Jalan Serian Kuching','94700','Serian','Sarawak'],
 [9,'Lot 12, Jalan Muara Tuang, Kota Samarahan','94300','Kota Samarahan','Sarawak'],
];
$methods = ['FPX Online Banking','Credit/Debit Card','E-Wallet','DuitNow QR'];
$o = $i = $p = [];
for ($id = 1; $id <= 40; $id++) {
    $b = $buyers[mt_rand(0, 4)];
    $days = mt_rand(0, 85);
    $when = "NOW() - INTERVAL $days DAY - INTERVAL " . mt_rand(0, 1400) . " MINUTE";
    $sub = 0;
    foreach ((array) array_rand($prices, mt_rand(1, 3)) as $pid) {
        $q = mt_rand(1, 2);
        $line = round($prices[$pid] * $q, 2);
        $sub += $line;
        $i[] = sprintf("(%d, %d, %d, %.2f, %.2f)", $id, $pid, $q, $prices[$pid], $line);
    }
    $ship = $sub >= 300 ? 0 : 8.00;
    $r = mt_rand(1, 100);
    $status = $days > 10 ? ($r <= 85 ? 'Completed' : 'Cancelled') : ($r <= 40 ? 'Confirmed' : ($r <= 80 ? 'Processing' : 'Completed'));
    $o[] = sprintf("(%d, %d, %s, %.2f, %.2f, %.2f, '%s', '%s', '%s', '%s', '%s')", $id, $b[0], $when, $sub, $ship, $sub + $ship, $status, $b[1], $b[2], $b[3], $b[4]);
    $p[] = sprintf("(%d, %.2f, '%s', '%s', %s, 'KB-DEMO%06d')", $id, $sub + $ship, $methods[mt_rand(0, 3)], $status === 'Cancelled' ? 'Refunded' : 'Successful', $when, $id);
}
echo "\n-- SAMPLE ORDERS (40) so the dashboard, reports and member order history show live data.\n";
echo "INSERT INTO orders (order_id, user_id, order_date, subtotal, shipping_fee, total_amount, status, delivery_address, postcode, city, state) VALUES\n" . implode(",\n", $o) . ";\n\n";
echo "INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES\n" . implode(",\n", $i) . ";\n\n";
echo "INSERT INTO payments (order_id, amount, payment_method, payment_status, payment_date, transaction_reference) VALUES\n" . implode(",\n", $p) . ";\n";
