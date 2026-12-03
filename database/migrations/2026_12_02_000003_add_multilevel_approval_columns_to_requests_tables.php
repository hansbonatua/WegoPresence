<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables that take part in the multi-level approval flow.
     *
     * @var array<int, string>
     */
    private array $tables = [
        'leave_requests',
        'sick_leaves',
        'permissions',
        'business_trips',
        'attendance_complaints',
    ];

    /**
     * Statuses each table already accepts, plus the new `revision` state.
     *
     * @var array<string, array<int, string>>
     */
    private array $statuses = [
        'leave_requests' => ['pending', 'approved', 'rejected', 'cancelled', 'revision'],
        'sick_leaves' => ['pending', 'approved', 'rejected', 'cancelled', 'revision'],
        'permissions' => ['pending', 'approved', 'rejected', 'cancelled', 'revision'],
        'business_trips' => ['pending', 'approved', 'rejected', 'revision'],
        'attendance_complaints' => ['pending', 'approved', 'rejected', 'revision'],
    ];

    /**
     * Add the current approval stage and allow the `revision` status
     * (returned to the requester) on every request table.
     */
    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('current_stage')->nullable()->after('status');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tables as $table) {
                $this->extendPostgresStatusConstraint($table);
            }
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach ($this->tables as $table) {
                Schema::table($table, function (Blueprint $table) {
                    $table->string('status')->default('pending')->change();
                });
            }
        }
    }

    /**
     * Extend the status column on PostgreSQL. Older Laravel versions
     * create a native enum type, newer versions use a CHECK constraint.
     * Tables whose status column has no CHECK constraint are skipped.
     */
    private function extendPostgresStatusConstraint(string $table): void
    {
        $enumTypeExists = DB::selectOne(
            'SELECT 1 FROM pg_type WHERE typname = ?',
            [$table.'_status'],
        ) !== null;

        if ($enumTypeExists) {
            DB::statement("ALTER TYPE {$table}_status ADD VALUE IF NOT EXISTS 'revision'");
        }

        $constraint = DB::selectOne(
            "SELECT conname FROM pg_constraint WHERE conrelid = CAST(? AS regclass) AND contype = 'c' AND pg_get_constraintdef(oid) ILIKE '%status%'",
            [$table],
        );

        if ($constraint === null) {
            return;
        }

        $allowed = implode(', ', array_map(
            fn (string $status): string => "'{$status}'::text",
            $this->statuses[$table],
        ));

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$constraint->conname}");
        DB::statement(
            "ALTER TABLE {$table} ADD CONSTRAINT {$constraint->conname} CHECK (status::text = ANY (ARRAY[{$allowed}]))",
        );
    }

    /**
     * Reverse the migrations.
     *
     * The widened status constraints are left in place so existing rows
     * with the `revision` status keep satisfying them.
     */
    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('current_stage');
            });
        }
    }
};
