<?php
include("./config.php");
requireAdmin();

// Traitement de l'approbation/rejet
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    $approval_id = intval($_POST['approval_id']);
    $action = $_POST['action'];
    $comments = substr($_POST['comments'] ?? '', 0, 500);
    
    try {
        $pdo->beginTransaction();
        
        // Récupérer les informations de l'approbation
        $stmt = $pdo->prepare("SELECT * FROM account_approvals WHERE id = :id");
        $stmt->execute([':id' => $approval_id]);
        $approval = $stmt->fetch();
        
        if ($approval) {
            // Mettre à jour l'approbation
            $stmt = $pdo->prepare("UPDATE account_approvals SET status = :status, comments = :comments, updated_at = NOW() WHERE id = :id");
            $stmt->execute([
                ':status' => $action,
                ':comments' => $comments,
                ':id' => $approval_id
            ]);
            
            if ($action === 'approved') {
                // Approuver le compte
                $stmt = $pdo->prepare("UPDATE accounts SET approved = TRUE, approved_by = :admin_id, approved_at = NOW() WHERE user_id = :user_id");
                $stmt->execute([
                    ':admin_id' => $_SESSION['user_id'],
                    ':user_id' => $approval['user_id']
                ]);
                
                // Activer l'utilisateur
                $stmt = $pdo->prepare("UPDATE users SET active = TRUE WHERE id = :user_id");
                $stmt->execute([':user_id' => $approval['user_id']]);
                
                $_SESSION['success'] = "Compte approuvé avec succès - Le client peut maintenant se connecter";
            } else {
                // En cas de rejet, désactiver l'utilisateur
                $stmt = $pdo->prepare("UPDATE users SET active = FALSE WHERE id = :user_id");
                $stmt->execute([':user_id' => $approval['user_id']]);
                
                $_SESSION['success'] = "Compte rejeté avec succès - Le client ne pourra pas se connecter";
            }
            
            $pdo->commit();
        } else {
            $_SESSION['error'] = "Demande d'approbation introuvable";
        }
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Erreur lors du traitement: " . $e->getMessage();
        error_log("Approval error: " . $e->getMessage());
    }
    
    header("Location: admin_validate_accounts.php");
    exit();
}

// Récupérer les comptes en attente
try {
    $stmt = $pdo->prepare("
        SELECT 
            aa.id as approval_id,
            aa.created_at as request_date,
            u.id as user_id,
            u.username,
            u.email,
            u.phone,
            u.first_name,
            u.last_name,
            u.date_of_birth,
            u.address,
            u.city,
            u.country,
            u.postal_code,
            a.account_number,
            a.balance,
            a.currency
        FROM account_approvals aa
        JOIN users u ON aa.user_id = u.id
        JOIN accounts a ON u.id = a.user_id
        WHERE aa.status = 'pending'
        ORDER BY aa.created_at ASC
    ");
    $stmt->execute();
    $pending_accounts = $stmt->fetchAll();
} catch (PDOException $e) {
    $pending_accounts = [];
    error_log("Error fetching pending accounts: " . $e->getMessage());
    $_SESSION['error'] = "Erreur de base de données: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Valider Comptes Clients | Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { 
            font-family: 'Poppins', sans-serif; 
            background-color: #f8f9fa; 
        }
        .main-content { 
            margin-left: 250px; 
            padding: 20px; 
        }
        .account-card { 
            border-left: 4px solid #ffc107;
        }
        .client-photo {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include('admin_sidebar.php'); ?>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="h3 mb-1">Validation des Comptes Clients</h2>
                        <p class="text-muted mb-0">Approuvez ou refusez les demandes d'inscription</p>
                    </div>
                    <span class="badge bg-warning fs-6"><?php echo count($pending_accounts); ?> en attente</span>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="bi bi-check-circle"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <i class="bi bi-exclamation-triangle"></i> <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (count($pending_accounts) > 0): ?>
                    <div class="row">
                        <?php foreach ($pending_accounts as $account): 
                            $initials = strtoupper(substr($account['first_name'], 0, 1) . substr($account['last_name'], 0, 1));
                            $age = date_diff(date_create($account['date_of_birth']), date_create('today'))->y;
                        ?>
                        <div class="col-12 mb-3">
                            <div class="card account-card">
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <!-- Photo et info de base -->
                                        <div class="col-md-1 text-center">
                                            <div class="client-photo mx-auto">
                                                <?php echo $initials; ?>
                                            </div>
                                        </div>
                                        
                                        <!-- Informations client -->
                                        <div class="col-md-7">
                                            <h6 class="card-title mb-2">
                                                <strong><?php echo htmlspecialchars($account['first_name'] . ' ' . $account['last_name']); ?></strong>
                                                <small class="text-muted">(@<?php echo htmlspecialchars($account['username']); ?>)</small>
                                            </h6>
                                            
                                            <div class="row small">
                                                <div class="col-md-6">
                                                    <div class="mb-1">
                                                        <i class="bi bi-envelope"></i> 
                                                        <?php echo htmlspecialchars($account['email']); ?>
                                                    </div>
                                                    <div class="mb-1">
                                                        <i class="bi bi-telephone"></i> 
                                                        <?php echo htmlspecialchars($account['phone']); ?>
                                                    </div>
                                                    <div class="mb-1">
                                                        <i class="bi bi-geo-alt"></i> 
                                                        <?php echo htmlspecialchars($account['city'] . ', ' . $account['country']); ?>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="mb-1">
                                                        <i class="bi bi-calendar"></i> 
                                                        <?php echo $age; ?> ans
                                                    </div>
                                                    <div class="mb-1">
                                                        <i class="bi bi-bank"></i> 
                                                        <code><?php echo htmlspecialchars($account['account_number']); ?></code>
                                                    </div>
                                                    <div class="mb-1">
                                                        <i class="bi bi-clock"></i> 
                                                        <?php echo date('d/m/Y H:i', strtotime($account['request_date'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <?php if (!empty($account['address'])): ?>
                                                <div class="mt-2 small text-muted">
                                                    <i class="bi bi-house"></i> 
                                                    <?php echo htmlspecialchars($account['address']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Actions -->
                                        <div class="col-md-4">
                                            <form method="POST" class="d-grid gap-2">
                                                <input type="hidden" name="approval_id" value="<?php echo $account['approval_id']; ?>">
                                                
                                                <div class="mb-2">
                                                    <textarea name="comments" class="form-control form-control-sm" 
                                                              placeholder="Commentaires (optionnel)" 
                                                              rows="2" maxlength="500"></textarea>
                                                </div>
                                                
                                                <div class="d-grid gap-1">
                                                    <button type="submit" name="action" value="approved" class="btn btn-success btn-sm">
                                                        <i class="bi bi-check-lg"></i> Approuver
                                                    </button>
                                                    <button type="submit" name="action" value="rejected" class="btn btn-danger btn-sm">
                                                        <i class="bi bi-x-lg"></i> Refuser
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="bi bi-check-circle-fill text-success" style="font-size: 3rem;"></i>
                        <h4 class="text-muted mt-3">Aucun compte en attente</h4>
                        <p class="text-muted">Toutes les demandes ont été traitées.</p>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('button[value="rejected"]').forEach(button => {
            button.addEventListener('click', function(e) {
                if (!confirm('Êtes-vous sûr de vouloir refuser ce compte ?')) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>