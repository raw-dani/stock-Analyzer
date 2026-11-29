<?php

declare(strict_types=1);

use yii\db\Migration;

require_once __DIR__ . '/ForeignKeyAwareTrait.php';

/**
 * Tabel Accumulation & Volume Scanner Learning Engine per kode saham dan timeframe:
 * - acc_learning_profile: Menyimpan profil optimal (rvol_thresh, cmf_thresh, persistence_days, tp_model, trend_filter) & kepastian statistik
 * - acc_backtest_trial: Audit log riwayat pengujian backtest (manual, learning, maupun CLI)
 */
class m261129_175000_create_acc_learning_tables extends Migration
{
    use ForeignKeyAwareTrait;

    public function safeUp(): void
    {
        $tableOptions = $this->db->getDriverName() === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        if ($this->db->getTableSchema('{{%acc_learning_profile}}', true) === null) {
            $this->createTable('{{%acc_learning_profile}}', [
                'id'                     => $this->primaryKey(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull()->defaultValue(24),
                'rvol_thresh'            => $this->decimal(4, 2)->notNull()->defaultValue(1.50),
                'cmf_thresh'             => $this->decimal(4, 2)->notNull()->defaultValue(0.05),
                'persistence_days'       => $this->integer()->notNull()->defaultValue(2),
                'tp_model'               => $this->string(16)->notNull()->defaultValue('balanced'),
                'trend_filter'           => $this->tinyInteger(1)->notNull()->defaultValue(1),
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
                'uniq-acc_profile-setup',
                '{{%acc_learning_profile}}',
                ['stock_id', 'timeframe', 'rvol_thresh', 'cmf_thresh', 'persistence_days', 'tp_model', 'trend_filter'],
                true
            );
            $this->createIndex('idx-acc_profile-stock-tf-best', '{{%acc_learning_profile}}', ['stock_id', 'timeframe', 'is_best']);
            $this->createIndex('idx-acc_profile-symbol-tf-score', '{{%acc_learning_profile}}', ['symbol', 'timeframe', 'composite_score']);
            try {
                $this->addFkCompat('fk-acc_profile-stock', '{{%acc_learning_profile}}', 'stock_id', '{{%stock}}', 'id');
            } catch (\Throwable $e) {
                // Abaikan bila engine induk tidak mendukung FK
            }
        }

        if ($this->db->getTableSchema('{{%acc_backtest_trial}}', true) === null) {
            $this->createTable('{{%acc_backtest_trial}}', [
                'id'                     => $this->primaryKey(),
                'profile_id'             => $this->integer()->notNull(),
                'stock_id'               => $this->integer()->notNull(),
                'symbol'                 => $this->string(16)->notNull(),
                'timeframe'              => $this->integer()->notNull(),
                'rvol_thresh'            => $this->decimal(4, 2)->notNull(),
                'cmf_thresh'             => $this->decimal(4, 2)->notNull(),
                'persistence_days'       => $this->integer()->notNull(),
                'tp_model'               => $this->string(16)->notNull(),
                'trend_filter'           => $this->tinyInteger(1)->notNull(),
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

            $this->createIndex('idx-acc_trial-profile', '{{%acc_backtest_trial}}', ['profile_id', 'created_at']);
            $this->createIndex('idx-acc_trial-stock-tf', '{{%acc_backtest_trial}}', ['stock_id', 'timeframe', 'created_at']);
            try {
                $this->addFkCompat('fk-acc_trial-profile', '{{%acc_backtest_trial}}', 'profile_id', '{{%acc_learning_profile}}', 'id', 'CASCADE');
                $this->addFkCompat('fk-acc_trial-stock', '{{%acc_backtest_trial}}', 'stock_id', '{{%stock}}', 'id', 'CASCADE');
            } catch (\Throwable $e) {
                // Abaikan bila engine induk tidak mendukung FK
            }
        }
    }

    public function safeDown(): void
    {
        if ($this->db->getTableSchema('{{%acc_backtest_trial}}', true) !== null) {
            $this->dropTable('{{%acc_backtest_trial}}');
        }
        if ($this->db->getTableSchema('{{%acc_learning_profile}}', true) !== null) {
            $this->dropTable('{{%acc_learning_profile}}');
        }
    }
}
