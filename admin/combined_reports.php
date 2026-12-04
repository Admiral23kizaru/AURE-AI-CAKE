<?php
declare(strict_types=1);
require __DIR__ . '/../inc/db.php';
require __DIR__ . '/../inc/page.php';
require_staff_or_admin();

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : date('Y-m-01');
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : date('Y-m-d');
if ($from > $to) { [$from, $to] = [$to, $from]; }
$range = [$from, $to];
$completedWhere = "completed_at>=? AND completed_at<DATE_ADD(?,INTERVAL 1 DAY) AND status='Completed' AND payment_status='paid'";

$summaryQuery = $pdo->prepare("SELECT order_type,COUNT(*) orders_count,COALESCE(SUM(total),0) revenue,COALESCE(SUM(discount_total),0) discounts FROM order_headers WHERE {$completedWhere} GROUP BY order_type");
$summaryQuery->execute($range);
$summary = $summaryQuery->fetchAll();
$totalSales = array_sum(array_column($summary, 'revenue'));
$totalSoldOrders = (int) array_sum(array_column($summary, 'orders_count'));
$summaryByType = [];
foreach ($summary as $row) $summaryByType[$row['order_type']] = $row;
$dailyQuery = $pdo->prepare("SELECT DATE(completed_at) day,COUNT(*) orders_count,COALESCE(SUM(total),0) revenue FROM order_headers WHERE {$completedWhere} GROUP BY DATE(completed_at) ORDER BY day");
$dailyQuery->execute($range);
$daily = $dailyQuery->fetchAll();
$topQuery = $pdo->prepare("SELECT c.name,SUM(oi.qty) qty FROM order_headers h JOIN order_items oi ON oi.order_id=h.normal_order_id JOIN cakes c ON c.id=oi.cake_id WHERE h.completed_at>=? AND h.completed_at<DATE_ADD(?,INTERVAL 1 DAY) AND h.status='Completed' AND h.payment_status='paid' GROUP BY c.id,c.name ORDER BY qty DESC LIMIT 10");
$topQuery->execute($range);
$top = $topQuery->fetchAll();
$awaitingQuery = $pdo->prepare("SELECT COUNT(*) orders_count,COALESCE(SUM(total),0) amount FROM order_headers WHERE created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY) AND payment_status='paid' AND status IN ('Pending','Confirmed','Preparing','Ready for Pickup')");
$awaitingQuery->execute($range);
$paidAwaiting = $awaitingQuery->fetch() ?: ['orders_count' => 0, 'amount' => 0];
$statusQuery = $pdo->prepare('SELECT status,order_type,COUNT(*) total FROM order_headers WHERE created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY status,order_type ORDER BY status,order_type');
$statusQuery->execute($range);
$statusCounts = $statusQuery->fetchAll();
$pickupQuery = $pdo->prepare("SELECT pickup_date,DATE_FORMAT(pickup_time,'%H:%i') pickup_time,order_type,COUNT(*) total FROM order_headers WHERE pickup_date>=? AND pickup_date<=? AND status<>'Cancelled' GROUP BY pickup_date,pickup_time,order_type ORDER BY pickup_date,pickup_time,order_type");
$pickupQuery->execute($range);
$pickupStats = $pickupQuery->fetchAll();

if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cake-report-' . $from . '-' . $to . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Completed date','Order number','Type','Status','Payment status','Discount','Total','Recognized revenue']);
    $rows = $pdo->prepare("SELECT DATE(completed_at) completed_date,order_number,order_type,status,payment_status,discount_total,total,total AS recognized_revenue FROM order_headers WHERE completed_at>=? AND completed_at<DATE_ADD(?,INTERVAL 1 DAY) AND status='Completed' AND payment_status='paid' ORDER BY completed_at");
    $rows->execute($range);
    foreach ($rows as $row) fputcsv($output, array_values($row));
    fclose($output);
    exit;
}

