<?php
/**
 * School-Specific Configuration
 * 
 * IMPORTANT: Update this file for each school deployment!
 * 
 * When you copy the SMS folder to a new school's subdomain:
 * 1. Update SCHOOL_API_KEY with the key from super admin registration
 * 2. Update CENTRAL_API_URL if deploying to production
 * 3. Keep this file secure - don't commit API keys to version control
 */

// ============================================
// SCHOOL ACTIVATION SETTINGS
// ============================================

/**
 * Central API URL
 * 
 * Development: http://localhost/Humanresourse/superadmin/api/check_activation.php
 * Production:  https://api.yourdomain.com/api/check_activation.php
 */
define('CENTRAL_API_URL', 'http://localhost/Humanresourse/superadmin/api/check_activation.php');

/**
 * School API Key
 * 
 * Get this from super admin portal after registering the school
 * Each school has a unique API key
 * 
 * REPLACE 'YOUR_API_KEY_HERE' with the actual API key!
 */
define('SCHOOL_API_KEY', '6f6d8c18ee25bb63a13c8172d58ce0b02d7d0c34383ec8162c0e2a6492a75ca2');

/**
 * SMS Recharge API URL
 *
 * Points at the OWNER's super admin folder (never installed on this machine).
 * The owner holds the M-Pesa / PayHero credentials; this install only calls
 * the API with its SCHOOL_API_KEY.
 *
 * Development: http://localhost/Humanresourse/superadmin/api/sms_recharge.php
 * Production:  https://api.yourdomain.com/api/sms_recharge.php
 */
define('SMS_RECHARGE_API_URL', 'http://localhost/Humanresourse/superadmin/api/sms_recharge.php');

/**
 * Enable/Disable Activation Check
 * 
 * Set to false to disable activation checking (for testing)
 * Set to true to enable activation checking (for production)
 */
define('ENABLE_ACTIVATION_CHECK', true);

// ============================================
// DEPLOYMENT INSTRUCTIONS
// ============================================

/*
 * STEP-BY-STEP DEPLOYMENT:
 * 
 * 1. Register school in super admin portal
 *    - Go to: http://localhost/Humanresourse/superadmin/schools_api.php
 *    - Fill in school details
 *    - Copy the generated API key
 * 
 * 2. Create subdomain in cPanel
 *    - Subdomain: schoolname.yourdomain.com
 *    - Document root: /public_html/schoolname
 * 
 * 3. Copy SMS folder to subdomain
 *    - Upload entire sms folder to subdomain directory
 * 
 * 4. Create database
 *    - Use the database name you specified during registration
 *    - Import SMS database structure
 * 
 * 5. Update this file (config/school_config.php)
 *    - Set SCHOOL_API_KEY to the key from step 1
 *    - Update CENTRAL_API_URL for production
 * 
 * 6. Update database config (config/database.php)
 *    - Set database name, user, password
 * 
 * 7. Test activation
 *    - Visit the school's subdomain
 *    - Should work if activated
 *    - Deactivate from super admin to test blocking
 * 
 * DONE! The school is now deployed and controlled by super admin.
 */
