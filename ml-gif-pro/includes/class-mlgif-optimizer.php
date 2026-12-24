<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * MLGIF_Optimizer
 *
 * Converte os frames (em cor real) para GIF com a melhor nitidez possível:
 *
 *  - Cada frame recebe a SUA PRÓPRIA paleta (paleta local), em vez de uma paleta única
 *    dividida entre todas as fotos — a causa das manchas/posterização até a 1.1.4.6.
 *  - Dithering ativado (Riemersma, padrão do ImageMagick): degradês ficam lisos, sem faixas.
 *  - A redução de cores acontece UMA vez, depois de todo redimensionamento.
 *  - optimizeImageLayers só recorta a área que mudou entre frames (sem perda de qualidade).
 *
 *  Level 1 — máxima qualidade: 256 cores por frame (padrão)
 *  Level 2 — equilibrado: 128 cores por frame
 *  Level 3 — menor arquivo: 64 cores por frame
 */
final class MLGIF_Optimizer {

    /**
     * @param Imagick $animation  Frames em cor real, com delays já aplicados.
     * @param int     $level      1 = máxima qualidade, 2 = equilibrado, 3 = menor arquivo.
     * @return array{imagick: Imagick, colors: int, dither: bool}
     */
    public function optimize(Imagick $animation, int $level): array {
        $level  = max(1, min(3, $level));
        $colors = [1 => 256, 2 => 128, 3 => 64][$level];

        $has_alpha = false;
        $animation->resetIterator();
        foreach ($animation as $frame) {
            if ($frame->getImageAlphaChannel()) {
                $has_alpha = true;
            }
            // Todos os frames têm o tamanho do GIF: zera a página virtual (exigido por optimizeImageLayers)
            $frame->setImagePage($frame->getImageWidth(), $frame->getImageHeight(), 0, 0);
            // quantizeImage(cores, espaço, profundidade, dither, measureError)
            $frame->quantizeImage($colors, Imagick::COLORSPACE_SRGB, 0, true, false);
            $frame->setImageFormat('gif');
        }
        $animation->resetIterator();

        // Com fundo transparente, optimizeImageLayers descarta o canal alpha: frames inteiros,
        // cada um limpando o anterior (dispose = background), para a transparência ficar real.
        if ($has_alpha) {
            $animation->resetIterator();
            foreach ($animation as $frame) {
                $frame->setImageDispose(Imagick::DISPOSE_BACKGROUND);
            }
            $animation->resetIterator();
            return ['imagick' => $animation, 'colors' => $colors, 'dither' => true];
        }

        $optimized = $animation->optimizeImageLayers();
        $animation->destroy();

        $optimized->resetIterator();
        foreach ($optimized as $frame) {
            $frame->setImageFormat('gif');
        }
        $optimized->resetIterator();

        return ['imagick' => $optimized, 'colors' => $colors, 'dither' => true];
    }

    /**
     * Calcula a redução de tamanho e retorna string legível.
     *
     * @param int $size_before Bytes antes da otimização.
     * @param int $size_after  Bytes após a otimização.
     * @return string Ex: "1,2 MB → 780 KB (−37%)"
     */
    public static function reduction_info(int $size_before, int $size_after): string {
        if ($size_before <= 0) {
            return '';
        }
        $pct = round((1 - ($size_after / $size_before)) * 100);
        return sprintf(
            '%s → %s (%s%d%%)',
            MLGIF_Helpers::format_bytes($size_before),
            MLGIF_Helpers::format_bytes($size_after),
            $pct > 0 ? '−' : '+',
            abs($pct)
        );
    }

    /**
     * Labels para a UI admin.
     */
    public static function level_labels(): array {
        return [
            '1' => 'Máxima qualidade — 256 cores por imagem (padrão)',
            '2' => 'Equilibrada — 128 cores por imagem',
            '3' => 'Arquivo menor — 64 cores por imagem',
        ];
    }
}