page_start('Reports');
?>
<main class="container py-4">
  <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end"><h1 class="h3 mb-0">Sales Report</h1><div class="d-print-none d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="?<?= http_build_query(['from'=>$from,'to'=>$to,'format'=>'csv']) ?>">Export CSV</a><button type="button" onclick="window.print()" class="btn btn-outline-primary">Print</button></div></div>
  <form class="app-card p-3 my-3 row g-2 d-print-none"><div class="col-12 col-sm"><label for="from">From</label><input id="from" type="date" name="from" value="<?= e($from) ?>" class="form-control"></div><div class="col-12 col-sm"><label for="to">To</label><input id="to" type="date" name="to" value="<?= e($to) ?>" class="form-control"></div><div class="col-12 col-sm-auto d-grid align-items-end"><button class="btn btn-purple">Apply dates</button></div></form>
  <section class="app-card p-4 my-3" aria-labelledby="total-sales-heading">
    <h2 id="total-sales-heading" class="h5 mb-1">Total Sales</h2>
    <p class="display-6 fw-bold text-break mb-1">&#8369;<?= number_format($totalSales, 2) ?></p>
    <p class="mb-1"><?= number_format($totalSoldOrders) ?> completed and paid <?= $totalSoldOrders === 1 ? 'order' : 'orders' ?> &middot; <time datetime="<?= e($from) ?>"><?= e($from) ?></time> to <time datetime="<?= e($to) ?>"><?= e($to) ?></time></p>
    <p class="help-text mb-0">Regular and AI cake sales combined, counted on the date pickup was completed. Payments for orders still awaiting pickup are shown separately.</p>
  </section>
  <div class="row g-3"><?php foreach (['normal'=>'Normal cakes','ai'=>'AI cakes'] as $type=>$label): $row = $summaryByType[$type] ?? ['orders_count'=>0,'revenue'=>0,'discounts'=>0]; ?><div class="col-md-6"><div class="app-card p-4"><div class="eyebrow"><?= e($label) ?></div><div class="fs-3 fw-bold">&#8369;<?= number_format((float) $row['revenue'], 2) ?></div><div><?= (int) $row['orders_count'] ?> completed order(s) &middot; &#8369;<?= number_format((float) $row['discounts'], 2) ?> discounts</div></div></div><?php endforeach; ?><div class="col-md-6"><div class="app-card p-4"><div class="eyebrow">Paid awaiting pickup</div><div class="fs-3 fw-bold">&#8369;<?= number_format((float) $paidAwaiting['amount'], 2) ?></div><div><?= (int) $paidAwaiting['orders_count'] ?> paid order(s) not yet completed &middot; not included in revenue</div></div></div></div>
  <div class="row g-4 mt-1">
    <div class="col-lg-7"><div class="app-card table-responsive"><table class="table mb-0"><thead><tr><th>Completed date</th><th>Completed orders</th><th>Recognized revenue</th></tr></thead><tbody><?php foreach ($daily as $row): ?><tr><td><?= e($row['day']) ?></td><td><?= (int) $row['orders_count'] ?></td><td>&#8369;<?= number_format((float) $row['revenue'], 2) ?></td></tr><?php endforeach; ?><?php if (!$daily): ?><tr><td colspan="3" class="text-center py-4">No completed paid orders in this range.</td></tr><?php endif; ?></tbody></table></div></div>
    <div class="col-lg-5"><div class="app-card p-4"><h2 class="h5">Top-selling normal cakes</h2><ol><?php foreach ($top as $row): ?><li><?= e($row['name']) ?> &mdash; <?= (int) $row['qty'] ?></li><?php endforeach; ?><?php if (!$top): ?><li class="text-muted">No completed normal-cake sales.</li><?php endif; ?></ol></div></div>
  </div>
  <div class="app-card table-responsive mt-4"><h2 class="h5 p-3 mb-0">Order status activity</h2><table class="table mb-0"><thead><tr><th>Status</th><th>Type</th><th>Orders</th></tr></thead><tbody><?php foreach ($statusCounts as $row): ?><tr><td><?= e($row['status']) ?></td><td><?= e(strtoupper($row['order_type'])) ?></td><td><?= (int) $row['total'] ?></td></tr><?php endforeach; ?></tbody></table></div>
  <div class="app-card table-responsive mt-4"><h2 class="h5 p-3 mb-0">Pickup statistics</h2><table class="table mb-0"><thead><tr><th>Date</th><th>Time (PHT)</th><th>Type</th><th>Orders</th></tr></thead><tbody><?php foreach($pickupStats as $row):?><tr><td><?=e($row['pickup_date'])?></td><td><?=e(format_ph_time((string)$row['pickup_time']))?></td><td><?=e(strtoupper($row['order_type']))?></td><td><?=(int)$row['total']?></td></tr><?php endforeach;?><?php if(!$pickupStats):?><tr><td colspan="4" class="text-center py-4">No scheduled pickups in this range.</td></tr><?php endif;?></tbody></table></div>
</main>
<?php page_end();
