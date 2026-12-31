<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A change to Nilo that needs something from the user, told in a dialog once
 * they are signed in.
 *
 * Holds one update at a time, written here rather than in a table: the words
 * and the test for who still needs it belong to the release that caused it.
 * The dialog only draws what this returns, so the next update replaces the
 * key, the test and the words.
 *
 * This one: tax is set once per company as TOT, VAT or None, and a quotation
 * always has an end date.
 */
class SystemUpdate
{
    public const KEY = 'company-tax-registration';

    /** Where the dialog's main button leads. */
    public const ACTION_HREF = '/companies';

    /** Kept in the session, so closing it lasts until the next sign-in. */
    private const CLOSED = 'system_update_closed';

    /** How many companies are named before the rest are counted. */
    private const NAMED = 3;

    /**
     * @return array{key: string, title: string, points: list<string>, action_label: string}|null
     */
    public function for(Request $request): ?array
    {
        $user = $request->user();

        if (! $user || $request->session()->get(self::CLOSED) === self::KEY) {
            return null;
        }

        /** Without a plan the button would lead to the plans page instead. */
        if (! $user->hasActiveSubscription()) {
            return null;
        }

        $names = $this->undecidedCompanies($user);

        if ($names->isEmpty()) {
            return null;
        }

        $one = $names->count() === 1;

        return [
            'key' => self::KEY,
            'title' => 'Choose TOT, VAT or None for your '.($one ? 'company' : 'companies'),
            'points' => [
                'Tax is now set once for each company, not on every invoice or quotation. If you choose VAT, Nilo also asks for the rate.',
                $this->listed($names).($one ? ' needs' : ' need').' this before the next new invoice or quotation. Saved documents stay as they are.',
                'Every new quotation now needs a "Valid until" date.',
            ],
            'action_label' => 'Choose now',
        ];
    }

    public function close(Request $request): void
    {
        $request->session()->put(self::CLOSED, self::KEY);
    }

    /**
     * Every active member of a company can edit it, so each is one the user
     * can settle. Matches what the Companies page lists.
     *
     * @return Collection<int, string>
     */
    private function undecidedCompanies(User $user): Collection
    {
        return $user->companies()
            ->wherePivot('status', 'active')
            ->whereNull('companies.tax_registration')
            ->orderBy('companies.name')
            ->get(['companies.id', 'companies.name'])
            ->map(fn (Company $company): string => $company->name)
            ->values();
    }

    /**
     * @param  Collection<int, string>  $names
     */
    private function listed(Collection $names): string
    {
        $more = $names->count() - self::NAMED;

        return $names->take(self::NAMED)
            ->when($more > 0, fn (Collection $named) => $named->push("{$more} more"))
            ->join(', ', ' and ');
    }
}
