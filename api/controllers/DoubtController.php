<?php
/**
 * Doubt Controller
 * Handles student doubts/questions
 */

class DoubtController {
    private $doubtModel;
    
    public function __construct() {
        $this->doubtModel = new Doubt();
    }
    
    /**
     * Get all doubts
     */
    public function index() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $filters = [];
        
        // Students only see their own doubts
        if ($userData['role'] === 'student') {
            $filters['user_id'] = $userData['userId'];
        }
        
        // Apply query parameters
        if (isset($_GET['status'])) {
            $filters['status'] = $_GET['status'];
        }
        
        if (isset($_GET['lesson_id'])) {
            $filters['lesson_id'] = $_GET['lesson_id'];
        }
        
        $doubts = $this->doubtModel->getAll($filters);
        
        echo json_encode(['doubts' => $doubts]);
    }
    
    /**
     * Get single doubt with replies
     */
    public function show($id) {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $doubt = $this->doubtModel->getById($id);
        
        if (!$doubt) {
            http_response_code(404);
            echo json_encode(['error' => 'Dúvida não encontrada']);
            return;
        }
        
        // Check access permission
        if ($userData['role'] === 'student' && $doubt['user_id'] != $userData['userId']) {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        echo json_encode(['doubt' => $doubt]);
    }
    
    /**
     * Create new doubt
     */
    public function create() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validation
        if (!isset($data['lesson_id']) || !isset($data['text'])) {
            http_response_code(400);
            echo json_encode(['error' => 'lesson_id e texto são obrigatórios']);
            return;
        }
        
        $doubtId = $this->doubtModel->create(
            $userData['userId'],
            $data['lesson_id'],
            $data['text']
        );
        
        if (!$doubtId) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao criar dúvida']);
            return;
        }
        
        http_response_code(201);
        echo json_encode([
            'message' => 'Dúvida criada com sucesso',
            'doubt_id' => $doubtId
        ]);
    }
    
    /**
     * Add reply to doubt
     */
    public function reply($id) {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validation
        if (!isset($data['text'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Texto é obrigatório']);
            return;
        }
        
        // Check if doubt exists
        $doubt = $this->doubtModel->getById($id);
        
        if (!$doubt) {
            http_response_code(404);
            echo json_encode(['error' => 'Dúvida não encontrada']);
            return;
        }
        
        $isInstructor = in_array($userData['role'], ['admin', 'instructor']);
        
        $result = $this->doubtModel->addReply(
            $id,
            $userData['userId'],
            $data['text'],
            $isInstructor
        );
        
        if (!$result) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao adicionar resposta']);
            return;
        }
        
        http_response_code(201);
        echo json_encode(['message' => 'Resposta adicionada com sucesso']);
    }
    
    /**
     * Update doubt status
     */
    public function updateStatus($id) {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData || !in_array($userData['role'], ['admin', 'instructor'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['status'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Status é obrigatório']);
            return;
        }
        
        $result = $this->doubtModel->updateStatus($id, $data['status']);
        
        if (!$result) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar status']);
            return;
        }
        
        echo json_encode(['message' => 'Status atualizado com sucesso']);
    }
    
    /**
     * Delete doubt
     */
    public function delete($id) {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $doubt = $this->doubtModel->getById($id);
        
        if (!$doubt) {
            http_response_code(404);
            echo json_encode(['error' => 'Dúvida não encontrada']);
            return;
        }
        
        // Only owner, admin or instructor can delete
        if (!in_array($userData['role'], ['admin', 'instructor']) && $doubt['user_id'] != $userData['userId']) {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        $result = $this->doubtModel->delete($id);
        
        if (!$result) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao deletar dúvida']);
            return;
        }
        
        echo json_encode(['message' => 'Dúvida deletada com sucesso']);
    }
}
