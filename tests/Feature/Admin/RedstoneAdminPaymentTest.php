<?php

use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Sleep;

function redstoneAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    return $admin;
}

beforeEach(function () {
    Sleep::fake();
    $this->seed(Database\Seeders\RolePermissionSeeder::class);
    config([
        'services.redstone.enabled' => true,
        'services.redstone.secret_key' => 'redSec_test_secret',
        'services.redstone.public_key' => 'redPub_test_public',
    ]);
});

/**
 * The right move on a prompt that never resolved is to fetch the truth from
 * Redstone, not to assert it.
 */
it('re-asks Redstone when an admin verifies a stuck payment', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());
    fakeRedstone([REDSTONE_REF => redstoneStatus('successful')]);

    $this->actingAs(redstoneAdmin())
        ->from("/admin/payments/{$payment->id}")
        ->post("/admin/payments/{$payment->id}/verify")
        ->assertRedirect("/admin/payments/{$payment->id}")
        ->assertSessionHas('success', 'Redstone reports this payment as paid.');

    $payment->refresh();

    expect($payment->status)->toBe('confirmed')
        ->and($payment->subscription->status)->toBe('active');
});

it('refuses to let an admin hand-confirm a Redstone payment', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());

    $this->actingAs(redstoneAdmin())
        ->post("/admin/payments/{$payment->id}/confirm")
        ->assertForbidden();

    $this->actingAs(redstoneAdmin())
        ->post("/admin/payments/{$payment->id}/reject")
        ->assertForbidden();

    $payment->refresh();

    expect($payment->status)->toBe('pending')
        ->and($payment->subscription->status)->toBe('pending_payment');
});

it('lists Redstone payments under the gateway filter', function () {
    $plan = dpoPlan();
    $redstone = pendingRedstonePayment(dpoBuyer(), $plan);
    $manual = Payment::factory()->create([
        'user_id' => dpoBuyer()->id,
        'plan_id' => $plan->id,
        'payment_method' => 'bank_transfer',
        'status' => 'pending',
    ]);

    $this->actingAs(redstoneAdmin())
        ->get('/admin/payments?method=gateway')
        ->assertInertia(fn ($page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.id', $redstone->id));

    $this->actingAs(redstoneAdmin())
        ->get('/admin/payments?method=manual')
        ->assertInertia(fn ($page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.id', $manual->id));
});

it('shows the Redstone reference and reason to an admin', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());
    $payment->forceFill(['failure_reason' => 'The PIN entered was wrong. Nothing was charged.'])->save();

    $this->actingAs(redstoneAdmin())
        ->get("/admin/payments/{$payment->id}")
        ->assertInertia(fn ($page) => $page
            ->where('payment.redstone_reference', REDSTONE_REF)
            ->where('payment.failure_reason', 'The PIN entered was wrong. Nothing was charged.'));
});
