<?php

namespace App\Services\Admin;

use App\Enums\AdminRole;
use App\Mail\AdminAlert;
use App\Models\AdminUser;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class AdminAlertService
{
    /**
     * @param  array<int, string>  $lines
     * @param  array<int, AdminRole|string>  $roles
     */
    public function send(
        string $subject,
        array $lines,
        array $roles = [AdminRole::SuperAdmin, AdminRole::Finance],
        bool $queue = true,
    ): void {
        if (! (bool) config('nara.notifications.email_enabled', true)) {
            return;
        }

        $roleValues = array_map(
            fn (AdminRole|string $role): string => $role instanceof AdminRole ? $role->value : $role,
            $roles,
        );

        $configured = collect((array) config('nara.notifications.admin_alert_emails', []))
            ->filter()
            ->map(fn (mixed $email): string => mb_strtolower(trim((string) $email)));

        if ($configured->isNotEmpty()) {
            $recipients = $configured;
        } else {
            $recipients = AdminUser::query()
                ->whereIn('role', $roleValues)
                ->where('is_active', true)
                ->pluck('email');

            $support = (string) config('nara.brand.support_email');

            if ($support !== '') {
                $recipients->push($support);
            }
        }

        $recipients = $recipients->filter()->unique()->values();

        if ($recipients->isEmpty()) {
            return;
        }

        foreach ($recipients as $recipient) {
            try {
                $mailer = Mail::to($recipient);
                $message = new AdminAlert($subject, $lines);

                $queue ? $mailer->queue($message) : $mailer->send($message);
            } catch (\Throwable $exception) {
                Log::warning('Admin alert email failed', [
                    'subject' => $subject,
                    'recipient' => $recipient,
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }
}
