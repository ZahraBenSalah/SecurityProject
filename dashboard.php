<?php
include("./config.php");
requireClient();

// Récupérer les informations du compte client
try {
    $stmt = $pdo->prepare("
        SELECT a.*, u.first_name, u.last_name 
        FROM accounts a 
        JOIN users u ON a.user_id = u.id 
        WHERE u.id = :user_id AND a.approved = TRUE
    ");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $account = $stmt->fetch();
    
    // Récupérer les statistiques
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_transactions,
            SUM(CASE WHEN transaction_type = 'deposit' THEN amount ELSE 0 END) as total_deposits,
            SUM(CASE WHEN transaction_type = 'transfer' THEN amount ELSE 0 END) as total_transfers
        FROM transactions 
        WHERE account_id = :account_id
    ");
    $stmt->execute([':account_id' => $account['id']]);
    $stats = $stmt->fetch();
    
} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $account = null;
    $stats = ['total_transactions' => 0, 'total_deposits' => 0, 'total_transfers' => 0];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Tableau de Bord Client | Système Bancaire</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { 
            font-family: 'Poppins', sans-serif; 
            background-color: #f8f9fa; 
        }
        .client-header { 
            background: linear-gradient(135deg, #1e3c72, #2a5298); 
            color: white; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .balance-card { 
            background: linear-gradient(135deg, #28a745, #20c997); 
            color: white;
            border: none;
            border-radius: 15px;
        }
        .nav-card {
            transition: transform 0.2s;
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .nav-card:hover {
            transform: translateY(-5px);
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            border: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
    </style>
</head>
<body>
    <!-- Navigation Client -->
    <nav class="navbar navbar-expand-lg client-header">
        <div class="container">
            <a class="navbar-brand text-white fw-bold" href="dashboard.php">
                <i class="bi bi-bank"></i> Ma Banque
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="bi bi-person-circle"></i> Bienvenue, <strong><?php echo $_SESSION['user_name']; ?></strong>
                </span>
                <a class="nav-link text-white" href="logout.php">
                    <i class="bi bi-box-arrow-right"></i> Déconnexion
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <?php if (!$account): ?>
            <div class="alert alert-warning">
                <h4><i class="bi bi-clock"></i> Compte en attente de validation</h4>
                <p>Votre compte est en cours de validation par notre équipe. Vous recevrez une notification une fois approuvé.</p>
            </div>
        <?php else: ?>
            <!-- En-tête avec solde -->
            <div class="row mb-4">
                <div class="col-md-8">
                    <div class="card balance-card">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-6">
                                    <h5 class="card-title">Solde Actuel</h5>
                                    <h2 class="display-4 fw-bold"><?php echo number_format($account['balance'], 2, ',', ' '); ?> MAD</h2>
                                    <p class="mb-0">Compte: <?php echo $account['account_number']; ?></p>
                                </div>
                                <div class="col-md-6 text-end">
                                    <div class="row">
                                        <div class="col-4">
                                            <div class="text-center">
                                                <h5 class="mb-1"><?php echo $stats['total_transactions']; ?></h5>
                                                <small>Transactions</small>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <div class="text-center">
                                                <h5 class="mb-1"><?php echo number_format($stats['total_deposits'], 0, ',', ' '); ?> MAD</h5>
                                                <small>Dépôts</small>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <div class="text-center">
                                                <h5 class="mb-1"><?php echo number_format($stats['total_transfers'], 0, ',', ' '); ?> MAD</h5>
                                                <small>Virements</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 stat-card">
                        <div class="card-body text-center">
                            <h6>Actions Rapides</h6>
                            <div class="d-grid gap-2 mt-3">
                                <a href="deposit.php" class="btn btn-success btn-sm">
                                    <i class="bi bi-plus-circle"></i> Déposer Argent
                                </a>
                                <a href="transfer.php" class="btn btn-primary btn-sm">
                                    <i class="bi bi-arrow-left-right"></i> Effectuer Virement
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Cartes de navigation -->
            <div class="row">
                <div class="col-md-3 mb-4">
                    <a href="transfer.php" class="text-decoration-none">
                        <div class="card nav-card h-100 text-center">
                            <div class="card-body">
                                <div class="mb-3">
                                    <i class="bi bi-arrow-left-right text-primary" style="font-size: 2.5rem;"></i>
                                </div>
                                <h5 class="card-title">Virement</h5>
                                <p class="card-text text-muted">Effectuer un virement vers un bénéficiaire</p>
                            </div>
                        </div>
                    </a>
                </div>
                
                <div class="col-md-3 mb-4">
                    <a href="transactions.php" class="text-decoration-none">
                        <div class="card nav-card h-100 text-center">
                            <div class="card-body">
                                <div class="mb-3">
                                    <i class="bi bi-clock-history text-warning" style="font-size: 2.5rem;"></i>
                                </div>
                                <h5 class="card-title">Historique</h5>
                                <p class="card-text text-muted">Consulter l'historique des transactions</p>
                            </div>
                        </div>
                    </a>
                </div>
                
                <div class="col-md-3 mb-4">
                    <a href="beneficiaries.php" class="text-decoration-none">
                        <div class="card nav-card h-100 text-center">
                            <div class="card-body">
                                <div class="mb-3">
                                    <i class="bi bi-people text-success" style="font-size: 2.5rem;"></i>
                                </div>
                                <h5 class="card-title">Bénéficiaires</h5>
                                <p class="card-text text-muted">Gérer mes bénéficiaires</p>
                            </div>
                        </div>
                    </a>
                </div>
                
                <div class="col-md-3 mb-4">
                    <a href="deposit.php" class="text-decoration-none">
                        <div class="card nav-card h-100 text-center">
                            <div class="card-body">
                                <div class="mb-3">
                                    <i class="bi bi-plus-circle text-info" style="font-size: 2.5rem;"></i>
                                </div>
                                <h5 class="card-title">Dépôt</h5>
                                <p class="card-text text-muted">Ajouter de l'argent à mon compte</p>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Dernières transactions -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-clock-history"></i> Dernières Transactions
                            </h5>
                            <a href="transactions.php" class="btn btn-sm btn-outline-primary">Voir tout</a>
                        </div>
                        <div class="card-body">
                            <?php
                            try {
                                $stmt = $pdo->prepare("
                                    SELECT * FROM transactions 
                                    WHERE account_id = :account_id 
                                    ORDER BY transaction_date DESC 
                                    LIMIT 5
                                ");
                                $stmt->execute([':account_id' => $account['id']]);
                                $transactions = $stmt->fetchAll();
                                
                                if (count($transactions) > 0): 
                            ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Type</th>
                                                <th>Description</th>
                                                <th>Montant</th>
                                                <th>Statut</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($transactions as $transaction): 
                                                $amount_class = $transaction['transaction_type'] === 'deposit' ? 'text-success' : 'text-danger';
                                                $amount_sign = $transaction['transaction_type'] === 'deposit' ? '+' : '-';
                                            ?>
                                            <tr>
                                                <td><?php echo date('d/m/Y H:i', strtotime($transaction['transaction_date'])); ?></td>
                                                <td>
                                                    <?php 
                                                    $type_icons = [
                                                        'transfer' => 'bi-arrow-left-right',
                                                        'deposit' => 'bi-arrow-down-circle',
                                                        'withdrawal' => 'bi-arrow-up-circle'
                                                    ];
                                                    ?>
                                                    <i class="bi <?php echo $type_icons[$transaction['transaction_type']] ?? 'bi-circle'; ?>"></i>
                                                    <?php echo ucfirst($transaction['transaction_type']); ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($transaction['description'] ?: 'N/A'); ?></td>
                                                <td class="<?php echo $amount_class; ?> fw-bold">
                                                    <?php echo $amount_sign; ?><?php echo number_format($transaction['amount'], 2, ',', ' '); ?> MAD
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $transaction['status'] === 'completed' ? 'success' : 
                                                             ($transaction['status'] === 'pending' ? 'warning' : 'danger'); 
                                                    ?>">
                                                        <?php echo $transaction['status']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-muted text-center">Aucune transaction pour le moment</p>
                            <?php endif; 
                            } catch (PDOException $e) {
                                echo '<p class="text-danger text-center">Erreur de chargement des transactions</p>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>