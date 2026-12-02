<?php

namespace Xendit\M2Invoice\Test\Unit\Controller\Checkout;

use Xendit\M2Invoice\Controller\Checkout\IntegrationNotification;
use Xendit\M2Invoice\Helper\JwksProvider;
use Xendit\M2Invoice\Helper\SignatureVerifier;
use Xendit\M2Invoice\Logger\Logger as XenditLogger;
use Xendit\M2Invoice\Test\Unit\UnitTestCase;

/**
 * Covers signature verification of IntegrationNotification::verifyPayloadSignature() against JWKS keys.
 */
class IntegrationNotificationTest extends UnitTestCase
{
    /** @var JwksProvider|\PHPUnit\Framework\MockObject\MockObject */
    private $jwksProvider;

    /** @var IntegrationNotification */
    private $controller;

    /** @var resource|\OpenSSLAsymmetricKey */
    private $signingKey;

    protected function setUpWithoutVoid()
    {
        $this->signingKey = $this->generateKeyPair();
        $this->jwksProvider = $this->createMock(JwksProvider::class);

        $reflection = new \ReflectionClass(IntegrationNotification::class);
        $this->controller = $reflection->newInstanceWithoutConstructor();
        $this->setProperty('signatureVerifier', new SignatureVerifier());
        $this->setProperty('jwksProvider', $this->jwksProvider);
        $this->setProperty('logger', $this->createMock(XenditLogger::class));
    }

    public function testValidSignatureUsesCachedKeysOnly()
    {
        $this->jwksProvider->expects($this->once())->method('getPublicKeys')->with(false)
            ->willReturn([$this->pemFor($this->signingKey)]);

        $this->assertTrue($this->verify($this->signedPayload()));
    }

    public function testRotatedKeyIsAcceptedAfterForcedRefresh()
    {
        $oldPem = $this->pemFor($this->generateKeyPair());
        $this->jwksProvider->expects($this->exactly(2))->method('getPublicKeys')
            ->willReturnCallback(function ($force = false) use ($oldPem) {
                return $force ? [$oldPem, $this->pemFor($this->signingKey)] : [$oldPem];
            });

        $this->assertTrue($this->verify($this->signedPayload()));
    }

    public function testTamperedPayloadIsRejected()
    {
        $pem = $this->pemFor($this->signingKey);
        $this->jwksProvider->method('getPublicKeys')->willReturn([$pem]);
        $payload = $this->signedPayload();
        $payload['status'] = 'FAILED';

        $this->assertFalse($this->verify($payload));
    }

    public function testFailsClosedWithoutKeys()
    {
        $this->jwksProvider->method('getPublicKeys')->willReturn([]);

        $this->assertFalse($this->verify($this->signedPayload()));
    }

    public function testMalformedSignatureDoesNotLoadKeys()
    {
        $this->jwksProvider->expects($this->never())->method('getPublicKeys');
        $payload = $this->signedPayload();
        $payload['signature'] = '***';

        $this->assertFalse($this->verify($payload));
    }

    private function verify(array $payload): bool
    {
        $method = new \ReflectionMethod(IntegrationNotification::class, 'verifyPayloadSignature');
        $method->setAccessible(true);
        return $method->invoke($this->controller, $payload);
    }

    private function signedPayload(): array
    {
        $message = 'notif-1.COMPLETED.ps-123.COMPLETED......'
            . '?magento_checkout_idempotency_key=key-1&magento_checkout_type=onepage';
        openssl_sign($message, $der, $this->signingKey, OPENSSL_ALGO_SHA384);

        return [
            '_id' => 'notif-1',
            'status' => 'COMPLETED',
            'session' => ['payment_session_id' => 'ps-123', 'status' => 'COMPLETED'],
            'magento_checkout_idempotency_key' => 'key-1',
            'magento_checkout_type' => 'onepage',
            'signature' => base64_encode($der),
        ];
    }

    private function generateKeyPair()
    {
        return openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
    }

    private function pemFor($privateKey): string
    {
        return openssl_pkey_get_details($privateKey)['key'];
    }

    private function setProperty(string $name, $value)
    {
        $property = new \ReflectionProperty(IntegrationNotification::class, $name);
        $property->setAccessible(true);
        $property->setValue($this->controller, $value);
    }
}
