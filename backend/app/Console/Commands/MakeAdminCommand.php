<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Console\Command;

class MakeAdminCommand extends Command
{
    protected $signature = 'ojt:make-admin
        {email : Email address of the account to promote or revoke}
        {--revoke : Revoke admin access and restore the student role}';

    protected $description = 'Grant or revoke Admin Dashboard access for an existing user account';

    public function __construct(
        private readonly AuditLogService $audit,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            $this->error("No user found with email [{$email}].");

            return self::FAILURE;
        }

        $targetRole = $this->option('revoke') ? User::ROLE_STUDENT : User::ROLE_ADMIN;
        $previousRole = $user->role ?? User::ROLE_STUDENT;

        if ($previousRole === $targetRole) {
            $this->info("{$user->email} already has role [{$targetRole}].");

            return self::SUCCESS;
        }

        $user->role = $targetRole;
        $user->save();

        $this->audit->log(
            $user,
            'admin.role_updated',
            $user,
            ['role' => $previousRole],
            ['role' => $targetRole],
            $user->id,
        );

        $verb = $targetRole === User::ROLE_ADMIN ? 'granted admin access' : 'revoked admin access (restored to student)';
        $this->info("{$user->name} <{$user->email}>: {$verb}.");

        return self::SUCCESS;
    }
}
