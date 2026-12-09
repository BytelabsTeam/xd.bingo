<?php

namespace App\Services\Payment;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\Enums\PaymentGateway;
use App\Services\Payment\Gateways\BluePayGateway;
use App\Services\Payment\Gateways\FakePaymentGateway;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves a concrete payment gateway driver by identifier. Adding a new method
 * is a one-line registry entry plus a driver that implements the contract.
 */
class PaymentGatewayManager
{
    /** @var array<string, class-string<PaymentGatewayInterface>> */
    private array $drivers = [
        PaymentGateway::Blupay->value => BluePayGateway::class,
        PaymentGateway::Mock->value => FakePaymentGateway::class,
    ];

    public function __construct(
        private readonly Container $container,
    ) {}

    public function driver(?PaymentGateway $gateway = null): PaymentGatewayInterface
    {
        $gateway ??= $this->default();

        $driver = $this->drivers[$gateway->value] ?? null;

        if ($driver === null) {
            throw new InvalidArgumentException("No payment gateway driver registered for [{$gateway->value}].");
        }

        return $this->container->make($driver);
    }

    public function default(): PaymentGateway
    {
        $configured = config('nahsenas.payment.default', PaymentGateway::Blupay->value);

        return PaymentGateway::from($configured);
    }
}
