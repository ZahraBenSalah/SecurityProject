<?php
include("./config.php");
requireClient();

$error = null;
$success = null;

// Traitement de l'ajout de bénéficiaire
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_beneficiary'])) {
    $beneficiary_name = trim($_POST['beneficiary_name']);
    $beneficiary_account_number = trim($_POST['beneficiary_account_number']);
    $bank_name = trim($_POST['bank_name']);
    $beneficiary_type = $_POST['beneficiary_type'];
    
    // Validation
    if (empty($beneficiary_name) || empty($beneficiary_account_number) || empty($bank_name)) {
        $error = "Tous les champs obligatoires doivent être remplis";
    } else {
        try {
            // Vérifier si le bénéficiaire existe déjà
            $stmt = $pdo->prepare("
                SELECT id FROM beneficiaries 
                WHERE user_id = :user_id AND beneficiary_account_number = :account_number
            ");
            $stmt->execute([
                ':user_id' => $_SESSION['user_id'],
                ':account_number' => $beneficiary_account_number
            ]);
            
            if ($stmt->rowCount() > 0) {
                $error = "Ce bénéficiaire existe déjà dans votre liste";
            } else {
                // Ajouter le bénéficiaire
                $stmt = $pdo->prepare("
                    INSERT INTO beneficiaries (user_id, beneficiary_name, beneficiary_account_number, bank_name, beneficiary_type, is_active)
                    VALUES (:user_id, :beneficiary_name, :beneficiary_account_number, :bank_name, :beneficiary_type, TRUE)
                ");
                
                $stmt->execute([
                    ':user_id' => $_SESSION['user_id'],
                    ':beneficiary_name' => $beneficiary_name,
                    ':beneficiary_account_number' => $beneficiary_account_number,
                    ':bank_name' => $bank_name,
                    ':beneficiary_type' => $beneficiary_type
                ]);
                
                $success = "Bénéficiaire ajouté avec succès!";
            }
            
        } catch (PDOException $e) {
            $error = "Erreur lors de l'ajout: " . $e->getMessage();
        }
    }
}

// Traitement de la suppression
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_beneficiary'])) {
    $beneficiary_id = intval($_POST['beneficiary_id']);
    
    try {
        // Vérifier que le bénéficiaire appartient bien à l'utilisateur
        $stmt = $pdo->prepare("SELECT id FROM beneficiaries WHERE id = :id AND user_id = :user_id");
        $stmt->execute([
            ':id' => $beneficiary_id,
            ':user_id' => $_SESSION['user_id']
        ]);
        
        if ($stmt->rowCount() > 0) {
            // Désactiver le bénéficiaire (soft delete)
            $stmt = $pdo->prepare("UPDATE beneficiaries SET is_active = FALSE WHERE id = :id");
            $stmt->execute([':id' => $beneficiary_id]);
            
            $success = "Bénéficiaire supprimé avec succès!";
        } else {
            $error = "Bénéficiaire non trouvé";
        }
        
    } catch (PDOException $e) {
        $error = "Erreur lors de la suppression: " . $e->getMessage();
    }
}

