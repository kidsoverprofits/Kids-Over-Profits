<?php
/**
 * AI News Article Processor API (Enhanced with Comprehensive Error Handling & Retry Logic)
 *
 * Endpoint to process news articles using AI (Ollama, Groq, Gemini, etc.)
 *
 * POST /api/process-news-ai.php
 * Body: JSON with url or articleText
 *
 * Returns: JSON with extracted article data
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Load config.php which handles .env and wp-config loading
define('SKIP_DB_CONNECTION', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/news-tags.php';
require_once __DIR__ . '/lib-article-fetch.php';
require_once __DIR__ . '/ai-providers.php';

// Enable detailed error logging (set to false in production if too verbose)
define('AI_DEBUG_LOGGING', true);
require_once __DIR__ . '/lib-news-ai.php';
require_once __DIR__ . '/lib-internal-token.php';

// Every call spends the site's shared Groq/Gemini free quota: only a signed-in
// admin on this site or the site's own jobs (X-KOP-Internal: the hourly enrich,
// the nightly discovery) may ask. The extension's panel has its own signed-in
// route (inc/extension-news-processor.php).
if (!kop_internal_token_ok('news-ai')
    && !(function_exists('current_user_can') && current_user_can('manage_options') && kop_request_same_site())) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Sign in as an admin to use the AI assistant.']);
    exit;
}

// The site's own jobs name themselves (X-KOP-Job) for KOP Tools > AI Usage.
require_once __DIR__ . '/ai-usage.php';
$kopJob = strtolower(trim((string) ($_SERVER['HTTP_X_KOP_JOB'] ?? '')));
if (isset(kop_ai_usage_header_jobs()[$kopJob]) && kop_internal_token_ok('news-ai')) {
    $GLOBALS['kop_ai_job'] = kop_ai_usage_header_jobs()[$kopJob];
}

// Get JSON input
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
    exit;
}

$url = $data['url'] ?? '';
$articleText = $data['articleText'] ?? '';
$provider = $data['provider'] ?? 'auto';
$customInstructions = $data['customInstructions'] ?? '';

if (empty($url) && empty($articleText)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Either URL or article text is required']);
    exit;
}

/**
 * facilityLinks: {lowercased name: {facility_id, state}} for each name in facilities / passingMentions that
 * kop_resolve_mention_to_facility() (facility-aliases.php) settles, the match the save makes anyway. The two
 * lists stay plain names (discover-articles.php and lib-record-enrich.php read them so). This endpoint skips
 * the database, so it connects only here, only when there are names; any failure leaves the result as it was.
 */
function kop_news_ai_link_names(array $result, $host, $name, $user, $pass): array {
    $names = [];
    foreach (['facilities', 'passingMentions'] as $key) {
        foreach ((is_array($result[$key] ?? null) ? $result[$key] : []) as $item) {
            $n = trim((string) (is_array($item) ? ($item['name'] ?? '') : $item));
            if ($n !== '') $names[mb_strtolower($n)] = $n;
        }
    }
    if (!$names || !$host || !$name) return $result;
    try {
        require_once __DIR__ . '/facility-aliases.php';
        $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $index = kop_build_facility_alias_index($pdo);
        $stateOf = $pdo->prepare('SELECT state FROM facilities_v2 WHERE id = ?');
        $links = [];
        foreach ($names as $key => $n) {
            $fid = kop_resolve_mention_to_facility($n, $index);
            if (!$fid) continue;
            $stateOf->execute([(int) $fid]);
            $links[$key] = ['facility_id' => (int) $fid, 'state' => (string) ($stateOf->fetchColumn() ?: '')];
        }
        if ($links) $result['facilityLinks'] = $links;
    } catch (Throwable $e) {
        error_log('News AI name linking skipped: ' . $e->getMessage());
    }
    return $result;
}

