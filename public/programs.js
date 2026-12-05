(() => {
    const appBase = document.querySelector('meta[name="app-base"]')?.content.replace(/\/$/, '') || '';
    const portalRole = document.querySelector('meta[name="portal-role"]')?.content || 'administrator';
    let csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const state = { user: null, rules: [], students: [], beneficiaries: [], livelihoods: [], attendance: [], trainings: [], staff: [], participants: [], review: null };
    const viewTitles = { overview: 'Overview', students: 'Student assistance', beneficiaries: 'Beneficiaries', requirements: 'Qualification rules', attendance: 'Attendance records', livelihood: 'Livelihood participants', training: 'Training schedule', reports: 'Basic reports', staff: 'Staff accounts' };
    let toastTimer;

    const api = async (path, options = {}) => {
        const request = () => fetch(`${appBase}/${path.replace(/^\//, '')}`, {
            credentials: 'same-origin',
            ...options,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Portal-Role': portalRole, ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...options.headers },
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
    const refreshCsrfToken = async () => {
        const result = await api('auth/token');
        csrfToken = result.token;
        document.querySelector('meta[name="csrf-token"]').content = result.token;
    };
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
    const appData = (record) => record?.data || {};
    const formatDate = (value) => value ? new Date(`${value}T00:00:00`).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '—';
    const formatDateTime = (value) => value ? new Date(value).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' }) : '—';
    const statusClass = (value) => `status-${String(value || '').toLowerCase().replace(/[^a-z]+/g, '-')}`;
    const statusPill = (value) => `<span class="status-pill ${statusClass(value)}">${escapeHtml(value || 'Pending')}</span>`;
    const applicationChecks = (record) => `<small>Period: ${escapeHtml(record.assistance_period || appData(record)['Assistance period'] || 'Not specified')}</small><small>Residency: ${escapeHtml(record.residency_status || 'Pending Verification')} · Signature: ${escapeHtml(record.specimen_signature_status || 'Pending Verification')} · Claiming: ${escapeHtml(record.claiming_status || 'Not yet released')}</small>`;
    const recordStatusFields = (type) => {
        const fields = {
            residency_status: document.querySelector('#residencyStatus').value,
            residency_notes: document.querySelector('#residencyNotes').value.trim() || null,
            specimen_signature_status: document.querySelector('#specimenSignatureStatus').value,
            specimen_signature_notes: document.querySelector('#specimenSignatureNotes').value.trim() || null,
            claiming_status: document.querySelector('#claimingStatus').value,
        };
        if (type === 'livelihood') {
            fields.participation_status = document.querySelector('#participationStatus').value;
            fields.participation_progress = Number(document.querySelector('#participationProgress').value || 0);
            fields.completion_status = document.querySelector('#completionStatus').value;
            fields.completion_date = document.querySelector('#completionDate').value || null;
        }
        return fields;
    };
    const hasAdministratorAccess = () => state.user?.role === 'administrator';
    const isAdministrator = () => portalRole === 'administrator' && hasAdministratorAccess();
    const canReviewDocuments = () => hasAdministratorAccess() || state.user?.role === 'staff';
    const recordActions = (record) => `${record.details_locked ? '<span class="mini-button" title="Restore the original APP_KEY to review this application">Details locked</span>' : `${canReviewDocuments() ? `<button class="mini-button" data-review="${escapeHtml(record.id)}">${isAdministrator() ? 'Review' : 'Review documents'}</button>` : ''}${(appData(record)['Uploaded documents'] || []).map((document) => `<a class="mini-button" href="${appBase}/records/${encodeURIComponent(record.id)}/documents/${encodeURIComponent(document.id)}?portal=${encodeURIComponent(portalRole)}" target="_blank" rel="noopener" aria-label="View ${escapeHtml(document.type)}">View ${escapeHtml(document.type)}</a>`).join('')}`}<button class="mini-button" data-history="${escapeHtml(record.id)}">History</button>`;
    const rowsOrEmpty = (rows, columns, message) => rows || `<tr><td class="empty-cell" colspan="${columns}">${escapeHtml(message)}</td></tr>`;
    const showToast = (message, isError = false) => {
        const toast = document.querySelector('#toast');
        toast.textContent = message;
        toast.classList.toggle('is-error', isError);
        toast.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 3200);
    };
    const setFormMessage = (form, message, isError = false) => {
        const target = form.querySelector('[data-form-message]');
        if (!target) return;
        target.textContent = message;
        target.classList.toggle('is-error', isError);
    };
    const formData = (form) => Object.fromEntries(new FormData(form).entries());
    const submitJson = (type, data) => api('records', { method: 'POST', body: JSON.stringify({ type, data }) });
    const statusValue = (status) => status === 'Attended' ? 'Present' : status;

    const showAuth = (canRegister) => {
        document.querySelector('#authScreen').hidden = false;
        document.querySelector('#appShell').hidden = true;
        document.querySelector('#loginForm').hidden = canRegister;
        document.querySelector('#setupForm').hidden = !canRegister;
        document.querySelector('#authMessage').textContent = '';
    };
    const setRegistrationPanelVisible = (panel, visible) => {
        const button = document.querySelector(`[data-toggle-panel="${panel.id}"]`);
        panel.hidden = !visible;
        if (!button) return;
        button.setAttribute('aria-expanded', String(visible));
        button.textContent = visible ? 'Cancel registration' : button.dataset.closedLabel;
        if (visible) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    const closeRegistrationPanel = (form) => {
        const panel = form.closest('[data-collapsible-form]');
        if (panel) setRegistrationPanelVisible(panel, false);
    };
    const bindCollapsibleForms = () => {
        document.querySelectorAll('[data-toggle-panel]').forEach((button) => {
            const panel = document.getElementById(button.dataset.togglePanel);
            if (!panel) return;
            button.addEventListener('click', () => setRegistrationPanelVisible(panel, panel.hidden));
            panel.querySelector('[data-cancel-form]')?.addEventListener('click', () => {
                const form = panel.querySelector('form');
                form?.reset();
                if (form) setFormMessage(form, '');
                setRegistrationPanelVisible(panel, false);
            });
        });
    };
    const showApp = (session) => {
        const canAccessPortal = session.role === portalRole;
        if (!canAccessPortal) {
            showAuth(false);
            document.querySelector('#authMessage').textContent = portalRole === 'staff'
                ? 'Sign in with a staff or administrator account to use this portal.'
                : 'Sign in with an administrator account to use this portal.';
            return;
        }
        state.user = session;
        document.querySelector('#authScreen').hidden = true;
        document.querySelector('#appShell').hidden = false;
        document.querySelector('#appShell').classList.toggle('is-staff', !isAdministrator());
        document.querySelector('#userName').textContent = session.name || session.email || 'Administrator';
        document.querySelector('#userRole').textContent = isAdministrator() ? 'Administrator' : 'Barangay staff';
        document.querySelectorAll('[data-admin-only]').forEach((element) => {
            if (element.matches('[data-view]')) element.hidden = true;
            else element.hidden = !isAdministrator() || element.hasAttribute('data-collapsible-form');
        });
        document.querySelectorAll('[data-staff-only]').forEach((element) => { element.hidden = isAdministrator(); });
        document.querySelectorAll('[data-registration-access]').forEach((element) => {
            element.hidden = !canReviewDocuments() || element.hasAttribute('data-collapsible-form');
        });
        document.querySelector('#todayLabel').textContent = new Date().toLocaleDateString('en-PH', { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
        loadWorkspace();
    };

    const loadRows = async (type) => {
        const result = await api(`records?type=${type}&per_page=100`);
        return result.data || [];
    };
    const loadStaffAccounts = async () => {
        if (!isAdministrator()) return;
        try {
            const result = await api('admin/staff');
            state.staff = result.data || [];
            const rows = state.staff.map((user) => `<tr><td><strong>${escapeHtml(user.name)}</strong></td><td>${escapeHtml(user.email)}</td><td>${formatDateTime(user.created_at)}</td><td>${statusPill(user.is_active ? 'Active' : 'Inactive')}</td><td><button class="mini-button" data-staff-active="${escapeHtml(user.id)}" data-active="${user.is_active ? 'true' : 'false'}">${user.is_active ? 'Deactivate' : 'Activate'}</button></td></tr>`).join('');
            document.querySelector('#staffRows').innerHTML = rowsOrEmpty(rows, 5, 'No staff accounts have been created.');
        } catch (error) {
            showToast(error.message, true);
        }
    };
    const loadWorkspace = async () => {
        try {
            const [students, beneficiaries, livelihoods, attendance, trainings, rules] = await Promise.all([
                loadRows('student'), loadRows('beneficiary'), loadRows('livelihood'), loadRows('attendance'), loadRows('training'), api('qualification-rules'),
            ]);
            state.students = students;
            state.beneficiaries = beneficiaries;
            state.livelihoods = livelihoods;
            state.attendance = attendance;
            state.trainings = trainings;
            state.rules = rules.data || [];
            renderAll();
            populatePrograms();
            populateParticipants();
            renderRules();
            document.querySelector('#syncStatus').textContent = `Shared records updated ${new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })}`;
            if (isAdministrator()) loadReport();
            loadStaffAccounts();
        } catch (error) {
            showToast(error.message, true);
        }
    };

    const qualificationFor = (record, assignedRule = null) => {
        const data = appData(record);
        const program = data['Qualification rule program'] || data['Assistance program'] || record.program;
        const rule = assignedRule || state.rules.find((item) => item.program === program)
            || (record.id.startsWith('student-') ? state.rules.find((item) => item.program === 'Educational assistance') : null);
        if (!rule) return { rule: null, missing: [], attended: false, eligible: false };
        const missing = (rule.required_documents || []).filter((document) => !(data.verifiedRequirements || []).includes(document));
        const attended = !rule.required_activity || state.attendance.some((entry) => {
            const attendance = appData(entry);
            const attendanceActivity = String(attendance.activity || '').trim().toLowerCase();
            return attendance.beneficiaryReference === record.reference
                && attendanceActivity === rule.required_activity.trim().toLowerCase()
                && ['Present', 'Attended', 'Late'].includes(statusValue(entry.status));
        });
        return { rule, missing, attended, eligible: missing.length === 0 && attended };
    };

    const documentFollowUp = (record) => {
        const data = appData(record);
        const submitted = record.intake_channel === 'Walk-in'
            ? (data['Received documents'] || [])
            : [...new Set((data['Uploaded documents'] || []).map((document) => document.type))];
        const program = data['Assistance program'] || data['Support requested'] || record.program;
        const rule = state.rules.find((item) => item.program === program)
            || (record.type === 'student' ? state.rules.find((item) => item.program === 'Educational assistance') : null);
        const required = rule?.required_documents?.length ? rule.required_documents : record.type === 'student'
            ? ['Valid barangay ID', 'School enrollment document']
            : record.type === 'beneficiary'
                ? ['Valid barangay ID', 'Proof of residency']
                : ['Valid barangay ID', 'Project proposal'];
        const remaining = required.filter((item) => !submitted.includes(item));
        if (!submitted.length) return '<small class="document-follow-up is-follow-up">To be followed</small>';
        return `<small class="document-follow-up">${submitted.length} document(s) ${record.intake_channel === 'Walk-in' ? 'received' : 'submitted'}${remaining.length ? ` · ${remaining.length} to be followed` : ' · all required documents received'}</small>`;
    };

    const documentReviewSummary = (record) => {
        const data = appData(record);
        const program = data['Qualification rule program'] || data['Assistance program'] || data['Support requested'] || record.program;
        const rule = state.rules.find((item) => item.program === program)
            || (record.type === 'student' ? state.rules.find((item) => item.program === 'Educational assistance') : null);
        const required = rule?.required_documents?.length ? rule.required_documents : record.type === 'student'
            ? ['Valid barangay ID', 'School enrollment document']
            : record.type === 'beneficiary'
                ? ['Valid barangay ID', 'Proof of residency']
                : ['Valid barangay ID', 'Project proposal'];
        const extraUploads = (data['Uploaded documents'] || []).map((document) => document.type);
        const checklist = [...new Set([...required, ...extraUploads])];
        const checkedTypes = record.intake_channel === 'Walk-in'
            ? (data['Received documents'] || [])
            : (data.verifiedRequirements || []);
        const checkedCount = checklist.filter((item) => checkedTypes.includes(item)).length;
        if (!checkedCount) return '<small class="document-review-summary is-not-checked">Documents not checked</small>';
        const reviewer = data['Documents checked by'] ? ` by ${escapeHtml(data['Documents checked by'])}` : '';
        const checkedAt = data['Documents checked at'] ? ` · ${escapeHtml(formatDateTime(data['Documents checked at']))}` : '';
        const complete = checkedCount === checklist.length;
        return `<small class="document-review-summary ${complete ? 'is-checked' : 'is-partial'}">${complete ? 'All documents checked' : `Checked ${checkedCount}/${checklist.length}`}${reviewer}${checkedAt}</small>`;
    };

    const attendanceFor = (record) => state.attendance.filter((entry) => {
        const data = appData(entry);
        return data.participantReference === record.reference || data.beneficiaryReference === record.reference;
    }).sort((left, right) => String(appData(right).date || '').localeCompare(String(appData(left).date || '')));

    const attendanceSummary = (record) => {
        const entries = attendanceFor(record);
        const attended = entries.find((entry) => ['Present', 'Attended', 'Late'].includes(statusValue(entry.status)));
        const latest = attended || entries[0];
        return {
            attended: Boolean(attended),
            label: attended ? (attended.status === 'Late' ? 'Attended (late)' : 'Attended') : 'Not attended',
            detail: latest
                ? `${appData(latest).activity || latest.program || 'Activity'} · ${formatDate(appData(latest).date)} · ${latest.status} · ${latest.recorded_by || 'Unknown staff'}`
                : 'No staff attendance record',
        };
    };

    const renderAll = () => {
        renderBeneficiaries();
        renderStudents();
        renderLivelihoods();
        renderAttendance();
        renderTrainings();
        renderOverview();
    };
    const renderOverview = () => {
        const pending = state.beneficiaries.filter((record) => record.status === 'Pending');
        const metrics = {
            students: state.students.length,
            beneficiaries: state.beneficiaries.length,
            pending: pending.length,
            livelihood: state.livelihoods.length,
            trainings: state.trainings.filter((record) => record.status === 'Scheduled').length,
            attendance: state.attendance.length,
            present: state.attendance.filter((record) => ['Present', 'Attended'].includes(statusValue(record.status))).length,
            released: state.beneficiaries.filter((record) => record.status === 'Released').length,
            overdue: pending.filter((record) => Date.now() - new Date(record.submitted_at).getTime() > 7 * 86400000).length,
        };
        Object.entries(metrics).forEach(([key, value]) => document.querySelectorAll(`[data-metric="${key}"]`).forEach((node) => { node.textContent = value; }));
        document.querySelector('#pendingRows').innerHTML = rowsOrEmpty(pending.slice(0, 6).map((record) => `<tr><td><strong>${escapeHtml(record.full_name)}</strong><small>${escapeHtml(record.reference)}</small></td><td>${escapeHtml(record.program)}</td><td>${formatDateTime(record.submitted_at)}</td><td>${statusPill(record.status)}</td></tr>`).join(''), 4, 'No pending beneficiary applications.');
    };

    const renderStudents = () => {
        const query = document.querySelector('#studentSearch').value.trim().toLowerCase();
        const status = document.querySelector('#studentStatus').value;
        const filtered = state.students.filter((record) => {
            const data = appData(record);
            return (!status || record.status === status) && `${record.full_name} ${record.reference} ${record.program} ${data['School name'] || ''}`.toLowerCase().includes(query);
        });
        const html = filtered.map((record) => {
            const qualification = qualificationFor(record);
            const attendance = attendanceSummary(record);
            const data = appData(record);
            const reason = qualification.rule ? `${qualification.missing.length ? `Missing ${qualification.missing.length} document(s)` : 'Documents verified'} · ${qualification.attended ? 'activity attended' : `Awaiting ${qualification.rule.required_activity}`}` : 'No qualification rule assigned';
            return `<tr><td><strong>${escapeHtml(record.full_name)}</strong><small>${escapeHtml(record.reference)} · ${escapeHtml(data['Contact number'] || '')}</small></td><td>${escapeHtml(data['School name'] || '—')}<small>${escapeHtml(record.program || '')} · ${escapeHtml(data['Grade / year level'] || '')}</small>${applicationChecks(record)}</td><td>${documentFollowUp(record)}${documentReviewSummary(record)}<span class="qual-pill ${attendance.attended ? 'qual-ready' : 'qual-waiting'}">${escapeHtml(attendance.label)}</span><small>${escapeHtml(attendance.detail)}</small></td><td>${record.release_date ? `${formatDate(record.release_date)}<small>${record.release_amount ?? ''}</small>` : '—'}</td><td>${statusPill(record.status)}</td><td><div class="row-actions">${recordActions(record)}</div></td></tr>`;
        }).join('');
        document.querySelector('#studentRows').closest('table').querySelector('thead th:nth-child(3)').textContent = 'Attendance';
        document.querySelector('#studentRows').innerHTML = rowsOrEmpty(html, 6, 'No student applications match this search.');
    };

    const renderBeneficiaries = () => {
        const query = document.querySelector('#beneficiarySearch').value.trim().toLowerCase();
        const status = document.querySelector('#beneficiaryStatus').value;
        const filtered = state.beneficiaries.filter((record) => {
            const data = appData(record);
            return (!status || record.status === status)
                && `${record.full_name} ${record.reference} ${record.program} ${data['Requested assistance'] || ''}`.toLowerCase().includes(query);
        });
        const html = filtered.map((record) => {
            const qualification = qualificationFor(record);
            const attendance = attendanceSummary(record);
            const data = appData(record);
            const reason = qualification.rule
                ? `${qualification.missing.length ? `Missing ${qualification.missing.length} document(s)` : 'Documents verified'} · ${qualification.attended ? 'activity attended' : `Awaiting ${qualification.rule.required_activity}`}`
                : 'No qualification rule assigned';
            return `<tr><td><strong>${escapeHtml(record.full_name)}</strong><small>${escapeHtml(record.reference)} · ${escapeHtml(data['Contact number'] || '')}</small></td><td>${escapeHtml(record.program || '—')}<small>${escapeHtml(data['Requested assistance'] || '')}</small>${applicationChecks(record)}</td><td>${documentFollowUp(record)}${documentReviewSummary(record)}<span class="qual-pill ${attendance.attended ? 'qual-ready' : 'qual-waiting'}">${escapeHtml(attendance.label)}</span><small>${escapeHtml(attendance.detail)}</small></td><td>${record.release_date ? `${formatDate(record.release_date)}<small>${record.release_amount ?? ''}</small>` : '—'}</td><td>${statusPill(record.status)}</td><td><div class="row-actions">${recordActions(record)}</div></td></tr>`;
        }).join('');
        document.querySelector('#beneficiaryRows').closest('table').querySelector('thead th:nth-child(3)').textContent = 'Attendance';
        document.querySelector('#beneficiaryRows').innerHTML = rowsOrEmpty(html, 6, 'No beneficiary applications match this search.');
    };

    const renderLivelihoods = () => {
        const query = document.querySelector('#livelihoodSearch').value.trim().toLowerCase();
        const filtered = state.livelihoods.filter((record) => `${record.full_name} ${record.reference} ${record.project_name} ${record.program}`.toLowerCase().includes(query));
        const html = filtered.map((record) => {
            const data = appData(record);
            const attended = state.attendance.filter((entry) => appData(entry).participantReference === record.reference).length;
            return `<tr><td><strong>${escapeHtml(record.full_name)}</strong><small>${escapeHtml(record.reference)} · ${escapeHtml(data['Contact number'] || '')}</small></td><td>${escapeHtml(record.project_name || '—')}<small>${escapeHtml(data['Business type'] || '')}</small>${applicationChecks(record)}</td><td>${escapeHtml(record.program || '—')}${documentFollowUp(record)}${documentReviewSummary(record)}</td><td>${escapeHtml(record.participation_status || 'Registered')} · ${Number(record.participation_progress || 0)}%<small>${escapeHtml(record.completion_status || 'Not completed')} · ${formatDate(record.completion_date)}</small><small>${attended} attendance record(s)</small></td><td>${record.release_date ? `${formatDate(record.release_date)}<small>${record.release_amount ?? ''}</small>` : '—'}</td><td>${statusPill(record.status)}</td><td><div class="row-actions">${recordActions(record)}</div></td></tr>`;
        }).join('');
        document.querySelector('#livelihoodRows').innerHTML = rowsOrEmpty(html, 7, 'No livelihood participants match this search.');
    };

    const renderAttendance = () => {
        const query = document.querySelector('#attendanceSearch').value.trim().toLowerCase();
        const filtered = state.attendance.filter((record) => `${record.full_name} ${record.program} ${appData(record).activity} ${record.reference}`.toLowerCase().includes(query));
        const html = filtered.map((record) => {
            const data = appData(record);
            return `<tr><td><strong>${escapeHtml(data.participantName || record.full_name)}</strong><small>${escapeHtml(data.participantType || '')}</small></td><td>${escapeHtml(data.activity || record.program || '—')}<small>${escapeHtml(data.program || '')}</small></td><td>${formatDate(data.date)}</td><td>${statusPill(record.status)}</td><td>${escapeHtml(record.recorded_by || 'Unknown staff')}</td><td><div class="row-actions"><span class="reference-text">${escapeHtml(record.reference)}</span><button class="mini-button" data-history="attendance-${record.id}">History</button></div></td></tr>`;
        }).join('');
        document.querySelector('#attendanceRows').innerHTML = rowsOrEmpty(html, 6, 'No attendance records match this search.');
        const attendanceHeader = document.querySelector('#attendanceRows').closest('table').querySelector('thead tr');
        if (attendanceHeader.children.length === 5) {
            const staffHeader = document.createElement('th');
            staffHeader.textContent = 'Recorded by';
            attendanceHeader.insertBefore(staffHeader, attendanceHeader.lastElementChild);
        }
    };

    const renderTrainings = () => {
        const html = state.trainings.map((record) => {
            const data = appData(record);
            const count = state.attendance.filter((entry) => appData(entry).trainingReference === record.reference).length;
            const statusControl = isAdministrator() ? `<select class="table-select" data-record-status="training-${record.id}"><option ${record.status === 'Scheduled' ? 'selected' : ''}>Scheduled</option><option ${record.status === 'Completed' ? 'selected' : ''}>Completed</option><option ${record.status === 'Cancelled' ? 'selected' : ''}>Cancelled</option></select>` : statusPill(record.status);
            return `<tr><td><strong>${escapeHtml(data.title || record.full_name)}</strong><small>${escapeHtml(record.reference)}</small></td><td>${escapeHtml(record.program || '—')}</td><td>${formatDate(data.date)}<small>${escapeHtml(data.time || '')}</small></td><td>${escapeHtml(data.location || '—')}</td><td>${count} / ${escapeHtml(data.capacity || '—')}</td><td>${statusControl}</td></tr>`;
        }).join('');
        document.querySelector('#trainingRows').innerHTML = rowsOrEmpty(html, 6, 'No training schedules yet.');
    };

    const renderWalkInDocumentChecklist = (type) => {
        const form = document.querySelector(`#${type}Form`);
        if (!form) return;
        const options = form.querySelector('[data-received-options]');
        const status = form.querySelector('[data-follow-up-status]');
        if (!options || !status) return;
        const program = type === 'student' || type === 'beneficiary'
            ? form.querySelector('[name="Assistance program"]').value
            : form.querySelector('[name="Support requested"]').value.trim();
        const current = new Set([...options.querySelectorAll('[data-received-document]:checked')].map((input) => input.value));
        const rule = state.rules.find((item) => item.program === program)
            || (type === 'student' ? state.rules.find((item) => item.program === 'Educational assistance') : null);
        const required = rule?.required_documents?.length
            ? rule.required_documents
            : type === 'student'
                ? ['Valid barangay ID', 'School enrollment document']
                : type === 'beneficiary'
                    ? ['Valid barangay ID', 'Proof of residency']
                    : ['Valid barangay ID', 'Project proposal'];
        options.innerHTML = required.map((item) => `<label><input type="checkbox" data-received-document value="${escapeHtml(item)}" ${current.has(item) ? 'checked' : ''}><span>${escapeHtml(item)}</span></label>`).join('');
        const updateStatus = () => {
            const count = options.querySelectorAll('[data-received-document]:checked').length;
            const remaining = required.length - count;
            status.textContent = !count ? 'To be followed' : remaining ? `${count} received · ${remaining} to be followed` : `${count} required documents received`;
            status.classList.toggle('is-follow-up', !count);
        };
        options.querySelectorAll('[data-received-document]').forEach((input) => input.addEventListener('change', updateStatus));
        updateStatus();
    };

    const populatePrograms = () => {
        ['studentProgram', 'beneficiaryProgram'].forEach((id) => {
            const select = document.querySelector(`#${id}`);
            const current = select.value;
            select.innerHTML = '<option value="">Select program</option>' + state.rules.map((rule) => `<option value="${escapeHtml(rule.program)}">${escapeHtml(rule.program)}</option>`).join('');
            if (state.rules.some((rule) => rule.program === current)) select.value = current;
        });
        const suggestions = [...new Set(state.rules.map((rule) => rule.required_activity).filter(Boolean))];
        document.querySelector('#activitySuggestions').innerHTML = suggestions.map((activity) => `<option value="${escapeHtml(activity)}"></option>`).join('');
        ['student', 'beneficiary', 'livelihood'].forEach(renderWalkInDocumentChecklist);
    };

    const populateParticipants = () => {
        const selectedReference = document.querySelector('#attendanceParticipant').value;
        const search = document.querySelector('#attendanceParticipantSearch');
        state.participants = [
            ...state.students.map((record) => ({ reference: record.reference, name: record.full_name, group: 'Student' })),
            ...state.beneficiaries.map((record) => ({ reference: record.reference, name: record.full_name, group: 'Beneficiary' })),
            ...state.livelihoods.map((record) => ({ reference: record.reference, name: record.full_name, group: 'Livelihood' })),
        ];
        const selected = state.participants.find((person) => person.reference === selectedReference);
        if (selected) search.value = `${selected.name} · ${selected.group} · ${selected.reference}`;
        else if (selectedReference) {
            document.querySelector('#attendanceParticipant').value = '';
            search.value = '';
        }
        const training = document.querySelector('#attendanceTraining');
        const selectedTraining = training.value;
        training.innerHTML = '<option value="">Not linked to a training schedule</option>' + state.trainings.filter((record) => record.status === 'Scheduled').map((record) => `<option value="${escapeHtml(record.reference)}">${escapeHtml(appData(record).title || record.full_name)} · ${formatDate(appData(record).date)}</option>`).join('');
        if (state.trainings.some((record) => record.reference === selectedTraining)) training.value = selectedTraining;
    };

    const renderParticipantResults = (query) => {
        const results = document.querySelector('#attendanceParticipantResults');
        const terms = query.toLocaleLowerCase().trim().split(/\s+/).filter(Boolean);
        if (!terms.length) {
            results.hidden = true;
            results.innerHTML = '';
            return;
        }

        const matches = state.participants.filter((person) => {
            const searchable = `${person.name} ${person.group} ${person.reference}`.toLocaleLowerCase();
            return terms.every((term) => searchable.includes(term));
        }).slice(0, 12);
        results.innerHTML = matches.map((person) => `<button type="button" class="participant-result" role="option" data-participant-reference="${escapeHtml(person.reference)}" data-participant-label="${escapeHtml(`${person.name} · ${person.group} · ${person.reference}`)}"><strong>${escapeHtml(person.name)}</strong><span>${person.group} · ${escapeHtml(person.reference)}</span></button>`).join('') || '<p class="participant-empty">No matching participants</p>';
        results.hidden = false;
        document.querySelector('#attendanceParticipantSearch').setAttribute('aria-expanded', 'true');
    };

    const renderRules = () => {
        const html = state.rules.map((rule) => `<article class="rule-card" data-rule="${escapeHtml(rule.program)}"><h3>${escapeHtml(rule.program)}</h3><label>Required documents <textarea data-rule-documents>${escapeHtml((rule.required_documents || []).join('\n'))}</textarea></label><label>Required program / activity <input data-rule-activity value="${escapeHtml(rule.required_activity || '')}" maxlength="150"></label><div class="rule-actions"><span class="inline-message" data-rule-message></span><button class="button button-primary" data-save-rule type="button">Save rule</button></div></article>`).join('');
        document.querySelector('#ruleList').innerHTML = rowsOrEmpty(html, 1, 'No qualification programs are configured yet.');
    };

    const loadReport = async () => {
        const query = new URLSearchParams();
        if (document.querySelector('#reportFrom').value) query.set('from', document.querySelector('#reportFrom').value);
        if (document.querySelector('#reportTo').value) query.set('to', document.querySelector('#reportTo').value);
        try {
            const report = await api(`reports/summary${query.size ? `?${query}` : ''}`);
            const totals = report.totals || {};
            const cards = [
                ['Student assistance', report.applications?.student?.total || 0, 'Educational applications'],
                ['Beneficiary applications', report.applications?.beneficiary?.total || 0, 'Registered applications'],
                ['Livelihood participants', report.applications?.livelihood?.total || 0, 'Registered participants'],
                ['Pending review', totals.pending || 0, 'Across both sections'],
                ['Approved', totals.approved || 0, 'Awaiting or recorded release'],
                ['Released applications', totals.released || 0, `${totals.releasesInPeriod || 0} releases in selected release-date range · PHP ${Number(totals.releasedAmount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 })}`],
                ['Attendance records', totals.attendance || 0, `${totals.present || 0} present · ${totals.absent || 0} absent`],
                ['Training schedules', totals.trainings || 0, 'Training and program activities'],
                ['Pending over 7 days', totals.pendingOverSevenDays || 0, 'Follow-up required'],
            ];
            document.querySelector('#reportCards').innerHTML = cards.map(([label, value, note]) => `<div class="report-card"><span>${escapeHtml(label)}</span><strong>${escapeHtml(value)}</strong><small>${escapeHtml(note)}</small></div>`).join('');
            const breakdown = (report.programs || []).map((program) => `<tr><td>${escapeHtml(program.section)}</td><td>${escapeHtml(program.program)}</td><td>${program.total}</td><td>${program.statuses?.Pending || 0}</td><td>${program.statuses?.Approved || 0}</td><td>${program.statuses?.['Ready for Release'] || 0}</td><td>${program.statuses?.Rejected || 0}</td><td>${program.statuses?.Released || 0}</td><td>${program.releases || 0}</td><td>PHP ${Number(program.released_amount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</td></tr>`).join('');
            document.querySelector('#reportBreakdown').innerHTML = rowsOrEmpty(breakdown, 10, 'No report data for this period.');
            const released = document.querySelector('[data-metric="released"]');
            if (released) released.textContent = totals.released || 0;
        } catch (error) {
            showToast(error.message, true);
        }
    };

    const navigate = (page) => {
        if (!viewTitles[page] || (['requirements', 'training', 'reports', 'staff'].includes(page) && !isAdministrator())) return;
        document.querySelectorAll('[data-view]').forEach((view) => { view.hidden = view.dataset.view !== page; });
        document.querySelectorAll('.nav-link').forEach((link) => link.classList.toggle('is-active', link.dataset.page === page));
        document.querySelector('#pageTitle').textContent = viewTitles[page];
        document.querySelector('#sidebar').classList.remove('is-open');
        if (page === 'reports') loadReport();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const openReview = (recordId) => {
        const [type, rawId] = recordId.split('-');
        const list = type === 'student' ? state.students : type === 'beneficiary' ? state.beneficiaries : state.livelihoods;
        const record = list.find((item) => item.id === recordId);
        if (!record) return;
        if (record.details_locked) {
            showToast('Details are locked. Restore the original APP_KEY before reviewing this application.', true);
            return;
        }
        const data = appData(record);
        state.review = { type, record };
        const administratorReview = isAdministrator();
        document.querySelector('#reviewDialog .eyebrow').textContent = administratorReview ? 'Application decision' : 'Staff document check';
        document.querySelector('#adminReviewFields').hidden = !administratorReview;
        document.querySelector('#reviewSubmit').textContent = administratorReview ? 'Save decision' : 'Save document check';
        document.querySelector('#reviewTitle').textContent = record.full_name;
        document.querySelector('#reviewReference').textContent = `${record.reference} · ${type === 'beneficiary' ? record.program : record.project_name}`;
        document.querySelector('#assistancePeriod').value = record.assistance_period || data['Assistance period'] || 'Not specified';
        document.querySelector('#residencyStatus').value = record.residency_status || 'Pending Verification';
        document.querySelector('#residencyNotes').value = record.residency_notes || '';
        document.querySelector('#specimenSignatureStatus').value = record.specimen_signature_status || 'Pending Verification';
        document.querySelector('#specimenSignatureNotes').value = record.specimen_signature_notes || '';
        document.querySelector('#claimingStatus').value = record.claiming_status || 'Not yet released';
        ['participationStatusField', 'participationProgressField', 'completionStatusField', 'completionDateField'].forEach((id) => {
            document.querySelector(`#${id}`).hidden = type !== 'livelihood';
        });
        document.querySelector('#participationStatus').value = record.participation_status || 'Registered';
        document.querySelector('#participationProgress').value = record.participation_progress ?? 0;
        document.querySelector('#completionStatus').value = record.completion_status || 'Not completed';
        document.querySelector('#completionDate').value = record.completion_date || '';
        const originalProgram = data['Assistance program'] || record.program;
        let selectedRuleProgram = data['Qualification rule program'] || (state.rules.some((item) => item.program === originalProgram) ? originalProgram : type === 'student' && state.rules.some((item) => item.program === 'Educational assistance') ? 'Educational assistance' : '');
        const fields = type === 'student'
            ? [['School name', data['School name']], ['Grade / year level', data['Grade / year level']], ['Contact number', data['Contact number']], ['Address', data['Complete address']], ['Requested assistance', data['Requested assistance']]]
            : type === 'beneficiary'
            ? [['Contact number', data['Contact number']], ['Address', data['Complete address']], ['Requested assistance', data['Requested assistance']]]
            : [['Contact number', data['Contact number']], ['Business type', data['Business type']], ['Location', data['Business location']], ['Requested support', data['Support requested']]];
        document.querySelector('#reviewDetails').innerHTML = fields.map(([label, value]) => `<div><span>${escapeHtml(label)}</span><strong>${escapeHtml(value || '—')}</strong></div>`).join('');
        if (data['Documents checked by']) {
            const preApprovedReference = data['Pre-approved attendance reference'];
            const checkTitle = preApprovedReference ? 'Documents pre-approved at orientation' : 'Last document check';
            const preApprovedDetails = preApprovedReference
                ? `<small>Attendance proof ${escapeHtml(preApprovedReference)} · ${escapeHtml(data['Pre-approved at orientation by'] || data['Documents checked by'])}</small>`
                : '';
            document.querySelector('#reviewDetails').insertAdjacentHTML('beforeend', `<div class="review-check-meta"><span>${checkTitle}</span><strong>${escapeHtml(data['Documents checked by'])}</strong><small>${escapeHtml(formatDateTime(data['Documents checked at']))}</small>${preApprovedDetails}</div>`);
        }
        const verification = document.querySelector('#verificationFields');
        const uploadedDocuments = data['Uploaded documents'] || [];
        const selectedRule = state.rules.find((item) => item.program === selectedRuleProgram) || null;
        const qualification = ['student', 'beneficiary'].includes(type) ? qualificationFor(record, selectedRule) : { rule: null, attended: true };
        const requirementsProgram = type === 'student' ? 'Educational assistance' : (data['Assistance program'] || record.program);
        const requirementsRule = state.rules.find((item) => item.program === requirementsProgram);
        const requiredActivity = requirementsRule?.required_activity || selectedRule?.required_activity || null;
        const requirements = qualification.rule?.required_documents?.length
            ? qualification.rule.required_documents
            : [...new Set(uploadedDocuments.map((document) => document.type))];
        const ruleAssignment = '';
        const renderRequirements = (rule = qualification.rule) => {
            const selectedQualification = rule ? qualificationFor(record, rule) : qualification;
            const selectedRequirements = rule?.required_documents?.length ? rule.required_documents : [...new Set(uploadedDocuments.map((document) => document.type))];
            return `${ruleAssignment}<h3>Pre-approve documents during orientation</h3><p class="inline-message">Open each uploaded file and compare it with the applicant’s original document during the required activity.</p>${selectedRequirements.map((item) => {
            const files = uploadedDocuments.filter((document) => document.type === item);
            const checked = (data.verifiedRequirements || []).includes(item);
            return `<div class="verification-item"><label><input type="checkbox" value="${escapeHtml(item)}" ${checked ? 'checked' : ''} ${files.length ? '' : 'disabled'}><span>${escapeHtml(item)}${files.length ? '' : ' · Not uploaded'}</span></label>${files.map((file) => `<a href="${appBase}/records/${encodeURIComponent(record.id)}/documents/${encodeURIComponent(file.id)}?portal=${encodeURIComponent(portalRole)}" target="_blank" rel="noopener">View ${escapeHtml(file.name || item)}</a>`).join('')}</div>`;
            }).join('') || '<p class="inline-message">No requirements or uploaded documents are available.</p>'}${rule?.required_activity ? `<p class="inline-message">Assigned activity: ${escapeHtml(rule.required_activity)} · ${selectedQualification.attended ? 'Attendance recorded' : 'Attendance not recorded'}</p>` : ''}`;
        };
        verification.innerHTML = renderRequirements();
        const applicantAttendance = state.attendance.filter((entry) => {
            const attendance = appData(entry);
            return attendance.participantReference === record.reference || attendance.beneficiaryReference === record.reference;
        }).sort((left, right) => String(appData(right).date || '').localeCompare(String(appData(left).date || '')));
        const eligibleAttendance = applicantAttendance.filter((entry) => {
            const activity = String(appData(entry).activity || entry.program || '').trim().toLowerCase();
            return ['Present', 'Attended', 'Late'].includes(statusValue(entry.status))
                && (!requiredActivity || activity === requiredActivity.trim().toLowerCase());
        });
        const selectedAttendance = data['Pre-approved attendance reference'] || data['Approved attendance reference'] || '';
        const attendanceHistory = applicantAttendance.length
            ? `<ul class="review-attendance-list">${applicantAttendance.map((entry) => `<li><strong>${escapeHtml(appData(entry).activity || entry.program || 'Activity')}</strong><span>${escapeHtml(formatDate(appData(entry).date))} · ${escapeHtml(entry.status)} · Recorded by ${escapeHtml(entry.recorded_by || 'Unknown staff')} · ${escapeHtml(entry.reference)}</span></li>`).join('')}</ul>`
            : '<p class="inline-message">No staff attendance proof has been recorded. Keep this application Pending until the required activity is attended.</p>';
        const attendanceSelector = `<label class="attendance-approval-select">Proof of ${requiredActivity ? escapeHtml(requiredActivity) : 'attendance'}<select id="orientationAttendanceReference"><option value="">${eligibleAttendance.length ? 'Select a Present or Late staff attendance record' : `No Present/Late ${escapeHtml(requiredActivity || 'activity')} record · Application stays Pending`}</option>${eligibleAttendance.map((entry) => `<option value="${escapeHtml(entry.reference)}" ${entry.reference === selectedAttendance ? 'selected' : ''}>${escapeHtml(appData(entry).activity || entry.program || 'Activity')} · ${escapeHtml(formatDate(appData(entry).date))} · ${escapeHtml(entry.status)} · ${escapeHtml(entry.recorded_by || 'Unknown staff')} · ${escapeHtml(entry.reference)}</option>`).join('')}</select><small>Only staff-recorded Present or Late attendance for the required activity can be used as proof.</small></label>`;
        const requiredTypes = requirementsRule?.required_documents?.length
            ? requirementsRule.required_documents
            : type === 'student'
            ? ['Valid barangay ID', 'School enrollment document']
            : type === 'beneficiary'
            ? ['Valid barangay ID', 'Proof of residency']
            : ['Valid barangay ID', 'Project proposal'];
        const reviewTypes = [...new Set([...requiredTypes, ...uploadedDocuments.map((document) => document.type)])];
        const receivedDocuments = data['Received documents'] || [];
        const remainingWalkInDocuments = requiredTypes.filter((item) => !receivedDocuments.includes(item));
        const walkInChecklist = record.intake_channel === 'Walk-in'
            ? `<section class="walk-in-document-checklist"><h3>Walk-in documents received</h3><p class="inline-message">Check only paper documents physically received from the applicant.</p>${requiredTypes.map((item) => `<label class="verification-item"><input class="received-document-check" type="checkbox" value="${escapeHtml(item)}" ${receivedDocuments.includes(item) ? 'checked' : ''}><span>${escapeHtml(item)}</span></label>`).join('')}<small class="${remainingWalkInDocuments.length ? 'is-follow-up' : ''}">${receivedDocuments.length ? `${receivedDocuments.length} received · ${remainingWalkInDocuments.length} to be followed` : 'To be followed'}</small></section>`
            : '';
        verification.innerHTML = `<h3>Pre-approve documents during orientation</h3><p class="inline-message">Open each uploaded file and compare it with the applicant’s original document during the required activity.</p>${reviewTypes.map((item) => {
            const files = uploadedDocuments.filter((document) => document.type === item);
            const checked = (data.verifiedRequirements || []).includes(item);
            const required = requiredTypes.includes(item);
            return `<div class="verification-item"><label><input type="checkbox" value="${escapeHtml(item)}" ${checked ? 'checked' : ''} ${files.length ? '' : 'disabled'}><span>${escapeHtml(item)}${required ? '' : ' · Additional document'}${files.length ? '' : ' · Not uploaded'}</span></label>${files.map((file) => `<a href="${appBase}/records/${encodeURIComponent(record.id)}/documents/${encodeURIComponent(file.id)}?portal=${encodeURIComponent(portalRole)}" target="_blank" rel="noopener">View ${escapeHtml(file.name || item)}</a>`).join('')}</div>`;
        }).join('') || '<p class="inline-message">No requirements are configured for this program.</p>'}${attendanceSelector}<section class="attendance-review"><h3>Staff-recorded attendance proof</h3>${attendanceHistory}</section>`;
        verification.insertAdjacentHTML('beforeend', walkInChecklist);
        const walkInSummary = verification.querySelector('.walk-in-document-checklist > small');
        verification.querySelectorAll('.received-document-check').forEach((checkbox) => checkbox.addEventListener('change', () => {
            if (!walkInSummary) return;
            const count = verification.querySelectorAll('.received-document-check:checked').length;
            const remaining = requiredTypes.length - count;
            walkInSummary.textContent = count ? `${count} received · ${remaining} to be followed` : 'To be followed';
            walkInSummary.classList.toggle('is-follow-up', remaining > 0);
        }));
        verification.onchange = null;
        document.querySelector('#reviewNote').value = data['Review note'] || '';
        let deadline = document.querySelector('#documentDeadline');
        if (!deadline) {
            const label = document.createElement('label');
            label.textContent = 'Deadline to submit missing documents';
            deadline = document.createElement('input');
            deadline.id = 'documentDeadline';
            deadline.type = 'date';
            label.append(deadline, Object.assign(document.createElement('small'), { textContent: 'Set the date applicants must submit any missing documents.' }));
            document.querySelector('#reviewStatus').closest('label').before(label);
        }
        deadline.value = data['Document submission deadline'] || '';
        document.querySelector('#releaseAmount').value = data['Release amount'] ?? '';
        document.querySelector('#releaseDate').value = data['Release date'] || '';
        document.querySelector('#reviewStatus').value = record.status;
        document.querySelector('#reviewStatus').disabled = !administratorReview;
        document.querySelector('#reviewMessage').textContent = '';
        document.querySelector('#reviewDialog').showModal();
        void rawId;
    };

    const openHistory = async (recordId) => {
        const title = document.querySelector('#historyTitle');
        const list = document.querySelector('#historyList');
        title.textContent = recordId;
        list.innerHTML = '<li>Loading history…</li>';
        document.querySelector('#historyDialog').showModal();
        try {
            const result = await api(`records/${recordId}/history`);
            title.textContent = result.full_name || result.reference;
            list.innerHTML = (result.history || []).map((entry) => `<li>${escapeHtml(entry.action)}${entry.to ? ` · ${escapeHtml(entry.from || '—')} → ${escapeHtml(entry.to)}` : ''}<small>${escapeHtml(entry.user)}${entry.role ? ` · ${escapeHtml(entry.role.charAt(0).toUpperCase() + entry.role.slice(1))}` : ''} · ${formatDateTime(entry.at)}</small></li>`).join('') || '<li>No history is recorded yet.</li>';
        } catch (error) {
            list.innerHTML = `<li>${escapeHtml(error.message)}</li>`;
        }
    };

    const bindApplicationForm = (formId, type) => {
        const form = document.querySelector(`#${formId}`);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            setFormMessage(form, '');
            try {
                const data = formData(form);
                data['Received documents'] = [...form.querySelectorAll('[data-received-document]:checked')].map((input) => input.value);
                await submitJson(type, data);
                form.reset();
                populatePrograms();
                setFormMessage(form, 'Saved to the program database.');
                closeRegistrationPanel(form);
                showToast(type === 'student' ? 'Student application saved.' : type === 'beneficiary' ? 'Beneficiary application saved.' : 'Livelihood participant saved.');
                await loadWorkspace();
            } catch (error) {
                setFormMessage(form, error.message, true);
            }
        });
    };

    const bindRecordForm = (formId, type) => {
        const form = document.querySelector(`#${formId}`);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            setFormMessage(form, '');
            const data = formData(form);
            if (type === 'attendance') {
                const search = document.querySelector('#attendanceParticipantSearch');
                if (!data.participantReference) {
                    search.setCustomValidity('Choose a participant from the search results.');
                    search.reportValidity();
                    return;
                }
                const participant = [...state.students, ...state.beneficiaries, ...state.livelihoods]
                    .find((record) => record.reference === data.participantReference);
                if (participant) data.participantName = participant.full_name;
                if (!data.trainingReference) delete data.trainingReference;
            }
            try {
                await submitJson(type, data);
                form.reset();
                if (type === 'attendance') {
                    const participantSearch = document.querySelector('#attendanceParticipantSearch');
                    const participantReference = document.querySelector('#attendanceParticipant');
                    const participantResults = document.querySelector('#attendanceParticipantResults');
                    participantSearch.value = '';
                    participantSearch.setCustomValidity('');
                    participantSearch.setAttribute('aria-expanded', 'false');
                    participantReference.value = '';
                    participantResults.replaceChildren();
                    participantResults.hidden = true;
                    document.querySelector('#attendanceTraining').selectedIndex = 0;
                }
                if (type === 'training') document.querySelector('#trainingForm [name="program"]').value = 'Livelihood program';
                if (type === 'training') document.querySelector('#trainingForm [name="location"]').value = 'Barangay Hall';
                if (type === 'training') document.querySelector('#trainingForm [name="capacity"]').value = '30';
                setFormMessage(form, 'Saved to the program database.');
                showToast(type === 'attendance' ? 'Attendance recorded. Ready for the next participant.' : 'Training schedule saved.');
                await loadWorkspace();
            } catch (error) {
                setFormMessage(form, error.message, true);
            }
        });
    };

    const bindAuth = () => {
        document.querySelector('#loginForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            const form = formData(event.currentTarget);
            try {
                await api('auth/login', { method: 'POST', body: JSON.stringify({ ...form, portal: portalRole }) });
                await refreshCsrfToken();
                showApp(await api(`auth/session?portal=${encodeURIComponent(portalRole)}`));
            } catch (error) {
                document.querySelector('#authMessage').textContent = error.message;
            }
        });
        document.querySelector('#setupForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            const form = formData(event.currentTarget);
            try {
                await api('auth/register', { method: 'POST', body: JSON.stringify(form) });
                await refreshCsrfToken();
                showApp(await api(`auth/session?portal=${encodeURIComponent(portalRole)}`));
                showToast('Administrator account created.');
            } catch (error) {
                document.querySelector('#authMessage').textContent = error.message;
            }
        });
        document.querySelector('#staffForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            const form = event.currentTarget;
            setFormMessage(form, '');
            try {
                await api('admin/staff', { method: 'POST', body: JSON.stringify(formData(form)) });
                form.reset();
                setFormMessage(form, 'Staff account created. Share the login details with the staff member.');
                showToast('Staff account created.');
                await loadStaffAccounts();
            } catch (error) {
                setFormMessage(form, error.message, true);
            }
        });
        document.querySelector('#logoutButton').addEventListener('click', async () => {
            try {
                await api('auth/logout', { method: 'POST', body: JSON.stringify({ portal: portalRole }) });
                window.location.reload();
            } catch (error) {
                showToast(error.message, true);
            }
        });
    };

    const bindWorkspace = () => {
        bindApplicationForm('studentForm', 'student');
        bindCollapsibleForms();
        bindApplicationForm('beneficiaryForm', 'beneficiary');
        bindApplicationForm('livelihoodForm', 'livelihood');
        document.querySelector('#studentProgram').addEventListener('change', () => renderWalkInDocumentChecklist('student'));
        document.querySelector('#beneficiaryProgram').addEventListener('change', () => renderWalkInDocumentChecklist('beneficiary'));
        document.querySelector('#livelihoodForm [name="Support requested"]').addEventListener('input', () => renderWalkInDocumentChecklist('livelihood'));
        bindRecordForm('attendanceForm', 'attendance');
        bindRecordForm('trainingForm', 'training');
        document.querySelectorAll('.nav-link').forEach((button) => button.addEventListener('click', () => navigate(button.dataset.page)));
        document.querySelectorAll('[data-page]:not(.nav-link)').forEach((button) => button.addEventListener('click', () => navigate(button.dataset.page)));
        document.querySelectorAll('[data-scroll]').forEach((button) => button.addEventListener('click', () => document.querySelector(`#${button.dataset.scroll}`).scrollIntoView({ behavior: 'smooth', block: 'center' })));
        document.querySelector('#menuButton').addEventListener('click', () => document.querySelector('#sidebar').classList.toggle('is-open'));
        document.querySelector('#studentSearch').addEventListener('input', renderStudents);
        document.querySelector('#studentStatus').addEventListener('change', renderStudents);
        document.querySelector('#beneficiarySearch').addEventListener('input', renderBeneficiaries);
        document.querySelector('#beneficiaryStatus').addEventListener('change', renderBeneficiaries);
        document.querySelector('#livelihoodSearch').addEventListener('input', renderLivelihoods);
        document.querySelector('#attendanceSearch').addEventListener('input', renderAttendance);
        const participantSearch = document.querySelector('#attendanceParticipantSearch');
        const participantReference = document.querySelector('#attendanceParticipant');
        const participantResults = document.querySelector('#attendanceParticipantResults');
        participantSearch.addEventListener('input', () => {
            participantReference.value = '';
            participantSearch.setCustomValidity('');
            renderParticipantResults(participantSearch.value);
        });
        participantSearch.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                participantResults.hidden = true;
                participantSearch.setAttribute('aria-expanded', 'false');
            }
        });
        participantResults.addEventListener('click', (event) => {
            const option = event.target.closest('[data-participant-reference]');
            if (!option) return;
            participantReference.value = option.dataset.participantReference;
            participantSearch.value = option.dataset.participantLabel;
            participantSearch.setCustomValidity('');
            participantResults.hidden = true;
            participantSearch.setAttribute('aria-expanded', 'false');
        });
        document.addEventListener('click', (event) => {
            if (!event.target.closest('.participant-picker')) {
                participantResults.hidden = true;
                participantSearch.setAttribute('aria-expanded', 'false');
            }
        });
        document.querySelector('#refreshReport').addEventListener('click', loadReport);
        document.querySelector('#printReport').addEventListener('click', () => window.print());
        document.querySelector('#downloadReportCsv').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            button.disabled = true;
            try {
                const query = new URLSearchParams();
                const from = document.querySelector('#reportFrom').value;
                const to = document.querySelector('#reportTo').value;
                if (from) query.set('from', from);
                if (to) query.set('to', to);
                const suffix = query.size ? `?${query}` : '';
                const response = await fetch(`${appBase}/reports/export.csv${suffix}`, { credentials: 'same-origin', headers: { Accept: 'text/csv', 'X-Portal-Role': portalRole } });
                if (!response.ok) {
                    const payload = await response.json().catch(() => ({}));
                    throw new Error(payload.message || `CSV export failed (${response.status}).`);
                }
                if (!response.headers.get('Content-Type')?.includes('text/csv')) throw new Error('The server did not return a CSV report. Sign in again and retry.');
                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] || 'paglaum-program-report.csv';
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                link.click();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
                showToast('CSV report downloaded.');
            } catch (error) {
                showToast(error.message, true);
            } finally {
                button.disabled = false;
            }
        });
        document.querySelector('#downloadBackup').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            const message = document.querySelector('#backupMessage');
            button.disabled = true;
            message.textContent = 'Creating encrypted database backup…';
            try {
                const response = await fetch(`${appBase}/admin/backup`, { credentials: 'same-origin', headers: { Accept: 'application/octet-stream', 'X-Portal-Role': portalRole } });
                if (!response.ok) {
                    const payload = await response.json().catch(() => ({}));
                    throw new Error(payload.message || `Backup failed (${response.status}).`);
                }
                if (!response.headers.get('Content-Type')?.includes('application/octet-stream')) {
                    throw new Error('The server did not return an encrypted backup. Sign in again and retry.');
                }
                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] || 'barangay_backup.enc';
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                link.click();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
                message.textContent = 'Encrypted backup downloaded. Keep it and the application key in a secure place.';
            } catch (error) {
                message.textContent = error.message;
            } finally {
                button.disabled = false;
            }
        });
        document.querySelector('#restoreBackupForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            const form = event.currentTarget;
            const button = form.querySelector('button[type="submit"]');
            const message = document.querySelector('#backupMessage');
            button.disabled = true;
            message.textContent = 'Validating backup and creating a pre-restore safety copy…';
            try {
                const response = await fetch(`${appBase}/admin/restore`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Portal-Role': portalRole },
                    body: new FormData(form),
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || `Restore failed (${response.status}).`);
                message.textContent = `${payload.message} Safety copy: ${payload.safety_backup}`;
                form.reset();
                setTimeout(() => window.location.reload(), 3500);
            } catch (error) {
                message.textContent = error.message;
                button.disabled = false;
            }
        });
        document.querySelectorAll('[data-close-dialog]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));
        document.querySelector('#reviewForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            const { type, record } = state.review || {};
            if (!record) return;
            const verifiedRequirements = [...document.querySelectorAll('#verificationFields input[type="checkbox"]:checked:not(.received-document-check)')].map((input) => input.value);
            const receivedDocuments = [...document.querySelectorAll('#verificationFields .received-document-check:checked')].map((input) => input.value);
            const attendanceReference = document.querySelector('#orientationAttendanceReference')?.value || '';
            const requiredActivity = state.rules.find((item) => item.program === (record.data?.['Assistance program'] || record.program))?.required_activity || null;
            if (!isAdministrator()) {
                try {
                    await api(`records/${record.id}/verification`, { method: 'PATCH', body: JSON.stringify({ verifiedRequirements, receivedDocuments, attendanceReference }) });
                    await api(`records/${record.id}`, { method: 'PATCH', body: JSON.stringify(recordStatusFields(type)) });
                    document.querySelector('#reviewDialog').close();
                    showToast('Document checks and applicant status updates saved. Application decisions remain with the administrator.');
                    await loadWorkspace();
                } catch (error) {
                    document.querySelector('#reviewMessage').textContent = error.message;
                }
                return;
            }
            const decision = document.querySelector('#reviewStatus').value;
            if (decision === 'Approved' && !attendanceReference) {
                document.querySelector('#reviewMessage').textContent = `A staff-recorded Present or Late ${requiredActivity || 'attendance'} record is required. Keep the application Pending until then.`;
                return;
            }
            const previouslyVerified = record.data?.verifiedRequirements || [];
            const previouslyReceived = record.data?.['Received documents'] || [];
            const preApprovedAttendance = record.data?.['Pre-approved attendance reference'] || '';
            const documentChecksChanged = JSON.stringify([...verifiedRequirements].sort()) !== JSON.stringify([...previouslyVerified].sort());
            const receivedChecksChanged = JSON.stringify([...receivedDocuments].sort()) !== JSON.stringify([...previouslyReceived].sort());
            const attendanceProofChanged = attendanceReference !== preApprovedAttendance;
            if (documentChecksChanged || receivedChecksChanged || attendanceProofChanged || decision === 'Approved') {
                try {
                    await api(`records/${record.id}/verification`, { method: 'PATCH', body: JSON.stringify({ verifiedRequirements, receivedDocuments, attendanceReference }) });
                } catch (error) {
                    document.querySelector('#reviewMessage').textContent = error.message;
                    return;
                }
            }
            const data = { 'Review note': document.querySelector('#reviewNote').value.trim() || null };
            data['Document submission deadline'] = document.querySelector('#documentDeadline').value || null;
            data['Approved attendance reference'] = attendanceReference || null;
            const releaseAmount = document.querySelector('#releaseAmount').value;
            const releaseDate = document.querySelector('#releaseDate').value;
            if (releaseAmount !== '') data['Release amount'] = Number(releaseAmount);
            if (releaseDate) data['Release date'] = releaseDate;
            try {
                await api(`records/${record.id}`, { method: 'PATCH', body: JSON.stringify({ ...recordStatusFields(type), status: document.querySelector('#reviewStatus').value, data }) });
                document.querySelector('#reviewDialog').close();
                showToast('Application review saved.');
                await loadWorkspace();
            } catch (error) {
                document.querySelector('#reviewMessage').textContent = error.message;
            }
        });
        document.querySelector('#ruleList').addEventListener('click', async (event) => {
            const button = event.target.closest('[data-save-rule]');
            if (!button) return;
            const card = button.closest('[data-rule]');
            const documents = card.querySelector('[data-rule-documents]').value.split('\n').map((item) => item.trim()).filter(Boolean);
            const activity = card.querySelector('[data-rule-activity]').value.trim();
            try {
                await api(`qualification-rules/${encodeURIComponent(card.dataset.rule)}`, { method: 'PUT', body: JSON.stringify({ required_documents: documents, required_activity: activity || null }) });
                card.querySelector('[data-rule-message]').textContent = 'Saved';
                showToast('Qualification rule saved.');
                await loadWorkspace();
            } catch (error) {
                card.querySelector('[data-rule-message]').textContent = error.message;
            }
        });
        document.body.addEventListener('click', (event) => {
            const review = event.target.closest('[data-review]');
            if (review) openReview(review.dataset.review);
            const history = event.target.closest('[data-history]');
            if (history) openHistory(history.dataset.history);
        });
        document.body.addEventListener('change', async (event) => {
            const select = event.target.closest('[data-record-status]');
            if (!select) return;
            try {
                await api(`records/${select.dataset.recordStatus}`, { method: 'PATCH', body: JSON.stringify({ status: select.value }) });
                showToast('Program record updated.');
                await loadWorkspace();
            } catch (error) {
                showToast(error.message, true);
                await loadWorkspace();
            }
        });
        document.querySelector('#staffRows').addEventListener('click', async (event) => {
            const button = event.target.closest('[data-staff-active]');
            if (!button) return;
            try {
                const isActive = button.dataset.active !== 'true';
                await api(`admin/staff/${button.dataset.staffActive}`, { method: 'PATCH', body: JSON.stringify({ is_active: isActive }) });
                showToast(`Staff account ${isActive ? 'activated' : 'deactivated'}.`);
                await loadStaffAccounts();
            } catch (error) {
                showToast(error.message, true);
            }
        });
    };

    const boot = async () => {
        bindAuth();
        bindWorkspace();
        try {
            await refreshCsrfToken();
            const session = await api(`auth/session?portal=${encodeURIComponent(portalRole)}`);
            if (session.authenticated) {
                showApp(session);
                return;
            }
            const setup = await api('auth/setup');
            showAuth(setup.canRegister && portalRole === 'administrator');
        } catch (error) {
            showAuth(false);
            document.querySelector('#authMessage').textContent = `Unable to connect to the system database: ${error.message}`;
        }
    };

    window.setInterval(() => {
        if (state.user && !document.hidden) loadWorkspace();
    }, 30000);
    document.addEventListener('DOMContentLoaded', boot);
})();
