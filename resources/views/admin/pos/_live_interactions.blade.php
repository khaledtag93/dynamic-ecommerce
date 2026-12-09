    const posLive = (() => {
        const root = document.querySelector('[data-pos-workspace]');
        if (!root || typeof fetch !== 'function') return null;
        const cartId = root.dataset.posCartId;
        const feedback = root.querySelector('[data-pos-feedback]');
        const reload = root.querySelector('[data-pos-reload]');
        const complete = root.querySelector('[data-pos-complete]');
        const queue = [];
        const drafts = new Map();
        let running = false, uncertain = false, hasItems = !complete.disabled;
        const snapshotUrl = @json(route('admin.pos.index'));
        const headers = {'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest'};
        const pendingMessage = @json(__('POS edits are pending. Please wait for the confirmed totals.'));
        const unknownMessage = @json(__('The cart state could not be confirmed. Reload before continuing. Do not repeat the last action until you review the cart.'));
        const skippedMessage = @json(__('Some pending edits were not sent. Review the cart and repeat only the missing actions.'));
        const show = (message, error = false) => {
            feedback.textContent = message;
            feedback.classList.toggle('text-danger', error);
            feedback.classList.toggle('text-success', !error);
        };
        const isBlocked = () => uncertain || running || queue.length > 0 || drafts.size > 0;
        const warnPending = () => show(uncertain ? unknownMessage : pendingMessage, true);
        const sync = () => {
            const busy = isBlocked();
            complete.disabled = busy || !hasItems;
            complete.setAttribute('aria-disabled', String(complete.disabled));
            root.querySelector('[data-pos-sale-region]').setAttribute('aria-busy', String(busy));
            root.querySelector('[data-pos-totals-region]').setAttribute('aria-busy', String(busy));
            reload.hidden = !uncertain;
        };
        const formFor = id => [...root.querySelectorAll('[data-pos-quantity]')].find(form => form.dataset.posQuantity === id);
        const clearDrafts = () => {
            for (const draft of drafts.values()) clearTimeout(draft.timer);
            drafts.clear();
        };
        const clearPending = () => {
            const skipped = queue.length > 0 || drafts.size > 0;
            queue.length = 0;
            clearDrafts();
            return skipped;
        };
        const lastDraft = id => {
            if (drafts.has(id)) return drafts.get(id).value;
            for (let i = queue.length - 1; i >= 0; i--) {
                if (queue[i].kind === 'quantity' && queue[i].id === id) return queue[i].value;
            }
            return null;
        };
        const applySnapshot = (payload, submittedAction = '') => {
            if (String(payload.cart_id) !== cartId || typeof payload.sale_html !== 'string' ||
                typeof payload.totals_html !== 'string' || typeof payload.has_items !== 'boolean' ||
                typeof payload.grand_total_display !== 'string' || !/^\d+\.\d{2}$/.test(String(payload.cash_default))) {
                throw new Error('Invalid POS snapshot');
            }
            const sale = root.querySelector('[data-pos-sale-region]');
            const totals = root.querySelector('[data-pos-totals-region]');
            const previousList = sale.querySelector('[data-pos-sale-list]');
            const listScroll = previousList?.scrollTop || 0;
            const focused = document.activeElement?.id;
            const dirtyFields = [];
            const openDetails = [];
            for (const region of [sale, totals]) {
                region.querySelectorAll('input:not([type="hidden"]):not([name="quantity"]), select, textarea').forEach(field => {
                    if (field.form?.action === submittedAction) return;
                    const initial = field.tagName === 'SELECT'
                        ? [...field.options].find(option => option.defaultSelected)?.value ?? field.options[0]?.value
                        : field.defaultValue;
                    if (field.value !== initial) dirtyFields.push({id:field.id, name:field.name, action:field.form?.action, value:field.value});
                });
                region.querySelectorAll('details[open]').forEach(details => {
                    const form = details.querySelector('form');
                    if (form) openDetails.push(form.action);
                });
            }
            // Keep only the two authoritative server-rendered regions; payment fields,
            // search and scanner input remain mounted for the whole sale.
            sale.innerHTML = payload.sale_html;
            totals.innerHTML = payload.totals_html;
            for (const field of dirtyFields) {
                const target = field.id ? document.getElementById(field.id) :
                    [...root.querySelectorAll('input,select,textarea')].find(el => el.name === field.name && el.form?.action === field.action);
                if (target && !target.readOnly && !target.disabled) target.value = field.value;
            }
            for (const region of [sale, totals]) {
                region.querySelectorAll('details').forEach(details => {
                    if (openDetails.includes(details.querySelector('form')?.action)) details.open = true;
                });
            }
            sale.querySelectorAll('[data-pos-quantity]').forEach(form => {
                const value = lastDraft(form.dataset.posQuantity);
                if (value !== null) form.elements.quantity.value = value;
            });
            const list = sale.querySelector('[data-pos-sale-list]');
            if (list) list.scrollTop = listScroll;
            root.querySelector('[data-pos-server-total]').textContent = payload.grand_total_display;
            if (cashInput && cashInput.value === cashInput.defaultValue) {
                cashInput.value = payload.cash_default;
                cashInput.defaultValue = payload.cash_default;
            }
            hasItems = payload.has_items;
            if (focused && document.activeElement === document.body) {
                document.getElementById(focused)?.focus({preventScroll:true});
            }
        };
        const reconcile = async () => {
            const response = await fetch(snapshotUrl, {credentials:'same-origin', cache:'no-store',
                headers:{...headers,'X-Pos-Snapshot':cartId}, redirect:'error'});
            if (!response.ok) throw new Error('Snapshot unavailable');
            applySnapshot(await response.json());
        };
        const failClosed = () => {
            clearPending();
            uncertain = true;
            show(unknownMessage, true);
        };
        const drain = async () => {
            if (running || uncertain || queue.length === 0) return;
            running = true;
            sync();
            try {
                while (queue.length && !uncertain) {
                    const job = queue.shift();
                    let action = job.action, body = job.body;
                    if (job.kind === 'quantity') {
                        const form = formFor(job.id);
                        if (!form) {
                            const skipped = clearPending();
                            show(skippedMessage, true);
                            break;
                        }
                        const expected = form.elements.expected_quantity.value;
                        if (job.value === expected) continue;
                        action = form.action;
                        body = new FormData(form);
                        body.set('expected_quantity', expected);
                        body.set('quantity', job.value);
                    }
                    show(@json(__('Updating sale…')));
                    const response = await fetch(action, {
                        method:'POST', credentials:'same-origin', redirect:'error', cache:'no-store',
                        headers:{...headers,'X-Pos-Live':'1'}, body,
                    });
                    const payload = await response.json();
                    if (response.status === 422) {
                        const skipped = clearPending();
                        await reconcile();
                        const message = Object.values(payload.errors || {}).flat()[0] || payload.message || @json(__('Unable to update the cart right now.'));
                        show(message + (skipped ? ' ' + skippedMessage : ''), true);
                        break;
                    }
                    if (!response.ok) throw new Error('Unconfirmed mutation');
                    applySnapshot(payload, action);
                    show(payload.message || @json(__('Sale updated.')));
                }
            } catch (error) {
                failClosed();
            } finally {
                running = false;
                sync();
                if (queue.length && !uncertain) drain();
            }
        };
        const flushQuantity = (id, start = true) => {
            const draft = drafts.get(id);
            if (!draft) return;
            clearTimeout(draft.timer);
            drafts.delete(id);
            const form = formFor(id);
            const raw = draft.value.trim();
            if (!form || !/^\d+$/.test(raw) || Number(raw) < 1 || Number(raw) > 9999 ||
                Number(raw) > Number(form.elements.quantity.max)) {
                if (form) form.elements.quantity.value = lastDraft(id) ?? form.elements.expected_quantity.value;
                show(@json(__('Enter a valid whole quantity.')), true);
            } else {
                queue.push({kind:'quantity', id, value:String(Number(raw))});
            }
            sync();
            if (start) drain();
        };
        const flushAll = () => {
            for (const id of [...drafts.keys()]) flushQuantity(id, false);
        };
        const stage = (form, immediate = false) => {
            if (uncertain) { warnPending(); return; }
            const id = form.dataset.posQuantity;
            const previous = drafts.get(id);
            if (previous) clearTimeout(previous.timer);
            const value = form.elements.quantity.value;
            drafts.set(id, {value, timer:null});
            if (immediate) flushQuantity(id);
            else {
                drafts.get(id).timer = setTimeout(() => flushQuantity(id), 250);
                sync();
            }
        };
        const enqueueForm = form => {
            if (uncertain) { warnPending(); return; }
            flushAll();
            queue.push({kind:'routine', action:form.action, body:new FormData(form)});
            sync();
            drain();
        };
        root.addEventListener('input', event => {
            const form = event.target.closest('[data-pos-quantity]');
            if (form && event.target.name === 'quantity') stage(form);
        });
        root.addEventListener('change', event => {
            const form = event.target.closest('[data-pos-quantity]');
            if (form && event.target.name === 'quantity') stage(form, true);
        });
        root.addEventListener('click', event => {
            const button = event.target.closest('[data-pos-step]');
            if (!button) return;
            event.preventDefault();
            if (uncertain) { warnPending(); return; }
            const form = button.closest('[data-pos-quantity]');
            const input = form.elements.quantity;
            const next = Number(input.value || form.elements.expected_quantity.value) + Number(button.dataset.posStep);
            if (next < 1 || next > Math.min(9999, Number(input.max))) return;
            input.value = String(next);
            stage(form);
        });
        root.addEventListener('invalid', event => {
            const target = event.target;
            const form = target.closest('[data-pos-scan-form], [data-pos-quantity]');
            if (!form) return;
            event.preventDefault();
            show(form.matches('[data-pos-scan-form]') ? @json(__('Enter a barcode.')) : @json(__('Enter a valid whole quantity.')), true);
            target.focus({preventScroll:true});
        }, true);
        root.addEventListener('submit', event => {
            const form = event.target;
            if (form.matches('[data-pos-scan-form], [data-pos-quantity], [data-pos-routine]')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (uncertain) { warnPending(); return; }
                if (form.matches('[data-pos-quantity]')) { stage(form, true); return; }
                if (form.matches('[data-pos-scan-form]') && !barcodeInput.value.trim()) {
                    show(@json(__('Enter a barcode.')), true);
                    barcodeInput.focus({preventScroll:true});
                    return;
                }
                enqueueForm(form);
                if (form.matches('[data-pos-scan-form]')) {
                    barcodeInput.value = '';
                    barcodeInput.focus({preventScroll:true});
                }
            } else if (isBlocked()) {
                event.preventDefault();
                event.stopImmediatePropagation();
                warnPending();
            }
        }, true);
        window.addEventListener('beforeunload', event => {
            if (!uncertain && isBlocked()) { event.preventDefault(); event.returnValue = ''; }
        });
        root.classList.add('pos-live-ready');
        sync();
        return {enqueueForm, isBlocked, warnPending};
    })();
