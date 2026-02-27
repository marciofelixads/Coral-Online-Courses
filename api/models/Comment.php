<?php
/**
 * Comment Model
 */

class Comment {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getAll($filters = []) {
        $sql = "SELECT c.*, u.name as user_name, u.avatar as user_avatar, u.role as user_role,
                (SELECT COUNT(*) FROM comment_likes WHERE comment_id = c.id) as likes_count,
                (SELECT COUNT(*) FROM comment_likes cl JOIN users ul ON cl.user_id = ul.id WHERE cl.comment_id = c.id AND ul.role = 'instructor') as instructor_liked
                FROM comments c 
                JOIN users u ON c.user_id = u.id 
                WHERE 1=1";
        $params = [];
        
        if (isset($filters['lesson_id'])) {
            $sql .= " AND c.lesson_id = ?";
            $params[] = $filters['lesson_id'];
        }

        if (isset($filters['parent_id'])) {
            $sql .= " AND c.parent_id = ?";
            $params[] = $filters['parent_id'];
        } else if (!isset($filters['all'])) {
            $sql .= " AND c.parent_id IS NULL";
        }
        
        $sql .= " ORDER BY c.created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $comments = $stmt->fetchAll();

        // If it's a list of main comments, let's fetch replies for each
        if (!isset($filters['parent_id'])) {
            foreach ($comments as &$comment) {
                $comment['replies'] = $this->getAll(['parent_id' => $comment['id']]);
            }
        }
        
        return $comments;
    }
    
    public function create($userId, $lessonId, $text, $parentId = null) {
        $stmt = $this->db->prepare("INSERT INTO comments (user_id, lesson_id, text, parent_id) VALUES (?, ?, ?, ?)");
        $result = $stmt->execute([$userId, $lessonId, $text, $parentId]);
        return $result ? $this->db->lastInsertId() : false;
    }
    
    public function delete($id, $userId, $isAdminOrInstructor = false) {
        if ($isAdminOrInstructor) {
            $stmt = $this->db->prepare("DELETE FROM comments WHERE id = ?");
            return $stmt->execute([$id]);
        } else {
            $stmt = $this->db->prepare("DELETE FROM comments WHERE id = ? AND user_id = ?");
            return $stmt->execute([$id, $userId]);
        }
    }

    public function like($commentId, $userId) {
        $stmt = $this->db->prepare("SELECT id FROM comment_likes WHERE comment_id = ? AND user_id = ?");
        $stmt->execute([$commentId, $userId]);
        if ($stmt->fetch()) return false; 
        
        $this->db->prepare("INSERT INTO comment_likes (comment_id, user_id) VALUES (?, ?)")->execute([$commentId, $userId]);
        $stmt = $this->db->prepare("UPDATE comments SET likes = likes + 1 WHERE id = ?");
        return $stmt->execute([$commentId]);
    }
}
