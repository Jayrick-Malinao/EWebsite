<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AnnouncementSmsDelivery;
use App\Support\PhilippineMobileNumberFormatter;
use Illuminate\Support\Facades\DB;

class AnnouncementSmsSender
{
    public function __construct(private UniSmsService $smsService) {}

    public function send(AnnouncementSmsDelivery $delivery, ?string $queueToken = null): string
    {
        $number = PhilippineMobileNumberFormatter::normalize(trim((string) $delivery->contact_number));

        $claimed = DB::transaction(function () use ($delivery, $number, $queueToken): bool {
            $announcement = Announcement::query()
                ->whereKey($delivery->announcement_id)
                ->lockForUpdate()
                ->first();

            if (! $announcement) {
                return false;
            }

            $candidate = $announcement->smsDeliveries()
                ->whereKey($delivery->id)
                ->where('status', 'Prepared')
                ->whereNull('attempt_started_at')
                ->when($queueToken !== null, fn ($query) => $query->where('queue_token', $queueToken));

            if (! $candidate->exists()) {
                return false;
            }

            $alreadyAttempted = $announcement->smsDeliveries()
                ->where('id', '!=', $delivery->id)
                ->where('status', '!=', 'Prepared')
                ->get(['contact_number'])
                ->contains(fn (AnnouncementSmsDelivery $other): bool => PhilippineMobileNumberFormatter::normalize(
                    trim((string) $other->contact_number)
                ) === $number
                );

            if ($alreadyAttempted) {
                $candidate->update([
                    'status' => 'Failed',
                    'failure_reason' => 'A delivery for this number has already been processed for this announcement.',
                    'queue_token' => null,
                ]);

                return false;
            }

            return $candidate->update([
                'status' => 'Unknown',
                'attempt_started_at' => now(),
                'failure_reason' => 'Submission started; provider acceptance is not yet confirmed.',
                'queue_token' => null,
            ]) === 1;
        });

        if (! $claimed) {
            return 'skipped';
        }

        if (! PhilippineMobileNumberFormatter::isValid($number)) {
            $delivery->update([
                'status' => 'Failed',
                'failure_reason' => trim((string) $delivery->contact_number) === ''
                    ? 'No valid recipient contact number is recorded.'
                    : 'The recipient contact number is not a valid Philippine mobile number.',
                'sent_at' => null,
            ]);

            return 'failed';
        }

        $announcement = $delivery->announcement;

        // Remove URLs from SMS content only.
        // The original announcement remains unchanged in the database.
        $title = $this->removeUrls((string) $announcement->title);
        $body = $this->removeUrls((string) $announcement->message);

        $message = 'BARANGAY ESPERANZA HEALTH CENTER '
            .strtoupper((string) $announcement->priority).': '.$title.' '.$body;
        $message = trim(preg_replace('/\s+/u', ' ', $message) ?? $message);
        $message = strtr($message, [
            '‘' => "'", '’' => "'", '“' => '"', '”' => '"',
            '–' => '-', '—' => '-', '…' => '...', '€' => 'EUR', '™' => '(TM)',
        ]);

        if (preg_match('/[^\x20-\x7E\p{Latin}‘’“”…–—€™]|[ßæÆøØ]/u', $message) !== 0) {
            $delivery->update([
                'status' => 'Failed',
                'sent_at' => null,
                'failure_reason' => 'The SMS contains characters unsupported by UniSMS. Edit the announcement to use supported text.',
            ]);

            return 'failed';
        }

        $limit = strpbrk($message, '^{}[]~\\|') === false ? 670 : 335;

        if (mb_strlen($message) > $limit) {
            $delivery->update([
                'status' => 'Failed',
                'sent_at' => null,
                'failure_reason' => "The SMS exceeds the UniSMS limit of {$limit} characters. Shorten the announcement before sending.",
            ]);

            return 'failed';
        }

        $result = $this->smsService->send($number, $message, $delivery->id);

        if (($result['success'] ?? false) === true) {
            $delivery->update([
                'status' => 'Pending',
                'sent_at' => now(),
                'failure_reason' => null,
                'provider_reference' => $result['message_id'],
                'provider_status' => $result['provider_status'],
                'provider_http_status' => $result['http_status'],
            ]);

            return 'accepted';
        }

        $uncertain = $result['outcome_uncertain'] ?? false;

        $delivery->update([
            'status' => $uncertain ? 'Unknown' : 'Failed',
            'sent_at' => null,
            'provider_reference' => $result['message_id'] ?? null,
            'provider_status' => $result['provider_status'] ?? null,
            'provider_http_status' => $result['http_status'] ?? null,
            'failure_reason' => mb_substr(
                (string) ($result['message'] ?? 'UniSMS did not accept the SMS request.'),
                0,
                5000
            ),
        ]);

        return $uncertain ? 'unknown' : 'failed';
    }

    /**
     * Remove HTTP, HTTPS, and www URLs from SMS content.
     */
    private function removeUrls(string $text): string
    {
        $text = preg_replace(
            '/(?:https?:\/\/|www\.)\S+/iu',
            '',
            $text
        ) ?? $text;

        // Clean up extra spaces left after removing URLs.
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
