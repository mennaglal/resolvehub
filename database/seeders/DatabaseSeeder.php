<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database (local/demo data only).
     * All demo accounts use the password: password
     */
    public function run(): void
    {
        $this->seedCategories();

        $admin = $this->user('Admin', 'admin@resolvehub.test', Role::Admin);
        $agent = $this->user('Support Agent', 'agent@resolvehub.test', Role::SupportAgent);
        $customer = $this->user('Demo Customer', 'customer@resolvehub.test', Role::Customer);

        // Capture ids in a local variable: Laravel rebinds `$this` inside factory state closures.
        $categoryIds = TicketCategory::query()->pluck('id');

        if (Ticket::query()->doesntExist()) {
            Ticket::factory()
                ->count(5)
                ->state(fn () => ['category_id' => $categoryIds->random()])
                ->create(['customer_id' => $customer->id]);

            Ticket::factory()
                ->count(3)
                ->assignedTo($agent)
                ->state(fn () => ['category_id' => $categoryIds->random()])
                ->create(['customer_id' => $customer->id]);
        }

        $this->seedComments($customer, $agent);
    }

    /** A small thread (with one internal note) on the first agent-owned ticket. */
    private function seedComments(User $customer, User $agent): void
    {
        $ticket = Ticket::query()->assignedTo($agent)->oldest('id')->first();

        if ($ticket === null || $ticket->comments()->exists()) {
            return;
        }

        TicketComment::factory()->for($ticket)->by($customer)->create(['body' => 'Hi, I cannot log in since this morning.']);
        TicketComment::factory()->for($ticket)->by($agent)->create(['body' => 'Thanks for reporting. Could you send a screenshot of the error?']);
        TicketComment::factory()->for($ticket)->by($agent)->internal()->create(['body' => 'Looks like the SSO outage from yesterday. Do not promise a fix time yet.']);
    }

    private function user(string $name, string $email, Role $role): User
    {
        $user = User::firstOrNew(['email' => $email]);

        $user->forceFill([
            'name' => $name,
            'password' => 'password',
            'role' => $role,
            'locale' => 'en',
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function seedCategories(): void
    {
        $categories = [
            'billing' => ['Billing', 'الفواتير'],
            'technical' => ['Technical issue', 'مشكلة تقنية'],
            'account' => ['Account', 'الحساب'],
            'general' => ['General inquiry', 'استفسار عام'],
        ];

        foreach ($categories as $slug => [$en, $ar]) {
            $category = TicketCategory::firstOrCreate(['slug' => $slug], ['is_active' => true]);

            $category->translations()->updateOrCreate(['locale' => 'en'], ['name' => $en]);
            $category->translations()->updateOrCreate(['locale' => 'ar'], ['name' => $ar]);
        }
    }
}
