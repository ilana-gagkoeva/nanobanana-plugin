<?php
/*
Plugin Name: Banana AI Generator
Description: Prompt + image upload AI generator integration for WordPress.
Version: 0.1.0
Author: Gagkoeva Ilana 
*/

if (!defined('ABSPATH')) {
    exit;
}

define('BANANA_AI_API_GENERATE_URL', 'https://api.nanobananaapi.ai/api/v1/nanobanana/generate');

/**
 * 1. Admin settings page for API key
 */
add_action('admin_menu', function () {
    add_options_page(
        'Banana AI Generator',
        'Banana AI Generator',
        'manage_options',
        'banana-ai-generator',
        'banana_ai_render_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('banana_ai_settings', 'banana_ai_api_key');
});

function banana_ai_render_settings_page() {
    ?>
    <div class="wrap">
        <h1>Banana AI Generator</h1>

        <form method="post" action="options.php">
            <?php settings_fields('banana_ai_settings'); ?>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="banana_ai_api_key">API Key</label>
                    </th>
                    <td>
                        <input
                            type="password"
                            id="banana_ai_api_key"
                            name="banana_ai_api_key"
                            value="<?php echo esc_attr(get_option('banana_ai_api_key')); ?>"
                            class="regular-text"
                        >
                        <p class="description">
                            Храни API-ключ только здесь, не в JavaScript и не в HTML.
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}


add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'banana-ai-generator-css',
        plugin_dir_url(__FILE__) . 'banana-ai-generator.css',
        [],
        '0.1.0'
    );

    wp_enqueue_script(
        'banana-ai-generator-js',
        plugin_dir_url(__FILE__) . 'banana-ai-generator.js',
        [],
        '0.1.0',
        true
    );

    wp_localize_script('banana-ai-generator-js', 'bananaAiConfig', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('banana_ai_nonce'),
    ]);
});

add_shortcode('banana_ai_generator', function () {
    ob_start();
    ?>
    <div class="banana-ai-box">
        <h3>AI Image Generator</h3>

        <label for="banana-ai-prompt">Prompt</label>
        <textarea
            id="banana-ai-prompt"
            rows="5"
            placeholder="Например: сделай из этого фото профессиональный портрет в студии..."
        ></textarea>

        <label for="banana-ai-image-size">Размер</label>
        <select id="banana-ai-image-size">
            <option value="1:1">1:1 — square</option>
            <option value="16:9">16:9 — landscape</option>
            <option value="9:16">9:16 — portrait</option>
            <option value="4:3">4:3</option>
            <option value="3:4">3:4</option>
        </select>

        <label for="banana-ai-image">Фото для редактирования, необязательно</label>
        <input
    type="file"
    id="banana-ai-image"
    name="images[]"
    accept="image/jpeg,image/png,image/webp"
    multiple
>
<p class="banana-ai-help">Можно прикрепить до 8 фото.</p>
        <button type="button" id="banana-ai-submit">
            Сгенерировать
        </button>

        <div id="banana-ai-status"></div>
        <div id="banana-ai-result"></div>
    </div>
    <?php
    return ob_get_clean();
});

add_action('wp_ajax_banana_ai_generate', 'banana_ai_generate');
add_action('wp_ajax_nopriv_banana_ai_generate', 'banana_ai_generate');

function banana_ai_generate() {
    check_ajax_referer('banana_ai_nonce', 'nonce');

    $api_key = trim((string) get_option('banana_ai_api_key'));

    if (empty($api_key)) {
        wp_send_json_error([
            'message' => 'API key is not configured.'
        ], 400);
    }

    $prompt = isset($_POST['prompt']) ? sanitize_textarea_field($_POST['prompt']) : '';
    $image_size = isset($_POST['image_size']) ? sanitize_text_field($_POST['image_size']) : '1:1';

    if (empty($prompt)) {
        wp_send_json_error([
            'message' => 'Prompt is required.'
        ], 400);
    }

    $allowed_sizes = ['1:1', '16:9', '9:16', '4:3', '3:4', '3:2', '2:3', '5:4', '4:5', '21:9'];

    if (!in_array($image_size, $allowed_sizes, true)) {
        $image_size = '1:1';
    }

$image_urls = [];

if (!empty($_FILES['images']['name'][0])) {
    if (count($_FILES['images']['name']) > 8) {
        wp_send_json_error([
            'message' => 'You can upload up to 8 images.'
        ], 400);
    }

    foreach ($_FILES['images']['name'] as $index => $name) {
        if (empty($name)) {
            continue;
        }

        $single_file = [
            'name'     => $_FILES['images']['name'][$index],
            'type'     => $_FILES['images']['type'][$index],
            'tmp_name' => $_FILES['images']['tmp_name'][$index],
            'error'    => $_FILES['images']['error'][$index],
            'size'     => $_FILES['images']['size'][$index],
        ];

        $uploaded_url = banana_ai_handle_uploaded_image($single_file);

        if (is_wp_error($uploaded_url)) {
            wp_send_json_error([
                'message' => $uploaded_url->get_error_message()
            ], 400);
        }

        $image_urls[] = $uploaded_url;
    }
}

   $generation_type = !empty($image_urls) ? 'IMAGETOIAMGE' : 'TEXTTOIAMGE';

    $body = [
        'prompt'      => $prompt,
        'numImages'   => 1,
        'type'        => $generation_type,
        'image_size'  => $image_size,
        'callBackUrl' => rest_url('banana-ai/v1/callback'),
    ];
if (!empty($image_urls)) {
    $body['imageUrls'] = $image_urls;
}

    $response = wp_remote_post(BANANA_AI_API_GENERATE_URL, [
        'timeout' => 60,
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json',
        ],
        'body' => wp_json_encode($body),
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error([
            'message' => $response->get_error_message()
        ], 500);
    }

    $status_code = wp_remote_retrieve_response_code($response);
    $raw_body = wp_remote_retrieve_body($response);
    $data = json_decode($raw_body, true);

    if ($status_code < 200 || $status_code >= 300) {
        wp_send_json_error([
            'message' => 'API request failed.',
            'status'  => $status_code,
            'raw'     => $raw_body,
        ], 500);
    }

    if (!is_array($data)) {
        wp_send_json_error([
            'message' => 'Invalid API response.',
            'raw'     => $raw_body,
        ], 500);
    }

    $task_id = $data['data']['taskId'] ?? '';

    if (!$task_id) {
        wp_send_json_error([
            'message' => 'Task ID not found in API response.',
            'raw'     => $data,
        ], 500);
    }


    set_transient('banana_ai_task_' . $task_id, [
        'status' => 'processing',
        'result_image_url' => '',
        'created_at' => time(),
    ], DAY_IN_SECONDS);

    wp_send_json_success([
        'message' => 'Task created.',
        'taskId'  => $task_id,
    ]);
}


