<?php

header('Content-Type: application/json; charset=UTF-8');

ini_set('display_errors', '0');
ini_set('log_errors', '1');

function respond($success, $reply, $results = []) {
    echo json_encode([
        'success' => $success,
        'reply' => $reply,
        'results' => $results
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {

    $basePath = 'C:/xampp_new/htdocs/Alhasa-tourism-system';

    require_once $basePath . '/db.php';

    if (!is_file($basePath . '/config/chatbot-secret.php')) {
        respond(false, 'Missing chatbot configuration file.');
    }

    require_once $basePath . '/config/chatbot-secret.php';

    if (!defined('CHATBOT_API_KEY') || !trim(CHATBOT_API_KEY)) {
        respond(false, 'Gemini API key is missing.');
    }

    if (!function_exists('curl_init')) {
        respond(false, 'PHP cURL extension is not enabled.');
    }

    $input = json_decode(
        file_get_contents('php://input'), true
    );

    $question = trim($input['question'] ?? '');

    if ($question === '') {
        respond(false, 'Please enter your question.');
    }

    $isArabic = preg_match('/\p{Arabic}/u', $question) === 1;

    $language = $isArabic ? 'Arabic' : 'English';

    $model = 'gemini-3.1-flash-lite';

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
        . $model . ':generateContent';

    $catalog = [];
    $placesById = [];

    $catalogQuery = $conn->query(
        "SELECT Place_ID, Name, Place_Type, Short_Description, Image
         FROM Places
         WHERE Is_Published = 1"
    );

    while ($row = $catalogQuery->fetch_assoc()) {

        $placesById[(int)$row['Place_ID']] = $row;

        $catalog[] = [
            'id' => (int)$row['Place_ID'],
            'name' => $row['Name'],
            'type' => $row['Place_Type'],
            'description' => $row['Short_Description']
        ];
    }

    $prompt = "You are the AI tourism assistant for Al-Ahsa Vision Hub.

Help tourists explore Al-Ahsa, Saudi Arabia.

Use ONLY the places listed in the database below when recommending destinations.

Rules:
- Recommend 3 to 5 relevant places by default.
- Recommend more if the user requests a specific number and enough relevant places are available.
- Never recommend places outside the database.
- Answer entirely in $language.
- When answering in Arabic, translate or transliterate all place names naturally into Arabic.
- Translate place descriptions into Arabic when answering in Arabic.
- When answering in English, keep the original English names and descriptions.
- Keep the reply short, friendly and helpful.
- Do not repeat place descriptions in the reply.
- Place cards will be displayed automatically.
- Use the exact database ID for each recommended place.
- Do not invent information, prices or opening hours.
- If no places are relevant, return an empty places array.

Return only valid JSON in this format:

{
    \"reply\": \"Short friendly response\",
    \"places\": [
        {
            \"id\": 1,
            \"name\": \"Localized place name\",
            \"description\": \"Localized short description\"
        }
    ]
}

Available places:
" . json_encode(
    $catalog,
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
) . "

User question: " . $question;

    $data = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => [
            'responseMimeType' => 'application/json'
        ]
    ];

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . CHATBOT_API_KEY
        ],
        CURLOPT_POSTFIELDS => json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        )
    ]);

    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    if ($response === false || $status !== 200) {

        if ($response === false) {
            respond(false, 'Gemini connection error: ' . $error);
        }

        $apiError = json_decode($response, true);
        $reason = $apiError['error']['status'] ?? 'Unknown error';

        respond(false, 'Gemini HTTP ' . $status . ' - ' . $reason);
    }

    $result = json_decode($response, true);

    $rawReply = '';

    foreach (($result['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (empty($part['thought']) && isset($part['text'])) {
            $rawReply .= $part['text'];
        }
    }

    if (trim($rawReply) === '') {
        respond(false, 'No response received.');
    }

    $rawReply = trim($rawReply);

    $rawReply = preg_replace(
        '/^(?:json)?\s*|\s*$/i',
        '',
        $rawReply
    );

    $aiResponse = json_decode($rawReply, true);

    if (!is_array($aiResponse) || !is_string($aiResponse['reply'] ?? null)) {

        respond(false, $isArabic
            ? 'تعذر قراءة الرد، حاول مرة أخرى.'
            : 'Unable to read the response. Please try again.');
    }

    $reply = $aiResponse['reply'];

    $results = [];
    $usedIds = [];

    foreach (($aiResponse['places'] ?? []) as $item) {

        $id = (int)($item['id'] ?? 0);

        if (!isset($placesById[$id]) || isset($usedIds[$id])) {
            continue;
        }

        $usedIds[$id] = true;

        $place = $placesById[$id];

        $results[] = [

            'name' => $isArabic
                ? ($item['name'] ?? $place['Name'])
                : $place['Name'],

            'description' => $isArabic
                ? ($item['description'] ?? $place['Short_Description'])
                : $place['Short_Description'],

            'image' => $place['Image'],

            'url' => './place-details.php?id=' . $id,

            'button_label' => $isArabic
                ? 'عرض التفاصيل'
                : 'View Details',

            'language' => $isArabic ? 'ar' : 'en'

        ];
    }

    respond(true, $reply, $results);

} catch (Throwable $e) {

    error_log('Chatbot PHP error: ' . $e->getMessage());

    respond(false, 'Chatbot PHP error. Check the PHP error log.');

}