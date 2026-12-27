<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CreateUser extends Command
{
    protected $signature = 'user:create {name} {email} {--role=viewer : viewer or operator}';

    protected $description = 'Create a panel user with a random password';

    public function handle(): int
    {
        $data = ['name' => $this->argument('name'), 'email' => $this->argument('email'), 'role' => $this->option('role')];
        $validator = Validator::make($data, [
            'name' => ['required', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'role' => [Rule::enum(Role::class)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        User::query()->create([...$data, 'password' => $password]);
        $this->info("Created {$data['email']}. Password, shown only now: {$password}");

        return self::SUCCESS;
    }
}
