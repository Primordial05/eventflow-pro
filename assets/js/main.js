document.addEventListener('DOMContentLoaded', () => {

    // 1. Flash message auto-dismiss
    setTimeout(() => {
        document.querySelectorAll('.alert-success, .alert-error').forEach(alert => {
            alert.style.transition = 'opacity 0.5s ease-out';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        });
    }, 4000);

    // 2. Confirm dialogs
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', (e) => {
            if (!confirm(el.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });

    // 3. Grid/list view toggle
    const container = document.querySelector('.events-container');
    const toggleBtn = document.querySelector('.view-toggle');
    if (container) {
        let view = localStorage.getItem('eventflow_view') || 'grid-view';
        container.classList.add(view);

        if (toggleBtn) {
            toggleBtn.addEventListener('click', () => {
                if (container.classList.contains('grid-view')) {
                    container.classList.replace('grid-view', 'list-view');
                    localStorage.setItem('eventflow_view', 'list-view');
                } else if (container.classList.contains('list-view')) {
                    container.classList.replace('list-view', 'grid-view');
                    localStorage.setItem('eventflow_view', 'grid-view');
                } else {
                    container.classList.add('grid-view');
                    localStorage.setItem('eventflow_view', 'grid-view');
                }
            });
        }
    }

    // 4. Attendance toggle handler
    document.querySelectorAll('input[type="checkbox"][data-registration-id]').forEach(checkbox => {
        checkbox.addEventListener('change', async () => {
            const regId = checkbox.dataset.registrationId;
            const attended = checkbox.checked ? 1 : 0;
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

            try {
                const response = await fetch('api/attendance.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ registration_id: regId, attended: attended, csrf_token: csrfToken })
                });
                
                const data = await response.json().catch(() => null);
                
                if (!response.ok || !data || data.error) {
                    throw new Error((data && data.error) || 'Failed to update attendance');
                }
            } catch (err) {
                checkbox.checked = !attended;
                alert(err.message);
            }
        });
    });

    // 5. Image upload preview
    document.querySelectorAll('input[type="file"][data-preview-target]').forEach(input => {
        input.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const targetSelector = this.dataset.previewTarget;
                const target = document.querySelector(targetSelector);
                if (target) {
                    const reader = new FileReader();
                    reader.onload = (e) => {
                        if (target.tagName.toLowerCase() === 'img') {
                            target.src = e.target.result;
                        } else {
                            target.style.backgroundImage = `url(${e.target.result})`;
                        }
                    };
                    reader.readAsDataURL(this.files[0]);
                }
            }
        });
    });

    // 6. Slug auto-generator
    const titleInput = document.getElementById('event-title');
    const slugInput = document.getElementById('event-slug');
    if (titleInput && slugInput) {
        let isEdited = false;
        
        slugInput.addEventListener('input', () => {
            isEdited = true;
        });

        titleInput.addEventListener('input', () => {
            if (!isEdited) {
                slugInput.value = titleInput.value
                    .toLowerCase()
                    .trim()
                    .replace(/[^a-z0-9\s-]/g, '')
                    .replace(/[\s-]+/g, '-')
                    .replace(/^-+|-+$/g, '');
            }
        });
    }

    // 7. Password strength meter
    const passInput = document.getElementById('new-password');
    const stBar = document.getElementById('strength-bar');
    const stLabel = document.getElementById('strength-label');
    
    if (passInput && stBar && stLabel) {
        passInput.addEventListener('input', () => {
            const val = passInput.value;
            let score = 0;
            if (val.length > 0) score++;
            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;

            let color = '';
            let text = '';
            
            if (score === 0) {
                stBar.style.width = '0%';
                stLabel.textContent = '';
                return;
            } else if (score <= 2) {
                color = '#dc3545';
                text = 'Weak';
            } else if (score === 3) {
                color = '#ffc107';
                text = 'Fair';
            } else if (score === 4) {
                color = '#0dcaf0';
                text = 'Good';
            } else {
                color = '#198754';
                text = 'Strong';
            }

            stBar.style.width = (score * 20) + '%';
            stBar.style.backgroundColor = color;
            stLabel.textContent = text;
            stLabel.style.color = color;
        });
    }

    // 8. Modal open/close
    document.querySelectorAll('.open-modal[data-modal]').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const modalId = btn.dataset.modal;
            const modal = document.getElementById(modalId) || document.querySelector(`.${modalId}`);
            if (modal) {
                modal.classList.add('show');
                modal.style.display = 'block';
            }
        });
    });

    document.querySelectorAll('.close-modal, .modal-overlay').forEach(el => {
        el.addEventListener('click', (e) => {
            if (el.classList.contains('modal-overlay') && e.target !== el) return;
            
            e.preventDefault();
            const modal = el.closest('.modal') || el.closest('.modal-overlay');
            if (modal) {
                modal.classList.remove('show');
                modal.style.display = 'none';
            }
        });
    });
});
