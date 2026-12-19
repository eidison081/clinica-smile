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

    // Modals: foco preso dentro do diálogo (Tab/Shift+Tab em ciclo),
    // Escape fecha só o modal do topo e o foco volta ao botão que abriu.
    const modalTriggers = new WeakMap();
    const modalStack = [];
    let bodyOverflowBeforeModal = '';
    const focusableIn = (modal) => Array.from(modal.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter((el) => el.offsetParent !== null || el === document.activeElement);

    document.querySelectorAll('.modal-backdrop').forEach((modal) => {
        if (!modal.hasAttribute('role')) modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        if (!modal.hasAttribute('aria-hidden')) modal.setAttribute('aria-hidden', 'true');
        // Nome acessível a partir do título do próprio modal.
        if (!modal.hasAttribute('aria-label') && !modal.hasAttribute('aria-labelledby')) {
            const heading = modal.querySelector('.modal-header h2, .modal-header h3, h2, h3');
            if (heading) {
                if (!heading.id) heading.id = (modal.id || 'modal') + '-title';
                modal.setAttribute('aria-labelledby', heading.id);
            }
        }
    });

    const openModal = (id) => {
        const modal = document.getElementById(id);
        if (!modal || modal.classList.contains('is-open')) return;
        modalTriggers.set(modal, document.activeElement);
        if (!modalStack.length) {
            bodyOverflowBeforeModal = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
        }
        modalStack.push(modal);
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        const first = modal.querySelector('select, input:not([type="hidden"]), textarea')
            || focusableIn(modal)[0];
        if (first) first.focus();
    };

    const closeModal = (modal) => {
        if (!modal || !modal.classList.contains('is-open')) return;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        const idx = modalStack.indexOf(modal);
        if (idx !== -1) modalStack.splice(idx, 1);
        if (!modalStack.length) document.body.style.overflow = bodyOverflowBeforeModal;
        const trigger = modalTriggers.get(modal);
        modalTriggers.delete(modal);
        if (trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
            trigger.focus();
        }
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
        const modal = modalStack[modalStack.length - 1];
        if (!modal) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            closeModal(modal);
            return;
        }
        if (e.key !== 'Tab') return;
        const focusable = focusableIn(modal);
        if (!focusable.length) {
            e.preventDefault();
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement;
        if (!modal.contains(active)) {
            e.preventDefault();
            (e.shiftKey ? last : first).focus();
        } else if (e.shiftKey && active === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && active === last) {
            e.preventDefault();
            first.focus();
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
            // Chave nova a cada abertura do modal: reenvio do mesmo
            // formulário não duplica; pagamento novo gera outra chave.
            const keyInput = document.getElementById('pay-idempotency-key');
            if (keyInput) {
                keyInput.value = (window.crypto && crypto.randomUUID)
                    ? crypto.randomUUID()
                    : 'pay-' + Date.now() + '-' + Math.random().toString(16).slice(2);
            }
            const submitBtn = form.querySelector('[type="submit"]');
            if (submitBtn) submitBtn.disabled = false;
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

    const paymentForm = document.getElementById('payment-form');
    if (paymentForm) {
        paymentForm.addEventListener('submit', () => {
            const b = paymentForm.querySelector('[type="submit"]');
            if (b) b.disabled = true;
        });
    }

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
    document.querySelectorAll('[data-close-alert]').forEach((btn) => {
        btn.addEventListener('click', () => { if (btn.parentElement) btn.parentElement.remove(); });
    });
    document.querySelectorAll('[data-print]').forEach((btn) => {
        btn.addEventListener('click', () => window.print());
    });
});
