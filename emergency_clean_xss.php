<?php
// emergency_clean_xss.php
include("./config.php");

echo "🔴 NETTOYAGE URGENT XSS - DÉBUT\n\n";

try {
    // 1. Compter les transactions problématiques
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM transactions WHERE description LIKE '%<%script%>%' OR description LIKE '%<%img%>%' OR description LIKE '%onload=%' OR description LIKE '%onerror=%'");
    $problem_count = $stmt->fetch()['count'];
    
    echo "Transactions potentiellement dangereuses: " . $problem_count . "\n\n";
    
    // 2. Nettoyer toutes les descriptions
    $stmt = $pdo->query("SELECT id, description FROM transactions");
    $transactions = $stmt->fetchAll();
    
    $cleaned_count = 0;
    foreach ($transactions as $transaction) {
        $original = $transaction['description'];
        
        // Nettoyage agressif
        $clean_description = strip_tags($original);
        $clean_description = htmlspecialchars($clean_description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean_description = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $clean_description);
        $clean_description = preg_replace('/on\w+\s*=\s*["\']?[^"\']*["\']?/i', '', $clean_description);
        $clean_description = preg_replace('/(javascript|vbscript|data):/i', '', $clean_description);
        $clean_description = substr($clean_description, 0, 255);
        
        // Mettre à jour si différent
        if ($clean_description !== $original) {
            $update_stmt = $pdo->prepare("UPDATE transactions SET description = :description WHERE id = :id");
            $update_stmt->execute([
                ':description' => $clean_description,
                ':id' => $transaction['id']
            ]);
            $cleaned_count++;
            
            echo "Nettoyé ID " . $transaction['id'] . ":\n";
            echo "  Avant: " . substr($original, 0, 50) . "...\n";
            echo "  Après: " . substr($clean_description, 0, 50) . "...\n";
        }
    }
    
    echo "\n✅ NETTOYAGE TERMINÉ: " . $cleaned_count . " transactions nettoyées\n";
    
    // 3. Vérification finale
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM transactions WHERE description LIKE '%<%'");
    $remaining = $stmt->fetch()['count'];
    
    if ($remaining > 0) {
        echo "⚠️  Attention: " . $remaining . " transactions contiennent encore '<'\n";
    } else {
        echo "🎉 Toutes les transactions sont maintenant sécurisées!\n";
    }
    
} catch (PDOException $e) {
    echo "❌ Erreur: " . $e->getMessage() . "\n";
}

echo "\n🔴 NETTOYAGE URGENT XSS - FIN\n";
?>