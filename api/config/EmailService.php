<?php
/**
 * Email Service using PHPMailer
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class EmailService {
    private $mailer;
    
    public function __construct() {
        $this->mailer = new PHPMailer(true);
        
        // Server settings
        $this->mailer->isSMTP();
        $this->mailer->Host = $_ENV['MAIL_HOST'] ?? 'smtp.gmail.com';
        $this->mailer->SMTPAuth = true;
        $this->mailer->Username = $_ENV['MAIL_USERNAME'] ?? '';
        $this->mailer->Password = $_ENV['MAIL_PASSWORD'] ?? '';
        
        // Auto-detect encryption based on port
        $port = $_ENV['MAIL_PORT'] ?? 587;
        if ($port == 465) {
            $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; // SSL
        } else {
            $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // TLS
        }
        $this->mailer->Port = $port;
        
        // Sender
        $this->mailer->setFrom(
            $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@ead.com',
            $_ENV['MAIL_FROM_NAME'] ?? 'EAD Platform'
        );
        
        $this->mailer->isHTML(true);
        $this->mailer->CharSet = 'UTF-8';
    }
    
    /**
     * Send password reset email
     */
    public function sendPasswordReset($email, $name, $resetToken) {
        try {
            $this->mailer->addAddress($email, $name);
            $this->mailer->Subject = 'Recuperação de Senha - EAD Platform';
            
            $resetLink = ($_ENV['APP_URL'] ?? 'http://localhost') . "/reset-password?token=$resetToken";
            
            $this->mailer->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <h2 style='color: #4F46E5;'>Recuperação de Senha</h2>
                    <p>Olá, <strong>$name</strong>!</p>
                    <p>Você solicitou a recuperação de senha. Clique no botão abaixo para redefinir sua senha:</p>
                    <div style='text-align: center; margin: 30px 0;'>
                        <a href='$resetLink' style='background-color: #4F46E5; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; display: inline-block;'>
                            Redefinir Senha
                        </a>
                    </div>
                    <p style='color: #666; font-size: 14px;'>Este link expira em 1 hora.</p>
                    <p style='color: #666; font-size: 14px;'>Se você não solicitou esta recuperação, ignore este email.</p>
                </div>
            ";
            
            $this->mailer->AltBody = "Olá, $name! Use este link para redefinir sua senha: $resetLink";
            
            $this->mailer->send();
            return true;
        } catch (Exception $e) {
            error_log("Email error: " . $this->mailer->ErrorInfo);
            return false;
        }
    }
    
    /**
     * Send welcome email
     */
    public function sendWelcomeEmail($email, $name) {
        try {
            $this->mailer->addAddress($email, $name);
            $this->mailer->Subject = 'Bem-vindo à EAD Platform!';
            
            $this->mailer->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                    <h2 style='color: #4F46E5;'>Bem-vindo à EAD Platform!</h2>
                    <p>Olá, <strong>$name</strong>!</p>
                    <p>Sua conta foi criada com sucesso. Estamos felizes em tê-lo conosco!</p>
                    <p>Comece a explorar nossos cursos e aprenda no seu próprio ritmo.</p>
                    <div style='text-align: center; margin: 30px 0;'>
                        <a href='" . ($_ENV['APP_URL'] ?? 'http://localhost') . "' style='background-color: #4F46E5; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; display: inline-block;'>
                            Acessar Plataforma
                        </a>
                    </div>
                </div>
            ";
            
            $this->mailer->send();
            return true;
        } catch (Exception $e) {
            error_log("Email error: " . $this->mailer->ErrorInfo);
            return false;
        }
    }
}
