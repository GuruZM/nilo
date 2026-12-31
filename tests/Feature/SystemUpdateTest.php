<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The dialog that tells a signed-in user what changed in Nilo and what it
 * needs from them: TOT, VAT or None for each company they can edit.
 */
beforeEach(function () {
    Currency::query()->updateOrCreate(['code' => 'ZMW'], [
        'name' => 'Zambian Kwacha', 'symbol' => 'K', 'precision' => 2, 'is_active' => true,
    ]);
});

/** A company of the user's that has not been asked, unless told otherwise. */
function memberCompany(User $user, string $name, ?string $registration = null, string $status = 'active'): Company
{
    $company = Company::factory()->create(['name' => $name, 'tax_registration' => $registration]);
    $user->companies()->attach($company->id, ['is_owner' => true, 'status' => $status]);

    return $company;
}

it('tells a user whose company has not chosen', function () {
    $user = User::factory()->withSubscription()->create();
    memberCompany($user, 'Kabwe Traders');
    memberCompany($user, 'Settled Ltd', 'vat');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systemUpdate.title', 'Choose TOT, VAT or None for your company')
            ->where('systemUpdate.points.1', 'Kabwe Traders needs this before the next new invoice or quotation. Saved documents stay as they are.')
            ->where('systemUpdate.action_label', 'Choose now'));
});

it('names the first few companies and counts the rest', function (int $count, string $named) {
    $user = User::factory()->withSubscription()->create();
    collect(['Alpha', 'Bravo', 'Chanda', 'Delta', 'Echo'])->take($count)->each(fn (string $name) => memberCompany($user, $name));

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systemUpdate.title', 'Choose TOT, VAT or None for your companies')
            ->where('systemUpdate.points.1', "{$named} need this before the next new invoice or quotation. Saved documents stay as they are."));
})->with([
    [2, 'Alpha and Bravo'],
    [3, 'Alpha, Bravo and Chanda'],
    [5, 'Alpha, Bravo, Chanda and 2 more'],
]);

it('stays away once every company has chosen, None included', function (string $registration) {
    $user = User::factory()->withSubscription()->create();
    $company = memberCompany($user, 'Kabwe Traders');

    $this->actingAs($user)
        ->put("/companies/{$company->id}", [
            'name' => 'Kabwe Traders', 'type' => 'services', 'currency_code' => 'ZMW',
            'tax_registration' => $registration, 'vat_rate' => $registration === 'vat' ? '16' : '',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
})->with(['tot', 'vat', 'none']);

it('is not shown to someone with no company to choose for', function () {
    $user = User::factory()->withSubscription()->create();
    memberCompany($user, 'Suspended Ltd', null, 'suspended');
    Company::factory()->create(['name' => 'Someone else', 'tax_registration' => null]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));

    /** Without a plan the Companies page is out of reach. */
    $lapsed = User::factory()->create();
    memberCompany($lapsed, 'Lapsed Ltd');

    $this->actingAs($lapsed)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
});

it('stays closed until the next sign-in', function () {
    $user = User::factory()->withSubscription()->create();
    memberCompany($user, 'Kabwe Traders');
    $signIn = fn () => $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $signIn();
    $this->from('/clients')->post(route('system-update.close'))->assertRedirect('/clients');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));

    $this->post(route('logout'));
    $signIn();

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('systemUpdate.title'));
});

it('leads to the companies page from its main button', function () {
    $user = User::factory()->withSubscription()->create();
    memberCompany($user, 'Kabwe Traders');

    $this->actingAs($user)
        ->post(route('system-update.close'), ['act' => true])
        ->assertRedirect('/companies');

    $this->get('/companies')
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
});

it('keeps guests out', function () {
    $this->post(route('system-update.close'))->assertRedirect(route('login'));
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
});
