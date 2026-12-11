<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Validator;
use App\Core\View;
use App\Models\ApiToken;
use App\Models\Attempt;
use App\Models\CreatorRequest;
use App\Models\User;

final class ProfileController
{
    public function show(): void
    {
        Auth::requireLogin();
        $this->render();
    }

    public function update(): void
    {
        Auth::requireLogin();
        $id = Auth::id();

        $input = ['username' => post('username'), 'email' => strtolower(post('email'))];

        $v = new Validator($input);
        $v->required('username', 'Korisničko ime')->length('username', 'Korisničko ime', 3, 30)
          ->regex('username', '/^[A-Za-z0-9_]+$/', 'Korisničko ime smije sadržavati samo slova, brojke i _.')
          ->required('email', 'E-mail')->length('email', 'E-mail', 5, 255)->email('email', 'E-mail');

        $errors = $v->errors();
        if (!isset($errors['username']) && User::usernameExists($input['username'], $id)) {
            $errors['username'] = 'Korisničko ime je već zauzeto.';
        }
        if (!isset($errors['email']) && User::emailExists($input['email'], $id)) {
            $errors['email'] = 'Taj e-mail već koristi drugi račun.';
        }

        if ($errors !== []) {
            http_response_code(422);
            $this->render(['profileErrors' => $errors, 'old' => $input]);
            return;
        }

        User::updateProfile($id, $input['username'], $input['email']);
        Flash::add('success', 'Podaci profila su spremljeni.');
        redirect('/profil');
    }

    public function changePassword(): void
    {
        Auth::requireLogin();
        $id = Auth::id();

        $input = [
            'current'  => post('current_password', false),
            'password' => post('password', false),
            'confirm'  => post('password_confirm', false),
        ];

        $v = new Validator($input);
        $v->required('current', 'Trenutna lozinka')
          ->password('password', 'Nova lozinka')
          ->same('confirm', 'password', 'Nove lozinke se ne podudaraju.');
        $errors = $v->errors();

        if (!isset($errors['current'])) {
            $row = User::findById($id);
            if (!$row || !password_verify($input['current'], $row['password_hash'])) {
                $errors['current'] = 'Trenutna lozinka nije ispravna.';
            }
        }

        if ($errors !== []) {
            http_response_code(422);
            $this->render(['passwordErrors' => $errors]);
            return;
        }

        User::updatePassword($id, $input['password']);
        session_regenerate_id(true);
        Flash::add('success', 'Lozinka je promijenjena.');
        redirect('/profil');
    }

    /** Novi API token. Prikazuje se samo jednom; u bazi ostaje samo hash. */
    public function createToken(): void
    {
        Auth::requireRole('creator', 'admin');
        $name = post('token_name');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            Flash::add('error', 'Naziv tokena mora imati između 2 i 100 znakova.');
            redirect('/profil#api');
        }
        $_SESSION['_new_token'] = ApiToken::create((int) Auth::id(), $name);
        Flash::add('success', 'Token je izrađen. Kopirajte ga sada jer se više neće prikazati.');
        redirect('/profil#api');
    }

    public function deleteToken(string $id): void
    {
        Auth::requireRole('creator', 'admin');
        $ok = ctype_digit($id) && ApiToken::delete((int) $id, (int) Auth::id());
        Flash::add($ok ? 'success' : 'error', $ok ? 'Token je opozvan.' : 'Token ne postoji.');
        redirect('/profil#api');
    }

    private function render(array $extra = []): void
    {
        View::render('profile/show', $extra + [
            'title'          => 'Moj profil',
            'profileErrors'  => [],
            'passwordErrors' => [],
            'old'            => [],
            'pendingRequest' => CreatorRequest::hasPending((int) Auth::id()),
            'history'        => Attempt::historyForUser((int) Auth::id()),
            'stats'          => Attempt::statsForUser((int) Auth::id()),
            'tokens'         => Auth::hasRole('creator', 'admin') ? ApiToken::forUser((int) Auth::id()) : [],
            'newToken'       => $this->pullNewToken(),
        ]);
    }

    private function pullNewToken(): ?string
    {
        $t = $_SESSION['_new_token'] ?? null;
        unset($_SESSION['_new_token']);
        return is_string($t) ? $t : null;
    }
}
