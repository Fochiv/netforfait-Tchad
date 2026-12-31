(() => {
    const filterButtons = [...document.querySelectorAll('[data-filter]')];
    const planCards = [...document.querySelectorAll('.plan-card[data-operator]')];

    function filterPlans(operator) {
        planCards.forEach((card) => {
            card.hidden = operator !== 'tous' && card.dataset.operator !== operator;
        });
        filterButtons.forEach((button) => button.classList.toggle('active', button.dataset.filter === operator));
    }

    filterButtons.forEach((button) => button.addEventListener('click', () => filterPlans(button.dataset.filter)));
    document.querySelectorAll('[data-operator-link]').forEach((link) => {
        link.addEventListener('click', () => {
            const operator = link.dataset.operatorLink;
            filterPlans(operator);
            try {
                sessionStorage.setItem('gooddeal-operator', operator);
            } catch {
                // Filtering remains functional if browser storage is disabled.
            }
        });
    });
    let savedOperator = null;
    try {
        savedOperator = sessionStorage.getItem('gooddeal-operator');
    } catch {
        // The page still works without browser storage.
    }
    if (savedOperator && ['airtel', 'moov'].includes(savedOperator)) filterPlans(savedOperator);

    const modalElement = document.getElementById('purchaseModal');
    const purchaseForm = document.getElementById('purchaseForm');
    if (modalElement && purchaseForm && window.bootstrap) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
        const packageId = document.getElementById('packageId');
        const summary = document.getElementById('selectedPlanSummary');
        const feedback = document.getElementById('purchaseFeedback');
        const submit = document.getElementById('purchaseSubmit');
        const checkoutToken = purchaseForm.querySelector('[name="checkout_token"]');
        const confirmUncertainPrevious = purchaseForm.querySelector('[name="confirm_uncertain_previous"]');
        const newCheckoutToken = () => {
            const bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
        };
        document.querySelectorAll('[data-buy]').forEach((button) => {
            button.addEventListener('click', () => {
                if (window.crypto?.getRandomValues) checkoutToken.value = newCheckoutToken();
                confirmUncertainPrevious.value = '0';
                packageId.value = button.dataset.packageId;
                summary.innerHTML = '';
                const label = document.createElement('strong');
                label.textContent = button.dataset.packageName;
                const price = document.createElement('span');
                price.textContent = button.dataset.packagePrice;
                summary.append(label, price);
                feedback.textContent = '';
                modal.show();
            });
        });
        purchaseForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            feedback.textContent = '';
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
            const original = submit.innerHTML;
            submit.textContent = window.NetForfaitTchad?.lang === 'en' ? 'Please wait…' : 'Veuillez patienter…';
            try {
                const sendOrder = async () => {
                    const response = await fetch(purchaseForm.action, {
                        method: 'POST',
                        body: new FormData(purchaseForm),
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    let result;
                    try {
                        result = await response.json();
                    } catch {
                        throw new Error(window.NetForfaitTchad?.copy?.serviceError);
                    }
                    return { response, result };
                };
                let { response, result } = await sendOrder();
                if (result.code === 'unconfirmed_previous_payment') {
                    const warning = window.NetForfaitTchad?.lang === 'en'
                        ? 'If the previous attempt was actually charged, continuing could charge this number twice. Do you want to start a separate order anyway?'
                        : 'Si la tentative précédente a finalement été débitée, continuer peut entraîner un double paiement. Veux-tu quand même démarrer une nouvelle commande ?';
                    if (!window.confirm(`${result.message}\n\n${warning}`)) {
                        throw new Error(window.NetForfaitTchad?.lang === 'en'
                            ? 'Check the previous order before continuing.'
                            : 'Vérifie la commande précédente avant de continuer.');
                    }
                    checkoutToken.value = newCheckoutToken();
                    confirmUncertainPrevious.value = '1';
                    ({ response, result } = await sendOrder());
                }
                if (!response.ok || !result.success) {
                    throw new Error(result.message || window.NetForfaitTchad?.copy?.serviceError);
                }
                if (result.redirect_url) {
                    window.location.assign(result.redirect_url);
                } else {
                    window.location.assign(result.status_url);
                }
            } catch (error) {
                feedback.textContent = error.message || window.NetForfaitTchad?.copy?.serviceError;
                submit.disabled = false;
                submit.removeAttribute('aria-busy');
                submit.innerHTML = original;
            }
        });
    }

    const adminTrigger = document.querySelector('[data-admin-trigger]');
    if (adminTrigger) {
        let clickCount = 0;
        let resetTimer;
        const trigger = () => {
            clickCount += 1;
            window.clearTimeout(resetTimer);
            if (clickCount >= 5) {
                window.location.assign('/admin/login.php');
                return;
            }
            resetTimer = window.setTimeout(() => { clickCount = 0; }, 1200);
        };
        adminTrigger.addEventListener('click', trigger);
        adminTrigger.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                trigger();
            }
        });
    }

    document.querySelectorAll('[data-confirm]').forEach((element) => {
        element.addEventListener('click', (event) => {
            if (!window.confirm(element.dataset.confirm)) event.preventDefault();
        });
    });
    document.querySelectorAll('[data-edit-package]').forEach((button) => button.addEventListener('click', () => {
        const form = document.getElementById('packageForm');
        const modal = document.getElementById('packageModal');
        if (!form || !modal) return;
        form.elements.namedItem('id').value = button.dataset.id;
        form.elements.namedItem('operator').value = button.dataset.operator;
        form.elements.namedItem('price').value = button.dataset.price;
        form.elements.namedItem('data_volume').value = button.dataset.volume;
        form.elements.namedItem('validity').value = button.dataset.validity;
        form.elements.namedItem('description').value = button.dataset.description;
        form.elements.namedItem('active').checked = button.dataset.active === '1';
        document.getElementById('packageModalTitle').textContent = window.NetForfaitTchad?.lang === 'en' ? 'Edit plan' : 'Modifier le forfait';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }));
    const packageModal = document.getElementById('packageModal');
    if (packageModal) {
        packageModal.addEventListener('hidden.bs.modal', () => {
            const form = document.getElementById('packageForm');
            if (!form) return;
            form.reset();
            form.elements.namedItem('id').value = '';
            document.getElementById('packageModalTitle').textContent = window.NetForfaitTchad?.lang === 'en' ? 'New plan' : 'Nouveau forfait';
            form.elements.namedItem('active').checked = true;
        });
    }
    document.querySelectorAll('[data-menu-toggle]').forEach((button) => {
        button.addEventListener('click', () => document.body.classList.toggle('admin-menu-open'));
    });
    const adminOrders = document.querySelector('[data-admin-orders-refresh]');
    if (adminOrders) {
        const refreshDelay = Math.max(10000, Number(adminOrders.dataset.adminOrdersRefresh) || 30000);
        const orderSearchForm = adminOrders.querySelector('.order-search');
        let filtersEdited = false;
        const filterToggle = adminOrders.querySelector('[data-order-filter-toggle]');
        if (filterToggle && orderSearchForm) {
            filterToggle.addEventListener('click', () => {
                const opening = orderSearchForm.hidden;
                orderSearchForm.hidden = !opening;
                filterToggle.setAttribute('aria-expanded', String(opening));
                filterToggle.textContent = opening ? filterToggle.dataset.closeLabel : filterToggle.dataset.openLabel;
                filtersEdited = true;
                if (opening) orderSearchForm.querySelector('input[type="search"]')?.focus();
            });
        }
        orderSearchForm?.addEventListener('input', () => { filtersEdited = true; });
        orderSearchForm?.addEventListener('change', () => { filtersEdited = true; });
        const verifyAllButton = adminOrders.querySelector('[data-verify-all]');
        const verifyAllStatus = adminOrders.querySelector('[data-verify-all-status]');
        if (verifyAllButton && verifyAllStatus) {
            verifyAllButton.addEventListener('click', async () => {
                if (verifyAllButton.disabled) return;
                const language = window.NetForfaitTchad?.lang === 'en' ? 'en' : 'fr';
                const initialTotal = Math.max(0, Number(verifyAllButton.dataset.total) || 0);
                let cursor = 0;
                let processed = 0;
                let errors = 0;
                let hasMore = true;
                filtersEdited = true;
                verifyAllButton.disabled = true;
                verifyAllButton.setAttribute('aria-busy', 'true');
                verifyAllStatus.hidden = false;
                verifyAllStatus.textContent = language === 'en'
                    ? `Checking pending payments: 0/${initialTotal}`
                    : `Vérification des paiements en attente : 0/${initialTotal}`;

                try {
                    while (hasMore) {
                        const body = new FormData();
                        body.set('action', 'refresh_all_payments_batch');
                        body.set('cursor', String(cursor));
                        body.set('max_id', verifyAllButton.dataset.maxId || '0');
                        body.set('csrf_token', verifyAllButton.dataset.csrf || '');
                        const response = await fetch('commandes.php', {
                            method: 'POST',
                            body,
                            headers: { Accept: 'application/json' },
                            credentials: 'same-origin',
                        });
                        const result = await response.json();
                        if (!response.ok || !result.success) throw new Error('Unable to continue bulk payment verification.');

                        const nextCursor = Number(result.cursor);
                        if (result.processed > 0 && nextCursor <= cursor) {
                            throw new Error('Bulk payment verification did not advance.');
                        }
                        processed += Number(result.processed) || 0;
                        errors += Number(result.errors) || 0;
                        cursor = nextCursor;
                        hasMore = Boolean(result.has_more);
                        verifyAllStatus.textContent = language === 'en'
                            ? `Checking pending payments: ${processed}/${initialTotal}`
                            : `Vérification des paiements en attente : ${processed}/${initialTotal}`;
                    }

                    verifyAllStatus.textContent = language === 'en'
                        ? `Finished: ${processed} checked, ${errors} errors. Refreshing…`
                        : `Terminé : ${processed} paiement(s) vérifié(s), ${errors} erreur(s). Actualisation…`;
                    window.setTimeout(() => window.location.reload(), 1200);
                } catch {
                    verifyAllStatus.textContent = language === 'en'
                        ? 'Verification stopped. Reload the page and try again.'
                        : 'Vérification interrompue. Rechargez la page et réessayez.';
                    verifyAllButton.disabled = false;
                    verifyAllButton.removeAttribute('aria-busy');
                }
            });
        }
        const refreshOrders = () => {
            const activeElement = document.activeElement;
            if (document.visibilityState === 'visible' && !filtersEdited && !activeElement?.closest('.order-search')) {
                window.location.reload();
                return;
            }
            window.setTimeout(refreshOrders, 5000);
        };
        window.setTimeout(refreshOrders, refreshDelay);
    }
})();
