<?php

namespace App\Modules\Payments\Providers;

use App\Core\Exceptions\ValidationException;

/**
 * Resolves the providers a tenant has enabled. Modules can contribute new
 * gateways through the 'payments.providers' extension point.
 */
final class PaymentProviderRegistry
{
    /** @param array<string, mixed> $config payments module configuration */
    public function __construct(private readonly array $config)
    {
    }

    /** @return array<string, PaymentProviderInterface> */
    public function all(): array
    {
        $providers = [
            'cash' => new CashProvider(),
            'bank_transfer' => new BankTransferProvider(is_array($this->config['bank_details'] ?? null) ? $this->config['bank_details'] : []),
            'manual' => new ManualProvider(),
        ];
        foreach (service('moduleService')->extensions('payments.providers') as $provider) {
            if ($provider instanceof PaymentProviderInterface) {
                $providers[$provider->key()] = $provider;
            }
        }

        return $providers;
    }

    /** @return array<string, PaymentProviderInterface> */
    public function enabled(): array
    {
        $keys = $this->config['enabled_providers'] ?? ['cash', 'bank_transfer', 'manual'];

        return array_intersect_key($this->all(), array_flip(is_array($keys) ? $keys : []));
    }

    /** @return array<string, PaymentProviderInterface> methods customers may use themselves */
    public function customerFacing(): array
    {
        $keys = $this->config['customer_providers'] ?? ['bank_transfer'];

        return array_filter(
            array_intersect_key($this->enabled(), array_flip(is_array($keys) ? $keys : [])),
            static fn (PaymentProviderInterface $p) => $p->capabilities()['customer_initiated'],
        );
    }

    public function get(string $key, bool $customer = false): PaymentProviderInterface
    {
        $pool = $customer ? $this->customerFacing() : $this->enabled();

        return $pool[$key] ?? throw new ValidationException('This payment method is not available.', ['provider' => 'Unavailable payment method.']);
    }
}
