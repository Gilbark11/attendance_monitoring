/**
 * Login Page JavaScript
 * OJT Attendance Monitoring System
 */

document.addEventListener('DOMContentLoaded', function() {
    // Toggle password visibility
    document.querySelectorAll('.toggle-password').forEach(button => {
        button.addEventListener('click', function() {
            const targetId = this.dataset.target;
            const input = document.getElementById(targetId);
            const icon = this.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        });
    });
    
    // Form validation + submit loading state
    const form = document.getElementById('loginForm');
    if (form) {
        const studentId = document.getElementById('student_id');
        const password = document.getElementById('password');
        const submitBtn = document.getElementById('loginSubmitBtn');
        
        [studentId, password].forEach(field => {
            field.addEventListener('input', () => field.classList.remove('is-invalid'));
        });
        
        form.addEventListener('submit', function(e) {
            let valid = true;
            
            if (!studentId.value.trim()) {
                studentId.classList.add('is-invalid');
                valid = false;
            }
            if (!password.value) {
                password.classList.add('is-invalid');
                valid = false;
            }
            
            if (!valid) {
                e.preventDefault();
                if (window.gsap && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    gsap.fromTo('.login-card-wrap .card-body',
                        { x: 0 }, { x: 8, duration: 0.05, repeat: 5, yoyo: true, clearProps: 'x' });
                }
                return;
            }
            
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Signing in...';
            }
        });
    }
    
    // Auto-focus student_id field (without scrolling the hero panel away)
    const studentIdField = document.getElementById('student_id');
    if (studentIdField) {
        try { studentIdField.focus({ preventScroll: true }); }
        catch (e) { studentIdField.focus(); }
    }
    
    // Logout success message (local Bootstrap toast)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('logout') === '1') {
        showLoginToast('You have been logged out successfully.', 'success');
    }
    
    initLoginAnimations();
});

function showLoginToast(message, type = 'info') {
    const container = document.getElementById('loginToastContainer');
    if (!container || !window.bootstrap) return;
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type} border-0`;
    toast.setAttribute('role', 'alert');
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>`;
    container.appendChild(toast);
    new bootstrap.Toast(toast, { delay: 4000 }).show();
}

function initLoginAnimations() {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || !window.gsap) {
        // No animation: make sure counters show their final values
        document.querySelectorAll('.counter').forEach(el => {
            el.textContent = el.dataset.count || el.textContent;
        });
        return;
    }

    const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });

    // Hero elements cascade in
    tl.from('.login-hero', { x: -40, autoAlpha: 0, duration: 0.7 })
      .from('.hero-brand', { y: 18, autoAlpha: 0, duration: 0.5 }, '-=0.35')
      .from('.hero-title', { y: 26, autoAlpha: 0, duration: 0.6 }, '-=0.3')
      .from('.hero-sub', { y: 20, autoAlpha: 0, duration: 0.5 }, '-=0.4')
      .from('.hero-features li', { y: 22, autoAlpha: 0, duration: 0.45, stagger: 0.09 }, '-=0.3')
      .from('.hero-steps', { y: 16, autoAlpha: 0, duration: 0.45 }, '-=0.25')
      .from('.hero-stat', { y: 18, autoAlpha: 0, duration: 0.45, stagger: 0.08 }, '-=0.25');

    // Login card pops in from the right
    gsap.from('.login-card-wrap', { x: 44, autoAlpha: 0, duration: 0.75, delay: 0.25, ease: 'power3.out' });
    gsap.from('.login-icon', { scale: 0, rotation: -30, duration: 0.6, delay: 0.65, ease: 'back.out(1.8)' });

    // Gentle floating loops for decorative orbs + brand icon
    gsap.utils.toArray('.login-orb').forEach((orb, i) => {
        gsap.to(orb, {
            y: i % 2 === 0 ? -22 : 18,
            x: i === 1 ? 14 : -10,
            duration: 3.2 + i * 0.7,
            repeat: -1,
            yoyo: true,
            ease: 'sine.inOut'
        });
    });
    gsap.to('.hero-brand-icon', { y: -4, duration: 1.8, repeat: -1, yoyo: true, ease: 'sine.inOut' });

    // Animated counters (HTML already contains final values as fallback)
    document.querySelectorAll('.counter').forEach(el => {
        const target = parseInt(el.dataset.count || '0', 10);
        const obj = { val: 0 };
        el.textContent = '0';
        gsap.fromTo(obj, { val: 0 }, {
            val: target,
            duration: 1.6,
            delay: 0.5,
            ease: 'power2.out',
            onUpdate: () => { el.textContent = Math.round(obj.val); },
            onComplete: () => { el.textContent = target; }
        });
    });

    // Shake the card when the server rejected the login
    const errorAlert = document.querySelector('.login-alert-error');
    if (errorAlert) {
        gsap.fromTo('.login-card-wrap .card',
            { x: 0 },
            { keyframes: [{ x: -10 }, { x: 9 }, { x: -6 }, { x: 4 }, { x: 0 }], duration: 0.45, delay: 0.4, ease: 'power1.out' });
        gsap.from(errorAlert, { y: -12, autoAlpha: 0, duration: 0.4, delay: 0.45, ease: 'power2.out' });
    }
}
