<?php
/**
 * Course Controller
 * Handles course CRUD operations
 */

class CourseController {
    private $courseModel;
    
    public function __construct() {
        $this->courseModel = new Course();
    }
    
    public function index() {
        $userData = JWTHandler::verifyToken();
        $filters = [];
        if (!$userData || $userData['role'] === 'student') $filters['status'] = 'published';
        if (isset($_GET['category'])) $filters['category'] = $_GET['category'];
        if (isset($_GET['access_type'])) $filters['access_type'] = $_GET['access_type'];
        if (isset($_GET['search'])) $filters['search'] = $_GET['search'];
        if (isset($_GET['limit'])) $filters['limit'] = (int)$_GET['limit'];
        $courses = $this->courseModel->getAll($filters, $userData['userId'] ?? null);
        echo json_encode(['courses' => $courses]);
    }
    
    public function show($id) {
        $course = $this->courseModel->getById($id);
        if (!$course) { http_response_code(404); echo json_encode(['error' => 'Curso não encontrado']); return; }
        echo json_encode(['course' => $course]);
    }
    
    public function getContent($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) { http_response_code(401); echo json_encode(['error' => 'Não autorizado']); return; }

        $course = $this->courseModel->getById($id);
        if (!$course) { http_response_code(404); echo json_encode(['error' => 'Curso não encontrado']); return; }
        
        // Check enrollment if not admin/instructor
        if (!in_array($userData['role'], ['admin', 'instructor'])) {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id FROM enrollments WHERE user_id = ? AND course_id = ? AND status IN ('active', 'completed')");
            $stmt->execute([$userData['userId'], $id]);
            if (!$stmt->fetch()) {
                http_response_code(403);
                echo json_encode(['error' => 'Você precisa se matricular para acessar este conteúdo', 'needs_enrollment' => true]);
                return;
            }
        }

