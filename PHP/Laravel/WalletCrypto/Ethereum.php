<?php

namespace App\Services\WalletCrypto;

use App\Helpers\RpcClient;
use App\Models\CryptoMerchantAccount;

/**
 * Class Ethereum
 * @package App\Services\WalletCrypto
 */
class Ethereum extends AbstractCrypto
{
    const BLOCKCHAIN_NAME   = 'ETHEREUM';
    const APP_SERVICE       = 'ETHEREUM';
    /**
     * @var mixed|string
     */
    protected  $prcLink     =  '';

    /**
     * @var string
     */
    public string $currency     = CryptoMerchantAccount::CURRENCY_ETH;
    /**
     * @var string
     */
    public string $serviceName  = CryptoMerchantAccount::SERVICE_NAME_ETHEREUM;
    /**
     * @var string
     */
    private $walletPassword     = "";

    const TEST_ADDRESS  = "0x1b0422d179de1140ecb9958eb1e02c05d5d793ec";
    const GAS           = "0x76";
    /**
     * @var array
     */
    protected $rpcCommand = [
        'jsonrpc' => "2.0",
        "params"  => [''],
        'id'      => 1,
    ];

    /**
     * Ethereum constructor.
     */
    public function __construct()
    {
        $this->prcLink = env('RPC_LINK_GETH');
        parent::__construct();
    }

    /**
     * @return bool
     */
    public function getStatusNode(): bool
    {
        $rpcCommand = [
            'jsonrpc'   => "2.0",
            'method'    => "eth_syncing",
            "params"    =>[],
            'id'        => 1,
        ];

        $result = RpcClient::command($this->prcLink,$rpcCommand);
        return !empty($result['result']);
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
            'jsonrpc'   => "2.0",
            'method'    => "personal_newAccount",
            'id'        => 1,
            "params"    => [$this->walletPassword],
        ];

        if ($amount <= 0 ){
            return ["Amount cannot be 0 or less "];
        }

        $address = RpcClient::command($this->prcLink,$rpcCommand);

        if (empty($address["result"])){
            return $address["result"];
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
       return self::saveTrxToSend($this->userId,$addressToPay,$amount,$fee,CryptoMerchantAccount::SERVICE_NAME_ETHEREUM,self::APP_SERVICE);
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

        $this->rpcCommand['method'] = 'personal_unlockAccount';
        $this->rpcCommand['params'] = [
            self::TEST_ADDRESS,
            $this->walletPassword,
            300
        ];

        $result = RpcClient::command($this->prcLink,$this->rpcCommand);

        if (isset($result['error'])){
            return false;
        }

        $this->rpcCommand['method'] = 'eth_gasPrice';
        $this->rpcCommand['params'] = [];

        $gasPrice = RpcClient::command($this->prcLink, $this->rpcCommand);

        $this->rpcCommand['method'] = 'eth_sendTransaction';

        $this->rpcCommand['params'] = [
            [
                "from"     => self::TEST_ADDRESS,
                "to"       => $address,
                "gas"      => self::GAS,
                "gasPrice" => $gasPrice['result'],
                "value"    => "0x".dechex($amount),
            ]
        ];

        $result = RpcClient::command($this->prcLink, $this->rpcCommand);

        if (isset($result['error'])){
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
        $purseFromReceive = CryptoMerchantAccount::where('purse_from_receive', "$address")
            ->first();

        if (is_null($purseFromReceive)) return false;

        $rpcCommand = [
            'jsonrpc'   => "2.0",
            'method'    => "eth_getTransactionCount",
            'id'        => 1,
            "params"    => [
                $address,
                "latest"
            ],
        ];

        return $this->checkPaymentStatus($this->prcLink,$rpcCommand, $amount, $purseFromReceive);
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

        $rpcCommand = [
            'jsonrpc'   => "2.0",
            'method'    => "eth_getTransactionCount",
            'id'        => 1,
            "params"    => [
                $purseFromReceive['purse_from_receive'],
                "latest"
            ],
        ];

        return $this->checkPaymentStatus($this->prcLink,$rpcCommand, $amount, $purseFromReceive);
    }

    /**
     * @param array $data
     * @param int|null $rePage
     * @param int $page
     * @param string $order
     * @return array
     */
    public function getTransactions( array $data = [],int|null $rePage = null, int $page = 1, string $order = 'desc' ): array
    {
        $data['where']['user_id']       = $this->userId;
        $data['order']                  = $order;
        $data['where']['pay_method']    = $this->serviceName;

        return CryptoMerchantAccount::getTransactions($data, $rePage, $page);
    }
}
