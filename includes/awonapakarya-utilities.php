<?php
// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Pastikan Parsedown disertakan jika belum ada
if (!class_exists('Parsedown')) {
    require_once AWONAPAKARYA_AI_WRITE_PATH . 'libs/Parsedown.php';
}

/**
 * Fungsi untuk mengonversi Markdown ke HTML.
 * Membutuhkan library Parsedown.
 * @param string $markdown Konten dalam format Markdown.
 * @return string Konten dalam format HTML.
 */
function convert_markdown_to_html($markdown) {
    $parsedown = new Parsedown();
    return $parsedown->text($markdown);
}

/**
 * Fungsi untuk memanggil Gemini API menggunakan API Key.
 * @param string $prompt Prompt yang akan dikirim ke Gemini AI.
 * @return array|WP_Error Objek respons dari wp_remote_post atau WP_Error jika gagal.
 */
function my_plugin_generate_article_gemini($prompt) {
    $api_key = get_option('awonapakarya_gemini_api_key');
    if (empty($api_key)) {
        return new WP_Error('no_api_key', 'Gemini API Key belum diatur di pengaturan plugin. Harap masukkan API Key Anda di sub-menu "API Key".');
    }

    $response = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . $api_key, array(
        'headers' => array(
            'Content-Type' => 'application/json',
        ),
        'body' => json_encode(array(
            'contents' => array(
                array(
                    'role' => 'user',
                    'parts' => array(
                        array('text' => $prompt)
                    )
                )
            ),
            'generationConfig' => array(
                'temperature' => 1,
                'topK' => 40,
                'topP' => 0.95,
                'maxOutputTokens' => 8192,
                'responseMimeType' => 'text/plain'
            )
        )),
        'timeout' => 90, 
    ));

    return $response;
}

/**
 * Fungsi untuk mendapatkan tag dan kategori dari Gemini AI berdasarkan judul.
 * Mengembalikan array asosiatif dengan 'tags' dan 'categories'.
 * @param string $title Judul artikel.
 * @return array Array asosiatif dengan 'tags' (array of strings) dan 'categories' (array of strings).
 */
function awonapakarya_get_tags_and_categories_from_gemini($title) {
    $prompt = "Berikan 5-10 tag relevan dan 1-3 kategori paling relevan (kategori harus umum, misalnya: 'Teknologi', 'Gaya Hidup', 'Berita', 'Bisnis', 'Pendidikan', 'Kesehatan', 'Travel', 'Otomotif') untuk judul artikel berikut: '" . $title . "'. Format output harus JSON valid dengan kunci 'tags' (array of strings) dan 'categories' (array of strings). Contoh: {\"tags\": [\"tag1\", \"tag2\"], \"categories\": [\"Kategori A\"]}. Pastikan tidak ada karakter tambahan selain JSON.";

    $response = my_plugin_generate_article_gemini($prompt);

    if (is_wp_error($response)) {
        error_log('AwonapaKarya AI Write: Gagal mendapatkan tag/kategori dari Gemini API: ' . $response->get_error_message());
        return array('tags' => [], 'categories' => []);
    }

    $ai_content = wp_remote_retrieve_body($response);
    $ai_result = json_decode($ai_content, true);

    if (isset($ai_result['candidates'][0]['content']['parts'][0]['text'])) {
        $raw_json_string = trim($ai_result['candidates'][0]['content']['parts'][0]['text']);
        $raw_json_string = preg_replace('/```json\s*|```/', '', $raw_json_string);
        
        $data = json_decode($raw_json_string, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            $tags = isset($data['tags']) && is_array($data['tags']) ? array_map('sanitize_text_field', $data['tags']) : [];
            $categories = isset($data['categories']) && is_array($data['categories']) ? array_map('sanitize_text_field', $data['categories']) : [];
            
            $tags = array_filter($tags);
            $categories = array_filter($categories);

            return array('tags' => $tags, 'categories' => $categories);
        } else {
            error_log('AwonapaKarya AI Write: Respon JSON tag/kategori tidak valid untuk judul: ' . $title . '. Raw AI: ' . $raw_json_string);
        }
    } else {
        error_log('AwonapaKarya AI Write: Tidak ada respon tag/kategori dari AI untuk judul: ' . $title . '. Respon AI: ' . $ai_content);
    }
    return array('tags' => [], 'categories' => []);
}

// Mengatur zona waktu default ke WIB jika belum diatur di WordPress
// Ini penting agar schedule WP-Cron dihitung dengan benar
// Lebih baik diatur di Pengaturan WordPress -> Umum
if ( ! get_option( 'timezone_string' ) && ! get_option( 'gmt_offset' ) ) {
    // date_default_timezone_set('Asia/Jakarta'); // Jangan atur langsung di sini
}