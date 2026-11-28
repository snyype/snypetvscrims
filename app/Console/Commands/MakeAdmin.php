<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'scrims:admin {user : User id, email or exact name} {--revoke : Remove admin instead}';

    protected $description = 'Grant (or revoke) admin rights for a registered user';

    public function handle(): int
    {
        $key = $this->argument('user');
        $user = User::where('id', $key)->orWhere('email', $key)->orWhere('name', $key)->first();

        if (! $user) {
            $this->error("No user matches [{$key}]. They must sign in once through SSO first.");
            $this->table(['id', 'name', 'email', 'admin'], User::orderBy('id')->get(['id', 'name', 'email', 'is_admin'])->toArray());

            return self::FAILURE;
        }

        $user->update(['is_admin' => ! $this->option('revoke')]);
        $this->info(sprintf('%s is %s an admin.', $user->name, $user->is_admin ? 'now' : 'no longer'));

        return self::SUCCESS;
    }
}
