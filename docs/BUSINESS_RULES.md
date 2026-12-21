# Business rules (all enforced on the server)

| ID | Rule | Where | Test |
|---|---|---|---|
| BR1 | Minimum order subtotal RM20.00 before shipping | `checkout.php` | T3 |
| BR2 | Shipping RM8 Sarawak, RM12 Sabah/Labuan, RM15 other states; free from RM300 | `shipping_fee()` in `rules.php`, `checkout.php` | F4, T3 |
| BR3 | A member may cancel only their own order, and only while it is Confirmed; stock is returned and the payment is marked Refunded | `change_order_status()` in `rules.php`, `orders.php` | T2, S2 |
| BR4 | 5 wrong passwords within 15 minutes lock the account for 15 minutes | `lockout_minutes_left()` in `rules.php`, `login.php` | S3 |
| BR5 | Unavailable products cannot be bought, even if already in the cart | `checkout.php` (`availability` re-checked under lock) | E2 |
| BR6 | A product that appears in any order cannot be deleted, only hidden | `admin-manage.php` | – |

The 2 rules assigned by the lecturer are implemented live during the presentation. Add them as constants and checks in `rules.php` / `checkout.php`.

## Order status flow
Cart → **Pending Payment** → **Confirmed** → **Processing** → **Completed**, plus **Cancelled** and **Failed**. The allowed moves are listed in `ORDER_TRANSITIONS` (`rules.php`), and any other move is refused with "Invalid transition".

| From | Allowed to |
|---|---|
| Pending Payment | Confirmed, Cancelled, Failed |
| Confirmed | Processing, Cancelled |
| Processing | Completed, Cancelled |
| Completed, Cancelled, Failed | – (final) |

- **Checkout** creates the order as Pending Payment and moves it to Confirmed inside the same transaction once the mock payment succeeds.
- **A declined payment** ("Test: failed payment") rolls the whole transaction back: no stock is used. A Failed order is then recorded for history.
- **Cancelled and Failed** both return the stock.
- **Admin changes** are written to `audit_logs`, and the member is emailed.

## Overselling
`checkout.php` locks every product row with `SELECT … FOR UPDATE`, in product-id order to avoid deadlocks, then re-checks stock. It reduces stock with `UPDATE … WHERE stock >= ?`. A second buyer of the last unit waits for the lock, then sees "Only 0 left" (test T1).
