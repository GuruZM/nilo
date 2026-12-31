<?php

use App\Http\Middleware\RestrictAgentTokens;
use App\Mail\InvoiceToClient;
use App\Models\Client;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Agent tokens: restricted tokens for software that drafts documents for a
 * person to approve. They may read, add and edit clients, draft, issue an
 * approved draft and email an issued invoice, and nothing else.
 */
beforeEach(function () {
    Currency::query()->updateOrCreate(['code' => 'ZMW'], [
        'name' => 'Zambian Kwacha', 'symbol' => 'K', 'precision' => 2, 'is_active' => true,
    ]);
});

/* ------------------------------------------------------------- Reading -- */

it('lets an agent token find clients and list invoices', function () {
    [$user, $client] = invoiceCreationContext('accounts@client.test');

    $this->withHeaders(agentHeaders($user))
        ->getJson(route('api.v1.clients.index', ['search' => $client->name]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.id', $client->id);

    $this->withHeaders(agentHeaders($user))
        ->getJson(route('api.v1.invoices.index'))
        ->assertSuccessful();
});

/* ------------------------------------------- Adding and editing clients -- */

it('lets an agent token add a client to the company it names', function () {
    [$user] = invoiceCreationContext('accounts@client.test');

    $response = $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.clients.store'), [
            'name' => 'Mango Test Traders',
            'email' => 'billing@mango.test',
            'tpin' => '1000000000',
        ]);

    $response->assertCreated()->assertJsonPath('data.name', 'Mango Test Traders');

    $client = Client::query()->findOrFail($response->json('data.id'));

    expect($client->company_id)->toBe($user->current_company_id)
        ->and($client->email)->toBe('billing@mango.test');
});

it('refuses an agent token a client whose name the company already has', function () {
    [$user, $client] = invoiceCreationContext('accounts@client.test');
    $before = Client::query()->count();

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.clients.store'), ['name' => mb_strtoupper($client->name)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    expect(Client::query()->count())->toBe($before);
});

it('refuses an agent token adding a client to a company its user is not in', function () {
    [$user] = invoiceCreationContext('accounts@client.test');
    [$stranger] = invoiceCreationContext('accounts@other.test');
    $before = Client::query()->count();

    $this->withHeaders([...agentHeaders($user), 'X-Company-Id' => (string) $stranger->current_company_id])
        ->postJson(route('api.v1.clients.store'), ['name' => 'Mango Test Traders'])
        ->assertForbidden();

    expect(Client::query()->count())->toBe($before);
});

