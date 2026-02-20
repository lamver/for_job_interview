	<?php
 
namespace App\Services\Referral;
 
use App\Models\Deposit;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
 
class ReferralProgram
{
    const REFERRAL_COMMISSION = 30; // Процент от вывода средств рефералами
    const REFERRAL_BONUS_FOR_FIRST_DEPOSIT_PERCENT = 100; // Бонус за первый депозит реферала
    const MIN_AMOUNT_FOR_WITHDRAWAL = 10000;
    const WITHDRAWAL_CARD = false;
    const WITHDRAWAL_BANK_RU = true;
 
    /**
     * Получение статистики по рефералам текущего пользователя.
     *
     * @return array Массив со статистикой по рефералам.
     */
    public static function getReferralCurrentUser(): array
    {
        if (!Auth::check()) {
            return [];
        }
 
        $userId = Auth::id();
 
        return User::query()
            ->select(
                'users.id',
                DB::raw('ABS(SUM(transactions.amount)) / 100 as withdraw'),
                DB::raw('((ABS(SUM(transactions.amount)) / 100) * '.self::REFERRAL_COMMISSION.') / 100 as commission')
            )
            ->leftJoin('transactions', 'transactions.payable_id', '=', 'users.id')
            ->where('users.ref_uid', $userId)
            ->where('transactions.type', 'withdraw')
            ->groupBy('users.id')
            ->get()
            ->toArray();
    }
 
    /**
     * Получение вознаграждений для текущего пользователя (с пагинацией).
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator Пагинированный результат.
     */
    public static function getRewardCurrentUser(): \Illuminate\Pagination\LengthAwarePaginator
    {
        if (!Auth::check()) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10); // Возвращаем пустую пагинацию
        }
 
        $userId = Auth::id();
 
        return User::query()
            ->select(
                'users.id',
                DB::raw('ABS(SUM(transactions.amount)) / 100 as withdraw'),
                DB::raw('((ABS(SUM(transactions.amount)) / 100) * '.self::REFERRAL_COMMISSION.') / 100 as commission')
            )
            ->leftJoin('transactions', 'transactions.payable_id', '=', 'users.id')
            ->where('users.ref_uid', $userId)
            ->where('transactions.type', 'withdraw')
            ->groupBy('users.id')
            ->cursorPaginate(20);
    }
 
    /**
     * Получение баланса реферальной программы для пользователя.
     *
     * @param int|null $userId ID пользователя (по умолчанию текущий авторизованный).
     * @return float Баланс в формате float.
     */
    public static function getReferralBalance(?int $userId = null): float
    {
        $userId = $userId ?? Auth::id();
        $wallet = User::getReferralWallet($userId);
 
        if (!$wallet) {
            return 0.0;
        }
 
        $cacheKey = 'refresh_balance_referral_' . $userId;
        if (!Cache::has($cacheKey)) {
            Cache::put($cacheKey, true, 86400); // 24 часа
            $wallet->refreshBalance();
        }
 
        return (float)($wallet->balance / 100);
    }
 
    /**
     * Начисление бонуса за первый депозит реферала.
     *
     * @param int|null $userId ID пользователя (реферала).
     */
    public static function addDepIfFirstDep(?int $userId = null): void
    {
        if (is_null($userId)) {
            return;
        }
 
        $firstDeposit = Deposit::query()
            ->where(['uid' => $userId, 'status' => Deposit::STATUS_PAY_SUCCESS])
            ->first();
 
        if (!$firstDeposit) {
            return;
        }
 
        $user = User::find($userId);
        if (!$user || empty($user->ref_uid)) {
            return;
        }
 
        $amount = ($firstDeposit->amount_wait / 100) * self::REFERRAL_BONUS_FOR_FIRST_DEPOSIT_PERCENT / 100;
        $user->depositFloat($amount, ['title' => 'welcome_bonus_dep_' . self::REFERRAL_BONUS_FOR_FIRST_DEPOSIT_PERCENT . '_ref']);
    }
 
    /**
     * Проверка, является ли пользователь рефералом и сделал ли он свой первый депозит.
     *
     * @return bool
     */
    public static function isUserRefAndFirstDep(): bool
    {
        $user = Auth::user();
        if (!$user || empty($user->ref_uid)) {
            return false;
        }
 
        return !Deposit::query()
            ->where([
                'uid' => $user->id,
                'status' => Deposit::STATUS_PAY_SUCCESS,
            ])->exists();
    }
 
    /**
     * Получение статистики по рефералам за определенный период.
     *
     * @param int $days Период в днях.
     * @param int $limit Максимальное количество записей.
     * @param bool $cache Использовать кеширование.
     * @return \Illuminate\Support\Collection|mixed
     */
    public static function getReferralStatBy(int $days = 30, int $limit = 10, bool $cache = true)
    {
        $cacheKey = "referralsStat_{$days}_{$limit}";
 
        if ($cache && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }
 
        $result = DB::table('transactions')
            ->join('users', 'users.id', '=', 'transactions.payable_id')
            ->select(
                'users.id as uid',
                'users.name',
                DB::raw('SUM(transactions.amount) / 100 AS total_amount'), // Преобразование в удобный формат
                DB::raw('COUNT(DISTINCT transactions.meta) AS total_payable_id'),
                DB::raw('(SELECT COUNT(*) FROM users WHERE ref_uid = users.id) AS total_ref_uid'),
                DB::raw('(SELECT COUNT(*) FROM users WHERE ref_uid = users.id AND users.created_at >= DATE_SUB(CURDATE(), INTERVAL ' . $days . ' DAY)) AS total_ref_uid_period')
            )
            ->where('transactions.created_at', '>=', DB::raw("DATE_SUB(CURDATE(), INTERVAL {$days} DAY)"))
            ->where('transactions.meta', 'LIKE', '%commission_from_ref%')
            ->groupBy('transactions.payable_id')
            ->orderByDesc('total_amount')
            ->limit($limit)
            ->get();
 
        if ($cache) {
            Cache::put($cacheKey, $result, 3600); // Кэшируем на 1 час
        }
 
        return $result;
    }
}