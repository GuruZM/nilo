<?php

use App\Models\Company;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the business cards page is pre-filled from the active company', function () {
    $user = User::factory()->withSubscription()->create(['name' => 'Jane Banda']);

    $company = Company::factory()->create([
        'owner_id' => $user->id,
        'name' => 'Acme Co',
        'email' => 'hello@acme.test',
        'phone' => '+260 977 000000',
        'address' => 'Plot 1, Cairo Road, Lusaka',
        'logo_path' => 'logos/acme.png',
        'primary_color' => '#112233',
    ]);

    $user->companies()->attach($company->id, ['is_owner' => true, 'status' => 'active']);
    $user->forceFill(['current_company_id' => $company->id])->save();

    $this->actingAs($user)
        ->get(route('business-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BusinessCards/Index')
            ->where('hasActiveCompany', true)
            ->where('company.name', 'Acme Co')
            ->where('company.email', 'hello@acme.test')
            ->where('company.phone', '+260 977 000000')
            ->where('company.address', 'Plot 1, Cairo Road, Lusaka')
            ->where('company.logo_url', '/storage/logos/acme.png')
            ->where('company.primary_color', '#112233')
            ->where('holder.name', 'Jane Banda')
            ->where('holder.email', $user->email)
        );
});

test('the business cards page renders for a user without a company', function () {
    $user = User::factory()->withSubscription()->create();

    $this->actingAs($user)
        ->get(route('business-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BusinessCards/Index')
            ->where('hasActiveCompany', false)
            ->where('company', null)
            ->where('holder.name', $user->name)
        );
});

test('the business cards page falls back to a company the user belongs to', function () {
    $user = User::factory()->withSubscription()->create();
    $mine = Company::factory()->create(['owner_id' => $user->id, 'name' => 'Mine Ltd']);
    $foreign = Company::factory()->create(['name' => 'Someone Else Ltd']);

    $user->companies()->attach($mine->id, ['is_owner' => true, 'status' => 'active']);
    $user->forceFill(['current_company_id' => $foreign->id])->save();

    $this->actingAs($user)
        ->get(route('business-cards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('company.name', 'Mine Ltd')
        );

    expect($user->refresh()->current_company_id)->toBe($mine->id);
});

test('guests cannot open the business cards page', function () {
    $this->get(route('business-cards.index'))->assertRedirect(route('login'));
});
