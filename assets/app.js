const API_BASE = 'api.php';
const MONTHLY_RATE = 1000;

// In-memory store keyed by entity & id so Edit buttons never break on quotes/special chars
const store = {
    members: {},
    plans: {},
    memberships: {},
    slots: {},
    bookings: {},
    payments: {},
    selections: {}
};

let currentSlotsList = [];
let modalSubmitHandler = null;

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function todayStr() {
    return new Date().toISOString().split('T')[0];
}

function daysToMonths(days) {
    return Math.max(1, Math.round(Number(days || 30) / 30));
}

function showToast(message, type = 'success') {
    const toast = document.getElementById('toast');
    toast.textContent = message;
    toast.className = `toast ${type}`;
    clearTimeout(window.__toastTimer);
    window.__toastTimer = setTimeout(() => {
        toast.classList.add('hidden');
    }, 3500);
}

async function apiRequest(action, method = 'GET', body = null, query = {}) {
    const params = new URLSearchParams({ action, ...query });
    const options = {
        method,
        credentials: 'include',
        headers: {}
    };

    if (body !== null) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }

    const res = await fetch(`${API_BASE}?${params.toString()}`, options);
    const json = await res.json();

    if (!res.ok || !json.success) {
        let msg = json.message || 'Request failed.';
        if (json.errors) {
            const firstErr = Object.values(json.errors)[0];
            if (firstErr) msg = `${msg} ${firstErr}`;
        }
        if (res.status === 401 && action !== 'admin_login' && action !== 'admin_status') {
            showLoginView();
        }
        throw new Error(msg);
    }

    return json;
}

function showLoginView() {
    document.getElementById('login-view').classList.remove('hidden');
    document.getElementById('app-view').classList.add('hidden');
}

function showAppView(admin) {
    document.getElementById('login-view').classList.add('hidden');
    document.getElementById('app-view').classList.remove('hidden');
    document.getElementById('admin-name-label').textContent =
        admin?.full_name || admin?.username || 'Admin';
    loadAllData();
}

function statusBadge(status) {
    const s = String(status || '').toLowerCase();
    if (s === 'active' || s === 'confirmed' || s === 'completed' || s === 'approved' || s === 'available') {
        return `<span class="badge badge-green">${escapeHtml(s)}</span>`;
    }
    if (s === 'pending' || s === 'categorized') {
        return `<span class="badge badge-yellow">${escapeHtml(s)}</span>`;
    }
    return `<span class="badge badge-red">${escapeHtml(s)}</span>`;
}

// ============================================================================
// MODAL HELPERS
// ============================================================================
function openModal(title, fieldsHtml, onSubmit) {
    document.getElementById('modal-title').textContent = title;
    document.getElementById('modal-fields').innerHTML = fieldsHtml;
    modalSubmitHandler = onSubmit;
    document.getElementById('edit-modal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('edit-modal').classList.add('hidden');
    modalSubmitHandler = null;
}

document.getElementById('modal-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (modalSubmitHandler) {
        await modalSubmitHandler();
    }
});

// Navigation Tabs
document.querySelectorAll('.nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.nav-btn').forEach((b) => b.classList.remove('active'));
        document.querySelectorAll('.tab-panel').forEach((p) => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(`tab-${btn.dataset.tab}`).classList.add('active');
    });
});

// Login & Logout
document.getElementById('login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const username = document.getElementById('login-username').value.trim();
        const password = document.getElementById('login-password').value;
        const res = await apiRequest('admin_login', 'POST', { username, password });
        showToast(res.message, 'success');
        showAppView(res.data.admin);
    } catch (err) {
        showToast(err.message, 'error');
    }
});

