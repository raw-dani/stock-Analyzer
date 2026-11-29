<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Audit trail tiap eksekusi backtest RSI (manual maupun auto-learning).
 *
 * @property int $id
 * @property int $profile_id
 * @property int $stock_id
 * @property string $symbol
 * @property int $timeframe
 * @property int $rsi_period
 * @property string $tp_model
 * @property int $trend_filter
 * @property int $candle_confirm
 * @property int $lookback_candles
 * @property int $bars_loaded
 * @property string|null $last_bar_date
 * @property string $source
 * @property float $is_win_rate
 * @property float $oos_win_rate
 * @property float $oos_profit_factor
 * @property float $oos_net_return
 * @property int $oos_trades
 * @property float $combined_win_rate
 * @property float $combined_profit_factor
 * @property float $combined_net_return
 * @property int $total_trades
 * @property int $created_at
 *
 * @property-read RsiLearningProfile $profile
 */
class RsiBacktestTrial extends ActiveRecord
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_LEARNING = 'learning';
    public const SOURCE_BATCH = 'batch';

    public static function tableName(): string
    {
        return '{{%rsi_backtest_trial}}';
    }

    public function rules(): array
    {
        return [
            [['profile_id', 'stock_id', 'symbol', 'timeframe', 'rsi_period', 'tp_model', 'created_at'], 'required'],
            [[
                'profile_id', 'stock_id', 'timeframe', 'rsi_period', 'trend_filter',
                'candle_confirm', 'lookback_candles', 'bars_loaded', 'oos_trades',
                'total_trades', 'created_at',
            ], 'integer'],
            [[
                'is_win_rate', 'oos_win_rate', 'oos_profit_factor', 'oos_net_return',
                'combined_win_rate', 'combined_profit_factor', 'combined_net_return',
            ], 'number'],
            [['symbol', 'tp_model', 'source'], 'string', 'max' => 16],
            [['last_bar_date'], 'string', 'max' => 32],
        ];
    }

    public function getProfile(): ActiveQuery
    {
        return $this->hasOne(RsiLearningProfile::class, ['id' => 'profile_id']);
    }
}
