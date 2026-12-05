@php
    $appBase = rtrim(request()->getBaseUrl(), '/');
    if (str_ends_with($appBase, '/index.php')) $appBase = substr($appBase, 0, -10);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-base" content="{{ $appBase }}">
    <title>Applicant Portal | Barangay Paglaum</title>
    <link rel="stylesheet" href="{{ $appBase }}/applicant.css?v=9">
    <script src="{{ $appBase }}/password-toggle.js" defer></script>
    <script src="{{ $appBase }}/applicant.js?v=18" defer></script>
</head>
<body>
    <div class="upload-progress is-indeterminate" id="uploadProgress" role="progressbar" aria-label="Submitting application" aria-valuemin="0" aria-valuemax="100" hidden><span></span></div>
    <main class="portal" id="portal">
        <section class="access-panel" id="accessPanel">
            <label class="language-switch">Language<select data-language-switch aria-label="Language"><option value="en">English</option><option value="fil">Filipino</option></select></label>
            <a class="wordmark" href="{{ $appBase }}/applicant"><span class="seal">P</span><span><strong>BARANGAY PAGLAUM</strong><small>Binalbagan, Negros Occidental</small></span></a>
            <div class="access-copy"><p class="eyebrow">Applicant portal</p><h1>Your application,<br>in one place.</h1><p>Apply for student assistance, community benefits, or livelihood support and follow each review update here.</p></div>
            <div class="access-tabs" role="tablist"><button type="button" class="access-tab is-active" data-auth-tab="login">Sign in</button><button type="button" class="access-tab" data-auth-tab="register">Create account</button></div>
            <form class="access-form" id="loginForm">
                <label>Email address<input name="email" type="email" autocomplete="username" required></label>
                <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
                <button class="button button-primary" type="submit">Sign in</button>
                @if (config('services.google.client_id') && config('services.google.client_secret'))
                    <div class="auth-divider"><span>or</span></div>
                    <a class="google-sign-in" data-google-auth href="{{ route('applicant.google.redirect') }}"><span aria-hidden="true">G</span> Continue with Google</a>
                @endif
            </form>
            <button class="forgot-password-link" id="showForgotPassword" type="button">Forgot password?</button>
            <form class="access-form recovery-form" id="forgotPasswordForm" hidden>
                <p class="recovery-copy">Enter the email address for your applicant account. If it matches, we will send a reset link.</p>
                <label>Email address<input name="email" type="email" autocomplete="email" required maxlength="255"></label>
                <button class="button button-primary" type="submit">Send reset link</button>
                <button class="recovery-back" id="backToLogin" type="button">Back to sign in</button>
            </form>
            <form class="access-form recovery-form" id="resetPasswordForm" hidden>
                <p class="recovery-copy">Choose a new password for your applicant account.</p>
                <input name="token" id="resetToken" type="hidden">
                <label>Email address<input name="email" id="resetEmail" type="email" autocomplete="email" required maxlength="255"></label>
                <label>New password<input name="password" type="password" autocomplete="new-password" required minlength="12"></label>
                <label>Confirm new password<input name="password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
                <button class="button button-primary" type="submit">Reset password</button>
            </form>
            <form class="access-form" id="registerForm" hidden>
                <label>Full name<input name="name" autocomplete="name" required maxlength="120"></label>
                <label>Email address<input name="email" type="email" autocomplete="email" required maxlength="255"></label>
                <label>Password<input name="password" type="password" autocomplete="new-password" required minlength="12"></label>
                <label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
                <button class="button button-primary" type="submit">Create applicant account</button>
            </form>
            <p class="form-message" id="accessMessage" role="alert"></p>
            <footer>Official applicant access <span>·</span> Keep your account details private <span>·</span> <a href="{{ route('privacy') }}">Privacy notice</a></footer>
        </section>

        <section class="workspace" id="workspace" hidden>
            <header class="topbar">
                <a class="wordmark" href="{{ $appBase }}/applicant"><span class="seal">P</span><span><strong>BARANGAY PAGLAUM</strong><small>Applicant services</small></span></a>
                <div class="account"><label class="language-switch">Language<select data-language-switch aria-label="Language"><option value="en">English</option><option value="fil">Filipino</option></select></label><div class="notification-menu"><button class="notification-bell" id="notificationBell" type="button" aria-label="Notifications" aria-expanded="false" aria-controls="notificationPanel"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span id="notificationBadge" hidden>0</span></button><section class="notification-panel" id="notificationPanel" hidden><div class="notification-panel-heading"><strong>Notifications</strong><button id="markAllNotificationsRead" type="button">Mark all read</button></div><div class="notification-list" id="notificationList"><p class="notification-empty">No notifications yet.</p></div></section></div><span id="accountName">Applicant</span><button class="button button-quiet" id="logoutButton" type="button">Sign out</button></div>
            </header>
            <div class="workspace-body">
                <section class="welcome-row"><div><p class="eyebrow">Applicant workspace</p><h1>Good day, <span id="welcomeName">Applicant</span></h1><p>Submit an application and check its latest status whenever you return.</p></div><div class="service-note"><strong>One account, shared programs</strong><span>Apply to the service that fits your household or project.</span></div></section>
                <div class="workspace-grid">
                    <section class="panel application-panel">
                        <div class="panel-heading"><div><p class="eyebrow">New application</p><h2>Choose a program</h2></div><span class="step-mark">01 <i>/ 02</i></span></div>
                        <form id="applicationForm">
                            <label class="program-choice">Application type<select id="applicationType" required><option value="student">Student educational assistance</option><option value="beneficiary">Barangay assistance</option><option value="livelihood">Livelihood support</option></select></label>
                            <section class="requirements-preview" aria-live="polite"><strong id="requiredDocumentsHeading">Required documents</strong><ul id="applicationRequiredDocuments"></ul></section>
                            <fieldset data-application-fields="student">
                                <div class="form-grid">
                                    <label>First name<input name="First name" required maxlength="100"></label>
                                    <label>Middle name<input name="Middle name" maxlength="100"></label>
                                    <label>Last name<input name="Last name" required maxlength="100"></label>
                                    <label>Birth date<input name="Birth date" type="date" required></label>
                                    <label>Contact number<input name="Contact number" type="tel" required maxlength="30"></label>
                                    <label>Sex<select name="Sex" required><option value="">Select</option><option>Male</option><option>Female</option><option>Prefer not to say</option></select></label>
                                    <label class="span-2">Complete address<input name="Complete address" required maxlength="255"></label>
                                    <label>School name<input name="School name" required maxlength="180"></label>
                                    <label>School type<select name="School type" required><option value="">Select</option><option>Public</option><option>Private</option><option>State university / college</option></select></label>
                                    <label>Grade / year level<input name="Grade / year level" placeholder="Grade 11, Grade 12, or college year" required maxlength="80"></label>
                                    <label>Course or strand<input name="Course or strand" required maxlength="120"></label>
                                    <label>School year<input name="School year" placeholder="2026-2027" required maxlength="20"></label>
                                    <label>Assistance period<input name="Assistance period" maxlength="120" placeholder="Leave blank to use school year"></label>
                                    <label>Household size<input name="Household size" type="number" min="1" max="50" required></label>
                                    <label>Monthly household income (PHP)<input name="Monthly household income" type="number" min="0" step="0.01" required></label>
                                    <label>Parent or guardian<input name="Parent or guardian" required maxlength="150"></label>
                                    <label>Requested support<select name="Requested support" required><option value="">Select</option><option>School supplies</option><option>Transportation allowance</option><option>Tuition assistance</option><option>Uniform and footwear</option><option>Books and learning materials</option><option>Other educational needs</option></select></label>
                                    <label class="span-2">Purpose of application<textarea name="applicationPurpose" rows="3" required maxlength="1500"></textarea></label>
                                </div>
                            </fieldset>
                            <fieldset data-application-fields="beneficiary" disabled hidden>
                                <div class="form-grid">
                                    <label>First name<input name="First name" required maxlength="100"></label>
                                    <label>Middle name<input name="Middle name" maxlength="100"></label>
                                    <label>Last name<input name="Last name" required maxlength="100"></label>
                                    <label>Birth date<input name="Birth date" type="date" required></label>
                                    <label>Contact number<input name="Contact number" type="tel" required maxlength="30"></label>
                                    <label class="span-2">Complete address<input name="Complete address" required maxlength="255"></label>
                                    <label>Assistance program<select name="Assistance program" id="applicationProgram" required><option value="">Select assistance program</option></select></label>
                                    <label>Requested assistance<input name="Requested assistance" required maxlength="180"></label>
                                    <label>Assistance period<input name="Assistance period" maxlength="120"></label>
                                    <label class="span-2">Additional information<textarea name="Application details" rows="3" maxlength="1500"></textarea></label>
                                </div>
                            </fieldset>
                            <fieldset data-application-fields="livelihood" disabled hidden>
                                <div class="form-grid">
                                    <label>Applicant / owner name<input name="Applicant / owner name" required maxlength="150"></label>
                                    <label>Contact number<input name="Contact number" type="tel" required maxlength="30"></label>
                                    <label>Business type<input name="Business type" required maxlength="100"></label>
                                    <label>Business / project name<input name="Business / project name" required maxlength="150"></label>
                                    <label class="span-2">Business location<input name="Business location" required maxlength="255"></label>
                                    <label>Estimated capital (PHP)<input name="Estimated capital" type="number" min="0" step="0.01" required></label>
                                    <label>Expected workers<input name="Expected workers" type="number" min="0" step="1" required></label>
                                    <label>Support requested<input name="Support requested" required maxlength="180"></label>
                                    <label>Assistance period<input name="Assistance period" maxlength="120"></label>
                                    <label class="span-2">Project description<textarea name="Project description" rows="3" required maxlength="2000"></textarea></label>
                                </div>
                            </fieldset>
                            <section class="document-upload" aria-labelledby="documentUploadTitle">
                                <div class="upload-heading"><div><p class="eyebrow">Supporting requirements</p><h3 id="documentUploadTitle">Upload documents</h3></div><span>PDF, JPG or PNG · 10 MB each · 30 MB total</span></div>
                                <p class="document-notice">Uploaded files are for initial review only. Please bring the original documents or certified true copies to your scheduled orientation or verification event. Staff will compare them in person before pre-approval. Applications without verified originals may remain Pending.</p>
                                <div class="document-rows" id="documentRows"></div>
                                <div class="upload-actions"><button class="button button-quiet" id="addDocument" type="button">+ Add supporting documents</button><span>At least one document is required · Up to 10 documents.</span></div>
                            </section>
                            <div class="submit-row"><p class="form-message" id="applicationMessage" role="status"></p><button class="button button-primary" type="submit">Submit application <span aria-hidden="true">→</span></button></div>
                        </form>
                    </section>
                    <aside class="panel tracking-panel">
                        <div class="panel-heading"><div><p class="eyebrow">Application tracking</p><h2>My applications</h2></div><button class="icon-refresh" id="refreshApplications" type="button" aria-label="Refresh applications" title="Refresh applications">↻</button></div>
                        <p class="tracking-caption">Your reference number and review status appear here after submission.</p>
                        <div class="application-list" id="applicationList"><div class="empty-state">Loading your applications…</div></div>
                    </aside>
                </div>
                <footer class="workspace-footer">Barangay Paglaum <span>·</span> Municipality of Binalbagan</footer>
            </div>
        </section>
        <div class="toast" id="toast" role="status" aria-live="polite"></div>
    </main>
</body>
</html>
