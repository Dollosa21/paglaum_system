@php
    $appBase = rtrim(request()->getBaseUrl(), '/');
    if (str_ends_with($appBase, '/index.php')) $appBase = substr($appBase, 0, -10);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Notice | Barangay Paglaum</title>
    <link rel="stylesheet" href="{{ $appBase }}/applicant.css?v=9">
</head>
<body>
    <main class="privacy-shell">
        <header>
            <a class="wordmark" href="{{ $appBase }}/applicant"><span class="seal">P</span><span><strong>BARANGAY PAGLAUM</strong><small>Binalbagan, Negros Occidental</small></span></a>
            <a href="{{ $appBase }}/applicant">Return to applicant portal</a>
        </header>

        <p class="eyebrow">Applicant portal</p>
        <h1>Privacy notice</h1>
        <p class="updated">Last updated: December 5, 2026</p>
        <p class="language-copy"><strong>Paunawa sa privacy:</strong> Ginagamit ng Barangay Paglaum ang impormasyong ibinibigay sa portal na ito upang gumawa at magpanatili ng account, tumanggap at magsuri ng aplikasyon para sa tulong, at magbigay ng update sa status. Para sa kahilingan tungkol sa inyong personal na impormasyon, makipag-ugnayan sa Barangay Paglaum sa Binalbagan, Negros Occidental.</p>

        <p>This notice explains how Barangay Paglaum, Municipality of Binalbagan, Negros Occidental ("Barangay Paglaum," "we," or "us") handles information submitted through the applicant portal.</p>

        <h2>Information we collect</h2>
        <ul>
            <li><strong>Account information:</strong> name, email address, and password credentials. Passwords are stored as hashes, not as readable passwords.</li>
            <li><strong>Application information:</strong> information needed to administer student assistance, barangay assistance, or livelihood support. Depending on the application, this may include birth date, contact details, address, school and year level, household size and income, parent or guardian details, requested support, and business or project information.</li>
            <li><strong>Supporting documents:</strong> files you choose to upload, such as identification, residency, school, or other program documents.</li>
            <li><strong>Service records:</strong> application references, submitted documents, review and status history, and portal notifications.</li>
        </ul>

        <h2>Google sign-in</h2>
        <p>If you choose Google sign-in, the portal receives the Google account identifier, name, email address, and email-verification information needed to create or access your applicant account. Google sign-in requests only basic identity, email, and profile access. The portal does not request access to your Gmail, Google Drive, contacts, or other Google content.</p>

        <h2>How we use information</h2>
        <p>We use information to create and secure applicant accounts; receive, review, and verify applications; communicate application status and missing requirements; provide account support such as password resets; and maintain records needed to administer Barangay Paglaum programs.</p>

        <h2>Access and sharing</h2>
        <p>Application information and uploaded documents are available to authorized Barangay Paglaum staff who need them to administer or review an application. The portal is hosted by Wasmer, and Google processes information when you choose Google sign-in. We do not sell applicant information. Information may also be disclosed when required by law or a valid government process.</p>

        <h2>Storage and security</h2>
        <p>Some application details are encrypted by the application before storage; the database also keeps separate fields needed to identify and administer each application. Uploaded documents are kept in private application storage and are served to authorized staff through the portal. Account passwords are hashed. We use reasonable safeguards, but no online service can guarantee absolute security.</p>

        <h2>Retention</h2>
        <p>We retain information for as long as it is needed to administer applications and related services, and as required by applicable government record-keeping obligations. The portal does not publish a fixed deletion schedule. Contact Barangay Paglaum for information about a particular record or retention request.</p>

        <h2>Your choices and requests</h2>
        <p>You may ask Barangay Paglaum to access or correct your information, or raise a concern about its handling, by contacting the Barangay Paglaum office in Binalbagan, Negros Occidental through its official channels. Requests are handled subject to identity checks and applicable record-keeping requirements. You may choose not to use Google sign-in and create or access an account using email and password instead.</p>

        <h2>Children and guardians</h2>
        <p>Some student-assistance applicants may be minors. A parent or guardian should assist a minor with an application and provide only information needed for the program.</p>

        <h2>Changes to this notice</h2>
        <p>We may update this notice when the portal or its information practices change. The latest version and its update date will be posted on this page.</p>

        <footer>Barangay Paglaum · Municipality of Binalbagan, Negros Occidental</footer>
    </main>
</body>
</html>
