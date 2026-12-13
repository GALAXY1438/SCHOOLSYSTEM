<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../phpmailer/PHPMailer.php';
require_once __DIR__ . '/../phpmailer/SMTP.php';
require_once __DIR__ . '/../phpmailer/Exception.php';

function sendEmail($db, $to, $subject, $body, $isHTML = true) {
    $mail = null;
    try {
        // Get SMTP configuration
        $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'email'");
        $smtp_config = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$smtp_config) {
            throw new Exception("SMTP configuration not found. Please configure SMTP settings first.");
        }
        
        $smtp_data = json_decode($smtp_config['api_key'], true);
        
        if (!$smtp_data) {
            throw new Exception("Invalid SMTP configuration data.");
        }
        
        // Create PHPMailer instance
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host = $smtp_data['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = $smtp_data['smtp_username'];
        $mail->Password = $smtp_data['smtp_password'];
        
        // Set encryption
        if ($smtp_data['smtp_encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($smtp_data['smtp_encryption'] === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }
        
        $mail->Port = $smtp_data['smtp_port'];
        
        // Recipients
        $mail->setFrom($smtp_data['from_email'], $smtp_data['from_name']);
        
        // Support multiple recipients
        if (is_array($to)) {
            foreach ($to as $recipient) {
                $mail->addAddress($recipient);
            }
        } else {
            $mail->addAddress($to);
        }
        
        // Content
        $mail->isHTML($isHTML);
        $mail->Subject = $subject;
        $mail->Body = $body;
        
        if ($isHTML) {
            $mail->AltBody = strip_tags($body);
        }
        
        // Send email
        $mail->send();
        return ['success' => true, 'message' => 'Email sent successfully'];
        
    } catch (Exception $e) {
        $error_message = $mail ? $mail->ErrorInfo : $e->getMessage();
        return ['success' => false, 'message' => "Email could not be sent. Error: {$error_message}"];
    }
}
