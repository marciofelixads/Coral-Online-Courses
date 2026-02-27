<?php
/**
 * Course Model
 * Handles all course-related database operations
 */

class Course {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Get all courses with filters
     */
    public function getAll($filters = [], $currentUserId = null) {
        $sql = "SELECT c.*, 
                (SELECT id FROM enrollments WHERE user_id = ? AND course_id = c.id LIMIT 1) as enrollment_id,
                (SELECT progress_percentage FROM enrollments WHERE user_id = ? AND course_id = c.id LIMIT 1) as progress_percentage
                FROM courses c WHERE 1=1";
        $params = [$currentUserId, $currentUserId];
        
        // Filter by status (students only see published)
        if (isset($filters['status'])) {
            $sql .= " AND c.status = ?";
            $params[] = $filters['status'];
        }
        
        // Filter by access type
        if (isset($filters['access_type'])) {
            $sql .= " AND c.access_type = ?";
            $params[] = $filters['access_type'];
        }
        
        // Filter by category
        if (isset($filters['category'])) {
            $sql .= " AND c.category = ?";
            $params[] = $filters['category'];
        }
        
        // Search by title
        if (isset($filters['search'])) {
            $sql .= " AND (c.title LIKE ? OR c.description LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $sql .= " ORDER BY c.created_at DESC";
        
        if (isset($filters['limit'])) {
            $sql .= " LIMIT ?";
            $params[] = (int)$filters['limit'];
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll();
    }
    
    /**
     * Get course by ID
     */
    public function getById($id) {
        $stmt = $this->db->prepare("SELECT * FROM courses WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    
    /**
     * Create new course
     */
    public function create($data) {
        $stmt = $this->db->prepare("
            INSERT INTO courses (
                title, description, category, instructor, instructor_id, 
                thumbnail, access_type, status, hours, price
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $result = $stmt->execute([
            $data['title'],
            $data['description'] ?? null,
            $data['category'] ?? null,
            $data['instructor'] ?? null,
            $data['instructor_id'] ?? null,
            $data['thumbnail'] ?? null,
            $data['access_type'] ?? 'free',
            $data['status'] ?? 'draft',
            $data['hours'] ?? 0,
            $data['price'] ?? 0
        ]);
        
        return $result ? $this->db->lastInsertId() : false;
    }
    
    /**
     * Update course
     */
    public function update($id, $data) {
        $fields = [];
        $values = [];
        
        $allowedFields = [
            'title', 'description', 'category', 'instructor', 'instructor_id',
            'thumbnail', 'access_type', 'status', 'hours', 'price'
        ];
        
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
        
        $sql = "UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        
        return $stmt->execute($values);
    }
    
    /**
     * Delete course
     */
    public function delete($id) {
        $stmt = $this->db->prepare("DELETE FROM courses WHERE id = ?");
        return $stmt->execute([$id]);
    }
    
    /**
     * Get course content (modules and lessons)
     */
    public function getContent($courseId) {
        $stmt = $this->db->prepare("SELECT * FROM modules WHERE course_id = ? ORDER BY order_index ASC");
        $stmt->execute([$courseId]);
        $modules = $stmt->fetchAll();
        
        foreach ($modules as &$module) {
            $stmt = $this->db->prepare("SELECT * FROM lessons WHERE module_id = ? ORDER BY order_index ASC");
            $stmt->execute([$module['id']]);
            $module['lessons'] = $stmt->fetchAll();
            
            foreach ($module['lessons'] as &$lesson) {
                $stmtMat = $this->db->prepare("SELECT * FROM materials WHERE lesson_id = ?");
                $stmtMat->execute([$lesson['id']]);
                $lesson['materials'] = $stmtMat->fetchAll();
            }
        }
        return $modules;
    }
    
    /**
     * Get course statistics
     */
    public function getStats($courseId) {
        $stats = [];
        
        // Total enrollments
        $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM enrollments WHERE course_id = ?");
        $stmt->execute([$courseId]);
        $stats['enrollments'] = $stmt->fetch()['total'];
        
        // Total lessons
        $stmt = $this->db->prepare("
            SELECT COUNT(l.id) as total 
            FROM lessons l
            JOIN modules m ON l.module_id = m.id
            WHERE m.course_id = ?
        ");
        $stmt->execute([$courseId]);
        $stats['lessons'] = $stmt->fetch()['total'];
        
        // Average progress
        $stmt = $this->db->prepare("
            SELECT AVG(progress_percentage) as avg_progress 
            FROM enrollments 
            WHERE course_id = ?
        ");
        $stmt->execute([$courseId]);
        $stats['avg_progress'] = round($stmt->fetch()['avg_progress'] ?? 0, 2);
        
        return $stats;
    }
    
    /**
     * Increment enrollment count
     */
    public function incrementEnrollment($courseId) {
        $stmt = $this->db->prepare("
            UPDATE courses 
            SET enrollment_count = enrollment_count + 1 
            WHERE id = ?
        ");
        return $stmt->execute([$courseId]);
    }

    /**
     * Recalculate total course workload based on lesson durations
     */
    public function recalculateWorkload($id) {
        $stmt = $this->db->prepare("
            SELECT SUM(l.duration) as total_seconds
            FROM lessons l
            JOIN modules m ON l.module_id = m.id
            WHERE m.course_id = ?
        ");
        $stmt->execute([$id]);
        $totalSeconds = $stmt->fetch()['total_seconds'] ?? 0;
        
        // Convert seconds to decimal hours (e.g. 3600s = 1.00h)
        $hours = round($totalSeconds / 3600, 2);
        
        $stmt = $this->db->prepare("UPDATE courses SET hours = ? WHERE id = ?");
        return $stmt->execute([$hours, $id]);
    }
}
