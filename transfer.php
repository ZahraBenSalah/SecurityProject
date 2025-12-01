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
    
    // Récupérer les bénéficiaires
    $stmt = $pdo->prepare("SELECT * FROM beneficiaries WHERE user_id = :user_id AND is_active = TRUE");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $beneficiaries = $stmt->fetchAll();
    
} catch (PDOException $e) {
    die("Erreur de base de données");
}

$error = null;
$success = null;

// Traitement du virement
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['amount'])) {
    $amount = floatval($_POST['amount']);
    $beneficiary_id = $_POST['beneficiary_id'] ?? null;
    $description = trim($_POST['description'] ?? 'Virement');
    
    // Validation
    if ($amount <= 0) {
        $error = "Le montant doit être supérieur à 0";
    } elseif ($amount > $account['balance']) {
        $error = "Solde insuffisant. Votre solde actuel est de " . number_format($account['balance'], 2, ',', ' ') . " MAD";
    } elseif ($amount > 10000) {
        $error = "Le montant maximum par virement est de 10,000 MAD";
    } elseif (!$beneficiary_id) {
        $error = "Veuillez sélectionner un bénéficiaire";
    } else {
        try {
            // Récupérer les infos du bénéficiaire
            $stmt = $pdo->prepare("SELECT * FROM beneficiaries WHERE id = :id AND user_id = :user_id");
            $stmt->execute([
                ':id' => $beneficiary_id,
                ':user_id' => $_SESSION['user_id']
            ]);
            $beneficiary = $stmt->fetch();
            
            if (!$beneficiary) {
                $error = "Bénéficiaire non trouvé";
            } else {
                $pdo->beginTransaction();
                
                // Débiter le compte source
                $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - :amount WHERE id = :account_id");
                $stmt->execute([
                    ':amount' => $amount,
                    ':account_id' => $account['id']
                ]);
                
                // Enregistrer la transaction de débit
                $reference = 'TRF' . date('YmdHis') . rand(100, 999);
                $stmt = $pdo->prepare("
                    INSERT INTO transactions (account_id, beneficiary_id, transaction_type, amount, description, status, reference, receiver_account, receiver_name)
                    VALUES (:account_id, :beneficiary_id, 'transfer', :amount, :description, 'completed', :reference, :receiver_account, :receiver_name)
                ");
                
                $stmt->execute([
                    ':account_id' => $account['id'],
                    ':beneficiary_id' => $beneficiary_id,
                    ':amount' => $amount,
                    ':description' => $description,
                    ':reference' => $reference,
                    ':receiver_account' => $beneficiary['beneficiary_account_number'],
                    ':receiver_name' => $beneficiary['beneficiary_name']
                ]);
                
                // Journaliser l'action
                logAction($_SESSION['user_id'], 'TRANSFER', 
                    "Virement de " . $amount . " MAD vers " . $beneficiary['beneficiary_name'] . 
                    " (" . $beneficiary['beneficiary_account_number'] . ")"
                );
                
                $pdo->commit();
                
                $success = "Virement effectué avec succès! " . 
                          number_format($amount, 2, ',', ' ') . " MAD ont été transférés à " . 
                          $beneficiary['beneficiary_name'] . ". Référence: " . $reference;
            }
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Erreur lors du virement: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Virement Bancaire | Client</title>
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
        .transfer-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        .beneficiary-card {
            border-left: 4px solid #007bff;
            transition: all 0.3s;
        }
        .beneficiary-card:hover {
            transform: translateX(5px);
            background-color: #f8f9fa;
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
                <a class="nav-link text-white" href="beneficiaries.php">
                    <i class="bi bi-people"></i> Bénéficiaires
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-md-8">
                <div class="card transfer-card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="bi bi-arrow-left-right"></i> Effectuer un Virement</h4>
                    </div>
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="bi bi-exclamation-triangle"></i> <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="bi bi-check-circle"></i> <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <!-- Informations du compte -->
                        <div class="card bg-light mb-4">
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <small class="text-muted">Solde Actuel</small>
                                        <h5 class="mb-0 text-success"><?php echo number_format($account['balance'], 2, ',', ' '); ?> MAD</h5>
                                    </div>
                                    <div class="col-4">
                                        <small class="text-muted">Numéro de Compte</small>
                                        <h6 class="mb-0"><?php echo $account['account_number']; ?></h6>
                                    </div>
                                    <div class="col-4">
                                        <small class="text-muted">Bénéficiaires</small>
                                        <h6 class="mb-0"><?php echo count($beneficiaries); ?></h6>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Formulaire de virement -->
                        <form method="POST" action="transfer.php">
                            <div class="mb-3">
                                <label for="beneficiary_id" class="form-label fw-semibold">
                                    <i class="bi bi-person"></i> Bénéficiaire
                                </label>
                                <select class="form-select" id="beneficiary_id" name="beneficiary_id" required>
                                    <option value="">Sélectionner un bénéficiaire</option>
                                    <?php foreach ($beneficiaries as $beneficiary): ?>
                                    <option value="<?php echo $beneficiary['id']; ?>">
                                        <?php echo htmlspecialchars($beneficiary['beneficiary_name']); ?> 
                                        - <?php echo htmlspecialchars($beneficiary['beneficiary_account_number']); ?>
                                        (<?php echo htmlspecialchars($beneficiary['bank_name']); ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (empty($beneficiaries)): ?>
                                    <div class="form-text text-warning">
                                        <i class="bi bi-exclamation-triangle"></i> 
                                        Aucun bénéficiaire configuré. 
                                        <a href="beneficiaries.php" class="text-decoration-none">Ajouter un bénéficiaire</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="mb-3">
                                <label for="amount" class="form-label fw-semibold">
                                    <i class="bi bi-currency-exchange"></i> Montant du Virement (MAD)
                                </label>
                                <input type="number" 
                                       class="form-control form-control-lg" 
                                       id="amount" 
                                       name="amount" 
                                       min="1" 
                                       max="10000" 
                                       step="0.01" 
                                       placeholder="0.00" 
                                       required>
                                <div class="form-text">
                                    Montant maximum: 10,000 MAD par virement
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="description" class="form-label fw-semibold">
                                    <i class="bi bi-chat-text"></i> Libellé du virement
                                </label>
                                <input type="text" 
                                       class="form-control" 
                                       id="description" 
                                       name="description" 
                                       placeholder="Ex: Remboursement prêt" 
                                       maxlength="100">
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary btn-lg py-3 fw-bold" 
                                        <?php echo empty($beneficiaries) ? 'disabled' : ''; ?>>
                                    <i class="bi bi-send"></i> Effectuer le Virement
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <!-- Liste des bénéficiaires -->
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h6 class="mb-0"><i class="bi bi-people"></i> Mes Bénéficiaires</h6>
                    </div>
                    <div class="card-body">
                        <?php if (empty($beneficiaries)): ?>
                            <p class="text-muted text-center">Aucun bénéficiaire</p>
                            <div class="d-grid">
                                <a href="beneficiaries.php" class="btn btn-outline-success btn-sm">
                                    <i class="bi bi-person-plus"></i> Ajouter un bénéficiaire
                                </a>
                            </div>
                        <?php else: ?>
                            <?php foreach ($beneficiaries as $beneficiary): ?>
                            <div class="card beneficiary-card mb-2">
                                <div class="card-body py-2">
                                    <h6 class="card-title mb-1"><?php echo htmlspecialchars($beneficiary['beneficiary_name']); ?></h6>
                                    <p class="card-text mb-1 small">
                                        <strong>Compte:</strong> <?php echo htmlspecialchars($beneficiary['beneficiary_account_number']); ?>
                                    </p>
                                    <p class="card-text mb-0 small text-muted">
                                        <strong>Banque:</strong> <?php echo htmlspecialchars($beneficiary['bank_name']); ?>
                                    </p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <div class="mt-3">
                                <a href="beneficiaries.php" class="btn btn-outline-primary btn-sm w-100">
                                    <i class="bi bi-gear"></i> Gérer les bénéficiaires
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Informations importantes -->
                <div class="card mt-4 bg-warning text-dark">
                    <div class="card-body">
                        <h6><i class="bi bi-exclamation-triangle"></i> Important</h6>
                        <ul class="small mb-0">
                            <li>Vérifiez bien les coordonnées du bénéficiaire</li>
                            <li>Les virements sont irréversibles</li>
                            <li>Traitement instantané pendant les heures d'ouverture</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Validation en temps réel
        document.getElementById('amount').addEventListener('input', function() {
            const amount = parseFloat(this.value) || 0;
            const balance = <?php echo $account['balance']; ?>;
            const maxAmount = 10000;
            
            if (amount > balance) {
                this.setCustomValidity('Solde insuffisant');
            } else if (amount > maxAmount) {
                this.setCustomValidity('Montant maximum dépassé');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>