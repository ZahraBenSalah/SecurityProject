<?php
// config.php
session_start();

// Configuration de la base de données
$host = '127.0.0.1';
$port = 3324;
$db   = 'bank_system';
$user = 'root';
$pass = '123';
$dsn  = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die("<div style='text-align: center; padding: 20px; font-family: Arial; background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; border-radius: 5px; margin: 20px;'>
            <h2>🚫 Erreur de Connexion Base de Données</h2>
            <p>Impossible de se connecter au système. Veuillez vérifier :</p>
            <ul style='text-align: left; display: inline-block;'>
                <li>Que le serveur MySQL est démarré</li>
                <li>Que les paramètres de connexion sont corrects</li>
                <li>Que la base de données 'bank_system' existe</li>
            </ul>
            <p><small>Détails techniques: " . $e->getMessage() . "</small></p>
         </div>");
}

// Configuration de sécurité
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_TIMEOUT', 900);
define('SESSION_TIMEOUT', 1800);
define('TRANSFER_APPROVAL_LIMIT', 5000);

// Configuration email
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your-email@gmail.com');
define('SMTP_PASS', 'your-app-password');

// Configuration de l'application
define('APP_NAME', 'Système Bancaire');
define('APP_VERSION', '1.0');
define('CURRENCY', 'MAD');
define('COUNTRY', 'Maroc');

// Configuration du temps
date_default_timezone_set('Africa/Casablanca');

// =============================================
// FONCTIONS GLOBALES SANS CONFLITS
// =============================================

/**
 * Vérifie si l'utilisateur connecté est un administrateur
 */
function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * Vérifie si l'utilisateur connecté est un client
 */
function isClient() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'client';
}

/**
 * Redirige vers la page de login si l'utilisateur n'est pas connecté
 */
function requireAuth() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        if (basename($_SERVER['PHP_SELF']) !== 'login.php') {
            header("Location: login.php");
            exit();
        }
    }
}

/**
 * Redirige vers le dashboard admin si l'utilisateur n'est pas admin
 */
function requireAdmin() {
    requireAuth();
    if (!isAdmin()) {
        $current_page = basename($_SERVER['PHP_SELF']);
        if ($current_page !== 'dashboard.php' && $current_page !== 'login.php') {
            if (isClient()) {
                header("Location: dashboard.php");
            } else {
                header("Location: login.php");
            }
            exit();
        }
    }
}

/**
 * Redirige vers le dashboard client si l'utilisateur n'est pas client
 */
function requireClient() {
    requireAuth();
    if (!isClient()) {
        $current_page = basename($_SERVER['PHP_SELF']);
        if ($current_page !== 'admin_dashboard.php' && $current_page !== 'login.php') {
            if (isAdmin()) {
                header("Location: admin_dashboard.php");
            } else {
                header("Location: login.php");
            }
            exit();
        }
    }
}

/**
 * Vérifie si un compte client est approuvé
 */
function isAccountApproved($user_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT approved FROM accounts WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $user_id]);
        $account = $stmt->fetch();
        return $account && $account['approved'] == 1;
    } catch (PDOException $e) {
        error_log("Account approval check error: " . $e->getMessage());
        return false;
    }
}

/**
 * Génère un token CSRF
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valide un token CSRF
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Nettoie les données utilisateur
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Formate un montant en MAD
 */
function formatAmount($amount) {
    return number_format($amount, 2, ',', ' ') . ' MAD';
}

/**
 * Journalise une action
 */
function logAction($user_id, $action, $details = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (user_id, action_type, ip_address, user_agent, details) 
            VALUES (:user_id, :action, :ip, :ua, :details)
        ");
        $stmt->execute([
            ':user_id' => $user_id,
            ':action' => $action,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown',
            ':ua' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            ':details' => $details
        ]);
    } catch (PDOException $e) {
        error_log("Audit log error: " . $e->getMessage());
    }
}

/**
 * Vérifie si la session a expiré
 */