        $content = $this->courseModel->getContent($id);
        $db = Database::getInstance();
        // Include progress and materials for each lesson
        foreach ($content as &$module) {
            foreach ($module['lessons'] as &$lesson) {
                $lesson['materials'] = $this->getLessonMaterials($lesson['id']);
                
                $stmtProgress = $db->prepare("SELECT status, last_position FROM user_progress WHERE user_id = ? AND lesson_id = ?");
                $stmtProgress->execute([$userData['userId'], $lesson['id']]);
                $progress = $stmtProgress->fetch();
                $lesson['completed'] = ($progress && $progress['status'] === 'completed');
                $lesson['last_status'] = $progress ? $progress['status'] : 'not_started';
                $lesson['last_position'] = $progress ? (float)$progress['last_position'] : 0;
            }
        }
        echo json_encode(['course' => $course, 'modules' => $content]);
    }
    
    public function create() {
        $userData = JWTHandler::verifyToken();
        if (!$userData || !in_array($userData['role'], ['admin', 'instructor'])) {
            http_response_code(403); echo json_encode(['error' => 'Acesso negado']); return;
        }
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data && !empty($_POST)) $data = $_POST;
        if (!isset($data['title']) || empty($data['title'])) {
            http_response_code(400); echo json_encode(['error' => 'Título é obrigatório']); return;
        }
        if (isset($_FILES['thumbnail'])) $data['thumbnail'] = $this->handleFileUpload($_FILES['thumbnail']);
        $courseId = $this->courseModel->create($data);
        if (!$courseId) { http_response_code(500); echo json_encode(['error' => 'Erro ao criar curso']); return; }
        http_response_code(201);
        echo json_encode(['message' => 'Curso criado', 'course_id' => $courseId]);
    }
    
    public function update($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || !in_array($userData['role'], ['admin', 'instructor'])) {
            http_response_code(403); echo json_encode(['error' => 'Acesso negado']); return;
        }
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data && !empty($_POST)) $data = $_POST;
        if (isset($_FILES['thumbnail'])) $data['thumbnail'] = $this->handleFileUpload($_FILES['thumbnail']);
        $result = $this->courseModel->update($id, $data);
        if ($result) {
            $this->courseModel->recalculateWorkload($id);
            echo json_encode(['message' => 'Curso atualizado']);
        } else {
            http_response_code(500); echo json_encode(['error' => 'Erro ao atualizar']);
        }
    }
    
    public function delete($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403); echo json_encode(['error' => 'Acesso negado']); return;
        }
        $result = $this->courseModel->delete($id);
        if ($result) echo json_encode(['message' => 'Curso excluído']);
        else { http_response_code(500); echo json_encode(['error' => 'Erro ao excluir']); }
    }
    
    public function updateModule($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE modules SET title = ?, order_index = ? WHERE id = ?");
        $stmt->execute([$data['title'], $data['order_index'] ?? 1, $id]);
        echo json_encode(['message' => 'Módulo atualizado']);
    }

    public function deleteModule($id) {
        $db = Database::getInstance();
        $db->prepare("DELETE FROM modules WHERE id = ?")->execute([$id]);
        echo json_encode(['message' => 'Módulo excluído']);
    }

    public function createLesson($moduleId) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || !in_array($userData['role'], ['admin', 'instructor'])) {
            http_response_code(403); echo json_encode(['error' => 'Acesso negado']); return;
        }

        try {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            
            if (strpos($contentType, 'multipart/form-data') !== false) {
                // Check if PHP parsed it automatically
                if (empty($_POST) && empty($_FILES)) {
                    // Manual parsing required
                    $parsed = $this->parseMultipartFormData();
                    $data = $parsed['fields'];
                    $_FILES = $parsed['files']; // Populate global for handleFileUpload
                } else {
                    $data = $_POST;
                }
            } else {
                // JSON request
                if (!isset($GLOBALS['php_input_cache'])) {
                    $GLOBALS['php_input_cache'] = file_get_contents('php://input');
                }
                $input = $GLOBALS['php_input_cache'];
                
                $data = [];
                if (!empty($input)) {
                    $jsonData = json_decode($input, true);
                    if (is_array($jsonData)) {
                        $data = $jsonData;
                    }
                }
            }
            
            $db = Database::getInstance();

            if (!isset($data['title']) || empty(trim($data['title']))) {
                http_response_code(400); 
                echo json_encode([
                    'error' => 'Título é obrigatório', 
                    'debug' => [
                        'post' => $_POST,
                        'files' => array_keys($_FILES),
                        'contentType' => $contentType,
                        'data_received' => $data
                    ]
                ]); 
                return;
            }

            // Sync field name with frontend
            $fileFieldName = isset($_FILES['file']) ? 'file' : 'lesson_file';
            if (isset($_FILES[$fileFieldName])) {
                $data['content_url'] = $this->handleFileUpload($_FILES[$fileFieldName]);
            }

            // Mapping types
            $type = isset($data['type']) ? strtolower($data['type']) : 'video';
            if ($type === 'pdf' || $type === 'upload') $type = 'file';

            if ($type === 'video' && (!isset($data['duration']) || (int)$data['duration'] <= 0)) {
                if (isset($data['content_url']) && (strpos($data['content_url'], 'youtube.com') !== false || strpos($data['content_url'], 'youtu.be') !== false || strpos($data['content_url'], 'vimeo.com') !== false)) {
                    $data['duration'] = $this->getRemoteVideoDuration($data['content_url']);
                }
            }

            $stmt = $db->prepare("INSERT INTO lessons (module_id, title, description, type, duration, content_url, content_text, order_index) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $moduleId, 
                $data['title'], 
                $data['description'] ?? null,
                $type, 
                $data['duration'] ?? 0, 
                $data['content_url'] ?? '', 
                $data['content_text'] ?? null,
                $data['order_index'] ?? 1
            ]);
            
            $lessonId = $db->lastInsertId();
            
            if (isset($data['materials'])) {
                $materials = is_string($data['materials']) ? json_decode($data['materials'], true) : $data['materials'];
                if (is_array($materials)) $this->syncMaterials($lessonId, $materials);
            }

            $stmt = $db->prepare("SELECT course_id FROM modules WHERE id = ?");
            $stmt->execute([$moduleId]);
            $row = $stmt->fetch();
            if ($row) {
                $courseId = $row['course_id'];
                $this->courseModel->recalculateWorkload($courseId);
                
                // NOTIFICAR ALUNOS
                try {
                    $courseStmt = $db->prepare("SELECT title FROM courses WHERE id = ?");
                    $courseStmt->execute([$courseId]);
                    $courseTitle = $courseStmt->fetchColumn();
                    
                    $notifModel = new Notification();
                    $notifModel->notifyAllStudents(
                        "Nova aula disponível!",
                        "Uma nova aula acaba de ser postada: \"" . $data['title'] . "\" no curso " . $courseTitle,
                        'course',
                        "/course/" . $courseId
                    );
                } catch (Exception $e) {}
            }
            
            echo json_encode(['message' => 'Aula criada', 'lesson_id' => $lessonId, 'duration' => $data['duration'] ?? 0, 'content_url' => $data['content_url'] ?? '']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro interno ao salvar aula', 'message' => $e->getMessage()]);
        }
    }


    public function updateLesson($id) {
        $userData = JWTHandler::verifyToken();
        if (!$userData || !in_array($userData['role'], ['admin', 'instructor'])) {
            http_response_code(403); echo json_encode(['error' => 'Acesso negado']); return;
        }

        try {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            
            if (strpos($contentType, 'multipart/form-data') !== false) {
                if (empty($_POST) && empty($_FILES)) {
                    $parsed = $this->parseMultipartFormData();
                    $data = $parsed['fields'];
                    $_FILES = $parsed['files'];
                } else {
                    $data = $_POST;
                }
            } else {
                if (!isset($GLOBALS['php_input_cache'])) {
                    $GLOBALS['php_input_cache'] = file_get_contents('php://input');
                }
                $input = $GLOBALS['php_input_cache'];
                
                $data = [];
                if (!empty($input)) {
                    $jsonData = json_decode($input, true);
                    if (is_array($jsonData)) {
                        $data = $jsonData;
                    }
                }
            }
            
            $db = Database::getInstance();

            $fileFieldName = isset($_FILES['file']) ? 'file' : 'lesson_file';
            if (isset($_FILES[$fileFieldName])) {
                $data['content_url'] = $this->handleFileUpload($_FILES[$fileFieldName]);
            }

            $type = isset($data['type']) ? strtolower($data['type']) : 'video';
            if ($type === 'pdf' || $type === 'upload') $type = 'file';

            if ($type === 'video' && (!isset($data['duration']) || (int)$data['duration'] <= 0)) {
                if (isset($data['content_url']) && (strpos($data['content_url'], 'youtube.com') !== false || strpos($data['content_url'], 'youtu.be') !== false || strpos($data['content_url'], 'vimeo.com') !== false)) {
                    $data['duration'] = $this->getRemoteVideoDuration($data['content_url']);
                }
            }

            $stmt = $db->prepare("UPDATE lessons SET title = ?, description = ?, type = ?, duration = ?, content_url = ?, content_text = ?, order_index = ? WHERE id = ?");
            $stmt->execute([
                $data['title'], 
                $data['description'] ?? null,
                $type, 
                $data['duration'] ?? 0, 
                $data['content_url'] ?? '', 
                $data['content_text'] ?? null,
                $data['order_index'] ?? 1, 
                $id
            ]);
            
            if (isset($data['materials'])) {
                $materials = is_string($data['materials']) ? json_decode($data['materials'], true) : $data['materials'];
                if (is_array($materials)) $this->syncMaterials($id, $materials);
            }

            $stmt = $db->prepare("SELECT m.course_id FROM modules m JOIN lessons l ON l.module_id = m.id WHERE l.id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) $this->courseModel->recalculateWorkload($row['course_id']);
            
            echo json_encode(['message' => 'Aula atualizada', 'duration' => $data['duration'] ?? 0]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Erro interno ao atualizar aula', 'message' => $e->getMessage()]);
        }
    }


    private function syncMaterials($lessonId, $materials) {
        $db = Database::getInstance();
        $db->prepare("DELETE FROM materials WHERE lesson_id = ?")->execute([$lessonId]);
        foreach ($materials as $m) {
            $url = $m['url'];
            if (isset($m['fileIndex']) && $m['fileIndex'] >= 0) {
                $fileKey = "material_file_" . $m['fileIndex'];
                if (isset($_FILES[$fileKey])) {
                    $url = $this->handleFileUpload($_FILES[$fileKey]);
                }
            }
            if (!empty($m['title']) && !empty($url)) {
                $stmt = $db->prepare("INSERT INTO materials (lesson_id, title, url) VALUES (?, ?, ?)");
                $stmt->execute([$lessonId, $m['title'], $url]);
            }
        }
    }

    public function deleteLesson($id) {
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT m.course_id FROM modules m JOIN lessons l ON l.module_id = m.id WHERE l.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $db->prepare("DELETE FROM lessons WHERE id = ?")->execute([$id]);
        if ($row) $this->courseModel->recalculateWorkload($row['course_id']);
        echo json_encode(['message' => 'Aula excluída']);
    }

    public function toggleFavorite($lessonId) {
        $userData = JWTHandler::verifyToken();
        if (!$userData) { http_response_code(401); echo json_encode(['error' => 'Não autorizado']); return; }
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id FROM lesson_favorites WHERE user_id = ? AND lesson_id = ?");
        $stmt->execute([$userData['userId'], $lessonId]);
        if ($stmt->fetch()) {
            $db->prepare("DELETE FROM lesson_favorites WHERE user_id = ? AND lesson_id = ?")->execute([$userData['userId'], $lessonId]);
            echo json_encode(['isFavorite' => false, 'message' => 'Removido dos favoritos']);
        } else {
            $db->prepare("INSERT INTO lesson_favorites (user_id, lesson_id) VALUES (?, ?)")->execute([$userData['userId'], $lessonId]);
            echo json_encode(['isFavorite' => true, 'message' => 'Adicionado aos favoritos']);
        }
    }

    public function getFavorites() {
        $userData = JWTHandler::verifyToken();
        if (!$userData) { http_response_code(401); echo json_encode(['error' => 'Não autorizado']); return; }
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT l.*, c.id as course_id, c.title as course_title, m.title as module_title FROM lessons l JOIN lesson_favorites f ON f.lesson_id = l.id JOIN modules m ON l.module_id = m.id JOIN courses c ON m.course_id = c.id WHERE f.user_id = ?");
        $stmt->execute([$userData['userId']]);
        echo json_encode(['favorites' => $stmt->fetchAll()]);
    }

    public function getMaterials($lessonId) {
        echo json_encode(['materials' => $this->getLessonMaterials($lessonId)]);
    }

    private function getLessonMaterials($lessonId) {
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT * FROM materials WHERE lesson_id = ?");
        $stmt->execute([$lessonId]);
        return $stmt->fetchAll();
    }
    
    public function stats($id) {
        $stats = $this->courseModel->getStats($id);
        echo json_encode(['stats' => $stats]);
    }

    public function getYoutubeDurationInfo() {
        $url = $_GET['url'] ?? '';
        if (empty($url)) {
            echo json_encode(['duration' => 0]);
            return;
        }
        echo json_encode(['duration' => $this->getRemoteVideoDuration($url)]);
    }

    private function getRemoteVideoDuration($url) {
        // Vimeo Detection
        if (strpos($url, 'vimeo.com') !== false) {
            try {
                $vimeoId = '';
                if (preg_match('/vimeo\.com\/(?:channels\/[^\/]+\/|groups\/[^\/]+\/album\/[^\/]+\/video\/|video\/|)(\d+)/', $url, $m)) $vimeoId = $m[1];
                if (!$vimeoId) return 0;
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, "https://vimeo.com/api/oembed.json?url=" . urlencode($url));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                $resp = curl_exec($ch);
                curl_close($ch);
                $data = json_decode($resp, true);
                return (int)($data['duration'] ?? 0);
            } catch (Exception $e) { return 0; }
        }

        // YouTube Detection
        $id = '';
        if (preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', $url, $match)) $id = $match[1];
        if (!$id) return 0;
        
        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "https://www.youtube.com/watch?v=$id");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)');
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $content = curl_exec($ch);
            curl_close($ch);

            // Strategy 1: Hidden JSON
            if (preg_match('/["\\\\]?lengthSeconds["\\\\]?\s*:\s*["\\\\]?(\d+)["\\\\]?/', $content, $match)) return (int)$match[1];
            if (preg_match('/["\\\\]?approxDurationMs["\\\\]?\s*:\s*["\\\\]?(\d+)["\\\\]?/', $content, $match)) return (int)ceil($match[1] / 1000);
            
            // Strategy 2: Meta tags
            if (preg_match('/itemprop="duration"\s+content="PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?"/i', $content, $m)) {
                $h = (int)($m[1] ?? 0); $m_val = (int)($m[2] ?? 0); $s = (int)($m[3] ?? 0);
                return ($h * 3600) + ($m_val * 60) + $s;
            }
            
            // Strategy 3: Schema context
            if (preg_match('/"duration":\s*"PT(\d+H)?(\d+M)?(\d+S)?"/', $content, $m)) {
                 $h = isset($m[1]) ? (int)trim($m[1], 'H') : 0;
                 $min = isset($m[2]) ? (int)trim($m[2], 'M') : 0;
                 $sec = isset($m[3]) ? (int)trim($m[3], 'S') : 0;
                 return ($h * 3600) + ($min * 60) + $sec;
            }
        } catch (Exception $e) {}
        return 0;
    }

    private function handleFileUpload($file) {
        $uploadDir = __DIR__ . '/../uploads/';
        if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
        
        $filename = time() . '_' . str_replace(' ', '_', basename($file['name']));
        $filepath = $uploadDir . $filename;
        
        // Handle both uploaded files and manually parsed content
        if (isset($file['tmp_name']) && file_exists($file['tmp_name'])) {
            $success = move_uploaded_file($file['tmp_name'], $filepath);
        } elseif (isset($file['content'])) {
            $success = file_put_contents($filepath, $file['content']) !== false;
        } else {
            throw new Exception('Invalid file data');
        }
        
        if ($success) {
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'];
            $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
            $scriptDir = str_replace('\\', '/', $scriptDir);
            $baseUrl = $protocol . '://' . $host . $scriptDir;
            
            return $baseUrl . '/uploads/' . $filename;
        }
        throw new Exception('Falha ao mover arquivo enviado. Verifique as permissões da pasta.');
    }
    
    private function parseMultipartFormData() {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        preg_match('/boundary=(.*)$/', $contentType, $matches);
        $boundary = $matches[1] ?? '';
        
        if (empty($boundary)) {
            return ['fields' => [], 'files' => []];
        }
        
        $rawData = file_get_contents('php://input');
        $parts = array_slice(explode('--' . $boundary, $rawData), 1, -1);
        
        $fields = [];
        $files = [];
        
        foreach ($parts as $part) {
            if (trim($part) === '' || trim($part) === '--') continue;
            
            list($rawHeaders, $content) = explode("\r\n\r\n", $part, 2);
            $content = substr($content, 0, -2);
            
            $headers = [];
            foreach (explode("\r\n", $rawHeaders) as $header) {
                if (strpos($header, ':') !== false) {
                    list($name, $value) = explode(':', $header, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
            }
            
            if (isset($headers['content-disposition'])) {
                preg_match('/name="([^"]+)"/', $headers['content-disposition'], $nameMatch);
                $fieldName = $nameMatch[1] ?? '';
                
                if (preg_match('/filename="([^"]+)"/', $headers['content-disposition'], $fileMatch)) {
                    $fileName = $fileMatch[1];
                    
                    // Save to temp file
                    $tmpPath = sys_get_temp_dir() . '/' . uniqid() . '_' . $fileName;
                    file_put_contents($tmpPath, $content);
                    
                    $files[$fieldName] = [
                        'name' => $fileName,
                        'type' => $headers['content-type'] ?? 'application/octet-stream',
                        'tmp_name' => $tmpPath,
                        'error' => 0,
                        'size' => strlen($content),
                        'content' => $content
                    ];
                } else {
                    $fields[$fieldName] = $content;
                }
            }
        }
        
        return ['fields' => $fields, 'files' => $files];
    }
}
