<?php
/**
 * Nucleus - Service Hub Page
 * Version: 2.0.0
 * Description: Centralized service registry with live port detection.
 *   Lists every known service (icon, name, vhost, port), shows live Up/Down
 *   status from ss -tlnp, and provides CRUD management of the registry.
 */

if (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
}

if (file_exists(__DIR__ . '/../includes/helpers.php')) {
    require_once __DIR__ . '/../includes/helpers.php';
}

include __DIR__ . '/../partials/layouts/layoutTop.php'; ?>

<style>
/* ── Service Hub ────────────────────────────────────────────────────────────
   Scoped to .svc-hub so it cannot leak into other pages. The previous markup
   referenced .hub-* classes that were never written, which is why the page
   rendered as unstyled text. */
.svc-hub { --svc-radius: 14px; }

.svc-hub__head {
    display: flex; flex-wrap: wrap; align-items: flex-start;
    justify-content: space-between; gap: 16px; margin-bottom: 20px;
}
/* The theme pins h1/h2/h3 with !important tokens; headings need matching force. */
.svc-hub .svc-hub__title { font-size: 20px !important; line-height: 1.3 !important; font-weight: 700; margin: 0 0 4px; color: var(--text-primary-light); }
.svc-hub__sub { font-size: 13px; margin: 0; color: var(--text-secondary-light); }
.svc-hub__head-actions { display: flex; align-items: center; gap: 8px; }

