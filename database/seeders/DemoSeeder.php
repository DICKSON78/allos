<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Department;
use App\Models\Folder;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Project;
use App\Models\Room;
use App\Models\Supplier;
use App\Models\User;
use App\Services\TaskService;
use Illuminate\Database\Seeder;

/** Sample data for local development only. Every account uses the password "password". */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::exists()) {
            return;
        }

        $departments = collect(['Engineering', 'Operations', 'Finance', 'Human Resources'])->map(fn ($n) => Department::create(['name' => $n]));
        $users = collect([
            ['Demo Admin', 'admin@allos.test', 'Admin', 1, 'Managing Director'], ['Demo Manager', 'manager@allos.test', 'Manager', 0, 'Engineering Manager'],
            ['Demo HR', 'hr@allos.test', 'HR', 3, 'HR Officer'], ['Demo Finance', 'finance@allos.test', 'Finance', 2, 'Accountant'],
            ['Demo Staff', 'staff@allos.test', 'Staff', 0, 'Software Developer'], ['Demo Director', 'director@allos.test', 'Director', 1, 'Director'],
        ])->map(function ($u) use ($departments) {
            $user = User::create(['name' => $u[0], 'email' => $u[1], 'password' => 'password', 'email_verified_at' => now(), 'department_id' => $departments[$u[3]]->id, 'job_title' => $u[4], 'started_on' => '2026-01-05']);

            return $user->assignRole($u[2]);
        });
        [$admin, $manager, , , $staff] = $users;

        $general = Channel::firstWhere('name', 'general');
        $general->members()->sync($users->pluck('id'));
        Message::create(['channel_id' => $general->id, 'user_id' => $admin->id, 'body' => 'Welcome to Allos Office. This is sample data.']);
        Message::create(['channel_id' => $general->id, 'user_id' => $manager->id, 'body' => 'The sample project has its own channel too.']);

        $client = Client::create(['name' => 'Sample Client Ltd', 'email' => 'client@example.com']);
        $project = Project::create(['name' => 'Sample Project', 'key' => 'SMP', 'description' => 'Example project for local testing.', 'client_id' => $client->id, 'owner_id' => $manager->id, 'status' => 'active', 'starts_on' => today(), 'due_on' => today()->addMonths(2)]);
        $project->members()->sync([$manager->id => ['role' => 'lead'], $staff->id]);
        Channel::create(['name' => 'proj-smp', 'topic' => $project->name, 'type' => 'private', 'project_id' => $project->id, 'created_by' => $manager->id])->members()->sync([$manager->id, $staff->id]);
        $milestone = $project->milestones()->create(['name' => 'First release', 'due_on' => today()->addMonth()]);

        foreach ([['Collect requirements', 'done', 'medium', -3], ['Design database', 'in_progress', 'high', 2], ['Build login page', 'todo', 'medium', 6], ['Review access rules', 'review', 'urgent', 1], ['Write user guide', 'todo', 'low', 14]] as [$title, $status, $priority, $days]) {
            app(TaskService::class)->create($project, ['title' => $title, 'status' => $status, 'priority' => $priority, 'assignee_id' => $staff->id, 'milestone_id' => $milestone->id, 'due_on' => today()->addDays($days)], $manager->id);
        }

        Lead::create(['name' => 'Sample Lead', 'email' => 'lead@example.com', 'organization' => 'Example Organization', 'service' => 'Software Development', 'message' => 'Sample enquiry.', 'source' => 'manual']);
        Announcement::create(['user_id' => $admin->id, 'title' => 'Welcome', 'body' => 'This is a sample announcement.', 'pinned' => true]);
        Room::create(['name' => 'Meeting Room', 'capacity' => 8, 'location' => '4th Floor']);
        Supplier::create(['name' => 'Sample Supplier']);
        Asset::create(['tag' => 'AL-0001', 'name' => 'Laptop', 'asset_category_id' => AssetCategory::create(['name' => 'Computers', 'life_months' => 48])->id, 'cost' => 2400000, 'purchased_on' => '2026-01-05']);
        Folder::create(['name' => 'Company documents', 'created_by' => $admin->id]);
        Folder::create(['name' => 'HR files', 'roles' => ['HR'], 'created_by' => $admin->id]);
        $invoice = Invoice::create(['number' => 'INV-'.now()->year.'-0001', 'client_id' => $client->id, 'project_id' => $project->id, 'issued_on' => today(), 'due_on' => today()->addDays(30), 'currency' => 'TZS', 'tax_basis_points' => 1800, 'subtotal' => 1000000, 'tax' => 180000, 'total' => 1180000, 'status' => 'sent']);
        $invoice->items()->create(['description' => 'Sample service', 'quantity' => 1, 'unit_price' => 1000000]);
        $this->call(PayrollDemoSeeder::class);
    }
}
