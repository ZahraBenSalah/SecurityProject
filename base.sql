-- Création de la base de données
CREATE DATABASE IF NOT EXISTS bank_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bank_system;

-- Table des utilisateurs
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    date_of_birth DATE,
    address TEXT,
    city VARCHAR(50),
    country VARCHAR(50) DEFAULT 'Maroc',
    postal_code VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    active BOOLEAN DEFAULT TRUE,
    `2fa_enabled` BOOLEAN DEFAULT FALSE,
    `2fa_secret` VARCHAR(255),
    last_login TIMESTAMP NULL,
    account_locked BOOLEAN DEFAULT FALSE,
    locked_until TIMESTAMP NULL
);

-- Table des comptes bancaires
CREATE TABLE accounts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    account_number VARCHAR(20) UNIQUE NOT NULL,
    account_type ENUM('current', 'savings', 'business') DEFAULT 'current',
    balance DECIMAL(15,2) DEFAULT 0.00,
    currency VARCHAR(3) DEFAULT 'MAD',
    status ENUM('active', 'inactive', 'blocked') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    overdraft_limit DECIMAL(15,2) DEFAULT 0.00,
    interest_rate DECIMAL(5,2) DEFAULT 0.00,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table des bénéficiaires
CREATE TABLE beneficiaries (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    beneficiary_name VARCHAR(100) NOT NULL,
    beneficiary_account_number VARCHAR(20) NOT NULL,
    bank_name VARCHAR(100) NOT NULL,
    bank_code VARCHAR(20),
    branch_code VARCHAR(20),
    beneficiary_type ENUM('same_bank', 'national', 'international') NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    max_transfer_limit DECIMAL(15,2) DEFAULT 10000.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table des transactions
CREATE TABLE transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    account_id INT NOT NULL,
    beneficiary_id INT,
    transaction_type ENUM('transfer', 'deposit', 'withdrawal', 'payment') NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'MAD',
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    description TEXT,
    reference VARCHAR(100) UNIQUE,
    sender_account VARCHAR(20),
    receiver_account VARCHAR(20),
    receiver_name VARCHAR(100),
    receiver_bank VARCHAR(100),
    exchange_rate DECIMAL(10,6) DEFAULT 1.00,
    fees DECIMAL(15,2) DEFAULT 0.00,
    net_amount DECIMAL(15,2) DEFAULT 0.00,
    ip_address VARCHAR(45),
    user_agent TEXT,
    FOREIGN KEY (account_id) REFERENCES accounts(id),
    FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(id) ON DELETE SET NULL
);

-- Table des tentatives de connexion
CREATE TABLE login_attempts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    attempts INT DEFAULT 1,
    last_attempt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    INDEX idx_username (username),
    INDEX idx_last_attempt (last_attempt)
);

-- Table des codes OTP
CREATE TABLE otp_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    code VARCHAR(255) NOT NULL,
    purpose ENUM('login', 'transfer', 'password_reset', 'email_verification') DEFAULT 'login',
    expires_at TIMESTAMP NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_expires (expires_at)
);

-- Table des logs de connexion
CREATE TABLE login_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    success BOOLEAN DEFAULT TRUE,
    failure_reason VARCHAR(255),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_login_time (login_time)
);

-- Table de réinitialisation des mots de passe
CREATE TABLE password_resets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    token VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    used BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_token (token),
    INDEX idx_expires (expires_at)
);

-- Table des emails de confirmation
CREATE TABLE email_confirmations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    email VARCHAR(100) NOT NULL,
    token VARCHAR(255) NOT NULL,
    confirmed BOOLEAN DEFAULT FALSE,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table des paramètres système
CREATE TABLE system_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(50) UNIQUE NOT NULL,
    setting_value TEXT NOT NULL,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table d'audit des transactions sensibles
CREATE TABLE audit_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    action_type VARCHAR(50) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_action_type (action_type),
    INDEX idx_created_at (created_at)
);

-- Table des limites de transfert
CREATE TABLE transfer_limits (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    limit_type ENUM('daily', 'weekly', 'monthly') NOT NULL,
    max_amount DECIMAL(15,2) NOT NULL,
    current_amount DECIMAL(15,2) DEFAULT 0.00,
    period_start TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    period_end TIMESTAMP NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_period (period_start, period_end)
);

-- Insertion des paramètres système par défaut
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('max_login_attempts', '5', 'Nombre maximum de tentatives de connexion avant blocage'),
('login_timeout_minutes', '15', 'Délai de blocage en minutes après trop de tentatives'),
('session_timeout_minutes', '30', 'Délai d''expiration de la session en minutes'),
('otp_expiry_minutes', '10', 'Délai d''expiration des codes OTP en minutes'),
('max_beneficiaries', '20', 'Nombre maximum de bénéficiaires par utilisateur'),
('default_transfer_limit_daily', '10000', 'Limite de transfert quotidienne par défaut'),
('default_transfer_limit_weekly', '50000', 'Limite de transfert hebdomadaire par défaut'),
('default_transfer_limit_monthly', '200000', 'Limite de transfert mensuelle par défaut'),
('transfer_fee_national', '10', 'Frais de transfert national en MAD'),
('transfer_fee_international', '50', 'Frais de transfert international en MAD'),
('min_password_length', '8', 'Longueur minimale du mot de passe'),
('require_special_chars', '1', 'Exiger des caractères spéciaux dans le mot de passe');

-- Création des index pour optimiser les performances
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_phone ON users(phone);
CREATE INDEX idx_accounts_user_id ON accounts(user_id);
CREATE INDEX idx_accounts_account_number ON accounts(account_number);
CREATE INDEX idx_beneficiaries_user_id ON beneficiaries(user_id);
CREATE INDEX idx_transactions_account_id ON transactions(account_id);
CREATE INDEX idx_transactions_transaction_date ON transactions(transaction_date);
CREATE INDEX idx_transactions_status ON transactions(status);
CREATE INDEX idx_transactions_reference ON transactions(reference);
CREATE INDEX idx_otp_codes_user_id ON otp_codes(user_id);
CREATE INDEX idx_login_logs_user_id ON login_logs(user_id);