.svc-hub__stats {
    display: grid; grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px; margin-bottom: 18px;
}
.svc-stat {
    display: flex; align-items: center; gap: 12px;
    padding: 14px 16px; border: 1px solid var(--border-color);
    border-radius: var(--svc-radius); background: var(--bg-color);
}
.svc-stat__icon {
    width: 38px; height: 38px; border-radius: 10px; display: inline-flex;
    align-items: center; justify-content: center; font-size: 19px; flex: none;
}
.svc-stat__icon--total { background: var(--primary-50, #eef2ff); color: var(--primary-600, #4f46e5); }
.svc-stat__icon--up    { background: var(--success-50, #ecfdf5); color: var(--success-600, #059669); }
.svc-stat__icon--down  { background: var(--neutral-100, #f1f3f6); color: var(--neutral-500, #6b7280); }
.svc-stat__value { font-size: 20px; font-weight: 700; line-height: 1.1; color: var(--text-primary-light); }
.svc-stat__label { font-size: 12px; color: var(--text-secondary-light); text-transform: uppercase; letter-spacing: .04em; }

.svc-hub__toolbar {
    display: flex; flex-wrap: wrap; align-items: center; gap: 10px;
    margin-bottom: 18px;
}
.svc-search { position: relative; flex: 1 1 260px; max-width: 360px; }
.svc-search iconify-icon {
    position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
    font-size: 17px; color: var(--text-secondary-light); pointer-events: none;
}
.svc-search input {
    width: 100%; height: 40px; padding: 0 12px 0 38px;
    border: 1px solid var(--border-color); border-radius: 10px;
    background: var(--bg-color); color: var(--text-primary-light); font-size: 13.5px;
}
.svc-search input:focus { outline: none; border-color: var(--primary-400, #818cf8); box-shadow: 0 0 0 3px var(--primary-focus, rgba(99,102,241,.15)); }

.svc-seg { display: inline-flex; padding: 3px; gap: 2px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-color); }
.svc-seg button {
    border: 0; background: transparent; color: var(--text-secondary-light);
    font-size: 13px; font-weight: 600; padding: 7px 14px; border-radius: 8px; cursor: pointer;
}
.svc-seg button.is-active { background: var(--primary-500, #6366f1); color: #fff; }

.svc-hub__count { font-size: 12.5px; color: var(--text-secondary-light); margin-left: auto; }

.svc-group { margin-bottom: 26px; }
.svc-group__head { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; }
.svc-group__title { font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--text-secondary-light); }
.svc-group__badge {
    min-width: 22px; height: 20px; padding: 0 7px; border-radius: 999px;
    font-size: 11.5px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center;
    background: var(--neutral-100, #f1f3f6); color: var(--neutral-600, #4b5563);
}

.svc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(268px, 1fr)); gap: 14px; }

.svc-card {
    display: flex; flex-direction: column; gap: 10px;
    padding: 16px; border: 1px solid var(--border-color);
    border-radius: var(--svc-radius); background: var(--bg-color);
    transition: border-color .15s ease, transform .15s ease, box-shadow .15s ease;
}
.svc-card:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(15,23,42,.07); border-color: var(--primary-400, #a5b4fc); }

.svc-card__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; }
.svc-card__icon {
    width: 42px; height: 42px; border-radius: 11px; flex: none;
    display: inline-flex; align-items: center; justify-content: center; font-size: 21px;
}
.svc-card__icon--primary   { background: var(--primary-50, #eef2ff);   color: var(--primary-600, #4f46e5); }
.svc-card__icon--info      { background: var(--info-50, #eff6ff);      color: var(--info-600, #0284c7); }
.svc-card__icon--success   { background: var(--success-50, #ecfdf5);   color: var(--success-600, #059669); }
.svc-card__icon--warning   { background: var(--warning-50, #fffbeb);   color: var(--warning-600, #d97706); }
.svc-card__icon--danger    { background: var(--danger-50, #fef2f2);    color: var(--danger-600, #dc2626); }
.svc-card__icon--secondary { background: var(--neutral-100, #f1f3f6);  color: var(--neutral-600, #4b5563); }

.svc-state {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em;
    padding: 4px 9px; border-radius: 999px; white-space: nowrap;
}
.svc-state i { width: 6px; height: 6px; border-radius: 50%; background: currentColor; display: inline-block; }
.svc-state--ok   { background: var(--success-50, #ecfdf5); color: var(--success-600, #059669); }
.svc-state--idle { background: var(--neutral-100, #f1f3f6); color: var(--neutral-500, #6b7280); }

.svc-hub .svc-card__name { font-size: 15px !important; line-height: 1.35 !important; font-weight: 700; margin: 0; color: var(--text-primary-light); }
.svc-card__desc {
    font-size: 12.5px; line-height: 1.5; margin: 0; color: var(--text-secondary-light);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    min-height: 2.6em;
}
.svc-card__meta { display: flex; flex-wrap: wrap; gap: 6px; }
.svc-chip {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: 11.5px; font-weight: 600; padding: 4px 8px; border-radius: 7px;
    background: var(--neutral-100, #f1f3f6); color: var(--neutral-600, #4b5563);
    text-decoration: none; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.svc-chip:hover { background: var(--primary-50, #eef2ff); color: var(--primary-600, #4f46e5); }
.svc-chip iconify-icon { font-size: 13px; }

.svc-card__actions { display: flex; align-items: center; gap: 6px; margin-top: auto; padding-top: 4px; }
.svc-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    height: 32px; padding: 0 12px; border-radius: 8px; font-size: 12.5px; font-weight: 600;
    border: 1px solid var(--border-color); background: transparent; color: var(--text-secondary-light);
    cursor: pointer; text-decoration: none;
}
.svc-btn:hover { border-color: var(--primary-400, #a5b4fc); color: var(--primary-600, #4f46e5); }
.svc-btn--primary { background: var(--primary-500, #6366f1); border-color: var(--primary-500, #6366f1); color: #fff; }
.svc-btn--primary:hover { color: #fff; opacity: .92; }
.svc-btn--icon { width: 32px; padding: 0; margin-left: auto; }
.svc-btn--icon + .svc-btn--icon { margin-left: 0; }
.svc-btn--danger:hover { border-color: var(--danger-400, #f87171); color: var(--danger-600, #dc2626); }
.svc-btn iconify-icon { font-size: 15px; }

.svc-empty {
    display: flex; flex-direction: column; align-items: center; gap: 10px;
    padding: 56px 20px; text-align: center; border: 1px dashed var(--border-color);
    border-radius: var(--svc-radius); color: var(--text-secondary-light);
}
.svc-empty iconify-icon { font-size: 34px; opacity: .6; }
.svc-empty p { margin: 0; font-size: 13px; }

.svc-skeleton { border-radius: var(--svc-radius); border: 1px solid var(--border-color); padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.svc-skeleton span { display: block; height: 10px; border-radius: 6px; background: var(--neutral-100, #f1f3f6); animation: svc-pulse 1.2s ease-in-out infinite; }
.svc-skeleton span:nth-child(1) { width: 42px; height: 42px; border-radius: 11px; }
.svc-skeleton span:nth-child(2) { width: 65%; height: 14px; }
.svc-skeleton span:nth-child(3) { width: 90%; }
@keyframes svc-pulse { 0%, 100% { opacity: 1; } 50% { opacity: .5; } }

@media (max-width: 640px) {
    .svc-hub__stats { grid-template-columns: 1fr; }
    .svc-hub__count { margin-left: 0; }
}
</style>

<div class="dashboard-main-body">
<div class="container-fluid svc-hub">

    <div class="svc-hub__head">
        <div>
            <h1 class="svc-hub__title">Service Hub</h1>
            <p class="svc-hub__sub">Every engine on this workstation: vhost, port and live status.</p>
        </div>
        <div class="svc-hub__head-actions">
            <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2" onclick="loadServiceHub()">
                <iconify-icon icon="solar:refresh-bold" class="icon"></iconify-icon>
                Refresh
            </button>
            <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-2" onclick="openServiceModal()">
                <iconify-icon icon="mdi:plus" class="icon"></iconify-icon>
                Add Service
            </button>
        </div>
    </div>

    <div class="svc-hub__stats">
        <div class="svc-stat">
            <span class="svc-stat__icon svc-stat__icon--total"><iconify-icon icon="solar:server-square-outline"></iconify-icon></span>
            <div>
                <div class="svc-stat__value" id="svc-total">0</div>
                <div class="svc-stat__label">Services</div>
            </div>
        </div>
        <div class="svc-stat">
            <span class="svc-stat__icon svc-stat__icon--up"><iconify-icon icon="solar:socket-outline"></iconify-icon></span>
            <div>
                <div class="svc-stat__value" id="svc-running">0</div>
                <div class="svc-stat__label">Running</div>
            </div>
        </div>
        <div class="svc-stat">
            <span class="svc-stat__icon svc-stat__icon--down"><iconify-icon icon="solar:power-outline"></iconify-icon></span>
            <div>
                <div class="svc-stat__value" id="svc-stopped">0</div>
                <div class="svc-stat__label">Stopped</div>
            </div>
        </div>
    </div>

    <div class="svc-hub__toolbar">
        <div class="svc-search">
            <iconify-icon icon="solar:magnifer-outline"></iconify-icon>
            <input type="search" id="svc-search" placeholder="Filter by name, vhost or port…" autocomplete="off">
        </div>
        <div class="svc-seg" role="group" aria-label="Filter by status">
            <button type="button" class="is-active" data-filter="all">All</button>
            <button type="button" data-filter="running">Running</button>
            <button type="button" data-filter="stopped">Stopped</button>
        </div>
        <span class="svc-hub__count" id="svc-shown"></span>
    </div>

    <div id="service-hub-list"></div>
</div>
</div>

<!-- Add/Edit Service Modal -->
<div class="modal fade" id="serviceHubModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h1 class="modal-title fs-5" id="serviceHubModalTitle">Add Service</h1>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="service-hub-form" class="row g-3">
                    <input type="hidden" name="id" id="svc-id" value="">
                    <div class="col-md-6">
                        <label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="name" id="svc-name" placeholder="e.g. ComfyUI" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Icon (Iconify)</label>
                        <input type="text" class="form-control" name="icon" id="svc-icon" placeholder="simple-icons:comfyui">
                        <div class="form-text">Paste an Iconify icon name (e.g. <code>simple-icons:comfyui</code>).</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Port <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" name="port" id="svc-port" placeholder="8188" required min="1" max="65535">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">SSL Port</label>
                        <input type="number" class="form-control" name="ssl_port" id="svc-ssl_port" placeholder="(optional)" min="1" max="65535">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Color</label>
                        <select class="form-select" name="color" id="svc-color">
                            <option value="primary">Primary</option>
                            <option value="info">Info</option>
                            <option value="success">Success</option>
                            <option value="warning">Warning</option>
                            <option value="danger">Danger</option>
                            <option value="secondary">Secondary</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Virtual Host (.local)</label>
                        <input type="text" class="form-control" name="vhost" id="svc-vhost" placeholder="comfyui.local">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Schema</label>
                        <select class="form-select" name="schema" id="svc-schema">
                            <option value="https">HTTPS</option>
                            <option value="http">HTTP</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="webui" id="svc-webui" checked>
                            <label class="form-check-label" for="svc-webui">Has Web UI</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <input type="text" class="form-control" name="description" id="svc-description" placeholder="Short description">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveService()">Save Service</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const listEl  = document.getElementById('service-hub-list');
    const totEl   = document.getElementById('svc-total');
    const runEl   = document.getElementById('svc-running');
    const stopEl  = document.getElementById('svc-stopped');
    const shownEl = document.getElementById('svc-shown');
    const searchEl = document.getElementById('svc-search');

    let services = [];
    let filter = 'all';
    let query = '';

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function card(r) {
        const running = r.status === 'running';
        const colour = ['primary', 'info', 'success', 'warning', 'danger', 'secondary'].includes(r.color) ? r.color : 'secondary';
        const visit = (running && r.webui && r.url)
            ? '<a class="svc-btn svc-btn--primary" href="' + esc(r.url) + '" target="_blank" rel="noopener">' +
              '<iconify-icon icon="solar:link-circle-bold"></iconify-icon>Open</a>'
            : '';
        const meta = [];
        if (r.vhost) {
            const href = (r.schema || 'https') + '://' + r.vhost + '/';
            meta.push('<a class="svc-chip" href="' + esc(href) + '" target="_blank" rel="noopener" title="' + esc(r.vhost) + '">' +
                      '<iconify-icon icon="solar:global-bold"></iconify-icon>' + esc(r.vhost) + '</a>');
        }
        if (r.port) {
            meta.push('<span class="svc-chip"><iconify-icon icon="solar:socket-outline"></iconify-icon>:' + esc(r.port) + '</span>');
        }
        if (r.processes && r.processes.length) {
            meta.push('<span class="svc-chip" title="' + esc(r.processes.join(', ')) + '">' +
                      '<iconify-icon icon="solar:cpu-bolt-outline"></iconify-icon>' + esc(r.processes[0]) + '</span>');
        }
        return '' +
            '<article class="svc-card" data-status="' + (running ? 'ok' : 'idle') + '">' +
                '<div class="svc-card__head">' +
                    '<span class="svc-card__icon svc-card__icon--' + colour + '">' +
                        '<iconify-icon icon="' + esc(r.icon || 'solar:server-square-outline') + '"></iconify-icon>' +
                    '</span>' +
                    '<span class="svc-state svc-state--' + (running ? 'ok' : 'idle') + '"><i></i>' +
                        (running ? 'Running' : 'Stopped') + '</span>' +
                '</div>' +
                '<h3 class="svc-card__name">' + esc(r.name) + '</h3>' +
                '<p class="svc-card__desc">' + esc(r.description || 'No description') + '</p>' +
                '<div class="svc-card__meta">' + meta.join('') + '</div>' +
                '<div class="svc-card__actions">' +
                    visit +
                    '<button type="button" class="svc-btn svc-btn--icon" onclick="openServiceModal(\'' + esc(r.id) + '\')" title="Edit">' +
                        '<iconify-icon icon="solar:pen-bold"></iconify-icon></button>' +
                    '<button type="button" class="svc-btn svc-btn--icon svc-btn--danger" onclick="deleteService(\'' + esc(r.id) + '\')" title="Delete">' +
                        '<iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon></button>' +
                '</div>' +
            '</article>';
    }

    function group(title, rows) {
        return '<section class="svc-group">' +
                 '<div class="svc-group__head">' +
                   '<span class="svc-group__title">' + title + '</span>' +
                   '<span class="svc-group__badge">' + rows.length + '</span>' +
                 '</div>' +
                 (rows.length
                    ? '<div class="svc-grid">' + rows.map(card).join('') + '</div>'
                    : '<div class="svc-empty"><iconify-icon icon="solar:server-square-outline"></iconify-icon>' +
                      '<p>Nothing here.</p></div>') +
               '</section>';
    }

    function visible() {
        const q = query.trim().toLowerCase();
        return services.filter(function (r) {
            if (filter === 'running' && r.status !== 'running') return false;
            if (filter === 'stopped' && r.status === 'running') return false;
            if (!q) return true;
            return [r.name, r.id, r.vhost, r.port, r.description].join(' ').toLowerCase().includes(q);
        });
    }

    function render() {
        const rows = visible();
        const running = rows.filter(function (r) { return r.status === 'running'; });
        const stopped = rows.filter(function (r) { return r.status !== 'running'; });

        shownEl.textContent = rows.length === services.length
            ? services.length + ' services'
            : 'Showing ' + rows.length + ' of ' + services.length;

        if (!rows.length) {
            listEl.innerHTML = '<div class="svc-empty">' +
                '<iconify-icon icon="solar:magnifer-zoom-out-outline"></iconify-icon>' +
                '<p>No service matches this filter.</p></div>';
            return;
        }
        listEl.innerHTML = group('Running', running) + (filter === 'running' ? '' : group('Stopped', stopped));
    }

    function skeleton() {
        let out = '<div class="svc-grid">';
        for (let i = 0; i < 6; i++) {
            out += '<div class="svc-skeleton"><span></span><span></span><span></span></div>';
        }
        return out + '</div>';
    }

    window.loadServiceHub = function () {
        if (!listEl) return;
        listEl.innerHTML = skeleton();
        fetch('api/service_hub.php?action=list', { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.success) throw new Error(d.error || 'Failed to load');
                services = d.data || [];
                const running = services.filter(function (r) { return r.status === 'running'; }).length;
                totEl.textContent = services.length;
                runEl.textContent = running;
                stopEl.textContent = services.length - running;
                render();
            })
            .catch(function (e) {
                listEl.innerHTML = '<div class="svc-empty">' +
                    '<iconify-icon icon="solar:danger-triangle-outline"></iconify-icon>' +
                    '<p>Could not load services: ' + esc(e.message || 'unknown error') + '</p></div>';
            });
    };

    searchEl.addEventListener('input', function () { query = this.value; render(); });

    document.querySelectorAll('.svc-seg button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            filter = this.dataset.filter;
            document.querySelectorAll('.svc-seg button').forEach(function (b) { b.classList.remove('is-active'); });
            this.classList.add('is-active');
            render();
        });
    });

    window.openServiceModal = function (id) {
        const form = document.getElementById('service-hub-form');
        form.reset();
        document.getElementById('svc-webui').checked = true;
        document.getElementById('svc-schema').value = 'https';
        document.getElementById('serviceHubModalTitle').textContent = 'Add Service';
        document.getElementById('svc-id').value = '';
        if (id) {
            const row = services.find(function (s) { return s.id === id; });
            if (row) {
                document.getElementById('serviceHubModalTitle').textContent = 'Edit Service';
                document.getElementById('svc-id').value = row.id;
                document.getElementById('svc-name').value = row.name || '';
                document.getElementById('svc-icon').value = row.icon || '';
                document.getElementById('svc-port').value = row.port || '';
                document.getElementById('svc-ssl_port').value = row.ssl_port || '';
                document.getElementById('svc-color').value = row.color || 'primary';
                document.getElementById('svc-vhost').value = row.vhost || '';
                document.getElementById('svc-schema').value = row.schema || 'https';
                document.getElementById('svc-webui').checked = !!row.webui;
                document.getElementById('svc-description').value = row.description || '';
            }
        }
        if (typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('serviceHubModal')).show();
        }
    };

    window.saveService = function () {
        // The endpoint reads a JSON body (json_decode(php://input)), not form data.
        const payload = {
            id: document.getElementById('svc-id').value || '',
            name: document.getElementById('svc-name').value.trim(),
            icon: document.getElementById('svc-icon').value.trim(),
            color: document.getElementById('svc-color').value,
            port: document.getElementById('svc-port').value,
            ssl_port: document.getElementById('svc-ssl_port').value,
            vhost: document.getElementById('svc-vhost').value.trim(),
            schema: document.getElementById('svc-schema').value,
            webui: document.getElementById('svc-webui').checked,
            description: document.getElementById('svc-description').value.trim(),
            csrf_token: window.csrfToken || ''
        };
        if (!payload.name || !payload.port) {
            showNotification('Name and port are required', 'error');
            return;
        }
        fetch('api/service_hub.php?action=save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': window.csrfToken || ''
            },
            body: JSON.stringify(payload)
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) {
                    if (typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('serviceHubModal')).hide();
                    }
                    showNotification('Service saved', 'success');
                    loadServiceHub();
                } else {
                    showNotification('Error: ' + (d.error || 'Failed to save service'), 'error');
                }
            })
            .catch(function (e) { showNotification('Error: ' + e.message, 'error'); });
    };

    window.deleteService = function (id) {
        const row = services.find(function (s) { return s.id === id; });
        const label = row ? row.name : id;
        if (!confirm('Remove "' + label + '" from the registry?')) return;
        fetch('api/service_hub.php?action=delete&id=' + encodeURIComponent(id), {
            method: 'POST',
            headers: { 'X-CSRF-Token': window.csrfToken || '' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) {
                    showNotification('Service removed', 'success');
                    loadServiceHub();
                } else {
                    showNotification('Error: ' + (d.error || 'Failed to delete service'), 'error');
                }
            })
            .catch(function (e) { showNotification('Error: ' + e.message, 'error'); });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.loadServiceHub);
    } else {
        window.loadServiceHub();
    }
})();
</script>

<?php include __DIR__ . '/../partials/layouts/layoutBottom.php'; ?>
