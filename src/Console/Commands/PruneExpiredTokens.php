<?php

namespace NewGeode\WebGuard\Console\Commands;

use Illuminate\Console\Command;

use NewGeode\WebGuard\Models\WebGuardToken;

class PruneExpiredTokens extends Command {

    protected $signature = 'webguard:prune-tokens';

    protected $description = 'Delete expired WebGuard verification tokens';

    public function handle(): int {

        $deleted = WebGuardToken::deleteExpired();

        $this->info("WebGuard: {$deleted} expired verification tokens deleted.");

        return self::SUCCESS;
    }
}
