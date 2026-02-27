<?php
/**
 * Authentication Controller
 * Handles login, register, and password recovery
 */

class AuthController {
    private $userModel;
    private $emailService;
    
    public function __construct() {
        $this->userModel = new User();
        $this->emailService = new EmailService();
    }
    
    /**
     * User registration
     */
    public function register() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validation
        if (!isset($data['name']) || !isset($data['email']) || !isset($data['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Nome, email e senha são obrigatórios']);
            return;
        }
        
        // Validate email
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Email inválido']);
            return;
        }
        
        // Validate password length
        if (strlen($data['password']) < 6) {
            http_response_code(400);
            echo json_encode(['error' => 'A senha deve ter no mínimo 6 caracteres']);
            return;
        }
        
        // Create user
        $userId = $this->userModel->create(
            $data['name'],
            $data['email'],
            $data['password'],
            $data['role'] ?? 'student'
        );
        
        if (!$userId) {
            http_response_code(409);
            echo json_encode(['error' => 'Email já cadastrado']);
            return;
        }
        
        // Send welcome email
        $this->emailService->sendWelcomeEmail($data['email'], $data['name']);
        
        // Generate JWT token
        $token = JWTHandler::encode($userId, $data['email'], $data['role'] ?? 'student');
        
        http_response_code(201);
        echo json_encode([
            'message' => 'Usuário criado com sucesso',
            'token' => $token,
            'user' => [
                'id' => $userId,
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'] ?? 'student'
            ]
        ]);
    }
    
    /**
     * User login
     */
    public function login() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validation
        if (!isset($data['email']) || !isset($data['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Email e senha são obrigatórios']);
            return;
        }
        
        // Verify credentials
        $user = $this->userModel->verifyPassword($data['email'], $data['password']);
        
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'Credenciais inválidas']);
            return;
        }
        
        // Check if user is active
        if ($user['status'] !== 'active') {
            http_response_code(403);
            echo json_encode(['error' => 'Conta inativa ou suspensa']);
            return;
        }
        
        // Generate JWT token
        $token = JWTHandler::encode($user['id'], $user['email'], $user['role']);
        
        echo json_encode([
            'message' => 'Login realizado com sucesso',
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role'],
                'avatar' => $user['avatar']
            ]
        ]);
    }
    
    /**
     * Request password reset
     */
    public function forgotPassword() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['email'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Email é obrigatório']);
            return;
        }
        
        $result = $this->userModel->generateResetToken($data['email']);
        
        if (!$result) {
            // Don't reveal if email exists or not for security
            echo json_encode(['message' => 'Se o email existir, você receberá instruções de recuperação']);
            return;
        }
        
        // Send reset email
        $emailSent = $this->emailService->sendPasswordReset(
            $data['email'],
            $result['user']['name'],
            $result['token']
        );
        
        if ($emailSent) {
            echo json_encode(['message' => 'Email de recuperação enviado com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao enviar email. Tente novamente mais tarde.']);
        }
    }
    
    /**
     * Reset password with token
     */
    public function resetPassword() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['token']) || !isset($data['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Token e nova senha são obrigatórios']);
            return;
        }
        
        if (strlen($data['password']) < 6) {
            http_response_code(400);
            echo json_encode(['error' => 'A senha deve ter no mínimo 6 caracteres']);
            return;
        }
        
        $result = $this->userModel->resetPassword($data['token'], $data['password']);
        
        if (!$result) {
            http_response_code(400);
            echo json_encode(['error' => 'Token inválido ou expirado']);
            return;
        }
        
        echo json_encode(['message' => 'Senha redefinida com sucesso']);
    }
    
    /**
     * Get current user profile
     */
    public function me() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Token inválido ou expirado']);
            return;
        }
        
        $user = $this->userModel->findById($userData['userId']);
        
        if (!$user) {
            http_response_code(404);
            echo json_encode(['error' => 'Usuário não encontrado']);
            return;
        }
        
        echo json_encode(['user' => $user]);
    }

    /**
     * Update user profile
     */
    public function updateProfile() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, whatsapp = ? WHERE id = ?");
        $result = $stmt->execute([
            $data['name'],
            $data['email'],
            $data['whatsapp'] ?? null,
            $userData['userId']
        ]);

        if ($result) {
            echo json_encode(['message' => 'Perfil atualizado com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar perfil']);
        }
    }

    /**
     * Update user password
     */
    public function updatePassword() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        
        // Verify current password first
        $user = $this->userModel->findById($userData['userId']);
        if (!password_verify($data['current_password'], $user['password'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Senha atual incorreta']);
            return;
        }

        // Update to new password
        $newHash = password_hash($data['new_password'], PASSWORD_DEFAULT);
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $result = $stmt->execute([$newHash, $userData['userId']]);

        if ($result) {
            echo json_encode(['message' => 'Senha atualizada com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar senha']);
        }
    }
    /**
     * Upload user avatar
     */
    public function uploadAvatar() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }

        if (!isset($_FILES['avatar'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Nenhuma imagem enviada']);
            return;
        }

        $file = $_FILES['avatar'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        
        if (!in_array($file['type'], $allowedTypes)) {
            http_response_code(400);
            echo json_encode(['error' => 'Formato de imagem inválido. Use JPG, PNG, GIF ou WEBP.']);
            return;
        }

        if ($file['size'] > 5 * 1024 * 1024) { // 5MB
            http_response_code(400);
            echo json_encode(['error' => 'A imagem deve ter no máximo 5MB']);
            return;
        }

        $uploadDir = __DIR__ . '/../uploads/avatars/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = $userData['userId'] . '_' . time() . '.' . $extension;
        $targetPath = $uploadDir . $fileName;

        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            // Generate full URL
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'];
            $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
            $scriptDir = str_replace('\\', '/', $scriptDir);
            $baseUrl = $protocol . '://' . $host . $scriptDir;
            
            $avatarUrl = $baseUrl . '/uploads/avatars/' . $fileName;
            
            $this->userModel->update($userData['userId'], ['avatar' => $avatarUrl]);
            
            echo json_encode([
                'message' => 'Avatar atualizado com sucesso',
                'url' => $avatarUrl
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao salvar a imagem']);
        }
    }
    /**
     * Admin delete user
     */
    public function deleteUser($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        if ($this->userModel->delete($id)) {
            echo json_encode(['message' => 'Usuário removido com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao remover usuário']);
        }
    }
}
