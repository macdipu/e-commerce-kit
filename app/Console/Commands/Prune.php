<?php

namespace App\Console\Commands;

use App\Domain\Cart\Models\Cart;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Fraud\Models\OtpCode;
use App\Domain\Fraud\Models\RiskAssessment;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\OrderSync\Models\OrderSyncDelivery;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Http\Controllers\Admin\LandingVideoController;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

/**
 * Housekeeping + data-retention policy. Scheduled hourly (routes/console.php).
 *  - incomplete checkouts idle for 2 hours become "abandoned"
 *  - personal data older than the retention period is deleted
 *  - saved courier records older than their 10 days (Settings → Courier records) are deleted
 */
#[Signature('ecom:prune')]
#[Description('Mark abandoned checkouts and delete old personal data (retention policy).')]
class Prune extends Command
{
    public function handle(): int
    {
        $abandoned = CheckoutSession::query()->where('status', 'started')
            ->where('updated_at', '<', now()->subHours(2))->update(['status' => 'abandoned']);

        $days = fn (string $key, int $default) => max(1, (int) settings('retention.'.$key, $default));

        $checkouts = CheckoutSession::query()->whereIn('status', CheckoutSession::UNORDERED_STATUSES)
            ->where('updated_at', '<', now()->subDays($days('incomplete_checkouts_days', 90)))->delete();
        $otp = OtpCode::query()->where('created_at', '<', now()->subDay())->delete();
        $risk = RiskAssessment::query()->where('created_at', '<', now()->subDays($days('risk_assessments_days', 365)))->delete();
        $courier = CourierHistory::query()->where('fetched_at', '<', now()->subDays(CourierHistoryService::cacheDays()))->delete();
        $sms = SmsMessage::query()->where('created_at', '<', now()->subDays($days('sms_log_days', 180)))->delete();
        EmailMessage::query()->where('created_at', '<', now()->subDays($days('sms_log_days', 180)))->delete();

        foreach (['sending_usage' => 'day', 'sending_alerts' => 'starts_on'] as $table => $column) {
            DB::table($table)->where($column, '<', now()->subDays(400)->toDateString())->delete();
        }

        // EcomDrive webhook receipts (only needed to spot repeats; EcomDrive retries for a day)
        // and the send log of incomplete checkouts that are themselves gone.
        OrderSyncDelivery::query()->where('created_at', '<', now()->subDays(30))->delete();
        OrderSyncRecord::query()->where('subject_type', OrderSyncRecord::CHECKOUT)
            ->whereNotIn('subject_id', CheckoutSession::query()->select('id'))->delete();

        // Carts past their 30 days: the shopper's browser has forgotten them too.
        Cart::query()->where('expires_at', '<', now()->subDay())->delete();

        // Phones whose sign-in ran out.
        PersonalAccessToken::query()->where('expires_at', '<', now()->subDay())->delete();

        // Photos picked in a form that was never sent.
        $temporary = FileUploadConfiguration::storage();
        foreach (FileUploadConfiguration::isUsingS3() ? [] : $temporary->files(FileUploadConfiguration::path()) as $file) {
            if ($temporary->lastModified($file) < now()->subDay()->getTimestamp()) {
                $temporary->delete($file);
            }
        }

        // Landing page video uploads that never finished (pieces left behind).
        foreach (glob(LandingVideoController::partsDir().'/*.part') ?: [] as $part) {
            if (filemtime($part) < now()->subDay()->getTimestamp()) {
                @unlink($part);
            }
        }

        // Admin → Resource usage: a month of history; who was counted, one day.
        DB::table('resource_usage')->where('slot', '<', now()->subDays(ResourceSample::KEEP_DAYS))->delete();
        DB::table('resource_samples')->where('taken_at', '<', now()->subDays(ResourceSample::KEEP_DAYS))->delete();
        DB::table('resource_visitors')->where('slot', '<', now()->subDay())->delete();

        // Dashboard visitor rows (random daily ids, no personal data): a bit over a year is enough.
        DB::table('store_visits')->where('day', '<', now()->subDays(400)->toDateString())->delete();

        $this->components->info("Abandoned: {$abandoned}. Deleted — checkouts: {$checkouts}, OTP codes: {$otp}, risk checks: {$risk}, SMS log: {$sms}, courier records: {$courier}.");

        return self::SUCCESS;
    }
}
