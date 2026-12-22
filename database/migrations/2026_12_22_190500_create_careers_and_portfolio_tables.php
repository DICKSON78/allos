<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Job adverts. Laravel's queue already uses the name "jobs".
        Schema::create('vacancies', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->unique();
            $t->string('department')->nullable();
            $t->string('location');
            $t->string('type', 20);
            $t->string('summary', 300)->nullable();
            $t->longText('body');
            $t->date('closes_on')->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });

        // Finished work shown on the website, separate from internal projects.
        Schema::create('portfolio_projects', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->unique();
            $t->string('client')->nullable();
            $t->string('category')->nullable();
            $t->string('summary', 300);
            $t->longText('body')->nullable();
            $t->json('technologies');
            $t->string('url')->nullable();
            $t->string('image')->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_projects');
        Schema::dropIfExists('vacancies');
    }
};
