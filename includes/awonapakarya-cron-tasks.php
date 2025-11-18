<?php
// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fungsi untuk menjadwalkan event WP-Cron berdasarkan pengaturan.
 */
function awonapakarya_schedule_daily_events() {
    awonapakarya_clear_scheduled_events(); // Hapus semua event lama terlebih dahulu

    $schedule_times_str = get_option('awonapakarya_schedule_times', '08:00,13:00,17:00');
    $schedule_times_array = explode(',', $schedule_times_str);
    $timezone = wp_timezone(); 

    foreach ($schedule_times_array as $time_str) {
        $time_str = trim($time_str);
        if (preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time_str)) {
            $current_datetime = new DateTime('now', $timezone);
            list($hour, $minute) = explode(':', $time_str);
            $scheduled_datetime = (clone $current_datetime)->setTime($hour, $minute, 0);

            // Jika waktu terjadwal sudah lewat untuk hari ini, jadwalkan untuk besok
            if ($scheduled_datetime < $current_datetime) {
                $scheduled_datetime->modify('+1 day');
            }

            $timestamp_utc = $scheduled_datetime->getTimestamp(); 

            $hook_name = 'awonapakarya_daily_generate_article_' . str_replace(':', '', $time_str);

            if ( ! wp_next_scheduled( $hook_name ) ) {
                wp_schedule_event( $timestamp_utc, 'daily', $hook_name );
                error_log("AwonapaKarya AI Write: Jadwal '{$time_str}' baru diatur untuk {$scheduled_datetime->format('Y-m-d H:i:s T')}.");
            }
        }
    }
}
// Panggil ulang penjadwalan saat pengaturan jadwal disimpan
add_action('update_option_awonapakarya_schedule_times', 'awonapakarya_schedule_daily_events');


/**
 * Fungsi untuk menghapus event WP-Cron saat plugin dinonaktifkan atau pengaturan diubah.
 */
function awonapakarya_clear_scheduled_events() {
    $crons = _get_cron_array();
    if (empty($crons)) {
        return;
    }

    foreach ($crons as $timestamp => $cron_hooks) {
        foreach ($cron_hooks as $hook => $events) {
            if (strpos($hook, 'awonapakarya_daily_generate_article_') === 0) {
                foreach ($events as $key => $event) {
                    wp_unschedule_event($timestamp, $hook, $event['args']);
                    error_log("AwonapaKarya AI Write: Jadwal lama '{$hook}' dihapus pada timestamp {$timestamp}.");
                }
            }
        }
    }
}

/**
 * Fungsi untuk mendapatkan judul berikutnya dari daftar dan menghapusnya.
 * @return string|bool Judul artikel berikutnya atau false jika tidak ada.
 */
function awonapakarya_get_next_article_title() {
    // Ambil daftar judul yang sudah diserialisasi
    $titles_serialized = get_option('awonapakarya_keywords_list', '');
    $titles_array = ($titles_serialized) ? unserialize($titles_serialized) : [];

    // Pastikan itu benar-benar array
    if (!is_array($titles_array)) {
        $titles_array = [];
    }

    $num_titles = count($titles_array);

    if ($num_titles === 0) {
        return false; // Tidak ada judul
    }

    // Ambil judul pertama dari array
    $next_title = array_shift($titles_array);

    // Update daftar judul di database (setelah judul pertama dihapus)
    update_option('awonapakarya_keywords_list', serialize($titles_array));

    // Opsional: Reset indeks terakhir jika Anda tidak lagi menggunakannya
    // Jika Anda benar-benar menghapus judul, Anda tidak perlu last_title_index
    // Jika Anda masih ingin melacak urutan (misalnya untuk logging), Anda bisa tetap menyimpannya

    return $next_title;
}

/**
 * Fungsi utama yang dipicu oleh WP-Cron untuk membuat artikel otomatis.
 */
