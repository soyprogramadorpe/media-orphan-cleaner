<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MOC_Admin {
    private MOC_Orphan_Scanner $scanner;
    private MOC_Orphan_Deleter $deleter;

    public function __construct(MOC_Orphan_Scanner $scanner, MOC_Orphan_Deleter $deleter) {
        $this->scanner = $scanner;
        $this->deleter = $deleter;
    }

    public function hooks(): void {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_post_moc_run_scan', [$this, 'handle_scan']);
        add_action('admin_post_moc_delete_orphans', [$this, 'handle_delete']);
        add_action('wp_ajax_moc_run_scan', [$this, 'handle_scan_ajax']);
    }

    public function register_menu(): void {
        $menu_title = $this->t('Media Orphan Cleaner', 'Media Orphan Cleaner');

        add_management_page(
            $menu_title,
            $menu_title,
            'manage_options',
            'moc-dashboard',
            [$this, 'render_dashboard_page']
        );
    }

    public function render_dashboard_page(): void {
        $this->ensure_permissions();

        $scan_data = null;
        $scan_nonce = wp_create_nonce('moc_run_scan');
        ?>
        <div class="wrap">
            <h1><?php echo esc_html($this->t('Media Orphan Cleaner', 'Media Orphan Cleaner')); ?></h1>
            <?php $this->render_notices(); ?>

            <p><?php echo esc_html($this->t('Flujo recomendado: 1) Analizar y luego 2) Limpiar (todo en esta misma pantalla).', 'Recommended flow: 1) Scan and then 2) Clean (all on this same screen).')); ?></p>
            <p><strong><?php echo esc_html($this->t('Recomendación:', 'Recommendation:')); ?></strong> <?php echo esc_html($this->t('prueba primero en entorno staging y haz backup completo.', 'test first in staging and create a full backup.')); ?></p>

            <hr>
            <h2><?php echo esc_html($this->t('1) Analizar huérfanos', '1) Scan orphan files')); ?></h2>
            <p><?php echo esc_html($this->t('Este análisis compara archivos en uploads contra Media Library.', 'This scan compares files in uploads against the Media Library.')); ?></p>

            <p>
                <button type="button" id="moc-run-scan" class="button button-primary">
                    <?php echo esc_html($this->t('Ejecutar análisis', 'Run scan')); ?>
                </button>
            </p>

            <div id="moc-progress-wrapper" style="display:none; max-width: 980px; margin: 10px 0 16px 0;">
                <div style="height: 20px; background: #f0f0f1; border: 1px solid #c3c4c7; border-radius: 4px; overflow: hidden;">
                    <div id="moc-progress-bar" style="width: 0%; height: 100%; background: #2271b1; transition: width .25s ease;"></div>
                </div>
                <p id="moc-progress-text" style="margin: 8px 0 0 0;"><?php echo esc_html($this->t('Analizando...', 'Scanning...')); ?></p>
            </div>

            <div id="moc-cleanup-panel">
                <?php $this->render_cleanup_panel($scan_data); ?>
            </div>

            <script>
                (function () {
                    var runScanButton = document.getElementById('moc-run-scan');
                    var progressWrap = document.getElementById('moc-progress-wrapper');
                    var progressBar = document.getElementById('moc-progress-bar');
                    var progressText = document.getElementById('moc-progress-text');
                    var cleanupPanel = document.getElementById('moc-cleanup-panel');
                    var progressTimer = null;
                    var progressValue = 0;

                    function bindSelectAll() {
                        var selectAll = document.getElementById('moc_select_all');
                        if (!selectAll || selectAll.dataset.bound === '1') {
                            return;
                        }

                        selectAll.dataset.bound = '1';
                        selectAll.addEventListener('change', function() {
                            var checks = cleanupPanel.querySelectorAll('input[name="files[]"]');
                            checks.forEach(function(item) {
                                item.checked = selectAll.checked;
                            });
                        });
                    }

                    bindSelectAll();

                    runScanButton.addEventListener('click', function () {
                        runScanButton.disabled = true;
                        progressWrap.style.display = 'block';
                        progressValue = 8;
                        progressBar.style.width = progressValue + '%';
                        progressText.textContent = <?php echo wp_json_encode($this->t('Analizando archivos... por favor espera.', 'Scanning files... please wait.')); ?>;

                        if (progressTimer) {
                            clearInterval(progressTimer);
                        }

                        progressTimer = setInterval(function () {
                            if (progressValue < 90) {
                                progressValue += 7;
                                progressBar.style.width = progressValue + '%';
                            }
                        }, 300);

                        var payload = new URLSearchParams();
                        payload.append('action', 'moc_run_scan');
                        payload.append('nonce', <?php echo wp_json_encode($scan_nonce); ?>);

                        fetch(ajaxurl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                            },
                            body: payload.toString()
                        })
                            .then(function (response) {
                                return response.json();
                            })
                            .then(function (json) {
                                if (!json || !json.success || !json.data) {
                                    throw new Error('invalid_response');
                                }

                                progressValue = 100;
                                progressBar.style.width = '100%';
                                progressText.textContent = json.data.message;
                                cleanupPanel.innerHTML = json.data.cleanup_html;
                                bindSelectAll();
                            })
                            .catch(function () {
                                progressText.textContent = <?php echo wp_json_encode($this->t('No se pudo completar el análisis. Recarga e intenta nuevamente.', 'Could not complete the scan. Reload and try again.')); ?>;
                            })
                            .finally(function () {
                                if (progressTimer) {
                                    clearInterval(progressTimer);
                                }

                                setTimeout(function () {
                                    runScanButton.disabled = false;
                                }, 250);
                            });
                    });
                })();
            </script>
        </div>
        <?php
    }

    public function handle_scan_ajax(): void {
        $this->ensure_permissions();
        check_ajax_referer('moc_run_scan', 'nonce');

        $this->scanner->clear_last_scan();
        $scan_data = $this->scanner->scan();
        $this->scanner->save_scan($scan_data);

        $message = sprintf(
            $this->t('Análisis completado: %d huérfanos (%s).', 'Scan complete: %d orphan files (%s).'),
            (int) $scan_data['total_count'],
            size_format((int) $scan_data['total_size'])
        );

        ob_start();
        $this->render_cleanup_panel($scan_data);
        $cleanup_html = (string) ob_get_clean();

        wp_send_json_success([
            'message' => $message,
            'cleanup_html' => $cleanup_html,
        ]);
    }

    public function handle_scan(): void {
        $this->ensure_permissions();
        check_admin_referer('moc_run_scan');

        $scan_data = $this->scanner->scan();
        $this->scanner->save_scan($scan_data);

        $message = sprintf(
            $this->t('Análisis completado: %d huérfanos (%s).', 'Scan complete: %d orphan files (%s).'),
            (int) $scan_data['total_count'],
            size_format((int) $scan_data['total_size'])
        );

        wp_safe_redirect(add_query_arg([
            'page' => 'moc-dashboard',
            'moc_message' => rawurlencode($message),
        ], admin_url('tools.php')));
        exit;
    }

    public function handle_delete(): void {
        $this->ensure_permissions();
        check_admin_referer('moc_delete_orphans');

        $scan_data = $this->scanner->get_last_scan();
        if (!is_array($scan_data) || empty($scan_data['results'])) {
            $this->redirect_with_error($this->t('No hay análisis disponible. Ejecuta primero el análisis.', 'No scan is available. Run a scan first.'));
        }

        $files = isset($_POST['files']) ? (array) $_POST['files'] : [];
        $files = array_values(array_unique(array_filter(array_map('sanitize_text_field', $files))));

        if (empty($files)) {
            $this->redirect_with_error($this->t('Selecciona al menos un archivo para eliminar.', 'Select at least one file to delete.'));
        }

        $result = $this->deleter->delete_files($scan_data, $files);
        $this->scanner->clear_last_scan();

        $message = sprintf(
            $this->t('Eliminación completada: %d eliminados, %d con error.', 'Cleanup complete: %d deleted, %d failed.'),
            (int) $result['deleted'],
            (int) $result['failed']
        );

        wp_safe_redirect(add_query_arg([
            'page' => 'moc-dashboard',
            'moc_message' => rawurlencode($message),
        ], admin_url('tools.php')));
        exit;
    }

    private function ensure_permissions(): void {
        if (!current_user_can('manage_options')) {
            wp_die($this->t('No tienes permisos para realizar esta acción.', 'You do not have permission to perform this action.'));
        }
    }

    private function render_notices(): void {
        if (!empty($_GET['moc_message'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(wp_unslash($_GET['moc_message'])) . '</p></div>';
        }

        if (!empty($_GET['moc_error'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html(wp_unslash($_GET['moc_error'])) . '</p></div>';
        }
    }

    private function redirect_with_error(string $error): void {
        wp_safe_redirect(add_query_arg([
            'page' => 'moc-dashboard',
            'moc_error' => rawurlencode($error),
        ], admin_url('tools.php')));
        exit;
    }

    private function render_cleanup_panel(?array $scan_data): void {
        ?>
        <hr>
        <h2><?php echo esc_html($this->t('2) Limpiar huérfanos', '2) Clean orphan files')); ?></h2>
        <?php if (!is_array($scan_data)) : ?>
            <div class="notice notice-warning"><p><?php echo esc_html($this->t('No hay análisis disponible. Ejecuta primero el análisis.', 'No scan is available. Run a scan first.')); ?></p></div>
        <?php elseif (empty($scan_data['results'])) : ?>
            <p><strong><?php echo esc_html($this->t('No hay huérfanos pendientes para eliminar.', 'There are no orphan files pending deletion.')); ?></strong></p>
        <?php else : ?>
            <p>
                <?php echo esc_html($this->t('Selecciona archivos a limpiar (uno por uno o todos). Solo se eliminarán archivos detectados en el último análisis.', 'Select files to clean (one by one or all). Only files detected in the latest scan will be deleted.')); ?>
            </p>

            <?php $items = $this->build_file_rows($scan_data); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('moc_delete_orphans'); ?>
                <input type="hidden" name="action" value="moc_delete_orphans">

                <table class="widefat striped" style="max-width: 980px;">
                    <thead>
                        <tr>
                            <th style="width: 60px;"><input type="checkbox" id="moc_select_all"></th>
                            <th><?php echo esc_html($this->t('Carpeta', 'Folder')); ?></th>
                            <th><?php echo esc_html($this->t('Archivo', 'File')); ?></th>
                            <th><?php echo esc_html($this->t('Espacio', 'Space')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item) : ?>
                            <tr>
                                <td><input type="checkbox" name="files[]" value="<?php echo esc_attr($item['path']); ?>"></td>
                                <td><?php echo esc_html($item['folder']); ?></td>
                                <td><?php echo esc_html($item['display_path']); ?></td>
                                <td><?php echo esc_html(size_format((int) $item['size'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php submit_button($this->t('Eliminar seleccionados', 'Delete selected'), 'delete', 'submit', false, [
                    'onclick' => "return confirm('" . esc_js($this->t('¿Seguro que deseas eliminar los archivos huérfanos seleccionados?', 'Are you sure you want to delete selected orphan files?')) . "');"
                ]); ?>
            </form>
        <?php endif;
    }

    private function build_file_rows(array $scan_data): array {
        $upload_dir = wp_upload_dir();
        $base_dir = wp_normalize_path((string) ($upload_dir['basedir'] ?? ''));
        $items = [];

        foreach ($scan_data['results'] ?? [] as $folder => $data) {
            if (empty($data['files']) || !is_array($data['files'])) {
                continue;
            }

            foreach ($data['files'] as $file_item) {
                $path = '';
                $size = 0;

                if (is_array($file_item)) {
                    $path = isset($file_item['path']) && is_string($file_item['path']) ? $file_item['path'] : '';
                    $size = isset($file_item['size']) ? (int) $file_item['size'] : 0;
                } elseif (is_string($file_item)) {
                    $path = $file_item;
                }

                if ($path === '') {
                    continue;
                }

                if ($size <= 0 && file_exists($path)) {
                    $size = (int) filesize($path);
                }

                $display_path = $path;
                if ($base_dir !== '' && strpos($path, $base_dir . '/') === 0) {
                    $display_path = ltrim(substr($path, strlen($base_dir)), '/');
                }

                $items[] = [
                    'folder' => (string) $folder,
                    'path' => $path,
                    'display_path' => $display_path,
                    'size' => $size,
                ];
            }
        }

        usort($items, static function (array $left, array $right): int {
            return $right['size'] <=> $left['size'];
        });

        return $items;
    }

    private function t(string $spanish, string $english): string {
        return MOC_I18n::text($spanish, $english);
    }
}
