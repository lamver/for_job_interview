<?php

namespace App\Services\WalletCrypto;

/**
 * Class UsdtTron
 * @package App\Services\Wallet
 */
class UsdtTron extends AbstractCrypto
{
    protected string $currency      = Wallet::CURRENCY_USDT_TRC_20;
    protected string $serviceName   = Wallet::CURRENCY_USDT_TRC_20;

    public function getStatusNode(): bool
    {
        return true;
    }

    public function getNewAddressToPay(int $count = 1, float $amount = null, int $waitUntil = null): array|string
    {
        return ['USDT_gtgrtgrt'];
    }

    protected function sendMoneyToAddress($addressToPay, $amount, ?int $fee): bool
    {
        // TODO: Implement sendMoneyToAddress() method.
    }

    public function checkPaymentStatusByAddress($address, ?int $amount): bool
    {
        return false;
    }

    /**
     * @param $payMethod
     * @param $user_id
     * @return int[]
     */
    public function getBalance($payMethod, $user_id): array
    {
        return [
            'confirmed'     => 0,
            'unconfirmed'   => 0,
        ];
    }

    protected function getTransactions(): array
    {
        // TODO: Implement getTransactions() method.
    }
}
