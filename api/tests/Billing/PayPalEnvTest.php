<?php

namespace App\Tests\Billing;

use App\Billing\PayPalClient;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** The PayPal settings come from the environment of the running process, not from the compiled container. */
final class PayPalEnvTest extends KernelTestCase
{
    private const array NAMES = ['PAYPAL_ENV', 'PAYPAL_CLIENT_ID', 'PAYPAL_CLIENT_SECRET', 'PAYPAL_WEBHOOK_ID'];

    private array $before = [];

    protected function setUp(): void
    {
        foreach (self::NAMES as $name) {
            $this->before[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $name => [$env, $server]) {
            self::put($_ENV, $name, $env);
            self::put($_SERVER, $name, $server);
        }
        parent::tearDown();
    }

    public function testSameCompiledContainerFollowsTheEnvironment(): void
    {
        $this->environment(['PAYPAL_ENV' => 'live', 'PAYPAL_CLIENT_ID' => 'id-from-env', 'PAYPAL_CLIENT_SECRET' => 'secret-from-env', 'PAYPAL_WEBHOOK_ID' => 'WH-ENV']);
        self::bootKernel();
        $first = self::$kernel->getContainer()::class;
        $paypal = self::getContainer()->get(PayPalClient::class);
        self::assertSame('live', $paypal->env());
        self::assertTrue($paypal->hasKeys());
        self::assertTrue($paypal->hasWebhookId());
        self::ensureKernelShutdown();

        // Nothing is rebuilt between the two boots.
        $this->environment(['PAYPAL_ENV' => 'sandbox', 'PAYPAL_CLIENT_ID' => '', 'PAYPAL_CLIENT_SECRET' => '', 'PAYPAL_WEBHOOK_ID' => '']);
        self::bootKernel();
        self::assertSame($first, self::$kernel->getContainer()::class);
        $paypal = self::getContainer()->get(PayPalClient::class);
        self::assertSame('sandbox', $paypal->env());
        self::assertFalse($paypal->hasKeys());
        self::assertFalse($paypal->hasWebhookId());
        self::ensureKernelShutdown();

        // Variables that are not there at all mean "off", not an error.
        $this->environment(array_fill_keys(self::NAMES, null));
        self::bootKernel();
        $paypal = self::getContainer()->get(PayPalClient::class);
        self::assertSame('sandbox', $paypal->env());
        self::assertFalse($paypal->hasKeys());
    }

    public function testOneKeyAloneIsNotEnough(): void
    {
        $this->environment(['PAYPAL_ENV' => 'LIVE ', 'PAYPAL_CLIENT_ID' => 'id-from-env', 'PAYPAL_CLIENT_SECRET' => ' ', 'PAYPAL_WEBHOOK_ID' => '']);
        self::bootKernel();
        $paypal = self::getContainer()->get(PayPalClient::class);

        self::assertSame('live', $paypal->env());
        self::assertFalse($paypal->hasKeys());
    }

    private function environment(array $values): void
    {
        foreach ($values as $name => $value) {
            self::put($_ENV, $name, $value);
            self::put($_SERVER, $name, $value);
        }
    }

    private static function put(array &$target, string $name, ?string $value): void
    {
        if (null === $value) {
            unset($target[$name]);
        } else {
            $target[$name] = $value;
        }
    }
}
