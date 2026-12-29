<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$currentRole = $_SESSION['role'] ?? null;
$currentUsername = $_SESSION['username'] ?? null;

if (!function_exists('invex_nav_active')) {
    function invex_nav_active($pages, $currentPage) {
        if (is_array($pages)) {
            return in_array($currentPage, $pages, true) ? 'active' : '';
        }
        return ($currentPage === $pages) ? 'active' : '';
    }
}

if (!function_exists('invex_group_active')) {
    function invex_group_active(array $pages, $currentPage) {
        return in_array($currentPage, $pages, true);
    }
}

if (!function_exists('invex_svg_icon')) {
    function invex_svg_icon($name) {
        return '';
    }
}

$rolePortalUrl = 'login1.php';
$roleLabel = 'Guest';
if ($currentRole === 'admin') {
    $rolePortalUrl = 'admin_dashboard.php';
    $roleLabel = 'Admin';
} elseif ($currentRole === 'employee') {
    $rolePortalUrl = 'employee_dashboard.php';
    $roleLabel = 'Employee';
} elseif ($currentRole === 'supplier') {
    $rolePortalUrl = 'supplier_dashboard.php';
    $roleLabel = 'Supplier';
}

$navOrderCount = isset($orderCount) ? (int)$orderCount : 0;
if ($currentRole === 'supplier' && !isset($orderCount) && isset($con) && function_exists('invex_query')) {
    $supId = (int)($_SESSION['supplier_id'] ?? 1);
    $ordRes = @invex_query($con, "SELECT COUNT(*) AS cnt FROM orders o LEFT JOIN product p ON o.product_id = p.product_id WHERE (o.supplier_id = $supId OR p.supplier_id = $supId OR o.supplier_id IS NULL)");
    if ($ordRes && ($ordRow = @invex_fetch_assoc($ordRes))) {
        $navOrderCount = (int)$ordRow['cnt'];
    }
}
$userInitial = $currentUsername ? strtoupper(substr($currentUsername, 0, 1)) : 'G';
?>
<style>
/* Embedded Clean White & Royal Indigo Nested Left-Sidebar Interface (Cache-Proof) */
:root {
    --invex-primary: #4f46e5;
    --invex-primary-hover: #4338ca;
    --invex-primary-light: #eef2ff;
    --invex-primary-border: #c7d2fe;
    --invex-bg: #f8fafc;
    --invex-surface: #ffffff;
    --invex-text: #0f172a;
    --invex-text-muted: #64748b;
    --invex-border: #e2e8f0;
    --invex-sidebar-width: 272px;
    --invex-radius: 12px;
    --invex-shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.05);
    --invex-shadow: 0 4px 16px -2px rgba(15, 23, 42, 0.06);
    --invex-transition: all 0.18s cubic-bezier(0.4, 0, 0.2, 1);
}

body {
    margin: 0 !important;
    padding: 0 0 0 var(--invex-sidebar-width) !important;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important;
    background-color: var(--invex-bg) !important;
    background-image: none !important;
    color: var(--invex-text) !important;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

.invex-sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: var(--invex-sidebar-width);
    height: 100vh;
    background: #ffffff;
    color: #0f172a;
    display: flex;
    flex-direction: column;
    z-index: 2000;
    border-right: 1px solid #e2e8f0;
    box-shadow: 2px 0 16px rgba(15, 23, 42, 0.03);
    transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}

.invex-sidebar-header {
    padding: 18px 18px 14px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.invex-brand {
    font-weight: 800;
    font-size: 1.25rem;
    letter-spacing: -0.025em;
    color: #0f172a !important;
    text-decoration: none !important;
    display: inline-flex;
    align-items: center;
    gap: 11px;
}

.invex-brand-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 9px;
    background: #4f46e5;
    color: #ffffff;
    font-weight: 800;
    font-size: 0.92rem;
    box-shadow: 0 3px 10px rgba(79, 70, 229, 0.28);
    flex-shrink: 0;
}

.invex-brand-meta {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
}

.invex-brand-text {
    font-size: 1.18rem;
    font-weight: 800;
    color: #0f172a;
}

