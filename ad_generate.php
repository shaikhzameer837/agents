<?php
// ad_generate.php — Ad Factory backend: generate an ad image (OpenAI) or ad copy (Claude).
// POST: type=image|copy, brand, objective, platforms, services
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/claude_client.php';
require __DIR__ . '/openai_client.php';

header('Content-Type: application/json');

$type      = $_POST['type'] ?? '';
$brand     = trim($_POST['brand'] ?? '');
$objective = trim($_POST['objective'] ?? '');
$platforms = trim($_POST['platforms'] ?? '');
$services  = trim($_POST['services'] ?? '');
$visual    = trim($_POST['visual'] ?? '');

if ($brand === '' && $objective === '') {
    echo json_encode(['ok' => false, 'error' => 'Add brand info and objectives first.']); exit;
}

if ($type === 'image') {
    $prompt = "A polished, eye-catching advertising creative image" .
              ($brand ? " for the brand \"$brand\"" : '') . ". " .
              ($objective ? "Campaign objective: $objective. " : '') .
              ($visual ? "Visual direction: $visual. " : '') .
              "Modern, high-quality, ad-ready composition with clean space for a headline. No lorem-ipsum text.";
    $img = openai_generate_image($prompt, '1024x1024');
    if (!$img['ok']) { echo json_encode(['ok' => false, 'error' => $img['error']]); exit; }
    echo json_encode(['ok' => true, 'image' => $img['url']]);
    exit;
}

if ($type === 'copy') {
    $system = "You are a senior advertising copywriter. Write concise, high-converting ad copy. " .
              "Return ONLY JSON: {\"headline\": string (max 8 words), \"primary\": string (max 30 words), \"cta\": string (2-4 words)}.";
    $user = "Brand: " . ($brand ?: 'n/a') . "\nObjective: " . ($objective ?: 'n/a') .
            "\nPlatforms: " . ($platforms ?: 'n/a') . "\nServices: " . ($services ?: 'n/a') .
            "\nWrite the ad copy.";
    $r = claude_json($system, $user);
    if (empty($r['ok'])) { echo json_encode(['ok' => false, 'error' => $r['error'] ?? 'Copy generation failed.']); exit; }
    echo json_encode([
        'ok'       => true,
        'headline' => trim((string) ($r['headline'] ?? '')),
        'primary'  => trim((string) ($r['primary'] ?? '')),
        'cta'      => trim((string) ($r['cta'] ?? 'Learn more')),
    ]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Unknown generation type.']);
