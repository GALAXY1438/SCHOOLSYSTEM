# SMS Integration Guide

## Overview
The SMS functionality allows you to send exam results to parents via SMS. The system is designed to work with popular SMS gateways like Africa's Talking, Twilio, or any other SMS provider.

## Features
- Select exam to send results for
- View list of students with results
- See which parents have phone numbers registered
- Select individual students or all students
- Preview SMS message before sending
- Track sent/failed/no phone statistics
- Position rankings included in SMS
- Individual subject marks and grades
- Overall performance summary

## SMS Message Format
```
Dear Parent,

Results for [Student Name] ([Admission Number])
[Exam Name]

Position: [Position]
Total: [Total Marks] marks
Average: [Average %]%

Subjects:
- [Subject 1]: [Marks]/[Total] (Grade [Grade])
- [Subject 2]: [Marks]/[Total] (Grade [Grade])
...

Thank you.
```

## Setup Instructions

### 1. Database Setup (Optional)
Run the SQL file to create SMS log table for tracking:
```sql
mysql -u root -p sms < create_sms_log_table.sql
```

### 2. SMS Gateway Integration

#### Option A: Africa's Talking (Recommended for Kenya)

1. Sign up at https://africastalking.com/
2. Get your API credentials (username and API key)
3. Install the SDK:
```bash
composer require africastalking/africastalking
```

4. Update the `sendSMS()` function in `send_results_sms.php`:
```php
function sendSMS($phone, $message) {
    require_once 'vendor/autoload.php';
    
    $username = "YOUR_USERNAME";
    $apiKey = "YOUR_API_KEY";
    
    $AT = new AfricasTalking\SDK\AfricasTalking($username, $apiKey);
    $sms = $AT->sms();
    
    try {
        $result = $sms->send([
            'to' => $phone,
            'message' => $message,
            'from' => 'YOUR_SHORTCODE' // Optional
        ]);
        
        return isset($result['SMSMessageData']['Recipients'][0]['status']) && 
               $result['SMSMessageData']['Recipients'][0]['status'] === 'Success';
    } catch (Exception $e) {
        error_log("SMS Error: " . $e->getMessage());
        return false;
    }
}
```

#### Option B: Twilio

1. Sign up at https://www.twilio.com/
2. Get your Account SID, Auth Token, and Phone Number
3. Install the SDK:
```bash
composer require twilio/sdk
```

4. Update the `sendSMS()` function:
```php
function sendSMS($phone, $message) {
    require_once 'vendor/autoload.php';
    
    $sid = "YOUR_ACCOUNT_SID";
    $token = "YOUR_AUTH_TOKEN";
    $twilioNumber = "YOUR_TWILIO_NUMBER";
    
    $client = new Twilio\Rest\Client($sid, $token);
    
    try {
        $message = $client->messages->create(
            $phone,
            [
                'from' => $twilioNumber,
                'body' => $message
            ]
        );
        
        return $message->status !== 'failed';
    } catch (Exception $e) {
        error_log("SMS Error: " . $e->getMessage());
        return false;
    }
}
```

#### Option C: Custom SMS Gateway

If you have a custom SMS gateway, update the `sendSMS()` function with your API:
```php
function sendSMS($phone, $message) {
    $apiUrl = "YOUR_SMS_GATEWAY_URL";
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
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return $httpCode === 200;
}
```

### 3. Parent Phone Numbers

Ensure parents have phone numbers registered in the system:
- Phone numbers are stored in the `users` table (linked via `parents` and `student_parents` tables)
- Primary parent contact is used (where `is_primary = 1`)
- Students without parent phone numbers will be disabled in the selection list

### 4. Testing

1. Test with a single student first
2. Use the "Preview SMS" button to see the message format
3. Verify phone numbers are in correct format (e.g., +254712345678 for Kenya)
4. Check SMS gateway logs for delivery status

## Phone Number Format

Ensure phone numbers are in international format:
- Kenya: +254712345678
- Uganda: +256712345678
- Tanzania: +255712345678
- Rwanda: +250712345678

## Cost Considerations

- SMS costs vary by provider (typically $0.01-$0.05 per SMS)
- Each result SMS is approximately 160-300 characters (1-2 SMS units)
- Budget accordingly for bulk sending
- Consider sending only to selected students if needed

## Troubleshooting

### SMS not sending
1. Check API credentials are correct
2. Verify phone numbers are in correct format
3. Check SMS gateway account balance
4. Review error logs in `error_log` or SMS gateway dashboard

### Parent phone numbers missing
1. Ensure parents are linked to students in `student_parents` table
2. Set `is_primary = 1` for the main contact
3. Add phone numbers to parent user accounts

### SMS preview not showing
1. Ensure exam has results entered
2. Check student has position calculated
3. Verify subject results exist

## Security Notes

- Store API credentials in environment variables or config files (not in code)
- Use HTTPS for all API calls
- Validate phone numbers before sending
- Implement rate limiting to prevent abuse
- Log all SMS sending attempts for audit trail

## Support

For SMS gateway specific issues:
- Africa's Talking: https://help.africastalking.com/
- Twilio: https://support.twilio.com/

For system issues, contact your system administrator.
