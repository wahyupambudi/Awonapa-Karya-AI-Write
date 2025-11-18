<?php
/*
Plugin Name: AWONAPAKARYA AI WRITE SCHEDULE
Description: Plugin untuk Membuat Artikel Otomatis Menggunakan Gemini API (Google AI Studio) dengan Pengaturan Jadwal, Keyword, dan Generate Judul Interaktif.
Version: 2.5
Author: Wahyu Pambudi
Author URI: https://www.linkedin.com/in/wahyup9/
*/

// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Keluar jika diakses langsung
}

// Definisikan konstanta PATH plugin
define( 'AWONAPAKARYA_AI_WRITE_PATH', plugin_dir_path( __FILE__ ) );

// Sertakan file-file fungsionalitas
require_once AWONAPAKARYA_AI_WRITE_PATH . 'includes/awonapakarya-activation-deactivation.php';
require_once AWONAPAKARYA_AI_WRITE_PATH . 'includes/awonapakarya-settings.php';
require_once AWONAPAKARYA_AI_WRITE_PATH . 'includes/awonapakarya-admin-menu.php';
require_once AWONAPAKARYA_AI_WRITE_PATH . 'includes/awonapakarya-cron-tasks.php';
require_once AWONAPAKARYA_AI_WRITE_PATH . 'includes/awonapakarya-ajax-handlers.php';
require_once AWONAPAKARYA_AI_WRITE_PATH . 'includes/awonapakarya-utilities.php';


// Hook yang akan dijalankan saat plugin diaktifkan
register_activation_hook(__FILE__, 'awonapakarya_activate_plugin');

// Hook yang akan dijalankan saat plugin dinonaktifkan
register_deactivation_hook(__FILE__, 'awonapakarya_deactivate_plugin');

// Panggil fungsi untuk mendaftarkan pengaturan dan menu admin
add_action('admin_init', 'awonapakarya_register_settings');
add_action('admin_menu', 'awonapakarya_admin_menu_pages'); // Mengganti my_plugin_menu
?>