<?php

namespace App\Console\Commands;

use App\Models\Applicant;
use App\Models\ApplicationMessage;
use App\Models\Attachment;
use App\Models\JobApplication;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminService;
use Database\Seeders\OfficeSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** Replaces the sample accounts and records with one real administrator. */
class GoLive extends Command
{
    /** Set-up and website content. Everything else belongs to the sample accounts. */
    private const KEEP = ['migrations', 'permissions', 'roles', 'role_has_permissions', 'leave_types', 'settings', 'portfolio_projects', 'vacancies', 'job_applications', 'application_notes', 'application_messages', 'applicants', 'pay_grades', 'pay_components', 'pay_component_pay_grade', 'shifts', 'holidays', 'asset_categories', 'locations', 'price_items', 'contract_templates', 'sla_policies', 'ticket_replies', 'pipelines', 'pipeline_stages', 'custom_fields', 'tags', 'crm_templates', 'score_rules', 'sequences', 'sequence_steps', 'backups'];

    protected $signature = 'office:go-live {name} {email}';

    protected $description = 'Remove all sample data and create the real administrator';

    public function handle(): int
    {
        // Sample accounts all end in @allos.test. One real account means there may be real work to lose.
        if (User::where('email', 'not like', '%@allos.test')->exists()) {
            $this->error('There are real accounts already, so nothing was removed.');

            return self::FAILURE;
        }

        $data = ['name' => $this->argument('name'), 'email' => Str::lower($this->argument('email')), 'password' => (string) $this->secret('Choose a password (at least 10 characters)')];
        $check = Validator::make($data, ['name' => ['required', 'max:255'], 'email' => ['required', 'email', 'not_regex:/@allos\.test$/'], 'password' => ['required', Password::min(10)]]);

        if ($check->fails()) {
            foreach ($check->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($data['password'] !== $this->secret('Type the password again')) {
            $this->error('The passwords are different.');

            return self::FAILURE;
        }

        $this->warn('This deletes every account, project, message, client, invoice and document in the office. Website projects, job adverts and settings stay.');

        if (! $this->confirm('Continue?')) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($data) {
            $files = Attachment::whereNotIn('attachable_type', [JobApplication::class, Applicant::class, ApplicationMessage::class]);
            $paths = $files->pluck('path')->all();
            $files->delete();
            // Real applications stay, without the sample people who handled them.
            Attachment::query()->update(['user_id' => null]);
            DB::table('application_notes')->update(['user_id' => null]);
            DB::table('application_messages')->update(['user_id' => null]);
            DB::table('job_applications')->update(['user_id' => null]);
            DB::table('vacancies')->update(['owner_id' => null]);
            DB::table('backups')->update(['user_id' => null]);
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            try {
                foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
                    if (! in_array($table, [...self::KEEP, 'attachments'], true)) {
                        DB::table($table)->delete();
                    }
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }

            Setting::whereKey('books_closed_until')->delete();
            // From the first real day, people with sensitive access sign in with their phone too.
            Setting::put(['two_factor' => 'sensitive']);
            $this->callSilently('db:seed', ['--class' => OfficeSeeder::class, '--force' => true]);
            $this->laravel->make(AdminService::class)->create($data);
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        });

        $this->info("Ready. Sign in as {$data['email']} at ".route('login'));

        return self::SUCCESS;
    }
}
