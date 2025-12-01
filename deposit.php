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
} catch (PDOException $e) {
    die("Erreur de base de données");
}

$error = null;
$success = null;

// Traitement du dépôt
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['amount'])) {
    $amount = floatval($_POST['amount']);
    $description = trim($_POST['description'] ?? 'Dépôt sur compte');
    
    if ($amount <= 0) {
        $error = "Le montant doit être supérieur à 0";
    } elseif ($amount > 100000) {
        $error = "Le montant maximum par dépôt est de 100,000 MAD";
    } else {
        try {
            $pdo->beginTransaction();
            
            // Mettre à jour le solde
            $stmt = $pdo->prepare("UPDATE accounts SET balance = balance + :amount WHERE id = :account_id");
            $stmt->execute([
                ':amount' => $amount,
                ':account_id' => $account['id']
            ]);
            
            // Enregistrer la transaction
            $stmt = $pdo->prepare("
                INSERT INTO transactions (account_id, transaction_type, amount, description, status, reference)
                VALUES (:account_id, 'deposit', :amount, :description, 'completed', :reference)
            ");
            
            $reference = 'DEP' . date('YmdHis') . rand(100, 999);
            $stmt->execute([
                ':account_id' => $account['id'],
                ':amount' => $amount,
                ':description' => $description,
                ':reference' => $reference
            ]);
            
            // Journaliser l'action
            logAction($_SESSION['user_id'], 'DEPOSIT', "Dépôt de " . $amount . " MAD sur le compte " . $account['account_number']);
            
            $pdo->commit();
            
            $success = "Dépôt effectué avec succès! Votre nouveau solde est de " . 
                      number_format($account['balance'] + $amount, 2, ',', ' ') . " MAD";
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Erreur lors du dépôt: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dépôt d'Argent | Client</title>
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
        .deposit-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        .amount-input {
            font-size: 1.5rem;
            font-weight: bold;
            text-align: center;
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
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card deposit-card">
                    <div class="card-header bg-success text-white text-center">
                        <h4 class="mb-0"><i class="bi bi-plus-circle"></i> Dépôt d'Argent</h4>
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
                                    <div class="col-6">
                                        <small class="text-muted">Solde Actuel</small>
                                        <h5 class="mb-0 text-success"><?php echo number_format($account['balance'], 2, ',', ' '); ?> MAD</h5>
                                    </div>
                                    <div class="col-6">
                                        <small class="text-muted">Numéro de Compte</small>
                                        <h6 class="mb-0"><?php echo $account['account_number']; ?></h6>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Formulaire de dépôt -->
                        <form method="POST" action="deposit.php">
                            <div class="mb-3">
                                <label for="amount" class="form-label fw-semibold">
                                    <i class="bi bi-currency-exchange"></i> Montant du Dépôt (MAD)
                                </label>
                                <input type="number" 
                                       class="form-control form-control-lg amount-input" 
                                       id="amount" 
                                       name="amount" 
                                       min="1" 
                                       max="100000" 
                                       step="0.01" 
                                       placeholder="0.00" 
                                       required>
                                <div class="form-text">
                                    Montant maximum: 100,000 MAD par dépôt
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="description" class="form-label fw-semibold">
                                    <i class="bi bi-chat-text"></i> Description (optionnelle)
                                </label>
                                <textarea class="form-control" 
                                          id="description" 
                                          name="description" 
                                          rows="2" 
                                          placeholder="Description du dépôt..."></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-success btn-lg w-100 py-3 fw-bold">
                                <i class="bi bi-check-lg"></i> Confirmer le Dépôt
                            </button>
                        </form>

                        <!-- Montants rapides -->
                        <div class="mt-4">
                            <h6 class="text-muted mb-3">Montants Rapides:</h6>
                            <div class="d-grid gap-2 d-md-flex justify-content-md-between">
                                <button type="button" class="btn btn-outline-primary quick-amount" data-amount="100">100 MAD</button>
                                <button type="button" class="btn btn-outline-primary quick-amount" data-amount="500">500 MAD</button>
                                <button type="button" class="btn btn-outline-primary quick-amount" data-amount="1000">1,000 MAD</button>
                                <button type="button" class="btn btn-outline-primary quick-amount" data-amount="5000">5,000 MAD</button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Informations de sécurité -->
                <div class="card mt-4 bg-light">
                    <div class="card-body">
                        <h6><i class="bi bi-shield-check"></i> Informations Sécurisées</h6>
                        <ul class="small mb-0">
                            <li>Votre dépôt est traité instantanément</li>
                            <li>Toutes les transactions sont cryptées et sécurisées</li>
                            <li>Vous recevrez un reçu électronique de votre dépôt</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Montants rapides
        document.querySelectorAll('.quick-amount').forEach(button => {
            button.addEventListener('click', function() {
                const amount = this.getAttribute('data-amount');
                document.getElementById('amount').value = amount;
            });
        });

        // Formatage automatique de l'input
        document.getElementById('amount').addEventListener('input', function() {
            let value = this.value;
            if (value > 100000) {
                this.value = 100000;
                alert('Le montant maximum est de 100,000 MAD');
            }
        });
    </script>
</body>
</html>