document.getElementById('logout-btn').addEventListener('click', async () => {
    try {
        const res = await apiRequest('admin_logout', 'POST');
        showToast(res.message, 'success');
        showLoginView();
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// 1. Reports
async function loadReports() {
    try {
        const [msRes, bkRes, payRes] = await Promise.all([
            apiRequest('report_memberships'),
            apiRequest('report_bookings'),
            apiRequest('report_payments')
        ]);

        const ms = msRes.data;
        const bk = bkRes.data;
        const pay = payRes.data;

        document.getElementById('rep-total-members').textContent = ms.total_members;
        document.getElementById('rep-active-ms').textContent = ms.active_memberships;
        document.getElementById('rep-expired-ms').textContent = ms.expired_memberships;
        document.getElementById('rep-today-bookings').textContent = bk.today_confirmed_bookings;
        document.getElementById('rep-conf-bookings').textContent = bk.confirmed_bookings;
        document.getElementById('rep-revenue').textContent = Number(pay.total_completed_revenue).toFixed(2);

        const planBody = document.getElementById('rep-plan-body');
        planBody.innerHTML = ms.memberships_by_plan.length
            ? ms.memberships_by_plan.map((p) => `
                <tr>
                    <td>${escapeHtml(p.plan_name)}</td>
                    <td>${escapeHtml(p.price)}</td>
                    <td>${escapeHtml(p.total_subscriptions)}</td>
                    <td>${escapeHtml(p.active_subscriptions)}</td>
                </tr>`).join('')
            : '<tr><td colspan="4">No plans found.</td></tr>';

        const slotBody = document.getElementById('rep-slot-body');
        slotBody.innerHTML = bk.bookings_by_slot.length
            ? bk.bookings_by_slot.map((s) => `
                <tr>
                    <td>${escapeHtml(s.slot_name)}</td>
                    <td>${escapeHtml(s.start_time)} - ${escapeHtml(s.end_time)}</td>
                    <td>${escapeHtml(s.max_capacity)}</td>
                    <td>${escapeHtml(s.confirmed_bookings)}</td>
                </tr>`).join('')
            : '<tr><td colspan="4">No slots found.</td></tr>';

        const activeList = ms.active_memberships_list || [];
        document.getElementById('rep-active-list').innerHTML = activeList.length
            ? activeList.map((m) => `
                <tr>
                    <td>${escapeHtml(m.member_name)}</td>
                    <td>${escapeHtml(m.plan_name)}</td>
                    <td>${escapeHtml(m.expiry_date)}</td>
                </tr>`).join('')
            : '<tr><td colspan="3">No active memberships.</td></tr>';

        const expiredList = ms.expired_memberships_list || [];
        document.getElementById('rep-expired-list').innerHTML = expiredList.length
            ? expiredList.map((m) => `
                <tr>
                    <td>${escapeHtml(m.member_name)}</td>
                    <td>${escapeHtml(m.plan_name)}</td>
                    <td>${escapeHtml(m.expiry_date)}</td>
                </tr>`).join('')
            : '<tr><td colspan="3">No expired memberships.</td></tr>';

        const pendingPays = pay.pending_payments_list || [];
        document.getElementById('rep-pending-pay-body').innerHTML = pendingPays.length
            ? pendingPays.map((p) => `
                <tr>
                    <td>${escapeHtml(p.payment_id)}</td>
                    <td>${escapeHtml(p.member_name)}</td>
                    <td>₹${escapeHtml(p.amount)}</td>
                    <td>${escapeHtml(p.payment_method)}</td>
                    <td>${escapeHtml(p.payment_date)}</td>
                </tr>`).join('')
            : '<tr><td colspan="5">No pending payments.</td></tr>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// 2. Admin: User Fitness Selections & Categorization
async function loadFitnessSelections() {
    try {
        const category = document.getElementById('sel-filter-cat').value;
        const query = category ? { category } : {};
        const res = await apiRequest('list_fitness_selections', 'GET', null, query);
        const list = res.data.selections || [];
        store.selections = {};
        list.forEach((s) => { store.selections[s.id] = s; });

        document.getElementById('selections-body').innerHTML = list.length
            ? list.map((s) => `
                <tr>
                    <td>${escapeHtml(s.id)}</td>
                    <td>
                        <strong>${escapeHtml(s.member_name)}</strong><br>
                        <small>${escapeHtml(s.email)} | ${escapeHtml(s.phone)}</small>
                    </td>
                    <td>
                        <span class="badge badge-yellow">${escapeHtml(s.category)}</span><br>
                        <small>${escapeHtml(s.training_style || '-')}</small>
                        ${s.admin_category_tag && s.admin_category_tag !== s.category
                            ? `<br><small>Tag: ${escapeHtml(s.admin_category_tag)}</small>` : ''}
                    </td>
                    <td>${escapeHtml(s.duration_months)} Month(s)<br><strong>₹${escapeHtml(s.calculated_price)}</strong></td>
                    <td>
                        ${escapeHtml(s.preferred_slot_time)}
                        ${s.slot_name ? `<br><small>Slot: ${escapeHtml(s.slot_name)} (${escapeHtml(s.booking_date || '')})</small>` : ''}
                    </td>
                    <td>${statusBadge(s.status)}</td>
                    <td>
                        <div class="action-group">
                            ${s.status !== 'approved'
                                ? `<button class="btn btn-primary btn-sm" onclick="approveFitnessSelection(${s.id})">Approve &amp; Confirm Payment</button>`
                                : ''}
                            <button class="btn btn-secondary btn-sm" onclick="editFitnessSelection(${s.id})">Categorize</button>
                            <button class="btn btn-danger btn-sm" onclick="deleteFitnessSelection(${s.id})">Delete</button>
                        </div>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="7">No user fitness selections submitted yet.</td></tr>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editFitnessSelection(id) {
    const s = store.selections[id];
    if (!s) return;
    const cats = ['Only Gym', 'Only Zumba', 'Gym + Zumba', 'Yoga', 'Cardio'];
    const html = `
        <div class="form-group">
            <label>User</label>
            <input type="text" value="${escapeHtml(s.member_name)}" disabled>
        </div>
        <div class="form-group">
            <label for="es-cat">Category</label>
            <select id="es-cat">
                ${cats.map((c) => `<option value="${c}" ${s.category === c ? 'selected' : ''}>${c}</option>`).join('')}
            </select>
        </div>
        <div class="form-group">
            <label for="es-tag">Admin Category Tag / Group</label>
            <input type="text" id="es-tag" value="${escapeHtml(s.admin_category_tag || s.category)}" placeholder="e.g. Gym + Zumba - Morning">
        </div>
        <div class="form-group">
            <label for="es-status">Status</label>
            <select id="es-status">
                <option value="pending" ${s.status === 'pending' ? 'selected' : ''}>pending</option>
                <option value="categorized" ${s.status === 'categorized' ? 'selected' : ''}>categorized</option>
                <option value="approved" ${s.status === 'approved' ? 'selected' : ''}>approved</option>
            </select>
        </div>
    `;
    openModal(`Categorize User Selection #${id}`, html, async () => {
        try {
            const res = await apiRequest('categorize_fitness_selection', 'PUT', {
                category: document.getElementById('es-cat').value,
                admin_category_tag: document.getElementById('es-tag').value.trim(),
                status: document.getElementById('es-status').value
            }, { id });
            showToast(res.message, 'success');
            closeModal();
            loadFitnessSelections();
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

async function approveFitnessSelection(id) {
    const s = store.selections[id];
    if (!s) return;
    const html = `
        <div class="form-group">
            <label>Member</label>
            <input type="text" value="${escapeHtml(s.member_name)} (${escapeHtml(s.category)})" disabled>
        </div>
        <div class="form-group">
            <label>Plan &amp; Amount</label>
            <input type="text" value="${escapeHtml(s.duration_months)} Month(s) — ₹${escapeHtml(s.calculated_price)}" disabled>
        </div>
        <div class="form-group">
            <label for="app-pay-method">Confirm Payment Method</label>
            <select id="app-pay-method">
                <option value="upi">UPI</option>
                <option value="cash">Cash</option>
                <option value="card">Card</option>
                <option value="bank_transfer">Bank Transfer</option>
            </select>
        </div>
    `;
    openModal(`Approve & Confirm Payment (#${id})`, html, async () => {
        try {
            const res = await apiRequest('approve_fitness_selection', 'POST', {
                payment_method: document.getElementById('app-pay-method').value
            }, { id });
            showToast(res.message, 'success');
            closeModal();
            await Promise.all([
                loadFitnessSelections(),
                loadMembers(),
                loadPlans(),
                loadMemberships(),
                loadBookings(),
                loadPayments(),
                loadReports()
            ]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

async function deleteFitnessSelection(id) {
    if (!confirm(`Delete User Selection #${id}?`)) return;
    try {
        const res = await apiRequest('delete_fitness_selection', 'DELETE', null, { id });
        showToast(res.message, 'success');
        loadFitnessSelections();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// 3. Members (Register, List, Edit, Delete)
async function loadMembers() {
    try {
        const search = document.getElementById('member-search').value.trim();
        const query = search ? { search } : {};
        const res = await apiRequest('list_members', 'GET', null, query);
        const members = res.data.members || [];

        store.members = {};
        members.forEach((m) => { store.members[m.id] = m; });

        const tbody = document.getElementById('members-body');
        tbody.innerHTML = members.length
            ? members.map((m) => `
                <tr>
                    <td>${escapeHtml(m.id)}</td>
                    <td>${escapeHtml(m.full_name)}</td>
                    <td>${escapeHtml(m.email)}</td>
                    <td>${escapeHtml(m.phone)}</td>
                    <td>${escapeHtml(m.address)}</td>
                    <td>
                        <div class="action-group">
                            <button class="btn btn-secondary btn-sm" onclick="startEditMember(${m.id})">Edit</button>
                            <button class="btn btn-danger btn-sm" onclick="deleteMember(${m.id})">Delete</button>
                        </div>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="6">No members registered yet.</td></tr>';

        if (!search) {
            const opts = members.length
                ? members.map((m) => `<option value="${m.id}">#${m.id} - ${escapeHtml(m.full_name)}</option>`).join('')
                : '<option value="">No members available</option>';
            document.getElementById('a-member').innerHTML = opts;
            document.getElementById('b-member').innerHTML = opts;
        }
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function startEditMember(id) {
    const member = store.members[id];
    if (!member) return;
    const html = `
        <div class="form-group">
            <label for="em-name">Full Name</label>
            <input type="text" id="em-name" value="${escapeHtml(member.full_name)}" required>
        </div>
        <div class="form-group">
            <label for="em-email">Email</label>
            <input type="email" id="em-email" value="${escapeHtml(member.email)}" required>
        </div>
        <div class="form-group">
            <label for="em-phone">Phone</label>
            <input type="text" id="em-phone" value="${escapeHtml(member.phone)}" required>
        </div>
        <div class="form-group">
            <label for="em-address">Address</label>
            <input type="text" id="em-address" value="${escapeHtml(member.address)}" required>
        </div>
    `;
    openModal(`Edit Member #${id}`, html, async () => {
        try {
            const res = await apiRequest('update_member', 'PUT', {
                full_name: document.getElementById('em-name').value.trim(),
                email: document.getElementById('em-email').value.trim(),
                phone: document.getElementById('em-phone').value.trim(),
                address: document.getElementById('em-address').value.trim()
            }, { id });
            showToast(res.message, 'success');
            closeModal();
            await Promise.all([loadMembers(), loadReports()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

async function deleteMember(id) {
    if (!confirm(`Delete Member #${id}? This will also remove their memberships, bookings, and payments.`)) return;
    try {
        const res = await apiRequest('delete_member', 'DELETE', null, { id });
        showToast(res.message, 'success');
        await Promise.all([loadMembers(), loadMemberships(), loadBookings(), loadPayments(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// 4. Plans & Memberships (Months Only, 1 Month = 1000)
document.getElementById('p-months').addEventListener('input', () => {
    const months = Math.max(1, Number(document.getElementById('p-months').value || 1));
    document.getElementById('p-price').value = months * MONTHLY_RATE;
});

async function loadPlans() {
    try {
        const res = await apiRequest('list_plans');
        const plans = res.data.plans || [];
        store.plans = {};
        plans.forEach((p) => { store.plans[p.id] = p; });

        document.getElementById('plans-body').innerHTML = plans.length
            ? plans.map((p) => {
                const months = daysToMonths(p.duration_days);
                return `
                <tr>
                    <td>${escapeHtml(p.id)}</td>
                    <td>${escapeHtml(p.plan_name)}</td>
                    <td>${months} Month${months > 1 ? 's' : ''}</td>
                    <td>₹${escapeHtml(p.price)}</td>
                    <td>${p.is_active == 1 ? statusBadge('active') : statusBadge('inactive')}</td>
                    <td>
                        <div class="action-group">
                            <button class="btn btn-secondary btn-sm" onclick="startEditPlan(${p.id})">Edit</button>
                            <button class="btn btn-danger btn-sm" onclick="deletePlan(${p.id})">Delete</button>
                        </div>
                    </td>
                </tr>`;
            }).join('')
            : '<tr><td colspan="6">No plans created yet.</td></tr>';

        const activePlans = plans.filter((p) => p.is_active == 1);
        document.getElementById('a-plan').innerHTML = activePlans.length
            ? activePlans.map((p) => {
                const months = daysToMonths(p.duration_days);
                return `<option value="${p.id}">${escapeHtml(p.plan_name)} (${months} Month${months > 1 ? 's' : ''} - ₹${p.price})</option>`;
            }).join('')
            : '<option value="">No active plans</option>';
        updateAssignEndDate();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function startEditPlan(id) {
    const plan = store.plans[id];
    if (!plan) return;
    document.getElementById('plan-edit-id').value = plan.id;
    document.getElementById('p-name').value = plan.plan_name;
    document.getElementById('p-months').value = daysToMonths(plan.duration_days);
    document.getElementById('p-price').value = plan.price;
    document.getElementById('p-active').checked = plan.is_active == 1;
    document.getElementById('plan-form-title').textContent = `Edit Plan #${plan.id}`;
    document.getElementById('plan-submit-btn').textContent = 'Update Plan';
    document.getElementById('plan-cancel-edit').classList.remove('hidden');
}

function resetPlanForm() {
    document.getElementById('plan-form').reset();
    document.getElementById('p-months').value = 1;
    document.getElementById('p-price').value = MONTHLY_RATE;
    document.getElementById('p-active').checked = true;
    document.getElementById('plan-edit-id').value = '';
    document.getElementById('plan-form-title').textContent = 'Create Membership Plan';
    document.getElementById('plan-submit-btn').textContent = 'Create Plan';
    document.getElementById('plan-cancel-edit').classList.add('hidden');
}

async function deletePlan(id) {
    if (!confirm(`Delete Plan #${id}?`)) return;
    try {
        const res = await apiRequest('delete_plan', 'DELETE', null, { id });
        showToast(res.message, 'success');
        await Promise.all([loadPlans(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

document.getElementById('plan-cancel-edit').addEventListener('click', resetPlanForm);

document.getElementById('plan-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const editId = document.getElementById('plan-edit-id').value;
    const months = Math.max(1, Number(document.getElementById('p-months').value || 1));
    const payload = {
        plan_name: document.getElementById('p-name').value.trim(),
        duration_days: months * 30,
        price: Number(document.getElementById('p-price').value),
        is_active: document.getElementById('p-active').checked ? 1 : 0
    };

    try {
        const res = editId
            ? await apiRequest('update_plan', 'PUT', payload, { id: editId })
            : await apiRequest('create_plan', 'POST', payload);
        showToast(res.message, 'success');
        resetPlanForm();
        await Promise.all([loadPlans(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
});

async function loadMemberships() {
    try {
        const res = await apiRequest('list_memberships');
        const list = res.data.memberships || [];
        store.memberships = {};
        list.forEach((m) => { store.memberships[m.id] = m; });

        document.getElementById('memberships-body').innerHTML = list.length
            ? list.map((m) => `
                <tr>
                    <td>${escapeHtml(m.id)}</td>
                    <td>${escapeHtml(m.member_name)}</td>
                    <td>${escapeHtml(m.plan_name)}</td>
                    <td>${escapeHtml(m.start_date)}</td>
                    <td>${escapeHtml(m.expiry_date)}</td>
                    <td>${statusBadge(m.status)}</td>
                    <td>
                        <div class="action-group">
                            <button class="btn btn-secondary btn-sm" onclick="editMembership(${m.id})">Edit</button>
                            <button class="btn btn-danger btn-sm" onclick="deleteMembership(${m.id})">Delete</button>
                        </div>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="7">No memberships assigned yet.</td></tr>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editMembership(id) {
    const ms = store.memberships[id];
    if (!ms) return;
    const html = `
        <div class="form-group">
            <label>Member</label>
            <input type="text" value="${escapeHtml(ms.member_name)}" disabled>
        </div>
        <div class="form-group">
            <label for="em-start">Start Date</label>
            <input type="date" id="em-start" value="${escapeHtml(ms.start_date)}" required>
        </div>
        <div class="form-group">
            <label for="em-expiry">Expiry Date</label>
            <input type="date" id="em-expiry" value="${escapeHtml(ms.expiry_date)}" required>
        </div>
        <div class="form-group">
            <label for="em-status">Status</label>
            <select id="em-status">
                <option value="active" ${ms.status === 'active' ? 'selected' : ''}>active</option>
                <option value="expired" ${ms.status === 'expired' ? 'selected' : ''}>expired</option>
                <option value="cancelled" ${ms.status === 'cancelled' ? 'selected' : ''}>cancelled</option>
            </select>
        </div>
    `;
    openModal(`Edit Membership #${id}`, html, async () => {
        try {
            const res = await apiRequest('update_membership', 'PUT', {
                start_date: document.getElementById('em-start').value,
                expiry_date: document.getElementById('em-expiry').value,
                status: document.getElementById('em-status').value
            }, { id });
            showToast(res.message, 'success');
            closeModal();
            await Promise.all([loadMemberships(), loadReports()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

async function deleteMembership(id) {
    if (!confirm(`Delete Membership #${id}?`)) return;
    try {
        const res = await apiRequest('delete_membership', 'DELETE', null, { id });
        showToast(res.message, 'success');
        await Promise.all([loadMemberships(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function updateAssignEndDate() {
    const startVal = document.getElementById('a-start')?.value;
    const planId = document.getElementById('a-plan')?.value;
    const plan = store.plans[planId];
    const endEl = document.getElementById('a-end');
    if (!startVal || !plan || !endEl) return;
    const dt = new Date(startVal + 'T00:00:00');
    dt.setDate(dt.getDate() + Number(plan.duration_days || 30) - 1);
    endEl.value = dt.toISOString().split('T')[0];
}

document.getElementById('a-start').addEventListener('change', updateAssignEndDate);
document.getElementById('a-plan').addEventListener('change', updateAssignEndDate);

function updateBookingEndDate() {
    const startVal = document.getElementById('b-start-date')?.value;
    const months = Number(document.getElementById('b-months')?.value || 0);
    const endEl = document.getElementById('b-end-date');
    if (!startVal || !endEl) return;
    if (months >= 1) {
        const dt = new Date(startVal + 'T00:00:00');
        dt.setDate(dt.getDate() + (months * 30 - 1));
        endEl.value = dt.toISOString().split('T')[0];
    } else if (!endEl.value || endEl.value < startVal) {
        endEl.value = startVal;
    }
}

document.getElementById('b-start-date').addEventListener('change', updateBookingEndDate);
document.getElementById('b-months').addEventListener('input', updateBookingEndDate);

document.getElementById('assign-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await apiRequest('assign_membership', 'POST', {
            member_id: Number(document.getElementById('a-member').value),
            plan_id: Number(document.getElementById('a-plan').value),
            start_date: document.getElementById('a-start').value,
            replace_active: document.getElementById('a-replace').checked
        });
        showToast(res.message, 'success');
        await Promise.all([loadMemberships(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// 5. Workout Slots
async function loadSlots() {
    try {
        const date = document.getElementById('slot-filter-date').value || todayStr();
        const res = await apiRequest('list_slots', 'GET', null, { date });
        const slots = res.data.slots || [];
        currentSlotsList = slots;
        store.slots = {};
        slots.forEach((s) => { store.slots[s.id] = s; });

        document.getElementById('slots-body').innerHTML = slots.length
            ? slots.map((s) => `
                <tr>
                    <td>${escapeHtml(s.id)}</td>
                    <td>${escapeHtml(s.slot_name)}</td>
                    <td>${escapeHtml(s.start_time)} - ${escapeHtml(s.end_time)}</td>
                    <td>${s.booked_count} / ${s.max_capacity}</td>
                    <td>${s.is_full ? statusBadge('full') : `<span class="badge badge-green">${s.remaining_capacity} left</span>`}</td>
                    <td>
                        <div class="action-group">
                            <button class="btn btn-secondary btn-sm" onclick="startEditSlot(${s.id})">Edit</button>
                            <button class="btn btn-danger btn-sm" onclick="deleteSlot(${s.id})">Delete</button>
                        </div>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="6">No workout slots created yet.</td></tr>';

        document.getElementById('b-slot').innerHTML = slots.length
            ? slots.map((s) => `<option value="${s.id}">${escapeHtml(s.slot_name)} (${s.start_time}-${s.end_time})</option>`).join('')
            : '<option value="">No slots available</option>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function startEditSlot(id) {
    const s = store.slots[id];
    if (!s) return;
    document.getElementById('slot-edit-id').value = s.id;
    document.getElementById('s-name').value = s.slot_name;
    document.getElementById('s-desc').value = s.description || '';
    document.getElementById('s-start').value = String(s.start_time).slice(0, 5);
    document.getElementById('s-end').value = String(s.end_time).slice(0, 5);
    document.getElementById('s-cap').value = s.max_capacity;
    document.getElementById('slot-form-title').textContent = `Edit Slot #${s.id}`;
    document.getElementById('slot-submit-btn').textContent = 'Update Slot';
    document.getElementById('slot-cancel-edit').classList.remove('hidden');
}

function resetSlotForm() {
    document.getElementById('slot-form').reset();
    document.getElementById('s-cap').value = 15;
    document.getElementById('slot-edit-id').value = '';
    document.getElementById('slot-form-title').textContent = 'Create Workout Slot';
    document.getElementById('slot-submit-btn').textContent = 'Create Slot';
    document.getElementById('slot-cancel-edit').classList.add('hidden');
}

async function deleteSlot(id) {
    if (!confirm(`Delete Workout Slot #${id}?`)) return;
    try {
        const res = await apiRequest('delete_slot', 'DELETE', null, { id });
        showToast(res.message, 'success');
        await Promise.all([loadSlots(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

document.getElementById('slot-cancel-edit').addEventListener('click', resetSlotForm);

document.getElementById('slot-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const editId = document.getElementById('slot-edit-id').value;
    const payload = {
        slot_name: document.getElementById('s-name').value.trim(),
        description: document.getElementById('s-desc').value.trim(),
        start_time: document.getElementById('s-start').value,
        end_time: document.getElementById('s-end').value,
        max_capacity: Number(document.getElementById('s-cap').value)
    };

    try {
        const res = editId
            ? await apiRequest('update_slot', 'PUT', payload, { id: editId })
            : await apiRequest('create_slot', 'POST', payload);
        showToast(res.message, 'success');
        resetSlotForm();
        await Promise.all([loadSlots(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// 6. Bookings
async function loadBookings() {
    try {
        const res = await apiRequest('list_bookings');
        const bookings = res.data.bookings || [];
        store.bookings = {};
        bookings.forEach((b) => { store.bookings[b.id] = b; });

        document.getElementById('bookings-body').innerHTML = bookings.length
            ? bookings.map((b) => `
                <tr>
                    <td>${escapeHtml(b.id)}</td>
                    <td>${escapeHtml(b.member_name)}</td>
                    <td>${escapeHtml(b.slot_name)} (${escapeHtml(b.start_time)} - ${escapeHtml(b.end_time)})</td>
                    <td>${escapeHtml(b.booking_date)}</td>
                    <td>${b.membership_start_date ? escapeHtml(b.membership_start_date) : '-'}</td>
                    <td>${b.membership_expiry_date ? escapeHtml(b.membership_expiry_date) : '-'}</td>
                    <td>${statusBadge(b.status)}</td>
                    <td>
                        <div class="action-group">
                            <button class="btn btn-secondary btn-sm" onclick="editBooking(${b.id})">Edit</button>
                            ${b.status === 'confirmed'
                                ? `<button class="btn btn-warning btn-sm" onclick="cancelBooking(${b.id})">Cancel</button>`
                                : ''}
                            <button class="btn btn-danger btn-sm" onclick="deleteBooking(${b.id})">Delete</button>
                        </div>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="8">No bookings yet.</td></tr>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editBooking(id) {
    const bk = store.bookings[id];
    if (!bk) return;
    const slotOptions = currentSlotsList.map((s) =>
        `<option value="${s.id}" ${s.id == bk.slot_id ? 'selected' : ''}>${escapeHtml(s.slot_name)} (${escapeHtml(s.start_time)} - ${escapeHtml(s.end_time)})</option>`
    ).join('');

    const html = `
        <div class="form-group">
            <label>Member</label>
            <input type="text" value="${escapeHtml(bk.member_name)}" disabled>
        </div>
        <div class="form-group">
            <label for="eb-slot">Workout Slot</label>
            <select id="eb-slot">${slotOptions}</select>
        </div>
        <div class="form-group">
            <label for="eb-date">Booking Date</label>
            <input type="date" id="eb-date" value="${escapeHtml(bk.booking_date)}" required>
        </div>
        <div class="form-group">
            <label for="eb-status">Status</label>
            <select id="eb-status">
                <option value="confirmed" ${bk.status === 'confirmed' ? 'selected' : ''}>confirmed</option>
                <option value="cancelled" ${bk.status === 'cancelled' ? 'selected' : ''}>cancelled</option>
            </select>
        </div>
    `;

    openModal(`Edit Booking #${id}`, html, async () => {
        try {
            const res = await apiRequest('update_booking', 'PUT', {
                slot_id: Number(document.getElementById('eb-slot').value),
                booking_date: document.getElementById('eb-date').value,
                status: document.getElementById('eb-status').value
            }, { id });
            showToast(res.message, 'success');
            closeModal();
            await Promise.all([loadBookings(), loadSlots(), loadReports()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

async function cancelBooking(bookingId) {
    try {
        const res = await apiRequest('cancel_booking', 'POST', { booking_id: bookingId });
        showToast(res.message, 'success');
        await Promise.all([loadBookings(), loadSlots(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteBooking(id) {
    if (!confirm(`Permanently delete Booking #${id}?`)) return;
    try {
        const res = await apiRequest('delete_booking', 'DELETE', null, { id });
        showToast(res.message, 'success');
        await Promise.all([loadBookings(), loadSlots(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

document.getElementById('booking-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const memberId = Number(document.getElementById('b-member').value);
    const slotId = Number(document.getElementById('b-slot').value);
    const startStr = document.getElementById('b-start-date').value;
    const endStr = document.getElementById('b-end-date').value;

    if (endStr < startStr) {
        showToast('End Date cannot be earlier than Start Date.', 'error');
        return;
    }

    const startDt = new Date(startStr + 'T00:00:00');
    const endDt = new Date(endStr + 'T00:00:00');
    const days = Math.round((endDt - startDt) / 86400000) + 1;
    if (days > 31) {
        showToast('Please select a date range of up to 31 days at a time.', 'error');
        return;
    }

    try {
        let booked = 0;
        for (let i = 0; i < days; i++) {
            const d = new Date(startDt);
            d.setDate(startDt.getDate() + i);
            const dateStr = d.toISOString().split('T')[0];
            await apiRequest('book_slot', 'POST', {
                member_id: memberId,
                slot_id: slotId,
                booking_date: dateStr
            });
            booked++;
        }
        showToast(booked === 1 ? 'Workout slot booked successfully.' : `Booked slot for ${booked} day(s) (${startStr} to ${endStr}).`, 'success');
        await Promise.all([loadBookings(), loadSlots(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
        await Promise.all([loadBookings(), loadSlots(), loadReports()]);
    }
});

// 7. Payments
async function loadPayments() {
    try {
        const status = document.getElementById('pay-filter-status')?.value || '';
        const query = status ? { payment_status: status } : {};
        const res = await apiRequest('list_payments', 'GET', null, query);
        const payments = res.data.payments || [];
        store.payments = {};
        payments.forEach((p) => { store.payments[p.id] = p; });

        document.getElementById('payments-body').innerHTML = payments.length
            ? payments.map((p) => `
                <tr>
                    <td>${escapeHtml(p.id)}</td>
                    <td>${escapeHtml(p.member_name)}</td>
                    <td>${escapeHtml(p.amount)}</td>
                    <td>${escapeHtml(p.payment_method)}</td>
                    <td>${statusBadge(p.payment_status)}</td>
                    <td>
                        <div class="action-group">
                            <button class="btn btn-secondary btn-sm" onclick="startEditPayment(${p.id})">Edit</button>
                            <button class="btn btn-danger btn-sm" onclick="deletePayment(${p.id})">Delete</button>
                        </div>
                    </td>
                </tr>`).join('')
            : '<tr><td colspan="6">No payments recorded yet.</td></tr>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function startEditPayment(id) {
    const p = store.payments[id];
    if (!p) return;
    const html = `
        <div class="form-group">
            <label>Member</label>
            <input type="text" value="${escapeHtml(p.member_name)}" disabled>
        </div>
        <div class="form-group">
            <label for="ep-amount">Amount</label>
            <input type="number" id="ep-amount" min="1" step="0.01" value="${escapeHtml(p.amount)}" required>
        </div>
        <div class="form-group">
            <label for="ep-method">Method</label>
            <select id="ep-method">
                <option value="cash" ${p.payment_method === 'cash' ? 'selected' : ''}>Cash</option>
                <option value="upi" ${p.payment_method === 'upi' ? 'selected' : ''}>UPI</option>
                <option value="card" ${p.payment_method === 'card' ? 'selected' : ''}>Card</option>
                <option value="bank_transfer" ${p.payment_method === 'bank_transfer' ? 'selected' : ''}>Bank Transfer</option>
            </select>
        </div>
        <div class="form-group">
            <label for="ep-status">Status</label>
            <select id="ep-status">
                <option value="completed" ${p.payment_status === 'completed' ? 'selected' : ''}>completed</option>
                <option value="pending" ${p.payment_status === 'pending' ? 'selected' : ''}>pending</option>
                <option value="failed" ${p.payment_status === 'failed' ? 'selected' : ''}>failed</option>
                <option value="refunded" ${p.payment_status === 'refunded' ? 'selected' : ''}>refunded</option>
            </select>
        </div>
        <div class="form-group">
            <label for="ep-ref">Transaction Ref</label>
            <input type="text" id="ep-ref" value="${escapeHtml(p.transaction_reference || '')}">
        </div>
        <div class="form-group">
            <label for="ep-notes">Notes</label>
            <input type="text" id="ep-notes" value="${escapeHtml(p.notes || '')}">
        </div>
    `;
    openModal(`Edit Payment #${id}`, html, async () => {
        try {
            const res = await apiRequest('update_payment', 'PUT', {
                amount: Number(document.getElementById('ep-amount').value),
                payment_method: document.getElementById('ep-method').value,
                payment_status: document.getElementById('ep-status').value,
                transaction_reference: document.getElementById('ep-ref').value.trim(),
                notes: document.getElementById('ep-notes').value.trim()
            }, { id });
            showToast(res.message, 'success');
            closeModal();
            await Promise.all([loadPayments(), loadReports()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

async function deletePayment(id) {
    if (!confirm(`Delete Payment #${id}?`)) return;
    try {
        const res = await apiRequest('delete_payment', 'DELETE', null, { id });
        showToast(res.message, 'success');
        await Promise.all([loadPayments(), loadReports()]);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function loadAllData() {
    document.getElementById('a-start').value = todayStr();
    document.getElementById('slot-filter-date').value = todayStr();
    document.getElementById('b-start-date').value = todayStr();
    document.getElementById('b-end-date').value = todayStr();
    document.getElementById('b-months').value = 0;

    await Promise.all([
        loadReports(),
        loadFitnessSelections(),
        loadMembers(),
        loadPlans(),
        loadMemberships(),
        loadSlots(),
        loadBookings(),
        loadPayments()
    ]);
}

// Initialize on page load
(async function init() {
    try {
        const res = await apiRequest('admin_status');
        showAppView(res.data.admin);
    } catch {
        showLoginView();
    }
})();
