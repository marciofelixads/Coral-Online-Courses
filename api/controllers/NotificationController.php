<?php
/**
 * Notification Controller
 */

class NotificationController {
    private $notificationModel;
    
    public function __construct() {
        $this->notificationModel = new Notification();
    }
    
    public function index() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $notifications = $this->notificationModel->getByUser($userData['userId']);
        echo json_encode(['notifications' => $notifications]);
    }
    
    public function markAsRead($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $result = $this->notificationModel->markAsRead($id, $userData['userId']);
        echo json_encode(['success' => $result]);
    }

    public function markAllAsRead() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $result = $this->notificationModel->markAllAsRead($userData['userId']);
        echo json_encode(['success' => $result]);
    }
}
