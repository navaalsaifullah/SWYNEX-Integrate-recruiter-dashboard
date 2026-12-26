(function () {
    'use strict';

    const csrf = document.body.dataset.csrf || '';
    const toast = document.getElementById('toast');

    function showToast(msg, type) {
        if (!toast) return;
        toast.textContent = msg;
        toast.className = 'toast' + (type ? ' ' + type : '');
        toast.hidden = false;
        window.clearTimeout(showToast._t);
        showToast._t = window.setTimeout(() => { toast.hidden = true; }, 4000);
    }

    async function sendStatusUpdate(appId, toState, actorRole, reason, feedbackEl) {
        try {
            const res = await fetch('api.php?action=review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    application_id: appId,
                    to_state: toState,
                    actor_role: actorRole,
                    reason: reason
                })
            });
            const data = await res.json();
            if (feedbackEl) {
                feedbackEl.hidden = false;
                feedbackEl.className = 'alert ' + (data.ok ? 'alert-ok' : 'alert-error');
                feedbackEl.textContent = `${data.ok ? 'Saved' : 'Blocked'} (${data.code}): ${data.message}`;
            }
            showToast(data.message || (data.ok ? 'Status updated' : 'Move blocked'), data.ok ? 'ok' : 'err');
            if (data.ok) {
                window.setTimeout(() => window.location.reload(), 700);
            } else if (feedbackEl) {
                window.setTimeout(() => window.location.reload(), 1400);
            }
        } catch (err) {
            showToast(err.message || 'Request failed', 'err');
        }
    }

    // One-click allowed action buttons on review.php
    const feedback = document.getElementById('review-feedback');
    const roleSelect = document.getElementById('actor_role');
    const reasonInput = document.getElementById('review_reason');

    document.querySelectorAll('[data-quick-state]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const appId = btn.dataset.appId;
            const toState = btn.dataset.quickState;
            const requiresReason = btn.dataset.requiresReason === '1';
            const actorRole = roleSelect ? roleSelect.value : 'recruiter';
            const reason = reasonInput ? reasonInput.value.trim() : '';

            if (requiresReason && reason === '') {
                if (feedback) {
                    feedback.hidden = false;
                    feedback.className = 'alert alert-error';
                    feedback.textContent = 'Please enter a reason note before submitting this move.';
                }
                if (reasonInput) reasonInput.focus();
                showToast('A reason is required for this move.', 'err');
                return;
            }

            btn.disabled = true;
            sendStatusUpdate(appId, toState, actorRole, reason, feedback);
        });
    });

    // Custom move form (lets reviewers test invalid jumps, viewer blocks, etc.)
    const customForm = document.getElementById('custom-review-form');
    if (customForm) {
        customForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const appId = customForm.dataset.appId;
            const toState = customForm.elements.to_state.value;
            const actorRole = roleSelect ? roleSelect.value : customForm.elements.actor_role.value;
            const reason = reasonInput ? reasonInput.value.trim() : '';
            sendStatusUpdate(appId, toState, actorRole, reason, feedback);
        });
    }

    // Auto-submit dropdown filters on dashboard
    const filterForm = document.getElementById('filter-form');
    if (filterForm) {
        filterForm.querySelectorAll('select').forEach((sel) => {
            sel.addEventListener('change', () => filterForm.submit());
        });
    }
})();
