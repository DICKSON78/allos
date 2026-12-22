<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $t) {
            $t->unsignedTinyInteger('pay_percent')->default(100);
            $t->unsignedTinyInteger('cycle_years')->default(1);
            $t->boolean('calendar_days')->default(false); // weekends and holidays count too
            $t->boolean('accrues')->default(false); // only a share in the year somebody starts
            $t->string('note')->nullable();
        });
        DB::table('leave_types')->where('paid', false)->update(['pay_percent' => 0]);
        Schema::table('leave_types', fn (Blueprint $t) => $t->dropColumn('paid'));
        Schema::table('leave_types', fn (Blueprint $t) => $t->renameColumn('days_per_year', 'days'));
    }

    public function down(): void
    {
        Schema::table('leave_types', fn (Blueprint $t) => $t->renameColumn('days', 'days_per_year'));
        Schema::table('leave_types', fn (Blueprint $t) => $t->boolean('paid')->default(true));
        DB::table('leave_types')->where('pay_percent', 0)->update(['paid' => false]);
        Schema::table('leave_types', fn (Blueprint $t) => $t->dropColumn(['pay_percent', 'cycle_years', 'calendar_days', 'accrues', 'note']));
    }
};
