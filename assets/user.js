const API_BASE = 'api.php';
const MONTHLY_RATE = 1000;

let currentUser = null;

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function todayStr() {
    return new Date().toISOString().split('T')[0];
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

function statusBadge(status) {
    const s = String(status || '').toLowerCase();
    if (s === 'approved' || s === 'available') {
        return `<span class="badge badge-green">${escapeHtml(s)}</span>`;
    }
    if (s === 'pending' || s === 'categorized') {
        return `<span class="badge badge-yellow">${escapeHtml(s)}</span>`;
    }
    return `<span class="badge badge-red">${escapeHtml(s)}</span>`;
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
        throw new Error(msg);
    }

    return json;
}

// Switch between Login and Register forms
document.getElementById('tab-btn-login').addEventListener('click', () => {
    document.getElementById('tab-btn-login').classList.add('active');
    document.getElementById('tab-btn-register').classList.remove('active');
    document.getElementById('user-login-form').classList.remove('hidden');
    document.getElementById('user-register-form').classList.add('hidden');
});

document.getElementById('tab-btn-register').addEventListener('click', () => {
    document.getElementById('tab-btn-register').classList.add('active');
    document.getElementById('tab-btn-login').classList.remove('active');
    document.getElementById('user-register-form').classList.remove('hidden');
    document.getElementById('user-login-form').classList.add('hidden');
});

function showAuthView() {
    currentUser = null;
    document.getElementById('user-auth-view').classList.remove('hidden');
    document.getElementById('user-dashboard').classList.add('hidden');
}

function showDashboard(user) {
    currentUser = user;
    document.getElementById('user-auth-view').classList.add('hidden');
    document.getElementById('user-dashboard').classList.remove('hidden');
    document.getElementById('user-welcome-label').textContent = `${user.full_name} (${user.email})`;
    document.getElementById('u-avail-date').value = todayStr();
    document.getElementById('u-booking-date').value = todayStr();
    updatePrice();
    loadPublicAvailability();
    loadMySelections();
}

