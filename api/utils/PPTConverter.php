<?php
/**
 * PPTConverter Utility
 * Converts PowerPoint (.ppt, .pptx) files to a sequence of images.
 */

class PPTConverter
{
    private static $uploadDir = __DIR__ . '/../uploads/slides/';
    private static $baseUrlPath = '/api/uploads/slides/';

    /**
     * Converts a PPT/PPTX file to a sequence of JPEG images.
     * 
     * @param string $filePath Absolute path to the PPT file.
     * @param string $id Unique ID for the lesson (to create a subfolder).
     * @return array List of image URLs.
     * @throws Exception
     */
    public static function convert($filePath, $uniqueId)
    {
        if (!file_exists($filePath))
            throw new Exception("Arquivo PPT não encontrado: " . $filePath);

        $outDir = self::$uploadDir . $uniqueId . '/';
        if (!file_exists($outDir))
            mkdir($outDir, 0777, true);

        // 1. Convert PPT to PDF using LibreOffice
        $pdfDir = sys_get_temp_dir() . '/lms_ppt_' . $uniqueId . '/';
        if (!file_exists($pdfDir))
            mkdir($pdfDir, 0777, true);

        $sofficeCmd = "soffice --headless --convert-to pdf --outdir " . escapeshellarg($pdfDir) . " " . escapeshellarg($filePath);
        exec($sofficeCmd, $output, $returnCode);

        if ($returnCode !== 0) {
            throw new Exception("Falha na conversão PPT -> PDF: " . implode("\n", $output));
        }

        $pdfFile = $pdfDir . pathinfo($filePath, PATHINFO_FILENAME) . '.pdf';
        if (!file_exists($pdfFile)) {
            // Check for variants in filenames
            $files = glob($pdfDir . '*.pdf');
            if (empty($files))
                throw new Exception("PDF não gerado pelo LibreOffice.");
            $pdfFile = $files[0];
        }

        // 2. Convert PDF to Images using ImageMagick
        // Using -density 150 for good quality/size balance
        $imagePattern = $outDir . "slide_%d.jpg";
        $convertCmd = "convert -density 150 " . escapeshellarg($pdfFile) . " -quality 85 " . escapeshellarg($imagePattern);
        exec($convertCmd, $output, $returnCode);

        // Cleanup PDF temp
        array_map('unlink', glob("$pdfDir/*.*"));
        rmdir($pdfDir);

        if ($returnCode !== 0) {
            throw new Exception("Falha na conversão PDF -> Imagens: " . implode("\n", $output));
        }

        // 3. Collect image URLs
        $images = glob($outDir . "*.jpg");
        // Sort naturally (slide_0, slide_1, ...)
        natsort($images);

        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $scriptDir = dirname($_SERVER['SCRIPT_NAME']); // Gets /api
        $scriptDir = str_replace('\\', '/', $scriptDir);
        $baseUrl = $protocol . '://' . $host . $scriptDir;

        $imageUrls = [];
        foreach ($images as $img) {
            $imageUrls[] = $baseUrl . '/uploads/slides/' . $uniqueId . '/' . basename($img);
        }

        return $imageUrls;
    }
}
