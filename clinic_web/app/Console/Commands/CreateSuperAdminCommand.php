<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates the platform Super Admin on a fresh production install, where the
 * demo DatabaseSeeder must not run. The password is only ever prompted for.
 */
class CreateSuperAdminCommand extends Command
{
    protected $signature = 'app:create-super-admin {--name= : Full name} {--email= : Login e-mail}';

    protected $description = 'Create a Super Admin account (password is prompted, never passed as an option)';

    public function handle(): int
    {
        $data = [
            'name' => $this->option('name') ?: text('Name', required: true),
            'email' => $this->option('email') ?: text('E-mail', required: true),
            'password' => password('Password', required: true, hint: 'At least 8 characters with letters and numbers.'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => UserRole::SuperAdmin,
            'clinic_id' => null,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->info("Super Admin {$user->email} created.");

        return self::SUCCESS;
    }
}