// User Login
document.getElementById('user-login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await apiRequest('user_login', 'POST', {
            email: document.getElementById('ul-email').value.trim(),
            password: document.getElementById('ul-password').value
        });
        showToast(res.message, 'success');
        showDashboard(res.data.user);
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// User Register
document.getElementById('user-register-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await apiRequest('user_register', 'POST', {
            full_name: document.getElementById('ur-name').value.trim(),
            email: document.getElementById('ur-email').value.trim(),
            phone: document.getElementById('ur-phone').value.trim(),
            address: document.getElementById('ur-address').value.trim(),
            password: document.getElementById('ur-password').value
        });
        showToast(res.message, 'success');
        showDashboard(res.data.user);
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// User Logout
document.getElementById('user-logout-btn').addEventListener('click', async () => {
    try {
        const res = await apiRequest('user_logout', 'POST');
        showToast(res.message, 'success');
        showAuthView();
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// Month Pricing & Estimated Expiry Calculator (1 Month = 1000)
function updatePrice() {
    const months = Math.max(1, Number(document.getElementById('u-months').value || 1));
    document.getElementById('u-price').value = `₹${(months * MONTHLY_RATE).toLocaleString('en-IN')}`;
    const startStr = document.getElementById('u-booking-date')?.value || todayStr();
    const exp = new Date(startStr + 'T00:00:00');
    exp.setDate(exp.getDate() + (months * 30 - 1));
    document.getElementById('u-est-expiry').value = exp.toISOString().split('T')[0];
}

document.getElementById('u-plan-select').addEventListener('change', () => {
    document.getElementById('u-months').value = document.getElementById('u-plan-select').value;
    updatePrice();
});

document.getElementById('u-months').addEventListener('input', updatePrice);

// Live Availability, Booking Slots & Tools
async function loadPublicAvailability() {
    try {
        const category = document.getElementById('u-category').value;
        const date = document.getElementById('u-avail-date').value || todayStr();
        const res = await apiRequest('public_availability', 'GET', null, { category, date });
        const data = res.data;

        document.getElementById('u-rule-banner').textContent = data.availability_rule;

        document.getElementById('u-windows-grid').innerHTML = data.time_windows.map((w) => `
            <div class="window-card ${w.available ? 'available' : 'unavailable'}">
                <strong>${escapeHtml(w.label)}</strong>
                <span>${escapeHtml(w.hours)}</span>
                ${w.available ? '<span class="badge badge-green">Available</span>' : '<span class="badge badge-red">Not Available</span>'}
            </div>
        `).join('');

        const availableWindows = data.time_windows.filter((w) => w.available);
        document.getElementById('u-slot-time').innerHTML = availableWindows.map((w) =>
            `<option value="${escapeHtml(w.label)} (${escapeHtml(w.hours)})">${escapeHtml(w.label)} (${escapeHtml(w.hours)})</option>`
        ).join('');

        const slots = data.slots || [];
        document.getElementById('u-slots-body').innerHTML = slots.length
            ? slots.map((s) => `
                <tr>
                    <td>${escapeHtml(s.slot_name)}</td>
                    <td>${escapeHtml(s.start_time)} - ${escapeHtml(s.end_time)}</td>
                    <td>${s.booked_count} / ${s.max_capacity}</td>
                    <td>${s.is_full ? statusBadge('full') : `<span class="badge badge-green">${s.remaining_capacity} left</span>`}</td>
                </tr>`).join('')
            : '<tr><td colspan="4">No scheduled slots for this category/date yet.</td></tr>';

        const slotSelect = document.getElementById('u-slot-id');
        slotSelect.innerHTML = '<option value="">-- Any available slot in selected window --</option>' +
            slots.filter((s) => !s.is_full).map((s) =>
                `<option value="${s.id}">${escapeHtml(s.slot_name)} (${escapeHtml(s.start_time)} - ${escapeHtml(s.end_time)}, ${s.remaining_capacity} left)</option>`
            ).join('');

        const tools = data.tools || [];
        document.getElementById('u-tools-body').innerHTML = tools.map((t) => `
            <tr>
                <td>${escapeHtml(t.tool)}</td>
                <td>${escapeHtml(t.category)}</td>
                <td>${escapeHtml(t.available)}</td>
                <td>${statusBadge(t.status)}</td>
            </tr>`).join('');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

document.getElementById('u-category').addEventListener('change', loadPublicAvailability);
document.getElementById('u-avail-date').addEventListener('change', loadPublicAvailability);
document.getElementById('u-booking-date').addEventListener('change', () => {
    document.getElementById('u-avail-date').value = document.getElementById('u-booking-date').value;
    updatePrice();
    loadPublicAvailability();
});

// Submit Fitness Selection for Logged-In User
document.getElementById('user-fitness-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!currentUser) return;

    const months = Math.max(1, Number(document.getElementById('u-months').value || 1));
    const slotId = document.getElementById('u-slot-id').value;

    try {
        const res = await apiRequest('submit_fitness_selection', 'POST', {
            member_name: currentUser.full_name,
            email: currentUser.email,
            phone: currentUser.phone,
            category: document.getElementById('u-category').value,
            training_style: document.getElementById('u-style').value,
            duration_months: months,
            preferred_slot_time: document.getElementById('u-slot-time').value,
            slot_id: slotId ? Number(slotId) : '',
            booking_date: document.getElementById('u-booking-date').value
        });
        showToast(`${res.message} Total: ₹${months * MONTHLY_RATE}`, 'success');
        loadMySelections();
    } catch (err) {
        showToast(err.message, 'error');
    }
});

// Load Logged-In User's Submitted Requirements, Membership Expiry & Bookings
async function loadMySelections() {
    try {
        const res = await apiRequest('my_fitness_selections', 'GET');
        const list = res.data.selections || [];
        const ms = res.data.membership || null;
        const bookings = res.data.bookings || [];

        const banner = document.getElementById('my-membership-banner');
        if (ms) {
            banner.classList.remove('hidden');
            banner.textContent = `Active Plan: ${ms.plan_name} | Start: ${ms.start_date} | Expiry Date: ${ms.expiry_date} | Status: ${ms.status.toUpperCase()}`;
        } else {
            banner.classList.add('hidden');
        }

        document.getElementById('my-selections-body').innerHTML = list.length
            ? list.map((s) => {
                const expiryDisplay = (s.status === 'approved' && ms)
                    ? `${escapeHtml(ms.expiry_date)} (Active)`
                    : `${escapeHtml(s.estimated_expiry_date || '-')} (Est.)`;
                return `
                <tr>
                    <td>${escapeHtml(s.id)}</td>
                    <td><strong>${escapeHtml(s.category)}</strong><br><small>${escapeHtml(s.training_style || '-')}</small></td>
                    <td>${escapeHtml(s.duration_months)} Month(s)<br><strong>₹${escapeHtml(s.calculated_price)}</strong></td>
                    <td><strong>${expiryDisplay}</strong></td>
                    <td>${escapeHtml(s.preferred_slot_time)}${s.booking_date ? `<br><small>${escapeHtml(s.booking_date)}</small>` : ''}</td>
                    <td>${escapeHtml(s.admin_category_tag || s.category)}</td>
                    <td>${statusBadge(s.status)}</td>
                </tr>`;
            }).join('')
            : '<tr><td colspan="7">No requirements submitted yet.</td></tr>';

        document.getElementById('my-bookings-body').innerHTML = bookings.length
            ? bookings.map((b) => `
                <tr>
                    <td>${escapeHtml(b.id)}</td>
                    <td>${escapeHtml(b.slot_name)} (${escapeHtml(b.start_time)} - ${escapeHtml(b.end_time)})</td>
                    <td>${escapeHtml(b.booking_date)}</td>
                    <td>${statusBadge(b.status)}</td>
                </tr>`).join('')
            : '<tr><td colspan="4">No booked workout slots yet.</td></tr>';
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// Check existing user session on load
(async function init() {
    try {
        const res = await apiRequest('user_status', 'GET');
        showDashboard(res.data.user);
    } catch {
        showAuthView();
    }
})();
