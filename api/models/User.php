<?php
/**
 * User Model
 * Handles all user-related database operations
 */

class User {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Create a new user
     */
    public function create($name, $email, $password, $role = 'student') {
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        
        $stmt = $this->db->prepare("
            INSERT INTO users (name, email, password, role, status) 
            VALUES (?, ?, ?, ?, 'active')
        ");
        
        try {
            $stmt->execute([$name, $email, $hashedPassword, $role]);
            return $this->db->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) { // Duplicate entry
                return false;
            }
            throw $e;
        }
    }
    
    /**
     * Find user by email
     */
    public function findByEmail($email) {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch();
    }
    
    /**
     * Find user by ID
     */
    public function findById($id) {
        $stmt = $this->db->prepare("SELECT id, name, email, whatsapp, role, status, avatar, created_at FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    
    /**
     * Verify password
     */
    public function verifyPassword($email, $password) {
        $user = $this->findByEmail($email);
        
        if (!$user) {
            return false;
        }
        
        if (password_verify($password, $user['password'])) {
            return $user;
        }
        
        return false;
    }
    
    /**
     * Generate password reset token
     */
    public function generateResetToken($email) {
        $user = $this->findByEmail($email);
        
        if (!$user) {
            return false;
        }
        
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        $stmt = $this->db->prepare("
            UPDATE users 
            SET reset_token = ?, reset_token_expires = ? 
            WHERE email = ?
        ");
        
        $stmt->execute([$token, $expires, $email]);
        
        return ['token' => $token, 'user' => $user];
    }
    
    /**
     * Verify reset token
     */
    public function verifyResetToken($token) {
        $stmt = $this->db->prepare("
            SELECT * FROM users 
            WHERE reset_token = ? 
            AND reset_token_expires > NOW()
        ");
        
        $stmt->execute([$token]);
        return $stmt->fetch();
    }
    
    /**
     * Reset password
     */
    public function resetPassword($token, $newPassword) {
        $user = $this->verifyResetToken($token);
        
        if (!$user) {
            return false;
        }
        
        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
        
        $stmt = $this->db->prepare("
            UPDATE users 
            SET password = ?, reset_token = NULL, reset_token_expires = NULL 
            WHERE id = ?
        ");
        
        return $stmt->execute([$hashedPassword, $user['id']]);
    }
    
    /**
     * Update user profile
     */
    public function update($id, $data) {
        $fields = [];
        $values = [];
        
        $allowedFields = ['name', 'email', 'avatar', 'status'];
        
        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $values[] = $data[$field];
            }
        }
        
        if (empty($fields)) {
            return false;
        }
        
        $values[] = $id;
        
        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        
        return $stmt->execute($values);
    }
    
    /**
     * Get all users (admin only)
     */
    public function getAll($filters = []) {
        $sql = "SELECT id, name, email, role, status, created_at FROM users WHERE 1=1";
        $params = [];
        
        if (isset($filters['role'])) {
            $sql .= " AND role = ?";
            $params[] = $filters['role'];
        }
        
        if (isset($filters['status'])) {
            $sql .= " AND status = ?";
            $params[] = $filters['status'];
        }
        
        $sql .= " ORDER BY created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll();
    }
    /**
     * Update last_active_at timestamp
     */
    public function updateLastActive($id) {
        $stmt = $this->db->prepare("UPDATE users SET last_active_at = NOW() WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Get count of users active in the last X minutes
     */
    public function getActiveUsersCount($minutes = 15) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE role = 'student' AND last_active_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)");
        $stmt->execute([(int)$minutes]);
        return $stmt->fetchColumn();
    }
    /**
     * Delete user
     */
    public function delete($id) {
        try {
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");

            // Cleaning logic
            $this->db->prepare("DELETE FROM support_ticket_replies WHERE ticket_id IN (SELECT id FROM support_tickets WHERE user_id = ?)")->execute([$id]);
            $this->db->prepare("DELETE FROM support_ticket_replies WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM support_tickets WHERE user_id = ?")->execute([$id]);
            
            $this->db->prepare("DELETE FROM comment_likes WHERE comment_id IN (SELECT id FROM comments WHERE user_id = ?)")->execute([$id]);
            $this->db->prepare("DELETE FROM comment_likes WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM comments WHERE user_id = ?")->execute([$id]);
            
            $this->db->prepare("DELETE FROM doubt_replies WHERE doubt_id IN (SELECT id FROM doubts WHERE user_id = ?)")->execute([$id]);
            $this->db->prepare("DELETE FROM doubt_replies WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM doubts WHERE user_id = ?")->execute([$id]);
            
            $this->db->prepare("DELETE FROM lesson_favorites WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM user_progress WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM enrollments WHERE user_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM certificates WHERE user_id = ?")->execute([$id]);
            
            $stmt = $this->db->prepare("DELETE FROM users WHERE id = ?");
            $result = $stmt->execute([$id]);

            $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
            return $result;
        } catch (Exception $e) {
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
            throw new Exception("Falha ao remover registros do aluno: " . $e->getMessage());
        }
    }
}
