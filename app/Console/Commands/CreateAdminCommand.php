<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Models\AgencyUser;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates the owner account of an existing agency. The password is read twice
 * from a hidden prompt (or stdin), never accepted as an argument, and never
 * printed. Existing accounts are never changed.
 */
#[Signature('realty:create-admin {--email=} {--name=} {--agency= : Existing agency slug}')]
#[Description('Create an owner account for an existing agency using a hidden password prompt')]
class CreateAdminCommand extends Command
{
    public const PASSWORD_MIN = 12;

    public function handle(): int
    {
        $agency = Agency::query()->where('slug', $this->option('agency'))->first();

        if (! $agency) {
            $this->error('Agency not found. Supply --agency with an existing agency slug.');

            return self::FAILURE;
        }

        $data = ['email' => mb_strtolower(trim((string) $this->option('email'))), 'name' => trim((string) $this->option('name'))];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'name' => ['required', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Password (minimum '.self::PASSWORD_MIN.' characters)');
        $confirmation = $this->secret('Confirm password');

        if (! is_string($password) || mb_strlen($password) < self::PASSWORD_MIN || $password !== $confirmation) {
            $this->error('Passwords must match and contain at least '.self::PASSWORD_MIN.' characters.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($agency, $data, $password) {
            $user = User::create([...$data, 'password' => Hash::make($password), 'email_verified_at' => now()]);
            $agency->users()->syncWithoutDetaching([$user->id => ['role' => AgencyUser::ROLE_OWNER, 'status' => 'active']]);
        });

        $this->info('Admin '.$data['email'].' created.');

        return self::SUCCESS;
    }
}
