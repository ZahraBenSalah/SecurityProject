<?php
include("./config.php");
requireAdmin();

// Fonction de sécurisation XSS
function secure_output($data, $max_length = 255) {
    if (is_null($data) || $data === '') {
        return 'N/A';
    }
    
    // Limiter la longueur pour éviter les payloads trop longs
    if (strlen($data) > $max_length) {
        $data = substr($data, 0, $max_length) . '...';
    }
    
    // Échapper tous les caractères spéciaux HTML
    $secured = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
    
    // Supprimer les attributs d'événements résiduels (double protection)
    $secured = preg_replace('/on\w+\s*=\s*["\']?[^"\']*["\']?/i', '', $secured);
    
    return $secured;
}

// Nettoyer les paramètres GET
$filter_type = isset($_GET['type']) ? secure_output($_GET['type']) : '';
$filter_status = isset($_GET['status']) ? secure_output($_GET['status']) : '';
$filter_account = isset($_GET['account']) ? secure_output($_GET['account']) : '';
$filter_date_from = isset($_GET['date_from']) ? secure_output($_GET['date_from']) : '';
$filter_date_to = isset($_GET['date_to']) ? secure_output($_GET['date_to']) : '';
$search = isset($_GET['search']) ? secure_output($_GET['search']) : '';

// Construire la requête de base avec jointures
$query = "
    SELECT 
        t.*,
        a.account_number,
        a.account_type,
        u.first_name,
        u.last_name,
        u.email,
        b.beneficiary_name,
        b.beneficiary_account_number,
        b.bank_name
    FROM transactions t
    LEFT JOIN accounts a ON t.account_id = a.id
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN beneficiaries b ON t.beneficiary_id = b.id
    WHERE 1=1
";

$params = [];

// Appliquer les filtres
if (!empty($filter_type)) {
    $query .= " AND t.transaction_type = :type";
    $params[':type'] = $filter_type;
}

if (!empty($filter_status)) {
    $query .= " AND t.status = :status";
    $params[':status'] = $filter_status;
}

if (!empty($filter_account)) {
    $query .= " AND (a.account_number LIKE :account OR u.first_name LIKE :account_name OR u.last_name LIKE :account_name)";
    $params[':account'] = "%$filter_account%";
    $params[':account_name'] = "%$filter_account%";
}

if (!empty($filter_date_from)) {
    $query .= " AND DATE(t.transaction_date) >= :date_from";
    $params[':date_from'] = $filter_date_from;
}

if (!empty($filter_date_to)) {
    $query .= " AND DATE(t.transaction_date) <= :date_to";
    $params[':date_to'] = $filter_date_to;
}