.invex-brand-sub {
    font-size: 0.65rem;
    font-weight: 600;
    color: #64748b;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

.invex-role-pill {
    font-size: 0.66rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 3px 8px;
    border-radius: 6px;
    background: #eef2ff;
    color: #4f46e5;
    border: 1px solid #c7d2fe;
}

.invex-sidebar-subheader {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 16px;
    background: #f8fafc;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #64748b;
}

.invex-tree-toggle-all {
    background: transparent !important;
    border: 1px solid #cbd5e1 !important;
    color: #475569 !important;
    border-radius: 5px !important;
    padding: 2px 7px !important;
    font-size: 0.66rem !important;
    font-weight: 700 !important;
    cursor: pointer;
    box-shadow: none !important;
}

.invex-tree-toggle-all:hover {
    border-color: #4f46e5 !important;
    color: #4f46e5 !important;
    background: #eef2ff !important;
    transform: none !important;
}

.invex-sidebar-nav {
    flex: 1;
    overflow-y: auto;
    padding: 10px 12px 16px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

/* Nested Collapsible Group Structure */
.invex-nav-group {
    display: flex;
    flex-direction: column;
    border-radius: 10px;
    background: #ffffff;
    border: 1px solid transparent;
    transition: var(--invex-transition);
}

.invex-nav-group.has-active {
    background: #fafaff;
    border-color: #e0e7ff;
}

.invex-nav-parent {
    width: 100%;
    background: transparent !important;
    border: none !important;
    box-shadow: none !important;
    color: #1e293b !important;
    font-size: 0.84rem !important;
    font-weight: 700 !important;
    padding: 9px 11px !important;
    border-radius: 8px !important;
    cursor: pointer;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    text-align: left !important;
    transition: var(--invex-transition);
}

.invex-nav-parent:hover {
    background: #f1f5f9 !important;
    color: #4f46e5 !important;
    transform: none !important;
}

.invex-nav-group.has-active > .invex-nav-parent {
    color: #4f46e5 !important;
    background: #eef2ff !important;
}

.invex-nav-parent-left {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.invex-parent-dot {
    width: 7px;
    height: 7px;
    border-radius: 2px;
    background: #94a3b8;
    display: inline-block;
    flex-shrink: 0;
    transition: var(--invex-transition);
}

.invex-nav-group.has-active .invex-parent-dot,
.invex-nav-parent:hover .invex-parent-dot {
    background: #4f46e5;
}

/* Pure CSS Chevron Caret (No SVG / No Emoji) */
.invex-caret {
    display: inline-block;
    width: 6px;
    height: 6px;
    border-right: 2px solid currentColor;
    border-bottom: 2px solid currentColor;
    transform: rotate(-45deg);
    transition: transform 0.18s ease;
    margin-right: 3px;
    opacity: 0.75;
}

.invex-nav-group.open > .invex-nav-parent .invex-caret {
    transform: rotate(45deg);
}

/* Nested Tree Branch Container */
.invex-nav-children {
    display: none;
    flex-direction: column;
    gap: 2px;
    margin: 4px 0 6px 14px;
    padding: 2px 6px 2px 11px;
    border-left: 2px solid #cbd5e1;
}

.invex-nav-group.has-active > .invex-nav-children {
    border-left-color: #a5b4fc;
}

.invex-nav-group.open > .invex-nav-children {
    display: flex;
}

/* Nested Child Link with Tree Branch Connector */
.invex-nav-child {
    position: relative;
    color: #475569 !important;
    text-decoration: none !important;
    font-size: 0.82rem;
    font-weight: 600;
    padding: 7px 10px 7px 12px;
    border-radius: 7px;
    transition: var(--invex-transition);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.invex-nav-child::before {
    content: "";
    position: absolute;
    left: -11px;
    top: 50%;
    width: 8px;
    height: 2px;
    background: #cbd5e1;
}

.invex-nav-group.has-active .invex-nav-child::before {
    background: #c7d2fe;
}

.invex-nav-child:hover {
    color: #4f46e5 !important;
    background-color: #f5f3ff;
}

.invex-nav-child.active {
    color: #ffffff !important;
    background: #4f46e5;
    box-shadow: 0 2px 8px rgba(79, 70, 229, 0.25);
}

.invex-nav-child.active::before {
    background: #4f46e5;
}

/* Second-Level Nested Sub-Branch inside a Group */
.invex-nav-subbranch {
    display: flex;
    flex-direction: column;
    gap: 2px;
    margin: 2px 0 4px 12px;
    padding-left: 10px;
    border-left: 1px dashed #cbd5e1;
}

.invex-nav-sublabel {
    font-size: 0.67rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #94a3b8;
    padding: 4px 8px 2px;
}

.invex-nav-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 1px 7px;
    font-size: 0.68rem;
    font-weight: 700;
    border-radius: 999px;
    background-color: #dc2626;
    color: #ffffff;
    line-height: 1.25;
}

.invex-sidebar-footer {
    padding: 12px 14px;
    border-top: 1px solid #f1f5f9;
    background: #fafafa;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.invex-user-card {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    border-radius: 8px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
}

.invex-user-avatar {
    width: 32px;
    height: 32px;
    border-radius: 7px;
    background: #eef2ff;
    color: #4f46e5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 0.85rem;
    flex-shrink: 0;
}

.invex-user-details {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
    overflow: hidden;
}

.invex-user-name {
    font-size: 0.84rem;
    font-weight: 700;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.invex-user-role {
    font-size: 0.7rem;
    color: #64748b;
    text-transform: capitalize;
}

.invex-sidebar-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 0.84rem;
    font-weight: 600;
    text-decoration: none !important;
    transition: var(--invex-transition);
}

.invex-sidebar-btn.logout {
    background: #fef2f2;
    color: #dc2626 !important;
    border: 1px solid #fecaca;
}

.invex-sidebar-btn.logout:hover {
    background: #dc2626;
    color: #ffffff !important;
}

.invex-sidebar-btn.login {
    background: #4f46e5;
    color: #ffffff !important;
    box-shadow: 0 2px 8px rgba(79, 70, 229, 0.25);
}

.invex-mobile-bar {
    display: none;
    position: sticky;
    top: 0;
    z-index: 1900;
    background: #ffffff;
    color: #0f172a;
    padding: 12px 18px;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #e2e8f0;
}

.invex-mobile-toggle {
    background: #f8fafc;
    color: #0f172a;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
}

.invex-sidebar-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.4);
    z-index: 1950;
}

/* Main Layout, Headers, KPIs, and Cards */
.container, .invex-container {
    width: 100% !important;
    max-width: 1240px !important;
    margin: 24px auto !important;
    padding: 0 28px !important;
    flex: 1;
}

.invex-card, .card-surface {
    background-color: #ffffff !important;
    border-radius: 12px !important;
    border: 1px solid #e2e8f0 !important;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
    padding: 24px 26px !important;
    margin-bottom: 22px !important;
}

.page-header {
    background: #ffffff !important;
    color: #0f172a !important;
    padding: 22px 26px !important;
    border-radius: 12px !important;
    border: 1px solid #e2e8f0 !important;
    border-left: 4px solid #4f46e5 !important;
    margin-bottom: 22px !important;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 16px !important;
}

.page-header h1 {
    color: #0f172a !important;
    margin: 0 0 4px 0 !important;
    font-size: 1.55rem !important;
    font-weight: 800 !important;
}

.page-header p {
    color: #64748b !important;
    margin: 0 !important;
    font-size: 0.92rem !important;
}

.kpi-grid {
    display: grid !important;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)) !important;
    gap: 16px !important;
    margin-bottom: 22px !important;
}

