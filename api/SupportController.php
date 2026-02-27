<?php
/**
 * Support Controller
 */

class SupportController {
    private $ticketModel;
    
    public function __construct() {
        $this->ticketModel = new SupportTicket();
    }
    
    public function index() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        if ($userData['role'] === 'admin') {
            $tickets = $this->ticketModel->getAll();
        } else {
            $tickets = $this->ticketModel->getByUser($userData['userId']);
        }
        
        echo json_encode(['tickets' => $tickets]);
    }
    
    public function create() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (empty($data['subject']) || empty($data['category']) || empty($data['message'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Todos os campos são obrigatórios']);
            return;
        }
        
        $result = $this->ticketModel->create($userData['userId'], $data);
        
        if ($result) {
            echo json_encode(['message' => 'Chamado criado com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao criar chamado']);
        }
    }
    
    public function updateStatus($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data['status'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Status é obrigatório']);
            return;
        }
        
        $result = $this->ticketModel->updateStatus($id, $data['status']);
        
        if ($result) {
            echo json_encode(['message' => 'Status atualizado com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar status']);
        }
    }

    public function show($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }

        $ticket = $this->ticketModel->getById($id);
        if (!$ticket) {
            http_response_code(404);
            echo json_encode(['error' => 'Chamado não encontrado']);
            return;
        }

        // Only allow admin or the owner
        if ($userData['role'] !== 'admin' && $ticket['user_id'] != $userData['userId']) {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        $replies = $this->ticketModel->getReplies($id);

        echo json_encode([
            'ticket' => $ticket,
            'replies' => $replies
        ]);
    }

    public function addReply($ticketId) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data['message'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Mensagem é obrigatória']);
            return;
        }

        $ticket = $this->ticketModel->getById($ticketId);
        if (!$ticket) {
            http_response_code(404);
            echo json_encode(['error' => 'Chamado não encontrado']);
            return;
        }

        // Permissões: Admin ou Dono do chamado
        if ($userData['role'] !== 'admin' && $ticket['user_id'] != $userData['userId']) {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        $result = $this->ticketModel->addReply($ticketId, $userData['userId'], $data['message']);

        if ($result) {
            // Se for admin respondendo, altera o status para 'answered' (Respondido)
            if ($userData['role'] === 'admin') {
                $this->ticketModel->updateStatus($ticketId, 'answered');
                
                // NOTIFICAR ALUNO
                try {
                    $notifModel = new Notification();
                    $notifModel->create(
                        $ticket['user_id'],
                        "Novo suporte respondido",
                        "Você recebeu uma nova resposta no chamado: " . $ticket['subject'],
                        'support',
                        '/student/support'
                    );
                } catch (Exception $e) {}
            } else {
                // Se for aluno respondendo de volta
                if ($ticket['status'] === 'answered') {
                    $this->ticketModel->updateStatus($ticketId, 'in_progress');
                }
            }
            echo json_encode(['message' => 'Resposta enviada com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao enviar resposta']);
        }
    }
    public function delete($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }

        if ($this->ticketModel->delete($id)) {
            echo json_encode(['message' => 'Chamado removido com sucesso']);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao remover chamado']);
        }
    }
}
