<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\User;
use App\Services\SystemUpdate;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The dialog that tells a signed-in user what changed in Nilo and what it
 * needs from them: TOT, VAT or None for each company they can edit, and once
 * each, the entries in config/whats_new.php.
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

/** Three releases, the middle one also told by the change that needs the user. */
function threeUpdates(): void
{
    config(['whats_new' => [
        1 => ['date' => '2027-01-05', 'title' => 'First', 'points' => ['One.']],
        2 => ['date' => '2027-02-05', 'title' => 'Second', 'points' => ['Two.'], 'told_by' => SystemUpdate::KEY],
        3 => ['date' => '2027-03-05', 'title' => 'Third', 'points' => ['Three.', 'And more.']],
    ]]);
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

it('shows everything a user missed in one dialog, newest first', function () {
    threeUpdates();
    $user = User::factory()->withSubscription()->create(['updates_seen' => 0]);
    memberCompany($user, 'Settled Ltd', 'none');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systemUpdate.title', "What's new in Nilo")
            ->where('systemUpdate.points', [])
            ->where('systemUpdate.action_label', null)
            ->where('systemUpdate.through', 3)
            ->has('systemUpdate.notes', 3)
            ->where('systemUpdate.notes.0', [
                'id' => 3, 'date' => '5 March 2027', 'title' => 'Third', 'points' => ['Three.', 'And more.'],
            ])
            ->where('systemUpdate.notes.2.title', 'First')
            ->missing('auth.user.updates_seen'));
});

it('shows an entry once, for good', function () {
    threeUpdates();
    $user = User::factory()->withSubscription()->create(['updates_seen' => 2]);
    $signIn = fn () => $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $signIn();
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('systemUpdate.notes', 1)
            ->where('systemUpdate.notes.0.title', 'Third'));

    $this->from('/clients')->post(route('system-update.close'), ['through' => 3])->assertRedirect('/clients');
    expect($user->fresh()->updates_seen)->toBe(3);

    $this->post(route('logout'));
    $signIn();

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
});

it('remembers only what the dialog had in it', function (array $sent, int $seen) {
    threeUpdates();
    $user = User::factory()->withSubscription()->create(['updates_seen' => 1]);

    $this->actingAs($user)->post(route('system-update.close'), $sent)->assertRedirect();

    expect($user->fresh()->updates_seen)->toBe($seen);
})->with([
    'an entry released since is still to come' => [['through' => 2], 2],
    'never backwards' => [['through' => 0], 1],
    'never past the newest' => [['through' => 99], 3],
    'nothing said' => [[], 1],
]);

it('does not show old news to someone who joins later', function () {
    threeUpdates();

    expect(User::factory()->create()->fresh()->updates_seen)->toBe(3);
});

it('puts other news under the change that needs the user, without telling that twice', function () {
    threeUpdates();
    $user = User::factory()->withSubscription()->create(['updates_seen' => 0]);
    $company = memberCompany($user, 'Kabwe Traders');
    $signIn = fn () => $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $signIn();
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systemUpdate.title', 'Choose TOT, VAT or None for your company')
            ->where('systemUpdate.action_label', 'Choose now')
            ->has('systemUpdate.notes', 2)
            ->where('systemUpdate.notes.0.title', 'Third')
            ->where('systemUpdate.notes.1.title', 'First'));

    $this->post(route('system-update.close'), ['through' => 3]);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));

    /** Next time only the choice is left, until it is made. */
    $this->post(route('logout'));
    $signIn();
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systemUpdate.action_label', 'Choose now')
            ->where('systemUpdate.notes', []));

    $company->update(['tax_registration' => 'tot']);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
});

it('does not repeat a change closed earlier in the same session', function () {
    $user = User::factory()->withSubscription()->create(['updates_seen' => 0]);
    memberCompany($user, 'Kabwe Traders');

    /** As the dialog closed before it sent back which entries it held. */
    $this->actingAs($user)->post(route('system-update.close'));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('systemUpdate', null));
});

it('tells people without a plan, who can close it too', function () {
    threeUpdates();
    $user = User::factory()->create(['updates_seen' => 0]);
    memberCompany($user, 'Lapsed Ltd');

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systemUpdate.action_label', null)
            ->has('systemUpdate.notes', 3));

    $this->from(route('profile.edit'))
        ->post(route('system-update.close'), ['through' => 3])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->updates_seen)->toBe(3);
});

it('does not repeat the tax change to owners who already chose', function () {
    $chose = User::factory()->create();
    memberCompany($chose, 'Settled Ltd', 'vat');
    $undecided = User::factory()->create();
    memberCompany($undecided, 'Kabwe Traders');
    $teammate = User::factory()->create();
    $teammate->companies()->attach($chose->companies()->first()->id, ['is_owner' => false, 'status' => 'active']);

    $migration = require database_path('migrations/2026_12_31_140000_add_updates_seen_to_users_table.php');
    $migration->down();
    $migration->up();

    expect($chose->fresh()->updates_seen)->toBe(1)
        ->and($undecided->fresh()->updates_seen)->toBe(0)
        ->and($teammate->fresh()->updates_seen)->toBe(0);
});

it('has a complete entry for every release', function () {
    $entries = config('whats_new');
    $numbers = array_keys($entries);

    expect($numbers)->toBe(collect($numbers)->sort()->values()->all())
        ->and($numbers[0])->toBeGreaterThan(0)
        ->and(SystemUpdate::latest())->toBe(end($numbers));

    foreach ($entries as $entry) {
        expect($entry['date'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
            ->and($entry['title'])->toBeString()->not->toBeEmpty()
            ->and($entry['points'])->toBeArray()->not->toBeEmpty();
    }
});
