<?php

use App\Models\Company;
use App\Models\Invoice;

/**
 * The phone's bell reads the same live alerts as the web top bar, for the
 * company named in `X-Company-Id` rather than the one stored on the account.
 */
it('lists the alerts for the company the phone is acting for', function () {
    [$user, $client] = apiContext();

    $second = Company::create(['owner_id' => $user->id, 'name' => 'Second', 'slug' => 'second']);
    $user->companies()->attach($second->id, ['is_owner' => true, 'status' => 'active']);

    Invoice::factory()->worth(500)->create([
        'company_id' => $user->current_company_id, 'client_id' => $client->id,
        'status' => 'sent', 'due_date' => now()->subDays(2),
    ]);
    $secondInvoice = Invoice::factory()->worth(500)->create([
        'company_id' => $second->id, 'client_id' => $client->id,
        'status' => 'sent', 'due_date' => now()->addDay(),
    ]);

    $this->withHeaders(apiHeaders($user, $second->id))
        ->getJson(route('api.v1.notifications'))
        ->assertSuccessful()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('items.0.key', "invoice-due-{$secondInvoice->id}")
        ->assertJsonPath('items.0.target', ['type' => 'invoice', 'id' => $secondInvoice->id]);
});

it('points a plan falling due at the subscription', function () {
    [$user] = apiContext();

    $user->activeSubscription->forceFill([
        'ends_at' => now()->addDays(3),
        'payment_method' => 'dpo',
    ])->save();

    $this->withHeaders(apiHeaders($user))
        ->getJson(route('api.v1.notifications'))
        ->assertSuccessful()
        ->assertJsonPath('items.0.key', 'subscription-due')
        ->assertJsonPath('items.0.target', ['type' => 'subscription', 'id' => null]);
});

it('requires a token', function () {
    $this->getJson(route('api.v1.notifications'))->assertUnauthorized();
});
