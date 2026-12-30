<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 20);
            $t->mediumText('body');
            $t->boolean('reviewed')->default(false); // a lawyer has read it
            $t->timestamps();
        });

        Schema::create('contracts', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('renewed_from_id')->nullable()->constrained('contracts')->nullOnDelete();
            $t->foreignId('recurring_invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // hears about renewals
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who prepared it
            $t->string('type', 20);
            $t->string('title');
            $t->mediumText('body')->nullable();
            // The text with the names and amounts filled in, fixed when approval was asked for.
            $t->mediumText('final_body')->nullable();
            $t->boolean('on_paper')->default(false); // signed outside the office, the scan is attached
            $t->char('currency', 3);
            $t->unsignedBigInteger('value')->default(0);
            $t->date('starts_on');
            $t->date('ends_on')->nullable()->index();
            $t->unsignedSmallInteger('notice_days')->default(30);
            $t->string('renewal', 20)->default('manual');
            $t->unsignedSmallInteger('renewal_months')->nullable();
            // The last reminder that went out for this end: 90, 30 or 7 days.
            $t->unsignedSmallInteger('reminded')->nullable();
            $t->unsignedInteger('included_minutes')->default(0); // support in each month
            $t->boolean('carry_over')->default(false);
            $t->unsignedBigInteger('extra_rate')->default(0); // for each hour above that
            $t->string('status', 20)->default('draft')->index();
            $t->string('token', 64)->unique();
            $t->date('answer_by')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('viewed_at')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->string('decided_name')->nullable();
            $t->string('decided_position')->nullable();
            $t->string('decided_ip', 45)->nullable();
            $t->string('decision_note', 1000)->nullable();
            $t->json('strokes')->nullable();
            $t->dateTime('terminated_at')->nullable();
            $t->string('end_reason', 1000)->nullable();
            $t->timestamps();
        });

        $now = now();
        DB::table('contract_templates')->insert(array_map(fn ($c) => [...$c, 'created_at' => $now, 'updated_at' => $now], require database_path('data/contract_templates.php')));

        if (Role::exists()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Permission::findOrCreate('contracts.view');
            Permission::findOrCreate('contracts.approve');

            foreach (Role::with('permissions')->get() as $role) {
                $has = $role->permissions->pluck('name');

                $new = array_filter([
                    $role->name === 'Admin' || $has->intersect(['crm.manage', 'finance.view'])->isNotEmpty() ? 'contracts.view' : null,
                    in_array($role->name, ['Admin', 'Director'], true) ? 'contracts.approve' : null,
                ]);

                if ($new) {
                    $role->givePermissionTo($new);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('contract_templates');
        DB::table('permissions')->whereIn('name', ['contracts.view', 'contracts.approve'])->delete();
    }
};
