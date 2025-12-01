<?php 
include("./config.php");

// Vérifier si l'utilisateur est déjà connecté
if (isset($_SESSION['user_id']) && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    if (isAdmin()) {
        header("Location: admin_dashboard.php");
        exit();
    } else if (isClient()) {
        header("Location: dashboard.php");
        exit();
    }
    session_destroy();
}

$error = null;
$success = null;

// FONCTIONS SPÉCIFIQUES AU LOGIN (uniques à ce fichier)
function login_checkAttempts($pdo, $username) {
    $stmt = $pdo->prepare("
        SELECT attempts, last_attempt 
        FROM login_attempts 
        WHERE username = :username 
        AND last_attempt > DATE_SUB(NOW(), INTERVAL " . LOGIN_TIMEOUT . " SECOND)
    ");
    $stmt->execute([':username' => $username]);
    $attempt = $stmt->fetch();
    
    if ($attempt && $attempt['attempts'] >= MAX_LOGIN_ATTEMPTS) {
        return false;
    }
    return true;
}

function login_recordAttempt($pdo, $username, $success) {
    if ($success) {
        $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE username = :username");
        $stmt->execute([':username' => $username]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO login_attempts (username, attempts, last_attempt, ip_address) 
                              VALUES (:username, 1, NOW(), :ip)
                              ON DUPLICATE KEY UPDATE 
                              attempts = attempts + 1, 
                              last_attempt = NOW(),
                              ip_address = :ip");
        $stmt->execute([
            ':username' => $username,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
        ]);
    }
}

function login_handleSuccess($pdo, $user, $username) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = $user['username'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['logged_in'] = true;
    $_SESSION['login_time'] = time();
    
    // Mettre à jour la dernière connexion
    $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
    $updateStmt->execute([':id' => $user['id']]);
    
    // Journaliser la connexion
    $logStmt = $pdo->prepare("INSERT INTO login_logs (user_id, ip_address, user_agent) VALUES (:user_id, :ip, :ua)");
    $logStmt->execute([
        ':user_id' => $user['id'],
        ':ip' => $_SERVER['REMOTE_ADDR'],
        ':ua' => $_SERVER['HTTP_USER_AGENT']
    ]);
    
    login_recordAttempt($pdo, $username, true);
    
    // Redirection selon le rôle
    if ($user['role'] === 'admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit();
}

// Traitement du formulaire de connexion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['username']) && isset($_POST['password'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    
    // Vérifier les tentatives de connexion
    if (!login_checkAttempts($pdo, $username)) {
        $error = "Trop de tentatives de connexion. Veuillez réessayer dans 15 minutes.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username AND active = 1");
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (password_verify($password, $user['password'])) {
                    // Vérifier si le mot de passe doit être réhaché
                    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $updateStmt = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
                        $updateStmt->execute([':password' => $newHash, ':id' => $user['id']]);
                    }
                    
                    login_handleSuccess($pdo, $user, $username);
                    
                } else {
                    login_recordAttempt($pdo, $username, false);
                    $error = "Identifiant ou mot de passe incorrect";
                }
            } else {
                login_recordAttempt($pdo, $username, false);
                $error = "Identifiant ou mot de passe incorrect";
            }
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            $error = "Erreur de connexion. Veuillez réessayer.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion | Système Bancaire</title>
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
        .login-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.2);
            max-width: 450px;
            width: 100%;
        }
        .admin-badge {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.8em;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="text-center mb-4">
            <h2 class="fw-bold text-primary">Connexion Sécurisée</h2>
            <div class="admin-badge mt-2">
                <i class="bi bi-shield-check"></i>
                Accès Administrateur & Client
            </div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" id="loginForm">
            <div class="mb-3">
                <label for="username" class="form-label fw-semibold">
                    <i class="bi bi-person"></i> Nom d'utilisateur
                </label>
                <input type="text" class="form-control form-control-lg" id="username" name="username" 
                       placeholder="Votre nom d'utilisateur" required autocomplete="username">
            </div>
            
            <div class="mb-3">
                <label for="password" class="form-label fw-semibold d-flex justify-content-between">
                    <span><i class="bi bi-lock"></i> Mot de passe</span>
                    <a href="forgot_password.php" class="text-decoration-none" style="font-size: 0.9em;">
                        Mot de passe oublié?
                    </a>
                </label>
                <div class="input-group">
                    <input type="password" class="form-control form-control-lg" id="password" name="password" 
                           placeholder="Votre mot de passe" required autocomplete="current-password">
                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                <label class="form-check-label" for="remember">Rester connecté</label>
            </div>
            
            <button type="submit" class="btn btn-primary btn-lg w-100 py-2 fw-semibold">
                <i class="bi bi-box-arrow-in-right"></i> Se connecter
            </button>
        </form>

        <div class="text-center mt-4">
            <p class="mb-0">Pas encore de compte? 
                <a href="register.php" class="text-decoration-none fw-semibold">Créer un compte client</a>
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

        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
</body>
</html>