<?php

namespace App\Console\Commands;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use Illuminate\Console\Command;

class CreateAdminUser extends Command
{
    protected $signature = 'nara:create-admin
        {email? : Administrator email address}
        {--name= : Administrator display name}
        {--password= : Password (omit to be prompted securely)}
        {--role=super_admin : super_admin, finance, support or read_only}
        {--reset-mfa : Clear MFA so the administrator can set it up again}';

    protected $description = 'Create or update a NARA administrator account';

    public function handle(): int
    {
        $email = $this->argument('email') ?: ($this->interactive() ? $this->ask('Administrator email') : null);

        if (blank($email)) {
            $this->error('An email address is required.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: ($this->interactive() ? $this->ask('Display name', 'NARA Administrator') : 'NARA Administrator');
        $password = $this->option('password');

        if (blank($password) && $this->interactive()) {
            $password = $this->secret('Password (minimum 10 characters)');
        }

        if (blank($password) || strlen((string) $password) < 10) {
            $this->error('A password of at least 10 characters is required.');

            return self::FAILURE;
        }

        $role = AdminRole::tryFrom((string) $this->option('role'));

        if ($role === null) {
            $this->error('Invalid role. Use super_admin, finance, support or read_only.');

            return self::FAILURE;
        }

        $admin = AdminUser::query()->firstOrNew(['email' => mb_strtolower((string) $email)]);
        $isNew = ! $admin->exists;

        $admin->fill([
            'name' => $name,
            'password' => $password,
            'role' => $role->value,
            'is_active' => true,
        ]);

        if ($isNew) {
            $admin->mfa_enabled = false;
        }

        if ((bool) $this->option('reset-mfa')) {
            $admin->mfa_secret_encrypted = null;
            $admin->mfa_recovery_codes_encrypted = null;
            $admin->mfa_enabled = false;
        }

        $admin->save();

        $this->info(($isNew ? 'Administrator created: ' : 'Administrator updated: ').$admin->email);
        $this->line('Role: '.$role->label());
        $this->line('Sign in at: '.url('/admin/login'));

        if (! $admin->mfa_enabled) {
            $this->warn('MFA is not enabled. The administrator will be required to set it up on first login.');
        }

        return self::SUCCESS;
    }

    private function interactive(): bool
    {
        return $this->input->isInteractive();
    }
}
