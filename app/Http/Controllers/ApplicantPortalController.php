<?php

namespace App\Http\Controllers;

use App\Models\BeneficiaryApplication;
use App\Models\LivelihoodApplication;
use App\Models\StudentApplication;
use App\Models\ProgramQualificationRule;
use App\Support\ApplicationRequirements;
use App\Support\ApplicationDuplicate;
use App\Support\ApplicantNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ApplicantPortalController extends Controller
{
    private const DOCUMENT_TYPES = [
        'Valid barangay ID',
        'School enrollment document',
        'Proof of residency',
        'Report card / grades',
        'Certificate of indigency',
        'Medical certificate',
        'Senior citizen ID',
        'Project proposal',
        'Other supporting document',
    ];

    private const APPLICATION_MODELS = [
        'student' => StudentApplication::class,
        'beneficiary' => BeneficiaryApplication::class,
        'livelihood' => LivelihoodApplication::class,
    ];

    public function requirements(): JsonResponse
    {
        return response()->json([
            'data' => ProgramQualificationRule::query()->orderBy('program')->get(['program', 'required_documents']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = [];
        foreach (self::APPLICATION_MODELS as $type => $model) {
            foreach ($model::query()->where('user_id', $request->user()->id)->latest('submitted_at')->get() as $record) {
                $details = $record->safeData();
                $detailsLocked = $details === null;
                $details ??= [];
                $uploaded = \App\Support\ApplicationDocuments::available($details['Uploaded documents'] ?? []);
                $details['Uploaded documents'] = array_map(fn (array $document): array => Arr::except($document, ['path']), $uploaded);
                $program = $details['Assistance program'] ?? $record->program;
                $requirements = $detailsLocked ? ['required_documents' => []] : ApplicationRequirements::for($type, $program);
                $requiredDocuments = $requirements['required_documents'];
                $uploadedTypes = array_unique(array_column($uploaded, 'type'));
                $rows[] = [
                    'id' => $type . '-' . $record->id,
                    'type' => $type,
                    'reference' => $record->reference,
                    'program' => $type === 'livelihood' ? ($details['Support requested'] ?? $record->program) : $record->program,
                    'status' => $record->status,
                    'assistance_period' => $record->assistance_period,
                    'residency_status' => $record->residency_status,
                    'specimen_signature_status' => $record->specimen_signature_status,
                    'claiming_status' => $record->claiming_status,
                    'participation_status' => $record->participation_status,
                    'participation_progress' => $record->participation_progress,
                    'completion_status' => $record->completion_status,
                    'completion_date' => $record->completion_date?->format('Y-m-d'),
                    'data' => $details,
                    'details_locked' => $detailsLocked,
                    'required_documents' => $requiredDocuments,
                    'missing_documents' => array_values(array_diff($requiredDocuments, $uploadedTypes)),
                    'document_deadline' => $details['Document submission deadline'] ?? null,
                    'submitted_at' => $record->submitted_at?->toISOString(),
                ];
            }
        }

        usort($rows, fn (array $left, array $right): int => strtotime($right['submitted_at'] ?? '') <=> strtotime($left['submitted_at'] ?? ''));

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, ApplicationRecordController $records): JsonResponse
    {
        if (! in_array($request->input('type'), ['student', 'beneficiary', 'livelihood'], true)) {
            return response()->json(['message' => 'Applicants may submit student, beneficiary, or livelihood applications only.'], 422);
        }

        foreach (self::APPLICATION_MODELS as $model) {
            $hasOpenApplication = $model::query()->where('user_id', $request->user()->id)->whereNotIn('status', ['Released', 'Rejected'])->exists();
            if ($hasOpenApplication) {
                return response()->json(['message' => 'You already have an application under review. Check its missing requirements and deadline before starting another application.'], 422);
            }
        }

        $validatedUploads = $request->validate([
            'documents' => 'required|array|min:1|max:10',
            'documents.*.type' => 'required|string|in:' . implode(',', self::DOCUMENT_TYPES),
            'documents.*.file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        $totalUploadSize = array_sum(array_map(fn (array $document): int => $document['file']->getSize(), $validatedUploads['documents']));
        if ($totalUploadSize > 30 * 1024 * 1024) {
            return response()->json(['message' => 'The combined size of all documents must be 30 MB or less.'], 422);
        }

        $data = $request->input('data', []);
        if ($request->input('type') === 'student' && isset($data['Requested support']) && ! isset($data['Assistance program'], $data['Support requested'])) {
            $data['Support requested'] = $data['Requested support'];
            $request->merge(['data' => $data]);
        }

        $type = $request->input('type');
        $period = ApplicationDuplicate::applyPeriod($data, $type);
        $request->merge(['data' => $data]);
        $name = $type === 'livelihood'
            ? trim((string) ($data['Applicant / owner name'] ?? ''))
            : trim(implode(' ', array_filter([$data['First name'] ?? '', $data['Middle name'] ?? '', $data['Last name'] ?? ''])));
        $model = self::APPLICATION_MODELS[$type];
        $duplicate = null;

        if ($name !== '' && ! empty($data['Birth date'] ?? $data['Business / project name'] ?? null)) {
            $matches = ApplicationDuplicate::query($model, $type, $name, $data, $period);
            if ((clone $matches)->where('status', 'Released')->exists()) {
                return response()->json(['message' => 'Assistance for this applicant, program, and period has already been released. A new application may be submitted for a different period or program.'], 422);
            }
            $duplicate = $matches->first();
        }

        if ($duplicate) {
            if ((int) $duplicate->user_id !== (int) $request->user()->id) {
                return response()->json(['message' => 'A matching application is already on file. Please contact the barangay office to confirm its status.'], 422);
            }
            if ($duplicate->safeData() === null) {
                return response()->json(['message' => 'Application details are locked because the encryption key does not match. Contact the barangay administrator before uploading documents.'], 409);
            }

            $storedPaths = [];
            try {
                return DB::transaction(function () use ($duplicate, $type, $validatedUploads, &$storedPaths): JsonResponse {
                    $uploadedDocuments = $this->appendDocuments($duplicate, $validatedUploads['documents'], $storedPaths);

                    return response()->json([
                        'reference' => $duplicate->reference,
                        'type' => $type,
                        'program' => $type === 'livelihood' ? ($duplicate->safeData()['Support requested'] ?? $duplicate->program) : $duplicate->program,
                        'status' => $duplicate->status,
                        'data' => $duplicate->safeData() ?? [],
                        'submitted_at' => $duplicate->submitted_at?->toISOString(),
                        'documents' => $uploadedDocuments,
                        'already_submitted' => true,
                    ]);
                });
            } catch (Throwable $exception) {
                Storage::disk('local')->delete($storedPaths);
                throw $exception;
            }
        }

        $storedPaths = [];
        try {
            return DB::transaction(function () use ($request, $records, $type, $validatedUploads, &$storedPaths): JsonResponse {
                $response = $records->store($request);
                if ($response->getStatusCode() !== 201) return $response;

                $payload = $response->getData(true);
                $model = self::APPLICATION_MODELS[$type];
                $application = $model::query()->where('reference', $payload['reference'])->firstOrFail();
                $payload['documents'] = $this->appendDocuments($application, $validatedUploads['documents'], $storedPaths);
                $details = $application->safeData() ?? [];
                $program = $details['Assistance program'] ?? $details['Support requested'] ?? $application->program ?? 'assistance';
                ApplicantNotificationService::submitted($application->user_id, $application->reference, $program);
                $requirements = ApplicationRequirements::for($type, $program)['required_documents'];
                $uploadedTypes = array_unique(array_column(\App\Support\ApplicationDocuments::available($details['Uploaded documents'] ?? []), 'type'));
                ApplicantNotificationService::missingDocuments(
                    $application->user_id,
                    $application->reference,
                    array_values(array_diff($requirements, $uploadedTypes)),
                    $details['Document submission deadline'] ?? null
                );

                return response()->json($payload, 201);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }
    }

    public function uploadMissingDocuments(Request $request, string $reference): JsonResponse
    {
        $application = null;
        $type = null;
        foreach (self::APPLICATION_MODELS as $candidateType => $model) {
            $match = $model::query()->where('reference', $reference)->where('user_id', $request->user()->id)->first();
            if ($match) { $application = $match; $type = $candidateType; break; }
        }
        abort_unless($application, 404);

        $details = $application->safeData();
        if ($details === null) {
            return response()->json(['message' => 'Application details are locked because the encryption key does not match. Contact the barangay administrator before uploading documents.'], 409);
        }

        $validated = $request->validate([
            'documents' => 'required|array|min:1|max:10',
            'documents.*.type' => 'required|string|in:' . implode(',', self::DOCUMENT_TYPES),
            'documents.*.file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        $program = $details['Assistance program'] ?? $application->program;
        $required = ApplicationRequirements::for($type, $program)['required_documents'];
        $uploadedTypes = array_unique(array_column(\App\Support\ApplicationDocuments::available($details['Uploaded documents'] ?? []), 'type'));
        $missing = array_values(array_diff($required, $uploadedTypes));
        foreach ($validated['documents'] as $document) {
            if (! in_array($document['type'], $missing, true)) {
                return response()->json(['message' => 'You can upload only a document currently listed as missing.'], 422);
            }
        }

        $totalUploadSize = array_sum(array_map(fn (array $document): int => $document['file']->getSize(), $validated['documents']));
        if ($totalUploadSize > 30 * 1024 * 1024) return response()->json(['message' => 'The combined size of all documents must be 30 MB or less.'], 422);
        $storedPaths = [];
        try {
            $documents = DB::transaction(fn (): array => $this->appendDocuments($application, $validated['documents'], $storedPaths));
            $application->refresh();
            $details = $application->safeData() ?? [];
            $required = ApplicationRequirements::for($type, $details['Assistance program'] ?? $application->program)['required_documents'];
            $uploadedTypes = array_unique(array_column(\App\Support\ApplicationDocuments::available($details['Uploaded documents'] ?? []), 'type'));
            if (array_diff($required, $uploadedTypes)) {
                ApplicantNotificationService::missingDocuments(
                    $application->user_id,
                    $application->reference,
                    array_values(array_diff($required, $uploadedTypes)),
                    $details['Document submission deadline'] ?? null
                );
            } else {
                ApplicantNotificationService::documentsReceived($application->user_id, $application->reference);
            }
            return response()->json(['message' => 'Missing documents uploaded.', 'documents' => $documents]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }
    }

    private function appendDocuments($application, array $documents, array &$storedPaths): array
    {
        $uploadedDocuments = [];
        foreach ($documents as $document) {
            $file = $document['file'];
            $path = $file->store('application-documents/' . $application->reference, 'local');
            if (! $path) throw new \RuntimeException('Unable to store the uploaded document.');
            $storedPaths[] = $path;

            $uploadedDocuments[] = [
                'id' => (string) Str::uuid(),
                'type' => $document['type'],
                'name' => basename($file->getClientOriginalName()),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'path' => $path,
                'uploaded_at' => now()->toIso8601String(),
            ];
        }

        $details = $application->safeData();
        if ($details === null) throw new \RuntimeException('Application details became locked while documents were being uploaded.');
        $details['Uploaded documents'] = array_merge(\App\Support\ApplicationDocuments::available($details['Uploaded documents'] ?? []), $uploadedDocuments);
        $application->data = $details;
        $application->save();

        return array_map(fn (array $document): array => [
            'id' => $document['id'],
            'type' => $document['type'],
            'name' => $document['name'],
            'size' => $document['size'],
        ], $uploadedDocuments);
    }
}
