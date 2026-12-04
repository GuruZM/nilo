<?php

use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Mail::fake();
});

/**
 * The bell in the top bar lists live alerts worked out on each request, so
 * nothing is stored and a fixed invoice drops out on its own.
 */
it('lists overdue and soon-due invoices for the active company', function () {
    [$user, $client] = invoiceCreationContext('client@example.com');

    $overdue = Invoice::factory()->worth(500)->create([
        'company_id' => $user->current_company_id, 'client_id' => $client->id,
        'status' => 'sent', 'due_date' => now()->subDays(3),
    ]);
    $dueSoon = Invoice::factory()->worth(800)->create([
        'company_id' => $user->current_company_id, 'client_id' => $client->id,
        'status' => 'pending', 'due_date' => now()->addDays(2),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.count', 2)
            ->where('notifications.items.0.key', "invoice-overdue-{$overdue->id}")
            ->where('notifications.items.0.tone', 'danger')
            ->where('notifications.items.0.href', "/invoices/{$overdue->id}")
            ->where('notifications.items.1.key', "invoice-due-{$dueSoon->id}")
            ->where('notifications.items.1.tone', 'warning')
        );
});

it('leaves out paid, far-off and other companies\' invoices', function () {
    [$user, $client] = invoiceCreationContext('client@example.com');

    Invoice::factory()->paid()->worth(500)->create([
        'company_id' => $user->current_company_id, 'client_id' => $client->id,
        'due_date' => now()->subDays(3),
    ]);
    Invoice::factory()->worth(500)->create([
        'company_id' => $user->current_company_id, 'client_id' => $client->id,
        'status' => 'sent', 'due_date' => now()->addDays(30),
    ]);

    $elsewhere = Company::create(['owner_id' => $user->id, 'name' => 'Elsewhere', 'slug' => 'elsewhere']);
    Invoice::factory()->worth(500)->create([
        'company_id' => $elsewhere->id, 'client_id' => $client->id,
        'status' => 'sent', 'due_date' => now()->subDays(3),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.count', 0)
            ->where('notifications.items', [])
        );
});

it('counts every alert even when the list is capped', function () {
    [$user, $client] = invoiceCreationContext('client@example.com');

    Invoice::factory()->count(10)->worth(100)->create([
        'company_id' => $user->current_company_id, 'client_id' => $client->id,
        'status' => 'sent', 'due_date' => now()->subDays(5),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.count', 10)
            ->has('notifications.items', 8)
        );
});

it('warns when a paid plan is about to fall due', function () {
    [$user] = invoiceCreationContext('client@example.com');

    $user->activeSubscription->forceFill([
        'ends_at' => now()->addDays(2),
        'payment_method' => 'dpo',
    ])->save();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.count', 1)
            ->where('notifications.items.0.key', 'subscription-due')
            ->where('notifications.items.0.href', '/subscription')
        );
});

it('leaves store-billed renewals to the store', function () {
    [$user] = invoiceCreationContext('client@example.com');

    $user->activeSubscription->forceFill([
        'ends_at' => now()->addDays(2),
        'payment_method' => 'app_store',
    ])->save();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

it('shares nothing with guests', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications', null));
});
