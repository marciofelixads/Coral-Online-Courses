<?php
/**
 * Comment Controller
 */

class CommentController {
    private $commentModel;
    
    public function __construct() {
        $this->commentModel = new Comment();
    }
    
    public function index() {
        $filters = [];
        if (isset($_GET['lesson_id'])) $filters['lesson_id'] = $_GET['lesson_id'];
        
        $comments = $this->commentModel->getAll($filters);
        echo json_encode(['comments' => $comments]);
    }
    
    public function create() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401); echo json_encode(['error' => 'Não autorizado']); return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        if (!isset($data['lesson_id']) || !isset($data['text'])) {
            http_response_code(400); echo json_encode(['error' => 'Dados incompletos']); return;
        }
        
        $commentId = $this->commentModel->create($userData['userId'], $data['lesson_id'], $data['text'], $data['parent_id'] ?? null);
        if ($commentId) {
            http_response_code(201);
            echo json_encode(['message' => 'Comentário adicionado', 'id' => $commentId]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao salvar comentário']);
        }
    }
    
    public function delete($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401); echo json_encode(['error' => 'Não autorizado']); return;
        }
        
        $isPowerUser = in_array($userData['role'], ['admin', 'instructor']);
        $result = $this->commentModel->delete($id, $userData['userId'], $isPowerUser);
        if ($result) {
            echo json_encode(['message' => 'Comentário removido']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao remover']);
        }
    }
    public function like($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401); echo json_encode(['error' => 'Não autorizado']); return;
        }
        
        $result = $this->commentModel->like($id, $userData['userId']);
        if ($result) {
            echo json_encode(['message' => 'Curtida registrada', 'liked' => $result]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao processar curtida']);
        }
    }
}
