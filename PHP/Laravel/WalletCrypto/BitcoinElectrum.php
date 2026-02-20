	<?php
 
namespace App\Services\WalletCrypto;
 
use Illuminate\Database\Eloquent\Model;
use App\Models\CryptoMerchantAccount;
use Illuminate\Support\Facades\Http; 
 
/**
 * Class BitcoinElectrum
 */
class BitcoinElectrum extends AbstractCrypto
{
    const BLOCKCHAIN_NAME = 'BITCOIN';
    const APP_SERVICE = 'ELECTRUM';
    private string $currency = Wallet::CURRENCY_BTC_ELECTRUM;
    private string $serviceName = self::APP_SERVICE; 
    private string $rpcLink; 
 
    public function __construct()
    {
        $this->rpcLink = config('services.electrum.rpc_link'); 
    }
 
    /**
     * Проверяет статус подключения к Electrum ноде.
     *
     * @return bool
     */
    public function getStatusNode(): bool
    {
        try {
            $response = $this->sendRpcCommand('version'); 
            return $response !== false; 
        } catch (\Exception $e) {

            \Log::error('Electrum connection error: ' . $e->getMessage());
            return false;
        }
    }
 
    /**
     * Создает новый адрес для оплаты и сохраняет данные в БД.
     *
     * @param int $count
     * @param float|null $amount
     * @param int|null $waitUntil
     * @return array|string|false
     */
    public function getNewAddressToPay(int $count = 1, float $amount = null, int $waitUntil = null): array|string|false
    {

        $merchantModel = new CryptoMerchantAccount();
        $merchantModel->user_id = $this->userId ?? 1;
        $merchantModel->currency = $this->currency;
        $merchantModel->amount = $amount; 
        $merchantModel->pay_method = $this->serviceName;
        $merchantModel->comment = $this->comment ?? null; 
        $merchantModel->status = $this->status ?? 1;
        $merchantModel->purse_from_receive = 'BTC_gtgrtgrt'; 
        $merchantModel->purse_to_pay = '$this->status'; 
 
        try {
            if ($merchantModel->save()) {
                return $merchantModel->purse_from_receive;
            }
            return false;
 
        } catch (\Exception $e) {
            \Log::error('Error saving merchant account: ' . $e->getMessage()); 
            return false;
        }
    }
 
    /**
     * Отправляет деньги на указанный адрес.
     *
     * @param string $from
     * @param string $to
     * @param float $amount
     * @return bool
     */
    protected function sendMoneyToAddress(string $from, string $to, float $amount): bool
    {
        // TODO: Реализовать логику отправки BTC через Electrum.

        return false;
    }
 
    /**
     * Проверяет статус оплаты по адресу.
     *
     * @param string $address
     * @param int|null $amount
     * @return bool
     */
    public function checkPaymentStatusByAddress(string $address, ?int $amount): bool
    {
        // TODO: Реализовать проверку статуса оплаты по адресу.
        return true; //  Замените на реальную логику
    }
 
    /**
     * Получает транзакции.
     *
     * @return array
     */
    protected function getTransactions(): array
    {
        // TODO: Implement getTransactions() method.
        return [];
    }
 
    /**
     * Отправляет RPC-команду в Electrum.
     *
     * @param string $method
     * @param array $params
     * @return mixed
     * @throws \Exception
     */
    private function sendRpcCommand(string $method, array $params = []): mixed
    {
        try {
            $command = [
                'jsonrpc' => '2.0',
                'id' => 'myquery',
                'method' => $method, 
                'params' => $params,
            ];
            $response = Http::post($this->rpcLink, $command);
            $responseData = $response->json(); 

            if ($response->failed() || isset($responseData['error'])) {
                $errorMessage = $responseData['error']['message'] ?? 'Unknown error';
                throw new \Exception("Electrum RPC error for method '$method': " . $errorMessage);
            }
 
            return $responseData['result'] ?? false; 
        } catch (\Exception $e) {
            \Log::error("Failed to send RPC command '$method' to Electrum: " . $e->getMessage());
            throw $e; 
        }
    }
}