(() => {
    'use strict';

    let feedbackTimer = null;
    let feedbackHideTimer = null;

    function feedbackNode() {
        return document.querySelector('[data-live-cart-feedback]');
    }

    function hideFeedback() {
        const node = feedbackNode();
        if (!node || node.classList.contains('d-none') || node.classList.contains('is-leaving')) return;

        clearTimeout(feedbackTimer);
        clearTimeout(feedbackHideTimer);
        node.classList.add('is-leaving');
        feedbackHideTimer = window.setTimeout(() => node.classList.add('d-none'), 180);
    }

    function showFeedback(message, isError) {
        const node = feedbackNode();
        if (!node) return;

        clearTimeout(feedbackTimer);
        clearTimeout(feedbackHideTimer);
        const messageNode = node.querySelector('[data-live-cart-feedback-message]');
        const icon = node.querySelector('[data-live-cart-feedback-icon]');
        if (messageNode) messageNode.textContent = message || node.dataset.error || '';
        node.classList.toggle('lc-flash-toast--success', !isError);
        node.classList.toggle('lc-flash-toast--danger', Boolean(isError));
        if (icon) icon.className = isError ? 'bi bi-exclamation-circle-fill' : 'bi bi-check-circle-fill';
        node.classList.remove('d-none', 'is-leaving');

        node.querySelector('[data-live-cart-feedback-close]')?.addEventListener('click', hideFeedback, { once: true });
        feedbackTimer = window.setTimeout(hideFeedback, 4200);
    }

    function updateCartCount(count) {
        document.querySelectorAll('[data-layout-cart-count]').forEach((node) => {
            node.textContent = String(count ?? 0);
        });
    }

    function restoreButton(button) {
        if (!button) return;
        button.disabled = false;
        button.removeAttribute('aria-disabled');

        if (button.dataset.liveCartOriginalHtml !== undefined) {
            button.innerHTML = button.dataset.liveCartOriginalHtml;
            delete button.dataset.liveCartOriginalHtml;
        }
    }

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-live-cart-add]');
        if (!form || !window.fetch) return;

        const submitter = event.submitter || form.querySelector('button[type="submit"]');
        if (submitter?.name === 'redirect_to' && submitter.value === 'checkout') {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (form.dataset.liveCartPending === '1') return;
        form.dataset.liveCartPending = '1';
        form.setAttribute('aria-busy', 'true');
        form.classList.add('lc-loading');

        if (submitter) {
            submitter.dataset.liveCartOriginalHtml = submitter.innerHTML;
            const loadingText = submitter.dataset.loadingText;
            if (loadingText) {
                submitter.innerHTML = '<span class="lc-loading-spinner" aria-hidden="true"></span>' + loadingText;
            }
            submitter.disabled = true;
            submitter.setAttribute('aria-disabled', 'true');
        }

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Cart-Add-Live': '1',
                },
                body: new FormData(form),
            });

            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                const errors = payload.errors || {};
                const firstError = Object.values(errors).flat()[0];
                throw new Error(firstError || payload.message || feedbackNode()?.dataset.error || 'Unable to update cart.');
            }

            // A 200 response may be HTML (for example, after a redirect) or an
            // unrelated JSON page. Require proof of the server-confirmed cart state.
            const itemsCount = payload.cart?.items_count;
            if (!Number.isSafeInteger(itemsCount) || itemsCount < 0) {
                throw new Error(feedbackNode()?.dataset.error || 'Unable to update cart.');
            }

            updateCartCount(itemsCount);
            showFeedback(payload.message || '', false);

            document.dispatchEvent(new CustomEvent('storefront:cart-updated', {
                detail: payload,
            }));
        } catch (error) {
            showFeedback(error.message || feedbackNode()?.dataset.error || 'Unable to update cart.', true);
        } finally {
            restoreButton(submitter);
            form.removeAttribute('aria-busy');
            form.classList.remove('lc-loading');
            delete form.dataset.liveCartPending;
        }
    }, true);
})();
