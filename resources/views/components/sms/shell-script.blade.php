{{-- Registered before Alpine starts (this partial renders ahead of the Livewire scripts). --}}
<script>
    // Registered ahead of the page router so an unsaved form can stop back/forward before the router acts on it.
    if (! window.smsPopBound) {
        window.smsPopBound = true;
        window.addEventListener('popstate', (e) => window.smsGuardPop && window.smsGuardPop(e), true);
    }

    document.addEventListener('alpine:init', () => {
        // Entry forms: ask before leaving with unsaved input (links, menu, back/forward, reload and tab close).
        Alpine.data('smsGuard', (watched = []) => ({
            dirty: false,
            saving: false,

            init() {
                const form = this.$el;
                const typed = () => { this.dirty = true; this.saving = false; };
                form.addEventListener('input', typed);
                form.addEventListener('change', typed);
                form.addEventListener('submit', () => { this.saving = true; });
                // Searchable pickers and add/remove line change the component without a native input event.
                watched.forEach((name) => this.$wire.$watch(name, () => { this.dirty = true; }));

                // A save that succeeds redirects; one that fails validation stays here with errors and is still unsaved.
                const unsaved = () => form.isConnected && this.dirty
                    && ! (this.saving && ! Object.keys(this.$wire.__instance.snapshot.memo.errors || {}).length);

                // Kept outside the reactive data: history.state must stay a plain, cloneable object.
                let entry = null;
                setTimeout(() => { entry = { url: window.location.href, state: window.history.state }; });

                // Shows the dialog; `leave` runs only if the person chooses to lose the input.
                const ask = (leave) => {
                    const dialog = document.getElementById('sms-unsaved');
                    if (dialog.open) return;
                    dialog.returnValue = '';
                    dialog.addEventListener('close', () => {
                        if (dialog.returnValue !== 'leave') return;
                        this.dirty = false;
                        leave();
                    }, { once: true });
                    dialog.showModal();
                };

                this.leave = (e) => {
                    if (e.detail?.history || ! unsaved()) return;
                    e.preventDefault();
                    const url = String(e.detail.url);
                    ask(() => window.Livewire.navigate(url));
                };
                // Back/forward must be stopped before the router sees it: cancelling later would let the router save this
                // form under the other page's history entry.
                this.pop = (e) => {
                    if (! unsaved()) return;
                    e.stopImmediatePropagation();
                    if (entry) window.history.pushState(entry.state, '', entry.url);
                    ask(() => window.history.back());
                };
                this.unload = (e) => {
                    if (unsaved()) { e.preventDefault(); e.returnValue = ''; }
                };
                document.addEventListener('livewire:navigate', this.leave);
                window.addEventListener('beforeunload', this.unload);
                window.smsGuardPop = this.pop;
            },

            destroy() {
                document.removeEventListener('livewire:navigate', this.leave);
                window.removeEventListener('beforeunload', this.unload);
                if (window.smsGuardPop === this.pop) window.smsGuardPop = null;
            },
        }));

        Alpine.data('smsShell', (activeGroups, items) => ({
            collapsed: localStorage.getItem('sms-sidebar') === '1',
            drawer: false,
            groups: [],
            items: items,
            palette: false,
            q: '',
            idx: 0,
            records: [],
            searching: false,
            timer: null,
            ctl: null,

            // One sidebar section is open at a time. A page load opens the section of the current page.
            init() {
                let stored = [];
                try { stored = JSON.parse(localStorage.getItem('sms-groups') || '[]'); } catch (e) {}
                this.groups = (activeGroups.length ? activeGroups : stored).slice(-1);
            },

            isOpen(group) { return this.groups.includes(group); },

            toggleGroup(group) {
                if (this.collapsed && window.innerWidth >= 1024) {
                    this.setCollapsed(false);
                    this.groups = [group];
                } else {
                    this.groups = this.isOpen(group) ? [] : [group];
                }
                localStorage.setItem('sms-groups', JSON.stringify(this.groups));
            },

            setCollapsed(value) {
                this.collapsed = value;
                localStorage.setItem('sms-sidebar', value ? '1' : '0');
                if (value) document.documentElement.dataset.sidebar = 'collapsed';
                else delete document.documentElement.dataset.sidebar;
            },

            toggleMenu() {
                if (window.innerWidth >= 1024) this.setCollapsed(!this.collapsed);
                else this.drawer = !this.drawer;
            },

            openPalette() {
                this.palette = true;
                this.q = '';
                this.idx = 0;
                this.records = [];
                this.$nextTick(() => this.$refs.q && this.$refs.q.focus());
            },

            // Pages match instantly in the browser; records (items, suppliers, vouchers, masters) come from the server as you type.
            get results() {
                const q = this.q.trim().toLowerCase();
                const pages = q ? this.items.filter((i) => (i.label + ' ' + i.group).toLowerCase().includes(q)) : this.items;
                return q.length >= 2 ? this.records.concat(pages) : pages;
            },

            typed() {
                this.idx = 0;
                clearTimeout(this.timer);
                if (this.ctl) this.ctl.abort();
                const q = this.q.trim();
                if (q.length < 2) { this.records = []; this.searching = false; return; }
                this.searching = true;
                this.timer = setTimeout(async () => {
                    this.ctl = new AbortController();
                    try {
                        const r = await fetch(window.smsSearchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, signal: this.ctl.signal, credentials: 'same-origin' });
                        if (r.ok) { this.records = (await r.json()).results; this.idx = 0; }
                    } catch (e) { /* aborted by a newer keystroke */ }
                    this.searching = false;
                }, 250);
            },

            go(item) {
                if (!item) return;
                this.palette = false;
                Livewire.navigate(item.url);
            },

            // Keep the highlighted result in view when arrowing through a long list.
            reveal() {
                this.$nextTick(() => document.querySelector('[role=dialog] [role=option][aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
            },

            key(e) {
                const n = this.results.length;
                if (e.key === 'ArrowDown') { e.preventDefault(); this.idx = n ? (this.idx + 1) % n : 0; this.reveal(); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); this.idx = n ? (this.idx - 1 + n) % n : 0; this.reveal(); }
                else if (e.key === 'Enter') { e.preventDefault(); this.go(this.results[this.idx]); }
                else if (e.key === 'Escape') { this.palette = false; }
            },
        }));
    });
