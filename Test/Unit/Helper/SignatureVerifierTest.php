<?php

namespace Xendit\M2Invoice\Test\Unit\Helper;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Xendit\M2Invoice\Helper\JwksProvider;
use Xendit\M2Invoice\Helper\SignatureVerifier;
use Xendit\M2Invoice\Logger\Logger as XenditLogger;
use Xendit\M2Invoice\Test\Unit\UnitTestCase;

class SignatureVerifierTest extends UnitTestCase
{
    const MESSAGE = 'notif-1.COMPLETED.ps-123.COMPLETED......'
        . '?magento_checkout_idempotency_key=key-1&magento_checkout_type=onepage';

    /** @var SignatureVerifier */
    private $verifier;

    /** @var JwksProvider */
    private $jwksProvider;

    protected function setUpWithoutVoid()
    {
        $this->verifier = new SignatureVerifier();
        $this->jwksProvider = new JwksProvider(
            $this->createMock(CurlFactory::class),
            $this->createMock(CacheInterface::class),
            $this->createMock(XenditLogger::class)
        );
    }

    public function testRawSignatureFromJwkKeyIsAccepted()
    {
        $privateKey = $this->generateKeyPair();
        $pem = $this->jwksProvider->jwkToPem($this->toJwk($privateKey));

        $this->assertTrue($this->verifier->verify(self::MESSAGE, $this->signRaw(self::MESSAGE, $privateKey), $pem));
    }

    public function testDerSignatureIsAccepted()
    {
        $privateKey = $this->generateKeyPair();
        $pem = $this->jwksProvider->jwkToPem($this->toJwk($privateKey));
        openssl_sign(self::MESSAGE, $der, $privateKey, OPENSSL_ALGO_SHA384);

        $this->assertTrue($this->verifier->verify(self::MESSAGE, base64_encode($der), $pem));
    }

    public function testTamperedMessageIsRejected()
    {
        $privateKey = $this->generateKeyPair();
        $pem = $this->jwksProvider->jwkToPem($this->toJwk($privateKey));
        $signature = $this->signRaw(self::MESSAGE, $privateKey);

        $this->assertFalse($this->verifier->verify(str_replace('COMPLETED', 'FAILED', self::MESSAGE), $signature, $pem));
    }

    public function testVerifyWithMultipleKeysTriesEveryKey()
    {
        $signingKey = $this->generateKeyPair();
        $keys = [
            $this->jwksProvider->jwkToPem($this->toJwk($this->generateKeyPair())),
            $this->jwksProvider->jwkToPem($this->toJwk($signingKey)),
        ];
        $signature = $this->signRaw(self::MESSAGE, $signingKey);

        $this->assertTrue($this->verifier->verifyWithMultipleKeys(self::MESSAGE, $signature, $keys));
        $this->assertFalse($this->verifier->verifyWithMultipleKeys(self::MESSAGE, $signature, [$keys[0]]));
        $this->assertFalse($this->verifier->verifyWithMultipleKeys(self::MESSAGE, $signature, []));
    }

    private function generateKeyPair()
    {
        return openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
    }

    private function toJwk($privateKey): array
    {
        $details = openssl_pkey_get_details($privateKey);
        $b64url = function ($bin) {
            return rtrim(strtr(base64_encode(str_pad($bin, 48, "\0", STR_PAD_LEFT)), '+/', '-_'), '=');
        };

        return [
            'crv' => 'P-384',
            'key_ops' => ['verify'],
            'kty' => 'EC',
            'x' => $b64url($details['ec']['x']),
            'y' => $b64url($details['ec']['y']),
        ];
    }

    /** Sign with SHA-384 and return base64 of the raw 96-byte R||S signature (WebCrypto format). */
    private function signRaw(string $message, $privateKey): string
    {
        openssl_sign($message, $der, $privateKey, OPENSSL_ALGO_SHA384);

        $offset = 2;
        $raw = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $len), "\0"), 48, "\0", STR_PAD_LEFT);
            $offset += 2 + $len;
        }

        return base64_encode($raw);
    }
}
