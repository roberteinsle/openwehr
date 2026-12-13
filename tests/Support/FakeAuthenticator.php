<?php

namespace Tests\Support;

use ParagonIE\ConstantTime\Base64UrlSafe;
use Webauthn\U2FPublicKey;

/**
 * A software passkey for tests: answers the options of App\Services\PasskeyService the way a browser
 * would (PublicKeyCredential JSON), signed with its own P-256 key and "none" attestation.
 */
class FakeAuthenticator
{
    public readonly string $credentialId;

    private \OpenSSLAsymmetricKey $key;

    private int $counter = 0;

    public function __construct(public string $origin, public string $rpId, public string $userHandle = '')
    {
        $this->credentialId = random_bytes(16);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        assert($key instanceof \OpenSSLAsymmetricKey);
        $this->key = $key;
    }

    /** @param  array<string, mixed>  $options  as the server sent them (toBrowserArray) */
    public function register(array $options): array
    {
        $this->userHandle = Base64UrlSafe::decodeNoPadding($options['user']['id']);
        $ec = openssl_pkey_get_details($this->key)['ec'];
        $cose = U2FPublicKey::convertToCoseKey("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));

        // flags: user present, user verified, attested credential data
        $authData = hash('sha256', $this->rpId, true).chr(0x45).pack('N', 0)
            .str_repeat("\0", 16).pack('n', strlen($this->credentialId)).$this->credentialId.$cose;
        $attestation = "\xA3".self::text('fmt').self::text('none').self::text('attStmt')."\xA0".self::text('authData').self::bytes($authData);

        return $this->json([
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($this->clientData('webauthn.create', $options['challenge'])),
            'attestationObject' => Base64UrlSafe::encodeUnpadded($attestation),
            'transports' => ['internal'],
        ]);
    }

    /** @param  array<string, mixed>  $options */
    public function login(array $options, ?string $challenge = null): array
    {
        $clientData = $this->clientData('webauthn.get', $challenge ?? $options['challenge']);
        // flags: user present, user verified
        $authData = hash('sha256', $this->rpId, true).chr(0x05).pack('N', ++$this->counter);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->json([
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($authData),
            'signature' => Base64UrlSafe::encodeUnpadded($signature),
            'userHandle' => Base64UrlSafe::encodeUnpadded($this->userHandle),
        ]);
    }

    private function clientData(string $type, string $challenge): string
    {
        return (string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false]);
    }

    private function json(array $response): array
    {
        $id = Base64UrlSafe::encodeUnpadded($this->credentialId);

        return ['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => $response, 'clientExtensionResults' => [], 'authenticatorAttachment' => 'platform'];
    }

    private static function text(string $value): string
    {
        return self::head(3, strlen($value)).$value;
    }

    private static function bytes(string $value): string
    {
        return self::head(2, strlen($value)).$value;
    }

    /** CBOR item head for lengths below 65536 */
    private static function head(int $major, int $length): string
    {
        return match (true) {
            $length < 24 => chr(($major << 5) | $length),
            $length < 256 => chr(($major << 5) | 24).chr($length),
            default => chr(($major << 5) | 25).pack('n', $length),
        };
    }
}
