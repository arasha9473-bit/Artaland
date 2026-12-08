<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Private project image storage. Files are stored without a public URL and
 * served only through an authenticated WordPress admin endpoint.
 */
final class ORIA_Media_Storage
{
    const MAX_FILES = 3;
    const MAX_TOTAL_FILES = 6;
    const MAX_ADDITIONAL_BATCH = 3;
    const MAX_FILE_BYTES = 8388608;

    public static function directory()
    {
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return new WP_Error('oria_upload_dir', 'مسیر ذخیره تصاویر در دسترس نیست.');
        }

        $directory = trailingslashit($uploads['basedir']) . '.oria-private';
        if (!file_exists($directory) && !wp_mkdir_p($directory)) {
            return new WP_Error('oria_private_dir', 'ساخت مسیر خصوصی تصاویر ممکن نشد.');
        }

        if (!is_dir($directory) || !is_writable($directory)) {
            return new WP_Error('oria_private_dir_not_writable', 'مسیر خصوصی تصاویر قابل نوشتن نیست.');
        }

        self::protect_directory($directory);
        return $directory;
    }

    private static function protect_directory($directory)
    {
        $deny = "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
        $htaccess = trailingslashit($directory) . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, $deny, LOCK_EX);
        }

        $web_config = trailingslashit($directory) . 'web.config';
        if (!file_exists($web_config)) {
            @file_put_contents($web_config, '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>', LOCK_EX);
        }

        $index = trailingslashit($directory) . 'index.php';
        if (!file_exists($index)) {
            @file_put_contents($index, "<?php\n// Silence is golden.\n", LOCK_EX);
        }
    }

    public static function private_path($storage_key)
    {
        $filename = basename((string) $storage_key);
        if ($filename === '' || $filename !== (string) $storage_key || strpos($filename, '..') !== false) {
            return new WP_Error('oria_invalid_storage_key', 'شناسه فایل معتبر نیست.');
        }

        $directory = self::directory();
        if (is_wp_error($directory)) { return $directory; }

        return trailingslashit($directory) . $filename;
    }

    public static function normalize_files($files)
    {
        if (empty($files) || !isset($files['name'])) {
            return array();
        }

        // PHP represents files[] as parallel arrays.
        if (is_array($files['name'])) {
            $normalized = array();
            foreach ($files['name'] as $index => $name) {
                $normalized[] = array(
                    'name' => $name,
                    'type' => isset($files['type'][$index]) ? $files['type'][$index] : '',
                    'tmp_name' => isset($files['tmp_name'][$index]) ? $files['tmp_name'][$index] : '',
                    'error' => isset($files['error'][$index]) ? $files['error'][$index] : UPLOAD_ERR_NO_FILE,
                    'size' => isset($files['size'][$index]) ? $files['size'][$index] : 0,
                );
            }
            return array_values(array_filter($normalized, function ($file) {
                return (int) $file['error'] !== UPLOAD_ERR_NO_FILE;
            }));
        }

        return ((int) $files['error'] === UPLOAD_ERR_NO_FILE) ? array() : array($files);
    }

    public static function store_for_request($request_id, $files, $space_label = '')
    {
        global $wpdb;

        $files = self::normalize_files($files);
        if (empty($files)) {
            return new WP_Error('oria_images_required', 'برای بررسی دفتر کار، حداقل یک تصویر بارگذاری کنید.', array('status' => 400));
        }
        if (count($files) > self::MAX_FILES) {
            return new WP_Error('oria_too_many_images', 'حداکثر سه تصویر برای هر درخواست مجاز است.', array('status' => 400));
        }

        $directory = self::directory();
        if (is_wp_error($directory)) {
            return $directory;
        }

        $stored_paths = array();
        $media_table = ORIA_Database::table('media');

        foreach ($files as $file) {
            $stored = self::store_one($directory, $request_id, $file);
            if (is_wp_error($stored)) {
                foreach ($stored_paths as $path) {
                    if (file_exists($path)) { @unlink($path); }
                }
                return $stored;
            }

            $inserted = $wpdb->insert($media_table, array(
                'request_id' => absint($request_id),
                'storage_key' => $stored['storage_key'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'file_size' => $stored['file_size'],
                'image_width' => $stored['width'],
                'image_height' => $stored['height'],
                'sha256_hash' => $stored['sha256_hash'],
                'space_label' => sanitize_text_field((string) $space_label),
                'created_at' => ORIA_Database::now(),
            ));

            if (!$inserted) {
                @unlink($stored['path']);
                foreach ($stored_paths as $path) {
                    if (file_exists($path)) { @unlink($path); }
                }
                return new WP_Error('oria_media_record_failed', 'ثبت اطلاعات یکی از تصاویر انجام نشد.', array('status' => 500));
            }

            $stored_paths[] = $stored['path'];
        }

        return count($stored_paths);
    }

    private static function store_one($directory, $request_id, array $file)
    {
        $error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            return new WP_Error('oria_upload_error', 'بارگذاری یکی از تصاویر با خطا مواجه شد.', array('status' => 400));
        }

        $tmp = isset($file['tmp_name']) ? $file['tmp_name'] : '';
        $size = isset($file['size']) ? (int) $file['size'] : 0;
        if (!$tmp || !is_uploaded_file($tmp) || $size < 1 || $size > self::MAX_FILE_BYTES) {
            return new WP_Error('oria_invalid_upload', 'هر تصویر باید معتبر و حداکثر ۸ مگابایت باشد.', array('status' => 400));
        }

        $image_info = @getimagesize($tmp);
        if (!$image_info || empty($image_info['mime'])) {
            return new WP_Error('oria_not_image', 'فایل بارگذاری‌شده یک تصویر معتبر نیست.', array('status' => 400));
        }

        $mime = strtolower((string) $image_info['mime']);
        $allowed = array(
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        );

        if (!isset($allowed[$mime])) {
            return new WP_Error('oria_image_type', 'فقط تصاویر JPG، PNG و WEBP مجاز هستند.', array('status' => 400));
        }

        $width = isset($image_info[0]) ? (int) $image_info[0] : 0;
        $height = isset($image_info[1]) ? (int) $image_info[1] : 0;
        if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000 || ($width * $height) > 24000000) {
            return new WP_Error('oria_image_dimensions', 'ابعاد تصویر بیش از محدوده مجاز است.', array('status' => 400));
        }

        $extension = $allowed[$mime];
        try {
            $filename = 'request-' . absint($request_id) . '-' . bin2hex(random_bytes(18)) . '.' . $extension;
        } catch (Exception $e) {
            return new WP_Error('oria_random_failed', 'ساخت نام امن فایل ممکن نشد.', array('status' => 500));
        }

        $target = trailingslashit($directory) . $filename;
        if (!@move_uploaded_file($tmp, $target)) {
            return new WP_Error('oria_file_move_failed', 'ذخیره امن یکی از تصاویر انجام نشد.', array('status' => 500));
        }

        // Re-encode with GD when available to remove EXIF and other embedded
        // metadata. The original format and visual dimensions are retained.
        self::strip_metadata_if_possible($target, $mime);

        $final_size = (int) filesize($target);
        return array(
            'path' => $target,
            'storage_key' => $filename,
            'original_name' => sanitize_file_name(isset($file['name']) ? $file['name'] : 'project-image'),
            'mime_type' => $mime,
            'file_size' => $final_size,
            'width' => $width,
            'height' => $height,
            'sha256_hash' => hash_file('sha256', $target),
        );
    }

    private static function strip_metadata_if_possible($path, $mime)
    {
        $loader = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $loader = 'imagecreatefromjpeg';
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $loader = 'imagecreatefrompng';
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $loader = 'imagecreatefromwebp';
        }

        if (!$loader) { return; }

        $image = @$loader($path);
        if (!$image) { return; }

        if ($mime === 'image/jpeg') {
            @imagejpeg($image, $path, 88);
        } elseif ($mime === 'image/png') {
            @imagepng($image, $path, 6);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            @imagewebp($image, $path, 88);
        }

        imagedestroy($image);
    }

    public static function send_to_browser($media_id)
    {
        global $wpdb;

        if (!current_user_can('manage_options')) {
            wp_die('دسترسی غیرمجاز', 403);
        }

        $table = ORIA_Database::table('media');
        $media = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint($media_id)));
        if (!$media) {
            wp_die('تصویر پیدا نشد.', 404);
        }

        $directory = self::directory();
        if (is_wp_error($directory)) {
            wp_die('مسیر تصویر در دسترس نیست.', 500);
        }

        $filename = basename((string) $media->storage_key);
        $path = trailingslashit($directory) . $filename;
        if (!is_file($path) || !is_readable($path)) {
            wp_die('فایل تصویر در دسترس نیست.', 404);
        }

        $mime = in_array($media->mime_type, array('image/jpeg', 'image/png', 'image/webp'), true) ? $media->mime_type : 'application/octet-stream';
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="project-image-' . absint($media->id) . '"');
        readfile($path);
        exit;
    }

    public static function cleanup_older_than($days)
    {
        global $wpdb;

        $days = max(1, min(365, absint($days)));
        $table = ORIA_Database::table('media');
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, storage_key FROM {$table} WHERE created_at < %s ORDER BY id ASC LIMIT 500",
            $cutoff
        ));

        if (empty($rows)) { return 0; }

        $directory = self::directory();
        $ids = array();
        if (!is_wp_error($directory)) {
            foreach ($rows as $row) {
                $filename = basename((string) $row->storage_key);
                $path = trailingslashit($directory) . $filename;
                if (is_file($path)) { @unlink($path); }
                $ids[] = absint($row->id);
            }
        }

        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids));
        }

        return count($ids);
    }

    public static function delete_by_request($request_id)
    {
        global $wpdb;

        $request_id = absint($request_id);
        $table = ORIA_Database::table('media');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT storage_key FROM {$table} WHERE request_id = %d", $request_id));
        $directory = self::directory();

        if (!is_wp_error($directory)) {
            foreach ($rows as $row) {
                $path = trailingslashit($directory) . basename($row->storage_key);
                if (is_file($path)) { @unlink($path); }
            }
            // Also remove files created inside a transaction that was rolled back
            // before the related media rows became visible.
            foreach (array('jpg', 'png', 'webp') as $extension) {
                $matches = glob(trailingslashit($directory) . 'request-' . $request_id . '-*.' . $extension);
                if (is_array($matches)) {
                    foreach ($matches as $path) {
                        if (is_file($path)) { @unlink($path); }
                    }
                }
            }
        }

        $wpdb->delete($table, array('request_id' => $request_id), array('%d'));
    }
}
