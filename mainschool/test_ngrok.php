<?php
// Simple test file to verify ngrok is working
echo "<!DOCTYPE html>";
echo "<html><head><title>Ngrok Test</title></head><body>";
echo "<h1>✓ Ngrok is working!</h1>";
echo "<p>Server Time: " . date('Y-m-d H:i:s') . "</p>";
echo "<p>PHP Version: " . phpversion() . "</p>";
echo "<p><a href='paymenttest.php'>Go to Payment Test (with .php)</a></p>";
echo "<p><a href='paymenttest'>Go to Payment Test (without .php)</a></p>";
echo "</body></html>";
?>
