<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BeneficiaryApplication;
use App\Models\LivelihoodApplication;
use App\Models\ProgramQualificationRule;
use App\Models\ProgramRecord;
use App\Models\StudentApplication;
use App\Support\ApplicationRequirements;
use App\Support\ApplicationDocuments;
use App\Support\ApplicationDuplicate;
use App\Support\ApplicantNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProgramManagementController extends Controller
{
    private const APPLICATION_MODELS = [
        'student' => StudentApplication::class,
        'beneficiary' => BeneficiaryApplication::class,
        'livelihood' => LivelihoodApplication::class,
    ];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'type' => 'nullable|in:student,beneficiary,livelihood,attendance,training',
            'q' => 'nullable|string|max:150',
            'status' => 'nullable|string|max:30',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $type = $filters['type'] ?? null;
        $term = trim($filters['q'] ?? '');

        if (isset(self::APPLICATION_MODELS[$type])) {
            $model = self::APPLICATION_MODELS[$type];
            $query = $model::query();
            if (! empty($filters['status'])) $query->where('status', $filters['status']);
            if ($term !== '') $query->where(fn (Builder $builder) => $builder
                ->where('full_name', 'like', "%{$term}%")
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhere($type === 'livelihood' ? 'project_name' : 'program', 'like', "%{$term}%"));

            $page = $query->latest('submitted_at')->paginate($filters['per_page'] ?? 50)->withQueryString();
            $page->getCollection()->transform(fn ($record) => $this->applicationPayload($type, $record));

            return response()->json([
                'data' => $page->items(),
                'links' => ['first' => $page->url(1), 'last' => $page->url($page->lastPage()), 'prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            ]);
        }

        if (in_array($type, ['attendance', 'training'], true)) {
            $query = ProgramRecord::query()->where('type', $type);
            if ($type === 'attendance') $query->with('user:id,name');
            if (! empty($filters['status'])) $query->where('status', $filters['status']);
            if ($term !== '') $query->where(fn (Builder $builder) => $builder
                ->where('full_name', 'like', "%{$term}%")
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhere('program', 'like', "%{$term}%")
                ->orWhere('data->activity', 'like', "%{$term}%"));

            $page = $query->latest('submitted_at')->paginate($filters['per_page'] ?? 50)->withQueryString();
            if ($type === 'attendance') {
                $page->getCollection()->transform(function (ProgramRecord $record): array {
                    $row = $record->toArray();
                    $row['recorded_by'] = $record->user?->name ?? 'Unknown staff';
                    unset($row['user']);
                    return $row;
                });
            }
            return response()->json(['data' => $page->items(), 'links' => ['first' => $page->url(1), 'last' => $page->url($page->lastPage()), 'prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()], 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
        }

        return response()->json(['message' => 'Choose a student, beneficiary, livelihood, attendance, or training record type.'], 422);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:student,beneficiary,livelihood,attendance,training',
            'data' => 'required|array',
        ]);
        $type = $validated['type'];
        $data = $validated['data'];
        if ($request->user()->role === 'staff' && ! in_array($type, ['student', 'beneficiary', 'livelihood', 'attendance'], true)) abort(403, 'Staff may register walk-in applicants and record attendance, but cannot schedule training.');
        if ($type === 'training' && $request->user()->role !== 'administrator') abort(403);

        $rules = match ($type) {
            'student' => [
                'data.First name' => 'required|string|max:100',
                'data.Middle name' => 'nullable|string|max:100',
                'data.Last name' => 'required|string|max:100',
                'data.Birth date' => 'required|date|before:today',
                'data.Contact number' => 'required|string|max:30',
                'data.Complete address' => 'required|string|max:255',
                'data.School name' => 'required|string|max:180',
                'data.Grade / year level' => 'required|string|max:80',
                'data.Assistance program' => 'required|string|exists:program_qualification_rules,program',
                'data.Requested assistance' => 'required|string|max:180',
            ],
            'beneficiary' => [
                'data.First name' => 'required|string|max:100',
                'data.Middle name' => 'nullable|string|max:100',
                'data.Last name' => 'required|string|max:100',
                'data.Birth date' => 'required|date|before:today',
                'data.Contact number' => 'required|string|max:30',
                'data.Complete address' => 'required|string|max:255',
                'data.Assistance program' => 'required|string|exists:program_qualification_rules,program',
                'data.Requested assistance' => 'required|string|max:180',
            ],
            'livelihood' => [
                'data.Applicant / owner name' => 'required|string|max:150',
                'data.Contact number' => 'required|string|max:30',
                'data.Business type' => 'required|string|max:100',
                'data.Business / project name' => 'required|string|max:150',
                'data.Business location' => 'required|string|max:255',
                'data.Estimated capital' => 'required|numeric|min:0|max:999999999.99',
                'data.Expected workers' => 'required|integer|min:0|max:10000',
                'data.Support requested' => 'required|string|max:180',
                'data.Project description' => 'required|string|max:2000',
            ],
            'attendance' => [
                'data.participantReference' => 'required|string|max:32',
                'data.activity' => 'required|string|max:150',
                'data.date' => 'required|date',
                'data.status' => 'required|in:Present,Absent,Late',
                'data.trainingReference' => 'nullable|string|max:32',
            ],
            'training' => [
                'data.title' => 'required|string|max:150',
                'data.program' => 'required|string|max:150',
                'data.date' => 'required|date',
                'data.time' => 'nullable|date_format:H:i',
                'data.capacity' => 'nullable|integer|min:1|max:500',
                'data.location' => 'required|string|max:180',
            ],
        };
        $request->validate($rules);
        $request->validate(['data.Assistance period' => 'nullable|string|max:120']);

        if (isset(self::APPLICATION_MODELS[$type])) return $this->storeApplication($request, $type, $data);
        if ($type === 'attendance') return $this->storeAttendance($request, $data);

        $record = ProgramRecord::create([
            'user_id' => $request->user()->id,
            'type' => 'training',
            'reference' => 'TRN-' . Str::upper(Str::random(8)),
            'full_name' => $data['title'],
            'program' => $data['program'],
            'status' => 'Scheduled',
            'data' => $data,
        ]);
        $this->audit($request, 'training.created', 'training', $record->id, $record->reference);

        return response()->json($record, 201);
    }

    private function storeApplication(Request $request, string $type, array $data)
    {
        $documentInput = $request->validate([
            'data.Received documents' => 'sometimes|array|max:20',
            'data.Received documents.*' => 'required|string|max:150|distinct',
        ]);
        $receivedDocuments = $documentInput['data']['Received documents'] ?? [];
        $allowedDocuments = ApplicationRequirements::for(
            $type,
            $data['Assistance program'] ?? $data['Support requested'] ?? null,
        )['required_documents'];
        if ($invalidDocuments = array_diff($receivedDocuments, $allowedDocuments)) {
            return response()->json(['message' => 'Choose only the required documents listed for this application.'], 422);
        }
        $data['Received documents'] = array_values($receivedDocuments);
        $period = ApplicationDuplicate::applyPeriod($data, $type);

        $name = in_array($type, ['student', 'beneficiary'], true)
            ? trim(implode(' ', array_filter([$data['First name'], $data['Middle name'] ?? '', $data['Last name']])))
            : trim($data['Applicant / owner name']);
        $model = self::APPLICATION_MODELS[$type];
        $matches = ApplicationDuplicate::query($model, $type, $name, $data, $period);
        $released = (clone $matches)->where('status', 'Released')->first();
        if ($released) return response()->json(['message' => 'Assistance for this applicant, program, and period has already been released.'], 422);
        $duplicate = $matches->first();
        if ($duplicate) return response()->json(['message' => 'A matching application already exists (' . $duplicate->reference . ').'], 422);

        $record = $model::create([
            'user_id' => null,
            'reference' => ($type === 'student' ? 'STU-' : ($type === 'beneficiary' ? 'BEN-' : 'LIV-')) . Str::upper(Str::random(8)),
            'full_name' => $name,
            'birth_date' => $data['Birth date'] ?? null,
            'program' => in_array($type, ['student', 'beneficiary'], true) ? $data['Assistance program'] : $data['Support requested'],
            'assistance_period' => $period,
            'project_name' => $type === 'livelihood' ? $data['Business / project name'] : null,
            'status' => 'Pending',
            'data' => $data,
        ]);
        $this->audit($request, 'application.created', $type, $record->id, $record->reference);

        return response()->json($this->applicationPayload($type, $record), 201);
    }

    private function storeAttendance(Request $request, array $data)
    {
        $participant = null;
        $participantType = null;
        foreach (self::APPLICATION_MODELS as $candidateType => $model) {
            $participant = $model::query()->where('reference', $data['participantReference'])->first();
            if ($participant) {
                $participantType = $candidateType;
                break;
            }
        }
        if (! $participant) return response()->json(['message' => 'Select a registered student, beneficiary, or livelihood participant.'], 422);

        $data['participantName'] = $participant->full_name;
        $data['participantType'] = $participantType;
        $data['beneficiaryReference'] = in_array($participantType, ['student', 'beneficiary'], true) ? $participant->reference : null;
        if (! empty($data['trainingReference'])) {
            $training = ProgramRecord::query()->where('type', 'training')->where('reference', $data['trainingReference'])->first();
            if (! $training) return response()->json(['message' => 'Select a valid scheduled training.'], 422);
            $data['activity'] = $training->data['title'];
            $data['program'] = $training->program;
        }

        return DB::transaction(function () use ($request, $data, $participant): \Illuminate\Http\JsonResponse {
            $record = ProgramRecord::query()->where('type', 'attendance')
                ->where('data->participantReference', $participant->reference)
                ->where('data->activity', $data['activity'])
                ->where('data->date', $data['date'])
                ->first();
            if ($record) {
                $record->data = array_merge($record->data ?? [], $data);
                $record->status = $data['status'];
                $record->user_id = $request->user()->id;
                $record->save();
                $this->audit($request, 'attendance.updated', 'attendance', $record->id, $record->reference, ['status' => $record->status]);
                return response()->json($record);
            }

            $record = ProgramRecord::create([
                'user_id' => $request->user()->id,
                'type' => 'attendance',
                'reference' => 'ATT-' . Str::upper(Str::random(8)),
                'full_name' => $participant->full_name,
                'program' => $data['program'] ?? $data['activity'],
                'status' => $data['status'],
                'data' => $data,
            ]);
            $this->audit($request, 'attendance.created', 'attendance', $record->id, $record->reference, ['status' => $record->status]);
            return response()->json($record, 201);
        });
    }

    public function update(Request $request, string $record)
    {
        abort_unless(in_array($request->user()?->role, ['administrator', 'staff'], true), 403);
        if (preg_match('/^(student|beneficiary|livelihood)-(\d+)$/', $record, $matches)) {
            return $this->updateApplication($request, $matches[1], (int) $matches[2]);
        }
        if (! preg_match('/^(attendance|training)-(\d+)$/', $record, $matches)) abort(404);
        if ($matches[1] === 'training' && $request->user()?->role !== 'administrator') abort(403);

        $entry = ProgramRecord::query()->where('type', $matches[1])->findOrFail((int) $matches[2]);
        $allowedStatuses = $entry->type === 'training' ? 'Scheduled,Completed,Cancelled' : 'Present,Absent,Late';
        $validated = $request->validate(['status' => 'sometimes|required|in:' . $allowedStatuses, 'data' => 'sometimes|required|array']);
        $previousStatus = $entry->status;
        if (isset($validated['status'])) $entry->status = $validated['status'];
        if (isset($validated['data'])) $entry->data = array_merge($entry->data ?? [], $validated['data']);
        $entry->save();
        $this->audit($request, 'record.updated', $entry->type, $entry->id, $entry->reference, ['from' => $previousStatus, 'to' => $entry->status]);

        return response()->json($entry);
    }

    public function verifyDocuments(Request $request, string $record)
    {
        abort_unless(in_array($request->user()?->role, ['administrator', 'staff'], true), 403);
        if (! preg_match('/^(student|beneficiary|livelihood)-(\d+)$/', $record, $matches)) abort(404);

        $type = $matches[1];
        $application = self::APPLICATION_MODELS[$type]::query()->findOrFail((int) $matches[2]);
        $details = $application->safeData();
        if ($details === null) {
            return response()->json(['message' => 'Application details are locked because the encryption key does not match. Restore the original APP_KEY before reviewing documents.'], 409);
        }
        $validated = $request->validate([
            'verifiedRequirements' => 'present|array|max:20',
            'verifiedRequirements.*' => 'required|string|max:150|distinct',
            'receivedDocuments' => 'sometimes|array|max:20',
            'receivedDocuments.*' => 'required|string|max:150|distinct',
            'attendanceReference' => 'nullable|string|max:32',
        ]);
        $uploadedTypes = array_values(array_unique(array_column(ApplicationDocuments::available($details['Uploaded documents'] ?? []), 'type')));
        $unuploaded = array_values(array_diff($validated['verifiedRequirements'], $uploadedTypes));
        if ($unuploaded) {
            return response()->json(['message' => 'Only documents uploaded with this application can be marked verified.'], 422);
        }

        $previouslyReceived = array_values(array_unique($details['Received documents'] ?? []));
        if (array_key_exists('receivedDocuments', $validated)) {
            if ($application->user_id !== null && $validated['receivedDocuments']) {
                return response()->json(['message' => 'The received-document checklist is only for walk-in applications.'], 422);
            }
            $allowedReceived = ApplicationRequirements::for(
                $type,
                $details['Assistance program'] ?? $details['Support requested'] ?? $application->program,
            )['required_documents'];
            $invalidReceived = array_diff($validated['receivedDocuments'], $allowedReceived);
            if ($invalidReceived) {
                return response()->json(['message' => 'Choose only the required documents listed for this walk-in application.'], 422);
            }
            $details['Received documents'] = array_values($validated['receivedDocuments']);
        }
        $receivedChanged = $previouslyReceived !== array_values(array_unique($details['Received documents'] ?? []));

        $requiredActivity = ApplicationRequirements::for(
            $type,
            $details['Assistance program'] ?? $details['Support requested'] ?? $application->program,
        )['required_activity'];
        $attendance = null;
        $orientationDocumentTypes = array_values(array_unique(array_merge(
            $validated['verifiedRequirements'],
            $application->user_id === null ? ($details['Received documents'] ?? []) : [],
        )));
        if ($requiredActivity && $orientationDocumentTypes) {
            if (empty($validated['attendanceReference'])) {
                return response()->json(['message' => 'Record the applicant as Present or Late at the orientation before pre-approving documents.'], 422);
            }

            $attendance = ProgramRecord::query()->where('type', 'attendance')
                ->where('reference', $validated['attendanceReference'])
                ->whereIn('status', ['Present', 'Attended', 'Late'])
                ->where(function (Builder $query) use ($application): void {
                    $query->where('data->participantReference', $application->reference)
                        ->orWhere('data->beneficiaryReference', $application->reference);
                })->first();

            $activity = trim((string) ($attendance?->data['activity'] ?? ''));
            if (! $attendance || mb_strtolower($activity) !== mb_strtolower(trim($requiredActivity))) {
                return response()->json(['message' => 'Choose a Present or Late attendance record for the required orientation before pre-approving documents.'], 422);
            }
        }

        $previouslyVerified = $details['verifiedRequirements'] ?? [];
        $previousAttendanceReference = $details['Pre-approved attendance reference'] ?? null;
        $details['verifiedRequirements'] = array_values($validated['verifiedRequirements']);
        $details['Documents checked by'] = $request->user()->name;
        $details['Documents checked at'] = now()->toIso8601String();
        $details['Pre-approved attendance reference'] = $attendance?->reference;
        $details['Pre-approved at orientation by'] = $attendance ? $request->user()->name : null;
        $details['Pre-approved at orientation at'] = $attendance ? now()->toIso8601String() : null;
        $application->data = $details;
        $application->save();

        if ($previouslyVerified !== $details['verifiedRequirements'] || $previousAttendanceReference !== $details['Pre-approved attendance reference'] || $receivedChanged) {
            $this->audit($request, 'application.documents_verified', $type, $application->id, $application->reference, [
                'verified' => $details['verifiedRequirements'],
                'received' => $details['Received documents'] ?? [],
                'attendance_reference' => $attendance?->reference,
                'orientation' => $requiredActivity,
            ]);
            if ($application->user_id !== null) {
                ApplicantNotificationService::documentsReviewed(
                    $application->user_id,
                    $application->reference,
                    count($details['verifiedRequirements'])
                );
            }
        }

        return response()->json($this->applicationPayload($type, $application));
    }

    private function updateApplication(Request $request, string $type, int $id)
    {
        $staff = $request->user()?->role === 'staff';
        $application = self::APPLICATION_MODELS[$type]::query()->findOrFail($id);
        $previousDetails = $application->safeData();
        if ($previousDetails === null) {
            return response()->json(['message' => 'Application details are locked because the encryption key does not match. Restore the original APP_KEY before changing this record.'], 409);
        }
        $validated = $request->validate([
            'status' => 'sometimes|required|in:Pending,Approved,Rejected,Ready for Release,Released',
            'data' => 'sometimes|required|array',
            'data.Review note' => 'sometimes|nullable|string|max:1000',
            'data.Approved attendance reference' => 'sometimes|nullable|string|max:32',
            'data.verifiedRequirements' => 'sometimes|array',
            'data.verifiedRequirements.*' => 'required|string|max:150',
            'data.Release amount' => 'sometimes|nullable|numeric|min:0|max:9999999999.99',
            'data.Release date' => 'sometimes|nullable|date',
            'residency_status' => 'sometimes|required|in:Pending Verification,Verified,Not Verified',
            'residency_notes' => 'sometimes|nullable|string|max:2000',
            'specimen_signature_status' => 'sometimes|required|in:Pending Verification,Verified,Not Verified',
            'specimen_signature_notes' => 'sometimes|nullable|string|max:2000',
            'claiming_status' => 'sometimes|required|in:Not yet released,Unclaimed,Claimed,Rescheduled',
            'participation_status' => $type === 'livelihood' ? 'sometimes|required|in:Registered,In Training,Completed,Dropped' : 'prohibited',
            'participation_progress' => $type === 'livelihood' ? 'sometimes|nullable|integer|min:0|max:100' : 'prohibited',
            'completion_status' => $type === 'livelihood' ? 'sometimes|required|in:Not completed,Completed' : 'prohibited',
            'completion_date' => $type === 'livelihood' ? 'sometimes|nullable|date' : 'prohibited',
        ]);
        if ($staff) {
            $allowed = ['residency_status', 'residency_notes', 'specimen_signature_status', 'specimen_signature_notes', 'claiming_status'];
            if ($type === 'livelihood') $allowed = array_merge($allowed, ['participation_status', 'participation_progress', 'completion_status', 'completion_date']);
            if (isset($validated['status']) || isset($validated['data'])
                || array_diff(array_keys($validated), $allowed)) {
                return response()->json(['message' => 'Staff may update residency, specimen-signature, claiming, and livelihood participation records only.'], 403);
            }
        }
        if (array_key_exists('Assistance period', $validated['data'] ?? [])
            && ($validated['data']['Assistance period'] ?? null) !== ($previousDetails['Assistance period'] ?? null)) {
            return response()->json(['message' => 'The assistance period cannot be changed after the application is submitted.'], 422);
        }
        foreach (['verifiedRequirements', 'Received documents', 'Documents checked by', 'Documents checked at', 'Pre-approved attendance reference', 'Pre-approved at orientation by', 'Pre-approved at orientation at'] as $protectedKey) {
            if (array_key_exists($protectedKey, $validated['data'] ?? [])
                && ($validated['data'][$protectedKey] ?? null) !== ($previousDetails[$protectedKey] ?? null)) {
                return response()->json(['message' => 'Use the document pre-approval step to record orientation verification.'], 422);
            }
        }
        $details = array_merge($previousDetails, $validated['data'] ?? []);
        $oldStatus = $application->status;
        $newStatus = $validated['status'] ?? $oldStatus;

        if ($newStatus === 'Rejected' && trim((string) ($details['Review note'] ?? '')) === '') {
            return response()->json(['message' => 'Add a review note before rejecting an application.'], 422);
        }
        if ($newStatus === 'Approved') {
            $eligibility = $this->applicationApprovalEligibility($application, $details);
            if (! $eligibility['eligible']) return response()->json(['message' => $eligibility['message'], 'eligibility' => $eligibility], 422);
        }
        if ($newStatus === 'Ready for Release' && $oldStatus !== 'Approved') {
            return response()->json(['message' => 'Approve the application before marking it Ready for Release.'], 422);
        }
        if ($newStatus === 'Released') {
            if (! in_array($oldStatus, ['Approved', 'Ready for Release'], true)) return response()->json(['message' => 'Approve the application before recording a release.'], 422);
            if (empty($details['Release date'])) return response()->json(['message' => 'Enter the release date before marking assistance as released.'], 422);
            if (! isset($details['Release amount']) || $details['Release amount'] === '') return response()->json(['message' => 'Enter the release amount. Use 0 for in-kind assistance.'], 422);
        }
        $fieldChanges = [];
        $previousClaimingStatus = $application->claiming_status;
        foreach (['residency_status', 'residency_notes', 'specimen_signature_status', 'specimen_signature_notes', 'claiming_status', 'participation_status', 'participation_progress', 'completion_status', 'completion_date'] as $field) {
            if (! array_key_exists($field, $validated)) continue;
            $oldValue = $application->{$field};
            $newValue = $validated[$field];
            if ((string) ($oldValue ?? '') !== (string) ($newValue ?? '')) $fieldChanges[$field] = ['from' => $oldValue, 'to' => $newValue];
            $application->{$field} = $newValue;
            if (in_array($field, ['residency_status', 'specimen_signature_status'], true)) {
                $prefix = $field === 'residency_status' ? 'residency' : 'specimen_signature';
                $application->{$prefix . '_checked_by'} = $request->user()->name;
                $application->{$prefix . '_checked_at'} = now();
            }
        }
        if (array_key_exists('claiming_status', $validated)) {
            if ($validated['claiming_status'] === 'Claimed') {
                if ($previousClaimingStatus !== 'Claimed') {
                    $application->claimed_at = now();
                    $application->claimed_by = $request->user()->name;
                }
            } elseif ($previousClaimingStatus === 'Claimed') {
                $application->claimed_at = null;
                $application->claimed_by = null;
            }
        }
        if ($newStatus !== $oldStatus) {
            $details['history'] = $details['history'] ?? [];
            $details['history'][] = ['action' => 'Status changed from ' . $oldStatus . ' to ' . $newStatus, 'user_id' => $request->user()->id, 'at' => now()->toIso8601String()];
        }
        $application->data = $details;
        $application->status = $newStatus;
        if (in_array($type, ['student', 'beneficiary'], true)) {
            $application->full_name = trim(implode(' ', array_filter([$details['First name'] ?? '', $details['Middle name'] ?? '', $details['Last name'] ?? '']))) ?: $application->full_name;
            $application->program = $details['Assistance program'] ?? $application->program;
        } else {
            $application->full_name = $details['Applicant / owner name'] ?? $application->full_name;
            $application->program = $details['Support requested'] ?? $application->program;
            $application->project_name = $details['Business / project name'] ?? $application->project_name;
        }
        $application->release_date = $details['Release date'] ?? null;
        $application->release_amount = $details['Release amount'] ?? null;
        $application->save();

        if ($newStatus !== $oldStatus || isset($validated['data']) || $fieldChanges) {
            $this->audit($request, $newStatus !== $oldStatus ? 'application.status_changed' : 'application.updated', $type, $application->id, $application->reference, ['from' => $oldStatus, 'to' => $newStatus, 'field_changes' => $fieldChanges]);
        }

        if ($application->user_id) {
            $programName = $details['Assistance program'] ?? $details['Support requested'] ?? $application->program ?? 'assistance';
            if ($newStatus !== $oldStatus) {
                ApplicantNotificationService::statusChanged($application->user_id, $application->reference, $programName, $newStatus, $details);
            } elseif (($previousDetails['Review note'] ?? null) !== ($details['Review note'] ?? null)) {
                ApplicantNotificationService::reviewUpdated($application->user_id, $application->reference);
            }
            $changedStatuses = array_filter($fieldChanges, fn (array $change, string $field): bool =>
                in_array($field, ['residency_status', 'specimen_signature_status', 'claiming_status', 'participation_status', 'completion_status'], true)
                && $change['from'] !== $change['to'], ARRAY_FILTER_USE_BOTH);
            if ($changedStatuses) {
                ApplicantNotificationService::recordStatusUpdated(
                    $application->user_id,
                    $application->reference,
                    implode(', ', array_map(fn (string $field, array $change): string => str_replace('_', ' ', $field) . ': ' . ($change['to'] ?? '—'), array_keys($changedStatuses), $changedStatuses))
                );
            }

            $requirements = ApplicationRequirements::for($type, $details['Assistance program'] ?? $application->program)['required_documents'];
            $previousMissing = array_values(array_diff($requirements, array_unique(array_column($previousDetails['Uploaded documents'] ?? [], 'type'))));
            $missing = array_values(array_diff($requirements, array_unique(array_column($details['Uploaded documents'] ?? [], 'type'))));
            $deadlineChanged = ($previousDetails['Document submission deadline'] ?? null) !== ($details['Document submission deadline'] ?? null);
            if ($missing && ($missing !== $previousMissing || $deadlineChanged)) {
                ApplicantNotificationService::missingDocuments(
                    $application->user_id,
                    $application->reference,
                    $missing,
                    $details['Document submission deadline'] ?? null
                );
            }
        }

        return response()->json($this->applicationPayload($type, $application));
    }

    private function applicationApprovalEligibility($application, array $details): array
    {
        $walkIn = $application->user_id === null;
        $uploadedTypes = $walkIn
            ? array_values(array_unique($details['Received documents'] ?? []))
            : array_values(array_unique(array_column($details['Uploaded documents'] ?? [], 'type')));
        $verifiedTypes = array_values(array_unique($details['verifiedRequirements'] ?? []));
        if ($walkIn) $verifiedTypes = array_values(array_unique(array_merge($verifiedTypes, $details['Received documents'] ?? [])));
        $type = $application instanceof StudentApplication ? 'student' : ($application instanceof BeneficiaryApplication ? 'beneficiary' : 'livelihood');
        $qualification = ApplicationRequirements::for($type, $details['Assistance program'] ?? $application->program);
        $requirements = $qualification['required_documents'];
        $requiredActivity = $qualification['required_activity'];
        $missingDocuments = array_values(array_diff($requirements, $uploadedTypes));
        if ($missingDocuments) {
            return ['eligible' => false, 'missing_documents' => $missingDocuments, 'message' => 'The applicant must submit all required documents before approval: ' . implode(', ', $missingDocuments) . '.'];
        }
        $unverified = array_values(array_diff(array_values(array_unique(array_merge($requirements, $uploadedTypes))), $verifiedTypes));
        if ($unverified) {
            return ['eligible' => false, 'unverified_documents' => $unverified, 'message' => 'Verify every document submitted with this application before approving.'];
        }

        $attendanceReference = $details['Approved attendance reference'] ?? null;
        $attendance = $attendanceReference ? ProgramRecord::query()->where('type', 'attendance')
            ->where('reference', $attendanceReference)
            ->where(function (Builder $query) use ($application): void {
                $query->where('data->participantReference', $application->reference)
                    ->orWhere('data->beneficiaryReference', $application->reference);
            })->first() : null;
        if (! $attendance || ! in_array($attendance->status, ['Present', 'Attended', 'Late'], true)) {
            return ['eligible' => false, 'attendance_record' => null, 'message' => 'The applicant must have a staff-recorded Present or Late attendance entry before approval. Keep the application Pending until then.'];
        }
        $attendanceActivity = trim((string) ($attendance->data['activity'] ?? ''));
        if ($requiredActivity && mb_strtolower($attendanceActivity) !== mb_strtolower(trim($requiredActivity))) {
            return ['eligible' => false, 'attendance_record' => $attendance->reference, 'message' => 'The selected attendance proof is not for the required activity: ' . $requiredActivity . '.'];
        }
        if ($requiredActivity && ($details['Pre-approved attendance reference'] ?? null) !== $attendance->reference) {
            return ['eligible' => false, 'attendance_record' => $attendance->reference, 'message' => 'Pre-approve the uploaded documents during this applicant’s orientation before approving the application.'];
        }

        return [
            'eligible' => true,
            'attendance_record' => $attendance->reference,
            'activity' => $attendanceActivity ?: $attendance->program,
            'attendance_status' => $attendance->status,
            'recorded_by' => $attendance->user?->name,
            'message' => 'Required documents and attendance are verified.',
        ];
    }

    public function history(Request $request, string $record)
    {
        if (preg_match('/^(student|beneficiary|livelihood)-(\d+)$/', $record, $matches)) {
            $type = $matches[1];
            $model = self::APPLICATION_MODELS[$type]::query()->findOrFail((int) $matches[2]);
        } elseif (preg_match('/^(attendance|training)-(\d+)$/', $record, $matches)) {
            $type = $matches[1];
            $model = ProgramRecord::query()->where('type', $type)->findOrFail((int) $matches[2]);
        } else {
            abort(404);
        }

        $history = AuditLog::query()->with('user:id,name')->where('reference', $model->reference)->oldest()->get()->map(fn (AuditLog $entry): array => [
            'action' => Str::headline(str_replace('.', ' ', $entry->action)),
            'from' => $entry->metadata['from'] ?? null,
            'to' => $entry->metadata['to'] ?? $entry->metadata['status'] ?? null,
            'user' => $entry->user?->name ?? $entry->actor_name ?? 'Administrator',
            'role' => $entry->metadata['actor_role'] ?? null,
            'at' => $entry->created_at?->toIso8601String(),
        ])->all();

        return response()->json(['reference' => $model->reference, 'full_name' => $model->full_name, 'history' => $history]);
    }

    public function reportHistory(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:150',
            'type' => 'nullable|in:student,beneficiary,livelihood,attendance,training',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $query = AuditLog::query()->with('user:id,name')->latest();
        if (! empty($filters['type'])) $query->where('record_type', $filters['type']);
        if (! empty($filters['from'])) $query->whereDate('created_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('created_at', '<=', $filters['to']);
        if (! empty($filters['q'])) $query->where(fn (Builder $builder) => $builder->where('action', 'like', '%' . $filters['q'] . '%')->orWhere('reference', 'like', '%' . $filters['q'] . '%'));

        $page = $query->paginate($filters['per_page'] ?? 50);
        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    private function applicationPayload(string $type, $record): array
    {
        $details = ApplicationDocuments::filterApplicationData($record->safeData());
        return [
            'id' => $type . '-' . $record->id,
            'type' => $type,
            'reference' => $record->reference,
            'full_name' => $record->full_name,
            'program' => $record->program,
            'project_name' => $type === 'livelihood' ? $record->project_name : null,
            'status' => $record->status,
            'intake_channel' => $record->user_id === null ? 'Walk-in' : 'Online',
            'release_date' => $record->release_date?->format('Y-m-d'),
            'release_amount' => $record->release_amount,
            'assistance_period' => $record->assistance_period,
            'residency_status' => $record->residency_status,
            'residency_checked_by' => $record->residency_checked_by,
            'residency_checked_at' => $record->residency_checked_at?->toISOString(),
            'residency_notes' => $record->residency_notes,
            'specimen_signature_status' => $record->specimen_signature_status,
            'specimen_signature_checked_by' => $record->specimen_signature_checked_by,
            'specimen_signature_checked_at' => $record->specimen_signature_checked_at?->toISOString(),
            'specimen_signature_notes' => $record->specimen_signature_notes,
            'claiming_status' => $record->claiming_status,
            'claimed_at' => $record->claimed_at?->toISOString(),
            'claimed_by' => $record->claimed_by,
            'participation_status' => $record->participation_status,
            'participation_progress' => $record->participation_progress,
            'completion_status' => $record->completion_status,
            'completion_date' => $record->completion_date?->format('Y-m-d'),
            'data' => $details ?? [],
            'details_locked' => $details === null,
            'submitted_at' => $record->submitted_at?->toISOString(),
            'created_at' => $record->created_at?->toISOString(),
            'updated_at' => $record->updated_at?->toISOString(),
        ];
    }

    private function audit(Request $request, string $action, string $type, int $id, string $reference, array $metadata = []): void
    {
        $actor = $request->user();
        AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action' => $action,
            'record_type' => $type,
            'record_id' => (string) $id,
            'reference' => $reference,
            'ip_address' => $request->ip(),
            'metadata' => array_merge($metadata, ['actor_role' => $actor?->role]) ?: null,
        ]);
    }
}
