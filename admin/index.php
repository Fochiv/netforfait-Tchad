<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin_metrics.php';
require_admin();

$pdo = db();
$gross = (int) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE status IN ('paid', 'delivered')")->fetchColumn();
$pending = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending_payment', 'payment_unknown')")->fetchColumn();
$failed = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'failed'")->fetchColumn();
$totalOrders = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$revenuePeriods = [
    '24h' => [
        'seconds' => 24 * 60 * 60,
        'label' => lang() === 'fr' ? 'Aujourd’hui' : 'Today',
        'window' => lang() === 'fr' ? 'Dernières 24 heures' : 'Last 24 hours',
    ],
    '7d' => [
        'seconds' => 7 * 24 * 60 * 60,
        'label' => lang() === 'fr' ? '7 jours' : '7 days',
        'window' => lang() === 'fr' ? 'Derniers 7 jours' : 'Last 7 days',
    ],
    '30d' => [
        'seconds' => 30 * 24 * 60 * 60,
        'label' => lang() === 'fr' ? '30 jours' : '30 days',
        'window' => lang() === 'fr' ? 'Derniers 30 jours' : 'Last 30 days',
    ],
];
$requestedRevenuePeriod = $_GET['period'] ?? '24h';
$selectedRevenuePeriod = is_string($requestedRevenuePeriod) && isset($revenuePeriods[$requestedRevenuePeriod])
    ? $requestedRevenuePeriod
    : '24h';
