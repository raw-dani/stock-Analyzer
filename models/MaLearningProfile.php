<?php

declare(strict_types=1);

namespace app\models;

use yii\behaviors\TimestampBehavior;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Profil pembelajaran parameter optimal Moving Average per (stock_id, timeframe).
 *
 * @property int $id
 * @property int $stock_id
 * @property string $symbol
 * @property int $timeframe
 * @property string $ma_type
 * @property int $fast_period
 * @property int $slow_period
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
 *
 * @property-read Stock $stock
 * @property-read MaBacktestTrial[] $trials
 */
class MaLearningProfile extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%ma_learning_profile}}';
    }

    public function behaviors(): array
    {
        return [
            TimestampBehavior::class,
        ];
    }

    public function rules(): array
    {
        return [
            [['stock_id', 'symbol', 'timeframe', 'ma_type', 'fast_period', 'slow_period', 'tp_model', 'last_tested_at'], 'required'],
            [[
                'stock_id', 'timeframe', 'fast_period', 'slow_period', 'trend_filter', 'confirm_filter',
                'backtest_count', 'unique_snapshots', 'unique_lookbacks', 'last_lookback_bars',
                'oos_trades', 'total_trades', 'is_best', 'last_tested_at',
            ], 'integer'],
            [[
                'oos_win_rate', 'oos_profit_factor', 'oos_net_return',
                'combined_win_rate', 'combined_profit_factor', 'combined_net_return',
                'avg_oos_net_return', 'avg_profit_factor', 'avg_win_rate',
                'certainty_score', 'composite_score',
            ], 'number'],
            [['tested_meta'], 'string'],
            [['ma_type'], 'string', 'max' => 8],
            [['symbol', 'tp_model'], 'string', 'max' => 16],
            [['last_bar_date'], 'string', 'max' => 32],
        ];
    }

    public function getStock(): ActiveQuery
    {
        return $this->hasOne(Stock::class, ['id' => 'stock_id']);
    }

    public function getTrials(): ActiveQuery
    {
        return $this->hasMany(MaBacktestTrial::class, ['profile_id' => 'id'])->orderBy(['created_at' => SORT_DESC]);
    }

    public function getPairKey(): string
    {
        return ((int) $this->fast_period) . '_' . ((int) $this->slow_period);
    }

    public function getSetupLabel(): string
    {
        return strtoupper((string) $this->ma_type) . ' ' . ((int) $this->fast_period) . '/' . ((int) $this->slow_period);
    }

    /**
     * Decode JSON tested_meta safely.
     *
     * @return array{dates: string[], lookbacks: int[]}
     */
    public function getDecodedTestedMeta(): array
    {
        $decoded = !empty($this->tested_meta) ? json_decode($this->tested_meta, true) : null;
        if (!is_array($decoded)) {
            return ['dates' => [], 'lookbacks' => []];
        }
        return [
            'dates' => array_values(array_filter((array) ($decoded['dates'] ?? []), 'is_string')),
            'lookbacks' => array_values(array_map('intval', (array) ($decoded['lookbacks'] ?? []))),
        ];
    }
}
