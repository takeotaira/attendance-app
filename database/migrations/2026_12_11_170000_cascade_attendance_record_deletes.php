<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** MySQLの既存外部キーを連鎖削除に変更する。 */
    public function up(): void
    {
        $this->changeDeleteRule('CASCADE');
    }

    /** 既存の削除制限に戻す。 */
    public function down(): void
    {
        $this->changeDeleteRule('RESTRICT');
    }

    private function changeDeleteRule(string $rule): void
    {
        $connection = DB::connection();

        // 一時SQLite DBはレポート集計の検証に使用する。
        if ($connection->getDriverName() === 'sqlite') {
            return;
        }

        foreach (['breaks', 'attendance_correction_requests'] as $tableName) {
            $foreignKey = $tableName . '_attendance_record_id_foreign';

            $existing = $connection->table('information_schema.REFERENTIAL_CONSTRAINTS')
                ->where('CONSTRAINT_SCHEMA', $connection->getDatabaseName())
                ->where('TABLE_NAME', $tableName)
                ->where('CONSTRAINT_NAME', $foreignKey)
                ->first(['DELETE_RULE']);

            if ($existing?->DELETE_RULE === $rule) {
                continue;
            }

            if ($existing !== null) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                    $table->dropForeign($foreignKey);
                });
            }

            Schema::table($tableName, function (Blueprint $table) use ($foreignKey, $rule): void {
                $table->foreign('attendance_record_id', $foreignKey)
                    ->references('id')
                    ->on('attendance_records')
                    ->onDelete($rule);
            });
        }
    }
};
