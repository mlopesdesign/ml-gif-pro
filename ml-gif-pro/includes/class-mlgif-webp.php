<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * MLGIF_Webp — grava WebP animado.
 *
 * Cada frame é codificado pelo GD (imagewebp respeita a qualidade) e os frames são
 * montados no contêiner RIFF animado (VP8X + ANIM + ANMF), conforme a especificação
 * pública do WebP. Não depende da versão do Imagick do servidor (várias builds do
 * ImageMagick 6 ignoram a qualidade ao gravar WebP animado).
 */
final class MLGIF_Webp {

    /** GD com suporte a WebP disponível. */
    public static function gd_available(): bool {
        return function_exists('imagewebp') && function_exists('imagecreatefromstring');
    }

    /**
     * @param Imagick $animation Frames em cor real, todos do tamanho do canvas.
     * @param int     $quality   1–100.
     * @param int     $loop      0 = infinito.
     * @param string  $out_path  Caminho do arquivo .webp.
     * @return bool   true se gravou.
     */
    public function write(Imagick $animation, int $quality, int $loop, string $out_path): bool {
        if (!self::gd_available()) {
            return false;
        }
        $quality   = max(1, min(100, $quality));
        $canvas_w  = 0;
        $canvas_h  = 0;
        $has_alpha = false;
        $frames    = '';

        $animation->resetIterator();
        foreach ($animation as $frame) {
            $w = $frame->getImageWidth();
            $h = $frame->getImageHeight();
            $canvas_w = max($canvas_w, $w);
            $canvas_h = max($canvas_h, $h);

            // Delay em ticks (1/ticks_por_segundo s) → milissegundos
            $tps      = max(1, (int) $frame->getImageTicksPerSecond());
            $duration = (int) round($frame->getImageDelay() * 1000 / $tps);
            $duration = max(20, min(0xFFFFFF, $duration));

            $png = $frame->getImage(); // só o frame atual (clone copiaria a sequência inteira a partir do 1º)
            $png->setImageFormat('png32');
            $gd = @imagecreatefromstring($png->getImageBlob());
            $png->destroy();
            if ($gd === false) {
                return false;
            }
            imagesavealpha($gd, true);
            if (!imageistruecolor($gd)) {
                imagepalettetotruecolor($gd);
            }
            if (!$has_alpha && $this->gd_has_alpha($gd, $w, $h)) {
                $has_alpha = true;
            }

            ob_start();
            $ok  = imagewebp($gd, null, $quality);
            $bin = (string) ob_get_clean();
            imagedestroy($gd);
            if (!$ok || $bin === '') {
                return false;
            }

            $payload = $this->frame_payload($bin);
            if ($payload === '') {
                return false;
            }

            // ANMF: X/2, Y/2, largura-1, altura-1, duração, flags (bit0 = limpar para o fundo, bit1 = sem mistura)
            $anmf = $this->u24(0) . $this->u24(0)
                  . $this->u24($w - 1) . $this->u24($h - 1)
                  . $this->u24($duration)
                  . chr(0x03)
                  . $payload;
            $frames .= $this->chunk('ANMF', $anmf);
        }
        $animation->resetIterator();

        if ($frames === '' || $canvas_w < 1 || $canvas_h < 1) {
            return false;
        }

        $flags = 0x02 | ($has_alpha ? 0x10 : 0x00); // animação + alpha
        $vp8x  = chr($flags) . "\x00\x00\x00" . $this->u24($canvas_w - 1) . $this->u24($canvas_h - 1);
        $anim  = "\x00\x00\x00\x00" . pack('v', max(0, min(65535, $loop))); // fundo transparente + repetições

        $body = 'WEBP' . $this->chunk('VP8X', $vp8x) . $this->chunk('ANIM', $anim) . $frames;
        $riff = 'RIFF' . pack('V', strlen($body)) . $body;

        return file_put_contents($out_path, $riff) === strlen($riff);
    }

    /**
     * Extrai de um WebP simples os chunks de imagem (ALPH + VP8, ou VP8L, ou VP8).
     */
    private function frame_payload(string $bin): string {
        if (strlen($bin) < 20 || substr($bin, 0, 4) !== 'RIFF' || substr($bin, 8, 4) !== 'WEBP') {
            return '';
        }
        $out = '';
        $pos = 12;
        $len = strlen($bin);
        while ($pos + 8 <= $len) {
            $id   = substr($bin, $pos, 4);
            $size = unpack('V', substr($bin, $pos + 4, 4))[1];
            $full = 8 + $size + ($size & 1);
            if ($pos + 8 + $size > $len) {
                return '';
            }
            if (in_array($id, ['ALPH', 'VP8 ', 'VP8L'], true)) {
                $out .= substr($bin, $pos, $full);
            }
            $pos += $full;
        }
        return $out;
    }

    private function gd_has_alpha($gd, int $w, int $h): bool {
        $step = max(1, (int) floor(min($w, $h) / 64));
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if (((imagecolorat($gd, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }
        // bordas (margens transparentes ficam nelas)
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as $p) {
            if (((imagecolorat($gd, $p[0], $p[1]) >> 24) & 0x7F) > 0) {
                return true;
            }
        }
        return false;
    }

    private function chunk(string $id, string $data): string {
        $size = strlen($data);
        return $id . pack('V', $size) . $data . (($size & 1) ? "\x00" : '');
    }

    private function u24(int $v): string {
        return chr($v & 0xFF) . chr(($v >> 8) & 0xFF) . chr(($v >> 16) & 0xFF);
    }
}
