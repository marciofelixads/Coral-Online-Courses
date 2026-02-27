<?php
/**
 * Progress Controller
 * Handles user progress tracking
 */

class ProgressController {
    private $progressModel;
    private $courseModel;
    
    public function __construct() {
        $this->progressModel = new Progress();
        $this->courseModel = new Course();
    }
    
    /**
     * Update lesson progress
     */
    public function update() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validation
        if (!isset($data['lesson_id']) || !isset($data['course_id'])) {
            http_response_code(400);
            echo json_encode(['error' => 'lesson_id e course_id são obrigatórios']);
            return;
        }
        
        $status = $data['status'] ?? 'in_progress';
        $progressPercentage = $data['progress_percentage'] ?? 0;
        $lastPosition = $data['last_position'] ?? 0;
        
        $result = $this->progressModel->updateLessonProgress(
            $userData['userId'],
            $data['lesson_id'],
            $data['course_id'],
            $status,
            $progressPercentage,
            $lastPosition
        );
        
        if (!$result) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao atualizar progresso']);
            return;
        }
        
        echo json_encode(['message' => 'Progresso atualizado com sucesso']);
    }
    
    /**
     * Get course progress
     */
    public function getCourseProgress($courseId) {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $progress = $this->progressModel->getCourseProgress($userData['userId'], $courseId);
        
        echo json_encode(['progress' => $progress]);
    }
    
    /**
     * Get lesson progress
     */
    public function getLessonProgress($lessonId) {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $progress = $this->progressModel->getLessonProgress($userData['userId'], $lessonId);
        
        echo json_encode(['progress' => $progress ?? []]);
    }
    
    /**
     * Get user certificates
     */
    public function getCertificates() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $db = Database::getInstance();
        
        // Get certificates with complete data
        $stmt = $db->prepare("
            SELECT 
                c.id,
                c.certificate_code,
                c.course_id,
                c.user_id,
                c.issued_at,
                co.title as course_title,
                co.hours as course_hours,
                u.name as user_name,
                u.avatar as user_avatar,
                e.enrolled_at as started_at,
                c.issued_at as completed_at
            FROM certificates c
            JOIN courses co ON c.course_id = co.id
            JOIN users u ON c.user_id = u.id
            LEFT JOIN enrollments e ON e.course_id = c.course_id AND e.user_id = c.user_id
            WHERE c.user_id = ?
            ORDER BY c.issued_at DESC
        ");
        $stmt->execute([$userData['userId']]);
        $certificates = $stmt->fetchAll();

        
        // Get platform settings
        $settingsStmt = $db->query("SELECT setting_key, setting_value FROM platform_settings");
        $settingsRows = $settingsStmt->fetchAll();
        $settings = [];
        foreach ($settingsRows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        
        // Attach settings to each certificate
        foreach ($certificates as &$cert) {
            $cert['settings'] = $settings;
        }
        
        echo json_encode(['certificates' => $certificates]);
    }
    
    public function getAllCertificates() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData || ($userData['role'] !== 'admin' && $userData['role'] !== 'instructor')) {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        $db = Database::getInstance();
        $stmt = $db->query("
            SELECT 
                c.id, c.certificate_code, c.issued_at,
                u.name as user_name, u.email as user_email,
                co.title as course_title, co.hours,
                e.started_at, e.completed_at
            FROM certificates c
            JOIN users u ON c.user_id = u.id
            JOIN courses co ON c.course_id = co.id
            LEFT JOIN enrollments e ON e.course_id = c.course_id AND e.user_id = c.user_id
            ORDER BY c.issued_at DESC
        ");
        
        echo json_encode(['certificates' => $stmt->fetchAll()]);
    }
    
    /**
     * Enroll in course
     */
    public function enroll() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data && !empty($_POST)) $data = $_POST;
        
        if (!isset($data['course_id'])) {
            http_response_code(400);
            echo json_encode(['error' => 'course_id é obrigatório']);
            return;
        }
        
        $db = Database::getInstance();
        
        // Allowed to enroll others if admin/instructor
        $targetUserId = $userData['userId'];
        if (isset($data['target_user_id']) && in_array($userData['role'], ['admin', 'instructor'])) {
            $targetUserId = $data['target_user_id'];
        }

        // Update user data if provided (only for self or if admin providing target)
        if (isset($data['name']) || isset($data['whatsapp']) || isset($data['email'])) {
            $updateFields = [];
            $params = [];
            if (isset($data['name'])) { $updateFields[] = "name = ?"; $params[] = $data['name']; }
            if (isset($data['whatsapp'])) { $updateFields[] = "whatsapp = ?"; $params[] = $data['whatsapp']; }
            if (isset($data['email'])) { $updateFields[] = "email = ?"; $params[] = $data['email']; }
            
            if (!empty($updateFields)) {
                $params[] = $targetUserId;
                $db->prepare("UPDATE users SET " . implode(", ", $updateFields) . " WHERE id = ?")->execute($params);
            }
        }
        
        // Check if course exists
        $course = $this->courseModel->getById($data['course_id']);
        if (!$course) {
            http_response_code(404);
            echo json_encode(['error' => 'Curso não encontrado']);
            return;
        }
        
        // Check if already enrolled
        $stmt = $db->prepare("SELECT id FROM enrollments WHERE user_id = ? AND course_id = ?");
        $stmt->execute([$targetUserId, $data['course_id']]);
        
        if ($stmt->fetch()) {
            http_response_code(409);
            echo json_encode(['error' => 'Usuário já está matriculado neste curso']);
            return;
        }
        
        // Create enrollment
        $stmt = $db->prepare("INSERT INTO enrollments (user_id, course_id, status) VALUES (?, ?, 'active')");
        $result = $stmt->execute([$targetUserId, $data['course_id']]);
        
        if (!$result) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro ao matricular no curso']);
            return;
        }
        
        // Increment enrollment count
        $this->courseModel->incrementEnrollment($data['course_id']);
        
        http_response_code(201);
        echo json_encode(['message' => 'Matrícula realizada com sucesso']);
    }
    
    /**
     * Get user enrollments
     */
    public function getEnrollments() {
        $userData = JWTHandler::verifyToken();
        
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }
        
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT 
                e.*,
                c.title,
                c.description,
                c.thumbnail,
                c.instructor,
                c.category,
                c.hours
            FROM enrollments e
            JOIN courses c ON e.course_id = c.id
            WHERE e.user_id = ?
            ORDER BY e.enrolled_at DESC
        ");
        
        $stmt->execute([$userData['userId']]);
        $enrollments = $stmt->fetchAll();
        
        echo json_encode(['enrollments' => $enrollments]);
    }

    /**
     * Get user study statistics
     */
    public function getStats() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) {
            http_response_code(401);
            echo json_encode(['error' => 'Não autorizado']);
            return;
        }

        $db = Database::getInstance();
        
        // Sum last_position across all lessons to get total study seconds
        $stmt = $db->prepare("SELECT SUM(last_position) as total_seconds FROM user_progress WHERE user_id = ?");
        $stmt->execute([$userData['userId']]);
        $result = $stmt->fetch();
        $totalSeconds = $result ? (int)$result['total_seconds'] : 0;

        // Count enrolled courses
        $stmtEnroll = $db->prepare("SELECT COUNT(*) as count FROM enrollments WHERE user_id = ? AND status = 'active'");
        $stmtEnroll->execute([$userData['userId']]);
        $enrolledCount = $stmtEnroll->fetch()['count'];

        // Count certificates
        $stmtCert = $db->prepare("SELECT COUNT(*) as count FROM certificates WHERE user_id = ?");
        $stmtCert->execute([$userData['userId']]);
        $certCount = $stmtCert->fetch()['count'];

        echo json_encode([
            'study_seconds' => $totalSeconds,
            'enrolled_courses' => $enrolledCount,
            'certificates_count' => $certCount
        ]);
    }
    /**

     * Publicly validate a certificate by its code
     */
    public function validate($code) {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT 
                c.certificate_code,
                c.issued_at,
                co.title as course_title,
                co.hours as course_hours,
                u.name as user_name,
                e.enrolled_at as started_at,
                c.issued_at as completed_at
            FROM certificates c
            JOIN courses co ON c.course_id = co.id
            JOIN users u ON c.user_id = u.id
            LEFT JOIN enrollments e ON e.course_id = c.course_id AND e.user_id = c.user_id
            WHERE c.certificate_code = ?
        ");
        $stmt->execute([$code]);
        $cert = $stmt->fetch();

        if (!$cert) {
            http_response_code(404);
            echo json_encode(['error' => 'Certificado não encontrado']);
            return;
        }

        // Get platform settings for the visual certificate
        $settingsStmt = $db->query("SELECT setting_key, setting_value FROM platform_settings");
        $settingsRows = $settingsStmt->fetchAll();
        $settings = [];
        foreach ($settingsRows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        $cert['settings'] = $settings;

        echo json_encode(['certificate' => $cert]);
    }
}


