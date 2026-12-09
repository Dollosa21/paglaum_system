<?php

namespace App\Http\Controllers;

use App\Models\BeneficiaryApplication;
use App\Models\LivelihoodApplication;
use App\Models\StudentApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ApplicationDocumentController extends Controller
{
    private const APPLICATION_MODELS = [
        'student' => StudentApplication::class,
        'beneficiary' => BeneficiaryApplication::class,
        'livelihood' => LivelihoodApplication::class,
    ];

    public function view(Request $request, string $record, string $document)
    {
        abort_unless(in_array($request->user()?->role, ['administrator', 'staff'], true), 403);
        abort_unless(preg_match('/^(student|beneficiary|livelihood)-(\d+)$/', $record, $matches), 404);

        $type = $matches[1];
        $application = self::APPLICATION_MODELS[$type]::query()->findOrFail((int) $matches[2]);
        $details = $application->safeData();
        if ($details === null) {
            return response()->json(['message' => 'Application documents cannot be listed until the original encryption key is restored.'], 409);
        }
        $attachment = collect($details['Uploaded documents'] ?? [])->firstWhere('id', $document);
        abort_unless(is_array($attachment) && isset($attachment['path']) && is_string($attachment['path']) && $attachment['path'] !== '', 404);

        $expectedDirectory = 'application-documents/'.$application->reference.'/';
        $path = str_replace('\\', '/', $attachment['path']);
        abort_unless(Str::startsWith($path, $expectedDirectory) && ! in_array('..', explode('/', $path), true), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $filename = basename(str_replace('\\', '/', (string) ($attachment['name'] ?? 'supporting-document')));
        $filename = preg_replace('/[\r\n"\\\\]+/', '_', $filename) ?: 'supporting-document';
        $mime = match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => $attachment['mime'] ?? null,
        };
        abort_unless(in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true), 404);

        return $disk->response(
            $path,
            $filename,
            [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
            ],
            'inline',
        );
    }
}
