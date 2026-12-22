<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolio_projects', function (Blueprint $t) {
            $t->json('services')->nullable()->after('technologies');
            $t->string('color', 7)->default('#2c3892')->after('services');
            $t->string('logo')->nullable()->after('image');
        });
    }

    public function down(): void
    {
        Schema::table('portfolio_projects', fn (Blueprint $t) => $t->dropColumn(['services', 'color', 'logo']));
    }
};
