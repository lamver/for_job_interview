<?php

namespace App\Services\WalletCrypto;

use App\Models\CryptoMerchantAccount;
use App\Helpers\RpcClient;

/**
 * Class Bitcoin
 * @package App\Services\WalletCrypto
 */
class Bitcoind extends AbstractCrypto
{
    const APP_SERVICE   = 'BITCOIND';
    const BASE_WALLET   = 'merchant_v1';

    /**
     * @var string
     */
    protected string $prcLink;
    public string $currency     = CryptoMerchantAccount::CURRENCY_BTC;
    public string $serviceName  = CryptoMerchantAccount::SERVICE_NAME_BITCOIND;

    public function __construct()
    {
        $this->prcLink = env('RPC_LINK_BITCOIND');
        parent::__construct();
    }

    /**
     * @return bool
     */
    public function getStatusNode(): bool
    {
        $rpcCommand = [
            'jsonrpc'   => "1.0",
            'method'    => "getblockchaininfo",
            "params"    => [],
            'id'        => "curltest",
        ];

        $node = RpcClient::command($this->prcLink.'wallet/'.self::BASE_WALLET,$rpcCommand);
        return !empty($node);
    }

    /**
     * @param int $count
     * @param float|null $amount
     * @param int|null $waitUntil
     * @return array|string
     */
    public function getNewAddressToPay(int $count = 1, float $amount = null, int $waitUntil = null): array|string
    {
        $rpcCommand = [
            'jsonrpc'   => "1.0",
            'method'    => "getnewaddress",
            "params"    => [],
            'id'        => "curltest",
        ];

        if ($amount <= 0 ){
            return ["Amount cannot be 0 or less "];
        }

        $address = RpcClient::command($this->prcLink.'wallet/'.self::BASE_WALLET,$rpcCommand);

        if (!empty($address['error'])){
            return $address['error'];
        }

        $saveId = self::saveTrxToPay($this->userId, $address['result'], $this->serviceName, $amount);

        if ($saveId === false) {
            return 'Error on server';
        }

        return ['address' => $address['result'], 'id_trx' => $saveId];
    }

    /**
     * @param $addressToPay
     * @param $amount
     * @param int|null $fee
     * @return bool
     */
    public function sendMoneyToAddress($addressToPay, $amount, ?int $fee): bool
    {
        return self::saveTrxToSend($this->userId,$addressToPay,$amount,$fee,CryptoMerchantAccount::SERVICE_NAME_BITCOIND,self::APP_SERVICE);
    }

    /**
     * @param string $address
     * @param float $amount
     * @return bool
     */
    public function confirmSendToAddress(string $address,float $amount): bool
    {
        $purseFromReceive = CryptoMerchantAccount::where('purse_to_pay', "{$address}")
            ->first();

        if (is_null($purseFromReceive)) return false;

        $rpcCommand = [
            'jsonrpc'   => "1.0",
            'method'    => "sendtoaddress",
            "params"    => ['address' => $address, 'amount' => $amount],
            'id'        => "curltest",
        ];

        $result = RpcClient::command($this->prcLink.'wallet/'.self::BASE_WALLET,$rpcCommand);

        if (!empty($result['error'])){
            return $result['error'];
        }

        $purseFromReceive->status = 1;
        return $purseFromReceive->save();
    }

    /**
     * @param $address
     * @param int|null $amount
     * @return bool
     */
    public function checkPaymentStatusByAddress($address, ?int $amount): bool
    {
       $purseFromReceive = CryptoMerchantAccount::where('purse_from_receive', "{$address}")
           ->first();

       if (is_null($purseFromReceive)) return false;

        $rpcCommand = [
            'jsonrpc'   => "1.0",
            'method'    => "getreceivedbyaddress",
            "params"    => [$address],
            'id'        => "curltest",
        ];

        return $this->checkPaymentStatus($this->prcLink.'wallet/'.self::BASE_WALLET,$rpcCommand, $amount, $purseFromReceive);
    }

    /**
     * @param $address
     * @param int|null $amount
     * @return bool
     */
    public function checkPaymentStatusByIdTransaction($id, ?int $amount): bool
    {
        $purseFromReceive = CryptoMerchantAccount::where('id', $id)
            ->first();

        if (is_null($purseFromReceive)) return false;

        $rpcCommand = [
            'jsonrpc'   => "1.0",
            'method'    => "getreceivedbyaddress",
            "params"    => [$purseFromReceive['purse_from_receive']],
            'id'        => "curltest",
        ];


      return $this->checkPaymentStatus($this->prcLink.'wallet/'.self::BASE_WALLET,$rpcCommand, $amount, $purseFromReceive);

    }

    /**
     * @param array $data
     * @param int|null $rePage
     * @param int $page
     * @param string $order
     * @return array
     */
    public function getTransactions( array $data = [],int|null $rePage = null, int $page = 1, string $order = 'desc' ) : array
    {
        $data['where']['user_id']       = $this->userId;
        $data['order']                  = $order;
        $data['where']['pay_method']    = $this->serviceName;

        return CryptoMerchantAccount::getTransactions($data, $rePage, $page);
    }
}
