<?php
// openai_client.php — minimal OpenAI Images client for AI graphic generation.
require_once __DIR__ . '/config.php';

/**
 * Generate an image from a text prompt and save it under /uploads.
 *
 * @return array{ok:bool, url:string, path:string, revised_prompt:string, error:string}
 */
function openai_generate_image(string $prompt, string $size = '1024x1024'): array {
    global $OPENAI_API_KEY, $OPENAI_IMAGE_MODEL;

    $prompt = trim($prompt);
    if ($prompt === '') {
        return ['ok' => false, 'error' => 'No image description given.'];
    }
    if (empty($OPENAI_API_KEY)) {
        return ['ok' => false, 'error' => 'No OpenAI API key configured in config.php.'];
    }

    $model = $OPENAI_IMAGE_MODEL ?: 'gpt-image-1';
    $payload = ['model' => $model, 'prompt' => $prompt, 'size' => $size, 'n' => 1];
    // dall-e-3 needs an explicit response_format to return base64.
    if ($model === 'dall-e-3') { $payload['response_format'] = 'b64_json'; }

    $ch = curl_init('https://api.openai.com/v1/images/generations');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $OPENAI_API_KEY,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT    => 180,
    ]);
    $raw  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'error' => 'Connection error: ' . $err];
    }
    $data = json_decode($raw, true);
    if ($code !== 200) {
        return ['ok' => false, 'error' => 'OpenAI error: ' . ($data['error']['message'] ?? ('HTTP ' . $code))];
    }

    $d = $data['data'][0] ?? [];

    // Save the image into /uploads.
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fname = 'img_' . date('Ymd_His') . '_' . substr(md5($prompt . mt_rand()), 0, 8) . '.png';
    $path  = $dir . '/' . $fname;

    if (!empty($d['b64_json'])) {
        file_put_contents($path, base64_decode($d['b64_json']));
    } elseif (!empty($d['url'])) {
        $img = @file_get_contents($d['url']);
        if ($img === false) { return ['ok' => false, 'error' => 'Could not download the generated image.']; }
        file_put_contents($path, $img);
    } else {
        return ['ok' => false, 'error' => 'OpenAI returned no image data.'];
    }

    return [
        'ok'             => true,
        'url'            => 'uploads/' . $fname,
        'path'           => $path,
        'revised_prompt' => $d['revised_prompt'] ?? '',
        'error'          => '',
    ];
}
