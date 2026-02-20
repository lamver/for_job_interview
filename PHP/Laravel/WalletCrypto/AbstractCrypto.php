<?php

namespace App\Services\WalletCrypto;

use App\Helpers\RpcClient;
use App\Models\CryptoMerchantAccount;
use GuzzleHttp\RequestOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

/**
 * Class AbstractCrypto
 * @package App\Services\Wallet
 */
abstract class AbstractCrypto
{
    protected string $currency;
    protected int $userId;
    protected int $walletId;
    protected string $purseFromReceive;
    protected float $amount = 0;
    protected string $serviceName;
    protected string $comment = '';
    protected int $status = 0;

    public float $serviceCommission = 0;

    /**
     * AbstractCrypto constructor.
     */
  public function __construct()
    {
        if (!isset($this->serviceName)){
            die("serviceName cannot be empty! \n");
        }

        if (defined('USER_FAKE_ID')) {
            $this->userId = USER_FAKE_ID;
        }

        if (Auth::check()) {
            $this->userId = Auth::id();
        }
    }

    /**
     * @return bool
     */
    abstract protected function getStatusNode(): bool;

    /**
     * @param int $count
     * @param float|null $amount
     * @param int|null $waitUntil
     * @return mixed
     */
    abstract protected function getNewAddressToPay(int $count = 1, float $amount = null, int $waitUntil = null): array|string;

    /**
     * @param $from
     * @param $to
     * @param $amount
     * @param int|null $fee
     * @return mixed
     */
    abstract protected function sendMoneyToAddress($addressToPay, $amount, ?int $fee): bool;

    /**
     * @param $address
     * @param int|null $amount
     * @return bool
     */
    abstract protected function checkPaymentStatusByAddress($address, ?int $amount): bool;

    /**
     * @param $payMethod
     * @param $user_id
     * @return string[]
     */
    public function getBalance($payMethod, $user_id): array
    {
        $class = new \ReflectionClass(CryptoMerchantAccount::class);
        $serviceName = $class->getConstant("SERVICE_NAME_".$payMethod);

        if (!$serviceName){
            return ['Service method not found'];
        }

        return CryptoMerchantAccount::getBalance($serviceName, $user_id);

    }

    /**
     * @return array
     */
    abstract protected function getTransactions(): array;

    /**
     * @param $host
     * @param array $command
     * @return array
     */
    protected function sendRpcCommand($serviceUrl, array $command = []): array
    {
        $response = Http::withBody(json_encode($command), RequestOptions::BODY)->post($serviceUrl);

        if (!is_array($response->json()) || !is_null($response->json()['error'])) {
            return [
                'result'    => false,
                'msg'       => $response->json()['error']['message']
            ];
        }

        return $response->json();
    }

    /**
     * @param $userId
     * @param $address
     * @param $servicePay
     * @return bool|int
     */
    static function saveTrxToPay($userId, $address, $servicePay, $amount): bool|int
    {
        $merchant = new CryptoMerchantAccount();

        $merchant->purse_from_receive   = $address;
        $merchant->user_id              = $userId;
        $merchant->amount               = $amount;
        $merchant->pay_method           = $servicePay;
        $merchant->in_out               = CryptoMerchantAccount::TRX_IN;

        if ($merchant->save()){
            return $merchant->id;
        }

        return false;
    }

    /**
     * @param $userId
     * @param $addressToPay
     * @param $amount
     * @param $feeNetwork
     * @param $feeService
     * @param $servicePay
     * @return bool
     */
    static function saveTrxToSend($userId, $addressToPay, $amount, $feeNetwork, $feeService, $servicePay): bool
    {
        $merchant = new CryptoMerchantAccount();

        $merchant->purse_to_pay         = $addressToPay;
        $merchant->user_id              = $userId;
        $merchant->pay_method           = $servicePay;
        $merchant->amount               = (float) $amount;
        $merchant->in_out               = CryptoMerchantAccount::TRX_OUT;

        return $merchant->save();
    }

    /**
     * @param string $rpcLink
     * @param array $rpcCommand
     * @param int|null $amount
     * @param $purseFromReceive
     * @return bool
     */
    public function checkPaymentStatus(string $rpcLink, array $rpcCommand, ?int $amount, $purseFromReceive) : bool
    {
        $result = RpcClient::command($rpcLink, $rpcCommand);

        if (isset($result['result']) && is_null($result['result']) && $amount > 0 && $result['result'] == $amount) {
            $purseFromReceive->confirmations = 1;
            $purseFromReceive->save();
            return true;
        }

        return false;
    }

    function __destruct()
    {

    }
}
