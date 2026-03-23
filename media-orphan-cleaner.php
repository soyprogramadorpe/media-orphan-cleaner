<?php
/**
 * Plugin Name: Media Orphan Cleaner
 * Description: Analiza y limpia archivos huérfanos en uploads desde una sola pantalla en Herramientas.
 * Version: 1.1.0
 * Author: SoyProgramador
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MOC_VERSION', '1.1.0');
define('MOC_PLUGIN_FILE', __FILE__);
define('MOC_PLUGIN_PATH', plugin_dir_path(__FILE__));

require_once MOC_PLUGIN_PATH . 'includes/class-moc-orphan-scanner.php';
require_once MOC_PLUGIN_PATH . 'includes/class-moc-orphan-deleter.php';
require_once MOC_PLUGIN_PATH . 'includes/class-moc-i18n.php';
require_once MOC_PLUGIN_PATH . 'includes/class-moc-admin.php';
require_once MOC_PLUGIN_PATH . 'includes/class-moc-plugin.php';

MOC_Plugin::instance();