try {
    // Load API keys from environment variables (set via .env file loaded in config.php)
    $apiKeys = [
        'claude' => getenv('ANTHROPIC_API_KEY'),
        'groq' => getenv('GROQ_API_KEY') ?: getenv('GROK_API_KEY'),
        'gemini' => getenv('GEMINI_API_KEY'),
        'huggingface' => getenv('HUGGINGFACE_API_KEY')
    ];

    // Fetch article content if URL is provided
    $content = $articleText;
    if (empty($content) && !empty($url)) {
        $content = fetchArticleContent($url);
        if (empty($content)) {
            throw new Exception('Could not fetch article content from URL');
        }
        // "Website Disabled", a 404 notice: too little to be the article, and
        // the AI writes a summary from the headline alone when given it.
        if (mb_strlen(trim($content)) < 300) {
            throw new Exception('The page at this URL has no article text (' . mb_strlen(trim($content)) . ' characters); paste the article text instead');
        }
    }

    // Truncate content to ~20,000 bytes to avoid token limits (approx 5k tokens).
    // Cut on a UTF-8 character boundary: a byte-level substr() can split a
    // multi-byte character, json_encode() then fails on the malformed string
    // and curl posts an empty body, which Groq rejects with
    // "failed to unmarshal JSON: unexpected end of JSON input".
    if (strlen($content) > 20000) {
        $content = mb_strcut($content, 0, 20000, 'UTF-8') . "... [truncated]";
    }
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
    }

    // 'auto' (the default): Groq and Gemini take turns, and when the one
    // whose turn it is fails, the other reads the same article. The thrown
    // message joins both errors, so "rate limit" still shows when one was out.
    $order = $provider === 'auto' ? kop_ai_turn_order() : [$provider];
    if (!$order) {
        throw new Exception('No AI key configured. Add GROQ_API_KEY or GEMINI_API_KEY to your .env file.');
    }
    $errors = [];
    $result = null;
    // Groq and Gemini both failed on this article before and the owner's local
    // Qwen has read it since (api/local-ai.php): keyed by the link, since a page
    // fetched twice rarely gives the same text.
    $localKey = $url !== '' ? 'news:' . $url . '|' . $customInstructions : null;
    $useLocal = $provider === 'auto';
    if ($useLocal && ($saved = kop_lai_take_answer(kop_lai_key(buildPrompt($content, $url, $customInstructions), $localKey))) !== null) {
        $result = parseAIResponse($saved, 'Local');
        $provider = 'local';
        $order = [];
    }
    foreach ($order as $p) {
        try {
            $result = processNewsWith($p, $apiKeys, $content, $url, $customInstructions);
            $provider = $p;
            // A job saved for the local AI on an earlier run is not needed now (api/local-ai.php).
            if ($useLocal && function_exists('kop_lai_forget')) kop_lai_forget(kop_lai_key(buildPrompt($content, $url, $customInstructions), $localKey));
            break;
        } catch (Exception $e) {
            error_log("AI processing error [$p]: " . $e->getMessage());
            $errors[] = $e->getMessage();
        }
    }
    if ($result === null && $useLocal) {
        // The owner's local Qwen when the PC is on, else a saved job; throws with every error.
        $result = parseAIResponse(kop_lai_fallback(buildPrompt($content, $url, $customInstructions),
            ['maxTokens' => 4000, 'temperature' => 0.1], $errors, $localKey), 'Local');
        $provider = 'local';
    }
    if ($result === null) {
        throw new Exception(implode(' | ', $errors));
    }
    // A "Page Not Found" or "522: Connection timed out" page read as if it were the article (plan 4.6 #16).
    if (kop_news_error_page($result['title'] ?? '', $result['summary'] ?? '')) {
        throw new Exception('The page at this URL is an error page ("' . mb_substr((string) ($result['title'] ?? ''), 0, 120)
            . '"), with no article text; paste the article text instead');
    }

    // The names come back with the record each resolves to, the same match the save makes
    // (kop_sync_news_facility_links()), so the form shows them linked instead of "unlinked" (Claude note #27).
    $result = kop_news_ai_link_names($result, $db_host ?? null, $db_name ?? null, $db_user ?? null, $db_pass ?? null);

    echo json_encode([
        'success' => true,
        'data' => $result,
        'provider' => $provider
    ]);

} catch (Exception $e) {
    error_log("AI processing error [$provider]: " . $e->getMessage());
    // 429 for a rate limit or the AI budget, 422 for an article that can't be read, 500 for the rest (api/lib-article-fetch.php).
    http_response_code(kop_news_ai_error_status($e->getMessage()));
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
