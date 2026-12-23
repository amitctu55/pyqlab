<?php
declare(strict_types=1);

function setCorsHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function jsonResponse(array $data, int $status = 200): void
{
    if (ob_get_length()) {
        ob_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function errorResponse(string $message, int $status = 400, array $extra = []): void
{
    jsonResponse(array_merge(['success' => false, 'error' => $message, 'message' => $message], $extra), $status);
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return is_array($_POST) ? $_POST : [];
}

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string
{
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/')) ?: '';
}

function generateJwt(array $payload, string $secret, int $ttlSeconds = 604800): string
{
    $header = base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
    $payload['iat'] = time();
    $payload['exp'] = time() + $ttlSeconds;
    $body = base64UrlEncode(json_encode($payload));
    $signature = base64UrlEncode(hash_hmac('sha256', "$header.$body", $secret, true));
    return "$header.$body.$signature";
}

function verifyJwt(string $token, string $secret): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    [$headerB64, $payloadB64, $sigB64] = $parts;
    $expectedSig = base64UrlEncode(hash_hmac('sha256', "$headerB64.$payloadB64", $secret, true));
    if (!hash_equals($expectedSig, $sigB64)) {
        return null;
    }
    $payload = json_decode(base64UrlDecode($payloadB64), true);
    if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
        return null;
    }
    return $payload;
}

function logAudit(PDO $pdo, ?int $userId, string $action, string $entityType, ?string $entityId = null, array $details = []): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details_json, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        $action,
        $entityType,
        $entityId,
        $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    ]);

    if ($action !== 'user.login') {
        try {
            require_once __DIR__ . '/../includes/AuditService.php';
            $role = 'SYSTEM';
            if ($userId !== null && $userId > 0) {
                $rStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
                $rStmt->execute([$userId]);
                $role = (string) ($rStmt->fetchColumn() ?: ($_SESSION['staff_role'] ?? 'staff'));
            }
            $summary = $entityType . ($entityId !== null ? " #{$entityId}" : '');
            if ($details) {
                $summary .= ' — ' . json_encode($details, JSON_UNESCAPED_UNICODE);
            }
            $notifyAdmins = str_starts_with($action, 'rbac.') || str_starts_with($action, 'staff.') || str_starts_with($action, 'report.');
            AuditService::logActivity($pdo, $userId, $role, $action, mb_substr($summary, 0, 500), $notifyAdmins);
        } catch (Throwable) {}
    }
}

function slugify(string $text): string
{
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $text), '-'));
    return $slug ?: 'item-' . time();
}

const CORE_SUBJECTS = [
    'History',
    'Polity',
    'Geography',
    'Economy',
    'Science and Technology',
    'Environment',
    'Current Affairs',
];

function normalizeCoreSubjectName(string $raw): ?string
{
    $v = strtolower(trim($raw));
    if ($v === '') {
        return null;
    }
    $aliases = [
        'history' => 'History',
        'ancient history' => 'History',
        'medieval history' => 'History',
        'modern history' => 'History',
        'art and culture' => 'History',
        'art & culture' => 'History',
        'polity' => 'Polity',
        'indian polity' => 'Polity',
        'political science' => 'Polity',
        'political science & ir' => 'Polity',
        'public administration' => 'Polity',
        'governance' => 'Polity',
        'constitution' => 'Polity',
        'geography' => 'Geography',
        'indian geography' => 'Geography',
        'world geography' => 'Geography',
        'economy' => 'Economy',
        'economics' => 'Economy',
        'indian economy' => 'Economy',
        'science' => 'Science and Technology',
        'science and technology' => 'Science and Technology',
        'science & technology' => 'Science and Technology',
        'science & tech' => 'Science and Technology',
        's&t' => 'Science and Technology',
        'environment' => 'Environment',
        'ecology' => 'Environment',
        'environment & ecology' => 'Environment',
        'current affairs' => 'Current Affairs',
        'international relations' => 'Current Affairs',
        'ir' => 'Current Affairs',
        'decision making' => 'Decision Making',
        'english comprehension' => 'English Comprehension',
        'logical reasoning' => 'Logical Reasoning',
        'reasoning' => 'Logical Reasoning',
        'comprehension' => 'Comprehension',
        'reading comprehension' => 'Reading Comprehension',
        'quantitative aptitude' => 'Quantitative Aptitude',
        'quant' => 'Quantitative Aptitude',
        'quant & numeracy' => 'Quant & Numeracy',
        'data interpretation' => 'Data Interpretation',
        'di' => 'Data Interpretation',
        'csat aptitude' => 'CSAT Aptitude',
    ];
    if (isset($aliases[$v])) {
        return $aliases[$v];
    }
    $clean = trim(preg_replace('/\s+/', ' ', $raw));
    return $clean !== '' ? mb_substr($clean, 0, 100) : null;
}

