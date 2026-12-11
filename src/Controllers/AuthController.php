<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Validator;
use App\Core\View;
use App\Models\User;
use PDOException;

final class AuthController
{
    public function showRegister(): void
    {
        $this->guestOnly();
        View::render('auth/register', ['title' => 'Registracija', 'errors' => [], 'old' => []]);
    }

    public function register(): void
    {
        $this->guestOnly();

        $input = [
            'username'         => post('username'),
            'email'            => strtolower(post('email')),
            'password'         => post('password', false),
            'password_confirm' => post('password_confirm', false),
        ];

        $v = new Validator($input);
        $v->required('username', 'Korisničko ime')->length('username', 'Korisničko ime', 3, 30)
          ->regex('username', '/^[A-Za-z0-9_]+$/', 'Korisničko ime smije sadržavati samo slova, brojke i _.')
          ->required('email', 'E-mail')->length('email', 'E-mail', 5, 255)->email('email', 'E-mail')
          ->password('password', 'Lozinka')
          ->same('password_confirm', 'password', 'Lozinke se ne podudaraju.');

        $errors = $v->errors();
        if (!isset($errors['username']) && User::usernameExists($input['username'])) {
            $errors['username'] = 'Korisničko ime je već zauzeto.';
        }
        if (!isset($errors['email']) && User::emailExists($input['email'])) {
            $errors['email'] = 'Račun s tom e-mail adresom već postoji.';
        }

        if ($errors === []) {
            try {
                $id = User::create($input['username'], $input['email'], $input['password']);
                Auth::login($id);
                Flash::add('success', 'Račun je uspješno stvoren. Dobrodošli!');
                redirect('/profil');
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') { // 23000 = duplikat (utrka između dvije registracije)
                    throw $e;
                }
                $errors['email'] = 'Korisničko ime ili e-mail već postoje.';
            }
        }

        http_response_code(422);
        View::render('auth/register', [
            'title'  => 'Registracija',
            'errors' => $errors,
            'old'    => ['username' => $input['username'], 'email' => $input['email']],
        ]);
    }

    public function showLogin(): void
    {
        $this->guestOnly();
        View::render('auth/login', ['title' => 'Prijava', 'errors' => [], 'old' => []]);
    }

    public function login(): void
    {
        $this->guestOnly();

        $email = strtolower(post('email'));
        $result = Auth::attempt($email, post('password', false));

        if ($result === 'ok') {
            Flash::add('success', 'Uspješno ste prijavljeni.');
            redirect('/');
        }

        $message = $result === 'inactive'
            ? 'Vaš račun je deaktiviran. Obratite se administratoru.'
            : 'Neispravan e-mail ili lozinka.';

        http_response_code(401);
        View::render('auth/login', [
            'title'  => 'Prijava',
            'errors' => ['form' => $message],
            'old'    => ['email' => $email],
        ]);
    }

    public function logout(): void
    {
        Auth::logout();
        Flash::add('success', 'Uspješno ste odjavljeni.');
        redirect('/');
    }

    private function guestOnly(): void
    {
        if (Auth::check()) {
            redirect('/');
        }
    }
}
