<?php
/**
 * Footer
 * OJT Attendance Monitoring System
 */
?>
<footer class="footer mt-auto py-3 border-top">
    <div class="container">
        <div class="row">
            <div class="col-md-6 text-center text-md-start">
                <small class="text-muted">
                    &copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?> v<?php echo APP_VERSION; ?>
                </small>
            </div>
            <div class="col-md-6 text-center text-md-end">
                <small class="text-muted">
                    Developed for OJT Attendance Monitoring
                </small>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Global utility functions
window.APP = {
    baseUrl: '<?php echo BASE_URL; ?>',
    assetsUrl: '<?php echo ASSETS_URL; ?>',
    
    // Show toast notification
    toast: function(message, type = 'info') {
        const toastContainer = document.getElementById('toast-container') || this.createToastContainer();
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type} border-0`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${message}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast, { delay: 3000 });
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
    },
    
    createToastContainer: function() {
        const container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        container.style.zIndex = '1055';
        document.body.appendChild(container);
        return container;
    },
    
    // Confirm dialog
    confirm: function(message, callback) {
        if (confirm(message)) {
            callback();
        }
    },
    
    // AJAX helper
    ajax: function(url, options = {}) {
        const defaults = {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            credentials: 'same-origin'
        };
        
        const config = { ...defaults, ...options };
        if (config.data && typeof config.data === 'object') {
            config.body = JSON.stringify(config.data);
        }
        
        return fetch(url, config)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .catch(error => {
                console.error('AJAX Error:', error);
                this.toast('An error occurred. Please try again.', 'danger');
                throw error;
            });
    },
    
    // Format date
    formatDate: function(dateString, options = {}) {
        const defaultOptions = { year: 'numeric', month: 'short', day: 'numeric' };
        return new Date(dateString).toLocaleDateString('en-US', { ...defaultOptions, ...options });
    },
    
    // Format time
    formatTime: function(dateString) {
        return new Date(dateString).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
    },
    
    // Format duration
    formatDuration: function(hours) {
        const h = Math.floor(hours);
        const m = Math.round((hours - h) * 60);
        return `${h}h ${m.toString().padStart(2, '0')}m`;
    }
};

// Initialize tooltips, popovers, and auto-dismiss alerts
document.addEventListener('DOMContentLoaded', function() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function(popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
    
    document.querySelectorAll('.alert-dismissible:not(.alert-permanent)').forEach(alert => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            bsAlert.close();
        }, 5000);
    });
    
    // Theme switching - using event delegation
    function applyTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem('theme', theme);
        
        // Update active state
        document.querySelectorAll('.theme-option').forEach(opt => {
            opt.classList.toggle('active', opt.dataset.theme === theme);
        });
    }
    
    // Load saved theme on page load (fall back to Indigo for removed presets)
    const allowedThemes = ['indigo', 'emerald', 'dark'];
    const savedThemeRaw = localStorage.getItem('theme');
    const savedTheme = allowedThemes.includes(savedThemeRaw) ? savedThemeRaw : 'indigo';
    applyTheme(savedTheme);
    
    // Event delegation for theme options
    document.addEventListener('click', function(e) {
        const option = e.target.closest('.theme-option');
        if (option) {
            e.preventDefault();
            const theme = option.dataset.theme;
            if (theme) {
                applyTheme(theme);
            }
        }
    });
    
    // Sidebar toggle
    const sidebar = document.getElementById('appSidebar');
    const sidebarToggle = document.querySelector('.sidebar-toggle');
    
    function applySidebarState(collapsed) {
        if (!sidebar) return;
        if (collapsed) {
            sidebar.classList.add('collapsed');
            document.body.classList.add('sidebar-collapsed');
            if (sidebarToggle) sidebarToggle.setAttribute('aria-label', 'Expand sidebar');
            if (sidebarToggle) sidebarToggle.title = 'Expand sidebar';
        } else {
            sidebar.classList.remove('collapsed');
            document.body.classList.remove('sidebar-collapsed');
            if (sidebarToggle) sidebarToggle.setAttribute('aria-label', 'Collapse sidebar');
            if (sidebarToggle) sidebarToggle.title = 'Collapse sidebar';
        }
        localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0');
    }
    
    // Load saved sidebar state
    const savedSidebarState = localStorage.getItem('sidebarCollapsed');
    if (savedSidebarState !== null) {
        applySidebarState(savedSidebarState === '1');
    }
    
    // Toggle handler
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const isCollapsed = sidebar.classList.contains('collapsed');
            applySidebarState(!isCollapsed);
        });
    }
    
    // Handle window resize for responsive behavior
    window.addEventListener('resize', function() {
        if (window.innerWidth < 992) {
            // On mobile, sidebar is offcanvas, not collapsed
            if (sidebar) sidebar.classList.remove('collapsed');
            document.body.classList.remove('sidebar-collapsed');
        } else {
            // Restore desktop state
            const savedState = localStorage.getItem('sidebarCollapsed');
            if (savedState !== null) {
                applySidebarState(savedState === '1');
            }
        }
    });
});
</script>

</body>
</html>