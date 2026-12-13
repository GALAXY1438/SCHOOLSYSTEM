<!-- Material Bottom Navigation (Mobile Only) -->
<style>
    /* Bottom Navigation Styles */
    .parent-bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: white;
        box-shadow: 0 -2px 4px rgba(0,0,0,0.1);
        display: flex;
        justify-content: space-around;
        padding: 10px 0 14px 0;
        z-index: 9999;
        width: 100%;
        max-width: 100vw;
    }
    
    .parent-bottom-nav .nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 4px 8px;
        text-decoration: none;
        color: #757575;
        transition: color 0.3s;
        flex: 1;
        max-width: 80px;
        min-width: 0;
    }
    
    .parent-bottom-nav .nav-item.active {
        color: #4caf50;
    }
    
    .parent-bottom-nav .nav-item .material-icons {
        font-size: 24px;
    }
    
    .parent-bottom-nav .nav-item span {
        font-size: 10px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }
    
    /* Hide on desktop */
    @media (min-width: 769px) {
        .parent-bottom-nav {
            display: none;
        }
    }
    
    /* Add padding to body on mobile to prevent content being hidden */
    @media (max-width: 768px) {
        body {
            padding-bottom: 80px !important;
        }
    }
</style>

<?php
$current_page = basename($_SERVER['PHP_SELF']);
// Get first child ID for results link
$first_child_id = 0;
if (isset($children) && !empty($children)) {
    $first_child_id = $children[0]['id'];
}
?>

<div class="parent-bottom-nav">
    <a href="parent_dashboard.php" class="nav-item <?php echo ($current_page == 'parent_dashboard.php') ? 'active' : ''; ?>">
        <span class="material-icons">home</span>
        <span>Home</span>
    </a>
    <a href="my_children.php" class="nav-item <?php echo ($current_page == 'my_children.php') ? 'active' : ''; ?>">
        <span class="material-icons">groups</span>
        <span>Children</span>
    </a>
    <a href="parent_view_results.php<?php echo $first_child_id ? '?student_id='.$first_child_id : ''; ?>" class="nav-item <?php echo ($current_page == 'parent_view_results.php') ? 'active' : ''; ?>">
        <span class="material-icons">assessment</span>
        <span>Results</span>
    </a>
    <a href="parent_assignments.php" class="nav-item <?php echo ($current_page == 'parent_assignments.php') ? 'active' : ''; ?>">
        <span class="material-icons">assignment</span>
        <span>Homework</span>
    </a>
    <a href="profile.php" class="nav-item <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>">
        <span class="material-icons">person</span>
        <span>Profile</span>
    </a>
</div>
