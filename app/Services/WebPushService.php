<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pure-PHP RFC 8291 (aes128gcm) + RFC 8292 (VAPID ES256) Web Push sender.
 * Tanpa library eksternal agar langsung jalan di Hostinger tanpa composer install.
 */
class WebPushService
{
    public function isConfigured(): bool
    {
        return filled(config('services.webpush.vapid_public_key'))
            && filled(config('services.webpush.vapid_private_key'));
    }

    public function getPublicKey(): string
    {
        return trim((string) config('services.webpush.vapid_public_key', ''));
    }

    /**
     * Generate pasangan kunci VAPID P-256 baru dalam format base64url.
     *
     * @return array{public: string, private: string}
     */
    public static function generateVapidKeys(): array
    {
        $res = openssl_pkey_new([
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);

        if ($res === false) {
            throw new \RuntimeException('OpenSSL gagal membuat keypair prime256v1.');
        }

        $details = openssl_pkey_get_details($res);
        $ec = $details['ec'] ?? [];
        $x = str_pad((string) ($ec['x'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $y = str_pad((string) ($ec['y'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $d = str_pad((string) ($ec['d'] ?? ''), 32, "\x00", STR_PAD_LEFT);

        return [
            'public'  => self::base64UrlEncode("\x04" . $x . $y),
            'private' => self::base64UrlEncode($d),
        ];
    }

    /**
     * Kirim Web Push ke seluruh staf internal M2B yang mengaktifkan notifikasi di perangkatnya.
     */
    public function sendToInternalStaff(array $payload, ?array $onlyUserIds = null): int
    {
        if (!$this->isConfigured() || !Schema::hasTable('push_subscriptions')) {
            return 0;
        }

        $query = PushSubscription::query()->with('user');
        if ($onlyUserIds !== null) {
            $query->whereIn('user_id', $onlyUserIds);
        }

        $sent = 0;
        foreach ($query->get() as $subscription) {
            $user = $subscription->user;
            if (!$user || !$user->isAdmin() || $user->hasRole(['auditor', 'konsultan_pajak'])) {
                continue;
            }
            if ($this->sendToSubscription($subscription, $payload)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Kirim Web Push ke satu subscription tertentu (mis. tombol Tes Notifikasi).
     */
    public function sendToUser(User $user, array $payload): int
    {
        if (!$this->isConfigured() || !Schema::hasTable('push_subscriptions')) {
            return 0;
        }

        $sent = 0;
        foreach (PushSubscription::where('user_id', $user->id)->get() as $sub) {
            if ($this->sendToSubscription($sub, $payload)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function sendToSubscription(PushSubscription $subscription, array $payload): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        try {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                return false;
            }

            $encryptedBody = $this->encryptPayload(
                $json,
                $subscription->public_key,
                $subscription->auth_token
            );

            $vapidHeader = $this->buildVapidAuthorizationHeader($subscription->endpoint);

            $response = Http::timeout(8)
                ->withHeaders([
                    'Authorization'    => $vapidHeader,
                    'Content-Encoding' => 'aes128gcm',
                    'TTL'              => '86400',
                    'Urgency'          => 'high',
                ])
                ->withBody($encryptedBody, 'application/octet-stream')
                ->post($subscription->endpoint);

            if (in_array($response->status(), [404, 410], true)) {
                $subscription->delete();
                return false;
            }

            if ($response->successful()) {
                $subscription->update(['last_used_at' => now()]);
                return true;
            }

            Log::warning('WebPushService: push endpoint returned error', [
                'subscription_id' => $subscription->id,
                'status'          => $response->status(),
                'body'            => substr($response->body(), 0, 250),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::warning('WebPushService exception: ' . $e->getMessage(), [
                'subscription_id' => $subscription->id,
            ]);
            return false;
        }
    }

    /**
     * Enkripsi payload sesuai RFC 8291 (aes128gcm).
     */
    public function encryptPayload(string $plaintext, string $userPublicKeyB64, string $userAuthB64): string
    {
        $uaPubRaw = self::base64UrlDecode($userPublicKeyB64);
        $authSecret = self::base64UrlDecode($userAuthB64);

        if (strlen($uaPubRaw) !== 65 || ord($uaPubRaw[0]) !== 0x04) {
            throw new \InvalidArgumentException('Invalid client P-256 public key.');
        }
        if (strlen($authSecret) !== 16) {
            throw new \InvalidArgumentException('Invalid client auth secret.');
        }

        // Ephemeral server P-256 keypair
        $asKey = openssl_pkey_new([
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        $asDetails = openssl_pkey_get_details($asKey);
        $asPubRaw = "\x04"
            . str_pad((string) $asDetails['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            . str_pad((string) $asDetails['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        $uaPubPem = self::rawPublicKeyToPem($uaPubRaw);
        $uaPubKey = openssl_pkey_get_public($uaPubPem);
        if ($uaPubKey === false) {
            throw new \RuntimeException('Failed to parse client public key PEM.');
        }

        $sharedSecret = openssl_pkey_derive($uaPubKey, $asKey, 32);
        if ($sharedSecret === false) {
            throw new \RuntimeException('ECDH key derivation failed.');
        }
        $sharedSecret = str_pad($sharedSecret, 32, "\x00", STR_PAD_LEFT);

        $salt = random_bytes(16);

        // RFC 8291 Section 3.3
        $prkKey = hash_hmac('sha256', $sharedSecret, $authSecret, true);
        $keyInfo = "WebPush: info\x00" . $uaPubRaw . $asPubRaw;
        $ikm = substr(hash_hmac('sha256', $keyInfo . "\x01", $prkKey, true), 0, 32);

        // RFC 8188 Section 2.2 / 2.3
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\x00\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\x00\x01", $prk, true), 0, 12);

        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext . "\x02",
            'aes-128-gcm',
            $cek,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            16
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('AES-128-GCM encryption failed.');
        }

        // Content coding header: salt(16) || rs(4) || idlen(1) || keyid(65)
        return $salt . pack('N', 4096) . chr(65) . $asPubRaw . $ciphertext . $tag;
    }

    /**
     * Bangun header Authorization VAPID (RFC 8292).
     */
    public function buildVapidAuthorizationHeader(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $aud = "{$scheme}://{$host}{$port}";

        $publicKeyB64 = trim((string) config('services.webpush.vapid_public_key'));
        $privateKeyB64 = trim((string) config('services.webpush.vapid_private_key'));
        $subject = trim((string) config('services.webpush.vapid_subject', 'mailto:sales@m2b.co.id'));

        $header = self::base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64UrlEncode(json_encode([
            'aud' => $aud,
            'exp' => time() + 43200,
            'sub' => $subject,
        ], JSON_UNESCAPED_SLASHES));

        $signingInput = $header . '.' . $claims;

        $privPem = self::rawKeyPairToPrivatePem(
            self::base64UrlDecode($privateKeyB64),
            self::base64UrlDecode($publicKeyB64)
        );
        $privKey = openssl_pkey_get_private($privPem);
        if ($privKey === false) {
            throw new \RuntimeException('Invalid VAPID private key.');
        }

        $derSignature = '';
        if (!openssl_sign($signingInput, $derSignature, $privKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Failed to sign VAPID JWT.');
        }

        $rawSignature = self::derToRawEcdsaSignature($derSignature, 32);
        $jwt = $signingInput . '.' . self::base64UrlEncode($rawSignature);

        return "vapid t={$jwt}, k={$publicKeyB64}";
    }

    public static function rawPublicKeyToPem(string $rawPublicKey65): string
    {
        $spkiPrefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $der = $spkiPrefix . $rawPublicKey65;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    public static function rawKeyPairToPrivatePem(string $rawPrivateKey32, string $rawPublicKey65): string
    {
        $priv = str_pad($rawPrivateKey32, 32, "\x00", STR_PAD_LEFT);
        $der = hex2bin('30770201010420')
            . $priv
            . hex2bin('a00a06082a8648ce3d030107a144034200')
            . $rawPublicKey65;

        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    protected static function derToRawEcdsaSignature(string $der, int $partLength): string
    {
        $offset = 0;
        if (ord($der[$offset++]) !== 0x30) {
            throw new \RuntimeException('Invalid DER signature sequence.');
        }
        $seqLen = ord($der[$offset++]);
        if ($seqLen & 0x80) {
            $offset += ($seqLen & 0x7f);
        }

        // Read R
        if (ord($der[$offset++]) !== 0x02) {
            throw new \RuntimeException('Invalid DER integer R.');
        }
        $rLen = ord($der[$offset++]);
        $r = substr($der, $offset, $rLen);
        $offset += $rLen;

        // Read S
        if (ord($der[$offset++]) !== 0x02) {
            throw new \RuntimeException('Invalid DER integer S.');
        }
        $sLen = ord($der[$offset++]);
        $s = substr($der, $offset, $sLen);

        $r = ltrim($r, "\x00");
        $s = ltrim($s, "\x00");

        return str_pad($r, $partLength, "\x00", STR_PAD_LEFT)
            . str_pad($s, $partLength, "\x00", STR_PAD_LEFT);
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
