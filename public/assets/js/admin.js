document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('admin-sidebar');
    const sidebarToggle = document.getElementById('sidebar-toggle');
    if (sidebar && sidebarToggle) {
        sidebarToggle.setAttribute('aria-expanded', 'false');
        sidebarToggle.addEventListener('click', () => {
            const open = sidebar.classList.toggle('is-open');
            sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Grade semanal: em telas estreitas, começa mostrando o dia de hoje.
    const weekScroll = document.querySelector('.week-scroll');
    const todayHead = document.querySelector('.week-day-head.is-today');
    if (weekScroll && todayHead && weekScroll.scrollWidth > weekScroll.clientWidth) {
        weekScroll.scrollLeft = Math.max(0, todayHead.offsetLeft - 70);
    }

    document.querySelectorAll('[data-auto-dismiss]').forEach((el) => {
        const ms = parseInt(el.getAttribute('data-auto-dismiss') || '5000', 10);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transition = 'opacity 0.4s ease';
            setTimeout(() => el.remove(), 400);
        }, ms);
    });

    // Modals
    let lastModalTrigger = null;
    const openModal = (id) => {
        const modal = document.getElementById(id);
        if (!modal) return;
        lastModalTrigger = document.activeElement;
        modal.classList.add('is-open');
        const first = modal.querySelector('select, input, textarea, button');
        if (first) first.focus();
    };

    const closeModal = (modal) => {
        if (!modal || !modal.classList.contains('is-open')) return;
        modal.classList.remove('is-open');
        if (lastModalTrigger && document.contains(lastModalTrigger)) lastModalTrigger.focus();
        lastModalTrigger = null;
    };

    document.querySelectorAll('[data-modal-open]').forEach((btn) => {
        btn.addEventListener('click', () => {
            openModal(btn.getAttribute('data-modal-open'));
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
        btn.addEventListener('click', () => {
            closeModal(btn.closest('.modal-backdrop'));
        });
    });

    document.querySelectorAll('.modal-backdrop').forEach((backdrop) => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) closeModal(backdrop);
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop.is-open').forEach(closeModal);
        }
    });

    // Confirm destructive actions
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const msg = form.getAttribute('data-confirm') || 'Confirma esta operação?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // Prefill Reschedule Modal
    document.querySelectorAll('[data-reschedule]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const form = document.getElementById('reschedule-form');
            const info = document.getElementById('reschedule-info');
            if (!form) return;
            form.action = btn.getAttribute('data-action');
            document.getElementById('reschedule-date').value = btn.getAttribute('data-date') || '';
            document.getElementById('reschedule-time').value = btn.getAttribute('data-time') || '';
            const profSel = document.getElementById('reschedule-prof');
            if (profSel) profSel.value = btn.getAttribute('data-prof') || '';
            if (info) info.textContent = btn.getAttribute('data-label') || '';
            openModal('modal-reschedule');
        });
    });

    // Prefill Payment Modal
    document.querySelectorAll('[data-pay-contract]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const form = document.getElementById('payment-form');
            if (!form) return;
            form.action = btn.getAttribute('data-action');
            document.getElementById('pay-contract-title').textContent = btn.getAttribute('data-title') || '';
            document.getElementById('pay-contract-balance').textContent = btn.getAttribute('data-balance-label') || '';
            const amountInput = document.getElementById('pay-amount');
            if (amountInput) {
                amountInput.value = btn.getAttribute('data-balance') || '';
                amountInput.max = btn.getAttribute('data-balance') || '';
            }
            openModal('modal-payment');
        });
    });

    // Prefill Patient Edit Modal
    document.querySelectorAll('[data-edit-patient]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const form = document.getElementById('edit-patient-form');
            if (!form) return;
            form.action = btn.getAttribute('data-action');
            document.getElementById('edit-pat-name').value = btn.getAttribute('data-name') || '';
            document.getElementById('edit-pat-birth').value = btn.getAttribute('data-birth') || '';
            document.getElementById('edit-pat-phone').value = btn.getAttribute('data-phone') || '';
            document.getElementById('edit-pat-email').value = btn.getAttribute('data-email') || '';
            document.getElementById('edit-pat-notes').value = btn.getAttribute('data-notes') || '';
            document.getElementById('edit-pat-status').value = btn.getAttribute('data-status') || 'active';
            openModal('modal-edit-patient');
        });
    });

    // Prefill Procedure Edit Modal
    document.querySelectorAll('[data-edit-procedure]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const form = document.getElementById('edit-procedure-form');
            if (!form) return;
            form.action = btn.getAttribute('data-action');
            document.getElementById('edit-proc-name').value = btn.getAttribute('data-name') || '';
            document.getElementById('edit-proc-cat').value = btn.getAttribute('data-cat') || '';
            document.getElementById('edit-proc-spec').value = btn.getAttribute('data-spec') || '';
            document.getElementById('edit-proc-price').value = btn.getAttribute('data-price') || '';
            document.getElementById('edit-proc-dur').value = btn.getAttribute('data-dur') || '';
            document.getElementById('edit-proc-short').value = btn.getAttribute('data-short') || '';
            document.getElementById('edit-proc-desc').value = btn.getAttribute('data-desc') || '';
            document.getElementById('edit-proc-status').value = btn.getAttribute('data-status') || 'active';
            document.getElementById('edit-proc-featured').checked = btn.getAttribute('data-featured') === '1';
            openModal('modal-edit-procedure');
        });
    });

    // Prefill Professional Edit Modal
    document.querySelectorAll('[data-edit-prof]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const form = document.getElementById('edit-prof-form');
            if (!form) return;
            form.action = btn.getAttribute('data-action');
            document.getElementById('edit-prof-name').value = btn.getAttribute('data-name') || '';
            document.getElementById('edit-prof-title').value = btn.getAttribute('data-title') || '';
            document.getElementById('edit-prof-spec').value = btn.getAttribute('data-spec') || '';
            document.getElementById('edit-prof-cro').value = btn.getAttribute('data-cro') || '';
            document.getElementById('edit-prof-phone').value = btn.getAttribute('data-phone') || '';
            document.getElementById('edit-prof-email').value = btn.getAttribute('data-email') || '';
            document.getElementById('edit-prof-wstart').value = btn.getAttribute('data-wstart') || '08:30';
            document.getElementById('edit-prof-wend').value = btn.getAttribute('data-wend') || '18:30';
            document.getElementById('edit-prof-lstart').value = btn.getAttribute('data-lstart') || '';
            document.getElementById('edit-prof-lend').value = btn.getAttribute('data-lend') || '';
            document.getElementById('edit-prof-color').value = btn.getAttribute('data-color') || '#D6C09A';
            document.getElementById('edit-prof-bio').value = btn.getAttribute('data-bio') || '';
            document.getElementById('edit-prof-status').value = btn.getAttribute('data-status') || 'active';

            const days = JSON.parse(btn.getAttribute('data-wdays') || '[1,2,3,4,5]');
            form.querySelectorAll('input[name="work_days[]"]').forEach((cb) => {
                cb.checked = days.includes(parseInt(cb.value, 10));
            });

            openModal('modal-edit-prof');
        });
    });
});
