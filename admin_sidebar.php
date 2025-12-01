<!-- admin_sidebar.php -->
<nav class="col-md-3 col-lg-2 d-md-block sidebar collapse" style="background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; height: 100vh; position: fixed; width: 250px;">
    <div class="position-sticky pt-3">
        <div class="text-center mb-4">
            <h4><i class="bi bi-shield-lock"></i> Admin Panel</h4>
            <small>Système Bancaire</small>
        </div>
        
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'admin_dashboard.php' ? 'active' : ''; ?>" href="admin_dashboard.php">
                    <i class="bi bi-speedometer2"></i> Tableau de Bord
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'admin_validate_accounts.php' ? 'active' : ''; ?>" href="admin_validate_accounts.php">
                    <i class="bi bi-person-check"></i> Valider Comptes
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'admin_manage_clients.php' ? 'active' : ''; ?>" href="admin_manage_clients.php">
                    <i class="bi bi-people"></i> Gérer Clients
                </a>
            </li>
            <li class="nav-item mt-4">
                <a class="nav-link text-warning" href="logout.php">
                    <i class="bi bi-box-arrow-right"></i> Déconnexion
                </a>
            </li>
        </ul>
    </div>
</nav>

<style>
.sidebar .nav-link {
    color: rgba(255,255,255,0.8);
    padding: 12px 20px;
    margin: 5px 0;
    border-radius: 8px;
    text-decoration: none;
    display: block;
}
.sidebar .nav-link:hover, .sidebar .nav-link.active {
    background: rgba(255,255,255,0.1);
    color: white;
}
.main-content {
    margin-left: 250px;
    padding: 20px;
}
</style>