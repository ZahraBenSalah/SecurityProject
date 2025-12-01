<?php
// find_transaction_files.php
echo "=== RECHERCHE DES FICHIERS DE TRANSACTIONS ===\n\n";

$files_to_check = [
    'transfer.php',
    'deposit.php', 
    'withdrawal.php',
    'virement.php',
    'transaction.php',
    'make_transfer.php',
    'new_transaction.php',
    'create_transaction.php',
    'process_payment.php'
];

$found_files = [];
foreach ($files_to_check as $file) {
    if (file_exists($file)) {
        $found_files[] = $file;
        echo "✅ Fichier trouvé: $file\n";
        
        // Vérifier le contenu
        $content = file_get_contents($file);
        if (strpos($content, 'INSERT INTO transactions') !== false) {
            echo "   → Contient INSERT INTO transactions\n";
        }
        if (strpos($content, 'description') !== false) {
            echo "   → Contient le champ description\n";
        }
    }
}

if (empty($found_files)) {
    echo "❌ Aucun fichier de transaction trouvé\n";
    echo "Recherche dans tous les fichiers PHP...\n";
    
    $all_php_files = glob('*.php');
    foreach ($all_php_files as $file) {
        $content = file_get_contents($file);
        if (strpos($content, 'transactions') !== false && 
            (strpos($content, 'INSERT') !== false || strpos($content, 'description') !== false)) {
            echo "📁 Fichier suspect: $file\n";
        }
    }
}

echo "\n=== RECHERCHE TERMINÉE ===\n";
?>