$periodTotals = admin_revenue_window_summary($pdo, $revenuePeriods[$selectedRevenuePeriod]['seconds']);
$periodOrderCount = $periodTotals['total'];
$periodRevenue = $periodTotals['revenue'];
$byOperator = $pdo->query("SELECT `operator`, COUNT(*) AS total, COALESCE(SUM(amount),0) AS revenue FROM orders WHERE status IN ('paid','delivered') GROUP BY `operator`")->fetchAll();
$popular = $pdo->query("SELECT `operator`, package_name, COUNT(*) AS total FROM orders WHERE status IN ('paid','delivered') GROUP BY `operator`, package_name ORDER BY total DESC LIMIT 4")->fetchAll();
$statusRows = $pdo->query("SELECT status, COUNT(*) AS total FROM orders GROUP BY status")->fetchAll();
$recent = $pdo->query("SELECT client_reference, `operator`, package_name, amount, customer_phone, payment_method, status, created_at FROM orders ORDER BY created_at DESC, id DESC LIMIT 8")->fetchAll();
$activeAdminPage = 'dashboard';
$pageTitle = lang() === 'fr' ? 'Tableau de bord' : 'Dashboard';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-shell">
    <?php require __DIR__ . '/partials/sidebar.php'; ?>
    <main class="admin-main">
        <header class="admin-topbar">
            <button class="admin-menu-toggle" type="button" data-menu-toggle aria-label="Menu"><?= icon('menu') ?></button>
            <div><span class="admin-top-kicker"><?= h(lang() === 'fr' ? 'Bonjour' : 'Welcome') ?>, <?= h($_SESSION['admin_username'] ?? 'admin') ?></span><h1><?= h(lang() === 'fr' ? 'Vue d’ensemble' : 'Overview') ?></h1></div>
            <div class="admin-top-actions">
                <a class="admin-language" href="?lang=<?= $currentLanguage === 'fr' ? 'en' : 'fr' ?>" aria-label="Language"><?= icon('globe') ?><span><?= $currentLanguage === 'fr' ? 'EN' : 'FR' ?></span></a>
                <form method="post" action="logout.php"><?= csrf_field() ?><button class="logout-button" type="submit"><?= icon('logout') ?><span><?= h(lang() === 'fr' ? 'Déconnexion' : 'Sign out') ?></span></button></form>
            </div>
        </header>
        <div class="admin-content">
            <section class="metric-grid">
                <article class="metric-card metric-balance"><span class="metric-label"><?= h(lang() === 'fr' ? 'Solde disponible' : 'Available balance') ?></span><strong class="metric-value">—</strong><span class="metric-hint"><?= h(lang() === 'fr' ? 'Solde non disponible dans l’API' : 'Balance not available from the API') ?></span></article>
                <article class="metric-card"><span class="metric-label"><?= h(lang() === 'fr' ? 'Revenus bruts' : 'Gross revenue') ?></span><strong class="metric-value"><?= h(format_price($gross)) ?></strong><span class="metric-hint"><?= h(lang() === 'fr' ? 'Commandes payées et livrées' : 'Paid and delivered orders') ?></span></article>
                <article class="metric-card"><span class="metric-label"><?= h(lang() === 'fr' ? 'Paiements en attente' : 'Payments pending') ?></span><strong class="metric-value"><?= $pending ?></strong><span class="metric-hint"><?= h(lang() === 'fr' ? 'En attente de confirmation' : 'Awaiting confirmation') ?></span></article>
                <article class="metric-card"><span class="metric-label"><?= h(lang() === 'fr' ? 'Commandes échouées' : 'Failed orders') ?></span><strong class="metric-value"><?= $failed ?></strong><span class="metric-hint"><?= h(lang() === 'fr' ? 'Paiement non confirmé' : 'Payment not confirmed') ?></span></article>
            </section>
            <section class="admin-panel revenue-period-panel">
                <div class="revenue-period-heading">
                    <div><span class="panel-kicker"><?= h(lang() === 'fr' ? 'Ventes confirmées' : 'Confirmed sales') ?></span><h2><?= h(lang() === 'fr' ? 'Revenus par période' : 'Revenue by period') ?></h2></div>
                    <span class="revenue-total-orders"><strong><?= $totalOrders ?></strong><?= h(lang() === 'fr' ? 'commandes au total' : 'orders total') ?></span>
                </div>
                <nav class="revenue-period-tabs" aria-label="<?= h(lang() === 'fr' ? 'Choisir une période de revenus' : 'Choose a revenue period') ?>">
                    <?php foreach ($revenuePeriods as $periodKey => $period): ?>
                        <a href="?period=<?= h($periodKey) ?>" class="<?= $selectedRevenuePeriod === $periodKey ? 'active' : '' ?>" <?= $selectedRevenuePeriod === $periodKey ? 'aria-current="page"' : '' ?>><?= h($period['label']) ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="revenue-period-result">
                    <div>
                        <span class="revenue-period-window"><?= h($revenuePeriods[$selectedRevenuePeriod]['window']) ?></span>
                        <strong><?= h(format_price($periodRevenue)) ?></strong>
                        <small><?= $periodOrderCount ?> <?= h(lang() === 'fr' ? 'commande(s) confirmée(s)' : 'confirmed order(s)') ?></small>
                    </div>
                    <p><?= h(lang() === 'fr'
                        ? 'Le montant est calculé sur les paiements confirmés uniquement. Chaque période se met à jour automatiquement quand les ventes sortent de sa fenêtre.'
                        : 'Only confirmed payments are included. Each total updates automatically as sales age out of its time window.') ?></p>
                </div>
            </section>
            <section class="admin-insights-grid">
                <article class="admin-panel">
                    <div class="panel-heading"><div><span class="panel-kicker"><?= h(lang() === 'fr' ? 'Ventes confirmées' : 'Confirmed sales') ?></span><h2><?= h(lang() === 'fr' ? 'Revenu par opérateur' : 'Revenue by network') ?></h2></div></div>
                    <?php if (!$byOperator): ?><p class="admin-empty"><?= h(lang() === 'fr' ? 'Les ventes confirmées apparaîtront ici.' : 'Confirmed sales will appear here.') ?></p><?php endif; ?>
                    <?php foreach ($byOperator as $row): ?>
                        <div class="operator-revenue-row"><span class="operator-dot <?= h(operator_color($row['operator'])) ?>"></span><span><?= h(operator_label($row['operator'])) ?></span><strong><?= h(format_price($row['revenue'])) ?></strong><small><?= (int) $row['total'] ?> <?= h(lang() === 'fr' ? 'commandes' : 'orders') ?></small></div>
                    <?php endforeach; ?>
                    <div class="panel-divider"></div>
                    <div class="panel-heading compact"><h3><?= h(lang() === 'fr' ? 'Forfaits populaires' : 'Popular plans') ?></h3></div>
                    <?php if (!$popular): ?><p class="admin-empty"><?= h(lang() === 'fr' ? 'Pas encore de ventes.' : 'No sales yet.') ?></p><?php endif; ?>
                    <?php foreach ($popular as $row): ?>
                        <div class="popular-row"><span><i class="operator-dot <?= h(operator_color($row['operator'])) ?>"></i><?= h(operator_label($row['operator']) . ' · ' . $row['package_name']) ?></span><strong><?= (int) $row['total'] ?></strong></div>
                    <?php endforeach; ?>
                </article>
                <article class="admin-panel">
                    <div class="panel-heading"><div><span class="panel-kicker"><?= h(lang() === 'fr' ? 'Vue rapide' : 'Quick view') ?></span><h2><?= h(lang() === 'fr' ? 'Statut des commandes' : 'Order status') ?></h2></div></div>
                    <?php if (!$statusRows): ?><p class="admin-empty"><?= h(lang() === 'fr' ? 'Aucune commande pour le moment.' : 'No orders yet.') ?></p><?php endif; ?>
                    <?php foreach ($statusRows as $row): ?>
                        <?php $share = $totalOrders > 0 ? round(((int) $row['total'] / $totalOrders) * 100) : 0; ?>
                        <div class="status-stat"><div><span><?= h(match ($row['status']) {
                            'paid' => lang() === 'fr' ? 'Payée' : 'Paid',
                            'delivered' => lang() === 'fr' ? 'Livrée' : 'Delivered',
                            'failed' => lang() === 'fr' ? 'Échouée' : 'Failed',
                            'payment_unknown' => lang() === 'fr' ? 'En vérification' : 'Being checked',
                            default => lang() === 'fr' ? 'En attente' : 'Pending',
                        }) ?></span><strong><?= (int) $row['total'] ?></strong></div><div class="status-track"><i style="width: <?= $share ?>%"></i></div></div>
                    <?php endforeach; ?>
                    <a class="panel-link" href="commandes.php"><?= h(lang() === 'fr' ? 'Voir les commandes' : 'View orders') ?> <?= icon('arrow') ?></a>
                </article>
            </section>
            <section class="admin-panel orders-panel">
                <div class="panel-heading"><div><span class="panel-kicker"><?= h(lang() === 'fr' ? 'Dernière activité' : 'Latest activity') ?></span><h2><?= h(lang() === 'fr' ? 'Historique des commandes' : 'Order history') ?></h2></div><a class="panel-link" href="commandes.php"><?= h(lang() === 'fr' ? 'Tout voir' : 'View all') ?> <?= icon('arrow') ?></a></div>
                <?php if (!$recent): ?><p class="admin-empty"><?= h(lang() === 'fr' ? 'Les commandes payées apparaîtront ici.' : 'Paid orders will appear here.') ?></p><?php else: ?>
                    <div class="table-wrap responsive-order-table-wrap"><table class="admin-table responsive-order-table"><thead><tr><th scope="col"><?= h(lang() === 'fr' ? 'Référence' : 'Reference') ?></th><th scope="col"><?= h(lang() === 'fr' ? 'Client' : 'Customer') ?></th><th scope="col"><?= h(lang() === 'fr' ? 'Forfait' : 'Plan') ?></th><th scope="col"><?= h(lang() === 'fr' ? 'Montant' : 'Amount') ?></th><th scope="col"><?= h(lang() === 'fr' ? 'Statut' : 'Status') ?></th></tr></thead><tbody>
                    <?php foreach ($recent as $row): ?>
                        <?php
                        $recentStatus = (string) $row['status'];
                        $recentStatusLabel = match ($recentStatus) {
                            'pending_payment' => lang() === 'fr' ? 'En attente' : 'Pending',
                            'payment_unknown' => lang() === 'fr' ? 'En vérification' : 'Being checked',
                            'paid' => lang() === 'fr' ? 'Paiement confirmé' : 'Payment confirmed',
                            'delivered' => lang() === 'fr' ? 'Livrée' : 'Delivered',
                            'failed' => lang() === 'fr' ? 'Échouée' : 'Failed',
                            default => lang() === 'fr' ? 'Statut inconnu' : 'Unknown status',
                        };
                        $recentStatusClass = in_array($recentStatus, ['pending_payment', 'payment_unknown', 'paid', 'delivered', 'failed'], true)
                            ? $recentStatus
                            : 'payment_unknown';
                        ?>
                        <tr><td class="reference-cell" data-label="<?= h(lang() === 'fr' ? 'Référence' : 'Reference') ?>"><?= h($row['client_reference']) ?></td><td data-label="<?= h(lang() === 'fr' ? 'Client' : 'Customer') ?>"><?= h($row['customer_phone']) ?></td><td data-label="<?= h(lang() === 'fr' ? 'Forfait' : 'Plan') ?>"><span class="operator-pill <?= h(operator_color($row['operator'])) ?>"><?= h(operator_label($row['operator'])) ?></span> <?= h($row['package_name']) ?></td><td data-label="<?= h(lang() === 'fr' ? 'Montant' : 'Amount') ?>"><?= h(format_price($row['amount'])) ?></td><td data-label="<?= h(lang() === 'fr' ? 'Statut' : 'Status') ?>"><span class="status-pill <?= h($recentStatusClass) ?>"><?= h($recentStatusLabel) ?></span></td></tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

