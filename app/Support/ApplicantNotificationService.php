<?php

namespace App\Support;

use App\Models\ApplicantNotification;

class ApplicantNotificationService
{
    public static function send(?int $applicantId, ?string $reference, string $category, string $titleEn, string $messageEn, string $titleFil, string $messageFil): void
    {
        if (! $applicantId) return;

        ApplicantNotification::query()->create([
            'applicant_account_id' => $applicantId,
            'application_reference' => $reference,
            'category' => $category,
            'title_en' => $titleEn,
            'message_en' => $messageEn,
            'title_fil' => $titleFil,
            'message_fil' => $messageFil,
        ]);
    }

    public static function submitted(int $applicantId, string $reference, string $program): void
    {
        self::send(
            $applicantId,
            $reference,
            'submitted',
            'Application submitted',
            "Your {$program} application was submitted and is waiting for review.",
            'Naipasa ang aplikasyon',
            "Naipasa na ang iyong aplikasyon para sa {$program} at naghihintay na ng pagsusuri."
        );
    }

    public static function missingDocuments(int $applicantId, string $reference, array $missing, ?string $deadline): void
    {
        if (! $missing) return;

        $documents = implode(', ', $missing);
        $deadlineText = $deadline ? ' Submit them by ' . $deadline . '.' : ' Please check your application for the submission deadline.';
        $deadlineTextFil = $deadline ? ' Ipasa ang mga ito bago sumapit ang ' . $deadline . '.' : ' Tingnan ang iyong aplikasyon para sa takdang araw ng pagpasa.';
        self::send(
            $applicantId,
            $reference,
            'missing_documents',
            'Documents still needed',
            "Your application is missing: {$documents}.{$deadlineText}",
            'May kulang pang dokumento',
            "Hindi pa naipapasa ang: {$documents}.{$deadlineTextFil}"
        );
    }

    public static function documentsReviewed(int $applicantId, string $reference, int $verifiedCount): void
    {
        self::send(
            $applicantId,
            $reference,
            'documents_reviewed',
            'Documents reviewed',
            $verifiedCount > 0 ? "The barangay reviewed and verified {$verifiedCount} document(s) on your application." : 'The barangay reviewed the documents on your application.',
            'Nasuri ang mga dokumento',
            $verifiedCount > 0 ? "Nasuri at napatunayan ng barangay ang {$verifiedCount} dokumento sa iyong aplikasyon." : 'Nasuri ng barangay ang mga dokumento sa iyong aplikasyon.'
        );
    }

    public static function reviewUpdated(int $applicantId, string $reference): void
    {
        self::send(
            $applicantId,
            $reference,
            'review',
            'Application review updated',
            'The barangay added an update to your application review. Open your application to read the latest review note.',
            'May update sa pagsusuri',
            'May idinagdag na update ang barangay sa pagsusuri ng iyong aplikasyon. Buksan ang aplikasyon para mabasa ang pinakabagong paalala.'
        );
    }

    public static function recordStatusUpdated(int $applicantId, string $reference, string $summary): void
    {
        self::send(
            $applicantId,
            $reference,
            'review',
            'Application record updated',
            "The barangay updated your application record: {$summary}.",
            'Na-update ang tala ng aplikasyon',
            "Na-update ng barangay ang tala ng iyong aplikasyon: {$summary}."
        );
    }

    public static function documentsReceived(int $applicantId, string $reference): void
    {
        self::send(
            $applicantId,
            $reference,
            'documents_received',
            'Documents received',
            'Your newly submitted documents were received and added to your application.',
            'Natanggap ang mga dokumento',
            'Natanggap at idinagdag na sa iyong aplikasyon ang mga bagong dokumentong ipinasa mo.'
        );
    }

    public static function statusChanged(int $applicantId, string $reference, string $program, string $status, array $details): void
    {
        if ($status === 'Ready for Release') {
            $date = $details['Release date'] ?? null;
            self::send(
                $applicantId,
                $reference,
                'release_ready',
                'Assistance ready for release',
                $date ? "Your {$program} assistance is ready for release on {$date}." : "Your {$program} assistance is ready for release. Check the portal for release details.",
                'Handa na ang tulong para ipamahagi',
                $date ? "Handa nang ipamahagi ang iyong tulong para sa {$program} sa {$date}." : "Handa nang ipamahagi ang iyong tulong para sa {$program}. Tingnan ang portal para sa detalye."
            );
            return;
        }

        if ($status === 'Released') {
            $date = $details['Release date'] ?? null;
            self::send(
                $applicantId,
                $reference,
                'released',
                'Assistance released',
                $date ? "Your {$program} assistance was recorded as released on {$date}." : "Your {$program} assistance was recorded as released.",
                'Naipamahagi na ang tulong',
                $date ? "Naitala na naipamahagi ang iyong tulong para sa {$program} noong {$date}." : "Naitala na naipamahagi ang iyong tulong para sa {$program}."
            );
            return;
        }

        $statusEn = match ($status) {
            'Approved' => 'approved',
            'Rejected' => 'not approved',
            default => strtolower($status),
        };
        $statusFil = match ($status) {
            'Pending' => 'nakabinbin at sinusuri',
            'Approved' => 'naaprubahan',
            'Rejected' => 'hindi naaprubahan',
            default => strtolower($status),
        };
        $note = trim((string) ($details['Review note'] ?? ''));
        $messageEn = "Your {$program} application is now {$statusEn}." . ($note !== '' ? " Review note: {$note}" : '');
        $messageFil = "Ang aplikasyon mo para sa {$program} ay {$statusFil} na." . ($note !== '' ? " Paalala: {$note}" : '');

        self::send($applicantId, $reference, 'review', 'Application reviewed', $messageEn, 'Nasuri ang aplikasyon', $messageFil);
    }
}
