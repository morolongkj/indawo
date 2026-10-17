<?php

namespace App\Commands;

use App\Auth\Services\AuthService;
use App\Models\PlatformAdminModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark indawo:admin "Jane Doe" jane@example.com
 * (the password is prompted for, never passed on the command line)
 */
class CreatePlatformAdmin extends BaseCommand
{
    protected $group       = 'Indawo';
    protected $name        = 'indawo:admin';
    protected $description = 'Create a SaaS super administrator.';
    protected $usage       = 'indawo:admin <name> <email>';

    public function run(array $params)
    {
        $name  = $params[0] ?? CLI::prompt('Name', null, 'required');
        $email = strtolower($params[1] ?? CLI::prompt('Email', null, 'required|valid_email'));
        $pass  = CLI::prompt('Password (min 12 characters)', null, 'required|min_length[12]');

        $model = new PlatformAdminModel();
        if ($model->where('email', $email)->first() !== null) {
            CLI::error('A platform admin with that email already exists.');

            return EXIT_ERROR;
        }

        $model->create(['name' => $name, 'email' => $email, 'password_hash' => AuthService::hashPassword($pass), 'is_active' => 1]);
        CLI::write("Platform admin {$email} created.", 'green');

        return EXIT_SUCCESS;
    }
}
