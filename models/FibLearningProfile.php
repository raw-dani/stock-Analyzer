<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * ActiveRecord untuk tabel `fib_learning_profile` (memori setup Fibonacci terbaik per saham & timeframe).
 *
 * @property int $id
 * @property int $stock_id
 * @property string $symbol
 * @property int $timeframe
 * @property int $swing_lookback
 * @property string $entry_zone
 * @property string $tp_model
 * @property int $trend_filter
 * @property int $confirm_filter
 * @property int $backtest_count
 * @property int $unique_snapshots
 * @property int $unique_lookbacks
 * @property string|null $tested_meta
 * @property string|null $last_bar_date
 * @property int $last_lookback_bars
 * @property float $oos_win_rate
 * @property float $oos_profit_factor
 * @property float $oos_net_return
 * @property int $oos_trades
 * @property float $combined_win_rate
 * @property float $combined_profit_factor
 * @property float $combined_net_return
 * @property int $total_trades
 * @property float $avg_oos_net_return
 * @property float $avg_profit_factor
 * @property float $avg_win_rate
 * @property float $certainty_score
 * @property float $composite_score
 * @property int $is_best
 * @property int $last_tested_at
 * @property int $created_at
 * @property int $updated_at
 */
class FibLearningProfile extends ActiveRecord
{
    public const ZONE_GOLDEN   = 'golden';
    public const ZONE_BALANCED = 'balanced';
    public const ZONE_DEEP     = 'deep';
    public const ZONE_ALL_BULL = 'all_bull';

    public static function tableName(): string
    {
        return '{{%fib_learning_profile}}';
    }

    public function rules(): array
    {
        return [
            [['stock_id', 'symbol', 'timeframe', 'swing_lookback', 'entry_zone', 'tp_model', 'trend_filter', 'confirm_filter', 'last_tested_at', 'created_at', 'updated_at'], 'required'],
            [['stock_id', 'timeframe', 'swing_lookback', 'trend_filter', 'confirm_filter', 'backtest_count', 'unique_snapshots', 'unique_lookbacks', 'last_lookback_bars', 'oos_trades', 'total_trades', 'is_best', 'last_tested_at', 'created_at', 'updated_at'], 'integer'],
            [['oos_win_rate', 'oos_profit_factor', 'oos_net_return', 'combined_win_rate', 'combined_profit_factor', 'combined_net_return', 'avg_oos_net_return', 'avg_profit_factor', 'avg_win_rate', 'certainty_score', 'composite_score'], 'number'],
            [['tested_meta'], 'string'],
            [['symbol', 'tp_model'], 'string', 'max' => 16],
            [['entry_zone'], 'string', 'max' => 24],
            [['last_bar_date'], 'string', 'max' => 32],
        ];
    }

    public function getStock(): ActiveQuery
    {
        return $this->hasOne(Stock::class, ['id' => 'stock_id']);
    }

    /**
     * Label singkat setup Fibonacci, mis. `Fib(W=60, Golden)`
     */
    public function getSetupLabel(): string
    {
        $zoneShort = match ((string) $this->entry_zone) {
            self::ZONE_BALANCED => '38.2-61.8%',
            self::ZONE_DEEP => '61.8-78.6%',
            self::ZONE_ALL_BULL => 'All Bullish',
            default => 'Golden 50-61.8%',
        };
        return sprintf('Fib(W=%d, %s)', (int) $this->swing_lookback, $zoneShort);
    }

    public static function getEntryZoneLabels(): array
    {
        return [
            self::ZONE_GOLDEN   => 'Golden Pocket (50%-61.8% & Sweep)',
            self::ZONE_BALANCED => 'Balanced (38.2%-61.8% & Sweep)',
            self::ZONE_DEEP     => 'Deep Value (61.8%-78.6% & Sweep)',
            self::ZONE_ALL_BULL => 'All Bullish (38.2% - Breakout High)',
        ];
    }

    /**
     * Decode `tested_meta` menjadi struktur standar ['dates' => string[], 'lookbacks' => int[]].
     *
     * @return array{dates: string[], lookbacks: int[]}
     */
    public function getDecodedTestedMeta(): array
    {
        $decoded = !empty($this->tested_meta) ? json_decode((string) $this->tested_meta, true) : null;
        if (!is_array($decoded)) {
            return ['dates' => [], 'lookbacks' => []];
        }
        return [
            'dates' => array_values(array_map('strval', $decoded['dates'] ?? [])),
            'lookbacks' => array_values(array_map('intval', $decoded['lookbacks'] ?? [])),
        ];
    }
}
