<!-- Material Bottom Navigation (Mobile Only) -->
<style>
    /* Bottom Navigation Styles */
    .teacher-bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: white;
        box-shadow: 0 -2px 4px rgba(0,0,0,0.1);
        display: flex;
        justify-content: space-around;
        padding: 10px 0 14px 0;
        z-index: 1000;
        width: 100%;
    }
    
    .teacher-bottom-nav .nav-item {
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
    
    .teacher-bottom-nav .nav-item.active {
        color: #673ab7;
    }
    
    .teacher-bottom-nav .nav-item .material-icons {
        font-size: 24px;
    }
    
    .teacher-bottom-nav .nav-item span {
        font-size: 10px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }
    
    /* Hide on desktop */
    @media (min-width: 769px) {
        .teacher-bottom-nav {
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

<div class="teacher-bottom-nav">
    <a href="teacher_dashboard.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_dashboard.php') ? 'active' : ''; ?>">
        <span class="material-icons">home</span>
        <span>Home</span>
    </a>
    <a href="my_classes.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_classes.php') ? 'active' : ''; ?>">
        <span class="material-icons">class</span>
        <span>Classes</span>
    </a>
    <a href="mark_attendance.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'mark_attendance.php') ? 'active' : ''; ?>">
        <span class="material-icons">how_to_reg</span>
        <span>Attend</span>
    </a>
    <a href="teacher_parent_chat.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_parent_chat.php') ? 'active' : ''; ?>">
        <span class="material-icons">chat</span>
        <span>Chat</span>
    </a>
    <a href="my_account.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_account.php') ? 'active' : ''; ?>">
        <span class="material-icons">person</span>
        <span>Profile</span>
    </a>
</div>
