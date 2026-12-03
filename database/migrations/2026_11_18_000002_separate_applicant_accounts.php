<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $applicationTables = ['student_applications', 'beneficiary_applications', 'livelihood_applications'];

    public function up(): void
    {
        if (! Schema::hasTable('applicant_accounts')) {
            Schema::create('applicant_accounts', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->rememberToken();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('audit_logs', 'actor_name')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->string('actor_name', 120)->nullable()->after('user_id');
            });
        }

        $applicants = DB::table('user_accounts')->where('role', 'applicant')->get();
        foreach ($applicants as $applicant) {
            DB::table('applicant_accounts')->updateOrInsert(['id' => $applicant->id], [
                'id' => $applicant->id,
                'name' => $applicant->name,
                'email' => $applicant->email,
                'email_verified_at' => $applicant->email_verified_at,
                'password' => $applicant->password,
                'remember_token' => $applicant->remember_token,
                'is_active' => $applicant->is_active,
                'created_at' => $applicant->created_at,
                'updated_at' => $applicant->updated_at,
            ]);
        }

        foreach ($applicants as $applicant) {
            DB::table('audit_logs')->where('user_id', $applicant->id)->update([
                'actor_name' => $applicant->name,
                'user_id' => null,
            ]);
        }

        foreach ($this->applicationTables as $tableName) {
            if (! Schema::hasColumn($tableName, 'legacy_system_account_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedBigInteger('legacy_system_account_id')->nullable()->after('user_id');
                });
            }
            $foreignKeys = $this->userIdForeignKeys($tableName);
            foreach ($foreignKeys as $foreignKey) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                    $table->dropForeign(is_array($foreignKey) ? $foreignKey : $foreignKey->CONSTRAINT_NAME);
                });
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->change();
            });

            $systemOwnedRows = DB::table($tableName)->whereNotNull('user_id')
                ->whereNotIn('user_id', DB::table('applicant_accounts')->select('id'))
                ->get(['id', 'user_id']);
            foreach ($systemOwnedRows as $row) {
                DB::table($tableName)->where('id', $row->id)->update([
                    'legacy_system_account_id' => $row->user_id,
                    'user_id' => null,
                ]);
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('user_id')->references('id')->on('applicant_accounts')->nullOnDelete();
            });
        }

        DB::table('user_accounts')->where('role', 'applicant')->delete();
    }

    public function down(): void
    {
        foreach ($this->applicationTables as $tableName) {
            $foreignKeys = $this->userIdForeignKeys($tableName);
            foreach ($foreignKeys as $foreignKey) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                    $table->dropForeign(is_array($foreignKey) ? $foreignKey : $foreignKey->CONSTRAINT_NAME);
                });
            }
        }

        foreach (DB::table('applicant_accounts')->orderBy('id')->get() as $applicant) {
            DB::table('user_accounts')->insert([
                'id' => $applicant->id,
                'name' => $applicant->name,
                'email' => $applicant->email,
                'email_verified_at' => $applicant->email_verified_at,
                'password' => $applicant->password,
                'remember_token' => $applicant->remember_token,
                'created_at' => $applicant->created_at,
                'updated_at' => $applicant->updated_at,
                'role' => 'applicant',
                'is_active' => $applicant->is_active,
            ]);
        }

        foreach ($this->applicationTables as $tableName) {
            DB::table($tableName)->whereNotNull('legacy_system_account_id')->update([
                'user_id' => DB::raw('legacy_system_account_id'),
            ]);
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('legacy_system_account_id');
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
            });
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreign('user_id')->references('id')->on('user_accounts')->restrictOnDelete();
            });
        }

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropColumn('actor_name');
        });
        Schema::dropIfExists('applicant_accounts');
    }

    private function userIdForeignKeys(string $tableName): array
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return collect(DB::select("PRAGMA foreign_key_list('{$tableName}')"))
                ->filter(fn (object $foreignKey): bool => $foreignKey->from === 'user_id')
                ->map(fn (): array => ['user_id'])
                ->values()
                ->all();
        }

        return DB::select(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'user_id' AND REFERENCED_TABLE_NAME IS NOT NULL",
            [$tableName],
        );
    }
};