function checkSessionTimeout() {
    if (isset($_SESSION['processing_timeout'])) {
        return;
    }
    
    if (isset($_SESSION['login_time'])) {
        $session_lifetime = time() - $_SESSION['login_time'];
        if ($session_lifetime > SESSION_TIMEOUT) {
            $_SESSION['processing_timeout'] = true;
            session_destroy();
            if (basename($_SERVER['PHP_SELF']) !== 'login.php') {
                header("Location: login.php?error=session_expired");
                exit();
            }
        } else {
            if ($session_lifetime > 300) {
                $_SESSION['login_time'] = time();
            }
        }
    }
}

// Vérifier le timeout de session pour les utilisateurs connectés
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    checkSessionTimeout();
}

// Générer un token CSRF pour les formulaires
if (empty($_SESSION['csrf_token'])) {
    generateCSRFToken();
}
function validate_transaction_input($data) {
  $errors = [];
  
  // Description
  if (empty($data['description'])) {
      $errors[] = "La description est obligatoire";
  } else {
      $data['description'] = sanitize_description($data['description']);
      if (strlen($data['description']) < 2) {
          $errors[] = "La description doit contenir au moins 2 caractères";
      }
      if (strlen($data['description']) > 255) {
          $errors[] = "La description ne peut pas dépasser 255 caractères";
      }
      
      // Vérifier la présence de XSS même après nettoyage
      if (contains_xss($data['description'])) {
          $errors[] = "La description contient des caractères non autorisés";
          // Logger la tentative d'attaque
          error_log("Tentative XSS détectée: " . $data['description']);
      }
  }
  
  // Montant
  if (!isset($data['amount']) || !is_numeric($data['amount']) || $data['amount'] <= 0) {
      $errors[] = "Le montant doit être un nombre positif";
  }
  
  // Type de transaction
  $allowed_types = ['deposit', 'transfer', 'withdrawal'];
  if (!in_array($data['transaction_type'], $allowed_types)) {
      $errors[] = "Type de transaction invalide";
  }
  
  return [
      'valid' => empty($errors),
      'errors' => $errors,
      'data' => $data
  ];
}

/**
* Nettoie une description contre XSS
*/
function sanitize_description($description) {
  // Supprimer toutes les balises HTML
  $clean = strip_tags($description);
  
  // Échapper les caractères spéciaux
  $clean = htmlspecialchars($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  
  // Supprimer les attributs d'événements
  $clean = preg_replace('/on\w+\s*=\s*["\']?[^"\']*["\']?/i', '', $clean);
  
  // Supprimer les protocoles dangereux
  $clean = preg_replace('/(javascript|vbscript|data):/i', '', $clean);
  
  // Limiter la longueur
  $clean = substr($clean, 0, 255);
  
  return trim($clean);
}

/**
* Détecte les tentatives XSS
*/
function contains_xss($input) {
  $xss_patterns = [
      '/<script/i',
      '/<\/script>/i',
      '/javascript:/i',
      '/on\w+\s*=/i',
      '/<iframe/i',
      '/<object/i',
      '/<embed/i',
      '/<applet/i',
      '/<meta/i',
      '/<link/i',
      '/data:/i',
      '/vbscript:/i'
  ];
  
  foreach ($xss_patterns as $pattern) {
      if (preg_match($pattern, $input)) {
          return true;
      }
  }
  
  return false;
}

/**
* Nettoie les données existantes en base (à exécuter une fois)
*/
function cleanup_existing_xss_data() {
  global $pdo;
  
  try {
      // Récupérer toutes les transactions avec description
      $stmt = $pdo->query("SELECT id, description FROM transactions WHERE description IS NOT NULL");
      $transactions = $stmt->fetchAll();
      
      $updated = 0;
      foreach ($transactions as $transaction) {
          $clean_description = sanitize_description($transaction['description']);
          
          // Si la description a changé après nettoyage, mettre à jour
          if ($clean_description !== $transaction['description']) {
              $update_stmt = $pdo->prepare("UPDATE transactions SET description = :description WHERE id = :id");
              $update_stmt->execute([
                  ':description' => $clean_description,
                  ':id' => $transaction['id']
              ]);
              $updated++;
          }
      }
      
      return $updated;
      
  } catch (PDOException $e) {
      error_log("Erreur nettoyage XSS: " . $e->getMessage());
      return 0;
  }
}


// Headers de sécurité
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('X-Powered-By: Our Banking System');

// Augmenter la limite de mémoire
ini_set('memory_limit', '256M');
?>