# SMS Feature - Quick Start Guide

## 🚀 Getting Started in 3 Steps

### Step 1: Access the SMS Feature
1. Login as Super Admin
2. Go to **Exam Management** (new_exams.php)
3. Click the **"Send SMS"** tab

### Step 2: Select Exam and Students
1. Choose an exam from the dropdown
2. Review the student list (shows position, marks, parent phone)
3. Select students individually OR click "Select All"
4. Click **"Preview SMS"** to see the message format

### Step 3: Send SMS
1. Click **"Send SMS to Selected"**
2. Confirm the action
3. Wait for completion message
4. Review statistics (sent/failed/no phone)

## 📱 SMS Message Example

```
Dear Parent,

Results for John Doe (ADM001)
Mid Term - Grade 5 - Term 1

Position: 3
Total: 450 marks
Average: 90.0%

Subjects:
- Mathematics: 95/100 (Grade 7)
- English: 90/100 (Grade 7)
- Science: 88/100 (Grade 6)
- Social Studies: 92/100 (Grade 7)
- Kiswahili: 85/100 (Grade 6)

Thank you.
```

## ⚙️ SMS Gateway Setup (Required)

### For Africa's Talking (Kenya)
```php
// In send_results_sms.php, update sendSMS() function:
function sendSMS($phone, $message) {
    require_once 'vendor/autoload.php';
    
    $username = "YOUR_USERNAME";  // From africastalking.com
    $apiKey = "YOUR_API_KEY";      // From africastalking.com
    
    $AT = new AfricasTalking\SDK\AfricasTalking($username, $apiKey);
    $sms = $AT->sms();
    
    try {
        $result = $sms->send([
            'to' => $phone,
            'message' => $message
        ]);
        return isset($result['SMSMessageData']['Recipients'][0]['status']) && 
               $result['SMSMessageData']['Recipients'][0]['status'] === 'Success';
    } catch (Exception $e) {
        return false;
    }
}
```

### Install SDK
```bash
cd sms
composer require africastalking/africastalking
```

## 📋 Prerequisites Checklist

- [ ] Parents have user accounts
- [ ] Parents linked to students (student_parents table)
- [ ] Parent phone numbers added (users.phone field)
- [ ] Phone numbers in international format (+254...)
- [ ] Exam results entered and positions calculated
- [ ] SMS gateway account created
- [ ] SMS gateway credentials configured
- [ ] Composer installed (for SDK)

## 🔧 Troubleshooting

### "No parent phone number" showing?
- Add phone number to parent's user account
- Ensure parent is linked as primary contact (is_primary = 1)
- Use international format: +254712345678

### SMS not sending?
- Check SMS gateway credentials
- Verify account has credits/balance
- Check phone number format
- Review error logs

### No students showing?
- Ensure exam has results entered
- Check positions are calculated
- Verify students are active

## 💰 Cost Estimate

- Africa's Talking: ~KES 0.80 per SMS
- Each result SMS: 1-2 SMS units
- 100 students ≈ KES 160 (~$1.20 USD)

## 📚 Full Documentation

- **Integration Guide**: SMS_INTEGRATION_README.md
- **Feature Details**: SMS_FEATURE_COMPLETE.md
- **Database Setup**: create_sms_log_table.sql

## 🎯 Current Status

✅ UI Complete
✅ Database Queries Working  
✅ Message Formatting Done
✅ Selection & Preview Working
⚠️ SMS Gateway: Needs Configuration

**Next Step**: Configure your SMS gateway credentials in the `sendSMS()` function!
