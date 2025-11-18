<?php
// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handler AJAX untuk generate judul dari keyword.
 */
function awonapakarya_generate_titles_ajax_handler() {
    if ( ! isset( $_POST['ai_titles_nonce_field'] ) || ! wp_verify_nonce( $_POST['ai_titles_nonce_field'], 'ai_generate_titles_nonce' ) ) {
        wp_send_json_error( 'Verifikasi keamanan gagal.' );
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Anda tidak memiliki izin untuk melakukan tindakan ini.' );
    }

    $keywords_input = sanitize_textarea_field($_POST['keywords']);
    if (empty($keywords_input)) {
        wp_send_json_error('Keyword tidak boleh kosong.');
    }

    $keywords_array = array_map('trim', explode(',', $keywords_input));
    $keywords_array = array_filter($keywords_array); 

    if (empty($keywords_array)) {
        wp_send_json_error('Tidak ada keyword valid yang ditemukan.');
    }

    $generated_titles = [];
    foreach ($keywords_array as $keyword) {
        $title_prompt = "Berikan saya 10-20 opsi judul artikel yang menarik, unik, dan SEO-friendly tentang topik: " . $keyword . ". Setiap judul harus dalam Bahasa Indonesia, tidak lebih dari 10 kata, dan disajikan dalam format list Markdown (gunakan tanda bintang *).";
        $title_response = my_plugin_generate_article_gemini($title_prompt);

        if (!is_wp_error($title_response)) {
            $title_content = wp_remote_retrieve_body($title_response);
            $title_result = json_decode($title_content, true);

            if (isset($title_result['candidates'][0]['content']['parts'][0]['text'])) {
                $raw_response_text = $title_result['candidates'][0]['content']['parts'][0]['text'];

                $lines = explode("\n", $raw_response_text);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (str_starts_with($line, '*')) {
                        $cleaned_title = sanitize_text_field(preg_replace('/^[\*\s]+|[\*\-_\.`\[\]":]/', '', $line));
                        
                        if (strlen($cleaned_title) > 70) {
                            $cleaned_title = substr($cleaned_title, 0, 70) . '...';
                        }
                        
                        if (!empty($cleaned_title)) {
                            $generated_titles[] = $cleaned_title;
                        } else {
                            error_log('AwonapaKarya AI Write: Judul setelah dibersihkan kosong dari baris: ' . $line . ' untuk keyword: ' . $keyword);
                        }
                    }
                }
            } else {
                error_log('AwonapaKarya AI Write: Tidak ada teks judul dari AI untuk keyword: ' . $keyword . '. Respon AI: ' . $title_content);
            }
        } else {
            error_log('AwonapaKarya AI Write: Kesalahan API saat membuat judul untuk keyword: ' . $keyword . '. Pesan: ' . $title_response->get_error_message());
            wp_send_json_error('Terjadi kesalahan API saat membuat judul untuk keyword "' . $keyword . '": ' . $title_response->get_error_message());
        }
    }

    $generated_titles = array_unique($generated_titles);

    if (empty($generated_titles)) {
        wp_send_json_error('Gagal menghasilkan judul dari semua keyword. Periksa API Key Anda atau pastikan AI merespons dengan format list yang benar.');
    } else {
        wp_send_json_success(array_values($generated_titles)); 
    }
}
add_action('wp_ajax_ai_generate_titles_ajax', 'awonapakarya_generate_titles_ajax_handler');

/**
 * Handler AJAX untuk generate artikel manual.
 */
