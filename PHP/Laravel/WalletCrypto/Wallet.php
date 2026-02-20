<?php

namespace App\Services\WalletCrypto;

use App\Services\BaseService;

/**
 * Class Wallet
 * @package App\Services\Wallet
 */
class Wallet extends BaseService
{
    const SERVICE_NAME          = 'MERCHANT';
    const CURRENCY_BTC_ELECTRUM = 'BTC';
    const CURRENCY_BTC_BITCOIND = 'BTC';
    const CURRENCY_ETH          = 'ETH';
    const CURRENCY_LTC          = 'LTC';
    const CURRENCY_USDT_TRC_20  = 'USDT-TRC-20';
    const CURRENCY_USDT_ERC_20  = 'USDT-ERC-20';

    const ERROR_CODE_CURRENCY_NOT_AVAILABLE = [100 => 'Currency is not available'];

    const AVAILABLE_CURRENCIES = [
        self::CURRENCY_BTC_BITCOIND,
        self::CURRENCY_ETH,
        self::CURRENCY_LTC,
        self::CURRENCY_USDT_ERC_20,
/*        self::CURRENCY_BTC_ELECTRUM,
        self::CURRENCY_LTC,
        self::CURRENCY_USDT_TRC_20*/
    ];

    public function __construct()
    {

    }

    /**
     * @param $payMethod
     * @param $user_id
     * @return array
     *
     */
    public function getBalances($payMethod, $user_id): array
    {
        $balances = [];
        foreach (self::AVAILABLE_CURRENCIES as $currency) {
            $balances[$currency]  = $this->getWalletClass($currency)->getBalance($payMethod, $user_id);
        }

        return $balances;
    }

    /**
     * @param null $currency
     * @param $amount
     * @return bool|array|string
     */
    public function getNewRequisites($currency, $amount): bool|array|string
    {
        if (!$this->isAvailableCurrency($currency)) {
            return [
                'result'    => false,
                'message'   => $currency.' - is not available currencies'
            ];
        }

        return $this->getWalletClass($currency)->getNewAddressToPay(1,$amount);
    }

    /**
     * @param null $currency
     * @return false
     */
    public function sendMoneyToAddresses($currency, $addressToPay, $amount, $fee): bool|array
    {
        if (!$this->isAvailableCurrency($currency)) {
            return [
                'result'    => false,
                'message'   => $currency.' - is not available currencies'
            ];
        }

        if ($result = $this->getWalletClass($currency)->sendMoneyToAddress($addressToPay, $amount, $fee)) {
            return [
                'result'            => true,
                'address_to_pay'    => $addressToPay,
                'amount'            => $amount,
                'fee_network'       => $fee,
                'fee_service'       => $this->getWalletClass($currency)->serviceCommission,
            ];
        }

        return [
            'result'    => false,
            'message'   => $result,
        ];
    }

    /**
     * @param string $currency
     * @param string $addressToPay
     * @param float $amount
     * @return array
     */
    public function confirmSendToAddress(string $currency, string $addressToPay, float $amount): array
    {
        if (!$this->isAvailableCurrency($currency)) {
            return [
                'result'    => false,
                'message'   => $currency.' - is not available currencies'
            ];
        }

        $confirm = $this->getWalletClass($currency)->confirmSendToAddress($addressToPay, $amount);

        return [
            'result'    => $confirm,
            'message'   => '',
        ];

    }

    /**
     * @param $address
     * @param $currency
     * @param int|null $amount
     * @return array
     */
    public function checkStatusByAddress($address, $currency, ?int $amount = 0): array|bool
    {
        if (!$this->isAvailableCurrency($currency)) {
            return [
                'result'    => false,
                'message'   => $currency.' - is not available currencies'
            ];
        }

        return $this->getWalletClass($currency)->checkPaymentStatusByAddress($address, $amount);
    }

    /**
     * @param $currency
     * @param $id
     * @param $amount
     * @return array|bool
     */
    public function checkPaymentStatusByIdTransaction($currency, $id, $amount)
    {
        if (!$this->isAvailableCurrency($currency)) {
            return [
                'result'    => false,
                'message'   => $currency.' - is not available currencies'
            ];
        }

        return $this->getWalletClass($currency)->checkPaymentStatusByIdTransaction($id, $amount);

    }

    /**
     * @param string $currency
     * @param array $data
     * @param int|null $rePage
     * @param int $page
     * @param string $order
     * @return array
     */
    public function getTransactions(string $currency, array $data, int|null $rePage, int $page, string $order )
    {
        if (!$this->isAvailableCurrency($currency)) {
            return [
                'result'    => false,
                'message'   => $currency.' - is not available currencies'
            ];
        }

        return $this->getWalletClass($currency)->getTransactions($data, $rePage, $page, $order);
    }

    /**
     * @return string[]
     */
    public function getAvailableCurrency(): array
    {
        $available = [];

        foreach (self::AVAILABLE_CURRENCIES as $currency) {
            if (!$status = $this->getWalletClass($currency)->getStatusNode()) {
                continue;
            }

            $available[$currency] = $status;
        }

        return $available;
    }

    /**
     * @param null $currency
     * @return false
     */
    private function isAvailableCurrency($currency = null): bool
    {
        if (is_null($currency) || !in_array($currency, self::AVAILABLE_CURRENCIES)) {
            return false;
        }

        return true;
    }

    /**
     * @param null $currency
     * @return BitcoinElectrum|Litecoin|UsdtTron
     */
    private function getWalletClass($currency = null)
    {
        $walletClass = (object) [];

        switch ($currency) {
            case self::CURRENCY_BTC_BITCOIND:
                $walletClass = new Bitcoind();
                break;
            case self::CURRENCY_BTC_ELECTRUM:
                $walletClass = new BitcoinElectrum();
                break;
            case self::CURRENCY_LTC:
                $walletClass = new Litecoin();
                break;
            case self::CURRENCY_USDT_TRC_20:
                $walletClass = new UsdtTron();
                break;
            case self::CURRENCY_USDT_ERC_20:
                $walletClass = new UsdtErc20();
                break;
            case self::CURRENCY_ETH:
                $walletClass = new Ethereum();
                break;
        }

        return $walletClass;
    }

    public function init()
    {
        // TODO: Implement init() method.
    }
}
