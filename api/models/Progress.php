<?php
/**
 * Progress Model
 * Handles user progress tracking
 */

class Progress {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Update lesson progress
     */
    public function updateLessonProgress($userId, $lessonId, $courseId, $status, $progressPercentage = 0, $lastPosition = 0) {
        // Check if progress exists
        $stmt = $this->db->prepare("
            SELECT id FROM user_progress 
            WHERE user_id = ? AND lesson_id = ?
        ");
        $stmt->execute([$userId, $lessonId]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // Update existing progress
            $sql = "
                UPDATE user_progress 
                SET status = ?, 
                    progress_percentage = ?, 
                    last_position = ?,
                    completed_at = " . ($status === 'completed' ? 'NOW()' : 'completed_at') . "
                WHERE user_id = ? AND lesson_id = ?
            ";
            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute([$status, $progressPercentage, $lastPosition, $userId, $lessonId]);
        } else {
            // Create new progress
            $stmt = $this->db->prepare("
                INSERT INTO user_progress 
                (user_id, lesson_id, course_id, status, progress_percentage, last_position, completed_at)
                VALUES (?, ?, ?, ?, ?, ?, " . ($status === 'completed' ? 'NOW()' : 'NULL') . ")
            ");
            $result = $stmt->execute([$userId, $lessonId, $courseId, $status, $progressPercentage, $lastPosition]);
        }
        
        // Update course enrollment progress
        if ($result) {
            $this->updateCourseProgress($userId, $courseId);
        }
        
        return $result;
    }
    
    /**
     * Update overall course progress
     */
    /**
     * Update overall course progress
     */
    private function updateCourseProgress($userId, $courseId) {
        // Get total lessons in course
        $stmt = $this->db->prepare("
            SELECT COUNT(l.id) as total
            FROM lessons l
            JOIN modules m ON l.module_id = m.id
            WHERE m.course_id = ?
        ");
        $stmt->execute([$courseId]);
        $totalLessons = $stmt->fetch()['total'];
        
        if ($totalLessons == 0) {
            return;
        }
        
        // Get completed lessons
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as completed
            FROM user_progress
            WHERE user_id = ? AND course_id = ? AND status = 'completed'
        ");
        $stmt->execute([$userId, $courseId]);
        $completedLessons = $stmt->fetch()['completed'];
        
        // Calculate percentage
        $progressPercentage = round(($completedLessons / $totalLessons) * 100);
        
        // Check current enrollment status to set started_at if needed
        $checkStmt = $this->db->prepare("SELECT started_at FROM enrollments WHERE user_id = ? AND course_id = ?");
        $checkStmt->execute([$userId, $courseId]);
        $currentEnrollment = $checkStmt->fetch();
        
        $startedAtSql = "";
        $params = [];
        
        if ($currentEnrollment && is_null($currentEnrollment['started_at'])) {
            $startedAtSql = "started_at = NOW(),";
        }

        // Prepare update
        $completedAtSql = $progressPercentage >= 100 ? ", completed_at = NOW()" : "";
        
        $sql = "UPDATE enrollments SET " . $startedAtSql . " progress_percentage = ?, status = ?" . $completedAtSql . " WHERE user_id = ? AND course_id = ?";
        
        $status = $progressPercentage >= 100 ? 'completed' : 'active';
        $params[] = $progressPercentage;
        $params[] = $status;
        $params[] = $userId;
        $params[] = $courseId;
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        // If course completed, generate certificate
        if ($progressPercentage >= 100) {
            $this->generateCertificate($userId, $courseId);
        }
    }
    
    /**
     * Get user progress for a course
     */
    public function getCourseProgress($userId, $courseId) {
        $stmt = $this->db->prepare("
            SELECT 
                up.*,
                l.title as lesson_title,
                l.duration,
                m.title as module_title
            FROM user_progress up
            JOIN lessons l ON up.lesson_id = l.id
            JOIN modules m ON l.module_id = m.id
            WHERE up.user_id = ? AND up.course_id = ?
            ORDER BY m.order_index, l.order_index
        ");
        $stmt->execute([$userId, $courseId]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get lesson progress
     */
    public function getLessonProgress($userId, $lessonId) {
        $stmt = $this->db->prepare("
            SELECT * FROM user_progress 
            WHERE user_id = ? AND lesson_id = ?
        ");
        $stmt->execute([$userId, $lessonId]);
        return $stmt->fetch();
    }
    
    /**
     * Generate certificate
     */
    private function generateCertificate($userId, $courseId) {
        // Check if certificate already exists
        $stmt = $this->db->prepare("
            SELECT id FROM certificates 
            WHERE user_id = ? AND course_id = ?
        ");
        $stmt->execute([$userId, $courseId]);
        
        if ($stmt->fetch()) {
            return; // Certificate already exists
        }
        
        // Generate unique certificate code
        $code = strtoupper(bin2hex(random_bytes(8)));
        
        $stmt = $this->db->prepare("
            INSERT INTO certificates (user_id, course_id, certificate_code)
            VALUES (?, ?, ?)
        ");
        
        $stmt->execute([$userId, $courseId, $code]);
    }
    
    /**
     * Get user certificates
     */
    public function getUserCertificates($userId) {
        $stmt = $this->db->prepare("
            SELECT 
                c.*,
                co.title as course_title,
                co.instructor,
                co.hours
            FROM certificates c
            JOIN courses co ON c.course_id = co.id
            WHERE c.user_id = ?
            ORDER BY c.issued_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
