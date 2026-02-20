<?php

namespace App\Services\WalletCrypto;

use App\Helpers\RpcClient;
use App\Models\CryptoMerchantAccount;

/**
 * Class Litecoin
 * @package App\Services\Wallet
 */
class Litecoin extends AbstractCrypto
{
    /**
     * @var string
     */
    public string $currency     = CryptoMerchantAccount::CURRENCY_LTC;

    /**
     * @var string
     */
    public string $serviceName  = CryptoMerchantAccount::SERVICE_NAME_LTC;

    /**
     * @var string
     */
    protected $prcLink = '';

    /**
     * @var string[]
     */
    protected $rpcCommand = [
        'jsonrpc' => "2.0",
        "params"  => [],
        'id'      => "curltest",
    ];

    public function __construct()
    {
        $this->prcLink = env('RPC_LINK_LITECOIN');
        parent::__construct();
    }

    /**
     * @return bool
     */
    public function getStatusNode(): bool
    {
        $this->rpcCommand['method'] = 'getblockchaininfo';
        $node = RpcClient::command($this->prcLink,$this->rpcCommand);

        return empty($node['error']);
    }

    /**
     * @param int $count
     * @param float|null $amount
     * @param int|null $waitUntil
     * @return array|string
     */
    public function getNewAddressToPay(int $count = 1, float $amount = null, int $waitUntil = null): array|string
    {
        if ($amount <= 0 ){
            return ["Amount cannot be 0 or less "];
        }

        $this->rpcCommand['method'] = 'getnewaddress';
        $address = RpcClient::command($this->prcLink,$this->rpcCommand);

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
        return self::saveTrxToSend($this->userId,$addressToPay,$amount,$fee,CryptoMerchantAccount::SERVICE_NAME_ETHEREUM,$this->serviceName);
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

        $this->rpcCommand['method'] = 'sendtoaddress';
        $this->rpcCommand['params'] = ['address' => $address, 'amount' => $amount];

        $result = RpcClient::command($this->prcLink,$this->rpcCommand);

        if (empty($result['error'])){
            $purseFromReceive->status = 1;
            return $purseFromReceive->save();
        }

        return false;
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


        $this->rpcCommand['method'] = 'getreceivedbyaddress';
        $this->rpcCommand['params'] = [$address];

        return $this->checkPaymentStatus($this->prcLink,$this->rpcCommand, $amount, $purseFromReceive);
    }

    /**
     * @param $id
     * @param int|null $amount
     * @return bool
     */
    public function checkPaymentStatusByIdTransaction($id, ?int $amount): bool
    {
        $purseFromReceive = CryptoMerchantAccount::where('id', $id)
            ->first();

        if (is_null($purseFromReceive)) return false;

        $this->rpcCommand['method'] = 'getreceivedbyaddress';
        $this->rpcCommand['params'] = [$purseFromReceive['purse_from_receive']];

        return $this->checkPaymentStatus($this->prcLink,$this->rpcCommand, $amount, $purseFromReceive);

    }

    /**
     * @return int[]
     */
    public function getBalance($payMethod, $user_id): array
    {
        return [
            'confirmed'     => 0,
            'unconfirmed'   => 0,
        ];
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
        $data['where']['pay_method']    = $this->serviceName;
        $data['order']                  = $order;

        return CryptoMerchantAccount::getTransactions($data, $rePage, $page);
    }
}
