<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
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
            Session::flash('error', Translator::trans('portal.messages.profile_load_failed'));
            Response::redirect('/');
        }

        $rawPerms = Session::get('permissions', []);
        $permissions = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];

        $preferencesDto = $this->preferenceService->getPreferencesForUser($userId, $permissions);

        View::render('profile/notifications', [
            'pageTitle'      => Translator::trans('portal.page_titles.profile_notifications'),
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
            Session::flash('error', Translator::trans('portal.messages.profile_load_failed'));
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

        $rawPerms = Session::get('permissions', []);
        $permissions = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];

        $dto = new SaveNotificationPreferencesDto(
            userId:          $userId,
            preferences:     $preferences,
            preset:          $preset,
            actorUserId:     $userId,
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
            userPermissions: $permissions,
        );

        $this->preferenceService->savePreferences($dto);

        Session::flash('success', Translator::trans('portal.messages.notifications_saved'));
        Response::redirect('/profile/notifications');
    }
}

