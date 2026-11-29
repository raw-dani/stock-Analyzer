<?php

declare(strict_types=1);

use yii\db\Migration;

require_once __DIR__ . '/ForeignKeyAwareTrait.php';

/**
 * Tabel Fibonacci Learning Engine per kode saham dan timeframe:
 * - fib_learning_profile: Menyimpan profil setup Fibonacci terbaik (swing_lookback, entry_zone, tp_model, filter) & kepastian statistik
 * - fib_backtest_trial: Audit log riwayat pengujian backtest (manual, auto-learning, maupun batch CLI)
 */
class m261129_164000_create_fib_learning_tables extends Migration
{
    use ForeignKeyAwareTrait;

    public function safeUp(): void
    {
        $tableOptions = $this->db->getDriverName() === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        if ($this->db->getTableSchema('{{%fib_learning_profile}}', true) === null) {
            $this->createTable('{{%fib_learning_profile}}', [
                'id'                     => $this->primaryKey(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull()->defaultValue(24),
                'swing_lookback'         => $this->integer()->notNull()->defaultValue(60),
                'entry_zone'             => $this->string(24)->notNull()->defaultValue('golden'),
                'tp_model'               => $this->string(16)->notNull()->defaultValue('balanced'),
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
                'uniq-fib_profile-setup',
                '{{%fib_learning_profile}}',
                ['stock_id', 'timeframe', 'swing_lookback', 'entry_zone', 'tp_model', 'trend_filter', 'confirm_filter'],
                true
            );
            $this->createIndex('idx-fib_profile-stock-tf-best', '{{%fib_learning_profile}}', ['stock_id', 'timeframe', 'is_best']);
            $this->createIndex('idx-fib_profile-symbol-tf-score', '{{%fib_learning_profile}}', ['symbol', 'timeframe', 'composite_score']);
            try {
                $this->addFkCompat('fk-fib_profile-stock', '{{%fib_learning_profile}}', 'stock_id', '{{%stock}}', 'id');
            } catch (\Throwable $e) {
                // Tetap lanjut bila engine tabel induk di server tidak mendukung FK
            }
        }

        if ($this->db->getTableSchema('{{%fib_backtest_trial}}', true) === null) {
            $this->createTable('{{%fib_backtest_trial}}', [
                'id'                     => $this->primaryKey(),
                'profile_id'             => $this->integer()->notNull(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull(),
                'swing_lookback'         => $this->integer()->notNull(),
                'entry_zone'             => $this->string(24)->notNull(),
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

            $this->createIndex('idx-fib_trial-profile', '{{%fib_backtest_trial}}', ['profile_id', 'created_at']);
            $this->createIndex('idx-fib_trial-stock-tf', '{{%fib_backtest_trial}}', ['stock_id', 'timeframe', 'created_at']);
            try {
                $this->addFkCompat('fk-fib_trial-profile', '{{%fib_backtest_trial}}', 'profile_id', '{{%fib_learning_profile}}', 'id', 'CASCADE');
                $this->addFkCompat('fk-fib_trial-stock', '{{%fib_backtest_trial}}', 'stock_id', '{{%stock}}', 'id', 'CASCADE');
            } catch (\Throwable $e) {
                // Tetap lanjut bila engine tabel induk di server tidak mendukung FK
            }
        }
    }

    public function safeDown(): void
    {
        if ($this->db->getTableSchema('{{%fib_backtest_trial}}', true) !== null) {
            $this->dropTable('{{%fib_backtest_trial}}');
        }
        if ($this->db->getTableSchema('{{%fib_learning_profile}}', true) !== null) {
            $this->dropTable('{{%fib_learning_profile}}');
        }
    }
}
