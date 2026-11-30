<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as FrameworkResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queueable password reset notification (TD5).
 *
 * The framework's `Illuminate\Auth\Notifications\ResetPassword` does not
 * implement `ShouldQueue`, so `Password::sendResetLink()` would dispatch it
 * synchronously. This subclass opts in to queueing (on the default queue,
 * processed by `queue:listen` in dev and the queue worker in production) and
 * is wired through `User::sendPasswordResetNotification()`.
 *
 * No URL customization is needed: the framework builds the link against the
 * `password.reset` route automatically.
 */
class ResetPassword extends FrameworkResetPassword implements ShouldQueue {}
