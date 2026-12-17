<?php
/**
 * Navigation (desktop sidebar + mobile topbar/offcanvas)
 * OJT Attendance Monitoring System
 */

$currentUser = getCurrentUser();
$isAdmin = hasRole('admin');
$isStudent = hasRole('student');
$currentPage = basename($_SERVER['PHP_SELF']);

// Pending leave requests badge (admin only)
$pendingLeaveCount = 0;
if ($isAdmin) {
    try {
        $pendingLeaveCount = (int)getDB()->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
    } catch (Exception $e) {
        $pendingLeaveCount = 0;
    }
}

$dashboardUrl = $isAdmin
    ? BASE_URL . 'modules/admin/dashboard.php'
    : BASE_URL . 'modules/student/dashboard.php';

$navLinks = [];
if ($isAdmin) {
    $navLinks = [
        ['label' => 'Dashboard', 'url' => BASE_URL . 'modules/admin/dashboard.php', 'icon' => 'bi-speedometer2', 'page' => 'dashboard.php'],
        ['label' => 'Students', 'url' => BASE_URL . 'modules/admin/students.php', 'icon' => 'bi-people', 'page' => 'students.php'],
        ['label' => 'Import Students', 'url' => BASE_URL . 'modules/admin/import_students.php', 'icon' => 'bi-upload', 'page' => 'import_students.php'],
        ['label' => 'Deleted Students', 'url' => BASE_URL . 'modules/admin/deleted_students.php', 'icon' => 'bi-trash', 'page' => 'deleted_students.php'],
        ['label' => 'Attendance', 'url' => BASE_URL . 'modules/admin/attendance.php', 'icon' => 'bi-calendar-check', 'page' => 'attendance.php'],
        ['label' => 'Leave Requests', 'url' => BASE_URL . 'modules/admin/leave_requests.php', 'icon' => 'bi-calendar-x', 'page' => 'leave_requests.php', 'badge' => $pendingLeaveCount],
        ['label' => 'QR Codes', 'url' => BASE_URL . 'modules/admin/qr_codes.php', 'icon' => 'bi-qr-code', 'page' => 'qr_codes.php'],
        ['label' => 'Reports', 'url' => BASE_URL . 'modules/admin/reports.php', 'icon' => 'bi-graph-up', 'page' => 'reports.php'],
        ['label' => 'Holidays', 'url' => BASE_URL . 'modules/admin/holidays.php', 'icon' => 'bi-calendar-event', 'page' => 'holidays.php'],
        ['label' => 'Announcements', 'url' => BASE_URL . 'modules/admin/announcements.php', 'icon' => 'bi-megaphone', 'page' => 'announcements.php'],
        ['label' => 'Activity Logs', 'url' => BASE_URL . 'modules/admin/activity_logs.php', 'icon' => 'bi-journal-text', 'page' => 'activity_logs.php'],
        ['label' => 'Settings', 'url' => BASE_URL . 'modules/admin/settings.php', 'icon' => 'bi-gear', 'page' => 'settings.php'],
    ];
} elseif ($isStudent) {
    $navLinks = [
        ['label' => 'Dashboard', 'url' => BASE_URL . 'modules/student/dashboard.php', 'icon' => 'bi-speedometer2', 'page' => 'dashboard.php'],
        ['label' => 'Scan QR Code', 'url' => BASE_URL . 'modules/student/attendance.php', 'icon' => 'bi-qr-code-scan', 'page' => 'attendance.php'],
        ['label' => 'Calendar', 'url' => BASE_URL . 'modules/student/calendar.php', 'icon' => 'bi-calendar-month', 'page' => 'calendar.php'],
        ['label' => 'My Hours', 'url' => BASE_URL . 'modules/student/hours.php', 'icon' => 'bi-clock-history', 'page' => 'hours.php'],
        ['label' => 'Leave Requests', 'url' => BASE_URL . 'modules/student/leave.php', 'icon' => 'bi-calendar-x', 'page' => 'leave.php'],
    ];
}

