<?php
include("./config.php");
requireAdmin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_STRING);
$reason = filter_input(INPUT_POST, 'reason', FILTER_SANITIZE_STRING);

if (!$id || !in_array($action, ['approve', 'reject'])) {
    echo json_encode(['success' => false, 'message' => 'Paramètres invalides']);
    exit;
}

try {
    if ($action === 'approve') {
        $stmt = $pdo->prepare("UPDATE transactions SET status = 'completed' WHERE id = :id");
        $stmt->execute([':id' => $id]);
        
        // Récupérer les infos de la transaction pour mise à jour du solde
        $stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $transaction = $stmt->fetch();
        
        if ($transaction) {
            // Mettre à jour le solde du compte
            if ($transaction['transaction_type'] === 'deposit') {
                $stmt = $pdo->prepare("UPDATE accounts SET balance = balance + :amount WHERE id = :account_id");
            } else {
                $stmt = $pdo->prepare("UPDATE accounts SET balance = balance - :amount WHERE id = :account_id");
            }
            $stmt->execute([
                ':amount' => $transaction['amount'],
                ':account_id' => $transaction['account_id']
            ]);
        }
        
        echo json_encode(['success' => true, 'message' => 'Transaction approuvée']);
        
    } else { // reject
        $stmt = $pdo->prepare("UPDATE transactions SET status = 'failed', description = CONCAT(description, ' - Rejetée: ', :reason) WHERE id = :id");
        $stmt->execute([
            ':id' => $id,
            ':reason' => $reason
        ]);
        
        echo json_encode(['success' => true, 'message' => 'Transaction rejetée']);
    }
    
} catch (PDOException $e) {
    error_log("Transaction approval error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erreur base de données']);
}
?>