<?php
include("./config.php");
requireAdmin();

// Actions sur les clients
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    $user_id = $_POST['user_id'];
    $action = $_POST['action'];
    
    try {
        switch ($action) {
            case 'activate':
                $stmt = $pdo->prepare("UPDATE users SET active = TRUE WHERE id = :id");
                $stmt->execute([':id' => $user_id]);
                $_SESSION['success'] = "Client activé avec succès";
                break;
                
            case 'deactivate':
                $stmt = $pdo->prepare("UPDATE users SET active = FALSE WHERE id = :id");
                $stmt->execute([':id' => $user_id]);
                $_SESSION['success'] = "Client désactivé avec succès";
                break;
                
            case 'delete':
                // Vérifier s'il n'y a pas de transactions
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) as count FROM transactions t 
                    JOIN accounts a ON t.account_id = a.id 
                    WHERE a.user_id = :user_id
                ");
                $stmt->execute([':user_id' => $user_id]);
                $transaction_count = $stmt->fetch()['count'];
                
                if ($transaction_count == 0) {
                    $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                    $stmt->execute([':id' => $user_id]);
                    $_SESSION['success'] = "Client supprimé avec succès";
                } else {
                    $_SESSION['error'] = "Impossible de supprimer un client avec des transactions";
                }
                break;
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = "Erreur: " . $e->getMessage();
    }
    
    header("Location: admin_manage_clients.php");
    exit();
}

// Récupérer tous les clients
try {
    $stmt = $pdo->prepare("
        SELECT 
            u.*,
            a.account_number,
            a.balance,
            a.approved,
            COUNT(t.id) as transaction_count
        FROM users u
        LEFT JOIN accounts a ON u.id = a.user_id
        LEFT JOIN transactions t ON a.id = t.account_id
        WHERE u.role = 'client'
        GROUP BY u.id
        ORDER BY u.created_at DESC
    ");
    $stmt->execute();
    $clients = $stmt->fetchAll();
} catch (PDOException $e) {
    $clients = [];
    error_log("Error fetching clients: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gérer Clients | Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include('admin_sidebar.php'); ?>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Gestion des Clients</h2>
                    <span class="badge bg-primary"><?php echo count($clients); ?> clients</span>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Client</th>
                                        <th>Contact</th>
                                        <th>Compte</th>
                                        <th>Solde</th>
                                        <th>Transactions</th>
                                        <th>Statut</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($clients as $client): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?></strong>
                                            <br><small class="text-muted">@<?php echo htmlspecialchars($client['username']); ?></small>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($client['email']); ?>
                                            <br><small><?php echo htmlspecialchars($client['phone']); ?></small>
                                        </td>
                                        <td>
                                            <?php if ($client['account_number']): ?>
                                                <code><?php echo htmlspecialchars($client['account_number']); ?></code>
                                                <br>
                                                <span class="badge <?php echo $client['approved'] ? 'bg-success' : 'bg-warning'; ?>">
                                                    <?php echo $client['approved'] ? 'Approuvé' : 'En attente'; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">Aucun compte</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo number_format($client['balance'], 2, ',', ' '); ?> MAD</strong>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $client['transaction_count']; ?> ops</span>
                                        </td>
                                        <td>
                                            <?php if ($client['active']): ?>
                                                <span class="badge bg-success">Actif</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Inactif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <?php if ($client['active']): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="user_id" value="<?php echo $client['id']; ?>">
                                                        <button type="submit" name="action" value="deactivate" class="btn btn-warning btn-sm">
                                                            <i class="bi bi-pause"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="user_id" value="<?php echo $client['id']; ?>">
                                                        <button type="submit" name="action" value="activate" class="btn btn-success btn-sm">
                                                            <i class="bi bi-play"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer ce client?');">
                                                    <input type="hidden" name="user_id" value="<?php echo $client['id']; ?>">
                                                    <button type="submit" name="action" value="delete" class="btn btn-danger btn-sm">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>