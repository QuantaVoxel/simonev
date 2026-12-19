<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Response;
use finfo;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service unggah, validasi MIME nyata, resolusi jalur aman, dan penghapusan berkas Yanfaskes (SEC-04).
 */
final class UploadService
{
    public const CATEGORY_BERKAS = 'berkas';
    public const CATEGORY_PENUNJANG = 'penunjang';
    public const DEFAULT_MAX_BYTES = 15 * 1024 * 1024;

    /** @var array<string, mixed> */
    private readonly array $config;

    private readonly bool $requireUploadedFile;

    /**
     * @param array<string, mixed>|null $configOverride
     */
    public function __construct(
        ?array $configOverride = null,
        ?bool $requireUploadedFile = null,
    ) {
        $this->config = $configOverride ?? $this->loadUploadConfig();
        $this->requireUploadedFile = $requireUploadedFile ?? (PHP_SAPI !== 'cli');
    }

    public function maxBytes(): int
    {
        $max = (int) ($this->config['max_bytes'] ?? self::DEFAULT_MAX_BYTES);
        return $max > 0 ? $max : self::DEFAULT_MAX_BYTES;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function allowedMimeMap(): array
    {
        $map = $this->config['allowed_mime_map'] ?? [];
        return is_array($map) ? $map : [];
    }

    /**
     * @return array<int, string>
     */
    public function inlineExtensions(): array
    {
        $exts = $this->config['inline_extensions'] ?? ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        if (!is_array($exts)) {
            return ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        }

        return array_values(array_map(
            static fn (mixed $e): string => strtolower(trim((string) $e)),
            $exts
        ));
    }

    public function directoryFor(string $category): string
    {
        $key = strtolower(trim($category));
        $paths = $this->config['paths'] ?? [];
        if (!is_array($paths) || !isset($paths[$key]) || !is_string($paths[$key]) || trim($paths[$key]) === '') {
            throw new InvalidArgumentException('Kategori direktori unggahan tidak dikenali.');
        }

        $dir = rtrim(str_replace('\\', '/', $paths[$key]), '/');
        $publicDir = rtrim(str_replace('\\', '/', dirname(__DIR__, 2) . '/public'), '/');
        if ($dir === $publicDir || str_starts_with($dir, $publicDir . '/')) {
            throw new RuntimeException('Direktori unggahan tidak boleh berada di dalam folder public/.');
        }

        return $dir;
    }

    /**
     * Memvalidasi berkas unggahan (kode error, ukuran 1..15 MB, ekstensi whitelist,
     * dan kecocokan MIME nyata via finfo_file) lalu menyimpannya dengan nama acak.
     *
     * @param array<string, mixed>|null $file Entri dari $_FILES['berkas']
     * @return array{
     *     nama_asli: string,
     *     nama_simpan: string,
     *     ext: string,
     *     mime_type: string,
     *     ukuran: int,
     *     abs_path: string
     * }
     */
    public function store(?array $file, string $category): array
    {
        $validated = $this->validateUpload($file);
        $targetDir = $this->directoryFor($category);

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Gagal menyiapkan folder penyimpanan berkas di server.');
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $validated['ext'];
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $storedName;

        $moved = $this->moveFile($validated['tmp_name'], $destPath);
        if (!$moved || !is_file($destPath)) {
            throw new RuntimeException('Gagal menyimpan berkas di server. Periksa izin folder uploads.');
        }

        return [
            'nama_asli' => $validated['nama_asli'],
            'nama_simpan' => $storedName,
            'ext' => $validated['ext'],
            'mime_type' => $validated['mime_type'],
            'ukuran' => $validated['ukuran'],
            'abs_path' => $destPath,
        ];
    }

    /**
     * @param array<string, mixed>|null $file
     * @return array{
     *     tmp_name: string,
     *     nama_asli: string,
     *     ext: string,
     *     mime_type: string,
     *     ukuran: int
     * }
     */
    public function validateUpload(?array $file): array
    {
        if ($file === null || !array_key_exists('error', $file)) {
            throw new InvalidArgumentException('Pilih berkas terlebih dahulu.');
        }

        if (!is_int($file['error']) && !is_numeric($file['error'])) {
            throw new InvalidArgumentException('Format unggahan berkas tidak valid.');
        }

        $errorCode = (int) $file['error'];
        if ($errorCode !== UPLOAD_ERR_OK) {
            $this->throwUploadError($errorCode);
        }

        $tmpName = trim((string) ($file['tmp_name'] ?? ''));
        if ($tmpName === '' || !is_file($tmpName) || !is_readable($tmpName)) {
            throw new InvalidArgumentException('Berkas sementara unggahan tidak ditemukan.');
        }

        if ($this->requireUploadedFile && !is_uploaded_file($tmpName)) {
            throw new InvalidArgumentException('Sumber berkas unggahan tidak valid.');
        }

        $maxBytes = $this->maxBytes();
        $reportedSize = (int) ($file['size'] ?? 0);
        $actualSize = @filesize($tmpName);
        $size = is_int($actualSize) ? $actualSize : $reportedSize;

        if ($size <= 0) {
            throw new InvalidArgumentException('Ukuran berkas tidak valid (minimal 1 byte).');
        }

        if ($size > $maxBytes || $reportedSize > $maxBytes) {
            throw new InvalidArgumentException('Ukuran berkas melebihi batas maksimal 15 MB.');
        }

        $safeOrig = $this->sanitizeOriginalFilename((string) ($file['name'] ?? 'berkas'));
        $ext = strtolower((string) pathinfo($safeOrig, PATHINFO_EXTENSION));
        $mimeMap = $this->allowedMimeMap();

        if ($ext === '' || !isset($mimeMap[$ext]) || !is_array($mimeMap[$ext])) {
            throw new InvalidArgumentException(
                'Format berkas tidak didukung. Gunakan PDF, JPG, JPEG, PNG, WEBP, DOC, DOCX, XLS, atau XLSX.'
            );
        }

        $detectedMime = $this->detectMimeType($tmpName);
        $allowedMimes = array_map(
            static fn (mixed $m): string => strtolower(trim((string) $m)),
            $mimeMap[$ext]
        );

        if ($detectedMime === '' || !in_array(strtolower($detectedMime), $allowedMimes, true)) {
            throw new InvalidArgumentException(
                sprintf('Isi berkas tidak valid atau tidak sesuai dengan ekstensi .%s yang diunggah.', $ext)
            );
        }

        return [
            'tmp_name' => $tmpName,
            'nama_asli' => $safeOrig,
            'ext' => $ext,
            'mime_type' => $detectedMime,
            'ukuran' => $size,
        ];
    }

    /**
     * Mengembalikan path absolut file yang aman (bebas path traversal) atau null jika tidak ada.
     */
    public function resolvePath(string $category, string $storedName): ?string
    {
        $targetDir = $this->directoryFor($category);
        $cleanName = basename(str_replace(["\0", '\\'], ['', '/'], trim($storedName)));

        if ($cleanName === '' || $cleanName === '.' || $cleanName === '..') {
            return null;
        }

        $candidate = $targetDir . DIRECTORY_SEPARATOR . $cleanName;
        if (!is_file($candidate) || !is_readable($candidate)) {
            return null;
        }

        $realDir = realpath($targetDir);
        $realFile = realpath($candidate);
        if ($realDir === false || $realFile === false) {
            return null;
        }

        $normalizedDir = rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realFile, $normalizedDir)) {
            return null;
        }