-- Création des déclencheurs (triggers) pour l'audit
DELIMITER //

CREATE TRIGGER after_user_update
    AFTER UPDATE ON users
    FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action_type, table_name, record_id, old_values, new_values)
    VALUES (
        NEW.id, 
        'UPDATE', 
        'users', 
        NEW.id, 
        JSON_OBJECT(
            'email', OLD.email,
            'phone', OLD.phone,
            'active', OLD.active
        ),
        JSON_OBJECT(
            'email', NEW.email,
            'phone', NEW.phone,
            'active', NEW.active
        )
    );
END//

CREATE TRIGGER after_transaction_insert
    AFTER INSERT ON transactions
    FOR EACH ROW
BEGIN
    INSERT INTO audit_logs (user_id, action_type, table_name, record_id, new_values)
    VALUES (
        (SELECT user_id FROM accounts WHERE id = NEW.account_id),
        'TRANSACTION_CREATE',
        'transactions',
        NEW.id,
        JSON_OBJECT(
            'amount', NEW.amount,
            'type', NEW.transaction_type,
            'status', NEW.status,
            'reference', NEW.reference
        )
    );
END//

DELIMITER ;

-- Création d'une vue pour les transactions détaillées
CREATE VIEW transaction_details AS
SELECT 
    t.*,
    a.account_number,
    a.user_id,
    u.username,
    u.first_name,
    u.last_name,
    b.beneficiary_name,
    b.bank_name
FROM transactions t
LEFT JOIN accounts a ON t.account_id = a.id
LEFT JOIN users u ON a.user_id = u.id
LEFT JOIN beneficiaries b ON t.beneficiary_id = b.id;

-- Création d'une vue pour les soldes des comptes
CREATE VIEW account_balances AS
SELECT 
    a.*,
    u.username,
    u.first_name,
    u.last_name,
    (SELECT COUNT(*) FROM transactions t WHERE t.account_id = a.id) as transaction_count,
    (SELECT MAX(transaction_date) FROM transactions t WHERE t.account_id = a.id) as last_transaction_date
FROM accounts a
JOIN users u ON a.user_id = u.id;

-- Procédure stockée pour effectuer un virement
DELIMITER //

CREATE PROCEDURE process_transfer(
    IN p_from_account_id INT,
    IN p_to_account_number VARCHAR(20),
    IN p_amount DECIMAL(15,2),
    IN p_description TEXT,
    IN p_user_id INT
)
BEGIN
    DECLARE v_balance DECIMAL(15,2);
    DECLARE v_to_account_id INT;
    DECLARE v_reference VARCHAR(100);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    -- Vérifier le solde
    SELECT balance INTO v_balance FROM accounts WHERE id = p_from_account_id AND user_id = p_user_id;
    
    IF v_balance < p_amount THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solde insuffisant';
    END IF;
    
    -- Vérifier le compte destinataire
    SELECT id INTO v_to_account_id FROM accounts WHERE account_number = p_to_account_number;
    
    IF v_to_account_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Compte destinataire introuvable';
    END IF;
    
    -- Générer une référence unique
    SET v_reference = CONCAT('TRF', DATE_FORMAT(NOW(), '%Y%m%d'), LPAD(FLOOR(RAND() * 100000), 5, '0'));
    
    -- Débiter le compte source
    UPDATE accounts SET balance = balance - p_amount WHERE id = p_from_account_id;
    
    -- Créditer le compte destinataire
    UPDATE accounts SET balance = balance + p_amount WHERE id = v_to_account_id;
    
    -- Enregistrer la transaction de débit
    INSERT INTO transactions (account_id, transaction_type, amount, description, reference, status, receiver_account)
    VALUES (p_from_account_id, 'transfer', p_amount, p_description, v_reference, 'completed', p_to_account_number);
    
    -- Enregistrer la transaction de crédit
    INSERT INTO transactions (account_id, transaction_type, amount, description, reference, status, sender_account)
    VALUES (v_to_account_id, 'transfer', p_amount, p_description, v_reference, 'completed', (SELECT account_number FROM accounts WHERE id = p_from_account_id));
    
    COMMIT;
END//

DELIMITER ;
-- Ajouter le champ role dans la table users
ALTER TABLE users ADD COLUMN role ENUM('client', 'admin') DEFAULT 'client';

-- Table pour les validations de comptes
CREATE TABLE account_approvals (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    admin_id INT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    comments TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Table pour les validations de virements
CREATE TABLE transfer_approvals (
    id INT PRIMARY KEY AUTO_INCREMENT,
    transaction_id INT NOT NULL,
    admin_id INT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    comments TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Ajouter le champ requires_approval dans transactions
ALTER TABLE transactions ADD COLUMN requires_approval BOOLEAN DEFAULT FALSE;

-- Modifier la table accounts pour l'approbation
ALTER TABLE accounts ADD COLUMN approved BOOLEAN DEFAULT FALSE;
ALTER TABLE accounts ADD COLUMN approved_by INT;
ALTER TABLE accounts ADD COLUMN approved_at TIMESTAMP NULL;

-- Créer l'administrateur par défaut (à exécuter après la création des tables)
INSERT INTO users (username, email, password, first_name, last_name, phone, role, active, created_at) 
VALUES (
    'admin', 
    'admin@banque.com', 
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password
    'Administrateur',
    'Système',
    '+212600000000',
    'admin',
    TRUE,
    NOW()
);