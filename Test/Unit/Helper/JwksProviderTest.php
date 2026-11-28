<?php

namespace Xendit\M2Invoice\Test\Unit\Helper;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Xendit\M2Invoice\Helper\JwksProvider;
use Xendit\M2Invoice\Logger\Logger as XenditLogger;
use Xendit\M2Invoice\Test\Unit\UnitTestCase;

class JwksProviderTest extends UnitTestCase
{
    /** One of the production keys published at https://tpi-assets.xendit.co/keys/jwk.json */
    const REAL_JWK = [
        'crv' => 'P-384',
        'ext' => true,
        'key_ops' => ['verify'],
        'kty' => 'EC',
        'x' => 'qaSYgkq632WHte-NOc1QqCbDlYC7sB1tlDUf_8EBDApTwsB5k4pB9h5BDCG_8xOQ',
        'y' => 'hwl2dr1nNoOarD4uCNARgByQJ-S91iyfJqLp-JuQF1z3HKu51f1biV80RLqcaTPo',
    ];

    /** The same key as previously hard-coded in Helper/IntegrationNotificationKeys. */
    const REAL_PEM_BASE64 = 'MHYwEAYHKoZIzj0CAQYFK4EEACIDYgAEqaSYgkq632WHte+NOc1QqCbDlYC7sB1tlDUf/8EBDApTwsB5k4pB9h5BDCG/8xOQhwl2dr1nNoOarD4uCNARgByQJ+S91iyfJqLp+JuQF1z3HKu51f1biV80RLqcaTPo';

    /** @var array<string, string> in-memory cache storage */
    private $cacheStorage = [];

    /** @var int */
    private $httpCalls = 0;

    /** @var callable(): array{0:int,1:string} */
    private $httpResponder;

    /** @var JwksProvider */
    private $provider;

    protected function setUpWithoutVoid()
    {
        $this->cacheStorage = [];
        $this->httpCalls = 0;
        $this->httpResponder = function () {
            return [200, json_encode(['keys' => [self::REAL_JWK]])];
        };

        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(function ($id) {
            return $this->cacheStorage[$id] ?? false;
        });
        $cache->method('save')->willReturnCallback(function ($data, $id) {
            $this->cacheStorage[$id] = $data;
            return true;
        });

        $curlFactory = $this->createMock(CurlFactory::class);
        $curlFactory->method('create')->willReturnCallback(function () {
            $curl = $this->createMock(Curl::class);
            $response = null;
            $curl->expects($this->once())->method('get')->with(JwksProvider::JWKS_URL)
                ->willReturnCallback(function () use (&$response) {
                    $this->httpCalls++;
                    $response = call_user_func($this->httpResponder);
                });
            $curl->method('getStatus')->willReturnCallback(function () use (&$response) {
                return $response[0];
            });
            $curl->method('getBody')->willReturnCallback(function () use (&$response) {
                return $response[1];
            });
            return $curl;
        });

        $this->provider = new JwksProvider($curlFactory, $cache, $this->createMock(XenditLogger::class));
    }

    public function testJwkToPemMatchesPreviouslyBundledPem()
    {
        $pem = $this->provider->jwkToPem(self::REAL_JWK);

        $this->assertNotNull($pem);
        $this->assertStringStartsWith("-----BEGIN PUBLIC KEY-----\n", $pem);
        $this->assertSame(self::REAL_PEM_BASE64, preg_replace('/-----[A-Z ]+-----|\s/', '', $pem));
    }

    /**
     * @dataProvider invalidJwkProvider
     */
    public function testJwkToPemRejectsInvalidKeys(array $overrides)
    {
        $this->assertNull($this->provider->jwkToPem(array_merge(self::REAL_JWK, $overrides)));
    }

    public static function invalidJwkProvider(): array
    {
        $b64url = function ($bin) {
            return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        };

        return [
            'RSA key' => [['kty' => 'RSA']],
            'P-256 curve' => [['crv' => 'P-256']],
            'encryption use' => [['use' => 'enc']],
            'sign-only key_ops' => [['key_ops' => ['sign']]],
            'short x' => [['x' => $b64url(str_repeat("\x01", 32))]],
            'invalid base64' => [['y' => '***']],
            'point not on curve' => [['y' => $b64url(str_repeat("\x01", 48))]],
            'non-string x' => [['x' => 123]],
        ];
    }

    public function testFetchPopulatesCacheAndLastGood()
    {
        $keys = $this->provider->getPublicKeys();

        $this->assertCount(1, $keys);
        $this->assertSame(1, $this->httpCalls);
        $this->assertSame(json_encode($keys), $this->cacheStorage[JwksProvider::CACHE_ID]);
        $this->assertSame(json_encode($keys), $this->cacheStorage[JwksProvider::LAST_GOOD_CACHE_ID]);
    }

    public function testCachedKeysAreUsedWithoutHttpCall()
    {
        $first = $this->provider->getPublicKeys();
        $second = $this->provider->getPublicKeys();

        $this->assertSame($first, $second);
        $this->assertSame(1, $this->httpCalls);
    }

    public function testNetworkErrorFallsBackToLastGood()
    {
        $this->cacheStorage[JwksProvider::LAST_GOOD_CACHE_ID] = json_encode([$this->provider->jwkToPem(self::REAL_JWK)]);
        $this->httpResponder = function () {
            throw new \Exception('Could not resolve host');
        };

        $this->assertCount(1, $this->provider->getPublicKeys());
        $this->assertSame(1, $this->httpCalls);
    }

    /**
     * @dataProvider failedResponseProvider
     */
    public function testFailedFetchWithoutCacheFailsClosed(int $status, string $body)
    {
        $this->httpResponder = function () use ($status, $body) {
            return [$status, $body];
        };

        $this->assertSame([], $this->provider->getPublicKeys());
        $this->assertArrayNotHasKey(JwksProvider::CACHE_ID, $this->cacheStorage);
    }

    public static function failedResponseProvider(): array
    {
        return [
            'HTTP 500' => [500, '{"keys":[]}'],
            'malformed JSON' => [200, '<html>'],
            'empty key set' => [200, '{"keys":[]}'],
            'no usable keys' => [200, '{"keys":[{"kty":"RSA"}]}'],
        ];
    }

    public function testForcedRefreshIsThrottled()
    {
        $this->provider->getPublicKeys();

        $this->assertCount(1, $this->provider->getPublicKeys(true));
        $this->assertSame(1, $this->httpCalls);
    }

    public function testForcedRefreshFetchesAfterLockExpires()
    {
        $this->provider->getPublicKeys();
        unset($this->cacheStorage[JwksProvider::REFRESH_LOCK_CACHE_ID]);

        $this->provider->getPublicKeys(true);

        $this->assertSame(2, $this->httpCalls);
    }

    public function testFailedFetchIsNotRetriedWithinLockWindow()
    {
        $this->httpResponder = function () {
            return [503, ''];
        };

        $this->provider->getPublicKeys();
        $this->provider->getPublicKeys();

        $this->assertSame(1, $this->httpCalls);
    }
}