function awonapakarya_generate_article_manual_ajax_handler() {
    if ( ! isset( $_POST['ai_manual_nonce_field'] ) || ! wp_verify_nonce( $_POST['ai_manual_nonce_field'], 'ai_generate_article_manual_nonce' ) ) {
        wp_send_json_error( 'Verifikasi keamanan gagal.' );
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Anda tidak memiliki izin untuk melakukan tindakan ini.' );
    }

    $title = sanitize_textarea_field($_POST['title']);
    if (empty($title)) {
        wp_send_json_error('Judul atau Prompt tidak boleh kosong untuk generate manual.');
    }

    $api_key = get_option('awonapakarya_gemini_api_key');
    if (empty($api_key)) {
        wp_send_json_error('Gemini API Key belum diatur di pengaturan plugin. Harap masukkan API Key Anda di sub-menu "API Key".');
    }

    $cleaned_manual_title = sanitize_text_field(preg_replace('/[#*\-_\.`\[\]"]/', '', $title));
    if (strlen($cleaned_manual_title) > 70) {
        $cleaned_manual_title = substr($cleaned_manual_title, 0, 70) . '...';
    }
    if (empty($cleaned_manual_title)) {
        $cleaned_manual_title = 'Artikel Manual: ' . substr(md5(microtime()),0,8); 
    }

    $morePrompt = "Write a comprehensive in indonesian language, high-quality article of approximately 1000 words on the topic: " . $cleaned_manual_title . ". Ensure the article is well-structured, engaging, and informative. no need to use an introduction, just focus on the content of the article. Follow these guidelines: Introduction (100-150 words): Start with an attention-grabbing hook and provide a brief overview of the topic. Explain why it is relevant or important. Main Body (700-800 words): Break the article into several subheadings, each addressing a specific aspect of the topic.Use clear, concise paragraphs with unique information and insights. Provide real-world examples, data, or case studies to support your points (if applicable). Include actionable advice, tips, or steps for readers to apply the knowledge (if relevant). Conclusion (100-150 words): Summarize the key points discussed. End with a thought-provoking statement, question, or call-to-action to engage the audience further. Tone and Style: Write in a professional, yet conversational tone suitable for a broad audience. Avoid jargon unless explained clearly. Originality: Ensure the content is 100% unique, free of plagiarism, and offers fresh insights that set it apart from generic articles.";

    $response = my_plugin_generate_article_gemini($morePrompt);

    if (is_wp_error($response)) {
        wp_send_json_error('Terjadi kesalahan saat berkomunikasi dengan Gemini API: ' . $response->get_error_message());
    } else {
        $ai_content = wp_remote_retrieve_body($response);
        $ai_result = json_decode($ai_content, true);

        if (isset($ai_result['candidates'][0]['content']['parts'][0]['text'])) {
            $content = $ai_result['candidates'][0]['content']['parts'][0]['text'];
            $content_html = convert_markdown_to_html($content);

            $tax_data = awonapakarya_get_tags_and_categories_from_gemini($cleaned_manual_title);
            $generated_tags = $tax_data['tags'];
            $generated_categories = $tax_data['categories'];

            $new_post = array(
                'post_title'   => $cleaned_manual_title, 
                'post_content' => $content_html,
                'post_status'  => 'publish', 
                'post_author'  => get_current_user_id(),
                'post_type'    => 'post'
            );

            $post_id = wp_insert_post($new_post);

            if (is_wp_error($post_id)) {
                wp_send_json_error('Terjadi kesalahan saat menyimpan draf: ' . $post_id->get_error_message());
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
                                error_log('AwonapaKarya AI Write (Manual): Gagal membuat kategori "' . $cat_name . '": ' . print_r($new_term, true));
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

                $edit_link = get_edit_post_link($post_id);
                $output = '<p style="color: green;">Draf berhasil disimpan dengan ID: ' . $post_id . '.</p>';
                $output .= '<p>Judul Artikel: <a href="' . esc_url($edit_link) . '" target="_blank">' . esc_html($cleaned_manual_title) . '</a></p>';
                
                $applied_categories = get_the_category($post_id);
                $applied_tags = get_the_tags($post_id);

                if (!empty($applied_categories)) {
                    $cat_names = array_map(function($cat){ return $cat->name; }, $applied_categories);
                    $output .= '<p>Kategori Diterapkan: ' . implode(', ', array_map('esc_html', $cat_names)) . '</p>';
                }
                if (!empty($applied_tags)) {
                    $tag_names = array_map(function($tag){ return $tag->name; }, $applied_tags);
                    $output .= '<p>Tag Diterapkan: ' . implode(', ', array_map('esc_html', $tag_names)) . '</p>';
                }

                $output .= '<h3>Konten Artikel:</h3>';
                $output .= '<div style="border: 1px solid #ccc; padding: 15px; background-color: #f9f9f9; max-height: 400px; overflow-y: auto;">';
                $output .= $content_html;
                $output .= '</div>';
                wp_send_json_success($output);
            }
        } else {
            error_log('AwonapaKarya AI Write (Manual): Tidak ada respon dari AI atau format respon tidak valid. Respon AI: ' . $ai_content);
            wp_send_json_error('Tidak ada respon dari AI atau format respon tidak valid. Coba lagi atau periksa API Key Anda.');
        }
    }
}
add_action('wp_ajax_ai_generate_article_manual_ajax', 'awonapakarya_generate_article_manual_ajax_handler');