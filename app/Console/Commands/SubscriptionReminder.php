<?php

namespace App\Console\Commands;

use App\Mail\SubscriptionExpiringSoon;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class SubscriptionReminder extends Command
{
    protected $signature = 'subscription:remind
        {--days=10 : Send the reminder when expiry is within this many days}';

    protected $description = 'Notify the super admin when an active package is about to expire.';

    public function handle(): int
    {
        $days = max((int) $this->option('days'), 3);

        $subscriptions = Subscription::active()
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays($days))
            ->get();

        if ($subscriptions->isEmpty()) {
            $this->info("No packages expiring within {$days} days.");

            return self::SUCCESS;
        }

        $recipients = $this->recipients();
        $failures = 0;

        foreach ($subscriptions as $subscription) {
            $daysRemaining = (int) now()->diffInDays($subscription->expires_at, false);

            if ($daysRemaining <= 0 || $daysRemaining > $days) {
                continue;
            }

            // The final notice covers the last three days before expiry; the
            // advisory covers anything further out. The windows are disjoint,
            // so a subscription gets at most one notice per window.
            $finalNotice = $daysRemaining <= 3;
            $window = $finalNotice ? 3 : max($days, $daysRemaining);

            $alreadySent = $subscription->reminder_sent_at !== null
                && $subscription->expires_at->diffInDays($subscription->reminder_sent_at, false) <= $window;

            if ($alreadySent) {
                continue;
            }

            if ($recipients->isEmpty()) {
                $this->warn("No recipient found for subscription #{$subscription->id}; skipping.");

                continue;
            }

            foreach ($recipients as $recipient) {
                try {
                    Mail::to($recipient)->send(new SubscriptionExpiringSoon($subscription, $daysRemaining));
                } catch (\Throwable $e) {
                    $failures++;
                    $this->error("Failed to send package expiry notice to {$recipient} for subscription #{$subscription->id}: {$e->getMessage()}");
                }
            }

            $subscription->update(['reminder_sent_at' => now()]);
            $this->info("Package expiry notice sent for subscription #{$subscription->id} (expires in {$daysRemaining} days).");
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Who the package-expiry mail goes to: the Super Admin (defaulting to the
     * configured address) and the company's Admin, so both the panel owner and
     * the bookkeeper running the books receive the notice.
     *
     * @return Collection<int, string>
     */
    protected function recipients(): Collection
    {
        $recipients = collect();

        $superAdmin = User::role(config('roles.super_admin'))->first();

        $default = (string) config('subscription.reminder_email', 'techby79@gmail.com');

        if ($superAdmin?->email) {
            $recipients->push($superAdmin->email);
        } elseif ($default !== '') {
            $recipients->push($default);
        }

        User::role(config('roles.admin'))->get(['email'])->each(function (?User $admin) use ($recipients): void {
            if ($admin?->email) {
                $recipients->push($admin->email);
            }
        });

        return $recipients->unique()->filter()->values();
    }
}