// Récupérer les bénéficiaires actifs
try {
    $stmt = $pdo->prepare("
        SELECT * FROM beneficiaries 
        WHERE user_id = :user_id AND is_active = TRUE 
        ORDER BY beneficiary_name ASC
    ");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $beneficiaries = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $beneficiaries = [];
    error_log("Error fetching beneficiaries: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Gestion des Bénéficiaires | Client</title>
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
        .beneficiary-card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .beneficiary-card:hover {
            transform: translateY(-2px);
        }
        .add-beneficiary-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px dashed #dee2e6;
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
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="h3 mb-1"><i class="bi bi-people"></i> Gestion des Bénéficiaires</h2>
                        <p class="text-muted mb-0">Ajoutez et gérez vos bénéficiaires de virement</p>
                    </div>
                    <span class="badge bg-success fs-6"><?php echo count($beneficiaries); ?> bénéficiaires</span>
                </div>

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

                <div class="row">
                    <!-- Formulaire d'ajout -->
                    <div class="col-md-5 mb-4">
                        <div class="card add-beneficiary-card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="bi bi-person-plus"></i> Ajouter un Bénéficiaire</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="beneficiaries.php">
                                    <div class="mb-3">
                                        <label for="beneficiary_name" class="form-label fw-semibold">Nom du Bénéficiaire *</label>
                                        <input type="text" 
                                               class="form-control" 
                                               id="beneficiary_name" 
                                               name="beneficiary_name" 
                                               placeholder="Ex: Mohamed Ali" 
                                               required
                                               maxlength="100">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="beneficiary_account_number" class="form-label fw-semibold">Numéro de Compte *</label>
                                        <input type="text" 
                                               class="form-control" 
                                               id="beneficiary_account_number" 
                                               name="beneficiary_account_number" 
                                               placeholder="Ex: MA123456789012345678901234" 
                                               required
                                               maxlength="30">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="bank_name" class="form-label fw-semibold">Nom de la Banque *</label>
                                        <input type="text" 
                                               class="form-control" 
                                               id="bank_name" 
                                               name="bank_name" 
                                               placeholder="Ex: Bank Al-Maghrib" 
                                               required
                                               maxlength="100">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="beneficiary_type" class="form-label fw-semibold">Type de Bénéficiaire</label>
                                        <select class="form-select" id="beneficiary_type" name="beneficiary_type">
                                            <option value="same_bank">Même Banque</option>
                                            <option value="national">Banque Nationale</option>
                                            <option value="international">Banque Internationale</option>
                                        </select>
                                    </div>
                                    
                                    <div class="d-grid">
                                        <button type="submit" name="add_beneficiary" class="btn btn-success">
                                            <i class="bi bi-plus-circle"></i> Ajouter le Bénéficiaire
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Informations -->
                        <div class="card mt-4 bg-light">
                            <div class="card-body">
                                <h6><i class="bi bi-info-circle"></i> Informations</h6>
                                <ul class="small mb-0">
                                    <li>Vous pouvez ajouter jusqu'à 20 bénéficiaires</li>
                                    <li>Vérifiez attentivement les numéros de compte</li>
                                    <li>Les bénéficiaires sont disponibles immédiatement</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Liste des bénéficiaires -->
                    <div class="col-md-7">
                        <div class="card">
                            <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="bi bi-people-fill"></i> Mes Bénéficiaires</h5>
                                <span class="badge bg-light text-dark"><?php echo count($beneficiaries); ?></span>
                            </div>
                            <div class="card-body">
                                <?php if (empty($beneficiaries)): ?>
                                    <div class="text-center py-5">
                                        <i class="bi bi-people text-muted" style="font-size: 3rem;"></i>
                                        <h4 class="text-muted mt-3">Aucun bénéficiaire</h4>
                                        <p class="text-muted">Ajoutez votre premier bénéficiaire pour effectuer des virements.</p>
                                    </div>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach ($beneficiaries as $beneficiary): 
                                            $type_badges = [
                                                'same_bank' => ['bg-primary', 'Même Banque'],
                                                'national' => ['bg-warning text-dark', 'Nationale'],
                                                'international' => ['bg-info', 'Internationale']
                                            ];
                                            $badge_class = $type_badges[$beneficiary['beneficiary_type']][0] ?? 'bg-secondary';
                                            $badge_text = $type_badges[$beneficiary['beneficiary_type']][1] ?? 'Inconnu';
                                        ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="card beneficiary-card h-100">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="card-title mb-0"><?php echo htmlspecialchars($beneficiary['beneficiary_name']); ?></h6>
                                                        <span class="badge <?php echo $badge_class; ?> small"><?php echo $badge_text; ?></span>
                                                    </div>
                                                    <p class="card-text small mb-1">
                                                        <strong>Compte:</strong> <?php echo htmlspecialchars($beneficiary['beneficiary_account_number']); ?>
                                                    </p>
                                                    <p class="card-text small mb-3">
                                                        <strong>Banque:</strong> <?php echo htmlspecialchars($beneficiary['bank_name']); ?>
                                                    </p>
                                                    <div class="d-flex justify-content-between">
                                                        <a href="transfer.php" class="btn btn-sm btn-outline-primary">
                                                            <i class="bi bi-send"></i> Virement
                                                        </a>
                                                        <form method="POST" action="beneficiaries.php" class="d-inline">
                                                            <input type="hidden" name="beneficiary_id" value="<?php echo $beneficiary['id']; ?>">
                                                            <button type="submit" name="delete_beneficiary" class="btn btn-sm btn-outline-danger" 
                                                                    onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce bénéficiaire ?')">
                                                                <i class="bi bi-trash"></i> Supprimer
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Statistiques -->
                        <div class="card mt-4">
                            <div class="card-body">
                                <h6 class="card-title">Statistiques des Bénéficiaires</h6>
                                <div class="row text-center">
                                    <div class="col-4">
                                        <h4 class="text-primary"><?php echo count($beneficiaries); ?></h4>
                                        <small class="text-muted">Total</small>
                                    </div>
                                    <div class="col-4">
                                        <h4 class="text-success"><?php echo count(array_filter($beneficiaries, fn($b) => $b['beneficiary_type'] === 'same_bank')); ?></h4>
                                        <small class="text-muted">Même Banque</small>
                                    </div>
                                    <div class="col-4">
                                        <h4 class="text-warning"><?php echo count(array_filter($beneficiaries, fn($b) => $b['beneficiary_type'] === 'national')); ?></h4>
                                        <small class="text-muted">Nationale</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>