it('lets an agent token edit a client and leaves the fields it does not name', function () {
    [$user, $client] = invoiceCreationContext('accounts@client.test');
    $client->update(['phone' => '0970000000', 'tpin' => '1000000000']);

    $this->withHeaders(agentHeaders($user))
        ->putJson(route('api.v1.clients.update', $client), [
            'name' => $client->name,
            'email' => 'billing@client.test',
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.email', 'billing@client.test');

    $fresh = $client->fresh();

    expect($fresh->email)->toBe('billing@client.test')
        ->and($fresh->phone)->toBe('0970000000')
        ->and($fresh->tpin)->toBe('1000000000');
});

it('refuses an agent token editing a client of another company', function () {
    [$user] = invoiceCreationContext('accounts@client.test');
    [, $foreign] = invoiceCreationContext('accounts@other.test');

    $this->withHeaders(agentHeaders($user))
        ->putJson(route('api.v1.clients.update', $foreign), [
            'name' => $foreign->name,
            'email' => 'taken@client.test',
        ])
        ->assertForbidden();

    expect($foreign->fresh()->email)->toBe('accounts@other.test');
});

/* ------------------------------------------------------------ Drafting -- */

it('lets an agent token create a draft invoice that is not counted as owed', function () {
    [$user, $client, $template] = invoiceCreationContext('accounts@client.test');

    $response = $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.invoices.store'), agentInvoicePayload($client, $template));

    $response->assertCreated()->assertJsonPath('data.status', 'draft');

    $invoice = Invoice::query()->findOrFail($response->json('data.id'));

    expect($invoice->isOutstanding())->toBeFalse()
        ->and(Invoice::query()->outstanding()->count())->toBe(0);
});

it('lets an agent token create a draft quotation', function () {
    [$user, $client] = quotationCreationContext('accounts@client.test');
    $template = InvoiceTemplate::query()->where('company_id', $user->current_company_id)->where('type', 'quotation')->firstOrFail();

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.quotations.store'), agentQuotationPayload($client, $template))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft');
});

it('refuses an agent token anything but a draft', function (string $status) {
    [$user, $client, $template] = invoiceCreationContext('accounts@client.test');

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.invoices.store'), agentInvoicePayload($client, $template, ['status' => $status]))
        ->assertForbidden()
        ->assertJsonPath('error', 'agent_forbidden');

    expect(Invoice::query()->count())->toBe(0);
})->with(['pending', 'paid']);

it('refuses an agent token a quotation that is already sent', function () {
    [$user, $client] = quotationCreationContext('accounts@client.test');
    $template = InvoiceTemplate::query()->where('company_id', $user->current_company_id)->where('type', 'quotation')->firstOrFail();

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.quotations.store'), agentQuotationPayload($client, $template, ['status' => 'sent']))
        ->assertForbidden();
});

it('refuses an agent token emailing a document while creating it', function () {
    Mail::fake();
    [$user, $client, $template] = invoiceCreationContext('accounts@client.test');

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.invoices.store'), agentInvoicePayload($client, $template, ['send_to_client' => true]))
        ->assertForbidden();

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

/* -------------------------------------------------- Issuing and sending -- */

it('lets an agent token issue an approved draft and then email it', function () {
    Mail::fake();
    [$user, $client] = invoiceCreationContext('accounts@client.test');
    $invoice = Invoice::factory()->create([
        'company_id' => $user->current_company_id,
        'client_id' => $client->id,
        'status' => 'draft',
    ]);

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.invoices.status', $invoice), ['status' => 'pending'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'pending');

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.invoices.send', $invoice))
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'sent');

    Mail::assertQueued(InvoiceToClient::class);
});

it('refuses an agent token marking an invoice paid', function (string $status) {
    [$user, $client] = invoiceCreationContext('accounts@client.test');
    $invoice = Invoice::factory()->create([
        'company_id' => $user->current_company_id,
        'client_id' => $client->id,
        'status' => 'pending',
    ]);

    $this->withHeaders(agentHeaders($user))
        ->postJson(route('api.v1.invoices.status', $invoice), ['status' => $status])
        ->assertForbidden();

    expect($invoice->fresh()->status)->toBe('pending');
})->with(['paid', 'partially_paid']);

it('refuses to email a draft that has not been issued, whoever asks', function (bool $asAgent) {
    Mail::fake();
    [$user, $client] = invoiceCreationContext('accounts@client.test');
    $invoice = Invoice::factory()->create([
        'company_id' => $user->current_company_id,
        'client_id' => $client->id,
        'status' => 'draft',
    ]);

    $headers = $asAgent ? agentHeaders($user) : apiHeaders($user);

    $this->withHeaders($headers)
        ->postJson(route('api.v1.invoices.send', $invoice))
        ->assertUnprocessable()
        ->assertJsonPath('error', 'draft_not_issued');

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
})->with(['agent token' => true, 'full token' => false]);

/* --------------------------------------------------------- Off limits -- */

it('refuses an agent token everything outside its allow-list', function (string $method, string $routeName, array $parameters) {
    [$user, $client] = invoiceCreationContext('accounts@client.test');
    $invoice = Invoice::factory()->create([
        'company_id' => $user->current_company_id,
        'client_id' => $client->id,
        'status' => 'pending',
    ]);

    $bindings = ['client' => $client, 'invoice' => $invoice];
    $routeParameters = array_map(fn (string $key) => $bindings[$key], $parameters);

    $this->withHeaders(agentHeaders($user))
        ->json($method, route($routeName, $routeParameters), ['amount' => 10, 'paid_on' => '2026-07-02', 'method' => 'cash'])
        ->assertForbidden()
        ->assertJsonPath('error', 'agent_forbidden');

    expect(Client::query()->whereKey($client->id)->exists())->toBeTrue()
        ->and($invoice->payments()->count())->toBe(0)
        ->and(User::query()->whereKey($user->id)->exists())->toBeTrue();
})->with([
    'delete a client' => ['DELETE', 'api.v1.clients.destroy', ['client' => 'client']],
    'record a payment' => ['POST', 'api.v1.invoices.payments.store', ['invoice' => 'invoice']],
    'delete the account' => ['DELETE', 'api.v1.me.destroy', []],
    'revoke every token' => ['DELETE', 'api.v1.auth.tokens.destroy', []],
    'create a company' => ['POST', 'api.v1.companies.store', []],
    'read the dashboard' => ['GET', 'api.v1.dashboard', []],
]);

it('leaves ordinary tokens unrestricted', function () {
    [$user, $client, $template] = invoiceCreationContext('accounts@client.test');

    $this->withHeaders(apiHeaders($user))
        ->postJson(route('api.v1.invoices.store'), agentInvoicePayload($client, $template, ['status' => 'pending']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    $this->withHeaders(apiHeaders($user))
        ->getJson(route('api.v1.dashboard'))
        ->assertSuccessful();
});

/* ------------------------------------------------------------ Command -- */

it('issues an expiring token with only the agent ability', function () {
    $user = User::factory()->create(['email' => 'charles@resonantt.test']);

    $this->artisan('agents:issue-token', ['email' => 'charles@resonantt.test', '--days' => 30])
        ->assertSuccessful();

    $token = $user->tokens()->sole();

    expect($token->abilities)->toBe([RestrictAgentTokens::ABILITY])
        ->and($token->name)->toBe('resonantt-engine')
        ->and($token->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();
});

it('refuses to issue a token for an unknown user', function () {
    $this->artisan('agents:issue-token', ['email' => 'nobody@resonantt.test'])
        ->assertFailed();
});

/**
 * Headers carrying a freshly issued agent token, as the command would issue it.
 *
 * @return array<string, string>
 */
function agentHeaders(User $user): array
{
    return [
        'Authorization' => 'Bearer '.$user->createToken('resonantt-engine', [RestrictAgentTokens::ABILITY])->plainTextToken,
        'X-Company-Id' => (string) $user->current_company_id,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function agentInvoicePayload(Client $client, InvoiceTemplate $template, array $overrides = []): array
{
    return [
        'client_id' => $client->id,
        'invoice_template_id' => $template->id,
        'issue_date' => '2026-07-01',
        'due_date' => '2026-07-31',
        'currency_code' => 'ZMW',
        'status' => 'draft',
        'has_delivery_note' => false,
        'is_recurring' => false,
        'invoice_discount' => 0,
        'tax_percent' => 0,
        'items' => [
            ['description' => 'Smart Invoice integration, final payment', 'unit' => 'job', 'quantity' => 1, 'unit_price' => 5000, 'discount' => 0],
        ],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function agentQuotationPayload(Client $client, InvoiceTemplate $template, array $overrides = []): array
{
    return [
        'client_id' => $client->id,
        'quotation_template_id' => $template->id,
        'issue_date' => '2026-07-01',
        'valid_until' => '2026-07-31',
        'currency_code' => 'ZMW',
        'status' => 'draft',
        'quotation_discount' => 0,
        'tax_percent' => 0,
        'items' => [
            ['description' => 'Prime POS setup', 'unit' => 'job', 'quantity' => 1, 'unit_price' => 8000, 'discount' => 0],
        ],
        ...$overrides,
    ];
}
