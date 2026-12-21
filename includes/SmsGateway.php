<?php
declare(strict_types=1);

/**
 * Modular SMS Gateway Helper for PYQLAB.
 * Reads SMS_GATEWAY_URL, SMS_API_KEY, and SMS_SENDER_ID from environment config.
 */
class SmsGateway
{
    public static function getConfig(): array
    {
        $env = static function (string $key, string $default = ''): string {
            if (function_exists('pyqlab_env')) {
                return trim((string) pyqlab_env($key, $default));
            }
            $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
            return $val !== false && $val !== null ? trim((string) $val) : $default;
        };

        return [
            'url'       => $env('SMS_GATEWAY_URL'),
            'api_key'   => $env('SMS_API_KEY'),
            'sender_id' => $env('SMS_SENDER_ID', 'PYQLAB'),
        ];
    }

    public static function isConfigured(): bool
    {
        $cfg = self::getConfig();
        return $cfg['url'] !== '';
    }

    public static function normalizePhone(string $phone): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
        $digits = preg_replace('/\D/', '', $clean) ?? '';
        if (strlen($digits) < 10) {
            return '';
        }
        return $clean;
    }

    /**
     * Dispatch an SMS message via configured HTTP/JSON gateway.
     *
     * @return array{success: bool, status: string, error: ?string, provider_response: ?string}
     */
    public static function send(string $phone, string $message, string $title = ''): array
    {
        $normalized = self::normalizePhone($phone);
        if ($normalized === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'error' => 'Invalid or missing recipient phone number.',
                'provider_response' => null,
            ];
        }

        $cfg = self::getConfig();
        if ($cfg['url'] === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'error' => 'SMS gateway is not configured (set SMS_GATEWAY_URL, SMS_API_KEY, SMS_SENDER_ID in .env).',
                'provider_response' => null,
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'success' => false,
                'status' => 'failed',
                'error' => 'PHP cURL extension is not enabled.',
                'provider_response' => null,
            ];
        }

        try {
            $headers = ['Content-Type: application/json', 'Accept: application/json'];
            if ($cfg['api_key'] !== '') {
                $headers[] = 'Authorization: Bearer ' . $cfg['api_key'];
                $headers[] = 'X-API-Key: ' . $cfg['api_key'];
            }

            $payload = json_encode([
                'to'        => $normalized,
                'sender_id' => $cfg['sender_id'],
                'title'     => $title,
                'message'   => $message,
            ], JSON_UNESCAPED_UNICODE);

            $ch = curl_init($cfg['url']);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_POSTFIELDS     => $payload,
            ]);

            $resp = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($curlErr === '' && $httpCode >= 200 && $httpCode < 300) {
                return [
                    'success' => true,
                    'status' => 'sent',
                    'error' => null,
                    'provider_response' => is_string($resp) ? substr($resp, 0, 500) : null,
                ];
            }

            $errMsg = $curlErr !== ''
                ? "SMS cURL error: {$curlErr}"
                : "SMS gateway HTTP {$httpCode}: " . substr((string) $resp, 0, 250);

            return [
                'success' => false,
                'status' => 'failed',
                'error' => $errMsg,
                'provider_response' => is_string($resp) ? substr($resp, 0, 500) : null,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'status' => 'failed',
                'error' => $e->getMessage(),
                'provider_response' => null,
            ];
        }
    }
}
