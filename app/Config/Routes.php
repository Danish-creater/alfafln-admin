<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', static fn () => service('response')->setJSON(['name' => 'ALfA FLN API', 'docs' => '/api/v1/health']));

$officers = 'superadmin,state_admin,district_admin,block_admin,cluster_admin';
$staff    = $officers . ',principal';
$writers  = $staff . ',teacher';

$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1'], static function (RouteCollection $r) use ($officers, $staff, $writers) {
    $r->options('(:any)', static fn () => service('response')->setStatusCode(204));

    $r->get('health', 'Health::index');

    // --- authentication (public) ---
    $r->post('auth/login', 'Auth::login');
    $r->post('auth/refresh', 'Auth::refresh');
    $r->post('auth/logout', 'Auth::logout');
    $r->post('auth/forgot-password', 'Auth::forgotPassword');
    $r->post('auth/reset-password', 'Auth::resetPassword');

    // --- signed in: any role ---
    $r->group('', ['filter' => 'jwt'], static function (RouteCollection $r) {
        $r->get('me', 'Auth::me');
        $r->patch('me', 'Auth::updateMe');
        $r->post('me/password', 'Auth::changePassword');
        $r->get('lookups/(:segment)', 'Lookups::list/$1');
        // teaching engine (the ALfA prototype run inside the app)
        $r->get('me/app-state', 'AppState::index');
        $r->put('me/app-state', 'AppState::update');
        $r->get('me/kids', 'AppState::kidsList');
        $r->put('me/kids', 'AppState::kids');
        $r->post('me/events', 'AppState::events');
        $r->get('content', 'Content::index');
    });

    $r->post('users/import', 'Users::import', ['filter' => 'jwt:superadmin']);

    // --- accounts: superadmin, officers, principals, teachers (each manages lower roles in their area) ---
    $r->group('users', ['filter' => 'jwt:' . $writers], static function (RouteCollection $r) {
        $r->get('roles', 'Users::roles');
        $r->get('/', 'Users::index');
        $r->post('/', 'Users::create');
        $r->get('(:num)', 'Users::show/$1');
        $r->put('(:num)', 'Users::update/$1');
        $r->patch('(:num)', 'Users::update/$1');
        $r->delete('(:num)', 'Users::delete/$1');
        $r->post('(:num)/reset-password', 'Users::resetPassword/$1');
        $r->post('bulk-status', 'Users::bulkStatus');
    });

    // --- masters: everyone in staff can read their area; only superadmin writes ---
    $masters = ['states' => 'States', 'districts' => 'Districts', 'blocks' => 'Blocks', 'clusters' => 'Clusters',
        'schools' => 'Schools', 'programmes' => 'Programmes', 'subjects' => 'Subjects', 'academic-years' => 'AcademicYears'];
    $r->post('masters/schools/import', 'Masters\\Schools::import', ['filter' => 'jwt:superadmin']);
    foreach ($masters as $path => $ctl) {
        $c = 'Masters\\' . $ctl;
        $r->get("masters/{$path}", "{$c}::index", ['filter' => 'jwt:' . $staff]);
        $r->get("masters/{$path}/(:num)", "{$c}::show/$1", ['filter' => 'jwt:' . $staff]);
        $r->post("masters/{$path}", "{$c}::create", ['filter' => 'jwt:superadmin']);
        $r->put("masters/{$path}/(:num)", "{$c}::update/$1", ['filter' => 'jwt:superadmin']);
        $r->patch("masters/{$path}/(:num)", "{$c}::update/$1", ['filter' => 'jwt:superadmin']);
        $r->delete("masters/{$path}/(:num)", "{$c}::delete/$1", ['filter' => 'jwt:superadmin']);
    }

    // --- teaching content (books, notes, games, quizzes, ALfA House, lines): super admin edits ---
    $content = ['books' => 'Books', 'levels' => 'Levels', 'page-notes' => 'PageNotes', 'activities' => 'Activities', 'demo-lines' => 'DemoLines',
        'games' => 'Games', 'quiz-sets' => 'QuizSets', 'quiz-questions' => 'QuizQuestions', 'house-parts' => 'HouseParts', 'lookfors' => 'Lookfors', 'lines' => 'Lines'];
    foreach ($content as $path => $ctl) {
        $c = 'ContentAdmin\\' . $ctl;
        $r->get("content-admin/{$path}", "{$c}::index", ['filter' => 'jwt:superadmin']);
        $r->get("content-admin/{$path}/(:num)", "{$c}::show/$1", ['filter' => 'jwt:superadmin']);
        $r->post("content-admin/{$path}", "{$c}::create", ['filter' => 'jwt:superadmin']);
        $r->put("content-admin/{$path}/(:num)", "{$c}::update/$1", ['filter' => 'jwt:superadmin']);
        $r->delete("content-admin/{$path}/(:num)", "{$c}::delete/$1", ['filter' => 'jwt:superadmin']);
    }

    // --- reports: officers and principals, limited to their area ---
    $r->get('reports/overview', 'Reports::overview', ['filter' => 'jwt:' . $staff]);
    $r->get('reports/learning', 'Reports::learning', ['filter' => 'jwt:' . $staff]);
});
