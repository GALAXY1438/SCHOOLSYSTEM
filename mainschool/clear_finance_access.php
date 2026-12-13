<?php
session_start();

// Clear finance access session
unset($_SESSION['finance_access_granted']);
unset($_SESSION['finance_access_time']);

echo "Finance access session cleared. <a href='finance.php'>Try accessing finance page now</a>";
?>