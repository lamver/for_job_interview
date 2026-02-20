<?php

namespace App\Services\WalletCrypto;

use App\Helpers\RpcClient;
use App\Models\CryptoMerchantAccount;

/**
 * Class UsdtTron
 * @package App\Services\Wallet
 */
class UsdtErc20 extends AbstractCrypto
{
    /**
     * @var string
     */
    public string $serviceName = CryptoMerchantAccount::CURRENCY_USDT_ERC_20;

    /**
     * @var string
     */
    protected string $currency = CryptoMerchantAccount::SERVICE_NAME_USDT_ERC_20;

    private $walletPassword     = "";

    const TEST_ADDRESS  = "0x1b0422d179de1140ecb9958eb1e02c05d5d793ec";
    const GAS           = "0x76";

    /**
     * @var array
     */
    public $rpcCommand = [
        'jsonrpc' => "2.0",
        'id'      => 1,
        "params"  => [],
    ];

    /**
     * @var string
     */
    protected $prcLink = '';

    public function __construct()
    {
        $this->prcLink = env('RPC_LINK_GETH');
        parent::__construct();
    }

    /**
     * @return bool
     */
    public function getStatusNode() : bool
    {
        $this->rpcCommand['method'] = 'eth_syncing';
        $result = RpcClient::command($this->prcLink,$this->rpcCommand);

        return !empty($result['result']);
    }

    /**
     * @param int $count
     * @param float|null $amount
     * @param int|null $waitUntil
     * @return array|string
     */
    public function getNewAddressToPay(int $count = 1, float $amount = null, int $waitUntil = null) : array|string
    {
        if ($amount <= 0 ){
            return ["Amount cannot be 0 or less "];
        }

        $this->rpcCommand['method'] = 'personal_newAccount';
        $this->rpcCommand['params'] = [$this->walletPassword];

        $address = RpcClient::command($this->prcLink,$this->rpcCommand);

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
    public function checkPaymentStatusByAddress($address, ?int $amount) : bool
    {
        $purseFromReceive = CryptoMerchantAccount::where('purse_from_receive', "$address")
            ->first();

        if (is_null($purseFromReceive)) return false;

        $this->rpcCommand['method'] = "eth_getTransactionCount";
        $this->rpcCommand['params'] = [$address, "latest"];

        return $this->checkPaymentStatus($this->prcLink, $this->rpcCommand, $amount, $purseFromReceive);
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

        $this->rpcCommand['method'] = "eth_getTransactionCount";
        $this->rpcCommand['params'] = [$purseFromReceive['purse_from_receive'], "latest"];

        return $this->checkPaymentStatus($this->prcLink, $this->rpcCommand, $amount, $purseFromReceive);
    }

    /**
     * @return int[]
     */
    public function getBalance($payMethod, $user_id) : array
    {
        return [
            'confirmed'   => 0,
            'unconfirmed' => 0,
        ];
    }

    /**
     * @param $addressToPay
     * @param $amount
     * @param int|null $fee
     * @return bool
     */
    public function sendMoneyToAddress($addressToPay, $amount, ?int $fee) : bool
    {
        return self::saveTrxToSend($this->userId, $addressToPay, $amount, $fee, CryptoMerchantAccount::SERVICE_NAME_ETHEREUM, $this->serviceName);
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
