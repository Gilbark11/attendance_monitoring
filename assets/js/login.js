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
    
    // Form validation
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function(e) {
            const studentId = document.getElementById('student_id');
            const password = document.getElementById('password');
            let valid = true;
            
            if (!studentId.value.trim()) {
                studentId.classList.add('is-invalid');
                valid = false;
            } else {
                studentId.classList.remove('is-invalid');
            }
            
            if (!password.value) {
                password.classList.add('is-invalid');
                valid = false;
            } else {
                password.classList.remove('is-invalid');
            }
            
            if (!valid) {
                e.preventDefault();
            }
        });
    }
    
    // Auto-focus student_id field
    const studentIdField = document.getElementById('student_id');
    if (studentIdField) {
        studentIdField.focus();
    }
    
    // Check for logout message
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('logout') === '1') {
        APP.toast('You have been logged out successfully.', 'success');
    }
});