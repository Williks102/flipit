<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Crée (ou met à jour) le compte administrateur à partir de l'environnement :
 * ADMIN_EMAIL, ADMIN_PASSWORD (12 caractères minimum), et en option ADMIN_NAME, ADMIN_PHONE.
 *
 * Idempotent, et lancé à chaque déploiement par docker/start.sh : changer ADMIN_PASSWORD dans
 * l'environnement fait tourner le mot de passe. Le mot de passe n'est jamais écrit ni affiché.
 */
class AdminSeeder extends Seeder
{
    public const MIN_PASSWORD_LENGTH = 12;

    public function run(): void
    {
        $email = strtolower(trim((string) config('flipit.admin.email')));
        $password = (string) config('flipit.admin.password');

        if ($email === '' || $password === '') {
            $this->command?->info('ADMIN_EMAIL / ADMIN_PASSWORD non définis : aucun administrateur créé.');

            return;
        }

        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->command?->error('ADMIN_PASSWORD est trop court (12 caractères minimum) : administrateur NON créé.');

            return;
        }

        $admin = User::firstOrNew(['email' => $email]);

        if (! $admin->exists) {
            $admin->full_name = config('flipit.admin.name');
            $admin->phone = config('flipit.admin.phone');
            $admin->city = 'Abidjan';
        }

        $admin->password_hash = $password; // haché par le cast « hashed »
        $admin->is_admin = true;
        $admin->blocked_at = null;
        $admin->save();

        $this->command?->info("Administrateur prêt : {$email}");
    }
}
