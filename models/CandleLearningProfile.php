<?php

declare(strict_types=1);

namespace app\models;

use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * ActiveRecord untuk tabel `candle_learning_profile` (memori setup Candlestick terbaik per saham & timeframe).
 *
 * @property int $id
 * @property int $stock_id
 * @property string $symbol
 * @property int $timeframe
 * @property string $pattern_group
 * @property int $min_score
 * @property string $tp_model
 * @property int $trend_filter
 * @property int $vol_confirm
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
class CandleLearningProfile extends ActiveRecord
{
    public const GROUP_REVERSAL        = 'reversal';
    public const GROUP_SHAKEOUT_ENGULF = 'shakeout_engulf';
    public const GROUP_MOMENTUM        = 'momentum';
    public const GROUP_ALL_BULL        = 'all_bull';

    public static function tableName(): string
    {
        return '{{%candle_learning_profile}}';
    }

    public function rules(): array
    {
        return [
            [['stock_id', 'symbol', 'timeframe', 'pattern_group', 'min_score', 'tp_model', 'trend_filter', 'vol_confirm', 'last_tested_at', 'created_at', 'updated_at'], 'required'],
            [['stock_id', 'timeframe', 'min_score', 'trend_filter', 'vol_confirm', 'backtest_count', 'unique_snapshots', 'unique_lookbacks', 'last_lookback_bars', 'oos_trades', 'total_trades', 'is_best', 'last_tested_at', 'created_at', 'updated_at'], 'integer'],
            [['oos_win_rate', 'oos_profit_factor', 'oos_net_return', 'combined_win_rate', 'combined_profit_factor', 'combined_net_return', 'avg_oos_net_return', 'avg_profit_factor', 'avg_win_rate', 'certainty_score', 'composite_score'], 'number'],
            [['tested_meta'], 'string'],
            [['symbol', 'tp_model'], 'string', 'max' => 16],
            [['pattern_group'], 'string', 'max' => 24],
            [['last_bar_date'], 'string', 'max' => 32],
        ];
    }

    public function getStock(): ActiveQuery
    {
        return $this->hasOne(Stock::class, ['id' => 'stock_id']);
    }

    /**
     * Label singkat setup Candlestick, mis. `Candle(All Bullish, S>=65)`
     */
    public function getSetupLabel(): string
    {
        $grp = match ((string) $this->pattern_group) {
            self::GROUP_REVERSAL        => 'Reversal',
            self::GROUP_SHAKEOUT_ENGULF => 'Sweep+Engulf',
            self::GROUP_MOMENTUM        => 'Momentum',
            default                     => 'All Bullish',
        };
        return sprintf('Candle(%s, S>=%d)', $grp, (int) $this->min_score);
    }

    public static function getPatternGroupLabels(): array
    {
        return [
            self::GROUP_ALL_BULL        => 'Semua Pola Bullish (Reversal + Breakout)',
            self::GROUP_REVERSAL        => 'Reversal (Hammer, Engulfing, Morning Star, Sweep)',
            self::GROUP_SHAKEOUT_ENGULF => 'Liquidity Sweep & Engulfing Fokus',
            self::GROUP_MOMENTUM        => 'Momentum (Marubozu, Engulfing, Morning Star)',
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
            'dates'     => array_values(array_map('strval', $decoded['dates'] ?? [])),
            'lookbacks' => array_values(array_map('intval', $decoded['lookbacks'] ?? [])),
        ];
    }
}
