<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MOC_Orphan_Deleter {
    public function delete_files(array $scan_data, array $selected_files): array {
        $deleted = 0;
        $failed = 0;

        $allowed_files = [];
        foreach ($scan_data['results'] ?? [] as $data) {
            if (empty($data['files']) || !is_array($data['files'])) {
                continue;
            }

            foreach ($data['files'] as $file_item) {
                if (is_array($file_item) && !empty($file_item['path']) && is_string($file_item['path'])) {
                    $allowed_files[$file_item['path']] = true;
                    continue;
                }

                if (is_string($file_item) && $file_item !== '') {
                    $allowed_files[$file_item] = true;
                }
            }
        }

        foreach ($selected_files as $file) {
            if (!is_string($file) || $file === '') {
                continue;
            }

            if (!isset($allowed_files[$file])) {
                continue;
            }

            if (!file_exists($file)) {
                continue;
            }

            if (@unlink($file)) {
                $deleted++;
                continue;
            }

            $failed++;
        }

        return [
            'deleted' => $deleted,
            'failed' => $failed,
        ];
    }
}
