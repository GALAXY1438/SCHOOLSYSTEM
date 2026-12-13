# Configure SMS Gateway - Send Real SMS

## Current Status ✅
- SMS interface: Working
- Phone numbers: Retrieved correctly
- Message formatting: Working
- **SMS sending: Simulated (not real)**

The message "Sent: 1, Failed: 0" means the system is working, but no actual SMS was sent because the SMS gateway is not configured yet.

## Why No Real SMS?

The `sendSMS()` function in `send_results_sms.php` is currently a placeholder:

```php
function sendSMS($phone, $message) {
    // TODO: Integrate with your SMS gateway
    
    // For now, return true to simulate successful sending
    return true;  // ← This is why it says "Sent: 1"
}
```

## Configure Real SMS Sending

### Option 1: Africa's Talking (Recommended for Kenya) 🇰🇪

#### Step 1: Sign Up
1. Go to https://africastalking.com/
2. Create an account
3. Get your credentials:
   - Username (e.g., "sandbox" for testing)
   - API Key (from dashboard)

#### Step 2: Install SDK
Open terminal in your project folder:
```bash
cd C:\xampp\htdocs\Humanresourse\sms
composer require africastalking/africastalking
```

#### Step 3: Update sendSMS() Function
Open `send_results_sms.php` and replace the `sendSMS()` function (around line 200):

```php
function sendSMS($phone, $message) {
    require_once __DIR__ . '/vendor/autoload.php';
    
    // Your Africa's Talking credentials
    $username = "sandbox";  // Use "sandbox" for testing, your username for production
    $apiKey = "YOUR_API_KEY_HERE";  // Get from africastalking.com dashboard
    
    try {
        $AT = new AfricasTalking\SDK\AfricasTalking($username, $apiKey);
        $sms = $AT->sms();
        
        $result = $sms->send([
            'to' => $phone,
            'message' => $message,
            // 'from' => 'YOUR_SHORTCODE'  // Optional: Your sender ID
        ]);
        
        // Check if SMS was sent successfully
        if (isset($result['SMSMessageData']['Recipients'][0])) {
            $status = $result['SMSMessageData']['Recipients'][0]['status'];
            return $status === 'Success';
        }
        
        return false;
        
    } catch (Exception $e) {
        // Log error for debugging
        error_log("SMS Error: " . $e->getMessage());
        return false;
    }
}
```

#### Step 4: Test with Sandbox
Africa's Talking provides a sandbox for testing:
- Sandbox phone numbers: Use test numbers from their dashboard
- No real SMS sent, but you can see delivery status
- Free for testing

#### Step 5: Go Live
1. Add credits to your account
2. Change username from "sandbox" to your actual username
3. Test with 1-2 real numbers first
4. Then send to all students

### Option 2: Twilio (International)

#### Step 1: Sign Up
1. Go to https://www.twilio.com/
2. Create account and get:
   - Account SID
   - Auth Token
   - Twilio Phone Number

#### Step 2: Install SDK
```bash
cd C:\xampp\htdocs\Humanresourse\sms
composer require twilio/sdk
```

#### Step 3: Update sendSMS() Function
```php
function sendSMS($phone, $message) {
    require_once __DIR__ . '/vendor/autoload.php';
    
    $sid = "YOUR_ACCOUNT_SID";
    $token = "YOUR_AUTH_TOKEN";
    $twilioNumber = "YOUR_TWILIO_NUMBER";  // e.g., +15551234567
    
    try {
        $client = new Twilio\Rest\Client($sid, $token);
        
        $result = $client->messages->create(
            $phone,  // To
            [
                'from' => $twilioNumber,
                'body' => $message
            ]
        );
        
        return $result->status !== 'failed';
        
    } catch (Exception $e) {
        error_log("SMS Error: " . $e->getMessage());
        return false;
    }
}
```

### Option 3: Custom SMS Gateway

If you have your own SMS provider, use their API:

```php
function sendSMS($phone, $message) {
    $apiUrl = "https://your-sms-gateway.com/api/send";
    $apiKey = "YOUR_API_KEY";
    
    $data = [
        'phone' => $phone,
        'message' => $message,
        'api_key' => $apiKey
    ];
    
    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Adjust based on your API's success response
    return $httpCode === 200;
}
```

## Testing Checklist

### Before Sending Real SMS:

- [ ] SMS gateway account created
- [ ] API credentials obtained
- [ ] SDK installed via Composer
- [ ] `sendSMS()` function updated
- [ ] Test with sandbox/test numbers first
- [ ] Verify phone numbers are in correct format (+254...)
- [ ] Check account has sufficient credits
- [ ] Test with 1-2 real numbers
- [ ] Monitor delivery status in gateway dashboard

## Cost Considerations

### Africa's Talking (Kenya)
- ~KES 0.80 per SMS (~$0.006 USD)
- Bulk discounts available
- Pay as you go

### Twilio
- ~$0.01-0.05 per SMS
- Varies by country
- Monthly fees may apply

### Example Cost
- 100 students × 1 SMS each = 100 SMS
- Africa's Talking: ~KES 80 (~$0.60 USD)
- Twilio: ~$1-5 USD

## Troubleshooting

### "Sent: 1" but no SMS received?
✅ This is normal! The placeholder function returns `true`.
→ Configure SMS gateway to send real SMS.

### Composer not found?
1. Download Composer: https://getcomposer.org/download/
2. Install globally
3. Restart terminal
4. Run `composer require` command

### SMS gateway errors?
- Check API credentials are correct
- Verify account has credits
- Check phone number format (+254...)
- Review gateway dashboard for errors
- Check error logs: `error_log()` messages

### Phone numbers not in correct format?
Update in database:
```sql
UPDATE parents 
SET phone = CONCAT('+254', SUBSTRING(phone, -9))
WHERE phone NOT LIKE '+%';
```

## Security Best Practices

### Store Credentials Securely
Don't hardcode credentials! Use environment variables:

**Create `.env` file:**
```
SMS_USERNAME=your_username
SMS_API_KEY=your_api_key
```

**Update sendSMS():**
```php
function sendSMS($phone, $message) {
    $username = getenv('SMS_USERNAME');
    $apiKey = getenv('SMS_API_KEY');
    
    // ... rest of code
}
```

**Load .env in config:**
```php
// In config/database.php or similar
$dotenv = parse_ini_file(__DIR__ . '/../.env');
foreach ($dotenv as $key => $value) {
    putenv("$key=$value");
}
```

## Next Steps

1. **Choose SMS Gateway**: Africa's Talking (Kenya) or Twilio (International)
2. **Sign Up**: Create account and get credentials
3. **Install SDK**: Run composer command
4. **Update Function**: Replace `sendSMS()` with real implementation
5. **Test**: Send to 1-2 numbers first
6. **Go Live**: Send to all students!

## Quick Start (Africa's Talking)

```bash
# 1. Install SDK
cd C:\xampp\htdocs\Humanresourse\sms
composer require africastalking/africastalking

# 2. Get credentials from africastalking.com

# 3. Update sendSMS() function in send_results_sms.php

# 4. Test!
```

## Support

- **Africa's Talking**: https://help.africastalking.com/
- **Twilio**: https://support.twilio.com/
- **Composer**: https://getcomposer.org/doc/

---

**Current Status**: SMS interface working, phone numbers correct, ready for gateway configuration! 🚀
