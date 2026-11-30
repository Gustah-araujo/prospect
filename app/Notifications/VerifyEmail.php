<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as FrameworkVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queueable e-mail verification notification (TD5).
 *
 * The framework's `Illuminate\Auth\Notifications\VerifyEmail` does not implement
 * `ShouldQueue`, so it is sent synchronously by `NotificationSender::send()` and
 * `Illuminate\Auth\Listeners\SendEmailVerificationNotification`. This subclass
 * opts in to queueing (on the default queue, processed by `queue:listen` in dev
 * and the queue worker in production).
 */
class VerifyEmail extends FrameworkVerifyEmail implements ShouldQueue {}
