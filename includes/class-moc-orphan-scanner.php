<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MOC_Orphan_Scanner {
    public const TRANSIENT_KEY = 'moc_last_scan';

    public function get_last_scan(): ?array {
        $scan_data = get_transient(self::TRANSIENT_KEY);
        return is_array($scan_data) ? $scan_data : null;
    }

    public function save_scan(array $scan_data): void {
        set_transient(self::TRANSIENT_KEY, $scan_data, HOUR_IN_SECONDS);
    }

    public function clear_last_scan(): void {
        delete_transient(self::TRANSIENT_KEY);
    }

    public function scan(): array {
        global $wpdb;

        $upload_dir = wp_upload_dir();
        $base_dir = wp_normalize_path((string) $upload_dir['basedir']);

        $used_files = [];
        $attached_paths = $wpdb->get_col(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file'"
        );

        if (is_array($attached_paths)) {
            foreach ($attached_paths as $relative_path) {
                if (!is_string($relative_path) || $relative_path === '') {
                    continue;
                }

                $absolute_path = wp_normalize_path($base_dir . '/' . ltrim($relative_path, '/'));
                $used_files[$absolute_path] = true;
            }
        }

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'svg'];
        $skip_folders = ['cache', 'wc-logs', 'woocommerce_uploads'];

        $results = [];
        $total_count = 0;
        $total_size = 0;

        $upload_subfolders = glob($base_dir . '/*', GLOB_ONLYDIR);
        if (!is_array($upload_subfolders)) {
            $upload_subfolders = [];
        }

        foreach ($upload_subfolders as $folder_path) {
            $folder_name = basename($folder_path);

            if (in_array($folder_name, $skip_folders, true)) {
                continue;
            }

            $folder_orphans = [];
            $folder_count = 0;
            $folder_size = 0;

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($folder_path, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file_info) {
                if (!$file_info->isFile()) {
                    continue;
                }

                $extension = strtolower((string) $file_info->getExtension());
                if (!in_array($extension, $allowed_extensions, true)) {
                    continue;
                }

                $path = wp_normalize_path($file_info->getPathname());
                $is_used = isset($used_files[$path]);

                if (!$is_used && preg_match('/-\\d+x\\d+\\.[a-z0-9]+$/i', $path)) {
                    $original = preg_replace('/-\\d+x\\d+\\.([a-z0-9]+)$/i', '.$1', $path);
                    $is_used = is_string($original) && isset($used_files[$original]);
                }

                if ($is_used) {
                    continue;
                }

                $size = (int) $file_info->getSize();
                $folder_count++;
                $folder_size += $size;
                $folder_orphans[] = [
                    'path' => $path,
                    'size' => $size,
                ];
            }

            if ($folder_count > 0) {
                $results[$folder_name] = [
                    'count' => $folder_count,
                    'size' => $folder_size,
                    'files' => $folder_orphans,
                ];

                $total_count += $folder_count;
                $total_size += $folder_size;
            }
        }

        uasort($results, static function (array $a, array $b): int {
            return $b['size'] <=> $a['size'];
        });

        return [
            'scanned_at' => time(),
            'total_count' => $total_count,
            'total_size' => $total_size,
            'results' => $results,
        ];
    }
}
