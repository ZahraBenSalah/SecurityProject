<?php
include("./config.php");

// Rediriger si déjà connecté
if (isset($_SESSION['user_id']) && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    if (isAdmin()) {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit();
}

$error = null;
$success = null;
$form_data = [];

// FONCTIONS SPÉCIFIQUES À L'INSCRIPTION (uniques à ce fichier)
function register_generateAccountNumber($pdo) {
    do {
        $account_number = 'MA' . date('Ymd') . sprintf('%06d', mt_rand(1, 999999));
        $stmt = $pdo->prepare("SELECT id FROM accounts WHERE account_number = :account_number");
        $stmt->execute([':account_number' => $account_number]);
    } while ($stmt->rowCount() > 0);
    
    return $account_number;
}

function register_validatePassword($password) {
    $errors = [];
    
    if (strlen($password) < 8) {
        $errors[] = "Le mot de passe doit contenir au moins 8 caractères";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = "Le mot de passe doit contenir au moins une majuscule";
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = "Le mot de passe doit contenir au moins une minuscule";
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = "Le mot de passe doit contenir au moins un chiffre";
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = "Le mot de passe doit contenir au moins un caractère spécial";
    }
    
    return $errors;
}

// Traitement du formulaire d'inscription
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Récupérer et nettoyer les données
    $form_data = [
        'username' => trim($_POST['username'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'date_of_birth' => $_POST['date_of_birth'] ?? '',
        'address' => trim($_POST['address'] ?? ''),
        'city' => trim($_POST['city'] ?? ''),
        'country' => trim($_POST['country'] ?? 'Tunisie'),
        'postal_code' => trim($_POST['postal_code'] ?? '')
    ];
    
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    try {
        // Validation des champs requis
        $required_fields = ['username', 'email', 'phone', 'first_name', 'last_name', 'date_of_birth'];
        foreach ($required_fields as $field) {
            if (empty($form_data[$field])) {
                $error = "Tous les champs obligatoires doivent être remplis";
                break;
            }
        }
        
        if (!$error) {
            // Validation de l'email
            if (!filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) {
                $error = "Adresse email invalide";
            }
            // Validation du téléphone (format marocain simplifié)
            elseif (!preg_match('/^(?:\+216|00216)?[24579][0-9]{7}$/', $form_data['phone'])) {
              $error = "Numéro de téléphone tunisien invalide (ex: +21612345678 ou 51234567)";
          }
          
            // Validation de la date de naissance
            elseif (strtotime($form_data['date_of_birth']) > strtotime('-18 years')) {
                $error = "Vous devez avoir au moins 18 ans pour créer un compte";
            }
            // Validation du mot de passe
            elseif ($password !== $confirm_password) {
                $error = "Les mots de passe ne correspondent pas";
            }
            else {
                $password_errors = register_validatePassword($password);
                if (!empty($password_errors)) {
                    $error = implode("<br>", $password_errors);
                }
            }
        }
        
        if (!$error) {
            // Vérifier si l'username ou l'email existe déjà
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username OR email = :email");
            $stmt->execute([
                ':username' => $form_data['username'],
                ':email' => $form_data['email']
            ]);
            
            if ($stmt->rowCount() > 0) {
                $error = "Un utilisateur avec ce nom d'utilisateur ou cette adresse email existe déjà";
            } else {
                // Commencer la transaction
                $pdo->beginTransaction();
                
                try {
                    // Hasher le mot de passe
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Insérer l'utilisateur (toujours en tant que client)
                    $stmt = $pdo->prepare("INSERT INTO users (username, email, password, phone, first_name, last_name, date_of_birth, address, city, country, postal_code, role) 
                                          VALUES (:username, :email, :password, :phone, :first_name, :last_name, :date_of_birth, :address, :city, :country, :postal_code, 'client')");
                    
                    $stmt->execute([
                        ':username' => $form_data['username'],
                        ':email' => $form_data['email'],
                        ':password' => $hashed_password,
                        ':phone' => $form_data['phone'],
                        ':first_name' => $form_data['first_name'],
                        ':last_name' => $form_data['last_name'],
                        ':date_of_birth' => $form_data['date_of_birth'],
                        ':address' => $form_data['address'],
                        ':city' => $form_data['city'],
                        ':country' => $form_data['country'],
                        ':postal_code' => $form_data['postal_code']
                    ]);
                    
                    $user_id = $pdo->lastInsertId();
                    
                    // Créer le compte bancaire (non approuvé par défaut)
                    $account_number = register_generateAccountNumber($pdo);
                    $stmt = $pdo->prepare("INSERT INTO accounts (user_id, account_number, account_type, balance, currency, approved) 
                                          VALUES (:user_id, :account_number, 'current', 0.00, 'MAD', FALSE)");
                    $stmt->execute([
                        ':user_id' => $user_id,
                        ':account_number' => $account_number
                    ]);
                    
                    // Récupérer l'ID de l'admin (premier admin actif)
                    $admin_stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' AND active = 1 LIMIT 1");
                    $admin_stmt->execute();
                    $admin = $admin_stmt->fetch();
                    
                    if ($admin) {
                        $admin_id = $admin['id'];
                    } else {
                        $admin_id = 1;
                    }
                    
                    // Créer une demande d'approbation
                    $stmt = $pdo->prepare("INSERT INTO account_approvals (user_id, admin_id, status) 
                                          VALUES (:user_id, :admin_id, 'pending')");
                    $stmt->execute([
                        ':user_id' => $user_id,
                        ':admin_id' => $admin_id
                    ]);
                    
                    $pdo->commit();
                    
                    $success = "Compte créé avec succès! Votre numéro de compte est: <strong>$account_number</strong><br>
                               Votre compte est en attente de validation par l'administrateur.";
                    $form_data = [];
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Erreur lors de l'inscription: " . $e->getMessage();
                    error_log("Registration error: " . $e->getMessage());
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Registration error: " . $e->getMessage());
        $error = "Une erreur est survenue lors de l'inscription. Veuillez réessayer.";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Inscription Client | Système Bancaire</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;500;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .register-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.2);
            max-width: 600px;
            width: 100%;
        }
        .pending-badge {
            background: linear-gradient(135deg, #ffc107, #e0a800);
            color: black;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.8em;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .form-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .section-title {
            color: #2a5298;
            border-bottom: 2px solid #2a5298;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="text-center mb-4">
            <h2 class="fw-bold text-primary">Inscription Client</h2>
            <div class="pending-badge mt-2">
                <i class="bi bi-clock"></i>
                Validation Administrateur Requise
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle"></i> <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <i class="bi bi-info-circle"></i> <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" id="registerForm">
            <!-- Informations personnelles -->
            <div class="form-section">
                <h5 class="section-title"><i class="bi bi-person"></i> Informations Personnelles</h5>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="first_name" class="form-label fw-semibold">Prénom *</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" 
                               value="<?php echo htmlspecialchars($form_data['first_name'] ?? ''); ?>" 
                               required autocomplete="given-name">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="last_name" class="form-label fw-semibold">Nom *</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" 
                               value="<?php echo htmlspecialchars($form_data['last_name'] ?? ''); ?>" 
                               required autocomplete="family-name">
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="date_of_birth" class="form-label fw-semibold">Date de Naissance *</label>
                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                           value="<?php echo htmlspecialchars($form_data['date_of_birth'] ?? ''); ?>" 
                           max="<?php echo date('Y-m-d', strtotime('-18 years')); ?>" required>
                    <small class="text-muted">Vous devez avoir au moins 18 ans</small>
                </div>
            </div>

            <!-- Informations de contact -->
            <div class="form-section">
                <h5 class="section-title"><i class="bi bi-geo-alt"></i> Informations de Contact</h5>
                
                <div class="mb-3">
                    <label for="address" class="form-label fw-semibold">Adresse</label>
                    <input type="text" class="form-control" id="address" name="address" 
                           value="<?php echo htmlspecialchars($form_data['address'] ?? ''); ?>" 
                           autocomplete="street-address">
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="city" class="form-label fw-semibold">Ville</label>
                        <input type="text" class="form-control" id="city" name="city" 
                               value="<?php echo htmlspecialchars($form_data['city'] ?? ''); ?>" 
                               autocomplete="address-level2">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="postal_code" class="form-label fw-semibold">Code Postal</label>
                        <input type="text" class="form-control" id="postal_code" name="postal_code" 
                               value="<?php echo htmlspecialchars($form_data['postal_code'] ?? ''); ?>" 
                               autocomplete="postal-code">
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="country" class="form-label fw-semibold">Pays</label>
                    <select class="form-control" id="country" name="country">
                        <option value="Tunisie" <?php echo ($form_data['country'] ?? '') === 'Tunisie' ? 'selected' : ''; ?>>Tunisie</option>
                        <option value="France" <?php echo ($form_data['country'] ?? '') === 'France' ? 'selected' : ''; ?>>France</option>
                        <option value="Autre" <?php echo ($form_data['country'] ?? '') === 'Autre' ? 'selected' : ''; ?>>Autre</option>
                    </select>
                </div>
            </div>

            <!-- Identifiants de connexion -->
            <div class="form-section">
                <h5 class="section-title"><i class="bi bi-shield-lock"></i> Identifiants de Connexion</h5>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="username" class="form-label fw-semibold">Nom d'utilisateur *</label>
                        <input type="text" class="form-control" id="username" name="username" 
                               value="<?php echo htmlspecialchars($form_data['username'] ?? ''); ?>" 
                               required autocomplete="username" minlength="3" maxlength="50">
                        <small class="text-muted">3-50 caractères, lettres et chiffres uniquement</small>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="email" class="form-label fw-semibold">Email *</label>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>" 
                               required autocomplete="email">
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="phone" class="form-label fw-semibold">Téléphone *</label>
                    <input type="tel" class="form-control" id="phone" name="phone" 
                           value="<?php echo htmlspecialchars($form_data['phone'] ?? ''); ?>" 
                           required autocomplete="tel" placeholder="+21661234567 ou 0612345678">
                    <small class="text-muted">Format: +21661234567 ou 0612345678</small>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="password" class="form-label fw-semibold">Mot de passe *</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="password" name="password" 
                                   required autocomplete="new-password" minlength="8">
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div class="password-requirements mt-2">
                            <small class="text-muted">
                                <div>✓ Au moins 8 caractères</div>
                                <div>✓ Une majuscule et une minuscule</div>
                                <div>✓ Un chiffre</div>
                                <div>✓ Un caractère spécial</div>
                            </small>
                        </div>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label for="confirm_password" class="form-label fw-semibold">Confirmer le mot de passe *</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                               required autocomplete="new-password">
                    </div>
                </div>
            </div>

            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="terms" name="terms" required>
                <label class="form-check-label" for="terms">
                    J'accepte les <a href="#" class="text-decoration-none">conditions d'utilisation</a> 
                    et la <a href="#" class="text-decoration-none">politique de confidentialité</a> *
                </label>
            </div>
            
            <button type="submit" class="btn btn-primary btn-lg w-100 py-2 fw-semibold">
                <i class="bi bi-person-plus"></i> Créer mon compte
            </button>
        </form>

        <div class="text-center mt-4">
            <p class="mb-0">Déjà un compte? 
                <a href="login.php" class="text-decoration-none fw-semibold">Se connecter</a>
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        });

        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const requirements = {
                length: password.length >= 8,
                uppercase: /[A-Z]/.test(password),
                lowercase: /[a-z]/.test(password),
                number: /[0-9]/.test(password),
                special: /[^A-Za-z0-9]/.test(password)
            };
            
            const requirementElements = document.querySelectorAll('.password-requirements div');
            requirementElements[0].style.color = requirements.length ? 'green' : 'gray';
            requirementElements[1].style.color = (requirements.uppercase && requirements.lowercase) ? 'green' : 'gray';
            requirementElements[2].style.color = requirements.number ? 'green' : 'gray';
            requirementElements[3].style.color = requirements.special ? 'green' : 'gray';
        });

        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.setCustomValidity("Les mots de passe ne correspondent pas");
            } else {
                this.setCustomValidity("");
            }
        });

        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
</body>
</html>