.kpi-card {
    background: #ffffff !important;
    border-radius: 12px !important;
    border: 1px solid #e2e8f0 !important;
    padding: 18px 20px !important;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
    display: flex !important;
    flex-direction: row !important;
    align-items: center !important;
    gap: 14px !important;
}

.kpi-info .kpi-label {
    font-size: 0.74rem !important;
    font-weight: 700 !important;
    text-transform: uppercase !important;
    letter-spacing: 0.04em !important;
    color: #64748b !important;
    margin-bottom: 2px !important;
}

.kpi-info .kpi-value {
    font-size: 1.6rem !important;
    font-weight: 800 !important;
    color: #0f172a !important;
    line-height: 1.2 !important;
}

.status-pill {
    display: inline-flex !important;
    align-items: center !important;
    gap: 5px !important;
    padding: 3px 10px !important;
    border-radius: 6px !important;
    font-size: 0.76rem !important;
    font-weight: 700 !important;
    white-space: nowrap !important;
}

.status-pill.in-stock { background: #ecfdf5 !important; color: #047857 !important; border: 1px solid #a7f3d0 !important; }
.status-pill.low-stock { background: #fffbeb !important; color: #b45309 !important; border: 1px solid #fde68a !important; }
.status-pill.out-stock { background: #fef2f2 !important; color: #b91c1c !important; border: 1px solid #fecaca !important; }

.btn-primary, .btn-ikmal {
    background: #4f46e5 !important;
    color: #ffffff !important;
    border-color: #4f46e5 !important;
}

.btn-primary:hover, .btn-ikmal:hover {
    background: #4338ca !important;
    color: #ffffff !important;
}

@media (max-width: 991px) {
    body {
        padding-left: 0 !important;
    }
    .invex-mobile-bar {
        display: flex;
    }
    .invex-sidebar {
        transform: translateX(-100%);
    }
    .invex-sidebar.open {
        transform: translateX(0);
    }
    .invex-sidebar-backdrop.open {
        display: block;
    }
    .container, .invex-container {
        padding: 0 16px !important;
    }
}
</style>

<!-- Mobile Top Bar -->
<div class="invex-mobile-bar">
    <a href="<?php echo $currentRole ? $rolePortalUrl : 'index.php'; ?>" class="invex-brand">
        <span class="invex-brand-badge">IX</span>
        <span class="invex-brand-text">Invex</span>
        <span class="invex-role-pill"><?php echo htmlspecialchars($roleLabel); ?></span>
    </a>
    <button type="button" class="invex-mobile-toggle" onclick="invexToggleSidebar()">Menu</button>
</div>

<div class="invex-sidebar-backdrop" id="invexSidebarBackdrop" onclick="invexToggleSidebar()"></div>

<!-- Universal Nested Left Sidebar Navigation Bar -->
<aside class="invex-sidebar" id="invexSidebar">
    <div class="invex-sidebar-header">
        <a href="<?php echo $currentRole ? $rolePortalUrl : 'index.php'; ?>" class="invex-brand">
            <span class="invex-brand-badge">IX</span>
            <div class="invex-brand-meta">
                <span class="invex-brand-text">Invex</span>
                <span class="invex-brand-sub">Inventory Workspace</span>
            </div>
        </a>
        <span class="invex-role-pill"><?php echo htmlspecialchars($roleLabel); ?></span>
    </div>

    <div class="invex-sidebar-subheader">
        <span>Navigation Tree</span>
        <button type="button" class="invex-tree-toggle-all" onclick="invexToggleAllGroups()">Expand / Collapse</button>
    </div>

    <nav class="invex-sidebar-nav" id="invexSidebarNav">
        <?php if ($currentRole === 'admin'): ?>
            <?php
            $gOverview = invex_group_active(['admin_dashboard.php', 'testadmin_dashboard.php', 'dashboard.php', 'graph.php', 'index.php', 'indexphplama.php'], $currentPage);
            $gInventory = invex_group_active(['displayproduct.php', 'updateproduct.php', 'display_inventory.php', 'product.php', 'inventorybulk.php'], $currentPage);
            $gOrdersPos = invex_group_active(['manage_orders.php', 'edit_order.php', 'testmanage_orders.php', 'pos.php'], $currentPage);
            $gReports = invex_group_active(['report.php', 'download_pdf_report.php', 'download_excel_report.php'], $currentPage);
            $gUsers = invex_group_active(['add_supplier.php', 'add_employee.php', 'add_admin.php', 'display_user.php', 'update_users.php', 'update.php'], $currentPage);
            $gWorkspace = invex_group_active(['posts.php', 'user_manual.php', 'contact.php', 'aboutus.php'], $currentPage);
            ?>

            <!-- Group 1: Dashboards & Overview -->
            <div class="invex-nav-group open <?php echo $gOverview ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Dashboards &amp; Overview</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="admin_dashboard.php" class="invex-nav-child <?php echo invex_nav_active(['admin_dashboard.php', 'testadmin_dashboard.php'], $currentPage); ?>">Admin Dashboard</a>
                    <a href="dashboard.php" class="invex-nav-child <?php echo invex_nav_active(['dashboard.php', 'graph.php'], $currentPage); ?>">Live Stock Analytics</a>
                    <a href="index.php" class="invex-nav-child <?php echo invex_nav_active(['index.php', 'indexphplama.php'], $currentPage); ?>">Home Overview</a>
                </div>
            </div>

            <!-- Group 2: Inventory & Stock -->
            <div class="invex-nav-group open <?php echo $gInventory ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Inventory &amp; Stock</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="displayproduct.php" class="invex-nav-child <?php echo invex_nav_active(['displayproduct.php', 'updateproduct.php', 'display_inventory.php'], $currentPage); ?>">Product Catalog</a>
                    <a href="product.php" class="invex-nav-child <?php echo invex_nav_active('product.php', $currentPage); ?>">Add New Product</a>
                    <a href="inventorybulk.php" class="invex-nav-child <?php echo invex_nav_active('inventorybulk.php', $currentPage); ?>">Bulk Stock Update</a>
                </div>
            </div>

            <!-- Group 3: Orders, Tracking & POS -->
            <div class="invex-nav-group open <?php echo $gOrdersPos ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Orders, Tracking &amp; POS</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="manage_orders.php" class="invex-nav-child <?php echo invex_nav_active(['manage_orders.php', 'edit_order.php', 'testmanage_orders.php'], $currentPage); ?>">Manage &amp; Bulk Orders</a>
                    <a href="pos.php" class="invex-nav-child <?php echo invex_nav_active('pos.php', $currentPage); ?>">POS Checkout Terminal</a>
                </div>
            </div>

            <!-- Group 4: Reports & Exports (with Nested Quick Exports) -->
            <div class="invex-nav-group <?php echo $gReports ? 'open has-active' : 'open'; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Reports &amp; Exports</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="report.php" class="invex-nav-child <?php echo invex_nav_active('report.php', $currentPage); ?>">Report Generator</a>
                    <div class="invex-nav-subbranch">
                        <span class="invex-nav-sublabel">Direct Exports</span>
                        <a href="report.php?report_type=orders&amp;timeframe=all&amp;action=open_pdf" target="_blank" class="invex-nav-child">Open Orders PDF</a>
                        <a href="report.php?report_type=inventory&amp;timeframe=all&amp;action=open_pdf" target="_blank" class="invex-nav-child">Open Inventory PDF</a>
                        <a href="report.php?report_type=inventory&amp;timeframe=all&amp;action=csv" class="invex-nav-child">Export Stock CSV</a>
                    </div>
                </div>
            </div>

            <!-- Group 5: User Directory -->
            <div class="invex-nav-group <?php echo $gUsers ? 'open has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> User Directory</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="add_supplier.php" class="invex-nav-child <?php echo invex_nav_active('add_supplier.php', $currentPage); ?>">Manage Suppliers</a>
                    <a href="add_employee.php" class="invex-nav-child <?php echo invex_nav_active('add_employee.php', $currentPage); ?>">Manage Employees</a>
                    <a href="add_admin.php" class="invex-nav-child <?php echo invex_nav_active(['add_admin.php', 'display_user.php', 'update_users.php', 'update.php'], $currentPage); ?>">Manage Admins</a>
                </div>
            </div>

            <!-- Group 6: Workspace & Resources -->
            <div class="invex-nav-group <?php echo $gWorkspace ? 'open has-active' : 'open'; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Workspace &amp; Help</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="posts.php" class="invex-nav-child <?php echo invex_nav_active('posts.php', $currentPage); ?>">Post &amp; Notice Board</a>
                    <a href="user_manual.php" class="invex-nav-child <?php echo invex_nav_active('user_manual.php', $currentPage); ?>">User Manual</a>
                    <a href="contact.php" class="invex-nav-child <?php echo invex_nav_active('contact.php', $currentPage); ?>">Contact Support</a>
                    <a href="aboutus.php" class="invex-nav-child <?php echo invex_nav_active('aboutus.php', $currentPage); ?>">About Invex</a>
                </div>
            </div>

        <?php elseif ($currentRole === 'employee'): ?>
            <?php
            $gOverview = invex_group_active(['employee_dashboard.php', 'dashboard.php', 'graph.php', 'index.php', 'indexphplama.php'], $currentPage);
            $gInventory = invex_group_active(['displayproduct.php', 'updateproduct.php', 'display_inventory.php', 'product.php', 'inventorybulk.php'], $currentPage);
            $gOrdersPos = invex_group_active(['manage_orders.php', 'edit_order.php', 'testmanage_orders.php', 'pos.php'], $currentPage);
            $gReports = invex_group_active(['report.php', 'download_pdf_report.php', 'download_excel_report.php'], $currentPage);
            $gWorkspace = invex_group_active(['posts.php', 'user_manual.php', 'contact.php', 'aboutus.php'], $currentPage);
            ?>

            <!-- Group 1: Dashboards & Overview -->
            <div class="invex-nav-group open <?php echo $gOverview ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Dashboards &amp; Overview</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="employee_dashboard.php" class="invex-nav-child <?php echo invex_nav_active('employee_dashboard.php', $currentPage); ?>">Staff Dashboard</a>
                    <a href="dashboard.php" class="invex-nav-child <?php echo invex_nav_active(['dashboard.php', 'graph.php'], $currentPage); ?>">Live Stock Analytics</a>
                    <a href="index.php" class="invex-nav-child <?php echo invex_nav_active(['index.php', 'indexphplama.php'], $currentPage); ?>">Home Overview</a>
                </div>
            </div>

            <!-- Group 2: Inventory & Stock -->
            <div class="invex-nav-group open <?php echo $gInventory ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Inventory &amp; Stock</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="displayproduct.php" class="invex-nav-child <?php echo invex_nav_active(['displayproduct.php', 'updateproduct.php', 'display_inventory.php'], $currentPage); ?>">Product Catalog</a>
                    <a href="product.php" class="invex-nav-child <?php echo invex_nav_active('product.php', $currentPage); ?>">Add New Product</a>
                    <a href="inventorybulk.php" class="invex-nav-child <?php echo invex_nav_active('inventorybulk.php', $currentPage); ?>">Bulk Stock Update</a>
                </div>
            </div>

            <!-- Group 3: Orders, Tracking & POS -->
            <div class="invex-nav-group open <?php echo $gOrdersPos ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Orders, Tracking &amp; POS</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="manage_orders.php" class="invex-nav-child <?php echo invex_nav_active(['manage_orders.php', 'edit_order.php', 'testmanage_orders.php'], $currentPage); ?>">Manage &amp; Bulk Orders</a>
                    <a href="pos.php" class="invex-nav-child <?php echo invex_nav_active('pos.php', $currentPage); ?>">POS Checkout Terminal</a>
                </div>
            </div>

            <!-- Group 4: Reports & Exports -->
            <div class="invex-nav-group open <?php echo $gReports ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Reports &amp; Exports</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="report.php" class="invex-nav-child <?php echo invex_nav_active('report.php', $currentPage); ?>">Report Generator</a>
                    <div class="invex-nav-subbranch">
                        <span class="invex-nav-sublabel">Direct Exports</span>
                        <a href="report.php?report_type=orders&amp;timeframe=all&amp;action=open_pdf" target="_blank" class="invex-nav-child">Open Orders PDF</a>
                        <a href="report.php?report_type=inventory&amp;timeframe=all&amp;action=open_pdf" target="_blank" class="invex-nav-child">Open Inventory PDF</a>
                    </div>
                </div>
            </div>

            <!-- Group 5: Workspace & Help -->
            <div class="invex-nav-group open <?php echo $gWorkspace ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Workspace &amp; Help</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="posts.php" class="invex-nav-child <?php echo invex_nav_active('posts.php', $currentPage); ?>">Post &amp; Notice Board</a>
                    <a href="user_manual.php" class="invex-nav-child <?php echo invex_nav_active('user_manual.php', $currentPage); ?>">User Manual</a>
                    <a href="contact.php" class="invex-nav-child <?php echo invex_nav_active('contact.php', $currentPage); ?>">Contact Support</a>
                    <a href="aboutus.php" class="invex-nav-child <?php echo invex_nav_active('aboutus.php', $currentPage); ?>">About Invex</a>
                </div>
            </div>

        <?php elseif ($currentRole === 'supplier'): ?>
            <?php
            $gOverview = invex_group_active(['supplier_dashboard.php', 'testsupplier_dashboard.php', 'dashboard.php', 'graph.php', 'index.php', 'indexphplama.php'], $currentPage);
            $gOrders = invex_group_active(['supplier_order.php', 'report_supplier.php'], $currentPage);
            $gStock = invex_group_active(['supplier_stock_entry.php', 'test.php', 'supplier_inventory.php', 'supplierPriceNotification.php'], $currentPage);
            $gAccount = invex_group_active(['posts.php', 'editprof_supplier.php', 'user_manual.php', 'contact.php', 'aboutus.php'], $currentPage);
            ?>

            <!-- Group 1: Dashboards & Overview -->
            <div class="invex-nav-group open <?php echo $gOverview ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Dashboards &amp; Overview</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="supplier_dashboard.php" class="invex-nav-child <?php echo invex_nav_active(['supplier_dashboard.php', 'testsupplier_dashboard.php'], $currentPage); ?>">Supplier Dashboard</a>
                    <a href="dashboard.php" class="invex-nav-child <?php echo invex_nav_active(['dashboard.php', 'graph.php'], $currentPage); ?>">Live Stock Analytics</a>
                    <a href="index.php" class="invex-nav-child <?php echo invex_nav_active(['index.php', 'indexphplama.php'], $currentPage); ?>">Home Overview</a>
                </div>
            </div>

            <!-- Group 2: Orders, Bulk Tick & Reports -->
            <div class="invex-nav-group open <?php echo $gOrders ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Orders &amp; Reports</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="supplier_order.php" class="invex-nav-child <?php echo invex_nav_active('supplier_order.php', $currentPage); ?>">
                        <span>Incoming Orders &amp; Tick</span>
                        <?php if ($navOrderCount > 0): ?>
                            <span class="invex-nav-badge"><?php echo $navOrderCount; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="report_supplier.php" class="invex-nav-child <?php echo invex_nav_active('report_supplier.php', $currentPage); ?>">Supplier Report Generator</a>
                    <div class="invex-nav-subbranch">
                        <span class="invex-nav-sublabel">Direct Exports</span>
                        <a href="report_supplier.php?report_type=orders&amp;timeframe=all&amp;action=open_pdf" target="_blank" class="invex-nav-child">Open Orders PDF</a>
                        <a href="report_supplier.php?report_type=orders&amp;timeframe=all&amp;action=csv" class="invex-nav-child">Export Orders CSV</a>
                    </div>
                </div>
            </div>

            <!-- Group 3: Warehouse Stock & Pricing -->
            <div class="invex-nav-group open <?php echo $gStock ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Warehouse Stock</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="supplier_inventory.php" class="invex-nav-child <?php echo invex_nav_active('supplier_inventory.php', $currentPage); ?>">My Inventory</a>
                    <a href="supplier_stock_entry.php" class="invex-nav-child <?php echo invex_nav_active(['supplier_stock_entry.php', 'test.php'], $currentPage); ?>">Stock Entry</a>
                    <a href="supplierPriceNotification.php" class="invex-nav-child <?php echo invex_nav_active('supplierPriceNotification.php', $currentPage); ?>">Update Pricing</a>
                </div>
            </div>

            <!-- Group 4: Workspace & Account -->
            <div class="invex-nav-group open <?php echo $gAccount ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Workspace &amp; Account</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="posts.php" class="invex-nav-child <?php echo invex_nav_active('posts.php', $currentPage); ?>">Post &amp; Notice Board</a>
                    <a href="editprof_supplier.php" class="invex-nav-child <?php echo invex_nav_active('editprof_supplier.php', $currentPage); ?>">Edit Supplier Profile</a>
                    <a href="user_manual.php" class="invex-nav-child <?php echo invex_nav_active('user_manual.php', $currentPage); ?>">User Manual</a>
                    <a href="contact.php" class="invex-nav-child <?php echo invex_nav_active('contact.php', $currentPage); ?>">Contact Support</a>
                    <a href="aboutus.php" class="invex-nav-child <?php echo invex_nav_active('aboutus.php', $currentPage); ?>">About Invex</a>
                </div>
            </div>

        <?php else: ?>
            <?php
            $gOverview = invex_group_active(['index.php', 'indexphplama.php', 'dashboard.php', 'graph.php', 'login1.php', 'forgot_password.php', 'reset_password.php'], $currentPage);
            $gWorkspace = invex_group_active(['posts.php', 'pos.php'], $currentPage);
            $gResources = invex_group_active(['user_manual.php', 'contact.php', 'aboutus.php'], $currentPage);
            ?>

            <!-- Group 1: Overview & Portal -->
            <div class="invex-nav-group open <?php echo $gOverview ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Overview &amp; Portal</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="index.php" class="invex-nav-child <?php echo invex_nav_active(['index.php', 'indexphplama.php'], $currentPage); ?>">Home Overview</a>
                    <a href="dashboard.php" class="invex-nav-child <?php echo invex_nav_active(['dashboard.php', 'graph.php'], $currentPage); ?>">Live Stock Dashboard</a>
                    <a href="login1.php" class="invex-nav-child <?php echo invex_nav_active('login1.php', $currentPage); ?>">Portal Sign In</a>
                    <a href="forgot_password.php" class="invex-nav-child <?php echo invex_nav_active(['forgot_password.php', 'reset_password.php'], $currentPage); ?>">Forgot Password</a>
                </div>
            </div>

            <!-- Group 2: Workspace Tools -->
            <div class="invex-nav-group open <?php echo $gWorkspace ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Workspace Tools</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="posts.php" class="invex-nav-child <?php echo invex_nav_active('posts.php', $currentPage); ?>">Post &amp; Notice Board</a>
                    <a href="pos.php" class="invex-nav-child <?php echo invex_nav_active('pos.php', $currentPage); ?>">POS Terminal</a>
                </div>
            </div>

            <!-- Group 3: Help & Documentation -->
            <div class="invex-nav-group open <?php echo $gResources ? 'has-active' : ''; ?>">
                <button type="button" class="invex-nav-parent" onclick="invexToggleGroup(this)">
                    <span class="invex-nav-parent-left"><span class="invex-parent-dot"></span> Help &amp; Resources</span>
                    <span class="invex-caret"></span>
                </button>
                <div class="invex-nav-children">
                    <a href="user_manual.php" class="invex-nav-child <?php echo invex_nav_active('user_manual.php', $currentPage); ?>">User Manual</a>
                    <a href="contact.php" class="invex-nav-child <?php echo invex_nav_active('contact.php', $currentPage); ?>">Contact Support</a>
                    <a href="aboutus.php" class="invex-nav-child <?php echo invex_nav_active('aboutus.php', $currentPage); ?>">About Invex</a>
                </div>
            </div>
        <?php endif; ?>
    </nav>

    <div class="invex-sidebar-footer">
        <?php if ($currentRole && $currentUsername): ?>
            <div class="invex-user-card">
                <div class="invex-user-avatar"><?php echo htmlspecialchars($userInitial); ?></div>
                <div class="invex-user-details">
                    <span class="invex-user-name"><?php echo htmlspecialchars($currentUsername); ?></span>
                    <span class="invex-user-role"><?php echo htmlspecialchars($currentRole); ?> Account</span>
                </div>
            </div>
            <a href="logout.php" class="invex-sidebar-btn logout">Sign Out</a>
        <?php else: ?>
            <a href="login1.php" class="invex-sidebar-btn login">Sign In to Portal</a>
        <?php endif; ?>
    </div>
</aside>

<script>
function invexToggleSidebar() {
    var sb = document.getElementById('invexSidebar');
    var bd = document.getElementById('invexSidebarBackdrop');
    if (sb) sb.classList.toggle('open');
    if (bd) bd.classList.toggle('open');
}

function invexToggleGroup(btn) {
    if (!btn || !btn.parentElement) return;
    btn.parentElement.classList.toggle('open');
}

function invexToggleAllGroups() {
    var groups = document.querySelectorAll('#invexSidebarNav .invex-nav-group');
    var anyClosed = false;
    for (var i = 0; i < groups.length; i++) {
        if (!groups[i].classList.contains('open')) {
            anyClosed = true;
            break;
        }
    }
    for (var j = 0; j < groups.length; j++) {
        if (anyClosed) {
            groups[j].classList.add('open');
        } else {
            groups[j].classList.remove('open');
        }
    }
}
</script>
