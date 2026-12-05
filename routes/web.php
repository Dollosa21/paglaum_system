<?php
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;
use App\Models\User;
use App\Models\ApplicantAccount;
use App\Http\Controllers\ApplicationRecordController;
use App\Http\Controllers\ApplicantPortalController;
use App\Http\Controllers\ApplicantNotificationController;
use App\Http\Controllers\ApplicationDocumentController;
use App\Http\Controllers\ProgramReportController;
use App\Http\Controllers\ProgramManagementController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\ProgramQualificationRuleController;
use App\Http\Controllers\StaffAccountController;
use App\Http\Controllers\ApplicantGoogleAuthController;

Route::get('/', fn () => view('applicant'));

Route::get('/admin', fn () => view('programs', ['portalRole' => 'administrator']));
Route::get('/staff', fn () => view('programs', ['portalRole' => 'staff']));
Route::get('/applicant', fn () => view('applicant'))->name('applicant.portal');
Route::view('/privacy', 'privacy')->name('privacy');
Route::get('/applicant/reset-password', fn () => view('applicant'));
Route::get('/auth/applicant/google', [ApplicantGoogleAuthController::class, 'redirect'])
    ->middleware('throttle:10,1')
    ->name('applicant.google.redirect');
Route::get('/auth/applicant/google/callback', [ApplicantGoogleAuthController::class, 'callback'])
    ->middleware('throttle:10,1')
    ->name('applicant.google.callback');

Route::get('/auth/session', function (Request $request) {
    $portal = $request->query('portal', 'administrator');
    $guard = in_array($portal, ['administrator', 'staff', 'applicant'], true) ? $portal : 'administrator';
    $account = Auth::guard($guard)->user();
    return response()->json([
        'authenticated' => $account !== null,
        'name' => $account?->name,
        'email' => $account?->email,
        'role' => $account?->role,
        'active' => $account?->is_active,
    ]);
});
Route::get('/auth/token', fn () => response()->json(['token' => csrf_token()]));
Route::get('/auth/setup', fn () => response()->json(['canRegister' => ! User::query()->exists()]));
Route::get('/student-appointments', [ApplicationRecordController::class, 'publicStudentAppointments']);
Route::post('/student-applications', [ApplicationRecordController::class, 'storePublicStudent'])->middleware('throttle:10,1');
Route::post('/student-applications/{reference}/appointment', [ApplicationRecordController::class, 'bookPublicStudentAppointment'])->middleware('throttle:20,1');

Route::post('/auth/login', function (Request $request) {
    $credentials = $request->validate([
        'email' => 'required|email',
        'password' => 'required|string',
        'portal' => 'required|in:administrator,staff',
    ]);
    $portal = $credentials['portal'];
    unset($credentials['portal']);
    $credentials['email'] = mb_strtolower(trim($credentials['email']));
    $credentials['role'] = $portal;
    if (! Auth::guard($portal)->attempt($credentials, $request->boolean('remember'))) {
        return response()->json(['message' => 'Email or password is incorrect.'], 422);
    }
    if (! Auth::guard($portal)->user()->is_active) {
        Auth::guard($portal)->logout();
        return response()->json(['message' => 'Email or password is incorrect.'], 422);
    }
    $request->session()->regenerate();
    return response()->json(['authenticated' => true]);
})->middleware('throttle:5,1');

Route::post('/auth/register', function (Request $request) {
    if (User::query()->exists()) {
        return response()->json(['message' => 'Account registration is closed. Ask the system administrator to create an account.'], 403);
    }
    $validated = $request->validate([
        'name' => 'required|string|max:120',
        'email' => 'required|email|max:255|unique:user_accounts,email',
        'password' => 'required|string|min:12|confirmed',
    ]);
    if (ApplicantAccount::query()->where('email', mb_strtolower(trim($validated['email'])))->exists()) {
        return response()->json(['message' => 'That email address is already in use.'], 422);
    }
    $user = User::create([
        'name' => $validated['name'],
        'email' => mb_strtolower(trim($validated['email'])),
        'password' => Hash::make($validated['password']),
        'role' => 'administrator',
        'is_active' => true,
    ]);
    Auth::guard('administrator')->login($user);
    $request->session()->regenerate();
    return response()->json(['authenticated' => true], 201);
});

Route::post('/auth/applicant/register', function (Request $request) {
    $validated = $request->validate([
        'name' => 'required|string|max:120',
        'email' => 'required|email|max:255|unique:applicant_accounts,email',
        'password' => 'required|string|min:12|confirmed',
    ]);
    if (User::query()->where('email', mb_strtolower(trim($validated['email'])))->exists()) {
        return response()->json(['message' => 'That email address is already in use.'], 422);
    }
    $user = ApplicantAccount::create([
        'name' => trim($validated['name']),
        'email' => mb_strtolower(trim($validated['email'])),
        'password' => Hash::make($validated['password']),
        'is_active' => true,
    ]);
    Auth::guard('applicant')->login($user);
    $request->session()->regenerate();
    return response()->json(['authenticated' => true, 'role' => 'applicant'], 201);
})->middleware('throttle:5,1');

Route::post('/auth/applicant/login', function (Request $request) {
    $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
    $credentials['email'] = mb_strtolower(trim($credentials['email']));
    if (! Auth::guard('applicant')->attempt($credentials, $request->boolean('remember'))) {
        return response()->json(['message' => 'Email or password is incorrect.'], 422);
    }
    if (! Auth::guard('applicant')->user()->is_active) {
        Auth::guard('applicant')->logout();
        return response()->json(['message' => 'Email or password is incorrect.'], 422);
    }
    $request->session()->regenerate();
    return response()->json(['authenticated' => true, 'role' => 'applicant']);
})->middleware('throttle:5,1');