        return $realFile;
    }

    public function delete(string $category, string $storedName): bool
    {
        $path = $this->resolvePath($category, $storedName);
        if ($path === null) {
            return false;
        }

        return @unlink($path);
    }

    /**
     * Membangun respon stream berkas aman dengan header X-Content-Type-Options: nosniff
     * dan mode inline hanya untuk PDF/gambar tervalidasi.
     */
    public function createStreamResponse(
        string $category,
        string $storedName,
        string $namaAsli,
        string $mimeType,
        bool $forceDownload = false,
    ): ?Response {
        $absPath = $this->resolvePath($category, $storedName);
        if ($absPath === null) {
            return null;
        }

        $cleanMime = str_replace(["\r", "\n"], '', trim($mimeType));
        if ($cleanMime === '') {
            $cleanMime = 'application/octet-stream';
        }

        $diskMime = $this->detectMimeType($absPath);
        $inline = !$forceDownload
            && $this->canPreviewInline($namaAsli, $cleanMime)
            && $this->canPreviewInline($namaAsli, $diskMime);

        return Response::streamFile($absPath, $namaAsli, $cleanMime, $inline)
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    public function canPreviewInline(string $namaAsli, string $mimeType): bool
    {
        $ext = strtolower((string) pathinfo($namaAsli, PATHINFO_EXTENSION));
        if (!in_array($ext, $this->inlineExtensions(), true)) {
            return false;
        }

        $mimeMap = $this->allowedMimeMap();
        if (!isset($mimeMap[$ext]) || !is_array($mimeMap[$ext])) {
            return false;
        }

        $cleanMime = strtolower(trim(explode(';', $mimeType)[0]));
        $allowedForExt = array_map(
            static fn (mixed $m): string => strtolower(trim((string) $m)),
            $mimeMap[$ext]
        );

        return in_array($cleanMime, $allowedForExt, true);
    }

    public function sanitizeOriginalFilename(string $rawName): string
    {
        $normalized = str_replace(["\0", '\\'], ['', '/'], trim($rawName));
        $base = basename($normalized);
        $base = (string) preg_replace('/[\x00-\x1F\x7F]+/', '', $base);
        $base = str_replace(['"', "\r", "\n"], '', $base);

        if ($base === '' || $base === '.' || $base === '..') {
            return 'berkas';
        }

        if (mb_strlen($base, 'UTF-8') > 200) {
            $ext = pathinfo($base, PATHINFO_EXTENSION);
            $stem = pathinfo($base, PATHINFO_FILENAME);
            if ($ext !== '') {
                $maxStemLen = max(1, 200 - mb_strlen($ext, 'UTF-8') - 1);
                $base = mb_substr($stem, 0, $maxStemLen, 'UTF-8') . '.' . $ext;
            } else {
                $base = mb_substr($base, 0, 200, 'UTF-8');
            }
        }

        return $base;
    }

    public function detectMimeType(string $filePath): string
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return '';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($filePath);
        if (!is_string($detected)) {
            return '';
        }

        return trim(explode(';', $detected)[0]);
    }

    private function moveFile(string $tmpName, string $destPath): bool
    {
        if (is_uploaded_file($tmpName)) {
            return move_uploaded_file($tmpName, $destPath);
        }

        if ($this->requireUploadedFile) {
            return false;
        }

        if (@rename($tmpName, $destPath)) {
            return true;
        }

        if (@copy($tmpName, $destPath)) {
            @unlink($tmpName);
            return true;
        }

        return false;
    }

    private function throwUploadError(int $errorCode): never
    {
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException('Ukuran berkas melebihi batas maksimal 15 MB.');
        }

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Pilih berkas terlebih dahulu.');
        }

        if ($errorCode === UPLOAD_ERR_PARTIAL) {
            throw new InvalidArgumentException('Berkas hanya terunggah sebagian. Silakan coba lagi.');
        }

        if (in_array($errorCode, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
            throw new RuntimeException('Gagal memproses berkas sementara di server.');
        }

        throw new InvalidArgumentException('Unggahan berkas gagal diproses.');
    }

    /**
     * @return array<string, mixed>
     */
    private function loadUploadConfig(): array
    {
        $fromConfig = Config::get('upload');
        if (is_array($fromConfig) && $fromConfig !== []) {
            return $fromConfig;
        }

        $file = dirname(__DIR__, 2) . '/config/upload.php';
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                return $loaded;
            }
        }

        return [
            'max_bytes' => self::DEFAULT_MAX_BYTES,
            'allowed_mime_map' => [],
            'inline_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
            'paths' => [
                self::CATEGORY_BERKAS => dirname(__DIR__, 2) . '/storage/uploads/berkas',
                self::CATEGORY_PENUNJANG => dirname(__DIR__, 2) . '/storage/uploads/penunjang',
            ],
        ];
    }
}
