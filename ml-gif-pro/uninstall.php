<?php
/**
 * Desinstalação do ML Gif Pro.
 *
 * Remove somente o cache do updater. Os arquivos .gif gerados ficam em /uploads e podem estar em
 * uso em banners, carrosséis e páginas: apagá-los quebraria imagens do site. Projetos (tabela
 * mlgif_projects), configurações e licença também são preservados para uma reinstalação.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_transient('mlgif_updater_release_cache');
// Marcador da conferência da tabela (a tabela e os projetos ficam).
delete_option('mlgif_db_version');
// Atualizador ML Comum (modelo): transients e opção de site do plugin.
delete_site_transient('ml_atu_ml_gif_pro');
delete_site_transient('ml_atu_ml_gif_pro_falha');
delete_site_option('ml_atu_ml_gif_pro_ultima');

// 1.2.0: licença pelo site tools — a licença local fica (reinstalar recupera); só a
// renovação diária é desagendada.
wp_clear_scheduled_hook('mllc_ml_gif_pro_refresh');
