<?php

namespace Database\Seeders;

use App\Models\PortfolioProject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Allos projects for the website. Existing entries are left alone, so changes made in the office are kept. */
class PortfolioSeeder extends Seeder
{
    public function run(): void
    {
        $projects = [
            'helix' => [
                'title' => 'Helix', 'category' => 'Healthcare', 'color' => '#0f6b4f',
                'services' => ['Web Application', 'Order Management', 'Dashboards & Reports', 'UI/UX Design'],
                'summary' => 'A platform that connects pharmacies with wholesalers and manufacturers, and gives head office one view of orders, subscriptions and regions.',
                'body' => "Helix brings the pharmacy supply chain into one system. Pharmacies, wholesalers, manufacturers and customers each have their place, and head office can follow activity across the whole network.\n\nWhat it covers\n• Pharmacy, wholesaler and manufacturer records\n• A shared drug database and supplier catalogue\n• Customer, wholesale and manufacturer orders\n• Subscriptions and revenue\n• Order and pharmacy distribution by region, on a map\n\nThe picture shows sample data.",
            ],
            'eyecare' => [
                'title' => 'Eyecare', 'category' => 'Healthcare', 'color' => '#114682',
                'services' => ['Web Application', 'Clinic Management', 'Billing', 'Dashboards & Reports'],
                'summary' => 'A management system for eye clinics that follows each patient from reception to the cashier and the consultation room, with finances and branches in one place.',
                'body' => "Eyecare supports the daily work of an eye clinic. Each department has its own workspace, and patients are passed from one to the next inside the system.\n\nWhat it covers\n• Patient registration, return visits and website appointments\n• Cashier, invoices, pending and cleared bills\n• Consultation room lists and reports\n• Expenses, collections and profit\n• SMS messages to patients\n• Branch performance\n\nThe picture shows sample data, not the records of any clinic.",
            ],
        ];

        foreach (array_keys($projects) as $i => $slug) {
            if (PortfolioProject::where('slug', $slug)->exists()) {
                continue;
            }

            $image = "portfolio/{$slug}.webp";
            Storage::disk('public')->put($image, file_get_contents(__DIR__."/portfolio/{$slug}.webp"));
            PortfolioProject::create([...$projects[$slug], 'slug' => $slug, 'technologies' => [], 'image' => $image, 'published_at' => now()->subMinutes($i)]);
        }
    }
}
