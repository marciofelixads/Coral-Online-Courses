<?php
/**
 * Doubt Model
 * Handles student doubts/questions system
 */

class Doubt {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Create a new doubt
     */
    public function create($userId, $lessonId, $text) {
        $stmt = $this->db->prepare("
            INSERT INTO doubts (user_id, lesson_id, text, status)
            VALUES (?, ?, ?, 'open')
        ");
        
        $result = $stmt->execute([$userId, $lessonId, $text]);
        return $result ? $this->db->lastInsertId() : false;
    }
    
    /**
     * Get all doubts with filters
     */
    public function getAll($filters = []) {
        $sql = "
            SELECT 
                d.*,
                u.name as user_name,
                u.email as user_email,
                l.title as lesson_title,
                m.title as module_title,
                c.title as course_title
            FROM doubts d
            JOIN users u ON d.user_id = u.id
            JOIN lessons l ON d.lesson_id = l.id
            JOIN modules m ON l.module_id = m.id
            JOIN courses c ON m.course_id = c.id
            WHERE 1=1
        ";
        $params = [];
        
        if (isset($filters['status'])) {
            $sql .= " AND d.status = ?";
            $params[] = $filters['status'];
        }
        
        if (isset($filters['user_id'])) {
            $sql .= " AND d.user_id = ?";
            $params[] = $filters['user_id'];
        }
        
        if (isset($filters['lesson_id'])) {
            $sql .= " AND d.lesson_id = ?";
            $params[] = $filters['lesson_id'];
        }
        
        $sql .= " ORDER BY d.created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $doubts = $stmt->fetchAll();

        // Attach replies to each doubt
        foreach ($doubts as &$doubt) {
            $stmtReply = $this->db->prepare("
                SELECT dr.*, u.name as user_name 
                FROM doubt_replies dr 
                JOIN users u ON dr.user_id = u.id 
                WHERE dr.doubt_id = ? 
                ORDER BY dr.created_at ASC
            ");
            $stmtReply->execute([$doubt['id']]);
            $doubt['replies'] = $stmtReply->fetchAll();
        }
        
        return $doubts;
    }
    
    /**
     * Get doubt by ID with replies
     */
    public function getById($id) {
        // Get doubt
        $stmt = $this->db->prepare("
            SELECT 
                d.*,
                u.name as user_name,
                u.email as user_email,
                l.title as lesson_title
            FROM doubts d
            JOIN users u ON d.user_id = u.id
            JOIN lessons l ON d.lesson_id = l.id
            WHERE d.id = ?
        ");
        $stmt->execute([$id]);
        $doubt = $stmt->fetch();
        
        if (!$doubt) {
            return null;
        }
        
        // Get replies
        $stmt = $this->db->prepare("
            SELECT 
                dr.*,
                u.name as user_name,
                u.role as user_role
            FROM doubt_replies dr
            JOIN users u ON dr.user_id = u.id
            WHERE dr.doubt_id = ?
            ORDER BY dr.created_at ASC
        ");
        $stmt->execute([$id]);
        $doubt['replies'] = $stmt->fetchAll();
        
        return $doubt;
    }
    
    /**
     * Add reply to doubt
     */
    public function addReply($doubtId, $userId, $text, $isInstructor = false) {
        $stmt = $this->db->prepare("
            INSERT INTO doubt_replies (doubt_id, user_id, text, is_instructor)
            VALUES (?, ?, ?, ?)
        ");
        
        $result = $stmt->execute([$doubtId, $userId, $text, $isInstructor]);
        
        if ($result && $isInstructor) {
            // Update doubt status to answered
            $this->updateStatus($doubtId, 'answered');
        }
        
        return $result;
    }
    
    /**
     * Update doubt status
     */
    public function updateStatus($id, $status) {
        $stmt = $this->db->prepare("
            UPDATE doubts 
            SET status = ? 
            WHERE id = ?
        ");
        
        return $stmt->execute([$status, $id]);
    }
    
    /**
     * Delete doubt
     */
    public function delete($id) {
        $stmt = $this->db->prepare("DELETE FROM doubts WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
