<?php
// Pastikan WordPress dimuat sepenuhnya sebelum menjalankan kode
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Menambahkan menu dan submenu di admin WordPress.
 */
function awonapakarya_admin_menu_pages() {
    add_menu_page(
        'AwonapaKarya AI Write',
        'AwonapaKarya AI Write',
        'manage_options',
        'ai-writer-awonapakarya',
        'awonapakarya_main_settings_page_content',
        'dashicons-superhero'
    );

    // Tambahkan submenu untuk API Key
    add_submenu_page(
        'ai-writer-awonapakarya', // Slug parent menu
        'Pengaturan API Key',
        'API Key',
        'manage_options',
        'ai-writer-awonapakarya-api-key', // Slug halaman baru
        'awonapakarya_api_key_settings_page_content' // Fungsi callback untuk halaman API Key
    );
}

/**
 * Konten halaman utama plugin.
 * Menampilkan tab pengaturan otomatisasi, generate judul, dan generate artikel manual.
 */
function awonapakarya_main_settings_page_content() {
    ?>
    <div class="wrap">
        <h1>AwonapaKarya AI Write</h1>
        <p>Plugin ini memungkinkan Anda membuat artikel secara otomatis menggunakan Gemini AI berdasarkan judul dan jadwal yang Anda tentukan.</p>

        <h2 class="nav-tab-wrapper">
            <a href="#settings-tab" class="nav-tab nav-tab-active" id="settings-tab-link">Pengaturan Otomatisasi</a>
            <a href="#generate-titles-tab" class="nav-tab" id="generate-titles-tab-link">Generate Judul</a>
            <a href="#manual-tab" class="nav-tab" id="manual-tab-link">Generate Artikel Manual</a>
        </h2>

        <div id="settings-tab" class="tab-content active">
            <form method="post" action="options.php">
                <?php
                settings_fields('awonapakarya_settings_group'); // Gunakan grup pengaturan otomatisasi
                do_settings_sections('ai-writer-awonapakarya');
                submit_button('Simpan Pengaturan');
                ?>
            </form>

            <h3>Status Penjadwalan:</h3>
            <?php
            $schedule_times_str = get_option('awonapakarya_schedule_times', '08:00,13:00,17:00');
            $schedule_times_array = explode(',', $schedule_times_str);
            $timezone = wp_timezone(); 

            if (empty($schedule_times_array[0])) {
                echo '<p>Tidak ada jadwal yang diatur. Silakan simpan jadwal di pengaturan di atas.</p>';
            } else {
                foreach ($schedule_times_array as $time_str) {
                    $time_str_clean = str_replace(':', '', $time_str);
                    $hook_name = 'awonapakarya_daily_generate_article_' . $time_str_clean;
                    $timestamp = wp_next_scheduled($hook_name);
                    if ($timestamp) {
                        $local_time = new DateTime('@' . $timestamp);
                        $local_time->setTimezone($timezone);
                        echo '<p>Jadwal Berikutnya (' . esc_html($time_str) . '): ' . $local_time->format(get_option('date_format') . ' ' . get_option('time_format')) . '</p>';
                    } else {
                        echo '<p>Jadwal ' . esc_html($time_str) . ' belum aktif. Ini akan diatur ulang setelah menyimpan pengaturan atau saat plugin diaktifkan.</p>';
                    }
                }
            }
            ?>
            <p class="description">Catatan: Untuk memastikan otomatisasi berjalan tepat waktu, disarankan untuk mengatur cron job server fisik yang memicu `wp-cron.php` setiap beberapa menit.</p>
        </div>

        <div id="generate-titles-tab" class="tab-content">
            <h3>Generate Judul dari Keyword:</h3>
            <form id="ai-form-generate-titles" method="post" action="">
                <label for="keywords_for_titles">Masukkan Keyword (dipisahkan koma):</label> <br>
                <textarea name="keywords_for_titles" id="keywords_for_titles" rows="5" cols="80" placeholder="contoh: teknologi terbaru, tips laptop, keamanan server" required></textarea>
                <input type="hidden" name="action" value="ai_generate_titles_ajax">
                <?php wp_nonce_field('ai_generate_titles_nonce', 'ai_titles_nonce_field'); ?>
                <input type="submit" value="Generate Judul" id="generate-titles-button" class="button button-secondary">
            </form>
            <p id="loading-titles-message" style="display: none; color: blue;">Sedang membuat judul, harap tunggu...</p>
            <div id="generated-titles-result">
            </div>
        </div>

        <div id="manual-tab" class="tab-content">
            <h3>Generate Artikel Manual:</h3>
            <form id="ai-form-manual" method="post" action="">
                <label for="manual_title">Masukkan Judul Artikel atau Prompt Manual:</label> <br>
                <textarea name="manual_title" id="manual_title" rows="5" cols="80" required></textarea> <br>
                <input type="hidden" name="action" value="ai_generate_article_manual_ajax">
                <?php wp_nonce_field('ai_generate_article_manual_nonce', 'ai_manual_nonce_field'); ?>
                <input type="submit" value="Generate Artikel Manual" id="generate-manual-button" class="button button-primary">
            </form>
            <p id="loading-message-manual" style="display: none; color: blue;">Proses Prompt sedang berjalan, harap tunggu...</p>
            <div id="ai-result-manual">
            </div>
        </div>
    </div>
    <style>
        .nav-tab-wrapper { margin-bottom: 20px; }
        .tab-content { display: none; padding-top: 20px; border-top: 1px solid #ccc; }
        .tab-content.active { display: block; }
        #generated-titles-list { margin-top: 15px; border: 1px solid #eee; padding: 10px; background-color: #fff; }
        #generated-titles-list label { display: block; margin-bottom: 5px; cursor: pointer; }
        #generated-titles-list input[type="checkbox"] { margin-right: 8px; }
        #add-selected-titles-button { margin-top: 15px; }
    </style>
    <script>
        jQuery(document).ready(function($) {
            // Tab switching logic
            $('.nav-tab-wrapper a').on('click', function(e) {
                e.preventDefault();
                $('.nav-tab').removeClass('nav-tab-active');
                $('.tab-content').removeClass('active');

                $(this).addClass('nav-tab-active');
                var targetTab = $(this).attr('href');
                $(targetTab).addClass('active');
            });

            // Trigger click on the first tab to show it by default
            $('#settings-tab-link').click();

            // Script untuk generate judul dari keyword
            $('#ai-form-generate-titles').on('submit', function(e) {
                e.preventDefault();

                $('#loading-titles-message').show();
                $('#generated-titles-result').html('');
                $('#generate-titles-button').prop('disabled', true);

                var keywords = $('#keywords_for_titles').val();
                var nonce = $('#ai_titles_nonce_field').val();

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ai_generate_titles_ajax',
                        keywords: keywords,
                        ai_titles_nonce_field: nonce
                    },
                    success: function(response) {
                        $('#loading-titles-message').hide();
                        $('#generate-titles-button').prop('disabled', false);

                        if (response.success) {
                            var titlesHtml = '<div id="generated-titles-list"><h3>Judul yang Dihasilkan:</h3>';
                            if (response.data.length > 0) {
                                titlesHtml += '<button type="button" id="select-all-titles" class="button button-secondary" style="margin-bottom: 10px;">Pilih Semua Judul</button><br>';

                                $.each(response.data, function(index, title) {
                                    titlesHtml += '<label><input type="checkbox" class="ai-title-checkbox" name="selected_titles[]" value="' + encodeURIComponent(title) + '"> ' + title + '</label><br>';
                                });
                                titlesHtml += '<button type="button" id="add-selected-titles-button" class="button button-primary" style="margin-top: 10px;">Tambahkan Judul Terpilih ke Jadwal Otomatis</button>';
                            } else {
                                titlesHtml += '<p>Tidak ada judul yang dihasilkan.</p>';
                            }
                            titlesHtml += '</div>';
                            $('#generated-titles-result').html(titlesHtml);

                            $('#select-all-titles').on('click', function() {
                                const allCheckboxes = $('.ai-title-checkbox');
                                let allAreChecked = true; 

                                if (allCheckboxes.length === 0) {
                                    allAreChecked = false; 
                                } else {
                                    allCheckboxes.each(function() {
                                        if (!$(this).prop('checked')) {
                                            allAreChecked = false; 
                                            return false; 
                                        }
                                    });
                                }
                                allCheckboxes.prop('checked', !allAreChecked);
                            });

                        } else {
                            $('#generated-titles-result').html('<p style="color: red;">' + response.data + '</p>');
                        }
                    },
                    error: function(xhr, status, error) {
                        $('#loading-titles-message').hide();
                        $('#generate-titles-button').prop('disabled', false);
                        $('#generated-titles-result').html('<p style="color: red;">Terjadi kesalahan AJAX: ' + error + '</p>');
                        console.error('AJAX Error:', status, error, xhr);
                    }
                });
            });

            // Script untuk menambahkan judul terpilih ke pengaturan keyword otomatis
            $(document).on('click', '#add-selected-titles-button', function() {
                var selectedTitles = [];
                $('input[name="selected_titles[]"]:checked').each(function() {
                    selectedTitles.push(decodeURIComponent($(this).val()));
                });

                if (selectedTitles.length === 0) {
                    alert('Pilih setidaknya satu judul untuk ditambahkan.');
                    return;
                }

                var existingTitles = $('#awonapakarya_keywords_list_input').val();
                var newTitles = existingTitles;
                if (newTitles.length > 0 && !newTitles.endsWith('\n')) {
                    newTitles += '\n'; 
                }
                newTitles += selectedTitles.join('\n'); 

                $('#awonapakarya_keywords_list_input').val(newTitles);

                alert('Judul terpilih telah ditambahkan ke "Daftar Judul Artikel Otomatis". Jangan lupa klik "Simpan Pengaturan" di tab "Pengaturan Otomatisasi".');

                $('#settings-tab-link').click();
            });

            // Script untuk generate artikel manual
            $('#ai-form-manual').on('submit', function(e) {
                e.preventDefault();

                $('#loading-message-manual').show();
                $('#ai-result-manual').html('');
                $('#generate-manual-button').prop('disabled', true);

                var title = $('#manual_title').val();
                var nonce = $('#ai_manual_nonce_field').val();

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ai_generate_article_manual_ajax',
                        title: title,
                        ai_manual_nonce_field: nonce
                    },
                    success: function(response) {
                        $('#loading-message-manual').hide();
                        $('#generate-manual-button').prop('disabled', false);

                        if (response.success) {
                            $('#ai-result-manual').html(response.data);
                        } else {
                            $('#ai-result-manual').html('<p style="color: red;">' + response.data + '</p>');
                        }
                    },
                    error: function(xhr, status, error) {
                        $('#loading-message-manual').hide();
                        $('#generate-manual-button').prop('disabled', false);
                        $('#ai-result-manual').html('<p style="color: red;">Terjadi kesalahan AJAX: ' + error + '</p>');
                        console.error('AJAX Error:', status, error, xhr);
                    }
                });
            });
        });
    </script>
    <?php
}

/**
 * Konten halaman pengaturan API Key.
 */
function awonapakarya_api_key_settings_page_content() {
    ?>
    <div class="wrap">
        <h1>Pengaturan Gemini API Key</h1>
        <p>Masukkan Gemini API Key Anda untuk mengizinkan plugin berinteraksi dengan layanan Gemini AI.</p>
        <form method="post" action="options.php">
            <?php
            settings_fields('awonapakarya_api_key_group'); 
            do_settings_sections('ai-writer-awonapakarya-api-key'); 
            submit_button('Simpan API Key');
            ?>
        </form>
    </div>
    <?php
}