function awonapakarya_generate_article_for_cron() {
    $api_key = get_option('awonapakarya_gemini_api_key');
    if (empty($api_key)) {
        error_log('AwonapaKarya AI Write: Gemini API Key belum diatur. Artikel otomatis tidak dibuat.');
        return;
    }

    $article_title_for_cron = awonapakarya_get_next_article_title(); 

    if (!$article_title_for_cron) {
        error_log('AwonapaKarya AI Write: Tidak ada judul yang ditemukan di pengaturan untuk generate artikel otomatis.');
        return;
    }

    $morePrompt = "Write a comprehensive in indonesian language, high-quality article of approximately 1000 words on the topic: " . $article_title_for_cron . ". Ensure the article is well-structured, engaging, and informative. no need to use an introduction, just focus on the content of the article. Follow these guidelines: Introduction (100-150 words): Start with an attention-grabbing hook and provide a brief overview of the topic. Explain why it is relevant or important. Main Body (700-800 words): Break the article into several subheadings, each addressing a specific aspect of the topic.Use clear, concise paragraphs with unique information and insights. Provide real-world examples, data, or case studies to support your points (if applicable). Include actionable advice, tips, or steps for readers to apply the knowledge (if relevant). Conclusion (100-150 words): Summarize the key points discussed. End with a thought-provoking statement, question, or call-to-action to engage the audience further. Tone and Style: Write in a professional, yet conversational tone suitable for a broad audience. Avoid jargon unless explained clearly. Originality: Ensure the content is 100% unique, free of plagiarism, and offers fresh insights that set it apart from generic articles.";

    $response = my_plugin_generate_article_gemini($morePrompt);

    if (is_wp_error($response)) {
        error_log('AwonapaKarya AI Write: Gagal berkomunikasi dengan Gemini API (artikel otomatis): ' . $response->get_error_message());
        return;
    }

    $ai_content = wp_remote_retrieve_body($response);
    $ai_result = json_decode($ai_content, true);

    if (isset($ai_result['candidates'][0]['content']['parts'][0]['text'])) {
        $content = $ai_result['candidates'][0]['content']['parts'][0]['text'];
        $content_html = convert_markdown_to_html($content);

        $tax_data = awonapakarya_get_tags_and_categories_from_gemini($article_title_for_cron);
        $generated_tags = $tax_data['tags'];
        $generated_categories = $tax_data['categories'];

        $new_post = array(
            'post_title'   => $article_title_for_cron, 
            'post_content' => $content_html,
            'post_status'  => 'publish', 
            'post_author'  => 1, 
            'post_type'    => 'post'
        );

        $post_id = wp_insert_post($new_post);

        if (is_wp_error($post_id)) {
            error_log('AwonapaKarya AI Write: Gagal menyimpan draf otomatis "' . $article_title_for_cron . '": ' . $post_id->get_error_message());
        } else {
            if (!empty($generated_categories)) {
                $category_ids = array();
                foreach ($generated_categories as $cat_name) {
                    $term = term_exists($cat_name, 'category');
                    if (is_array($term) && isset($term['term_id'])) {
                        $category_ids[] = (int) $term['term_id'];
                    } else {
                        $new_term = wp_insert_term($cat_name, 'category');
                        if (!is_wp_error($new_term) && isset($new_term['term_id'])) {
                            $category_ids[] = (int) $new_term['term_id'];
                        } else {
                            error_log('AwonapaKarya AI Write: Gagal membuat kategori "' . $cat_name . '": ' . print_r($new_term, true));
                        }
                    }
                }
                if (!empty($category_ids)) {
                    wp_set_post_categories($post_id, $category_ids);
                }
            }

            if (!empty($generated_tags)) {
                wp_set_post_tags($post_id, $generated_tags, false); 
            }

            error_log('AwonapaKarya AI Write: Draf otomatis "' . $article_title_for_cron . '" berhasil disimpan (ID: ' . $post_id . '). Kategori: [' . implode(', ', $generated_categories) . '], Tag: [' . implode(', ', $generated_tags) . '].');
        }
    } else {
        error_log('AwonapaKarya AI Write: Tidak ada respon artikel dari AI untuk judul: ' . $article_title_for_cron . '. Respon AI: ' . $ai_content);
    }
}

// Kaitkan fungsi ke hook WP-Cron secara dinamis
$schedule_times_option = get_option('awonapakarya_schedule_times');
if ($schedule_times_option) {
    $dynamic_schedule_times = explode(',', $schedule_times_option);
    foreach ($dynamic_schedule_times as $time_str) {
        $time_str = trim($time_str);
        if (preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time_str)) {
             $hook_name = 'awonapakarya_daily_generate_article_' . str_replace(':', '', $time_str);
             add_action($hook_name, 'awonapakarya_generate_article_for_cron');
        }
    }
}