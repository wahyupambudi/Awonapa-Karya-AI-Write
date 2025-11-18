<?php
// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mendaftarkan pengaturan plugin menggunakan Settings API.
 */
function awonapakarya_register_settings() {
    // Register setting untuk API Key (di grup terpisah)
    register_setting('awonapakarya_api_key_group', 'awonapakarya_gemini_api_key', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => ''
    ));

    // Menambahkan section baru untuk API Key
    add_settings_section(
        'awonapakarya_api_key_section', // ID section baru
        'Pengaturan API Key', // Judul section
        'awonapakarya_api_key_section_callback', // Callback
        'ai-writer-awonapakarya-api-key' // Halaman terpisah untuk API Key
    );

    // Menambahkan field untuk API Key ke section baru
    add_settings_field(
        'awonapakarya_api_key_field',
        'Gemini API Key',
        'awonapakarya_api_key_callback', // Callback yang sama
        'ai-writer-awonapakarya-api-key', // Halaman terpisah
        'awonapakarya_api_key_section' // Section baru
    );

    // Register setting untuk daftar judul otomatis
    register_setting('awonapakarya_settings_group', 'awonapakarya_keywords_list', array(
        'type' => 'string', // Akan disimpan sebagai string yang dipisahkan baris baru
        'sanitize_callback' => 'awonapakarya_sanitize_keywords',
        'default' => "" // Default keywords
    ));

    // Register setting untuk jadwal jam
    register_setting('awonapakarya_settings_group', 'awonapakarya_schedule_times', array(
        'type' => 'string', // Akan disimpan sebagai string yang dipisahkan koma
        'sanitize_callback' => 'awonapakarya_sanitize_schedule_times',
        'default' => '08:00,13:00,17:00' // Default times
    ));

    // Menambahkan section ke halaman pengaturan otomatisasi
    add_settings_section(
        'awonapakarya_main_section', // ID
        'Pengaturan Otomatisasi Artikel', // Judul (diubah agar lebih spesifik)
        'awonapakarya_main_section_callback', // Callback
        'ai-writer-awonapakarya' // Halaman
    );

    // Menambahkan field untuk daftar judul otomatis
    add_settings_field(
        'awonapakarya_keywords_field',
        'Daftar Judul Artikel Otomatis (dipisah dengan baris baru)',
        'awonapakarya_keywords_callback',
        'ai-writer-awonapakarya',
        'awonapakarya_main_section'
    );

    // Menambahkan field untuk jadwal jam
    add_settings_field(
        'awonapakarya_schedule_times_field',
        'Jadwal Otomatis (pisahkan dengan koma, cth: 08:00,13:00,17:00)',
        'awonapakarya_schedule_times_callback',
        'ai-writer-awonapakarya',
        'awonapakarya_main_section'
    );
}

/**
 * Callback untuk section utama (Pengaturan Otomatisasi).
 */
function awonapakarya_main_section_callback() {
    echo '<p>Kelola pengaturan untuk pembuatan artikel otomatis dengan Gemini AI.</p>';
}

/**
 * Callback untuk section API Key.
 */
function awonapakarya_api_key_section_callback() {
    echo '<p>Masukkan Gemini API Key Anda di sini.</p>';
}

/**
 * Callback untuk field API Key.
 */
function awonapakarya_api_key_callback() {
    $api_key = get_option('awonapakarya_gemini_api_key');
    $display_api_key = '';

    if (!empty($api_key)) {
        if (strlen($api_key) > 8) { 
            $display_api_key = substr($api_key, 0, 4) . str_repeat('*', strlen($api_key) - 8) . substr($api_key, -4);
        } else {
            $display_api_key = str_repeat('*', strlen($api_key));
        }
    }
    echo '<input type="text" name="awonapakarya_gemini_api_key" value="' . esc_attr($display_api_key). '" size="60" placeholder="Masukkan Gemini API Key Anda">';
    echo '<p class="description">Dapatkan API Key dari <a href="https://aistudio.google.com/app/apikey" target="_blank">Google AI Studio</a>. Jika Anda mengubah API Key, masukkan nilai lengkapnya.</p>';
}

/**
 * Callback untuk field daftar judul otomatis.
 */
function awonapakarya_keywords_callback() {
    $keywords_serialized = get_option('awonapakarya_keywords_list');
    $keywords_array = ($keywords_serialized) ? unserialize($keywords_serialized) : [];

    // Pastikan itu array, jika tidak, set ke array kosong
    if (!is_array($keywords_array)) {
        $keywords_array = [];
    }
    
    // Gabungkan kembali array menjadi string dengan baris baru untuk textarea
    $keywords_list = implode("\n", $keywords_array);

    echo '<textarea name="awonapakarya_keywords_list" id="awonapakarya_keywords_list_input" rows="10" cols="80">' . esc_textarea($keywords_list) . '</textarea>';
    echo '<p class="description">Masukkan setiap judul yang akan dibuat artikel otomatis di baris baru. Judul-judul ini akan digunakan berurutan dan **dihapus setelah digunakan**.</p>';
}

/**
 * Callback untuk field jadwal jam.
 */
function awonapakarya_schedule_times_callback() {
    $schedule_times = get_option('awonapakarya_schedule_times');
    echo '<input type="text" name="awonapakarya_schedule_times" value="' . esc_attr($schedule_times) . '" size="60" placeholder="08:00,13:00,17:00">';
    echo '<p class="description">Masukkan jam dalam format HH:MM, pisahkan dengan koma. Contoh: 08:00,13:00,17:00. <br>Waktu akan disesuaikan dengan zona waktu WordPress Anda.</p>';
}

/**
 * Fungsi sanitasi untuk judul artikel.
 * @param string $input Input dari textarea judul.
 * @return string Judul yang sudah disanitasi dan diformat (serialisasi array).
 */
function awonapakarya_sanitize_keywords($input) {
    // Pecah string menjadi array, saring yang kosong, dan sanitasi setiap elemen
    $keywords_array = array_filter(preg_split('/[\r\n]+/', $input), 'trim');
    $sanitized_keywords = array_map('sanitize_text_field', $keywords_array);
    
    // Pastikan tidak ada duplikat
    $sanitized_keywords = array_unique($sanitized_keywords);

    // Simpan sebagai array serialisasi
    return serialize(array_values($sanitized_keywords)); // array_values untuk reset indeks setelah unique
}

/**
 * Fungsi sanitasi untuk jadwal jam.
 * @param string $input Input jadwal jam.
 * @return string Jadwal yang sudah disanitasi.
 */
function awonapakarya_sanitize_schedule_times($input) {
    $times_array = explode(',', $input);
    $sanitized_times = array();
    foreach ($times_array as $time) {
        $time = trim($time);
        if (preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
            $sanitized_times[] = $time;
        }
    }
    return implode(',', array_unique($sanitized_times));
}