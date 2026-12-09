(() => {
    const appBase = document.querySelector('meta[name="app-base"]')?.content.replace(/\/$/, '') || '';
    let csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let toastTimer;
    let notificationRows = [];
    let notificationTimer = null;
    let notificationsLoaded = false;
    let knownNotificationIds = new Set();
    const resetLinkParameters = new URLSearchParams(window.location.search);
    const resetLinkToken = resetLinkParameters.get('token') || '';
    const resetLinkEmail = resetLinkParameters.get('email') || '';
    const googleAuthErrorMessages = {
        cancelled: 'Google sign-in was cancelled. You can try again or use your email and password.',
        not_configured: 'Google sign-in is not set up yet. Please use your email and password for now.',
        session_expired: 'Your Google sign-in session expired. Please try again.',
        provider_error: 'Google sign-in could not be completed. Please try again.',
        unverified_email: 'Use a Google account with a verified email address.',
        reserved_email: 'This email belongs to a staff or administrator account. Use a different applicant email.',
        account_linked: 'This applicant account is linked to a different Google account. Contact the Barangay office for help.',
        inactive_account: 'This applicant account is inactive. Contact the Barangay office for help.'
    };
    const googleSignInButton = document.querySelector('[data-google-auth]');
    const documentTypes = ['Valid barangay ID', 'School enrollment document', 'Proof of residency', 'Report card / grades', 'Certificate of indigency', 'Medical certificate', 'Senior citizen ID', 'Project proposal', 'Other supporting document'];
    let requirementRules = [];
    let activeDocumentTypes = ['Valid barangay ID', 'School enrollment document'];
    const translations = {
        'Language': 'Wika', 'Document type': 'Uri ng dokumento', 'Remove': 'Alisin', 'Applicant portal': 'Portal ng Aplikante', 'Your application,': 'Iyong aplikasyon,', 'in one place.': 'nasa iisang lugar.',
        'Apply for student assistance, community benefits, or livelihood support and follow each review update here.': 'Mag-apply para sa tulong pang-edukasyon, tulong-barangay, o pangkabuhayan at tingnan dito ang mga update sa pagsusuri.',
        'Sign in': 'Mag-sign in', 'Create account': 'Gumawa ng account', 'Email address': 'Email', 'Password': 'Password', 'Full name': 'Buong pangalan', 'Confirm password': 'Kumpirmahin ang password', 'Create applicant account': 'Gumawa ng account ng aplikante',
        'Privacy notice': 'Paunawa sa privacy',
        'Official applicant access': 'Opisyal na portal ng aplikante', 'Keep your account details private': 'Panatilihing pribado ang detalye ng iyong account', 'Applicant services': 'Serbisyo para sa aplikante', 'Sign out': 'Mag-sign out', 'Applicant workspace': 'Lugar ng aplikante', 'Good day,': 'Magandang araw,',
        'Submit an application and check its latest status whenever you return.': 'Magsumite ng aplikasyon at tingnan ang pinakabagong katayuan nito sa tuwing babalik ka.', 'One account, shared programs': 'Isang account para sa mga programa', 'Apply to the service that fits your household or project.': 'Piliin ang serbisyong angkop sa iyong pamilya o proyekto.',
        'New application': 'Bagong aplikasyon', 'Current application': 'Kasalukuyang aplikasyon', 'Complete your application': 'Kumpletuhin ang iyong aplikasyon', 'Choose a program': 'Pumili ng programa', 'Application type': 'Uri ng aplikasyon',
        'Student educational assistance': 'Tulong pang-edukasyon para sa estudyante', 'Student assistance': 'Tulong pang-estudyante', 'Barangay assistance': 'Tulong-barangay', 'Livelihood support': 'Tulong pangkabuhayan',
        'First name': 'Pangalan', 'Middle name': 'Gitnang pangalan', 'Last name': 'Apelyido', 'Birth date': 'Petsa ng kapanganakan', 'Contact number': 'Numero ng telepono', 'Sex': 'Kasarian', 'Select': 'Pumili', 'Male': 'Lalaki', 'Female': 'Babae', 'Prefer not to say': 'Mas gustong hindi sabihin', 'Complete address': 'Kumpletong tirahan',
        'School name': 'Pangalan ng paaralan', 'School type': 'Uri ng paaralan', 'Public': 'Pampubliko', 'Private': 'Pribado', 'State university / college': 'Pampamahalaang unibersidad / kolehiyo', 'Grade / year level': 'Baitang / taon sa kolehiyo', 'Course or strand': 'Kurso o strand', 'School year': 'Taong panuruan', 'Household size': 'Bilang ng miyembro ng pamilya', 'Monthly household income (PHP)': 'Buwanang kita ng pamilya (PHP)', 'Parent or guardian': 'Magulang o tagapag-alaga',
        'Requested support': 'Hinihinging tulong', 'School supplies': 'Kagamitan sa paaralan', 'Transportation allowance': 'Pamasahe', 'Tuition assistance': 'Tulong sa matrikula', 'Uniform and footwear': 'Uniporme at sapatos', 'Books and learning materials': 'Mga aklat at kagamitang pampag-aaral', 'Other educational needs': 'Iba pang pangangailangang pang-edukasyon', 'Purpose of application': 'Dahilan ng aplikasyon', 'Assistance program': 'Programa ng tulong', 'Requested assistance': 'Uri ng tulong na hinihingi', 'Additional information': 'Karagdagang impormasyon',
        'Applicant / owner name': 'Pangalan ng aplikante / may-ari', 'Business type': 'Uri ng negosyo', 'Business / project name': 'Pangalan ng negosyo / proyekto', 'Business location': 'Lokasyon ng negosyo', 'Estimated capital (PHP)': 'Tinatayang puhunan (PHP)', 'Expected workers': 'Inaasahang bilang ng manggagawa', 'Support requested': 'Hinihinging suporta', 'Project description': 'Paglalarawan ng proyekto',
        'Supporting requirements': 'Mga kailangang dokumento', 'Upload documents': 'Mag-upload ng mga dokumento', 'Uploaded files are for initial review only. Please bring the original documents or certified true copies to your scheduled orientation or verification event. Staff will compare them in person before pre-approval. Applications without verified originals may remain Pending.': 'Ang mga in-upload na file ay para lamang sa paunang pagsusuri. Dalhin ang orihinal na dokumento o certified true copy sa itinakdang orientation o verification event. Ihahambing ito ng staff sa personal bago paunang aprubahan. Maaaring manatiling Pending ang aplikasyon kung hindi mabe-verify ang mga orihinal na dokumento.', 'Add another document': 'Magdagdag ng dokumento', '+ Add supporting documents': '+ Magdagdag ng mga suportang dokumento', 'At least one document is required. · Up to 10 documents.': 'Kailangan ng kahit isang dokumento · Hanggang 10 dokumento.', 'At least one document is required.': 'Kailangan ng kahit isang dokumento.', 'Submit application': 'Isumite ang aplikasyon', 'Application tracking': 'Pagsubaybay sa aplikasyon', 'My applications': 'Aking mga aplikasyon', 'Your reference number and review status appear here after submission.': 'Lalabas dito ang reference number at katayuan ng pagsusuri pagkatapos magsumite.',
        'No applications yet. Choose a program and submit your first application.': 'Wala ka pang aplikasyon. Pumili ng programa at isumite ang iyong unang aplikasyon.', 'No submission deadline has been set yet. Please contact the Barangay office.': 'Wala pang itinakdang huling araw. Makipag-ugnayan sa tanggapan ng Barangay.', 'All currently required documents have been submitted. Please wait for the review.': 'Naipasa mo na ang lahat ng kasalukuyang hinihinging dokumento. Hintayin ang pagsusuri.', 'You have not submitted these required documents yet:': 'Hindi mo pa naipapasa ang mga sumusunod na kailangang dokumento:', 'Deadline to submit documents:': 'Huling araw ng pagpasa ng dokumento:', 'Deadline has passed. Contact the Barangay office for assistance.': 'Lumipas na ang huling araw. Makipag-ugnayan sa tanggapan ng Barangay para sa tulong.',
        'Upload missing documents': 'Ipasa ang mga kulang na dokumento', 'Choose file': 'Pumili ng file', 'supporting document': 'suportang dokumento ang naipasa', 'supporting documents submitted': 'suportang dokumento ang naipasa', 'Review note:': 'Paalala sa pagsusuri:', 'Application': 'Aplikasyon', 'Pending': 'Nakabinbin', 'Approved': 'Aprubado', 'Rejected': 'Hindi naaprubahan', 'Released': 'Naipamahagi', 'Ready for Release': 'Handa nang ipamahagi', 'Loading your applications…': 'Kinukuha ang iyong mga aplikasyon…', 'Loading your applicationsâ€¦': 'Kinukuha ang iyong mga aplikasyon…'
    };
    translations['Please bring the original documents or certified true copies to your scheduled orientation or event for in-person verification.'] = 'Dalhin ang orihinal na dokumento o certified true copy sa itinakdang orientation o event upang personal itong ma-verify.';
    translations['Documents: To be followed'] = 'Mga dokumentong ipapasa: To be followed';
    Object.assign(translations, {
        'Valid barangay ID': 'Balidong barangay ID', 'School enrollment document': 'Katibayan ng pagpapatala sa paaralan',
        'Proof of residency': 'Katibayan ng paninirahan', 'Report card / grades': 'Report card / marka',
        'Certificate of indigency': 'Sertipiko ng indigency', 'Medical certificate': 'Sertipikong medikal',
        'Senior citizen ID': 'Senior citizen ID', 'Project proposal': 'Panukala ng proyekto',
        'Other supporting document': 'Iba pang sumusuportang dokumento',
        'Required documents': 'Mga kailangang dokumento', 'Student assistance requirements': 'Mga kailangang dokumento para sa tulong-estudyante',
        'Assistance requirements': 'Mga kailangang dokumento para sa tulong', 'Livelihood requirements': 'Mga kailangang dokumento para sa pangkabuhayan',
        'Select document': 'Pumili ng dokumento', 'Select assistance program': 'Pumili ng programa ng tulong',
        'You have not submitted these required documents yet:': 'Hindi mo pa naipapasa ang mga sumusunod na kailangang dokumento:',
        'All currently required documents have been submitted. Please wait for the review.': 'Naipasa mo na ang lahat ng kasalukuyang hinihinging dokumento. Hintayin ang pagsusuri.',
        'No submission deadline has been set yet. Please contact the Barangay office.': 'Wala pang itinakdang huling araw. Makipag-ugnayan sa tanggapan ng Barangay.',
        'Deadline to submit documents:': 'Huling araw ng pagpasa ng dokumento:',
        'Upload missing documents': 'Ipasa ang mga kulang na dokumento', 'Loading your applications…': 'Kinukuha ang iyong mga aplikasyon…'
    });
    Object.assign(translations, {
        'Notifications': 'Mga abiso', 'Mark all read': 'Markahang nabasa lahat', 'No notifications yet.': 'Wala pang mga abiso.',
        'Unable to load notifications.': 'Hindi makuha ang mga abiso.', 'Forgot password?': 'Nakalimutan ang password?',
        'Send reset link': 'Ipadala ang link sa pag-reset', 'Back to sign in': 'Bumalik sa pag-login',
        'New password': 'Bagong password', 'Confirm new password': 'Kumpirmahin ang bagong password',
        'Reset password': 'I-reset ang password', 'Choose a new password for your applicant account.': 'Pumili ng bagong password para sa iyong account ng aplikante.',
        'Enter the email address for your applicant account. If it matches, we will send a reset link.': 'Ilagay ang email ng iyong account. Kung may katugmang account, magpapadala kami ng link sa pag-reset.',
        'Continue with Google': 'Magpatuloy gamit ang Google', 'or': 'o',
        'Google sign-in was cancelled. You can try again or use your email and password.': 'Kinansela ang pag-sign in sa Google. Maaari mong subukan muli o gamitin ang iyong email at password.',
        'Google sign-in is not set up yet. Please use your email and password for now.': 'Hindi pa naka-set up ang pag-sign in sa Google. Gamitin muna ang iyong email at password.',
        'Your Google sign-in session expired. Please try again.': 'Nag-expire ang session sa pag-sign in sa Google. Subukan muli.',
        'Google sign-in could not be completed. Please try again.': 'Hindi nakumpleto ang pag-sign in sa Google. Subukan muli.',
        'Use a Google account with a verified email address.': 'Gumamit ng Google account na may beripikadong email address.',
        'This email belongs to a staff or administrator account. Use a different applicant email.': 'Para ito sa staff o administrator account. Gumamit ng ibang email para sa aplikante.',
        'This applicant account is linked to a different Google account. Contact the Barangay office for help.': 'Naka-link ang account na ito sa ibang Google account. Makipag-ugnayan sa tanggapan ng Barangay para sa tulong.',
        'This applicant account is inactive. Contact the Barangay office for help.': 'Hindi aktibo ang account na ito. Makipag-ugnayan sa tanggapan ng Barangay para sa tulong.',
        'Password reset link sent': 'Naipadala ang link sa pag-reset ng password',
        'If an applicant account matches that email, a password reset link has been sent.': 'Kung may katugmang account sa email na iyon, naipadala na ang link sa pag-reset ng password.',
        'This reset link is invalid or expired. Request a new one.': 'Hindi wasto o paso na ang link. Humiling ng bagong link.',
        'Your password has been reset. You can now sign in.': 'Napaltan na ang password mo. Maaari ka nang mag-login.',
        'Uploading application…': 'Ipinapasa ang aplikasyon…', 'Uploading documents…': 'Ipinapasa ang mga dokumento…',
        'Finishing submission…': 'Tinatapos ang pagpasa…', 'Each document must be 10 MB or less.': 'Dapat 10 MB o mas maliit ang bawat dokumento.',
        'The combined size of all documents must be 30 MB or less.': 'Dapat 30 MB o mas maliit ang kabuuang laki ng mga dokumento.',
        'Upload failed. Check your connection and try again.': 'Hindi naipasa. Suriin ang koneksyon at subukan muli.',
        'Received an unreadable server response. Refresh and check your application before retrying.': 'Hindi mabasa ang tugon ng server. I-refresh at tingnan muna ang aplikasyon bago subukang muli.',
        'Use a PDF, JPG, or PNG file. Convert HEIC/HEIF phone photos to JPG first.': 'Gumamit ng PDF, JPG, o PNG. I-convert muna sa JPG ang HEIC/HEIF na litrato mula sa phone.'
    });
    let language = localStorage.getItem('applicantLanguage') === 'fil' ? 'fil' : 'en';
    const tr = (text) => language === 'fil' ? (translations[text] || text) : text;
    const staticEnglishText = new WeakMap();
    const applyLanguage = () => {
        document.documentElement.lang = language === 'fil' ? 'fil' : 'en';
        document.querySelectorAll('[data-language-switch]').forEach((select) => { select.value = language; });
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            const node = walker.currentNode;
            if (!staticEnglishText.has(node)) staticEnglishText.set(node, node.nodeValue);
            const source = staticEnglishText.get(node);
            const trimmed = source.trim();
            if (trimmed) node.nodeValue = source.replace(trimmed, tr(trimmed));
        }
    };

    const api = async (path, options = {}) => {
        const multipart = options.body instanceof FormData;
        const request = () => fetch(`${appBase}/${path.replace(/^\//, '')}`, {
            credentials: 'same-origin',
            ...options,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, ...(options.body && !multipart ? { 'Content-Type': 'application/json' } : {}), ...options.headers },
        });
        let response = await request();
        if (response.status === 419 && path !== 'auth/token') {
            const tokenResponse = await fetch(`${appBase}/auth/token`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const tokenPayload = await tokenResponse.json().catch(() => ({}));
            if (tokenResponse.ok && tokenPayload.token) {
                csrfToken = tokenPayload.token;
                document.querySelector('meta[name="csrf-token"]').content = csrfToken;
                response = await request();
            }
        }
        const payload = response.status === 204 ? null : await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload?.message || `Request failed (${response.status}).`);
        return payload;
    };
    const uploadWithProgress = async (path, body, onProgress) => {
        const send = () => new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open('POST', `${appBase}/${path.replace(/^\//, '')}`);
            request.withCredentials = true;
            request.setRequestHeader('Accept', 'application/json');
            if (csrfToken) request.setRequestHeader('X-CSRF-TOKEN', csrfToken);
            request.upload.addEventListener('progress', (event) => {
                onProgress(event.lengthComputable ? Math.min(100, Math.round((event.loaded / event.total) * 100)) : null);
            });
            request.addEventListener('load', () => {
                let payload = {};
                try {
                    payload = request.responseText ? JSON.parse(request.responseText) : null;
                } catch {
                    if (request.status >= 200 && request.status < 300) {
                        reject(new Error(tr('Received an unreadable server response. Refresh and check your application before retrying.')));
                        return;
                    }
                }
                if (request.status >= 200 && request.status < 300 && (!payload || typeof payload !== 'object' || Array.isArray(payload))) {
                    reject(new Error(tr('Received an unreadable server response. Refresh and check your application before retrying.')));
                    return;
                }
                resolve({ status: request.status, payload });
            });
            request.addEventListener('error', () => reject(new Error(tr('Upload failed. Check your connection and try again.'))));
            request.addEventListener('abort', () => reject(new Error(tr('Upload failed. Check your connection and try again.'))));
            request.send(body);
        });
        let response = await send();
        if (response.status === 419 && path !== 'auth/token') {
            await refreshToken();
            response = await send();
        }
        if (response.status < 200 || response.status >= 300) {
            throw new Error(response.payload?.message || `Request failed (${response.status}).`);
        }
        return response.payload;
    };
    const beginUpload = (form, button, status, busyLabel) => {
        const progress = document.querySelector('#uploadProgress');
        const originalLabel = button.innerHTML;
        form.dataset.uploading = 'true';
        form.setAttribute('aria-busy', 'true');
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = `${escapeHtml(tr(busyLabel))}<span class="button-spinner" aria-hidden="true"></span>`;
        progress.hidden = false;
        progress.classList.add('is-indeterminate');
        progress.querySelector('span').style.transform = '';
        progress.setAttribute('aria-label', tr(busyLabel));
        progress.removeAttribute('aria-valuenow');
        const update = (percent) => {
            if (percent === null) return;
            if (percent >= 100) {
                progress.classList.add('is-indeterminate');
                progress.removeAttribute('aria-valuenow');
                status.textContent = tr('Finishing submission…');
                return;
            }
            progress.classList.remove('is-indeterminate');
            progress.querySelector('span').style.transform = `scaleX(${percent / 100})`;
            progress.setAttribute('aria-valuenow', String(percent));
            status.textContent = `${tr(busyLabel)} ${percent}%`;
        };
        let finished = false;
        return {
            update,
            finish: () => {
                if (finished) return;
                finished = true;
                delete form.dataset.uploading;
                form.removeAttribute('aria-busy');
                button.disabled = false;
                button.removeAttribute('aria-busy');
                button.innerHTML = originalLabel;
                progress.hidden = true;
                progress.classList.add('is-indeterminate');
                progress.querySelector('span').style.transform = '';
                progress.removeAttribute('aria-valuenow');
            }
        };
    };
    const refreshToken = async () => {
        const result = await api('auth/token');
        csrfToken = result.token;
        document.querySelector('meta[name="csrf-token"]').content = result.token;
    };
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
    const showToast = (message) => {
        const toast = document.querySelector('#toast');
        toast.textContent = message;
        toast.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 3200);
    };
    const isSupportedDocument = (file) => {
        const extension = file.name.split('.').pop().toLowerCase();
        const mimeTypes = {
            pdf: ['application/pdf', 'application/x-pdf'],
            jpg: ['image/jpeg', 'image/pjpeg'],
            jpeg: ['image/jpeg', 'image/pjpeg'],
            png: ['image/png']
        };
        return Boolean(mimeTypes[extension] && (!file.type || mimeTypes[extension].includes(file.type.toLowerCase())));
    };
    const setAccessMessage = (message, isError = true) => {
        const target = document.querySelector('#accessMessage');
        target.textContent = tr(message);
        target.classList.toggle('is-error', isError);
    };
    const selectedFields = () => document.querySelector(`[data-application-fields="${document.querySelector('#applicationType').value}"]`);
    const requiredDocumentsFor = (type, program) => {
        const rule = type === 'student'
            ? requirementRules.find((item) => item.program === 'Educational assistance')
            : requirementRules.find((item) => item.program === program);
        if (rule?.required_documents?.length) return rule.required_documents;
        if (type === 'student') return ['Valid barangay ID', 'School enrollment document'];
        if (type === 'beneficiary') return ['Valid barangay ID', 'Proof of residency'];
        return ['Valid barangay ID', 'Project proposal'];
    };
    const updateRequiredDocuments = () => {
        const type = document.querySelector('#applicationType').value;
        const programSelect = document.querySelector('#applicationProgram');
        const program = type === 'student' ? 'Educational assistance' : type === 'beneficiary' ? programSelect.value : 'Livelihood support';
        const required = requiredDocumentsFor(type, program);
        activeDocumentTypes = [...new Set([...required, 'Other supporting document'])];
        const heading = document.querySelector('#requiredDocumentsHeading');
        const list = document.querySelector('#applicationRequiredDocuments');
        heading.textContent = `${tr(type === 'student' ? 'Student assistance requirements' : type === 'beneficiary' ? 'Assistance requirements' : 'Livelihood requirements')}`;
        list.innerHTML = required.map((item) => `<li>${escapeHtml(tr(item))}</li>`).join('');
        document.querySelectorAll('[data-document-type]').forEach((select) => {
            const current = select.value;
            select.innerHTML = `<option value="">${escapeHtml(tr('Select document'))}</option>${activeDocumentTypes.map((item) => `<option value="${escapeHtml(item)}">${escapeHtml(tr(item))}</option>`).join('')}`;
            if (activeDocumentTypes.includes(current)) select.value = current;
        });
    };
    const populateApplicantPrograms = () => {
        const programSelect = document.querySelector('#applicationProgram');
        const current = programSelect.value;
        const applicantPrograms = requirementRules.filter((rule) => rule.program !== 'Educational assistance');
        programSelect.innerHTML = `<option value="">${escapeHtml(tr('Select assistance program'))}</option>${applicantPrograms.map((rule) => `<option value="${escapeHtml(rule.program)}">${escapeHtml(tr(rule.program))}</option>`).join('')}`;
        if (applicantPrograms.some((rule) => rule.program === current)) programSelect.value = current;
    };
    const loadRequirementRules = async () => {
        try {
            const result = await api('applicant/requirements');
            requirementRules = result.data || [];
            populateApplicantPrograms();
            updateRequiredDocuments();
        } catch (error) {
            showToast(error.message);
        }
    };
    const switchFields = () => {
        const type = document.querySelector('#applicationType').value;
        document.querySelectorAll('[data-application-fields]').forEach((fieldset) => {
            const active = fieldset.dataset.applicationFields === type;
            fieldset.hidden = !active;
            fieldset.disabled = !active;
        });
    };
    const showWorkspace = (session) => {
        if (session.role !== 'applicant') return;
        document.querySelector('#accessPanel').hidden = true;
        document.querySelector('#workspace').hidden = false;
        document.querySelector('#accountName').textContent = session.name || session.email || 'Applicant';
        document.querySelector('#welcomeName').textContent = (session.name || 'Applicant').split(' ')[0];
        loadRequirementRules();
        loadApplications();
        loadNotifications();
        if (!notificationTimer) notificationTimer = setInterval(() => {
            if (!document.querySelector('#workspace').hidden && document.visibilityState === 'visible') loadNotifications(true);
        }, 30000);
    };
    const formatDate = (value) => value ? new Date(value).toLocaleDateString(language === 'fil' ? 'fil-PH' : 'en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : (language === 'fil' ? 'Wala pang petsa' : 'Date pending');
    const renderNotifications = () => {
        const list = document.querySelector('#notificationList');
        const badge = document.querySelector('#notificationBadge');
        const unread = notificationRows.filter((item) => !item.read_at).length;
        badge.textContent = unread > 99 ? '99+' : String(unread);
        badge.hidden = unread === 0;
        document.querySelector('#notificationBell').setAttribute('aria-label', `${tr('Notifications')}${unread ? ` (${unread})` : ''}`);
        list.innerHTML = notificationRows.length ? notificationRows.map((item) => {
            const title = language === 'fil' ? item.title_fil : item.title_en;
            const message = language === 'fil' ? item.message_fil : item.message_en;
            const when = item.created_at ? new Date(item.created_at).toLocaleString(language === 'fil' ? 'fil-PH' : 'en-PH', { dateStyle: 'medium', timeStyle: 'short' }) : '';
            return `<button class="notification-item ${item.read_at ? '' : 'is-unread'}" type="button" data-notification-id="${escapeHtml(item.id)}"><span class="notification-item-title">${escapeHtml(title)}</span><span class="notification-item-message">${escapeHtml(message)}</span><time>${escapeHtml(when)}</time></button>`;
        }).join('') : `<p class="notification-empty">${escapeHtml(tr('No notifications yet.'))}</p>`;
    };
    const loadNotifications = async (silent = false) => {
        try {
            const result = await api('applicant/notifications');
            const rows = result.data || [];
            if (notificationsLoaded) {
                const newest = rows.find((item) => !item.read_at && !knownNotificationIds.has(item.id));
                if (newest) showToast(language === 'fil' ? newest.title_fil : newest.title_en);
            }
            notificationRows = rows;
            knownNotificationIds = new Set(rows.map((item) => item.id));
            notificationsLoaded = true;
            renderNotifications();
        } catch (error) {
            if (!silent) showToast(error.message || tr('Unable to load notifications.'));
        }
    };
    const positionNotificationPanel = () => {
        const panel = document.querySelector('#notificationPanel');
        if (panel.hidden) return;
        const bell = document.querySelector('#notificationBell');
        const bounds = bell.getBoundingClientRect();
        const panelWidth = Math.min(360, Math.max(0, window.innerWidth - 28));
        const left = Math.max(14, Math.min(bounds.right - panelWidth, window.innerWidth - panelWidth - 14));
        const top = Math.max(8, Math.min(bounds.bottom + 8, window.innerHeight - 80));
        panel.style.setProperty('--notification-panel-left', `${left}px`);
        panel.style.setProperty('--notification-panel-top', `${top}px`);
    };
    const loadApplications = async () => {
        const list = document.querySelector('#applicationList');
        list.innerHTML = '<div class="empty-state">Loading your applications…</div>';
        try {
            const result = await api('applicant/applications');
            const rows = result.data || [];
            const activeApplication = rows.some((application) => !['Released', 'Rejected'].includes(application.status));
            document.querySelector('#applicationForm').hidden = activeApplication;
            document.querySelector('.application-panel').hidden = activeApplication;
            document.querySelector('.application-panel .panel-heading .eyebrow').textContent = tr(activeApplication ? 'Current application' : 'New application');
            document.querySelector('.application-panel .panel-heading h2').textContent = tr(activeApplication ? 'Complete your application' : 'Choose a program');
            document.querySelector('.workspace-grid').classList.toggle('has-open-application', activeApplication);
            list.innerHTML = rows.map((application) => {
                const program = application.program || application.data?.['Business / project name'] || 'Application';
                const label = application.type === 'student' ? 'Student assistance' : application.type === 'beneficiary' ? 'Barangay assistance' : 'Livelihood support';
                const status = String(application.status || 'Pending').toLowerCase().replace(/[^a-z]+/g, '-');
                const documentCount = (application.data?.['Uploaded documents'] || []).length;
                const period = application.assistance_period || application.data?.['Assistance period'] || 'Not specified';
                return `<article class="application-card"><h3>${escapeHtml(label)} · ${escapeHtml(program)}</h3><span class="reference">${escapeHtml(application.reference)}</span><div class="application-meta"><span class="status status-${status}">${escapeHtml(application.status || 'Pending')}</span><time>${escapeHtml(formatDate(application.submitted_at))}</time></div><small>Assistance period: ${escapeHtml(period)}</small>${application.details_locked ? '<p class="tracking-caption">Application details are temporarily unavailable. Please contact the barangay administrator.</p>' : `<small class="document-count">${documentCount} supporting document${documentCount === 1 ? '' : 's'} submitted</small><small>Residency: ${escapeHtml(application.residency_status || 'Pending Verification')} · Specimen signature: ${escapeHtml(application.specimen_signature_status || 'Pending Verification')} · Claiming: ${escapeHtml(application.claiming_status || 'Not yet released')}</small>${application.type === 'livelihood' ? `<small>Participation: ${escapeHtml(application.participation_status || 'Registered')} (${Number(application.participation_progress || 0)}%) · ${escapeHtml(application.completion_status || 'Not completed')}</small>` : ''}${application.data?.['Review note'] ? `<p class="tracking-caption">Review note: ${escapeHtml(application.data['Review note'])}</p>` : ''}`}</article>`;
            }).join('') || '<div class="empty-state">No applications yet. Choose a program and submit your first application.</div>';
            if (!rows.length) list.querySelector('.empty-state').textContent = tr('No applications yet. Choose a program and submit your first application.');
            rows.forEach((application, index) => {
                if (['Released', 'Rejected'].includes(application.status)) return;
                const card = list.querySelectorAll('.application-card')[index];
                if (!card) return;
                card.querySelector('.status').textContent = tr(application.status || 'Pending');
                const documentCount = (application.data?.['Uploaded documents'] || []).length;
                card.querySelector('.document-count').textContent = language === 'fil'
                    ? `${documentCount} suportang dokumento ang naipasa`
                    : `${documentCount} supporting document${documentCount === 1 ? '' : 's'} submitted`;
                if (!documentCount) {
                    const followUp = document.createElement('small');
                    followUp.className = 'document-follow-up is-follow-up';
                    followUp.textContent = tr('Documents: To be followed');
                    card.append(followUp);
                }
                const reviewNote = card.querySelector('.tracking-caption');
                if (reviewNote && reviewNote.textContent.startsWith('Review note:')) reviewNote.textContent = `${tr('Review note:')} ${application.data['Review note']}`;
                const missing = application.missing_documents || [];
                const missingList = missing.map((item) => `<li>${escapeHtml(tr(item))}</li>`).join('');
                const deadline = application.document_deadline
                    ? `<p class="document-deadline">${escapeHtml(tr('Deadline to submit documents:'))} <strong>${escapeHtml(formatDate(application.document_deadline))}</strong></p>`
                    : (missing.length ? `<p class="document-deadline">${escapeHtml(tr('No submission deadline has been set yet. Please contact the Barangay office.'))}</p>` : '');
                const notice = `<section class="requirements-reminder ${missing.length ? 'has-missing' : 'all-submitted'}"><strong>${escapeHtml(tr(missing.length ? 'You have not submitted these required documents yet:' : 'All currently required documents have been submitted. Please wait for the review.'))}</strong>${missing.length ? `<ul>${missingList}</ul>` : ''}${deadline}</section>`;
                const originalsNotice = `<p class="document-notice">${escapeHtml(tr('Please bring the original documents or certified true copies to your scheduled orientation or event for in-person verification.'))}</p>`;
                const upload = missing.length ? `<form class="missing-upload-form" data-missing-upload="${escapeHtml(application.reference)}"><div class="missing-upload-rows">${missing.map((item) => `<label>${escapeHtml(tr(item))}<input type="file" data-missing-file="${escapeHtml(item)}" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></label>`).join('')}</div><button class="button button-primary" type="submit">${escapeHtml(tr('Upload missing documents'))}</button><p class="form-message" data-upload-message role="status"></p></form>` : '';
                card.insertAdjacentHTML('beforeend', notice + originalsNotice + upload);
            });
        } catch (error) {
            document.querySelector('#applicationForm').hidden = false;
            document.querySelector('.application-panel').hidden = false;
            document.querySelector('.workspace-grid').classList.remove('has-open-application');
            list.innerHTML = `<div class="empty-state">${escapeHtml(error.message)}</div>`;
        }
    };
    const formObject = (form) => {
        const data = {};
        for (const [key, value] of new FormData(form).entries()) {
            if (key.endsWith('[]')) {
                const arrayKey = key.slice(0, -2);
                data[arrayKey] = [...(data[arrayKey] || []), value];
            } else data[key] = value;
        }
        return data;
    };
    const updateDocumentRemoveButtons = () => {
        const rows = [...documentRows.children];
        rows.forEach((row) => { row.querySelector('[data-remove-document]').disabled = rows.length === 1; });
        document.querySelector('#addDocument').disabled = rows.length >= 10;
    };
    const addDocumentRow = () => {
        if (documentRows.children.length >= 10) return;
        const row = document.createElement('div');
        row.className = 'document-row';
        row.innerHTML = `<label>Document type<select data-document-type required><option value="">${escapeHtml(tr('Select document'))}</option>${activeDocumentTypes.map((type) => `<option value="${escapeHtml(type)}">${escapeHtml(tr(type))}</option>`).join('')}</select></label><label>Choose file<input data-document-file type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required></label><button class="document-remove" data-remove-document type="button" aria-label="Remove document">Remove</button>`;
        documentRows.append(row);
        updateDocumentRemoveButtons();
    };

    const documentRows = document.querySelector('#documentRows');
    addDocumentRow();
    document.querySelector('#addDocument').addEventListener('click', addDocumentRow);
    documentRows.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-document]');
        if (!remove || documentRows.children.length === 1) return;
        remove.closest('.document-row').remove();
        updateDocumentRemoveButtons();
    });

    document.querySelectorAll('[data-auth-tab]').forEach((button) => button.addEventListener('click', () => {
        const register = button.dataset.authTab === 'register';
        document.querySelectorAll('[data-auth-tab]').forEach((tab) => tab.classList.toggle('is-active', tab === button));
        document.querySelector('#loginForm').hidden = register;
        document.querySelector('#registerForm').hidden = !register;
        document.querySelector('#forgotPasswordForm').hidden = true;
        document.querySelector('#resetPasswordForm').hidden = true;
        document.querySelector('#showForgotPassword').hidden = register;
        if (googleSignInButton) googleSignInButton.hidden = false;
        setAccessMessage('');
    }));
    document.querySelector('#showForgotPassword').addEventListener('click', () => {
        document.querySelector('#loginForm').hidden = true;
        document.querySelector('#registerForm').hidden = true;
        document.querySelector('#forgotPasswordForm').hidden = false;
        document.querySelector('#resetPasswordForm').hidden = true;
        document.querySelector('#showForgotPassword').hidden = true;
        document.querySelectorAll('[data-auth-tab]').forEach((tab) => { tab.hidden = true; });
        if (googleSignInButton) googleSignInButton.hidden = true;
        document.querySelector('#forgotPasswordForm [name="email"]').value = document.querySelector('#loginForm [name="email"]').value;
        setAccessMessage('');
    });
    document.querySelector('#backToLogin').addEventListener('click', () => {
        document.querySelector('#forgotPasswordForm').hidden = true;
        document.querySelector('#loginForm').hidden = false;
        document.querySelector('#showForgotPassword').hidden = false;
        document.querySelectorAll('[data-auth-tab]').forEach((tab) => { tab.hidden = false; });
        if (googleSignInButton) googleSignInButton.hidden = false;
        setAccessMessage('');
    });
    document.querySelector('#forgotPasswordForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const result = await api('auth/applicant/password/email', { method: 'POST', body: JSON.stringify(formObject(event.currentTarget)) });
            setAccessMessage(result.message, false);
        } catch (error) {
            setAccessMessage(error.message);
        }
    });
    document.querySelector('#resetPasswordForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const result = await api('auth/applicant/password/reset', { method: 'POST', body: JSON.stringify(formObject(event.currentTarget)) });
            const email = document.querySelector('#resetEmail').value;
            event.currentTarget.reset();
            document.querySelector('#resetPasswordForm').hidden = true;
            document.querySelector('#loginForm').hidden = false;
            document.querySelector('#showForgotPassword').hidden = false;
            document.querySelectorAll('[data-auth-tab]').forEach((tab) => { tab.hidden = false; });
            document.querySelector('#loginForm [name="email"]').value = email;
            history.replaceState({}, '', window.location.pathname);
            setAccessMessage(result.message, false);
        } catch (error) {
            setAccessMessage(error.message);
        }
    });
    document.querySelector('#applicationType').addEventListener('change', () => { switchFields(); updateRequiredDocuments(); });
    document.querySelector('#applicationProgram').addEventListener('change', updateRequiredDocuments);
    document.querySelector('#refreshApplications').addEventListener('click', loadApplications);
    document.querySelector('#notificationBell').addEventListener('click', () => {
        const panel = document.querySelector('#notificationPanel');
        panel.hidden = !panel.hidden;
        document.querySelector('#notificationBell').setAttribute('aria-expanded', String(!panel.hidden));
        if (!panel.hidden) {
            positionNotificationPanel();
            loadNotifications(true);
        }
    });
    window.addEventListener('resize', positionNotificationPanel);
    window.addEventListener('orientationchange', positionNotificationPanel);
    document.querySelector('#notificationList').addEventListener('click', async (event) => {
        const item = event.target.closest('[data-notification-id]');
        if (!item) return;
        try {
            await api(`applicant/notifications/${encodeURIComponent(item.dataset.notificationId)}/read`, { method: 'PATCH' });
            await loadNotifications(true);
        } catch (error) {
            showToast(error.message);
        }
    });
    document.querySelector('#markAllNotificationsRead').addEventListener('click', async () => {
        try {
            await api('applicant/notifications/read-all', { method: 'POST' });
            await loadNotifications(true);
        } catch (error) {
            showToast(error.message);
        }
    });
    document.addEventListener('click', (event) => {
        if (event.target.closest('.notification-menu')) return;
        document.querySelector('#notificationPanel').hidden = true;
        document.querySelector('#notificationBell').setAttribute('aria-expanded', 'false');
    });
    document.querySelectorAll('[data-language-switch]').forEach((select) => select.addEventListener('change', () => {
        language = select.value === 'fil' ? 'fil' : 'en';
        localStorage.setItem('applicantLanguage', language);
        applyLanguage();
        populateApplicantPrograms();
        updateRequiredDocuments();
        loadApplications();
        renderNotifications();
    }));
    document.querySelector('#applicationList').addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-missing-upload]');
        if (!form) return;
        event.preventDefault();
        if (form.dataset.uploading === 'true') return;
        const message = form.querySelector('[data-upload-message]');
        message.textContent = '';
        message.classList.remove('is-error');
        const payload = new FormData();
        let index = 0;
        let totalSize = 0;
        let invalidSize = false;
        let invalidFormat = false;
        form.querySelectorAll('[data-missing-file]').forEach((input) => {
            if (!input.files?.[0]) return;
            const file = input.files[0];
            if (!isSupportedDocument(file)) invalidFormat = true;
            if (file.size > 10 * 1024 * 1024) invalidSize = true;
            totalSize += file.size;
            payload.append(`documents[${index}][type]`, input.dataset.missingFile);
            payload.append(`documents[${index}][file]`, file);
            index += 1;
        });
        if (!index) {
            message.textContent = language === 'fil' ? 'Pumili muna ng kahit isang kulang na dokumento.' : 'Choose at least one missing document to upload.';
            message.classList.add('is-error');
            return;
        }
        if (invalidFormat || invalidSize || totalSize > 30 * 1024 * 1024) {
            message.textContent = tr(invalidFormat ? 'Use a PDF, JPG, or PNG file. Convert HEIC/HEIF phone photos to JPG first.' : invalidSize ? 'Each document must be 10 MB or less.' : 'The combined size of all documents must be 30 MB or less.');
            message.classList.add('is-error');
            return;
        }
        const button = form.querySelector('button[type="submit"]');
        const upload = beginUpload(form, button, message, 'Uploading documents…');
        try {
            await uploadWithProgress(`applicant/applications/${encodeURIComponent(form.dataset.missingUpload)}/documents`, payload, upload.update);
            upload.finish();
            await loadApplications();
            await loadNotifications(true);
            showToast(language === 'fil' ? 'Naipasa na ang mga dokumento.' : 'Documents submitted.');
        } catch (error) {
            message.textContent = error.message;
            message.classList.add('is-error');
        } finally {
            upload.finish();
        }
    });
    document.querySelector('#loginForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api('auth/applicant/login', { method: 'POST', body: JSON.stringify(formObject(event.currentTarget)) });
            await refreshToken();
            showWorkspace(await api('auth/session?portal=applicant'));
        } catch (error) {
            setAccessMessage(error.message);
        }
    });
    document.querySelector('#registerForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api('auth/applicant/register', { method: 'POST', body: JSON.stringify(formObject(event.currentTarget)) });
            await refreshToken();
            showWorkspace(await api('auth/session?portal=applicant'));
        } catch (error) {
            setAccessMessage(error.message);
        }
    });
    document.querySelector('#applicationForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        if (form.dataset.uploading === 'true') return;
        const type = document.querySelector('#applicationType').value;
        const message = document.querySelector('#applicationMessage');
        message.textContent = '';
        message.classList.remove('is-error');
        const payload = new FormData();
        payload.append('type', type);
        for (const [name, value] of new FormData(form).entries()) {
            if (value instanceof File) continue;
            payload.append(`data[${name}]`, value);
        }
        let totalSize = 0;
        let invalidSize = false;
        let invalidFormat = false;
        let missingFile = false;
        [...documentRows.children].forEach((row, index) => {
            const file = row.querySelector('[data-document-file]').files[0];
            if (!file) {
                missingFile = true;
                return;
            }
            if (!isSupportedDocument(file)) invalidFormat = true;
            if (file.size > 10 * 1024 * 1024) invalidSize = true;
            totalSize += file.size;
            payload.append(`documents[${index}][type]`, row.querySelector('[data-document-type]').value);
            payload.append(`documents[${index}][file]`, file);
        });
        if (missingFile) {
            message.textContent = language === 'fil' ? 'Pumili ng file para sa bawat dokumentong idinaragdag.' : 'Choose a file for each document you add.';
            message.classList.add('is-error');
            return;
        }
        if (invalidFormat || invalidSize || totalSize > 30 * 1024 * 1024) {
            message.textContent = tr(invalidFormat ? 'Use a PDF, JPG, or PNG file. Convert HEIC/HEIF phone photos to JPG first.' : invalidSize ? 'Each document must be 10 MB or less.' : 'The combined size of all documents must be 30 MB or less.');
            message.classList.add('is-error');
            return;
        }
        const button = form.querySelector('button[type="submit"]');
        const upload = beginUpload(form, button, message, 'Uploading application…');
        try {
            const result = await uploadWithProgress('applicant/applications', payload, upload.update);
            upload.finish();
            form.reset();
            documentRows.replaceChildren();
            addDocumentRow();
            switchFields();
            message.textContent = result.already_submitted
                ? `This application is already on file. Reference: ${result.reference}. Check My applications for its status.`
                : `Submitted successfully. Your reference is ${result.reference}.`;
            showToast(result.already_submitted ? 'Existing application loaded.' : 'Application submitted for review.');
            await loadApplications();
            await loadNotifications(true);
        } catch (error) {
            message.textContent = error.message;
            message.classList.add('is-error');
        } finally {
            upload.finish();
        }
    });
    document.querySelector('#logoutButton').addEventListener('click', async () => {
        try {
            await api('auth/logout', { method: 'POST', body: JSON.stringify({ portal: 'applicant' }) });
            window.location.reload();
        } catch (error) {
            showToast(error.message);
        }
    });

    switchFields();
    updateRequiredDocuments();
    applyLanguage();
    const googleAuthError = resetLinkParameters.get('google_error');
    if (googleAuthError) {
        setAccessMessage(googleAuthErrorMessages[googleAuthError] || googleAuthErrorMessages.provider_error);
        const cleanUrl = new URL(window.location.href);
        cleanUrl.searchParams.delete('google_error');
        history.replaceState({}, '', cleanUrl);
    }
    if (resetLinkToken) {
        document.querySelector('#loginForm').hidden = true;
        document.querySelector('#registerForm').hidden = true;
        document.querySelector('#forgotPasswordForm').hidden = true;
        document.querySelector('#showForgotPassword').hidden = true;
        document.querySelectorAll('[data-auth-tab]').forEach((tab) => { tab.hidden = true; });
        if (googleSignInButton) googleSignInButton.hidden = true;
        document.querySelector('#resetPasswordForm').hidden = false;
        document.querySelector('#resetToken').value = resetLinkToken;
        document.querySelector('#resetEmail').value = resetLinkEmail;
    }
    refreshToken().then(() => api('auth/session?portal=applicant')).then((session) => {
        if (session.authenticated && session.role === 'applicant' && !resetLinkToken) showWorkspace(session);
    }).catch((error) => setAccessMessage(`Unable to connect to the system: ${error.message}`));
})();