function banana_ai_handle_uploaded_image($file) {
    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    if (!function_exists('wp_generate_attachment_metadata')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    $allowed_mimes = [
        'jpg|jpeg' => 'image/jpeg',
        'png'      => 'image/png',
        'webp'     => 'image/webp',
    ];

    $file_type = wp_check_filetype($file['name'], $allowed_mimes);

    if (empty($file_type['type'])) {
        return new WP_Error('invalid_file_type', 'Only JPG, PNG and WEBP images are allowed.');
    }

    if ($file['size'] > 10 * 1024 * 1024) {
        return new WP_Error('file_too_large', 'Image must be smaller than 10MB.');
    }

    $upload = wp_handle_upload($file, [
        'test_form' => false,
        'mimes'     => $allowed_mimes,
    ]);

    if (isset($upload['error'])) {
        return new WP_Error('upload_error', $upload['error']);
    }

    $attachment = [
        'post_mime_type' => $upload['type'],
        'post_title'     => sanitize_file_name(pathinfo($upload['file'], PATHINFO_FILENAME)),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ];

    $attachment_id = wp_insert_attachment($attachment, $upload['file']);

    if (is_wp_error($attachment_id)) {
        return $attachment_id;
    }

    $metadata = wp_generate_attachment_metadata($attachment_id, $upload['file']);
    wp_update_attachment_metadata($attachment_id, $metadata);

    return wp_get_attachment_url($attachment_id);
}


add_action('rest_api_init', function () {
    register_rest_route('banana-ai/v1', '/callback', [
        'methods'  => 'POST',
        'callback' => 'banana_ai_callback',
        'permission_callback' => '__return_true',
    ]);
});

function banana_ai_callback(WP_REST_Request $request) {
    $payload = $request->get_json_params();

    $code = $payload['code'] ?? null;
    $msg = $payload['msg'] ?? '';
    $task_id = $payload['data']['taskId'] ?? '';
    $result_image_url = $payload['data']['info']['resultImageUrl'] ?? '';

    if (!$task_id) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Missing taskId.'
        ], 400);
    }

    if ((int) $code === 200 && $result_image_url) {
        set_transient('banana_ai_task_' . $task_id, [
            'status' => 'completed',
            'result_image_url' => esc_url_raw($result_image_url),
            'message' => $msg,
            'updated_at' => time(),
        ], DAY_IN_SECONDS);
    } else {
        set_transient('banana_ai_task_' . $task_id, [
            'status' => 'failed',
            'result_image_url' => '',
            'message' => sanitize_text_field($msg),
            'updated_at' => time(),
        ], DAY_IN_SECONDS);
    }

    return new WP_REST_Response([
        'success' => true,
        'message' => 'Callback received.'
    ], 200);
}


add_action('wp_ajax_banana_ai_check_status', 'banana_ai_check_status');
add_action('wp_ajax_nopriv_banana_ai_check_status', 'banana_ai_check_status');

function banana_ai_check_status() {
    check_ajax_referer('banana_ai_nonce', 'nonce');

    $task_id = isset($_POST['taskId']) ? sanitize_text_field($_POST['taskId']) : '';

    if (!$task_id) {
        wp_send_json_error([
            'message' => 'Missing taskId.'
        ], 400);
    }

    $task = get_transient('banana_ai_task_' . $task_id);

    if (!$task) {
        wp_send_json_error([
            'message' => 'Task not found or expired.'
        ], 404);
    }

    wp_send_json_success($task);
}