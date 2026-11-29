<?php

declare(strict_types=1);

use yii\db\Migration;

require_once __DIR__ . '/ForeignKeyAwareTrait.php';

/**
 * Tabel Bollinger Bands Learning Engine per kode saham dan timeframe:
 * - bb_learning_profile: Profil konfigurasi Bollinger terbaik (Period, StdDev Multiplier, TP Model, Filter) & kepastian statistik
 * - bb_backtest_trial: Log riwayat eksekusi backtest (manual, learning, maupun batch CLI)
 */
class m261129_123000_create_bb_learning_tables extends Migration
{
    use ForeignKeyAwareTrait;

    public function safeUp(): void
    {
        $tableOptions = $this->db->getDriverName() === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        if ($this->db->getTableSchema('{{%bb_learning_profile}}', true) === null) {
            $this->createTable('{{%bb_learning_profile}}', [
                'id'                     => $this->primaryKey(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull()->defaultValue(24),
                'bb_period'              => $this->integer()->notNull()->defaultValue(20),
                'bb_multiplier'          => $this->decimal(4, 2)->notNull()->defaultValue(2.00),
                'tp_model'               => $this->string(16)->notNull()->defaultValue('standard'),
                'trend_filter'           => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'confirm_filter'         => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'backtest_count'         => $this->integer()->notNull()->defaultValue(0),
                'unique_snapshots'       => $this->integer()->notNull()->defaultValue(0),
                'unique_lookbacks'       => $this->integer()->notNull()->defaultValue(0),
                'tested_meta'            => $this->text()->null(),
                'last_bar_date'          => $this->string(32)->null(),
                'last_lookback_bars'     => $this->integer()->notNull()->defaultValue(300),
                'oos_win_rate'           => $this->decimal(6, 2)->notNull()->defaultValue(0),
                'oos_profit_factor'      => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'oos_net_return'         => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'oos_trades'             => $this->integer()->notNull()->defaultValue(0),
                'combined_win_rate'      => $this->decimal(6, 2)->notNull()->defaultValue(0),
                'combined_profit_factor' => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'combined_net_return'    => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'total_trades'           => $this->integer()->notNull()->defaultValue(0),
                'avg_oos_net_return'     => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'avg_profit_factor'      => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'avg_win_rate'           => $this->decimal(6, 2)->notNull()->defaultValue(0),
                'certainty_score'        => $this->decimal(5, 2)->notNull()->defaultValue(0),
                'composite_score'        => $this->decimal(10, 4)->notNull()->defaultValue(0),
                'is_best'                => $this->tinyInteger(1)->notNull()->defaultValue(0),
                'last_tested_at'         => $this->integer()->notNull(),
                'created_at'             => $this->integer()->notNull(),
                'updated_at'             => $this->integer()->notNull(),
            ], $tableOptions);

            $this->createIndex(
                'uniq-bb_profile-setup',
                '{{%bb_learning_profile}}',
                ['stock_id', 'timeframe', 'bb_period', 'bb_multiplier', 'tp_model', 'trend_filter', 'confirm_filter'],
                true
            );
            $this->createIndex('idx-bb_profile-stock-tf-best', '{{%bb_learning_profile}}', ['stock_id', 'timeframe', 'is_best']);
            $this->createIndex('idx-bb_profile-symbol-tf-score', '{{%bb_learning_profile}}', ['symbol', 'timeframe', 'composite_score']);
            try {
                $this->addFkCompat('fk-bb_profile-stock', '{{%bb_learning_profile}}', 'stock_id', '{{%stock}}', 'id');
            } catch (\Throwable $e) {
                // Tetap lanjut bila engine tabel induk di server tidak mendukung FK
            }
        }

        if ($this->db->getTableSchema('{{%bb_backtest_trial}}', true) === null) {
            $this->createTable('{{%bb_backtest_trial}}', [
                'id'                     => $this->primaryKey(),
                'profile_id'             => $this->integer()->notNull(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull(),
                'bb_period'              => $this->integer()->notNull(),
                'bb_multiplier'          => $this->decimal(4, 2)->notNull(),
                'tp_model'               => $this->string(16)->notNull(),
                'trend_filter'           => $this->tinyInteger(1)->notNull(),
                'confirm_filter'         => $this->tinyInteger(1)->notNull(),
                'lookback_candles'       => $this->integer()->notNull(),
                'bars_loaded'            => $this->integer()->notNull(),
                'last_bar_date'          => $this->string(32)->null(),
                'source'                 => $this->string(16)->notNull()->defaultValue('manual'),
                'is_win_rate'            => $this->decimal(6, 2)->notNull()->defaultValue(0),
                'oos_win_rate'           => $this->decimal(6, 2)->notNull()->defaultValue(0),
                'oos_profit_factor'      => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'oos_net_return'         => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'oos_trades'             => $this->integer()->notNull()->defaultValue(0),
                'combined_win_rate'      => $this->decimal(6, 2)->notNull()->defaultValue(0),
                'combined_profit_factor' => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'combined_net_return'    => $this->decimal(8, 2)->notNull()->defaultValue(0),
                'total_trades'           => $this->integer()->notNull()->defaultValue(0),
                'created_at'             => $this->integer()->notNull(),
            ], $tableOptions);

            $this->createIndex('idx-bb_trial-profile', '{{%bb_backtest_trial}}', ['profile_id', 'created_at']);
            $this->createIndex('idx-bb_trial-stock-tf', '{{%bb_backtest_trial}}', ['stock_id', 'timeframe', 'created_at']);
            try {
                $this->addFkCompat('fk-bb_trial-profile', '{{%bb_backtest_trial}}', 'profile_id', '{{%bb_learning_profile}}', 'id', 'CASCADE');
                $this->addFkCompat('fk-bb_trial-stock', '{{%bb_backtest_trial}}', 'stock_id', '{{%stock}}', 'id', 'CASCADE');
            } catch (\Throwable $e) {
                // Tetap lanjut bila engine tabel induk di server tidak mendukung FK
            }
        }
    }

    public function safeDown(): void
    {
        if ($this->db->getTableSchema('{{%bb_backtest_trial}}', true) !== null) {
            $this->dropTable('{{%bb_backtest_trial}}');
        }
        if ($this->db->getTableSchema('{{%bb_learning_profile}}', true) !== null) {
            $this->dropTable('{{%bb_learning_profile}}');
        }
    }
}