$renderNavLinks = function () use ($navLinks, $currentPage) {
    foreach ($navLinks as $link) {
        $activeClass = ($currentPage === $link['page']) ? ' active' : '';
        ?>
        <a class="sidebar-link<?php echo $activeClass; ?>" href="<?php echo $link['url']; ?>">
            <i class="bi <?php echo $link['icon']; ?>"></i>
            <span><?php echo htmlspecialchars($link['label']); ?></span>
            <?php if (!empty($link['badge'])): ?>
                <span class="badge bg-danger rounded-pill ms-auto"><?php echo (int)$link['badge']; ?></span>
            <?php endif; ?>
        </a>
        <?php
    }
};

$renderSidebarFooter = function () use ($currentUser, $isAdmin) {
    $firstName = $currentUser['first_name'] ?? 'User';
    $lastName = $currentUser['last_name'] ?? '';
    ?>
    <div class="sidebar-user">
        <div class="user-avatar"><?php echo strtoupper(substr($firstName, 0, 1)); ?></div>
        <div class="sidebar-user-meta">
            <div class="sidebar-user-name"><?php echo htmlspecialchars(trim($firstName . ' ' . $lastName)); ?></div>
            <div class="sidebar-user-sub">
                <?php echo htmlspecialchars($currentUser['student_id'] ?? ''); ?>
                &middot; <?php echo ucfirst($_SESSION['role'] ?? ($isAdmin ? 'admin' : 'student')); ?>
            </div>
        </div>
    </div>
    <div class="notif-wrap">
        <a href="#" class="sidebar-link sidebar-link-sm notif-bell" aria-haspopup="true" aria-expanded="false">
            <i class="bi bi-bell"></i><span>Notifications</span>
            <span class="badge bg-danger rounded-pill ms-auto notif-badge d-none">0</span>
        </a>
        <div class="notif-panel d-none">
            <div class="notif-panel-header">
                <span>Notifications</span>
                <button type="button" class="notif-mark-all">Mark all read</button>
            </div>
            <div class="notif-list"><div class="notif-empty">Loading...</div></div>
            <a class="notif-view-all" href="<?php echo BASE_URL; ?>notifications.php">View all notifications</a>
        </div>
    </div>
    <div class="theme-switch" role="group" aria-label="Theme">
        <a href="#" class="theme-option" data-theme="indigo"><span class="theme-dot" style="background:#4f46e5"></span>Indigo</a>
        <a href="#" class="theme-option" data-theme="emerald"><span class="theme-dot" style="background:#059669"></span>Emerald</a>
        <a href="#" class="theme-option" data-theme="dark"><span class="theme-dot theme-dot-dark"><i class="bi bi-moon-fill"></i></span>Dark</a>
    </div>
    <a class="sidebar-link sidebar-link-sm" href="<?php echo BASE_URL; ?>change_password.php">
        <i class="bi bi-key"></i><span>Change Password</span>
    </a>
    <a class="sidebar-link sidebar-link-sm sidebar-link-danger" href="<?php echo BASE_URL; ?>logout.php">
        <i class="bi bi-box-arrow-right"></i><span>Logout</span>
    </a>
    <?php
};
?>
<!-- Desktop sidebar -->
<aside class="app-sidebar d-none d-lg-flex flex-column" id="appSidebar">
    <a class="sidebar-brand" href="<?php echo $dashboardUrl; ?>" title="<?php echo APP_NAME; ?>">
        <span class="sidebar-brand-icon"><i class="bi bi-qr-code-scan"></i></span>
        <span class="sidebar-brand-text">
            <span class="sidebar-brand-name">OJT Attendance</span>
            <span class="sidebar-brand-sub">Monitoring System</span>
        </span>
        <button class="sidebar-toggle ms-auto" type="button" aria-label="Toggle sidebar" title="Collapse sidebar">
            <i class="bi bi-chevron-left"></i>
        </button>
    </a>
    <nav class="sidebar-nav" aria-label="Primary">
        <?php $renderNavLinks(); ?>
    </nav>
    <div class="sidebar-footer mt-auto">
        <?php $renderSidebarFooter(); ?>
    </div>
</aside>

<!-- Mobile topbar -->
<nav class="navbar app-topbar navbar-dark sticky-top shadow-sm d-lg-none">
    <div class="container-fluid">
        <a class="navbar-brand app-topbar-brand" href="<?php echo $dashboardUrl; ?>">
            <i class="bi bi-qr-code-scan me-2"></i>OJT Attendance
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar"
                aria-controls="mobileSidebar" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
    </div>
