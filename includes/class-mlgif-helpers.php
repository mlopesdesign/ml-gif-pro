<?php
if (!defined('ABSPATH')) {
    exit;
}

final class MLGIF_Helpers {
    /**
     * Mede o limite de memória do servidor e tenta subir para 512M.
     * Se o servidor não aceitar (limite abaixo de 256M), devolve erro claro
     * em vez de deixar a geração morrer no meio.
     */
    public static function prepare_memory(int $needed_mb = 256): array {
        @ini_set('memory_limit', '512M');
        $mb = self::memory_limit_mb((string) ini_get('memory_limit'));
        if ($mb > 0 && $mb < $needed_mb) {
            return [
                'ok'       => false,
                'limit_mb' => $mb,
                'message'  => sprintf('O servidor permite só %d MB de memória para gerar o GIF. Reduza o tamanho ou a quantidade de fotos e tente de novo.', $mb),
            ];
        }
        return ['ok' => true, 'limit_mb' => $mb, 'message' => ''];
    }

    private static function memory_limit_mb(string $value): int {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0; // sem limite
        }
        $unit = strtolower(substr($value, -1));
        $num  = (int) $value;
        if ($unit === 'g') { return $num * 1024; }
        if ($unit === 'm') { return $num; }
        if ($unit === 'k') { return (int) floor($num / 1024); }
        return (int) floor($num / 1048576);
    }

    public static function logo_url(): string {
        return esc_url(MLGIF_URL . 'assets/images/logo-wordpress.png');
    }

    public static function format_bytes(int $bytes): string {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }

    public static function safe_filename(string $prefix, int $project_id): string {
        return $prefix . '-' . $project_id . '-' . date('Ymd-His') . '.gif';
    }

    public static function imagick_available(): bool {
        return class_exists('Imagick');
    }

    /** Imagick com gravação WebP (libwebp) disponível. */
    public static function webp_available(): bool {
        if (!class_exists('Imagick')) {
            return false;
        }
        try {
            return count(Imagick::queryFormats('WEBP')) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function get_upload_dir(): array {
        return wp_upload_dir();
    }
}
