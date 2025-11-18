<?php
// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fungsi saat plugin diaktifkan.
 * Mendaftarkan pengaturan dan menjadwalkan event awal.
 */
function awonapakarya_activate_plugin() {
    // Pastikan pengaturan terdaftar saat aktivasi
    // Ini penting agar default option bisa terdaftar jika belum ada
    awonapakarya_register_settings(); 
    // Jadwalkan event WP-Cron awal
    awonapakarya_schedule_daily_events(); 
}

/**
 * Fungsi saat plugin dinonaktifkan.
 * Menghapus semua event terjadwal.
 */
function awonapakarya_deactivate_plugin() {
    awonapakarya_clear_scheduled_events(); // Hapus event terjadwal
}