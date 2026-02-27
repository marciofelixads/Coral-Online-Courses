<?php
/**
 * Settings Controller
 * Manages platform institutional settings
 */

class SettingsController {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getSettings() {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        $stmt = $this->db->query("SELECT setting_key, setting_value FROM platform_settings");
        $rows = $stmt->fetchAll();
        
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        
        echo json_encode(['settings' => $settings]);
    }

    public function getPublicSettings() {
        // Allow public access or student access
        $stmt = $this->db->query("SELECT setting_key, setting_value FROM platform_settings WHERE setting_key IN ('institution_name', 'institution_logo', 'support_email', 'primary_color', 'platform_seo_title')");
        $rows = $stmt->fetchAll();
        
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        
        echo json_encode(['settings' => $settings]);
    }
    
    public function updateSettings() {
        $userData = JWTHandler::verifyToken();
        if (!$userData || $userData['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Acesso negado']);
            return;
        }
        
        $data = !empty($_POST) ? $_POST : json_decode(file_get_contents('php://input'), true);
        
        // Handle file uploads
        if (isset($_FILES['logo_file'])) {
            $data['institution_logo'] = $this->handleFileUpload($_FILES['logo_file']);
        }
        
        if (isset($_FILES['signature_file'])) {
            $data['responsible_signature'] = $this->handleFileUpload($_FILES['signature_file']);
        }
        
        // Update each setting
        $allowedKeys = [
            'institution_name',
            'institution_logo',
            'support_email',
            'responsible_name',
            'responsible_title',
            'responsible_signature',
            'certificate_footer_text',
            'primary_color',
            'platform_seo_title'
        ];
        
        foreach ($allowedKeys as $key) {
            if (isset($data[$key])) {
                $stmt = $this->db->prepare("
                    INSERT INTO platform_settings (setting_key, setting_value) 
                    VALUES (?, ?) 
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute([$key, $data[$key], $data[$key]]);
            }
        }
        
        echo json_encode(['message' => 'Configurações atualizadas com sucesso']);
    }
    
    private function handleFileUpload($file) {
        $uploadDir = __DIR__ . '/../uploads/';
        if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
        
        $filename = time() . '_' . str_replace(' ', '_', basename($file['name']));
        $filepath = $uploadDir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'];
            $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
            $scriptDir = str_replace('\\', '/', $scriptDir);
            $baseUrl = $protocol . '://' . $host . $scriptDir;
            
            return $baseUrl . '/uploads/' . $filename;
        }
        throw new Exception('Falha ao fazer upload do arquivo');
    }
}