</script>

{{-- A record pop-up (supplier, item, voucher) that was open when the person followed "Open full page" is stored open in the
     page cache. Going Back restores it as a dimmed page with an empty box, so close any restored pop-up. --}}
<script>
    (function () {
        // Pop-ups on list screens use `show`, the Item Details pop-up uses `showModal`.
        const closeRestoredPopup = () => {
            if (! window.Livewire) return;
            const open = window.Livewire.all().some((c) => c.$wire.show === true || c.$wire.showModal === true);
            if (open) window.Livewire.dispatch('modal-close');
        };
        document.addEventListener('livewire:navigated', closeRestoredPopup);
        window.addEventListener('pageshow', (e) => { if (e.persisted) closeRestoredPopup(); });
    })();
</script>

{{-- TallStackUI's native select renders its label without linking it to the control. Link them (and keep doing so as
     Livewire re-renders) so the label names the select for screen readers and clicking the label focuses it. --}}
<script>
    (function () {
        let queued = false;
        const link = () => {
            queued = false;
            document.querySelectorAll('select').forEach((select) => {
                if (select.labels && select.labels.length) return;
                const label = select.parentElement && select.parentElement.querySelector(':scope > label:not([for])');
                if (!label) return;
                if (!select.id) select.id = 'sel-' + Math.random().toString(36).slice(2, 9);
                label.setAttribute('for', select.id);
            });
        };
        const queue = () => { if (!queued) { queued = true; requestAnimationFrame(link); } };
        document.addEventListener('DOMContentLoaded', () => {
            link();
            new MutationObserver(queue).observe(document.body, { childList: true, subtree: true });
        });
    })();
</script>
