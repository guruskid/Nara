import Alpine from 'alpinejs';

window.Alpine = Alpine;

document.addEventListener('alpine:init', () => {
    Alpine.data('announcementModal', (version) => ({
        open: false,
        storageKey: 'nara_announcement_' + version,
        init() {
            if (!version) {
                return;
            }

            let dismissed = false;
            try {
                dismissed = window.localStorage.getItem(this.storageKey) === 'dismissed';
            } catch {
                dismissed = false;
            }

            if (dismissed) {
                return;
            }

            window.setTimeout(() => this.show(), 900);
        },
        show() {
            this.open = true;
            document.documentElement.style.overflow = 'hidden';
            window.setTimeout(() => {
                if (this.$refs.panel) {
                    this.$refs.panel.focus();
                }
            }, 60);
        },
        dismiss() {
            try {
                window.localStorage.setItem(this.storageKey, 'dismissed');
            } catch {
                // Storage may be unavailable in private mode; dismissal still works for this view.
            }

            this.open = false;
            document.documentElement.style.overflow = '';
        },
    }));

    Alpine.data('copyButton', (value) => ({
        copied: false,
        value,
        async copy() {
            try {
                await navigator.clipboard.writeText(this.value);
            } catch {
                const el = document.createElement('textarea');
                el.value = this.value;
                document.body.appendChild(el);
                el.select();
                document.execCommand('copy');
                el.remove();
            }
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 1800);
        },
    }));

    Alpine.data('countdown', (expiresAt) => ({
        remaining: '',
        expired: false,
        init() {
            const target = new Date(expiresAt).getTime();
            const tick = () => {
                const diff = target - Date.now();
                if (diff <= 0) {
                    this.expired = true;
                    this.remaining = 'Expired';
                    clearInterval(this.timer);
                    return;
                }
                const total = Math.floor(diff / 1000);
                const days = Math.floor(total / 86400);
                const hours = Math.floor((total % 86400) / 3600);
                const minutes = Math.floor((total % 3600) / 60);
                const seconds = total % 60;
                this.remaining = [
                    days > 0 ? `${days}d` : null,
                    String(hours).padStart(2, '0'),
                    String(minutes).padStart(2, '0'),
                    String(seconds).padStart(2, '0'),
                ].filter(Boolean).join(':');
            };
            tick();
            this.timer = setInterval(tick, 1000);
        },
        destroy() { clearInterval(this.timer); },
    }));

    Alpine.data('paymentStatus', (url, initialStatus) => ({
        status: initialStatus,
        label: '',
        paid: false,
        loading: false,
        init() {
            this.poll();
            this.timer = setInterval(() => this.poll(), 8000);
        },
        async poll() {
            if (this.loading) return;
            this.loading = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) return;
                const data = await response.json();
                const changed = data.status !== this.status;
                this.status = data.status;
                this.label = data.status_label;
                this.paid = data.paid;
                if (changed && (data.paid || data.status === 'expired' || data.status === 'requires_review')) {
                    setTimeout(() => window.location.reload(), 1200);
                }
            } catch {
                // Network hiccup: keep the last known server status.
            } finally {
                this.loading = false;
            }
        },
        destroy() { clearInterval(this.timer); },
    }));


    Alpine.data('bankValidation', (url, initialBank = '', initialAccount = '', initialName = '', initialBankName = '') => ({
        bank: initialBank,
        account: initialAccount,
        result: initialName ? { account_name: initialName } : null,
        bankName: initialBankName,
        error: '',
        loading: false,
        submitting: false,
        timer: null,
        init() {
            if (this.bank && this.account.length === 10 && ! this.result) {
                this.validate();
            }
        },
        onBankChange() {
            this.result = null;
            this.error = '';
            if (this.bank && this.account.length === 10) {
                this.validate();
            }
        },
        onAccountInput() {
            this.result = null;
            this.error = '';
            clearTimeout(this.timer);
            const account = (this.account || '').replace(/\D/g, '').slice(0, 10);
            this.account = account;
            if (account.length === 10 && this.bank) {
                this.timer = setTimeout(() => this.validate(), 450);
            }
        },
        async validate() {
            if (this.loading || this.account.length !== 10 || ! this.bank) {
                return;
            }
            this.loading = true;
            this.error = '';
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ bank_code: this.bank, account_number: this.account }),
                });
                const data = await response.json();
                if (response.ok && data.verified) {
                    this.result = data;
                    this.bankName = data.bank_name;
                } else {
                    this.result = null;
                    this.error = data.message || 'We could not verify this account.';
                }
            } catch {
                this.result = null;
                this.error = 'Bank verification is temporarily unavailable. Try again.';
            } finally {
                this.loading = false;
            }
        },
    }));


    Alpine.data('pricingCalculator', (url, currencies, initialCurrency = 'NGN', initialAmount = '100000') => ({
        currency: initialCurrency,
        amount: initialAmount,
        result: null,
        loading: false,
        error: '',
        timer: null,
        init() {
            this.calculate();
        },
        schedule() {
            clearTimeout(this.timer);
            this.result = null;
            this.error = '';
            this.timer = setTimeout(() => this.calculate(), 450);
        },
        async calculate() {
            if (! this.amount || Number(this.amount) <= 0) {
                return;
            }
            this.loading = true;
            this.error = '';
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ currency: this.currency, amount: this.amount }),
                });
                const data = await response.json();
                if (response.ok) {
                    this.result = data.data;
                } else {
                    this.result = null;
                    this.error = data.message || 'Could not calculate this quote.';
                }
            } catch {
                this.result = null;
                this.error = 'The live quote service is temporarily unavailable.';
            } finally {
                this.loading = false;
            }
        },
        currencyLabel() {
            const found = currencies.find((item) => item.code === this.currency);
            return found ? found.label : this.currency;
        },
        currencySymbol() {
            const found = currencies.find((item) => item.code === this.currency);
            return found ? found.symbol : '';
        },
    }));

    Alpine.data('revealAccount', (url) => ({
        revealed: false,
        account: null,
        loading: false,
        async load() {
            this.loading = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) {
                    this.account = await response.json();
                    this.revealed = true;
                }
            } finally {
                this.loading = false;
            }
        },
    }));
});

Alpine.start();

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
