<?php

namespace Xendit\M2Invoice\Helper;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Xendit\M2Invoice\Logger\Logger as XenditLogger;

/**
 * Loads the integration notification signature public keys from Xendit's JWKS endpoint.
 *
 * The JWKS contains EC P-384 keys without `kid`, so callers must try every returned key.
 * Keys are converted to PEM and cached; a long-lived last-known-good copy is kept so a temporary
 * outage of the JWKS endpoint does not break callbacks. When neither is available, an empty list
 * is returned and verification fails closed.
 *
 * Shares its algorithm with the WooCommerce plugin's WC_Xendit_JWKS_Provider.
 */
class JwksProvider
{
    const JWKS_URL = 'https://tpi-assets.xendit.co/keys/jwk.json';

    const CACHE_ID = 'xendit_notification_jwks';
    const LAST_GOOD_CACHE_ID = 'xendit_notification_jwks_last_good';
    const REFRESH_LOCK_CACHE_ID = 'xendit_notification_jwks_refresh_lock';
    const CACHE_TAG = 'XENDIT_NOTIFICATION_JWKS';

    const CACHE_TTL = 43200; // 12 hours
    const LAST_GOOD_TTL = 2592000; // 30 days
    const REFRESH_LOCK_TTL = 300; // 5 minutes between network fetches when cache is not usable
    const FETCH_TIMEOUT = 5;

    /** DER prefix of a SubjectPublicKeyInfo for an uncompressed EC P-384 (secp384r1) public key. */
    const P384_SPKI_PREFIX_HEX = '3076301006072a8648ce3d020106052b81040022036200';
    const P384_COORDINATE_LENGTH = 48;

    /**
     * @var CurlFactory
     */
    private $curlFactory;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var XenditLogger
     */
    private $logger;

    /**
     * @param CurlFactory $curlFactory
     * @param CacheInterface $cache
     * @param XenditLogger $logger
     */
    public function __construct(
        CurlFactory $curlFactory,
        CacheInterface $cache,
        XenditLogger $logger
    ) {
        $this->curlFactory = $curlFactory;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    /**
     * Get the PEM-encoded public keys used to verify integration notifications.
     *
     * @param bool $forceRefresh Bypass the cached key set (e.g. after a verification failure,
     *                           to pick up rotated keys). Network fetches are throttled.
     * @return string[] PEM public keys; empty when no keys could be loaded.
     */
    public function getPublicKeys(bool $forceRefresh = false): array
    {
        if (!$forceRefresh) {
            $cached = $this->loadPemList(self::CACHE_ID);
            if (!empty($cached)) {
                return $cached;
            }
        }

        if ($this->cache->load(self::REFRESH_LOCK_CACHE_ID)) {
            $this->logger->info('[JwksProvider] JWKS refresh throttled, using cached public keys');
            return $this->getFallbackKeys();
        }
        $this->cache->save('1', self::REFRESH_LOCK_CACHE_ID, [self::CACHE_TAG], self::REFRESH_LOCK_TTL);

        $keys = $this->fetchPublicKeys();
        if (!empty($keys)) {
            $encoded = json_encode($keys);
            $this->cache->save($encoded, self::CACHE_ID, [self::CACHE_TAG], self::CACHE_TTL);
            $this->cache->save($encoded, self::LAST_GOOD_CACHE_ID, [self::CACHE_TAG], self::LAST_GOOD_TTL);
            return $keys;
        }

        return $this->getFallbackKeys();
    }

    /**
     * Convert an EC P-384 JWK into a PEM-encoded SubjectPublicKeyInfo.
     *
     * @param array $jwk Decoded JWK
     * @return string|null PEM string, or null if the JWK is not a usable P-384 verification key
     */
    public function jwkToPem(array $jwk): ?string
    {
        if (($jwk['kty'] ?? null) !== 'EC' || ($jwk['crv'] ?? null) !== 'P-384') {
            return null;
        }
        if (isset($jwk['use']) && $jwk['use'] !== 'sig') {
            return null;
        }
        if (isset($jwk['key_ops']) && (!is_array($jwk['key_ops']) || !in_array('verify', $jwk['key_ops'], true))) {
            return null;
        }
        if (!isset($jwk['x'], $jwk['y']) || !is_string($jwk['x']) || !is_string($jwk['y'])) {
            return null;
        }

        $x = $this->base64UrlDecode($jwk['x']);
        $y = $this->base64UrlDecode($jwk['y']);
        if ($x === null || $y === null
            || strlen($x) !== self::P384_COORDINATE_LENGTH
            || strlen($y) !== self::P384_COORDINATE_LENGTH
        ) {
            return null;
        }

        $der = hex2bin(self::P384_SPKI_PREFIX_HEX) . "\x04" . $x . $y;
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";

        // Rejects points that are not on the curve.
        if (openssl_pkey_get_public($pem) === false) {
            while (openssl_error_string() !== false) {
                // drain the OpenSSL error queue
            }
            return null;
        }

        return $pem;
    }

    /**
     * @return string[]
     */
    private function fetchPublicKeys(): array
    {
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(self::FETCH_TIMEOUT);
            $curl->get(self::JWKS_URL);
            $status = (int) $curl->getStatus();
            $body = (string) $curl->getBody();
        } catch (\Throwable $e) {
            $this->logger->error('[JwksProvider] JWKS fetch failed: ' . $e->getMessage());
            return [];
        }

        if ($status !== 200) {
            $this->logger->error('[JwksProvider] JWKS fetch failed: unexpected HTTP status ' . $status);
            return [];
        }

        $jwks = json_decode($body, true);
        if (!is_array($jwks) || empty($jwks['keys']) || !is_array($jwks['keys'])) {
            $this->logger->error('[JwksProvider] JWKS fetch failed: malformed key set');
            return [];
        }

        $keys = [];
        foreach ($jwks['keys'] as $jwk) {
            $pem = is_array($jwk) ? $this->jwkToPem($jwk) : null;
            if ($pem !== null) {
                $keys[] = $pem;
            }
        }

        if (empty($keys)) {
            $this->logger->error('[JwksProvider] JWKS fetch failed: no usable EC P-384 verification keys');
            return [];
        }

        $this->logger->info(sprintf('[JwksProvider] JWKS fetched: %d public key(s) loaded', count($keys)));
        return $keys;
    }

    /**
     * @return string[]
     */
    private function getFallbackKeys(): array
    {
        $cached = $this->loadPemList(self::CACHE_ID);
        if (!empty($cached)) {
            return $cached;
        }

        $lastGood = $this->loadPemList(self::LAST_GOOD_CACHE_ID);
        if (!empty($lastGood)) {
            $this->logger->warning('[JwksProvider] Using last known good JWKS public keys');
            return $lastGood;
        }

        $this->logger->error('[JwksProvider] No JWKS public keys available');
        return [];
    }

    /**
     * @param string $cacheId
     * @return string[]
     */
    private function loadPemList(string $cacheId): array
    {
        $raw = $this->cache->load($cacheId);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $value = json_decode($raw, true);
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, function ($pem) {
            return is_string($pem) && strpos($pem, '-----BEGIN PUBLIC KEY-----') !== false;
        }));
    }

    /**
     * @param string $value
     * @return string|null
     */
    private function base64UrlDecode(string $value): ?string
    {
        $b64 = strtr($value, '-_', '+/');
        $padding = strlen($b64) % 4;
        if ($padding) {
            $b64 .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($b64, true);
        return $decoded === false ? null : $decoded;
    }
}
