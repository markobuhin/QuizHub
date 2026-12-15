<?php
declare(strict_types=1);

// Front controller: svi zahtjevi prolaze kroz ovu datoteku (vidi public/.htaccess).

// PHP-ov ugrađeni poslužitelj (php -S ... public/index.php): statične datoteke poslužuje izravno.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($_SERVER['REQUEST_URI'] !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
    $_SERVER['SCRIPT_NAME'] = '/index.php';
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Controllers\AdminUserController;
use App\Controllers\AnnouncementController;
use App\Controllers\Api\CategoryApiController;
use App\Controllers\Api\DocsApiController;
use App\Controllers\Api\QuizApiController;
use App\Controllers\AttemptController;
use App\Controllers\ChallengeController;
use App\Controllers\DailyQuizController;
use App\Controllers\RatingController;
use App\Controllers\StatsController;
use App\Controllers\AuthController;
use App\Controllers\CategoryController;
use App\Controllers\CreatorRequestController;
use App\Controllers\FriendController;
use App\Controllers\HomeController;
use App\Controllers\NotificationController;
use App\Controllers\ProfileController;
use App\Controllers\QuestionController;
use App\Controllers\QuizController;
use App\Controllers\QuizManageController;
use App\Controllers\TriviaImportController;
use App\Core\Router;

$router = new Router();

// Javni dio
$router->get('/',            [HomeController::class, 'index']);
$router->get('/o-projektu',  [HomeController::class, 'about']);

// Obavijesti (modul vijesti)
$router->get('/obavijesti',      [AnnouncementController::class, 'index']);
$router->get('/obavijesti/{id}', [AnnouncementController::class, 'show']);
$router->post('/obavijesti/{id}/sakrij', [AnnouncementController::class, 'hide']);

// Prijava i registracija
$router->get('/registracija', [AuthController::class, 'showRegister']);
$router->post('/registracija', [AuthController::class, 'register']);
$router->get('/prijava',      [AuthController::class, 'showLogin']);
$router->post('/prijava',     [AuthController::class, 'login']);
$router->post('/odjava',      [AuthController::class, 'logout']);

// Profil prijavljenog korisnika
$router->get('/profil',          [ProfileController::class, 'show']);
$router->post('/profil',         [ProfileController::class, 'update']);
$router->post('/profil/lozinka', [ProfileController::class, 'changePassword']);

// Javni popis i detalj kvizova
$router->get('/kvizovi',        [QuizController::class, 'index']);
$router->get('/kvizovi/{id}',   [QuizController::class, 'show']);

// Rješavanje kvizova (prijavljeni korisnici)
$router->post('/kvizovi/{id}/rjesavaj',     [AttemptController::class, 'start']);
$router->get('/pokusaji/{id}',              [AttemptController::class, 'show']);
$router->post('/pokusaji/{id}',             [AttemptController::class, 'submit']);
$router->get('/pokusaji/{id}/rezultat',     [AttemptController::class, 'result']);

// Ocjene i komentari, izazovi prijateljima
$router->post('/kvizovi/{id}/ocjena',   [RatingController::class, 'save']);
$router->post('/ocjene/{id}/obrisi',    [RatingController::class, 'destroy']);
$router->post('/kvizovi/{id}/izazovi',  [ChallengeController::class, 'store']);
$router->get('/izazovi',                [ChallengeController::class, 'index']);
$router->post('/izazovi/{id}/odbij',    [ChallengeController::class, 'decline']);

// Prijatelji i osobne obavijesti
$router->get('/prijatelji',                 [FriendController::class, 'index']);
$router->post('/prijatelji',                [FriendController::class, 'send']);
$router->post('/prijatelji/{id}/prihvati',  [FriendController::class, 'accept']);
$router->post('/prijatelji/{id}/ukloni',    [FriendController::class, 'remove']);
$router->get('/moje-obavijesti',            [NotificationController::class, 'index']);
$router->post('/moje-obavijesti/obrisi',    [NotificationController::class, 'clear']);
$router->post('/moje-obavijesti/{id}/ukloni', [NotificationController::class, 'dismiss']);
$router->post('/moje-obavijesti/procitano', [NotificationController::class, 'markRead']);

// Zahtjev za ulogu kreatora
$router->post('/zahtjev-kreator', [CreatorRequestController::class, 'store']);

// CMS: kreator (svoji kvizovi) i administrator (svi kvizovi)
$router->get('/upravljanje/kvizovi',                 [QuizManageController::class, 'index']);
$router->get('/upravljanje/kvizovi/novi',            [QuizManageController::class, 'create']);
$router->post('/upravljanje/kvizovi',                [QuizManageController::class, 'store']);
$router->get('/upravljanje/kvizovi/{id}/uredi',      [QuizManageController::class, 'edit']);
$router->post('/upravljanje/kvizovi/{id}',           [QuizManageController::class, 'update']);
$router->post('/upravljanje/kvizovi/{id}/objavi',    [QuizManageController::class, 'publish']);
$router->post('/upravljanje/kvizovi/{id}/povuci',    [QuizManageController::class, 'withdraw']);
$router->post('/upravljanje/kvizovi/{id}/obrisi',    [QuizManageController::class, 'destroy']);
$router->post('/upravljanje/kvizovi/{id}/odobri-sva', [QuestionController::class, 'approveAll']);
$router->post('/upravljanje/kvizovi/{id}/odobri-odabrana', [QuestionController::class, 'approveSelected']);

