<?php
if (!defined('ABSPATH')) {
    exit;
}

final class MLGIF_Helpers {
    /**
     * Mede a memória ANTES de gerar: estima o que o GIF vai pedir (quantidade de fotos,
     * tamanho, transição e tamanho dos originais) e compara com o que o servidor tem.
     * Se não couber, devolve aviso em vez de deixar a geração morrer no meio.
     */
    public static function check_memory(array $image_ids, array $settings, array $global): array {
        $limit = self::memory_limit_mb((string) ini_get('memory_limit'));
        // Só aumenta o limite; nunca reduz o que o servidor já dá.
        if ($limit > 0 && $limit < 512) {
            @ini_set('memory_limit', '512M');
            $limit = self::memory_limit_mb((string) ini_get('memory_limit'));
        }

        $mb     = 1048576;
        $w      = max(1, min(max(100, (int) ($global['max_width'] ?? 1200)), (int) ($settings['width'] ?? 800)));
        $h      = max(1, min(max(100, (int) ($global['max_height'] ?? 1920)), (int) ($settings['height'] ?? 400)));
        $n      = 0;
        $source = 0;
        foreach ($image_ids as $id) {
            $path = get_attached_file((int) $id);
            if (!$path || !file_exists($path)) {
                continue;
            }
            $n++;
            $meta = wp_get_attachment_metadata((int) $id);
            $px   = (int) ($meta['width'] ?? 0) * (int) ($meta['height'] ?? 0);
            if ($px <= 0) {
                $size = @getimagesize($path);
                $px   = $size ? (int) $size[0] * (int) $size[1] : 0;
            }
            $source = max($source, $px);
        }

        $transition = (string) ($settings['transition'] ?? 'none');
        $total      = $n * (($transition !== 'none' && $n > 1) ? 6 : 1); // 5 quadros de transição por foto
        $gif        = ($settings['output_format'] ?? 'webp') === 'gif' || !self::webp_available();

        $bpp = 8;
        if (class_exists('Imagick')) {
            $depth = Imagick::getQuantumDepth();
            $bpp   = max(4, (int) (($depth['quantumDepthLong'] ?? 16) / 2));
        }
        // Imagick: quadros prontos + animação + cópia da otimização (GIF) + maior original aberto.
        $need_img = $w * $h * $bpp * ($n + $total + ($gif ? $total : 2)) + $source * $bpp * 2 + 32 * $mb;
        // PHP: leitura do arquivo final e conversão quadro a quadro.
        $need_php = $w * $h * $total + $w * $h * 10 + 32 * $mb;

        $free_php = $limit > 0 ? max(0, $limit * $mb - memory_get_usage(true)) : PHP_INT_MAX;
        $free_img = self::image_memory_bytes($limit);

        $need = 0;
        $free = 0;
        if ($need_img > $free_img) {
            $need = $need_img;
            $free = $free_img;
        } elseif ($need_php > $free_php) {
            $need = $need_php;
            $free = $free_php;
        }
        if ($need === 0) {
            return ['ok' => true, 'message' => ''];
        }
        return [
            'ok'      => false,
            'message' => sprintf(
                'Este GIF pede cerca de %1$d MB de memória e o servidor tem %2$d MB para isso (%3$d foto(s), %4$d × %5$d px%6$s). Reduza o tamanho ou a quantidade de fotos e tente de novo.',
                (int) ceil($need / $mb),
                (int) floor($free / $mb),
                $n,
                $w,
                $h,
                $total > $n ? ', com transição' : ''
            ),
        ];
    }

    /** Memória que o Imagick pode usar: limites dele e, quando dá para ler, a livre do servidor. */
    private static function image_memory_bytes(int $php_limit_mb): int {
        $free = 0;
        if (class_exists('Imagick')) {
            $free = (int) min((float) PHP_INT_MAX / 2, (float) Imagick::getResourceLimit(Imagick::RESOURCETYPE_MEMORY) + (float) Imagick::getResourceLimit(Imagick::RESOURCETYPE_MAP));
        }
        $info = @is_readable('/proc/meminfo') ? (string) @file_get_contents('/proc/meminfo') : '';
        if (preg_match('/^MemAvailable:\s+(\d+)\s+kB/m', $info, $m)) {
            $available = (int) $m[1] * 1024;
            return $free > 0 ? min($free, $available) : $available;
        }
        $fallback = max(512, $php_limit_mb) * 1048576;
        return $free > 0 ? min($free, $fallback) : $fallback;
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
        // A versão no endereço impede o navegador de mostrar o logo antigo depois de atualizar
        return esc_url(MLGIF_URL . 'assets/images/logo-wordpress.png?ver=' . MLGIF_VERSION);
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
