<?php
/**
 * Admin Controller
 * Handles admin user management operations
 */

class AdminController
{
    private $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    /**
     * List all admin users
     */
    public function listAdmins()
    {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id, name, email, status, created_at, last_active_at FROM users WHERE role = 'admin' ORDER BY created_at DESC");
        $stmt->execute();
        $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['admins' => $admins]);
    }

    /**
     * Create new admin user
     */
    public function createAdmin()
    {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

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

        // Create admin user
        $userId = $this->userModel->create(
            $data['name'],
            $data['email'],
            $data['password'],
            'admin'
        );

        if (!$userId) {
            http_response_code(409);
            echo json_encode(['error' => 'Email já cadastrado']);
            return;
        }

        http_response_code(201);
        echo json_encode([
            'message' => 'Administrador criado com sucesso',
            'admin' => [
                'id' => $userId,
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => 'admin'
            ]
        ]);
    }

    /**
     * Update admin user
     */
    public function updateAdmin($id)
    {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);

        $db = Database::getInstance();

        // Check if admin exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin'");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Administrador não encontrado']);
            return;
        }

        // Update admin
        $updateFields = [];
        $params = [];

        if (isset($data['name'])) {
            $updateFields[] = "name = ?";
            $params[] = $data['name'];
        }

        if (isset($data['email'])) {
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                http_response_code(400);
                echo json_encode(['error' => 'Email inválido']);
                return;
            }
            $updateFields[] = "email = ?";
            $params[] = $data['email'];
        }

        if (isset($data['password']) && !empty($data['password'])) {
            if (strlen($data['password']) < 6) {
                http_response_code(400);
                echo json_encode(['error' => 'A senha deve ter no mínimo 6 caracteres']);
                return;
            }
            $updateFields[] = "password = ?";
            $params[] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        if (empty($updateFields)) {
            http_response_code(400);
            echo json_encode(['error' => 'Nenhum campo para atualizar']);
            return;
        }

        $params[] = $id;
        $sql = "UPDATE users SET " . implode(', ', $updateFields) . " WHERE id = ?";
        $stmt = $db->prepare($sql);
        $result = $stmt->execute($params);

        if ($result) {
            echo json_encode(['message' => 'Administrador atualizado com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar administrador']);
        }
    }

    /**
     * Delete admin user
     */
    public function deleteAdmin($id)
    {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        // Prevent self-deletion
        if ($userData['userId'] == $id) {
            http_response_code(400);
            echo json_encode(['error' => 'Você não pode deletar sua própria conta']);
            return;
        }

        $db = Database::getInstance();

        // Check if admin exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin'");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Administrador não encontrado']);
            return;
        }

        // Delete admin
        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $result = $stmt->execute([$id]);

        if ($result) {
            echo json_encode(['message' => 'Administrador removido com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao remover administrador']);
        }
    }

    /**
     * Toggle admin status (active/inactive)
     */
    public function toggleAdminStatus($id)
    {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        // Prevent self-deactivation
        if ($userData['userId'] == $id) {
            http_response_code(400);
            echo json_encode(['error' => 'Você não pode alterar o status da sua própria conta']);
            return;
        }

        $db = Database::getInstance();

        // Get current status
        $stmt = $db->prepare("SELECT status FROM users WHERE id = ? AND role = 'admin'");
        $stmt->execute([$id]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin) {
            http_response_code(404);
            echo json_encode(['error' => 'Administrador não encontrado']);
            return;
        }

        // Toggle status
        $newStatus = $admin['status'] === 'active' ? 'inactive' : 'active';
        $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
        $result = $stmt->execute([$newStatus, $id]);

        if ($result) {
            echo json_encode([
                'message' => 'Status atualizado com sucesso',
                'status' => $newStatus
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar status']);
        }
    }
}
