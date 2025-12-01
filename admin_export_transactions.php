<?php
include("./config.php");
requireAdmin();

// Récupérer les mêmes paramètres de filtrage que admin_transactions.php
$filter_type = $_GET['type'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_account = $_GET['account'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';

// Construire la même requête
$query = "
    SELECT 
        t.*,
        a.account_number,
        a.account_type,
        u.first_name,
        u.last_name,
        u.email,
        b.beneficiary_name,
        b.beneficiary_account_number,
        b.bank_name
    FROM transactions t
    LEFT JOIN accounts a ON t.account_id = a.id
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN beneficiaries b ON t.beneficiary_id = b.id
    WHERE 1=1
";

$params = [];

if (!empty($filter_type)) {
    $query .= " AND t.transaction_type = :type";
    $params[':type'] = $filter_type;
}

if (!empty($filter_status)) {
    $query .= " AND t.status = :status";
    $params[':status'] = $filter_status;
}

if (!empty($filter_account)) {
    $query .= " AND (a.account_number LIKE :account OR u.first_name LIKE :account_name OR u.last_name LIKE :account_name)";
    $params[':account'] = "%$filter_account%";
    $params[':account_name'] = "%$filter_account%";
}

if (!empty($filter_date_from)) {
    $query .= " AND DATE(t.transaction_date) >= :date_from";
    $params[':date_from'] = $filter_date_from;
}

if (!empty($filter_date_to)) {
    $query .= " AND DATE(t.transaction_date) <= :date_to";
    $params[':date_to'] = $filter_date_to;
}

if (!empty($search)) {
    $query .= " AND (t.reference LIKE :search OR t.description LIKE :search OR b.beneficiary_name LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " ORDER BY t.transaction_date DESC";

// Exécuter la requête
$stmt = $pdo->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$transactions = $stmt->fetchAll();

// Générer le CSV
$filename = 'export_transactions_' . date('Y-m-d_H-i') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

// En-tête CSV
fputcsv($output, [
    'Date',
    'Heure',
    'Client',
    'Email',
    'Numéro Compte',
    'Type Compte',
    'Type Transaction',
    'Description',
    'Bénéficiaire',
    'Compte Bénéficiaire',
    'Banque',
    'Montant',
    'Statut',
    'Référence'
], ';');

// Données
foreach ($transactions as $transaction) {
    $amount = $transaction['amount'];
    if ($transaction['transaction_type'] !== 'deposit') {
        $amount = -$amount;
    }
    
    fputcsv($output, [
        date('d/m/Y', strtotime($transaction['transaction_date'])),
        date('H:i', strtotime($transaction['transaction_date'])),
        $transaction['first_name'] . ' ' . $transaction['last_name'],
        $transaction['email'],
        $transaction['account_number'],
        $transaction['account_type'],
        $transaction['transaction_type'] === 'deposit' ? 'Dépôt' : 
            ($transaction['transaction_type'] === 'transfer' ? 'Virement' : 'Retrait'),
        $transaction['description'],
        $transaction['beneficiary_name'] ?: 'N/A',
        $transaction['beneficiary_account_number'] ?: 'N/A',
        $transaction['bank_name'] ?: 'N/A',
        number_format($amount, 2, ',', ' '),
        $transaction['status'] === 'completed' ? 'Terminé' : 
            ($transaction['status'] === 'pending' ? 'En attente' : 'Échoué'),
        $transaction['reference']
    ], ';');
}

fclose($output);
exit;