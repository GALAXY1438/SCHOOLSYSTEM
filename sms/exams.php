<?php
/**
 * OLD EXAM SYSTEM - REDIRECTING TO NEW SYSTEM
 * 
 * This file redirects users to the new exam system.
 * The old exam system had issues with saving results.
 * 
 * New system features:
 * 1. Proper academic year tracking
 * 2. 3 terms per year (Term 1, 2, 3)
 * 3. 3 exam types per term (Opener, Mid Term, End Term)
 * 4. Grade-based subject assignments
 * 5. Clean, error-free result saving
 * 6. CBC grading system (1-7 scale)
 */

// Redirect to new exam system
header('Location: new_exams.php');
exit;
?>