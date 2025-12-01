<?php
include("./config.php");
requireAdmin();

// Statistiques
$stats = [];
try {
    // Comptes en attente
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM account_approvals WHERE status = 'pending'");
    $stmt->execute();
    $stats['pending_accounts'] = $stmt->fetch()['count'];
    
    // Virements en attente
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM transfer_approvals WHERE status = 'pending'");
    $stmt->execute();
    $stats['pending_transfers'] = $stmt->fetch()['count'];
    
    // Total clients
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'client'");
    $stmt->execute();
    $stats['total_clients'] = $stmt->fetch()['count'];
    
    // Total comptes
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM accounts");
    $stmt->execute();
    $stats['total_accounts'] = $stmt->fetch()['count'];
    
    // Solde total
    $stmt = $pdo->prepare("SELECT SUM(balance) as total FROM accounts WHERE approved = TRUE");
    $stmt->execute();
    $stats['total_balance'] = $stmt->fetch()['total'] ?? 0;
    
    // Total transactions
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM transactions");
    $stmt->execute();
    $stats['total_transactions'] = $stmt->fetch()['count'];
    
    // Transactions aujourd'hui
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM transactions WHERE DATE(transaction_date) = CURDATE()");
    $stmt->execute();
    $stats['today_transactions'] = $stmt->fetch()['count'];
    
} catch (PDOException $e) {
    error_log("Stats error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Tableau de Bord Admin | Système Bancaire</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;500;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f8f9fa;
        }
        .sidebar {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            height: 100vh;
            position: fixed;
        }
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            margin: 5px 0;
            border-radius: 8px;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        .stat-card {
            border-radius: 10px;
            border: none;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .admin-header {
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            padding: 15px 0;
            margin-bottom: 30px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <div class="text-center mb-4">
                        <h4><i class="bi bi-shield-lock"></i> Admin Panel</h4>
                        <small>Systeme Bancaire</small>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="admin_dashboard.php">
                                <i class="bi bi-speedometer2"></i> Tableau de Bord
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="admin_validate_accounts.php">
                                <i class="bi bi-person-check"></i> Valider Comptes
                                <?php if ($stats['pending_accounts'] > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $stats['pending_accounts']; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        
                        <li class="nav-item">
                            <a class="nav-link" href="admin_manage_clients.php">
                                <i class="bi bi-people"></i> Gérer Clients
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="admin_transactions.php">
                                <i class="bi bi-list-check"></i> Toutes les Transactions
                                <span class="badge bg-info float-end"><?php echo $stats['total_transactions']; ?></span>
                            </a>
                        </li>
                        <li class="nav-item mt-4">
                            <a class="nav-link text-warning" href="logout.php">
                                <i class="bi bi-box-arrow-right"></i> Déconnexion
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="admin-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <h2 class="h3 mb-0">Tableau de Bord Administrateur</h2>
                        <div class="d-flex align-items-center">
                            <span class="me-3">Bienvenue, <strong><?php echo $_SESSION['user_name']; ?></strong></span>
                            <div class="badge bg-danger">Administrateur</div>
                        </div>
                    </div>
                </div>

                <!-- Statistiques -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card bg-primary text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4><?php echo $stats['pending_accounts']; ?></h4>
                                        <p class="mb-0">Comptes en Attente</p>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="bi bi-person-plus fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    
                    
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card bg-success text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4><?php echo $stats['total_clients']; ?></h4>
                                        <p class="mb-0">Clients Actifs</p>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="bi bi-people fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card bg-info text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4><?php echo number_format($stats['total_balance'], 2, ',', ' '); ?> MAD</h4>
                                        <p class="mb-0">Solde Total</p>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="bi bi-currency-exchange fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Nouvelles statistiques pour les transactions -->
                    <div class="col-md-3 mb-3">
                        <div class="card stat-card bg-dark text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4><?php echo $stats['total_transactions']; ?></h4>
                                        <p class="mb-0">Total Transactions</p>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="bi bi-list-check fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3 mb-3">
                        <div class="card stat-card bg-secondary text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h4><?php echo $stats['today_transactions']; ?></h4>
                                        <p class="mb-0">Transactions Aujourd'hui</p>
                                    </div>
                                    <div class="align-self-center">
                                        <i class="bi bi-clock-history fs-1"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Actions rapides -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="card-title mb-0"><i class="bi bi-lightning"></i> Actions Rapides</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="admin_validate_accounts.php" class="btn btn-outline-primary btn-lg">
                                        <i class="bi bi-person-check"></i> Valider les Comptes
                                        <?php if ($stats['pending_accounts'] > 0): ?>
                                            <span class="badge bg-danger ms-2"><?php echo $stats['pending_accounts']; ?> en attente</span>
                                        <?php endif; ?>
                                    </a>
                                    
                                    
                                    
                                    <a href="admin_manage_clients.php" class="btn btn-outline-success btn-lg">
                                        <i class="bi bi-people"></i> Gérer les Clients
                                        <span class="badge bg-info ms-2"><?php echo $stats['total_clients']; ?> clients</span>
                                    </a>

                                    <!-- Nouveau bouton pour toutes les transactions -->
                                    <a href="admin_transactions.php" class="btn btn-outline-info btn-lg">
                                        <i class="bi bi-list-check"></i> Voir Toutes les Transactions
                                        <span class="badge bg-dark ms-2"><?php echo $stats['total_transactions']; ?> transactions</span>
                                    </a>

                                    <!-- Bouton pour exporter les transactions -->
                                    <a href="admin_export_transactions.php" class="btn btn-outline-dark btn-lg">
                                        <i class="bi bi-download"></i> Exporter les Transactions
                                        <span class="badge bg-secondary ms-2">CSV</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="card-title mb-0"><i class="bi bi-graph-up"></i> Activité Récente</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                try {
                                    // Récupérer les transactions récentes
                                    $stmt = $pdo->prepare("
                                        SELECT t.*, a.account_number, u.first_name, u.last_name 
                                        FROM transactions t 
                                        JOIN accounts a ON t.account_id = a.id 
                                        JOIN users u ON a.user_id = u.id 
                                        ORDER BY t.transaction_date DESC 
                                        LIMIT 5
                                    ");
                                    $stmt->execute();
                                    $recent_transactions = $stmt->fetchAll();
                                    
                                    if (count($recent_transactions) > 0) {
                                        foreach ($recent_transactions as $transaction) {
                                            $amount_class = $transaction['transaction_type'] === 'deposit' ? 'text-success' : 'text-danger';
                                            $amount_sign = $transaction['transaction_type'] === 'deposit' ? '+' : '-';
                                            
                                            $type_labels = [
                                                'deposit' => 'Dépôt',
                                                'transfer' => 'Virement',
                                                'withdrawal' => 'Retrait'
                                            ];
                                            
                                            echo '<div class="alert alert-light d-flex justify-content-between align-items-center mb-2">
                                                    <div>
                                                        <strong>' . htmlspecialchars($transaction['first_name'] . ' ' . $transaction['last_name']) . '</strong>
                                                        <small class="d-block text-muted">' . ($type_labels[$transaction['transaction_type']] ?? $transaction['transaction_type']) . ' - ' . htmlspecialchars($transaction['account_number']) . '</small>
                                                    </div>
                                                    <div class="text-end">
                                                        <span class="' . $amount_class . ' fw-bold">' . $amount_sign . number_format($transaction['amount'], 2, ',', ' ') . ' MAD</span>
                                                        <small class="d-block text-muted">' . date('d/m/Y H:i', strtotime($transaction['transaction_date'])) . '</small>
                                                    </div>
                                                  </div>';
                                        }
                                        
                                        // Lien pour voir plus de transactions
                                        echo '<div class="text-center mt-3">
                                                <a href="admin_transactions.php" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-list-check"></i> Voir toutes les transactions
                                                </a>
                                              </div>';
                                    } else {
                                        echo '<p class="text-muted text-center">Aucune transaction récente</p>';
                                    }
                                } catch (PDOException $e) {
                                    echo '<p class="text-danger">Erreur de chargement des transactions</p>';
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>