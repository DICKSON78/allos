<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_blocks', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10); // address, account or device
            $t->string('value'); // an address, an email, or a known device with its person
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->boolean('automatic')->default(true);
            $t->unsignedInteger('tries')->default(0);
            $t->unsignedInteger('refused')->default(0); // how often it was tried again while blocked
            $t->string('ip', 45)->nullable();
            $t->string('reason')->nullable();
            $t->dateTime('until')->nullable(); // empty: until somebody removes it
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('lifted_at')->nullable();
            $t->dateTime('created_at')->index();
            $t->index(['kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_blocks');
    }
};
