<?php

/*
Plugin Name: Scy / AVIF Converter
Plugin URI: https://github.com/scysys/scy-wp-avif-converter
Description: Converts uploads to AVIF and serves them dynamically.
Version: 1.0.0
Author: scysys
Author URI: https://github.com/scysys/
License: Licensed under the MIT License
Text Domain: scy-avif-converter
*/

if (! defined('ABSPATH')) {
    exit;
}

class WPAvifConverter
{

    public function __construct()
    {

        add_filter('wp_generate_attachment_metadata', [$this, 'convert_to_avif'], 10, 2);
        add_filter('the_content', [$this, 'filter_image_urls']);
        add_filter('post_thumbnail_html', [$this, 'filter_image_urls']);
        add_filter('wp_get_attachment_image_src', [$this, 'filter_attachment_image_src'], 10, 4);
        add_filter('manage_media_columns', [$this, 'add_avif_column']);
        add_action('manage_media_custom_column', [$this, 'render_avif_column'], 10, 2);
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_filter('cron_schedules', [$this, 'add_custom_cron_schedules']);
        add_action('wp', [$this, 'schedule_conversion_check']);
        add_action('avif_conversion_cron', [$this, 'convert_all_existing_images']);
        add_action('admin_post_generate_avif_now', [$this, 'generate_avif_now']);
        add_action('admin_post_run_avif_converter_cron', [$this, 'run_avif_converter_cron']);
        add_action('wp_ajax_avif_regen_init', [$this, 'avif_regen_init']);
        add_action('wp_ajax_avif_regen_next', [$this, 'avif_regen_next']);
        add_action('admin_notices', [$this, 'admin_notices']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_nonce']);
    }

    public function convert_to_avif($metadata, $attachment_id)
    {

        // Use the directory of the original file because WordPress stores size filenames without subfolders
        // This fixes wrong paths like uploads/filename-300x200.png by pointing to uploads/YYYY/MM/filename-300x200.png
        $original     = get_attached_file($attachment_id);
        $original_dir = $original ? dirname($original) : '';

        if (! empty($metadata['sizes'])) {
            foreach ($metadata['sizes'] as $s) {
                if (! empty($s['file'])) {
                    $path = $original_dir ? trailingslashit($original_dir) . $s['file'] : $s['file'];
                    $this->generate_avif_file($path);
                }
            }
        }

        if ($original) {
            $this->generate_avif_file($original);
        }

        return $metadata;
    }

    private function generate_avif_file($path)
    {

        $info = pathinfo($path);
        if (empty($info['extension'])) {
            return;
        }
        $ext = strtolower($info['extension']);
        if (! in_array($ext, ['jpg', 'jpeg', 'png'])) {
            return;
        }
        $avif = $path . '.avif';
        if (file_exists($avif)) {
            return;
        }
        $method  = get_option('avif_converter_method', 'gd');
        $quality = (int) get_option('avif_converter_quality', 82);

        if ($method === 'gd' && function_exists('imageavif')) {
            if ($ext === 'jpg' || $ext === 'jpeg') {
                $img = @imagecreatefromjpeg($path);
            } else {
                $img = @imagecreatefrompng($path);
                if ($img) {
                    imagepalettetotruecolor($img);
                    imagealphablending($img, true);
                    imagesavealpha($img, true);
                }
            }
            if ($img) {
                imageavif($img, $avif, $quality);
                imagedestroy($img);
            }
        } elseif ($method === 'imagick' && class_exists('Imagick')) {
            try {
                $im = new Imagick($path);
                $im->setImageFormat('avif');
                $im->setImageCompressionQuality($quality);
                if (method_exists($im, 'setOption')) {
                    $im->setOption('avif:effort', '4');
                }
                $im->writeImage($avif);
                $im->clear();
                $im->destroy();
            } catch (Exception $e) {
                // Swallow to avoid fatal and let WP continue
            }
        }
    }

    public function filter_image_urls($content)
    {

        return preg_replace_callback(
            '/(https?:\/\/[^\s"]+\.(?:jpg|jpeg|png))(?!\.avif)/i',
            function ($matches) {
                $avif_url  = $matches[1] . '.avif';
                $avif_file = str_replace(wp_upload_dir()['baseurl'], wp_upload_dir()['basedir'], $avif_url);
                if (! file_exists($avif_file)) {
                    $original = str_replace(wp_upload_dir()['baseurl'], wp_upload_dir()['basedir'], $matches[1]);
                    $this->generate_avif_file($original);
                }
                if (file_exists($avif_file)) {
                    return $avif_url;
                }
                return $matches[1];
            },
            $content
        );
    }

    public function filter_attachment_image_src($image, $attachment_id, $size, $icon)
    {

        if (! empty($image[0]) && ! preg_match('/\.avif$/i', $image[0])) {
            $avif_url  = $image[0] . '.avif';
            $avif_file = str_replace(wp_upload_dir()['baseurl'], wp_upload_dir()['basedir'], $avif_url);
            if (file_exists($avif_file)) {
                $image[0] = $avif_url;
            }
        }
        return $image;
    }

    public function add_avif_column($columns)
    {

        $columns['avif_status'] = __('AVIF Status', 'scy-avif-converter');
        return $columns;
    }

    public function render_avif_column($column_name, $attachment_id)
    {

        if ($column_name !== 'avif_status') {
            return;
        }
        $path = get_attached_file($attachment_id);
        if (! $path) {
            return;
        }
        $info = pathinfo($path);
        $ext  = strtolower($info['extension']);
        if ($ext === 'avif') {
            echo '<span style="color: green;">Already AVIF</span>';
            return;
        }
        if (! in_array($ext, ['jpg', 'jpeg', 'png'])) {
            echo '<span style="color: orange;">Not supported</span>';
            return;
        }
        $avif_file = $path . '.avif';
        if (file_exists($avif_file)) {
            $orig_url   = str_replace(wp_upload_dir()['basedir'], wp_upload_dir()['baseurl'], $path);
            $avif_url   = str_replace(wp_upload_dir()['basedir'], wp_upload_dir()['baseurl'], $avif_file);
            $orig_size  = @filesize($path);
            $avif_size  = @filesize($avif_file);
            $orig_human = $this->format_file_size($orig_size);
            $avif_human = $this->format_file_size($avif_size);
            $saved      = ($orig_size && $avif_size) ? round((1 - ($avif_size / $orig_size)) * 100, 2) : 0;
            echo '<span style="color: green;">Exists</span><br>';
            echo '<strong>Original:</strong> <a href="' . esc_url($orig_url) . '" target="_blank" rel="noopener" style="color: #097dff;">' . esc_html($orig_human) . '</a><br>';
            echo '<strong>AVIF:</strong> <a href="' . esc_url($avif_url) . '" target="_blank" rel="noopener" style="color: #097dff;">' . esc_html($avif_human) . ' (' . esc_html($saved) . '% saved)</a>';
        } else {
            $gen_url = wp_nonce_url(
                admin_url('admin-post.php?action=generate_avif_now&file=' . urlencode($path)),
                'generate_avif_now'
            );
            echo '<a href="' . esc_url($gen_url) . '" style="color: red;">Missing (Generate now)</a>';
        }
    }

    private function format_file_size($size)
    {

        if ($size >= 1048576) {
            return round($size / 1048576, 2) . ' MB';
        } elseif ($size >= 1024) {
            return round($size / 1024, 2) . ' KB';
        }
        return (int) $size . ' B';
    }

    public function generate_avif_now()
    {

        if (! current_user_can('manage_options')) {
            wp_die('You do not have permission.');
        }
        check_admin_referer('generate_avif_now');
        if (isset($_GET['file'])) {
            $file_path = sanitize_text_field(wp_unslash($_GET['file']));
            $this->generate_avif_file($file_path);
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('upload.php'));
        exit;
    }

    public function add_settings_page()
    {

        add_options_page(
            'AVIF Converter',
            'AVIF Converter',
            'manage_options',
            'avif-converter',
            [$this, 'render_settings_page']
        );
    }

    public function render_settings_page()
    {

        $limit             = get_option('avif_converter_cron_limit', 25);
        $freq              = get_option('avif_converter_cron_frequency', 'hourly');
        $method            = get_option('avif_converter_method', 'gd');
        $quality           = (int) get_option('avif_converter_quality', 82);
        $gd_available      = extension_loaded('gd') ? 'Available' : 'Not Available';
        $imagick_available = class_exists('Imagick') ? 'Available' : 'Not Available';
        echo '<div class="wrap">';
        echo '<h1>AVIF Converter Settings</h1>';
        echo '<p>This plugin automatically converts images to AVIF format and serves them dynamically. A cron job runs hourly by default to check for new images and converts them if needed.<br/>Converted images are displayed automatically on the website, ensuring better performance with minimal effort.</p>';
        echo '<form method="post" action="options.php">';
        settings_fields('avif_converter_settings');
        do_settings_sections('avif-converter');
        submit_button();
        echo '</form>';
        echo '<h3>Conversion Method Availability</h3>';
        echo '<p><strong>GD:</strong> ' . esc_html($gd_available) . '</p>';
        echo '<p><strong>Imagick:</strong> ' . esc_html($imagick_available) . '</p>';
        echo '<hr>';
        echo '<h2>Run Cron Job Manually</h2>';
        echo '<p>This cron job processes <strong>' . esc_html($limit) . '</strong> images per run and runs <strong>' . esc_html($freq) . '</strong>.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php?action=run_avif_converter_cron')) . '">';
        wp_nonce_field('run_avif_converter_cron_nonce');
        submit_button('Run Cron Now', 'secondary');
        echo '</form>';
        echo '<hr>';
        echo '<h2>Regenerate All Images</h2>';
        echo '<p>Press the button below to regenerate all images. The terminal will appear and show each step in a new line.</p>';
        echo '<button id="avif-start-regen" class="button button-primary">Regenerate All</button>';
        echo '<div style="width:100%;height:400px;background:#000;color:#0f0;font-family:monospace;overflow:auto;margin-top:10px;padding:5px;white-space:pre-wrap;display:none" id="avif-terminal"></div>';
        echo '<hr>';
        echo '<p style="margin-top:2em;">Thank you for using AVIF Converter. If this plugin has helped you, <a href="https://buy.stripe.com/6oU8wR5NebIy9Rb4sB3F600" target="_blank" rel="noopener">please consider donating</a>.</p>';
        echo '</div>';
        ?>
        <script>
            (function ($) {
                let running = false;
                const terminalBox = $('#avif-terminal');
                $('#avif-start-regen').on('click', function (e) {
                    e.preventDefault();
                    if (running) return;
                    running = true;
                    terminalBox.hide().text('').show();
                    terminalBox.append("Initializing...\n");
                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: { action: 'avif_regen_init', security: scyAvif.security },
                        success: function (resp) {
                            if (resp === 'ok') {
                                terminalBox.append("Starting...\n");
                                nextImage();
                            } else {
                                terminalBox.append("Error: " + resp + "\n");
                                running = false;
                            }
                        },
                        error: function () {
                            terminalBox.append("Error occurred.\n");
                            running = false;
                        }
                    });
                });
                function nextImage() {
                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: { action: 'avif_regen_next', security: scyAvif.security },
                        dataType: 'json',
                        success: function (resp) {
                            terminalBox.append(resp.msg + "\n");
                            terminalBox.scrollTop(terminalBox[0].scrollHeight);
                            if (resp.done) {
                                terminalBox.append("All done.\n");
                                running = false;
                            } else {
                                setTimeout(nextImage, 100);
                            }
                        },
                        error: function () {
                            terminalBox.append("Error on chunk.\n");
                            running = false;
                        }
                    });
                }
            })(jQuery);
        </script>
        <?php

    }

    public function register_settings()
    {

        register_setting('avif_converter_settings', 'avif_converter_method');
        register_setting('avif_converter_settings', 'avif_converter_cron_limit');
        register_setting('avif_converter_settings', 'avif_converter_cron_frequency');
        register_setting('avif_converter_settings', 'avif_converter_quality');

        add_settings_section('avif_converter_main', 'General Settings', null, 'avif-converter');

        add_settings_field(
            'avif_converter_method',
            'Conversion Method',
            function () {
                $m = get_option('avif_converter_method', 'gd');
                echo '<select name="avif_converter_method">';
                echo '<option value="gd"' . selected($m, 'gd', false) . '>GD</option>';
                if (class_exists('Imagick')) {
                    echo '<option value="imagick"' . selected($m, 'imagick', false) . '>Imagick</option>';
                }
                echo '</select>';
            },
            'avif-converter',
            'avif_converter_main'
        );

        add_settings_field(
            'avif_converter_quality',
            'AVIF Quality',
            function () {
                $q = (int) get_option('avif_converter_quality', 82);
                echo '<input type="number" name="avif_converter_quality" min="0" max="100" value="' . esc_attr($q) . '" style="width:60px;">';
            },
            'avif-converter',
            'avif_converter_main'
        );

        add_settings_field(
            'avif_converter_cron_limit',
            'Files Per Cron Run',
            function () {
                $l = (int) get_option('avif_converter_cron_limit', 25);
                echo '<input type="number" name="avif_converter_cron_limit" min="1" value="' . esc_attr($l) . '" style="width:60px;">';
            },
            'avif-converter',
            'avif_converter_main'
        );

        add_settings_field(
            'avif_converter_cron_frequency',
            'Cron Frequency',
            function () {
                $c    = get_option('avif_converter_cron_frequency', 'hourly');
                $opts = [
                    'every_five_minutes'    => 'Every 5 Minutes',
                    'every_fifteen_minutes' => 'Every 15 Minutes',
                    'every_thirty_minutes'  => 'Every 30 Minutes',
                    'hourly'                => 'Hourly',
                    'twicedaily'            => 'Twice Daily',
                    'daily'                 => 'Daily',
                ];
                echo '<select name="avif_converter_cron_frequency">';
                foreach ($opts as $val => $lbl) {
                    echo '<option value="' . esc_attr($val) . '"' . selected($c, $val, false) . '>' . esc_html($lbl) . '</option>';
                }
                echo '</select>';
            },
            'avif-converter',
            'avif_converter_main'
        );
    }

    public function add_custom_cron_schedules($schedules)
    {

        $schedules['every_five_minutes']    = [
            'interval' => 5 * 60,
            'display'  => 'Every 5 Minutes',
        ];
        $schedules['every_fifteen_minutes'] = [
            'interval' => 15 * 60,
            'display'  => 'Every 15 Minutes',
        ];
        $schedules['every_thirty_minutes']  = [
            'interval' => 30 * 60,
            'display'  => 'Every 30 Minutes',
        ];
        return $schedules;
    }

    public function schedule_conversion_check()
    {

        $freq = get_option('avif_converter_cron_frequency', 'hourly');
        $time = wp_next_scheduled('avif_conversion_cron');
        if ($time) {
            $current = wp_get_schedule($time, 'avif_conversion_cron');
            if ($current !== $freq) {
                wp_unschedule_event($time, 'avif_conversion_cron');
            }
        }
        if (! wp_next_scheduled('avif_conversion_cron')) {
            wp_schedule_event(time(), $freq, 'avif_conversion_cron');
        }
    }

    public function convert_all_existing_images()
    {

        $base   = wp_upload_dir()['basedir'];
        $images = $this->scan_directory_for_images($base);
        $limit  = (int) get_option('avif_converter_cron_limit', 25);
        $batch  = array_slice($images, 0, $limit);
        foreach ($batch as $img) {
            $this->generate_avif_file($img);
        }
    }

    private function scan_directory_for_images($dir)
    {

        $list  = [];
        $files = @scandir($dir);
        if (! $files) {
            return $list;
        }
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $full = $dir . '/' . $f;
            if (is_dir($full)) {
                $list = array_merge($list, $this->scan_directory_for_images($full));
            } elseif (preg_match('/\.(jpe?g|png)$/i', $f)) {
                $list[] = $full;
            }
        }
        return $list;
    }

    public function run_avif_converter_cron()
    {

        check_admin_referer('run_avif_converter_cron_nonce');
        if (! current_user_can('manage_options')) {
            wp_die('You do not have permission.');
        }
        do_action('avif_conversion_cron');
        wp_redirect(add_query_arg('avif_message', 'cron_success', admin_url('admin.php?page=avif-converter')));
        exit;
    }

    public function avif_regen_init()
    {

        check_ajax_referer('scy_avif_nonce', 'security');
        if (! current_user_can('manage_options')) {
            echo 'No permission';
            exit;
        }
        $all = $this->collect_all_images();
        set_transient('avif_regen_list', $all, 3600);
        echo 'ok';
        exit;
    }

    public function avif_regen_next()
    {

        check_ajax_referer('scy_avif_nonce', 'security');
        if (! current_user_can('manage_options')) {
            wp_send_json_error('No permission');
        }
        $list = get_transient('avif_regen_list');
        if (! $list || ! is_array($list) || count($list) === 0) {
            wp_send_json(['done' => true, 'msg' => "No images left to process."]);
        }
        $img       = array_shift($list);
        $file_name = sanitize_file_name(basename($img));
        $this->generate_avif_file($img);
        set_transient('avif_regen_list', $list, 3600);
        if (count($list) === 0) {
            wp_send_json(['done' => true, 'msg' => "Regenerated: $file_name"]);
        }
        wp_send_json(['done' => false, 'msg' => "Regenerated: $file_name"]);
    }

    private function collect_all_images()
    {

        $base     = wp_upload_dir()['basedir'];
        $arr      = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $n = $file->getFilename();
                if (preg_match('/\.(jpe?g|png)$/i', $n)) {
                    $arr[] = $file->getPathname();
                }
            }
        }
        return $arr;
    }

    public function admin_notices()
    {

        if (isset($_GET['_wpnonce'])) {
            check_admin_referer('generate_avif_now');
        }
        if (isset($_GET['avif_message'])) {
            $wm = sanitize_text_field(wp_unslash($_GET['avif_message']));
            if ($wm === 'cron_success') {
                echo '<div class="notice notice-success is-dismissible"><p>Cron job started. Limited batch will regenerate.</p></div>';
            }
        }
        if (isset($_GET['settings-updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>';
        }
    }

    public function enqueue_nonce()
    {

        if (is_admin()) {
            wp_localize_script('jquery', 'scyAvif', [
                'security' => wp_create_nonce('scy_avif_nonce'),
            ]);
        }
    }

}

new WPAvifConverter();

register_deactivation_hook(
    __FILE__,

    function () {
        wp_clear_scheduled_hook('avif_conversion_cron');
    }
);
