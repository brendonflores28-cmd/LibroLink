<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\UpdateGlobalSettingsRequest;
use App\Http\Requests\Api\V1\UpdateUserSettingsRequest;
use App\Models\Setting;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Settings
 *
 * Read the system-wide settings and save per-user preferences.
 */
class SettingsController extends APIController
{
    /**
     * GET /api/v1/settings
     *
     * Returns the global settings the logged-in user's role may see, together with
     * that user's own preferences.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->ok('Settings', [
            'global' => Setting::globalFor($request->user()),
            'mine'   => Setting::forUser($request->user()),
        ]);
    }

    /**
     * PUT /api/v1/settings/global
     *
     * Updates global settings. Only librarians and managers may call this; other
     * roles get 403. The body is {"allowDownload": true|false}.
     *
     * @bodyParam allowDownload boolean required Example: true
     */
    public function updateGlobal(UpdateGlobalSettingsRequest $request): JsonResponse
    {
        if (! $this->isAble('updateGlobal', Setting::class)) {
            return $this->notAuthorized('Only librarians and managers may change global settings.');
        }

        $changed = [];

        if ($request->has('allowDownload')) {
            Setting::setGlobal('allowDownload', $request->boolean('allowDownload'));
            $changed['allowDownload'] = $request->boolean('allowDownload');
        }

        if ($request->has('dailyQuestionLimit')) {
            if (! $request->user()->is_manager) {
                return $this->notAuthorized('Only the manager may change the daily question limit.');
            }

            Setting::setGlobal('dailyQuestionLimit', $request->integer('dailyQuestionLimit'));
            $changed['dailyQuestionLimit'] = $request->integer('dailyQuestionLimit');
        }

        ActivityLogger::log('update_global_settings', details: $changed);

        return $this->ok('Global settings updated', [
            'global' => Setting::globalFor($request->user()),
            'mine'   => Setting::forUser($request->user()),
        ]);
    }

    /**
     * PUT /api/v1/settings/me
     *
     * Replaces the logged-in user's preferences. Any signed-in user may call this.
     * The body is a flat JSON object of preferences.
     */
    public function updateMe(UpdateUserSettingsRequest $request): JsonResponse
    {
        if (! $this->isAble('updateMe', Setting::class)) {
            return $this->notAuthorized('You are not authorized to save preferences.');
        }

        Setting::replaceForUser($request->user(), $request->preferences());
        ActivityLogger::log('update_preferences');

        return $this->ok('Preferences saved', [
            'global' => Setting::globalFor($request->user()),
            'mine'   => Setting::forUser($request->user()),
        ]);
    }
}
