<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Projects are shown in the Allos colours.
        Schema::table('portfolio_projects', fn (Blueprint $t) => $t->dropColumn('color'));
    }

    public function down(): void
    {
        Schema::table('portfolio_projects', fn (Blueprint $t) => $t->string('color', 7)->default('#2c3892')->after('services'));
    }
};
