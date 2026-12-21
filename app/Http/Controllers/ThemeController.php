<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserThemeRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Persists the interface theme preference on the authenticated user.
 * The preference is applied on the next full render by the root Blade
 * view; `HandleInertiaRequests` shares it so the UI can reflect state.
 */
class ThemeController extends Controller
{
    public function update(UpdateUserThemeRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            /** @var array{theme: string} $validated */
            $validated = $request->validated();

            $user->theme = $validated['theme'];
            $user->save();
        }

        return back();
    }
}