if (!empty($search)) {
    $query .= " AND (t.reference LIKE :search OR t.description LIKE :search OR b.beneficiary_name LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " ORDER BY t.transaction_date DESC";

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Compter le total
$count_query = "SELECT COUNT(*) as total FROM ($query) as filtered";
$stmt = $pdo->prepare($count_query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$total_transactions = $stmt->fetch()['total'];
$total_pages = ceil($total_transactions / $limit);

// Ajouter la pagination à la requête principale
$query .= " LIMIT :limit OFFSET :offset";
$params[':limit'] = $limit;
$params[':offset'] = $offset;

// Exécuter la requête principale
$stmt = $pdo->prepare($query);
foreach ($params as $key => $value) {
    if ($key === ':limit' || $key === ':offset') {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    } else {
        $stmt->bindValue($key, $value);
    }
}
$stmt->execute();
$transactions = $stmt->fetchAll();

// Récupérer les statistiques globales
$stats_query = "
    SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN transaction_type = 'deposit' THEN amount ELSE 0 END) as total_deposits,
        SUM(CASE WHEN transaction_type IN ('transfer', 'withdrawal') THEN amount ELSE 0 END) as total_withdrawals,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count
    FROM transactions
";
$stats_stmt = $pdo->query($stats_query);
$stats = $stats_stmt->fetch();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gestion des Transactions | Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <!-- Content Security Policy (Protection XSS avancée) -->
    <meta http-equiv="Content-Security-Policy" content="
        default-src 'self';
        script-src 'self' https://cdn.jsdelivr.net 'unsafe-inline' 'unsafe-eval';
        style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline';
        img-src 'self' data: https:;
        font-src 'self' https://cdn.jsdelivr.net;
        connect-src 'self';
        object-src 'none';
        base-uri 'self';
        form-action 'self';
    ">
    
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background-color: #f8f9fa; 
        }
        .admin-header { 
            background: linear-gradient(135deg, #2c3e50, #34495e); 
            color: white; 
        }
        .stats-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .transaction-positive {
            border-left: 4px solid #28a745;
            background-color: #f8fff9;
        }
        .transaction-negative {
            border-left: 4px solid #dc3545;
            background-color: #fff8f8;
        }
        .transaction-pending {
            border-left: 4px solid #ffc107;
            background-color: #fffbf0;
        }
        .filters-section {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .table-hover tbody tr:hover {
            background-color: rgba(0,0,0,0.02);
        }
        .badge-status {
            font-size: 0.75em;
        }
        .export-btn {
            min-width: 140px;
        }
        .safe-text {
            word-break: break-word;
            max-width: 200px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg admin-header shadow-sm">
        <div class="container">
            <a class="navbar-brand text-white fw-bold" href="admin_dashboard.php">
                <i class="bi bi-shield-lock"></i> Admin Ma Banque
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link text-white" href="admin_dashboard.php">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
                <a class="nav-link text-white" href="admin_users.php">
                    <i class="bi bi-people"></i> Utilisateurs
                </a>
                <a class="nav-link text-white active" href="admin_transactions.php">
                    <i class="bi bi-clock-history"></i> Transactions
                </a>
                <a class="nav-link text-white" href="admin_accounts.php">
                    <i class="bi bi-bank"></i> Comptes
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <!-- En-tête -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="h3 mb-1 text-dark">
                            <i class="bi bi-clock-history text-primary"></i> Gestion des Transactions
                        </h2>
                        <p class="text-muted mb-0">Supervisez et gérez toutes les transactions du système</p>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-primary fs-6">
                            <?php echo secure_output(number_format($total_transactions)); ?> transactions
                        </span>
                    </div>
                </div>

                <!-- Cartes de statistiques -->
                <div class="row mb-4">
                    <div class="col-xl-2 col-md-4 col-6 mb-3">
                        <div class="card stats-card border-0">
                            <div class="card-body text-center">
                                <i class="bi bi-arrow-up-circle text-success fs-1"></i>
                                <h4 class="text-success mt-2"><?php echo secure_output(number_format($stats['total_deposits'] ?? 0, 2, ',', ' ')); ?> MAD</h4>
                                <p class="text-muted mb-0">Total Dépôts</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6 mb-3">
                        <div class="card stats-card border-0">
                            <div class="card-body text-center">
                                <i class="bi bi-arrow-down-circle text-danger fs-1"></i>
                                <h4 class="text-danger mt-2"><?php echo secure_output(number_format($stats['total_withdrawals'] ?? 0, 2, ',', ' ')); ?> MAD</h4>
                                <p class="text-muted mb-0">Total Retraits</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6 mb-3">
                        <div class="card stats-card border-0">
                            <div class="card-body text-center">
                                <i class="bi bi-check-circle text-success fs-1"></i>
                                <h4 class="text-dark mt-2"><?php echo secure_output(number_format($stats['completed_count'] ?? 0)); ?></h4>
                                <p class="text-muted mb-0">Terminées</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6 mb-3">
                        <div class="card stats-card border-0">
                            <div class="card-body text-center">
                                <i class="bi bi-clock text-warning fs-1"></i>
                                <h4 class="text-dark mt-2"><?php echo secure_output(number_format($stats['pending_count'] ?? 0)); ?></h4>
                                <p class="text-muted mb-0">En Attente</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6 mb-3">
                        <div class="card stats-card border-0">
                            <div class="card-body text-center">
                                <i class="bi bi-x-circle text-danger fs-1"></i>
                                <h4 class="text-dark mt-2"><?php echo secure_output(number_format($stats['failed_count'] ?? 0)); ?></h4>
                                <p class="text-muted mb-0">Échouées</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-2 col-md-4 col-6 mb-3">
                        <div class="card stats-card border-0">
                            <div class="card-body text-center">
                                <i class="bi bi-graph-up text-primary fs-1"></i>
                                <h4 class="text-dark mt-2"><?php echo secure_output(number_format($stats['total_count'] ?? 0)); ?></h4>
                                <p class="text-muted mb-0">Total</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filtres -->
                <div class="card filters-section mb-4">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="bi bi-funnel"></i> Filtres et Recherche</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-2">
                                <label class="form-label">Type</label>
                                <select name="type" class="form-select">
                                    <option value="">Tous les types</option>
                                    <option value="deposit" <?php echo $filter_type === 'deposit' ? 'selected' : ''; ?>>Dépôt</option>
                                    <option value="transfer" <?php echo $filter_type === 'transfer' ? 'selected' : ''; ?>>Virement</option>
                                    <option value="withdrawal" <?php echo $filter_type === 'withdrawal' ? 'selected' : ''; ?>>Retrait</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Statut</label>
                                <select name="status" class="form-select">
                                    <option value="">Tous les statuts</option>
                                    <option value="completed" <?php echo $filter_status === 'completed' ? 'selected' : ''; ?>>Terminé</option>
                                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>En attente</option>
                                    <option value="failed" <?php echo $filter_status === 'failed' ? 'selected' : ''; ?>>Échoué</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Date de début</label>
                                <input type="date" name="date_from" class="form-control" value="<?php echo $filter_date_from; ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Date de fin</label>
                                <input type="date" name="date_to" class="form-control" value="<?php echo $filter_date_to; ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Compte/Client</label>
                                <input type="text" name="account" class="form-control" placeholder="N° compte ou nom..." value="<?php echo $filter_account; ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Recherche</label>
                                <input type="text" name="search" class="form-control" placeholder="Référence, description..." value="<?php echo $search; ?>">
                            </div>
                            <div class="col-12">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-funnel"></i> Appliquer les filtres
                                    </button>
                                    <a href="admin_transactions.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-arrow-clockwise"></i> Réinitialiser
                                    </a>
                                    <div class="ms-auto">
                                        <a href="admin_export_transactions.php?<?php echo http_build_query($_GET); ?>" class="btn btn-success export-btn">
                                            <i class="bi bi-file-earmark-excel"></i> Export Excel
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tableau des transactions -->
                <div class="card">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Liste des Transactions</h5>
                        <span class="badge bg-primary">Page <?php echo secure_output($page); ?> sur <?php echo secure_output($total_pages); ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($transactions)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-receipt text-muted" style="font-size: 3rem;"></i>
                                <h4 class="text-muted mt-3">Aucune transaction trouvée</h4>
                                <p class="text-muted">Aucune transaction ne correspond à vos critères de recherche.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Date</th>
                                            <th>Client</th>
                                            <th>Compte</th>
                                            <th>Type</th>
                                            <th>Description</th>
                                            <th>Bénéficiaire</th>
                                            <th>Montant</th>
                                            <th>Statut</th>
                                            <th>Référence</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($transactions as $transaction): 
                                            $amount_class = $transaction['transaction_type'] === 'deposit' ? 'text-success' : 'text-danger';
                                            $amount_sign = $transaction['transaction_type'] === 'deposit' ? '+' : '-';
                                            $row_class = '';
                                            if ($transaction['status'] === 'pending') {
                                                $row_class = 'transaction-pending';
                                            } else {
                                                $row_class = $transaction['transaction_type'] === 'deposit' ? 'transaction-positive' : 'transaction-negative';
                                            }
                                            
                                            // Sécuriser toutes les données d'affichage
                                            $secure_first_name = secure_output($transaction['first_name']);
                                            $secure_last_name = secure_output($transaction['last_name']);
                                            $secure_email = secure_output($transaction['email']);
                                            $secure_account_number = secure_output($transaction['account_number']);
                                            $secure_account_type = secure_output($transaction['account_type']);
                                            $secure_description = secure_output($transaction['description']);
                                            $secure_beneficiary_name = secure_output($transaction['beneficiary_name']);
                                            $secure_beneficiary_account = secure_output($transaction['beneficiary_account_number']);
                                            $secure_bank_name = secure_output($transaction['bank_name']);
                                            $secure_reference = secure_output($transaction['reference']);
                                            $secure_date = secure_output(date('d/m/Y', strtotime($transaction['transaction_date'])));
                                            $secure_time = secure_output(date('H:i', strtotime($transaction['transaction_date'])));
                                            $secure_amount = secure_output(number_format($transaction['amount'], 2, ',', ' '));
                                        ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td>
                                                <strong><?php echo $secure_date; ?></strong><br>
                                                <small class="text-muted"><?php echo $secure_time; ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo $secure_first_name . ' ' . $secure_last_name; ?></strong><br>
                                                <small class="text-muted"><?php echo $secure_email; ?></small>
                                            </td>
                                            <td>
                                                <code><?php echo $secure_account_number; ?></code><br>
                                                <small class="text-muted"><?php echo $secure_account_type; ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $transaction['transaction_type'] === 'deposit' ? 'success' : 
                                                         ($transaction['transaction_type'] === 'transfer' ? 'primary' : 'warning'); 
                                                ?> badge-status">
                                                    <?php 
                                                    $type_labels = [
                                                        'deposit' => 'Dépôt',
                                                        'transfer' => 'Virement',
                                                        'withdrawal' => 'Retrait'
                                                    ];
                                                    echo secure_output($type_labels[$transaction['transaction_type']] ?? $transaction['transaction_type']);
                                                    ?>
                                                </span>
                                            </td>
                                            <td class="safe-text"><?php echo $secure_description; ?></td>
                                            <td class="safe-text">
                                                <?php if ($transaction['beneficiary_name']): ?>
                                                    <strong><?php echo $secure_beneficiary_name; ?></strong><br>
                                                    <small class="text-muted"><?php echo $secure_beneficiary_account; ?></small><br>
                                                    <small class="text-muted"><?php echo $secure_bank_name; ?></small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="<?php echo $amount_class; ?> fw-bold">
                                                <?php echo $amount_sign; ?><?php echo $secure_amount; ?> MAD
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $transaction['status'] === 'completed' ? 'success' : 
                                                         ($transaction['status'] === 'pending' ? 'warning' : 'danger'); 
                                                ?> badge-status">
                                                    <?php 
                                                    $status_labels = [
                                                        'completed' => 'Terminé',
                                                        'pending' => 'En attente',
                                                        'failed' => 'Échoué'
                                                    ];
                                                    echo secure_output($status_labels[$transaction['status']] ?? $transaction['status']);
                                                    ?>
                                                </span>
                                            </td>
                                            <td>
                                                <code class="small safe-text"><?php echo $secure_reference; ?></code>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <button class="btn btn-outline-primary" title="Voir les détails" onclick="viewTransaction(<?php echo (int)$transaction['id']; ?>)">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <?php if ($transaction['status'] === 'pending'): ?>
                                                        <button class="btn btn-outline-success" title="Approuver" onclick="approveTransaction(<?php echo (int)$transaction['id']; ?>)">
                                                            <i class="bi bi-check-lg"></i>
                                                        </button>
                                                        <button class="btn btn-outline-danger" title="Rejeter" onclick="rejectTransaction(<?php echo (int)$transaction['id']; ?>)">
                                                            <i class="bi bi-x-lg"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="card-footer">
                        <nav aria-label="Pagination">
                            <ul class="pagination justify-content-center mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php echo secure_output(http_build_query(array_merge($_GET, ['page' => $page - 1]))); ?>">
                                            <i class="bi bi-chevron-left"></i> Précédent
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php 
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);
                                
                                for ($i = $start_page; $i <= $end_page; $i++): ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?<?php echo secure_output(http_build_query(array_merge($_GET, ['page' => $i]))); ?>">
                                            <?php echo secure_output($i); ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php echo secure_output(http_build_query(array_merge($_GET, ['page' => $page + 1]))); ?>">
                                            Suivant <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <div class="text-center mt-2">
                            <small class="text-muted">
                                Affichage de <?php echo secure_output(number_format(($page - 1) * $limit + 1)); ?> 
                                à <?php echo secure_output(number_format(min($page * $limit, $total_transactions))); ?> 
                                sur <?php echo secure_output(number_format($total_transactions)); ?> transactions
                            </small>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- JavaScript sécurisé -->
    <script>
    // Fonctions pour gérer les transactions
    function viewTransaction(id) {
        if (confirm('Voulez-vous voir les détails de cette transaction ?')) {
            window.location.href = 'admin_transaction_details.php?id=' + encodeURIComponent(id);
        }
    }

    function approveTransaction(id) {
        if (confirm('Êtes-vous sûr de vouloir approuver cette transaction ?')) {
            // Utiliser fetch pour une requête sécurisée
            fetch('admin_approve_transaction.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'id=' + encodeURIComponent(id) + '&action=approve'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Transaction approuvée avec succès');
                    location.reload();
                } else {
                    alert('Erreur: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Erreur lors de l\'approbation');
            });
        }
    }

    function rejectTransaction(id) {
        if (confirm('Êtes-vous sûr de vouloir rejeter cette transaction ?')) {
            const reason = prompt('Veuillez saisir la raison du rejet:');
            if (reason !== null) {
                fetch('admin_approve_transaction.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'id=' + encodeURIComponent(id) + '&action=reject&reason=' + encodeURIComponent(reason)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Transaction rejetée avec succès');
                        location.reload();
                    } else {
                        alert('Erreur: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Erreur lors du rejet');
                });
            }
        }
    }

    // Protection supplémentaire contre l'injection DOM XSS
    document.addEventListener('DOMContentLoaded', function() {
        // Désactiver l'exécution de scripts dans les contenus dynamiques
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.type === 'childList') {
                    mutation.addedNodes.forEach(function(node) {
                        if (node.nodeType === 1) { // Element node
                            // Supprimer les attributs d'événements dangereux
                            ['onload', 'onerror', 'onclick', 'onmouseover', 'onfocus'].forEach(function(attr) {
                                if (node.hasAttribute(attr)) {
                                    node.removeAttribute(attr);
                                }
                            });
                            
                            // Vérifier les liens
                            if (node.tagName === 'A') {
                                const href = node.getAttribute('href');
                                if (href && href.toLowerCase().startsWith('javascript:')) {
                                    node.removeAttribute('href');
                                }
                            }
                        }
                    });
                }
            });
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });

        // Validation des entrées de recherche
        const searchInputs = document.querySelectorAll('input[type="text"]');
        searchInputs.forEach(input => {
            input.addEventListener('input', function() {
                // Nettoyer l'entrée des patterns XSS
                this.value = this.value.replace(/<script\b[^>]*>(.*?)<\/script>/gi, '')
                                      .replace(/javascript:/gi, '')
                                      .replace(/on\w+\s*=/gi, '');
            });
        });
    });

    // Auto-submit des filtres dates quand elles changent
    const dateInputs = document.querySelectorAll('input[type="date"]');
    dateInputs.forEach(input => {
        input.addEventListener('change', function() {
            if (this.value) {
                this.form.submit();
            }
        });
    });
    </script>
</body>
</html>