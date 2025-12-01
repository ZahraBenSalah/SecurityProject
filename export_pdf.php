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
    
    // Récupérer TOUTES les transactions (sans pagination)
    $stmt = $pdo->prepare("
        SELECT t.*, b.beneficiary_name, b.beneficiary_account_number, b.bank_name
        FROM transactions t 
        LEFT JOIN beneficiaries b ON t.beneficiary_id = b.id
        WHERE t.account_id = :account_id 
        ORDER BY t.transaction_date DESC
    ");
    $stmt->execute([':account_id' => $account['id']]);
    $transactions = $stmt->fetchAll();
    
    // Récupérer les informations utilisateur
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :user_id");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();
    
} catch (PDOException $e) {
    die("Erreur de base de données: " . $e->getMessage());
}

// Générer le contenu HTML pour le PDF
$html = '
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Historique des Transactions</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 10px; }
        .client-info { margin-bottom: 20px; }
        .table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .table th, .table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .table th { background-color: #f2f2f2; }
        .text-success { color: #28a745; }
        .text-danger { color: #dc3545; }
        .summary { background-color: #f8f9fa; padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .footer { margin-top: 30px; text-align: center; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Historique des Transactions</h1>
        <p>Ma Banque - Extrait de compte</p>
        <p>Généré le: ' . date('d/m/Y à H:i') . '</p>
    </div>
    
    <div class="client-info">
        <h3>Informations Client</h3>
        <p><strong>Nom:</strong> ' . htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) . '</p>
        <p><strong>Email:</strong> ' . htmlspecialchars($user['email']) . '</p>
        <p><strong>Numéro de compte:</strong> ' . htmlspecialchars($account['account_number']) . '</p>
        <p><strong>Solde actuel:</strong> ' . number_format($account['balance'], 2, ',', ' ') . ' MAD</p>
    </div>
    
    <div class="summary">
        <h3>Résumé</h3>
        <p><strong>Total des transactions:</strong> ' . count($transactions) . '</p>
        <p><strong>Période:</strong> Du ' . (count($transactions) > 0 ? date('d/m/Y', strtotime(end($transactions)['transaction_date'])) : 'N/A') . ' au ' . (count($transactions) > 0 ? date('d/m/Y', strtotime($transactions[0]['transaction_date'])) : 'N/A') . '</p>
    </div>';

if (!empty($transactions)) {
    $html .= '
    <table class="table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Description</th>
                <th>Bénéficiaire</th>
                <th>Montant</th>
                <th>Statut</th>
                <th>Référence</th>
            </tr>
        </thead>
        <tbody>';
    
    foreach ($transactions as $transaction) {
        $amount_class = $transaction['transaction_type'] === 'deposit' ? 'text-success' : 'text-danger';
        $amount_sign = $transaction['transaction_type'] === 'deposit' ? '+' : '-';
        
        $type_labels = [
            'deposit' => 'Dépôt',
            'transfer' => 'Virement',
            'withdrawal' => 'Retrait'
        ];
        
        $status_labels = [
            'completed' => 'Terminé',
            'pending' => 'En attente',
            'failed' => 'Échoué'
        ];
        
        $html .= '
            <tr>
                <td>' . date('d/m/Y H:i', strtotime($transaction['transaction_date'])) . '</td>
                <td>' . ($type_labels[$transaction['transaction_type']] ?? $transaction['transaction_type']) . '</td>
                <td>' . htmlspecialchars($transaction['description'] ?: 'N/A') . '</td>
                <td>' . ($transaction['beneficiary_name'] ? htmlspecialchars($transaction['beneficiary_name']) : '-') . '</td>
                <td class="' . $amount_class . '">' . $amount_sign . number_format($transaction['amount'], 2, ',', ' ') . ' MAD</td>
                <td>' . ($status_labels[$transaction['status']] ?? $transaction['status']) . '</td>
                <td>' . $transaction['reference'] . '</td>
            </tr>';
    }
    
    $html .= '
        </tbody>
    </table>';
} else {
    $html .= '<p>Aucune transaction trouvée.</p>';
}

$html .= '
    <div class="footer">
        <p>Document généré automatiquement par le système Ma Banque</p>
        <p>Ce document fait foi et peut être présenté comme justificatif</p>
    </div>
</body>
</html>';

// Utiliser DomPDF pour générer le PDF
require_once 'vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

try {
    $options = new Options();
    $options->set('defaultFont', 'Arial');
    $options->set('isRemoteEnabled', true);
    
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    // Générer le nom du fichier
    $filename = 'historique_transactions_' . $account['account_number'] . '_' . date('Y-m-d') . '.pdf';
    
    // Envoyer le PDF au navigateur
    $dompdf->stream($filename, [
        'Attachment' => true
    ]);
    
} catch (Exception $e) {
    die("Erreur lors de la génération du PDF: " . $e->getMessage());
}
?>