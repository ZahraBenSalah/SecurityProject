<?php
include("./config.php");
requireClient();

// Récupérer le compte du client
try {
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE user_id = :user_id AND approved = TRUE");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $account = $stmt->fetch();
    
    if (!$account) {
        die("Compte non trouvé ou non approuvé");
    }
    
    // Récupérer les transactions avec pagination
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;
    
    // Compter le total
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM transactions WHERE account_id = :account_id");
    $stmt->execute([':account_id' => $account['id']]);
    $total_transactions = $stmt->fetch()['total'];
    $total_pages = ceil($total_transactions / $limit);
    
    // Récupérer les transactions
    $stmt = $pdo->prepare("
        SELECT t.*, b.beneficiary_name, b.beneficiary_account_number, b.bank_name
        FROM transactions t 
        LEFT JOIN beneficiaries b ON t.beneficiary_id = b.id
        WHERE t.account_id = :account_id 
        ORDER BY t.transaction_date DESC 
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':account_id', $account['id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $transactions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    die("Erreur de base de données: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Historique des Transactions | Client</title>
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
        }
        .transaction-positive {
            border-left: 4px solid #28a745;
            background-color: #f8fff9;
        }
        .transaction-negative {
            border-left: 4px solid #dc3545;
            background-color: #fff8f8;
        }
        .filters-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .export-buttons .btn {
            min-width: 120px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg client-header">
        <div class="container">
            <a class="navbar-brand text-white" href="dashboard.php">
                <i class="bi bi-bank"></i> Ma Banque
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link text-white" href="dashboard.php">
                    <i class="bi bi-house"></i> Tableau de Bord
                </a>
                <a class="nav-link text-white" href="transfer.php">
                    <i class="bi bi-arrow-left-right"></i> Virement
                </a>
                <a class="nav-link text-white active" href="transactions.php">
                    <i class="bi bi-clock-history"></i> Historique
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="h3 mb-1"><i class="bi bi-clock-history"></i> Historique des Transactions</h2>
                        <p class="text-muted mb-0">Consultez l'historique complet de vos opérations</p>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-primary fs-6"><?php echo $total_transactions; ?> transactions</span>
                    </div>
                </div>

                <!-- Filtres et statistiques -->
                <div class="card filters-card mb-4">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h5 class="text-success mb-1"><?php echo number_format($account['balance'], 0, ',', ' '); ?> MAD</h5>
                                            <small class="text-muted">Solde actuel</small>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h5 class="mb-1"><?php echo $total_transactions; ?></h5>
                                            <small class="text-muted">Total transactions</small>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h5 class="mb-1"><?php echo $account['account_number']; ?></h5>
                                            <small class="text-muted">N° de compte</small>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h5 class="mb-1"><?php echo date('d/m/Y'); ?></h5>
                                            <small class="text-muted">Date du jour</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 text-end">
                                <a href="dashboard.php" class="btn btn-outline-primary">
                                    <i class="bi bi-arrow-left"></i> Retour
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Liste des transactions -->
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($transactions)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-receipt text-muted" style="font-size: 3rem;"></i>
                                <h4 class="text-muted mt-3">Aucune transaction</h4>
                                <p class="text-muted">Vous n'avez effectué aucune transaction pour le moment.</p>
                                <a href="transfer.php" class="btn btn-primary">
                                    <i class="bi bi-arrow-left-right"></i> Effectuer un virement
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Date</th>
                                            <th>Type</th>
                                            <th>Description</th>
                                            <th>Bénéficiaire</th>
                                            <th>Montant</th>
                                            <th>Statut</th>
                                            <th>Référence</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($transactions as $transaction): 
                                            $amount_class = $transaction['transaction_type'] === 'deposit' ? 'text-success' : 'text-danger';
                                            $amount_sign = $transaction['transaction_type'] === 'deposit' ? '+' : '-';
                                            $row_class = $transaction['transaction_type'] === 'deposit' ? 'transaction-positive' : 'transaction-negative';
                                        ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td>
                                                <strong><?php echo date('d/m/Y', strtotime($transaction['transaction_date'])); ?></strong><br>
                                                <small class="text-muted"><?php echo date('H:i', strtotime($transaction['transaction_date'])); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $transaction['transaction_type'] === 'deposit' ? 'success' : 
                                                         ($transaction['transaction_type'] === 'transfer' ? 'primary' : 'warning'); 
                                                ?>">
                                                    <?php 
                                                    $type_labels = [
                                                        'deposit' => 'Dépôt',
                                                        'transfer' => 'Virement',
                                                        'withdrawal' => 'Retrait'
                                                    ];
                                                    echo $type_labels[$transaction['transaction_type']] ?? $transaction['transaction_type'];
                                                    ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($transaction['description'] ?: 'N/A'); ?></td>
                                            <td>
                                                <?php if ($transaction['beneficiary_name']): ?>
                                                    <strong><?php echo htmlspecialchars($transaction['beneficiary_name']); ?></strong><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($transaction['beneficiary_account_number']); ?></small><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($transaction['bank_name']); ?></small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="<?php echo $amount_class; ?> fw-bold">
                                                <?php echo $amount_sign; ?><?php echo number_format($transaction['amount'], 2, ',', ' '); ?> MAD
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $transaction['status'] === 'completed' ? 'success' : 
                                                         ($transaction['status'] === 'pending' ? 'warning' : 'danger'); 
                                                ?>">
                                                    <?php 
                                                    $status_labels = [
                                                        'completed' => 'Terminé',
                                                        'pending' => 'En attente',
                                                        'failed' => 'Échoué'
                                                    ];
                                                    echo $status_labels[$transaction['status']] ?? $transaction['status'];
                                                    ?>
                                                </span>
                                            </td>
                                            <td>
                                                <code class="small"><?php echo $transaction['reference']; ?></code>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Pagination">
                                <ul class="pagination justify-content-center mt-4">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?php echo $page - 1; ?>">
                                                <i class="bi bi-chevron-left"></i> Précédent
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $total_pages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?php echo $page + 1; ?>">
                                                Suivant <i class="bi bi-chevron-right"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Export -->
                <div class="card mt-4">
                    <div class="card-body text-center">
                        <h5 class="card-title mb-3">Export des transactions</h5>
                        <p class="card-text text-muted mb-4">Téléchargez votre historique de transactions complet</p>
                        <div class="d-flex justify-content-center gap-3 export-buttons">
                            <a href="export_pdf.php" class="btn btn-danger">
                                <i class="bi bi-file-earmark-pdf"></i> Télécharger PDF
                            </a>
                            <button class="btn btn-success" onclick="exportToExcel()">
                                <i class="bi bi-file-earmark-excel"></i> Export Excel
                            </button>
                            <button class="btn btn-secondary" onclick="exportToCSV()">
                                <i class="bi bi-file-earmark-text"></i> Export CSV
                            </button>
                        </div>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="bi bi-info-circle"></i> Le PDF inclut toutes vos transactions avec vos informations complètes
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function exportToExcel() {
        // Simuler l'export Excel
        alert('Fonctionnalité Excel en cours de développement');
    }

    function exportToCSV() {
        // Simuler l'export CSV
        alert('Fonctionnalité CSV en cours de développement');
    }
    </script>
</body>
</html>