Route::post('/auth/applicant/password/email', function (Request $request) {
    $validated = $request->validate(['email' => 'required|email|max:255']);
    Password::broker('applicants')->sendResetLink([
        'email' => mb_strtolower(trim($validated['email'])),
    ]);

    return response()->json([
        'message' => 'If an applicant account matches that email, a password reset link has been sent.',
    ]);
})->middleware('throttle:3,1');

Route::post('/auth/applicant/password/reset', function (Request $request) {
    $validated = $request->validate([
        'token' => 'required|string',
        'email' => 'required|email|max:255',
        'password' => 'required|string|min:12|confirmed',
    ]);
    $validated['email'] = mb_strtolower(trim($validated['email']));

    $status = Password::broker('applicants')->reset($validated, function (ApplicantAccount $account) use ($validated): void {
        $account->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();
        event(new PasswordReset($account));
    });

    if ($status !== Password::PASSWORD_RESET) {
        return response()->json(['message' => 'This reset link is invalid or expired. Request a new one.'], 422);
    }

    return response()->json(['message' => 'Your password has been reset. You can now sign in.']);
})->middleware('throttle:5,1');

Route::post('/auth/logout', function (Request $request) {
    $portal = $request->input('portal', 'staff');
    abort_unless(in_array($portal, ['administrator', 'staff', 'applicant'], true), 422);

    $guard = $portal === 'staff' && ! Auth::guard('staff')->check() && Auth::guard('administrator')->check()
        ? 'administrator'
        : $portal;
    Auth::guard($guard)->logout();
    $anotherPortalIsAuthenticated = collect(['administrator', 'staff', 'applicant'])
        ->reject(fn (string $authenticatedGuard): bool => $authenticatedGuard === $guard)
        ->contains(fn (string $guard): bool => Auth::guard($guard)->check());

    if (! $anotherPortalIsAuthenticated) {
        $request->session()->invalidate();
    }
    $request->session()->regenerateToken();

    return response()->json(['authenticated' => false]);
});

Route::middleware(['portal.guard', 'active'])->group(function () {
    Route::post('/auth/password', function (Request $request) {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:12|confirmed',
        ]);
        if (! Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }
        $request->user()->update(['password' => Hash::make($validated['password'])]);
        return response()->json(['message' => 'Password updated.']);
    });
    Route::patch('/auth/profile', function (Request $request) {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:user_accounts,email,' . $request->user()->id,
        ]);
        if (ApplicantAccount::query()->where('email', mb_strtolower(trim($validated['email'])))->exists()) {
            return response()->json(['message' => 'That email address is already in use.'], 422);
        }
        $request->user()->update($validated);
        return response()->json(['name' => $request->user()->name, 'email' => $request->user()->email]);
    });
    Route::get('/reports/history', [ApplicationRecordController::class, 'reportHistory'])->middleware('role:administrator');
    Route::get('/reports/summary', [ProgramReportController::class, 'summary'])->middleware('role:administrator');
    Route::get('/reports/export.csv', [ProgramReportController::class, 'exportCsv'])->middleware('role:administrator');
    Route::get('/records', [ProgramManagementController::class, 'index'])->middleware('role:administrator,staff');
    Route::post('/records', [ProgramManagementController::class, 'store'])->middleware('role:administrator,staff');
    Route::get('/records/{record}/history', [ProgramManagementController::class, 'history'])->middleware('role:administrator,staff');
    Route::get('/records/{record}/documents/{document}', [ApplicationDocumentController::class, 'view'])->middleware('role:administrator,staff');
    Route::patch('/records/{record}/verification', [ProgramManagementController::class, 'verifyDocuments'])->middleware('role:administrator,staff');
    Route::patch('/records/{record}', [ProgramManagementController::class, 'update'])->middleware('role:administrator,staff');
    Route::get('/qualification-rules', [ProgramQualificationRuleController::class, 'index'])->middleware('role:administrator,staff');
    Route::middleware('role:administrator')->group(function (): void {
        Route::put('/qualification-rules/{program}', [ProgramQualificationRuleController::class, 'update']);
        Route::get('/admin/staff', [StaffAccountController::class, 'index']);
        Route::post('/admin/staff', [StaffAccountController::class, 'store']);
        Route::patch('/admin/staff/{user}', [StaffAccountController::class, 'update']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read', [NotificationController::class, 'markRead']);
        Route::get('/admin/backup', [DatabaseBackupController::class, 'export']);
        Route::post('/admin/restore', [DatabaseBackupController::class, 'restore']);
    });
});

Route::middleware(['auth:applicant', 'active', 'role:applicant'])->prefix('applicant')->group(function (): void {
    Route::get('/requirements', [ApplicantPortalController::class, 'requirements']);
    Route::get('/applications', [ApplicantPortalController::class, 'index']);
    Route::get('/notifications', [ApplicantNotificationController::class, 'index']);
    Route::patch('/notifications/{notification}/read', [ApplicantNotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [ApplicantNotificationController::class, 'markAllRead']);
    Route::post('/applications', [ApplicantPortalController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/applications/{reference}/documents', [ApplicantPortalController::class, 'uploadMissingDocuments'])->middleware('throttle:10,1');
});