// Vanjski servis: uvoz pitanja iz Open Trivia DB
$router->get('/upravljanje/kvizovi/{id}/uvoz',  [TriviaImportController::class, 'form']);
$router->post('/upravljanje/kvizovi/{id}/uvoz', [TriviaImportController::class, 'import']);

$router->get('/upravljanje/kvizovi/{id}/pitanja/novo',           [QuestionController::class, 'create']);
$router->post('/upravljanje/kvizovi/{id}/pitanja',                [QuestionController::class, 'store']);
$router->get('/upravljanje/kvizovi/{id}/pitanja/{qid}/uredi',     [QuestionController::class, 'edit']);
$router->post('/upravljanje/kvizovi/{id}/pitanja/{qid}',          [QuestionController::class, 'update']);
$router->post('/upravljanje/kvizovi/{id}/pitanja/{qid}/odobri',   [QuestionController::class, 'setApproval']);
$router->post('/upravljanje/kvizovi/{id}/pitanja/{qid}/obrisi',   [QuestionController::class, 'destroy']);

// Administracija
$router->get('/admin/korisnici',                  [AdminUserController::class, 'index']);
$router->post('/admin/korisnici/{id}/uloga',      [AdminUserController::class, 'changeRole']);
$router->post('/admin/korisnici/{id}/aktivnost',  [AdminUserController::class, 'toggleActive']);
$router->get('/admin/kategorije',                 [CategoryController::class, 'index']);
$router->post('/admin/kategorije',                [CategoryController::class, 'store']);
$router->post('/admin/kategorije/{id}',           [CategoryController::class, 'update']);
$router->post('/admin/kategorije/{id}/obrisi',    [CategoryController::class, 'destroy']);
$router->get('/admin/obavijesti',                [AnnouncementController::class, 'adminIndex']);
$router->get('/admin/obavijesti/nova',           [AnnouncementController::class, 'create']);
$router->post('/admin/obavijesti',               [AnnouncementController::class, 'store']);
$router->get('/admin/obavijesti/{id}/uredi',     [AnnouncementController::class, 'edit']);
$router->post('/admin/obavijesti/{id}',          [AnnouncementController::class, 'update']);
$router->post('/admin/obavijesti/{id}/objavi',   [AnnouncementController::class, 'publish']);
$router->post('/admin/obavijesti/{id}/povuci',   [AnnouncementController::class, 'unpublish']);
$router->post('/admin/obavijesti/{id}/obrisi',   [AnnouncementController::class, 'destroy']);
$router->get('/admin/kviz-dana',                     [DailyQuizController::class, 'index']);
$router->post('/admin/kviz-dana',                    [DailyQuizController::class, 'assign']);
$router->post('/admin/kviz-dana/ukloni',             [DailyQuizController::class, 'clear']);
$router->post('/admin/kviz-dana/prijedlozi/{id}/odbij', [DailyQuizController::class, 'reject']);
$router->post('/upravljanje/kvizovi/{id}/predlozi-kviz-dana', [DailyQuizController::class, 'propose']);
$router->get('/admin/statistika',               [StatsController::class, 'index']);
$router->get('/admin/zahtjevi',                 [CreatorRequestController::class, 'index']);
$router->post('/admin/zahtjevi/{id}',             [CreatorRequestController::class, 'decide']);

// API tokeni (stranica profila)
$router->post('/profil/tokeni',             [ProfileController::class, 'createToken']);
$router->post('/profil/tokeni/{id}/obrisi', [ProfileController::class, 'deleteToken']);

// Vlastiti REST API (JSON; XML uz ?format=xml). Dokumentacija: docs/API.md
$router->get('/api/v1/kvizovi',                 [QuizApiController::class, 'index']);
$router->post('/api/v1/kvizovi',                [QuizApiController::class, 'store']);
$router->get('/api/v1/kvizovi/{id}',            [QuizApiController::class, 'show']);
$router->patch('/api/v1/kvizovi/{id}',          [QuizApiController::class, 'update']);
$router->delete('/api/v1/kvizovi/{id}',         [QuizApiController::class, 'destroy']);
$router->get('/api/v1/kvizovi/{id}/rang-lista', [QuizApiController::class, 'leaderboard']);
$router->get('/api/v1/kategorije',              [CategoryApiController::class, 'index']);

// Interaktivna dokumentacija API-ja (OpenAPI 3.1 + Swagger UI)
$router->get('/api/v1/openapi.json',            [DocsApiController::class, 'spec']);
$router->get('/api/docs',                       [DocsApiController::class, 'ui']);

// HEAD je isto što i GET, samo bez tijela (tijelo odbacuje Apache).
$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
$router->dispatch($method, $_SERVER['REQUEST_URI']);
