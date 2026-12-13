<?php

namespace App\Console\Commands;

use App\Http\Middleware\RestrictAgentTokens;
use App\Models\User;
use Illuminate\Console\Command;

class IssueAgentToken extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'agents:issue-token
        {email : The user the agent acts for}
        {--name=resonantt-engine : A label for the token}
        {--days=90 : Days until the token expires (0 for no expiry)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Issue a restricted API token for an AI agent that drafts invoices and quotations for approval';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }

        $days = (int) $this->option('days');

        $token = $user->createToken(
            (string) $this->option('name'),
            [RestrictAgentTokens::ABILITY],
            $days > 0 ? now()->addDays($days) : null,
        );

        $this->info('Agent token for '.$user->email.($days > 0 ? ', expiring in '.$days.' days' : ', with no expiry').':');
        $this->line($token->plainTextToken);
        $this->warn('Store it now. It will not be shown again.');

        return self::SUCCESS;
    }
}
