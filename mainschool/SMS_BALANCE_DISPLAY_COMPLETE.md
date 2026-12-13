# SMS Balance Display - Complete Implementation

## Overview
The SMS balance is now displayed prominently on the notifications page for super admins. The system fetches balance from the BlessedTexts API and caches it for 1 hour to avoid excessive API calls.

## Features

### SMS Balance Card (Super Admin Only)
Located at the top of the notifications page, the SMS balance card displays:

1. **Current Balance** - Large, color-coded number showing available SMS credits
2. **Status Indicator** - Visual feedback based on balance level:
   - **Red (Critical)**: Balance < 500 SMS - "Critical: Balance is very low!"
   - **Orange (Warning)**: Balance < 1000 SMS - "Low Balance Warning"
   - **Green (Healthy)**: Balance >= 1000 SMS - "Balance is healthy"

3. **Visual Chart** - Circular progress indicator showing balance percentage
4. **Last Updated** - Timestamp showing when balance was last checked
5. **Action Buttons**:
   - **Refresh Balance** - Force refresh from API
   - **Send SMS** - Quick link to SMS page

### Caching System
- Balance is cached for 1 hour to reduce API calls
- Cache stored in `sms/cache/sms_balance_cache.json`
- Automatic refresh when cache expires
- Manual refresh available via "Refresh Balance" button

### API Integration
The system uses BlessedTexts API to fetch real-time balance:
- API endpoint: `https://api.blessedtexts.com/api/balance`
- Uses credentials from `api_settings` table
- 10-second timeout for API calls
- Error handling for connection issues

## Files Created

1. **sms/includes/sms_balance_helper.php** - Helper functions for balance checking:
   - `getSMSBalance($db)` - Fetch balance from API
   - `getCachedSMSBalance($db)` - Get cached balance or fetch if expired
   - `refreshSMSBalanceCache($db)` - Force refresh cache

2. **sms/cache/** - Cache directory for storing balance data:
   - `.htaccess` - Deny direct access
   - `index.php` - Prevent directory browsing
   - `sms_balance_cache.json` - Balance cache file (auto-created)

## Files Modified

1. **sms/notifications.php** - Added SMS balance display card
2. **sms/classes.php** - Fixed duplicate `session_start()` warning
3. **sms/subjects.php** - Fixed duplicate `session_start()` warning

## Session Warning Fix

Fixed the "session_start(): Ignoring session_start() because a session is already active" warning by:
- Removing duplicate `session_start()` calls in `classes.php`
- Removing duplicate `session_start()` calls in `subjects.php`
- Session is already started in `config/session.php` which is included in all pages

## Usage

### For Super Admins
1. Visit the notifications page: `http://localhost/Humanresourse/sms/notifications.php`
2. SMS balance card appears at the top of the page
3. Balance updates automatically every hour
4. Click "Refresh Balance" to force update
5. Click "Send SMS" to go to SMS sending page

### Balance Thresholds
Configure these in `sms/includes/sms_balance_helper.php`:
- Critical threshold: 500 SMS (red alert)
- Warning threshold: 1000 SMS (orange warning)
- Healthy: Above 1000 SMS (green status)

### API Configuration
Ensure SMS API is configured in the database:
```sql
SELECT * FROM api_settings WHERE api_type = 'sms';
```

Should have:
- `api_key` - Your BlessedTexts API key
- `api_secret` - Your BlessedTexts API secret

## Error Handling

The system handles various error scenarios:

1. **API Not Configured** - Shows message "SMS API not configured"
2. **Connection Error** - Shows "Connection error: [details]"
3. **API Error** - Shows "API error (HTTP [code])"
4. **Unknown Error** - Shows error message from API response

All errors are displayed in the balance card with appropriate styling.

## Security

- Balance data only visible to super_admin role
- Cache directory protected with .htaccess
- API credentials stored securely in database
- 10-second timeout prevents hanging requests

## Testing

1. **Check Balance Display**:
   - Login as super_admin
   - Visit notifications page
   - Verify balance card appears

2. **Test Refresh**:
   - Click "Refresh Balance" button
   - Verify balance updates

3. **Test Caching**:
   - Check `sms/cache/sms_balance_cache.json` file
   - Verify timestamp updates

4. **Test Error Handling**:
   - Temporarily disable API credentials
   - Verify error message displays

## Maintenance

### Clear Cache Manually
Delete the cache file:
```bash
rm sms/cache/sms_balance_cache.json
```

### Adjust Cache Duration
Edit `sms/includes/sms_balance_helper.php`:
```php
// Change 3600 (1 hour) to desired seconds
if (time() - $cache_time < 3600) {
```

### Change Thresholds
Edit the balance card display logic in `sms/notifications.php`:
```php
if ($balance < 500) // Critical
elseif ($balance < 1000) // Warning
else // Healthy
```

## Status
✅ SMS balance helper functions created
✅ Balance display card added to notifications page
✅ Caching system implemented
✅ API integration complete
✅ Error handling implemented
✅ Visual indicators (colors, chart) added
✅ Refresh functionality working
✅ Session warning fixed in classes.php
✅ Session warning fixed in subjects.php
✅ Super admin only access enforced
✅ Cache directory secured
