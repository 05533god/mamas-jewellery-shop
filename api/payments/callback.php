<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/paystack_service.php';
requireLogin();

$pdo = getDB();
$user = currentUser();
$reference = trim($_GET['reference'] ?? $_GET['trxref'] ?? '');

if ($reference === '') {
    setFlash('danger', 'Missing payment reference.');
    redirect('modules/sales/index.php');
}

$simStatus = $_GET['sim_status'] ?? null;
$simSig    = $_GET['sig'] ?? null;
$amountStr = $_GET['amount'] ?? null;

$verification = verifyPaystackTransaction($reference, $simStatus, $simSig, $amountStr);

$pdo->beginTransaction();
try {
    // Lock payment row to prevent duplicate processing
    $pStmt = $pdo->prepare('SELECT * FROM payments WHERE transaction_ref = ? FOR UPDATE');
    $pStmt->execute([$reference]);
    $payment = $pStmt->fetch();

    if (!$payment) {
        throw new RuntimeException('Payment record not found.');
    }

    if ($payment['status'] === 'success') {
        $pdo->commit();
        setFlash('info', 'Payment already verified.');
        redirect('modules/sales/receipt.php?id=' . (int) $payment['sale_id']);
    }

    $saleId = (int) $payment['sale_id'];
    $sStmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? FOR UPDATE');
    $sStmt->execute([$saleId]);
    $sale = $sStmt->fetch();
    if (!$sale) {
        throw new RuntimeException('Associated sale record not found.');
    }

    $amountMatches = $verification['amount'] === null
        || abs((float) $verification['amount'] - (float) $payment['amount']) <= 0.01;

    if ($verification['verified'] && $amountMatches) {
        // Deduct inventory atomically
        $itemsStmt = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
        $itemsStmt->execute([$saleId]);
        foreach ($itemsStmt->fetchAll() as $item) {
            $prodStmt = $pdo->prepare('SELECT quantity, name, min_stock_level FROM products WHERE id = ? FOR UPDATE');
            $prodStmt->execute([$item['product_id']]);
            $prod = $prodStmt->fetch();
            if (!$prod || (int) $prod['quantity'] < (int) $item['quantity']) {
                throw new RuntimeException('Insufficient stock during payment verification for ' . ($prod['name'] ?? 'product'));
            }
            $prevQty = (int) $prod['quantity'];
            $newQty = $prevQty - (int) $item['quantity'];

            $pdo->prepare('UPDATE products SET quantity = ?, last_sold_at = NOW() WHERE id = ?')
                ->execute([$newQty, $item['product_id']]);
            $pdo->prepare(
                'INSERT INTO stock_movements (product_id, movement_type, quantity_change, previous_qty, new_qty, reference_type, reference_id, reason, performed_by)
                 VALUES (?, "OUT", ?, ?, ?, "sale", ?, ?, ?)'
            )->execute([$item['product_id'], -$item['quantity'], $prevQty, $newQty, $saleId, "Sold on receipt {$sale['receipt_number']}", $user['id']]);

            if ($newQty <= (int) $prod['min_stock_level']) {
                createNotification(null, null, 'in_app', 'inventory', "Low Stock Alert: {$prod['name']}", "{$prod['name']} is down to {$newQty} unit(s).");
            }
        }

        $pdo->prepare('UPDATE payments SET status = "success", gateway_response = ?, paid_at = NOW(), verified_on_server = 1 WHERE id = ?')
            ->execute([$verification['message'], $payment['id']]);
        $pdo->prepare('UPDATE sales SET payment_status = "Paid" WHERE id = ?')
            ->execute([$saleId]);

        $cStmt = $pdo->prepare('SELECT email, full_name, user_id FROM customers WHERE id = ?');
        $cStmt->execute([$sale['customer_id']]);
        $cust = $cStmt->fetch();

        $pdo->commit();
        if ($cust) {
            createNotification(
                $cust['user_id'] ? (int) $cust['user_id'] : null,
                (int) $sale['customer_id'],
                'email',
                $cust['email'] ?: 'customer',
                "Payment Receipt {$sale['receipt_number']}",
                "Thank you {$cust['full_name']}! Your Paystack payment of " . formatMoney($payment['amount']) . " was verified."
            );
        }
        logAudit($user['id'], 'PAYMENT_VERIFIED', 'payments', (int) $payment['id'], "Verified {$reference} ({$verification['message']})");
        setFlash('success', 'Paystack payment verified and receipt generated!');
        redirect('modules/sales/receipt.php?id=' . $saleId);
    } else {
        $failMsg = !$amountMatches ? 'Payment amount mismatch detected' : $verification['message'];
        $pdo->prepare('UPDATE payments SET status = "failed", gateway_response = ?, verified_on_server = 1 WHERE id = ?')
            ->execute([$failMsg, $payment['id']]);
        $pdo->prepare('UPDATE sales SET payment_status = "Failed" WHERE id = ?')
            ->execute([$saleId]);
        $pdo->commit();

        logAudit($user['id'], 'PAYMENT_FAILED', 'payments', (int) $payment['id'], "Failed {$reference}: {$failMsg}");
        setFlash('danger', 'Payment failed: ' . $failMsg);
        redirect('modules/sales/pos.php');
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    setFlash('danger', 'Payment verification error: ' . $e->getMessage());
    redirect('modules/sales/pos.php');
}