</nav>

<!-- Mobile offcanvas menu -->
<div class="offcanvas offcanvas-start app-offcanvas d-lg-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="mobileSidebarLabel">
            <i class="bi bi-qr-code-scan me-2"></i>OJT Attendance
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column">
        <nav class="sidebar-nav sidebar-nav-offcanvas" aria-label="Mobile">
            <?php $renderNavLinks(); ?>
        </nav>
        <div class="sidebar-footer sidebar-footer-offcanvas mt-auto">
            <?php $renderSidebarFooter(); ?>
        </div>
    </div>
</div>

<script>
// Notification bell (sidebar + mobile offcanvas instances)
(function () {
    var apiUrl = '<?php echo BASE_URL; ?>modules/api/notifications.php';
    var apiBase = '<?php echo BASE_URL; ?>';

    function setBadge(n) {
        document.querySelectorAll('.notif-badge').forEach(function (b) {
            b.textContent = n;
            b.classList.toggle('d-none', !(n > 0));
        });
    }
    function refreshCount() {
        fetch(apiUrl + '?action=unread_count', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.success) setBadge(d.unread || 0); })
            .catch(function () {});
    }
    function apiPost(payload) {
        return fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); });
    }
    function renderList(listEl, items) {
        listEl.textContent = '';
        if (!items.length) {
            var empty = document.createElement('div');
            empty.className = 'notif-empty';
            empty.textContent = 'No notifications yet.';
            listEl.appendChild(empty);
            return;
        }
        items.forEach(function (n) {
            var item = document.createElement('div');
            item.className = 'notif-item' + (n.is_read ? '' : ' unread');
            item.dataset.id = n.id;
            item.dataset.link = n.link || '';
            var title = document.createElement('div');
            title.className = 'notif-item-title';
            title.textContent = n.title;
            var msg = document.createElement('div');
            msg.className = 'notif-item-msg';
            msg.textContent = n.message;
            var time = document.createElement('div');
            time.className = 'notif-item-time';
            time.textContent = n.created_at;
            item.appendChild(title);
            item.appendChild(msg);
            item.appendChild(time);
            listEl.appendChild(item);
        });
    }
    function closeAllPanels() {
        document.querySelectorAll('.notif-panel').forEach(function (p) { p.classList.add('d-none'); });
        document.querySelectorAll('.notif-bell').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    }

    document.querySelectorAll('.notif-wrap').forEach(function (wrap) {
        var bell = wrap.querySelector('.notif-bell');
        var panel = wrap.querySelector('.notif-panel');
        var list = wrap.querySelector('.notif-list');
        var markAll = wrap.querySelector('.notif-mark-all');

        bell.addEventListener('click', function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            var opening = panel.classList.contains('d-none');
            closeAllPanels();
            if (opening) {
                panel.classList.remove('d-none');
                bell.setAttribute('aria-expanded', 'true');
                fetch(apiUrl + '?action=list&limit=8', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) { if (d.success) renderList(list, d.notifications || []); })
                    .catch(function () { list.textContent = ''; });
            }
        });

        panel.addEventListener('click', function (ev) {
            ev.stopPropagation();
            var item = ev.target.closest('.notif-item');
            if (item) {
                var link = item.dataset.link || '';
                var dest = link ? (link.indexOf('http') === 0 ? link : apiBase + link) : '';
                apiPost({ action: 'mark_read', id: parseInt(item.dataset.id, 10) })
                    .then(function () {
                        refreshCount();
                        if (dest) {
                            window.location.href = dest;
                        } else {
                            item.classList.remove('unread');
                        }
                    })
                    .catch(function () {});
            }
        });

        markAll.addEventListener('click', function (ev) {
            ev.stopPropagation();
            apiPost({ action: 'mark_all' })
                .then(function (d) {
                    if (d.success) {
                        list.querySelectorAll('.notif-item.unread').forEach(function (i) { i.classList.remove('unread'); });
                        setBadge(0);
                    }
                })
                .catch(function () {});
        });
    });

    document.addEventListener('click', closeAllPanels);
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') closeAllPanels(); });

    refreshCount();
    setInterval(refreshCount, 60000);
})();
</script>
