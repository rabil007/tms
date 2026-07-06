<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('schedule_crew_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('crew_contact', 20);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['schedule_id', 'sort_order']);
        });

        if (Schema::hasColumn('schedules', 'crew_name')) {
            DB::table('schedules')
                ->orderBy('id')
                ->each(function (object $schedule): void {
                    DB::table('schedule_crew_members')->insert([
                        'schedule_id' => $schedule->id,
                        'name' => $schedule->crew_name,
                        'crew_contact' => $schedule->crew_contact,
                        'sort_order' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });

            Schema::table('schedules', function (Blueprint $table) {
                $table->dropIndex(['crew_name']);
                $table->dropColumn(['crew_name', 'crew_contact']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->string('crew_name')->nullable()->after('id');
            $table->string('crew_contact', 20)->nullable()->after('crew_name');
        });

        DB::table('schedule_crew_members')
            ->orderBy('schedule_id')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('schedule_id')
            ->each(function ($members, $scheduleId): void {
                $first = $members->first();

                if ($first === null) {
                    return;
                }

                DB::table('schedules')
                    ->where('id', $scheduleId)
                    ->update([
                        'crew_name' => $first->name,
                        'crew_contact' => $first->crew_contact,
                    ]);
            });

        Schema::table('schedules', function (Blueprint $table) {
            $table->string('crew_name')->nullable(false)->change();
            $table->string('crew_contact', 20)->nullable(false)->change();
            $table->index('crew_name');
        });

        Schema::dropIfExists('schedule_crew_members');
    }
};
