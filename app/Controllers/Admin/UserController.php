<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateUserRequestDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Services\AuthService;
use ValueError;

final readonly class UserController
{
    public function __construct(
        private AuthService $authService,
    ) {}

    public function index(Request $request): void
    {
        View::render('admin/users', [
            'pageTitle' => 'Benutzer- & Rollenverwaltung (RBAC) – ServiceAnker ITSM',
            'users'     => $this->authService->listAllUsers(),
            'roles'     => UserRole::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $roleValue = (string) $request->input('role', UserRole::REQUESTER->value);
        try {
            $role = UserRole::from($roleValue);
        } catch (ValueError) {
            Session::flash('error', 'Ungültige Systemrolle ausgewählt.');
            Response::redirect('/admin/users');
        }

        $dto = new CreateUserRequestDto(
            username:      (string) $request->input('username', ''),
            email:         (string) $request->input('email', ''),
            plainPassword: (string) $request->input('password', ''),
            firstName:     (string) $request->input('first_name', ''),
            lastName:      (string) $request->input('last_name', ''),
            role:          $role,
            department:    (string) $request->input('department', ''),
            phone:         (string) $request->input('phone', ''),
            actorUserId:   (int) Session::get('user_id', 0),
            ipAddress:     $request->ip(),
            userAgent:     $request->userAgent(),
        );

        try {
            $created = $this->authService->createUser($dto);
            Session::flash(
                'success',
                "Benutzer '{$created->username}' ({$created->role->label()}) wurde erfolgreich angelegt und im Audit-Log protokolliert."
            );
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/users');
    }
}