function classifyQuestionSubject(string $questionEn, string $questionHi = ''): array
{
    $text = mb_strtolower($questionEn . ' ' . $questionHi, 'UTF-8');

    $rules = [
        'Polity' => [
            'constitution' => 4, 'constitutional' => 4, 'article ' => 3, 'articles ' => 3,
            'parliament' => 4, 'lok sabha' => 4, 'rajya sabha' => 4, 'speaker' => 2,
            'president of india' => 3, 'governor' => 3, 'supreme court' => 4, 'high court' => 3,
            'fundamental right' => 4, 'fundamental duties' => 4, 'directive principles' => 4, 'dpsp' => 4,
            'panchayat' => 4, 'municipality' => 3, '73rd amendment' => 4, '74th amendment' => 4,
            'election commission' => 4, 'finance commission' => 3, 'cag' => 3, 'attorney general' => 4,
            'writ' => 3, 'habeas corpus' => 4, 'mandamus' => 4, 'ordinance' => 3, 'money bill' => 4,
            'cabinet' => 2, 'niti aayog' => 3, 'governance' => 3, 'judiciary' => 4, 'preamble' => 4,
            'संविधान' => 4, 'अनुच्छेद' => 4, 'संसद' => 4, 'लोकसभा' => 4, 'राज्यसभा' => 4, 'सर्वोच्च न्यायालय' => 4, 'राज्यपाल' => 3, 'पंचायत' => 4,
        ],
        'Economy' => [
            'rbi' => 4, 'reserve bank' => 4, 'repo rate' => 4, 'monetary policy' => 4, 'fiscal' => 4,
            'inflation' => 4, 'gdp' => 4, 'gnp' => 3, 'budget' => 3, 'gst' => 4, 'taxation' => 3,
            'banking' => 3, 'nbfc' => 4, 'sebi' => 4, 'bond' => 3, 'treasury bill' => 4, 'g-sec' => 4,
            'balance of payments' => 4, 'current account deficit' => 4, 'fdi' => 3, 'forex' => 3,
            'rupee' => 3, 'msp' => 3, 'minimum support price' => 4, 'msme' => 3, 'financial inclusion' => 4,
            'मुद्रास्फीति' => 4, 'रिजर्व बैंक' => 4, 'बजट' => 3, 'राजकोषीय' => 4, 'मौद्रिक' => 4, 'बैंकिंग' => 3, 'जीएसटी' => 4,
        ],
        'Environment' => [
            'ecology' => 4, 'ecosystem' => 4, 'biodiversity' => 4, 'biosphere' => 4,
            'national park' => 4, 'wildlife sanctuary' => 4, 'tiger reserve' => 4, 'ramsar' => 4, 'wetland' => 4,
            'iucn' => 4, 'endangered' => 3, 'species' => 3, 'invasive' => 3, 'mangrove' => 4, 'coral' => 3,
            'climate change' => 4, 'greenhouse' => 4, 'carbon' => 3, 'unfccc' => 4, 'cop2' => 4,
            'pollution' => 3, 'ozone' => 4, 'eia' => 3, 'forest' => 2, 'conservation' => 3, 'butterfly' => 3, 'bird' => 2,
            'पर्यावरण' => 4, 'पारिस्थितिकी' => 4, 'जैव विविधता' => 4, 'राष्ट्रीय उद्यान' => 4, 'वन्यजीव' => 4, 'जलवायु' => 3, 'प्रदूषण' => 3,
        ],
        'Science and Technology' => [
            'isro' => 4, 'satellite' => 4, 'orbit' => 3, 'spacecraft' => 4, 'launch vehicle' => 4,
            'missile' => 4, 'drdo' => 4, 'nuclear' => 3, 'reactor' => 3, 'quantum' => 4,
            'artificial intelligence' => 4, 'machine learning' => 4, 'blockchain' => 4, '5g' => 4,
            'dna' => 4, 'rna' => 4, 'crispr' => 4, 'gene' => 3, 'genome' => 4, 'vaccine' => 4,
            'virus' => 3, 'bacteria' => 3, 'antibody' => 4, 'stem cell' => 4, 'semiconductor' => 4,
            'laser' => 3, 'microorganism' => 3, 'nanotechnology' => 4, 'biotechnology' => 4, 'hydrogel' => 4,
            'अंतरिक्ष' => 4, 'उपग्रह' => 4, 'मिसाइल' => 4, 'डीएनए' => 4, 'क्वांटम' => 4, 'कृत्रिम बुद्धिमत्ता' => 4, 'जैव प्रौद्योगिकी' => 4,
        ],
        'Geography' => [
            'river' => 3, 'tributary' => 4, 'basin' => 3, 'delta' => 3, 'mountain' => 3, 'plateau' => 4,
            'pass' => 2, 'strait' => 4, 'ocean' => 3, 'current' => 2, 'monsoon' => 4, 'el nino' => 4,
            'cyclone' => 4, 'latitude' => 4, 'longitude' => 4, 'equator' => 4, 'tropic' => 3,
            'volcano' => 4, 'earthquake' => 4, 'seismic' => 4, 'soil' => 3, 'alluvial' => 4, 'laterite' => 4,
            'glacier' => 4, 'desert' => 3, 'peninsula' => 3, 'island' => 2, 'border' => 2, 'waterfall' => 4,
            'नदी' => 3, 'पर्वत' => 3, 'पठार' => 4, 'मानसून' => 4, 'चक्रवात' => 4, 'महासागर' => 3, 'जलडमरूमध्य' => 4, 'अक्षांश' => 4, 'मिट्टी' => 3,
        ],
        'History' => [
            'ancient' => 3, 'medieval' => 3, 'harappan' => 4, 'indus valley' => 4, 'vedic' => 4,
            'buddhism' => 4, 'buddha' => 4, 'jainism' => 4, 'maurya' => 4, 'ashoka' => 4, 'gupta' => 4,
            'mughal' => 4, 'sultanate' => 4, 'maratha' => 4, 'chola' => 4, 'vijayanagara' => 4,
            'east india company' => 4, '1857' => 4, 'gandhi' => 4, 'congress' => 3, 'satyagraha' => 4,
            'quit india' => 4, 'swadeshi' => 4, 'inscription' => 4, 'stupa' => 4, 'temple' => 3,
            'dyarchy' => 4, 'charter act' => 4, 'revolt' => 3, 'architecture' => 3, 'classical dance' => 4,
            'इतिहास' => 4, 'हड़प्पा' => 4, 'वैदिक' => 4, 'बौद्ध' => 4, 'जैन' => 4, 'मौर्य' => 4, 'गुप्त' => 4, 'मुगल' => 4, 'गांधी' => 4, 'मंदिर' => 3,
        ],
        'Current Affairs' => [
            'summit' => 3, 'g20' => 4, 'g7' => 4, 'brics' => 4, 'nato' => 4, 'asean' => 4, 'quad' => 4,
            'unesco' => 3, 'military exercise' => 4, 'joint exercise' => 4, 'nobel' => 4, 'award' => 2,
            'index' => 2, 'bilateral' => 3, 'ukraine' => 3, 'gaza' => 3, 'red sea' => 3, 'international' => 2,
            'शिखर सम्मेलन' => 4, 'युद्धाभ्यास' => 4, 'पुरस्कार' => 3, 'सूचकांक' => 3,
        ],
    ];

    $scores = array_fill_keys(CORE_SUBJECTS, 0);
    foreach ($rules as $subject => $keywords) {
        foreach ($keywords as $kw => $weight) {
            if (mb_strpos($text, (string) $kw, 0, 'UTF-8') !== false) {
                $scores[$subject] += $weight;
            }
        }
    }

    arsort($scores);
    $bestSubject = (string) array_key_first($scores);
    $bestScore = (int) $scores[$bestSubject];
    $totalScore = array_sum($scores);

    if ($bestScore === 0) {
        return ['subject' => 'Current Affairs', 'confidence' => 0.65];
    }

    $ratio = $totalScore > 0 ? ($bestScore / $totalScore) : 0.7;
    $confidence = round(min(0.98, max(0.68, 0.62 + $ratio * 0.36)), 2);

    return ['subject' => $bestSubject, 'confidence' => $confidence];
}

function resolveCoreSubjectId(PDO $pdo, string $subjectName): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM subjects WHERE LOWER(name) = LOWER(?) AND is_active = 1 LIMIT 1');
    $stmt->execute([$subjectName]);
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : null;
}
