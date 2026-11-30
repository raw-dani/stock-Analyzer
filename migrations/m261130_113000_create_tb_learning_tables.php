<?php

declare(strict_types=1);

use yii\db\Migration;

require_once __DIR__ . '/ForeignKeyAwareTrait.php';

/**
 * Tabel Triple Bottom Learning Engine per kode saham dan timeframe:
 * - tb_learning_profile: Menyimpan profil setup Triple Bottom / IHS terbaik & agregasi kepastian statistik
 * - tb_backtest_trial: Log riwayat eksekusi backtest (manual, learning, maupun batch CLI)
 */
class m261130_113000_create_tb_learning_tables extends Migration
{
    use ForeignKeyAwareTrait;

    public function safeUp(): void
    {
        $tableOptions = $this->db->getDriverName() === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        if ($this->db->getTableSchema('{{%tb_learning_profile}}', true) === null) {
            $this->createTable('{{%tb_learning_profile}}', [
                'id'                     => $this->primaryKey(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull()->defaultValue(0),
                'pattern_type'           => $this->string(32)->notNull()->defaultValue('ALL'),
                'tolerance_pct'          => $this->decimal(4, 1)->notNull()->defaultValue(3.0),
                'entry_mode'             => $this->string(16)->notNull()->defaultValue('breakout'),
                'tp_model'               => $this->string(16)->notNull()->defaultValue('measured'),
                'trend_filter'           => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'volume_filter'          => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'trailing_sl'            => $this->tinyInteger(1)->notNull()->defaultValue(1),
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
                'uniq-tb_profile-setup',
                '{{%tb_learning_profile}}',
                ['stock_id', 'timeframe', 'pattern_type', 'tolerance_pct', 'entry_mode', 'tp_model', 'trend_filter', 'volume_filter', 'trailing_sl'],
                true
            );
            $this->createIndex('idx-tb_profile-stock-tf-best', '{{%tb_learning_profile}}', ['stock_id', 'timeframe', 'is_best']);
            $this->createIndex('idx-tb_profile-symbol-tf-score', '{{%tb_learning_profile}}', ['symbol', 'timeframe', 'composite_score']);
            try {
                $this->addFkCompat('fk-tb_profile-stock', '{{%tb_learning_profile}}', 'stock_id', '{{%stock}}', 'id');
            } catch (\Throwable $e) {
                // Tetap lanjut bila engine tabel induk di server tidak mendukung FK
            }
        }

        if ($this->db->getTableSchema('{{%tb_backtest_trial}}', true) === null) {
            $this->createTable('{{%tb_backtest_trial}}', [
                'id'                     => $this->primaryKey(),
                'profile_id'             => $this->integer()->notNull(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull(),
                'pattern_type'           => $this->string(32)->notNull()->defaultValue('ALL'),
                'tolerance_pct'          => $this->decimal(4, 1)->notNull(),
                'entry_mode'             => $this->string(16)->notNull(),
                'tp_model'               => $this->string(16)->notNull(),
                'trend_filter'           => $this->tinyInteger(1)->notNull(),
                'volume_filter'          => $this->tinyInteger(1)->notNull(),
                'trailing_sl'            => $this->tinyInteger(1)->notNull(),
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

            $this->createIndex('idx-tb_trial-profile', '{{%tb_backtest_trial}}', ['profile_id', 'created_at']);
            $this->createIndex('idx-tb_trial-stock-tf', '{{%tb_backtest_trial}}', ['stock_id', 'timeframe', 'created_at']);
            try {
                $this->addFkCompat('fk-tb_trial-profile', '{{%tb_backtest_trial}}', 'profile_id', '{{%tb_learning_profile}}', 'id', 'CASCADE');
                $this->addFkCompat('fk-tb_trial-stock', '{{%tb_backtest_trial}}', 'stock_id', '{{%stock}}', 'id', 'CASCADE');
            } catch (\Throwable $e) {
                // Tetap lanjut bila engine tabel induk di server tidak mendukung FK
            }
        }
    }

    public function safeDown(): void
    {
        if ($this->db->getTableSchema('{{%tb_backtest_trial}}', true) !== null) {
            $this->dropTable('{{%tb_backtest_trial}}');
        }
        if ($this->db->getTableSchema('{{%tb_learning_profile}}', true) !== null) {
            $this->dropTable('{{%tb_learning_profile}}');
        }
    }
}
