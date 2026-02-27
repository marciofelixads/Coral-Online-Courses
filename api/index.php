<?php
/**
 * EAD LMS API
 * Main entry point for all API requests
 */

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Set runtime limits (upload_max_filesize and post_max_size must be in php.ini)
ini_set('memory_limit', '512M');
ini_set('max_execution_time', '300');
ini_set('max_input_time', '300');

// Set headers for CORS - MUST BE BEFORE ANYTHING ELSE
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
header("Access-Control-Allow-Origin: $origin");
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Credentials: true');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

header('Content-Type: application/json; charset=utf-8');

// Load dependencies first
require_once __DIR__ . '/vendor/autoload.php';

// Load environment variables
try {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
    $dotenv->load();
} catch (Exception $e) {
    // Continue even if .env fails
}

// Load remaining dependencies
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/config/JWTHandler.php';
require_once __DIR__ . '/config/EmailService.php';
require_once __DIR__ . '/models/User.php';
require_once __DIR__ . '/models/Course.php';
require_once __DIR__ . '/models/Progress.php';
require_once __DIR__ . '/models/Doubt.php';
require_once __DIR__ . '/models/Comment.php';
require_once __DIR__ . '/models/SupportTicket.php';
require_once __DIR__ . '/models/Notification.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/CourseController.php';
require_once __DIR__ . '/controllers/ProgressController.php';
require_once __DIR__ . '/controllers/DoubtController.php';
require_once __DIR__ . '/controllers/CommentController.php';
require_once __DIR__ . '/controllers/SupportController.php';
require_once __DIR__ . '/controllers/SettingsController.php';
require_once __DIR__ . '/controllers/NotificationController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/Router.php';

// Create router
$router = new Router();

// =====================================================
// AUTHENTICATION ROUTES
// =====================================================
$authController = new AuthController();

$router->post('/auth/register', function () use ($authController) {
    $authController->register();
});

$router->post('/auth/login', function () use ($authController) {
    $authController->login();
});

$router->post('/auth/forgot-password', function () use ($authController) {
    $authController->forgotPassword();
});

$router->post('/auth/reset-password', function () use ($authController) {
    $authController->resetPassword();
});

$router->post('/upload/avatar', function () use ($authController) {
    $authController->uploadAvatar();
});

$router->get('/auth/me', function () use ($authController) {
    $authController->me();
});

// =====================================================
// COURSE ROUTES
// =====================================================
$courseController = new CourseController();

$router->get('/courses', function () use ($courseController) {
    $courseController->index();
});

$router->get('/courses/{id}', function ($id) use ($courseController) {
    $courseController->show($id);
});

$router->get('/courses/{id}/content', function ($id) use ($courseController) {
    $courseController->getContent($id);
});

$router->get('/courses/{id}/stats', function ($id) use ($courseController) {
    $courseController->stats($id);
});

// Admin routes
$router->post('/admin/courses', function () use ($courseController) {
    $courseController->create();
});

$router->put('/admin/courses/{id}', function ($id) use ($courseController) {
    $courseController->update($id);
});

$router->post('/admin/courses/{id}', function ($id) use ($courseController) {
    $courseController->update($id);
});

$router->delete('/admin/courses/{id}', function ($id) use ($courseController) {
    $courseController->delete($id);
});

$router->get('/admin/stats', function () {
    $userData = JWTHandler::verifyToken();
    if (!$userData || $userData['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Acesso negado']);
        return;
    }

    $db = Database::getInstance();

    // Basic Totals
    $totalStudents = $db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $totalCourses = $db->query("SELECT COUNT(*) FROM courses")->fetchColumn();
    $totalCertificates = $db->query("SELECT COUNT(*) FROM certificates")->fetchColumn();

    // Top Students: Users with most completed lessons
    // We fetch name, avatar, and count of completed lessons
    try {
        $stmtStudents = $db->query("
            SELECT u.name, u.avatar, 
                   (SELECT COUNT(*) FROM progress p WHERE p.user_id = u.id AND p.completed = 1) as activity_score
            FROM users u 
            WHERE u.role = 'student'
            ORDER BY activity_score DESC 
            LIMIT 5
        ");
        $topStudents = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $topStudents = [];
    }

    // Top Courses: Courses with most enrollments
    try {
        $stmtCourses = $db->query("
            SELECT c.title, COUNT(e.id) as views
            FROM courses c 
            LEFT JOIN enrollments e ON c.id = e.course_id 
            GROUP BY c.id 
            ORDER BY views DESC 
            LIMIT 4
        ");
        $topCourses = $stmtCourses->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $topCourses = [];
    }

    // Active Users (last 15 mins) - Only Students
    $activeNow = $db->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND last_active_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)")->fetchColumn();

    echo json_encode([
        'total_students' => $totalStudents,
        'total_courses' => $totalCourses,
        'total_certificates' => $totalCertificates,
        'top_students' => $topStudents,
        'top_courses' => $topCourses,
        'active_now' => $activeNow
    ]);
});

