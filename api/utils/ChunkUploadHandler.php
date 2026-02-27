<?php
/**
 * ChunkUploadHandler
 * Handles chunked file uploads and merging.
 */

class ChunkUploadHandler
{
    private static $tempDir = __DIR__ . '/../uploads/chunks/';

    /**
     * Handles an incoming chunk.
     * Expects:
     * - X-File-Name: Name of the file
     * - X-Chunk-Index: Index of the current chunk (0-based)
     * - X-Total-Chunks: Total number of chunks
     * - X-File-ID: Unique ID for the upload session
     */
    public static function handle()
    {
        if (!file_exists(self::$tempDir))
            mkdir(self::$tempDir, 0777, true);

        $headers = getallheaders();
        $fileName = $headers['X-File-Name'] ?? $_POST['fileName'] ?? null;
        $chunkIndex = (int) ($headers['X-Chunk-Index'] ?? $_POST['chunkIndex'] ?? 0);
        $totalChunks = (int) ($headers['X-Total-Chunks'] ?? $_POST['totalChunks'] ?? 1);
        $fileId = $headers['X-File-ID'] ?? $_POST['fileId'] ?? null;

        if (!$fileName || !$fileId) {
            http_response_code(400);
            echo json_encode(['error' => 'Metadados do chunk ausentes (fileName, fileId)']);
            return;
        }

        $chunkDir = self::$tempDir . $fileId . '/';
        if (!file_exists($chunkDir))
            mkdir($chunkDir, 0777, true);

        $chunkFile = $chunkDir . "chunk_" . $chunkIndex;

        // Handle input stream
        $input = fopen("php://input", "rb");
        if (!$input)
            $input = fopen($_FILES['file']['tmp_name'], "rb"); // Fallback to multipart if raw body fails

        $output = fopen($chunkFile, "wb");
        if ($input && $output) {
            while ($buff = fread($input, 4096)) {
                fwrite($output, $buff);
            }
            fclose($input);
            fclose($output);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Falha ao salvar chunk']);
            return;
        }

        // Check if all chunks are uploaded
        $chunksUploaded = count(glob($chunkDir . "chunk_*"));

        if ($chunksUploaded === $totalChunks) {
            return self::mergeChunks($chunkDir, $fileName, $totalChunks);
        }

        echo json_encode(['status' => 'chunk_saved', 'received' => $chunkIndex + 1, 'total' => $totalChunks]);
        return null;
    }

    private static function mergeChunks($chunkDir, $fileName, $totalChunks)
    {
        $finalDir = __DIR__ . '/../uploads/';
        if (!file_exists($finalDir))
            mkdir($finalDir, 0777, true);

        $ext = pathinfo($fileName, PATHINFO_EXTENSION);
        $finalName = 'upload_' . time() . '_' . uniqid() . '.' . $ext;
        $finalPath = $finalDir . $finalName;

        $dest = fopen($finalPath, "wb");
        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkFile = $chunkDir . "chunk_" . $i;
            $src = fopen($chunkFile, "rb");
            stream_copy_to_stream($src, $dest);
            fclose($src);
            unlink($chunkFile);
        }
        fclose($dest);
        rmdir($chunkDir);

        return [
            'status' => 'completed',
            'file_name' => $finalName,
            'file_url' => '/api/uploads/' . $finalName,
            'absolute_path' => $finalPath
        ];
    }
}
