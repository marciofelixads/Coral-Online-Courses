<?php
/**
 * SupportTicket Model
 */

class SupportTicket {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function create($userId, $data) {
        $stmt = $this->db->prepare("
            INSERT INTO support_tickets (user_id, subject, category, message, status) 
            VALUES (?, ?, ?, ?, 'open')
        ");
        
        return $stmt->execute([
            $userId,
            $data['subject'],
            $data['category'],
            $data['message']
        ]);
    }
    
    public function getByUser($userId) {
        $stmt = $this->db->prepare("
            SELECT * FROM support_tickets 
            WHERE user_id = ? 
            ORDER BY created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getAll() {
        $stmt = $this->db->query("
            SELECT t.*, u.name as user_name, u.email as user_email 
            FROM support_tickets t
            JOIN users u ON t.user_id = u.id
            ORDER BY t.created_at DESC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function updateStatus($id, $status) {
        $stmt = $this->db->prepare("UPDATE support_tickets SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $id]);
    }

    public function getById($id) {
        $stmt = $this->db->prepare("
            SELECT t.*, u.name as user_name, u.email as user_email 
            FROM support_tickets t
            JOIN users u ON t.user_id = u.id
            WHERE t.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    public function getReplies($ticketId) {
        $stmt = $this->db->prepare("
            SELECT r.*, u.name as user_name, u.avatar as user_avatar, u.role as user_role 
            FROM support_ticket_replies r
            JOIN users u ON r.user_id = u.id
            WHERE r.ticket_id = ?
            ORDER BY r.created_at ASC
        ");
        $stmt->execute([$ticketId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function addReply($ticketId, $userId, $message) {
        $stmt = $this->db->prepare("
            INSERT INTO support_ticket_replies (ticket_id, user_id, message) 
            VALUES (?, ?, ?)
        ");
        return $stmt->execute([$ticketId, $userId, $message]);
    }
    public function delete($id) {
        // Remover respostas antes para garantir integridade
        $this->db->prepare("DELETE FROM support_ticket_replies WHERE ticket_id = ?")->execute([$id]);
        $stmt = $this->db->prepare("DELETE FROM support_tickets WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
