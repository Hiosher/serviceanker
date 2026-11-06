<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\SaveNotificationPreferencesDto;
use App\Enums\NotificationPreset;
use App\Repositories\UserRepository;
use App\Services\NotificationPreferenceService;

final readonly class ProfileNotificationController
{
    public function __construct(
        private UserRepository $userRepository,
        private NotificationPreferenceService $preferenceService,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            Session::flash('error', 'Benutzerprofil konnte nicht geladen werden.');
            Response::redirect('/');
        }

        $preferencesDto = $this->preferenceService->getPreferencesForUser($userId);

        View::render('profile/notifications', [
            'pageTitle'      => 'Benachrichtigungs-Präferenzen – ServiceAnker ITSM',
            'user'           => $user,
            'preferencesDto' => $preferencesDto,
            'presets'        => NotificationPreset::cases(),
        ]);
    }

    public function save(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            Session::flash('error', 'Benutzerprofil konnte nicht geladen werden.');
            Response::redirect('/profile');
        }

        $rawPreferences = $request->input('preferences', []);
        $preferences = [];
        if (is_array($rawPreferences)) {
            foreach ($rawPreferences as $k => $v) {
                $preferences[(string) $k] = (bool) $v;
            }
        }

        $rawPreset = (string) $request->input('preset', '');
        $preset = NotificationPreset::tryFrom($rawPreset);

        // Falls ein Preset-Button direkt geklickt wurde, Preset-Werte verwenden
        $applyPresetAction = (string) $request->input('apply_preset', '');
        if ($applyPresetAction !== '') {
            $clickedPreset = NotificationPreset::tryFrom($applyPresetAction);
            if ($clickedPreset !== null && $clickedPreset !== NotificationPreset::CUSTOM) {
                $preferences = $this->preferenceService->getPresetMap($clickedPreset);
                $preset = $clickedPreset;
            }
        }

        $dto = new SaveNotificationPreferencesDto(
            userId:      $userId,
            preferences: $preferences,
            preset:      $preset,
            actorUserId: $userId,
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        $this->preferenceService->savePreferences($dto);

        Session::flash('success', 'Deine Benachrichtigungs-Präferenzen wurden erfolgreich aktualisiert.');
        Response::redirect('/profile/notifications');
    }
}

