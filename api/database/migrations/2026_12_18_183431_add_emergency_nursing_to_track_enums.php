<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Same situation as add_tip_to_study_materials_type_enum — `track` is a real
 * ENUM/CHECK-constrained column on both `subjects` and `users`, not just a
 * PHP-level Track::class validation rule, so adding the EmergencyNursing
 * case has to widen both columns too or an insert/update fails at the
 * database layer. `subjects_track_check`/`users_track_check` are Postgres's
 * own auto-generated names for each column's original inline CHECK
 * (confirmed via pg_constraint), not names this app chose.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('alter table subjects drop constraint subjects_track_check');
            DB::statement("alter table subjects add constraint subjects_track_check check (track in ('nursing', 'midwifery', 'emergency_nursing'))");
            DB::statement('alter table users drop constraint users_track_check');
            DB::statement("alter table users add constraint users_track_check check (track in ('nursing', 'midwifery', 'emergency_nursing'))");
        } else {
            Schema::table('subjects', function (Blueprint $table) {
                $table->enum('track', ['nursing', 'midwifery', 'emergency_nursing'])->change();
            });
            Schema::table('users', function (Blueprint $table) {
                $table->enum('track', ['nursing', 'midwifery', 'emergency_nursing'])->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('alter table subjects drop constraint subjects_track_check');
            DB::statement("alter table subjects add constraint subjects_track_check check (track in ('nursing', 'midwifery'))");
            DB::statement('alter table users drop constraint users_track_check');
            DB::statement("alter table users add constraint users_track_check check (track in ('nursing', 'midwifery'))");
        } else {
            Schema::table('subjects', function (Blueprint $table) {
                $table->enum('track', ['nursing', 'midwifery'])->change();
            });
            Schema::table('users', function (Blueprint $table) {
                $table->enum('track', ['nursing', 'midwifery'])->nullable()->change();
            });
        }
    }
};
