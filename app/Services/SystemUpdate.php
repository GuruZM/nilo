<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What changed in Nilo, told in one dialog once the user is signed in.
 *
 * Two kinds of news share it. The entries in config/whats_new.php are shown
 * once to everyone. A change that needs something from the user is written
 * here instead and comes back at each sign-in until it is done; the words and
 * the test for who still needs it belong to the release that caused it, so
 * the next one replaces the key, the test and the words. When both are due,
 * the one that needs the user leads and the rest follow in the same dialog.
 *
 * The one here now: tax is set once per company as TOT, VAT or None, and a
 * quotation always has an end date.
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

    /** The number of the newest entry, which someone joining today starts from. */
    public static function latest(): int
    {
        return (int) collect(config('whats_new'))->keys()->max();
    }

    /**
     * @return array{title: string, points: list<string>, action_label: string|null, notes: list<array{id: int, date: string, title: string, points: list<string>}>, through: int}|null
     */
    public function for(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $closed = $request->session()->get(self::CLOSED) === self::KEY;
        $action = $closed ? null : $this->action($user);
        $notes = $this->unseenNotes($user, $closed || $action ? self::KEY : null);

        if (! $action && $notes === []) {
            return null;
        }

        return [
            ...$action ?? ['title' => "What's new in Nilo", 'points' => [], 'action_label' => null],
            'notes' => $notes,
            'through' => self::latest(),
        ];
    }

    /**
     * Remember what the dialog told the user: the entries for good, and the
     * change that needs them until the next sign-in.
     *
     * @param  int  $through  The newest entry when the dialog was drawn, so one released since is still told.
     */
    public function close(Request $request, int $through): void
    {
        $user = $request->user();

        if ($this->action($user)) {
            $request->session()->put(self::CLOSED, self::KEY);
        }

        $seen = min($through, self::latest());

        if ($seen > $user->updates_seen) {
            $user->forceFill(['updates_seen' => $seen])->save();
        }
    }

    /**
     * The change that needs the user, or null when it doesn't.
     *
     * @return array{title: string, points: list<string>, action_label: string}|null
     */
    private function action(User $user): ?array
    {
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
            'title' => 'Choose TOT, VAT or None for your '.($one ? 'company' : 'companies'),
            'points' => [
                'Tax is now set once for each company, not on every invoice or quotation. If you choose VAT, Nilo also asks for the rate.',
                $this->listed($names).($one ? ' needs' : ' need').' this before the next new invoice or quotation. Saved documents stay as they are.',
                'Every new quotation now needs a "Valid until" date.',
            ],
            'action_label' => 'Choose now',
        ];
    }

    /**
     * The entries the user has not been shown, newest first.
     *
     * @param  string|null  $toldBy  Leaves out the entry this update already tells.
     * @return list<array{id: int, date: string, title: string, points: list<string>}>
     */
    private function unseenNotes(User $user, ?string $toldBy): array
    {
        return collect(config('whats_new'))
            ->filter(fn (array $note, int $id): bool => $id > $user->updates_seen)
            ->reject(fn (array $note): bool => $toldBy !== null && ($note['told_by'] ?? null) === $toldBy)
            ->sortKeysDesc()
            ->map(fn (array $note, int $id): array => [
                'id' => $id,
                'date' => Carbon::parse($note['date'])->format('j F Y'),
                'title' => $note['title'],
                'points' => $note['points'],
            ])
            ->values()
            ->all();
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