// =====================================================
// SUPPORT ROUTES
// =====================================================
$supportController = new SupportController();

$router->get('/support/tickets', function () use ($supportController) {
    $supportController->index();
});

$router->get('/support/tickets/{id}', function ($id) use ($supportController) {
    $supportController->show($id);
});

$router->post('/support/tickets', function () use ($supportController) {
    $supportController->create();
});

$router->put('/support/tickets/{id}/status', function ($id) use ($supportController) {
    $supportController->updateStatus($id);
});

$router->post('/support/tickets/{id}/replies', function ($id) use ($supportController) {
    $supportController->addReply($id);
});

$router->delete('/admin/support/tickets/{id}', function ($id) use ($supportController) {
    $supportController->delete($id);
});

// =====================================================
// NOTIFICATION ROUTES
// =====================================================
$notificationController = new NotificationController();

$router->get('/notifications', function () use ($notificationController) {
    $notificationController->index();
});

$router->post('/notifications/{id}/read', function ($id) use ($notificationController) {
    $notificationController->markAsRead($id);
});

$router->post('/notifications/read-all', function () use ($notificationController) {
    $notificationController->markAllAsRead();
});

$router->get('/admin/users', function () {
    $userData = JWTHandler::verifyToken();
    if (!$userData || $userData['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Acesso negado']);
        return;
    }

    $db = Database::getInstance();
    $users = $db->query("SELECT id, name, email, whatsapp, role, avatar, status, created_at as joinedAt FROM users")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($users as &$u) {
        $stmt = $db->prepare("SELECT c.id, c.title, c.thumbnail FROM enrollments e JOIN courses c ON e.course_id = c.id WHERE e.user_id = ?");
        $stmt->execute([$u['id']]);
        $u['enrolled_courses'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode(['users' => $users]);
});

$router->delete('/admin/users/{id}', function ($id) use ($authController) {
    $authController->deleteUser($id);
});

$router->put('/auth/me', function () use ($authController) {
    $authController->updateProfile();
});

$router->put('/auth/me/password', function () use ($authController) {
    $authController->updatePassword();
});

// =====================================================
// ADMIN MANAGEMENT ROUTES
// =====================================================
$adminController = new AdminController();

$router->get('/admin/admins', function () use ($adminController) {
    $adminController->listAdmins();
});

$router->post('/admin/admins', function () use ($adminController) {
    $adminController->createAdmin();
});

$router->put('/admin/admins/{id}', function ($id) use ($adminController) {
    $adminController->updateAdmin($id);
});

$router->delete('/admin/admins/{id}', function ($id) use ($adminController) {
    $adminController->deleteAdmin($id);
});

$router->post('/admin/admins/{id}/toggle-status', function ($id) use ($adminController) {
    $adminController->toggleAdminStatus($id);
});

// Module routes
$router->post('/admin/courses/{courseId}/modules', function ($courseId) {
    // ... logic remains in index.php or we can use controller, but for simplicity:
    $userData = JWTHandler::verifyToken();
    if (!$userData || !in_array($userData['role'], ['admin', 'instructor'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Acesso negado']);
        return;
    }
    $data = json_decode(file_get_contents('php://input'), true);
    $db = Database::getInstance();
    $stmt = $db->prepare("INSERT INTO modules (course_id, title, order_index) VALUES (?, ?, ?)");
    $stmt->execute([$courseId, $data['title'], $data['order_index'] ?? 1]);
    $moduleId = $db->lastInsertId();

    // NOTIFICAR ALUNOS
    try {
        $courseStmt = $db->prepare("SELECT title FROM courses WHERE id = ?");
        $courseStmt->execute([$courseId]);
        $courseTitle = $courseStmt->fetchColumn();

        $notifModel = new Notification();
        $notifModel->notifyAllStudents(
            "Novo módulo liberado!",
            "O módulo \"" . $data['title'] . "\" foi adicionado ao curso " . $courseTitle,
            'course',
            "/course/" . $courseId
        );
    } catch (Exception $e) {
    }

    echo json_encode(['message' => 'Módulo criado', 'module_id' => $moduleId]);
});

$router->put('/admin/modules/{id}', function ($id) use ($courseController) {
    $courseController->updateModule($id);
});

$router->delete('/admin/modules/{id}', function ($id) use ($courseController) {
    $courseController->deleteModule($id);
});

// Lesson routes
$router->post('/admin/modules/{moduleId}/lessons', function ($moduleId) use ($courseController) {
    $courseController->createLesson($moduleId);
});

$router->put('/admin/lessons/{id}', function ($id) use ($courseController) {
    $courseController->updateLesson($id);
});

$router->post('/admin/lessons/{id}', function ($id) use ($courseController) {
    $courseController->updateLesson($id);
});

$router->delete('/admin/lessons/{id}', function ($id) use ($courseController) {
    $courseController->deleteLesson($id);
});

// =====================================================
// PROGRESS ROUTES
// =====================================================
$progressController = new ProgressController();

$router->post('/progress/update', function () use ($progressController) {
    $progressController->update();
});

$router->get('/progress/course/{courseId}', function ($courseId) use ($progressController) {
    $progressController->getCourseProgress($courseId);
});

$router->get('/progress/lesson/{lessonId}', function ($lessonId) use ($progressController) {
    $progressController->getLessonProgress($lessonId);
});

$router->get('/progress/stats', function () use ($progressController) {
    $progressController->getStats();
});

$router->get('/validate/certificate/{code}', function ($code) use ($progressController) {
    $progressController->validate($code);
});

$router->get('/progress/certificates', function () use ($progressController) {


    $progressController->getCertificates();
});

$router->get('/admin/certificates', function () use ($progressController) {
    $progressController->getAllCertificates();
});

$router->post('/enrollments', function () use ($progressController) {
    $progressController->enroll();
});

$router->get('/enrollments', function () use ($progressController) {
    $progressController->getEnrollments();
});

// =====================================================
// DOUBTS ROUTES
// =====================================================
$doubtController = new DoubtController();

$router->get('/doubts', function () use ($doubtController) {
    $doubtController->index();
});

$router->get('/doubts/{id}', function ($id) use ($doubtController) {
    $doubtController->show($id);
});

$router->post('/doubts', function () use ($doubtController) {
    $doubtController->create();
});

$router->post('/doubts/{id}/reply', function ($id) use ($doubtController) {
    $doubtController->reply($id);
});

$router->put('/doubts/{id}/status', function ($id) use ($doubtController) {
    $doubtController->updateStatus($id);
});

$router->delete('/doubts/{id}', function ($id) use ($doubtController) {
    $doubtController->delete($id);
});

// =====================================================
// FAVORITES & MATERIALS
// =====================================================
$router->get('/favorites', function () use ($courseController) {
    $courseController->getFavorites();
});

$router->post('/favorites/toggle/{lessonId}', function ($lessonId) use ($courseController) {
    $courseController->toggleFavorite($lessonId);
});

$router->get('/lessons/{id}/materials', function ($id) use ($courseController) {
    $courseController->getMaterials($id);
});

// =====================================================
// COMMENTS ROUTES
// =====================================================
$commentController = new CommentController();

$router->get('/comments', function () use ($commentController) {
    $commentController->index();
});

$router->post('/comments', function () use ($commentController) {
    $commentController->create();
});

$router->post('/comments/{id}/like', function ($id) use ($commentController) {
    $commentController->like($id);
});

$router->delete('/comments/{id}', function ($id) use ($commentController) {
    $commentController->delete($id);
});

// =====================================================
// SETTINGS ROUTES
// =====================================================
$settingsController = new SettingsController();

$router->get('/admin/settings', function () use ($settingsController) {
    $settingsController->getSettings();
});

$router->get('/settings/public', function () use ($settingsController) {
    $settingsController->getPublicSettings();
});

$router->post('/admin/settings', function () use ($settingsController) {
    $settingsController->updateSettings();
});

// =====================================================
// HEALTH CHECK
// =====================================================
$router->get('/health', function () {
    echo json_encode([
        'status' => 'ok',
        'timestamp' => date('Y-m-d H:i:s'),
        'version' => '1.0.0'
    ]);
});

// =====================================================
// ERROR HANDLER
// =====================================================
set_exception_handler(function ($exception) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => $exception->getMessage()
    ]);
});

// Dispatch request
try {
    $router->dispatch();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ]);
}
