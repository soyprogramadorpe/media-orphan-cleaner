<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MOC_Plugin {
    private static ?MOC_Plugin $instance = null;

    public static function instance(): MOC_Plugin {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        $scanner = new MOC_Orphan_Scanner();
        $deleter = new MOC_Orphan_Deleter();
        $admin = new MOC_Admin($scanner, $deleter);
        $admin->hooks();
    }
}
