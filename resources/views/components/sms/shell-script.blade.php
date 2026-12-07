{{-- Registered before Alpine starts (this partial renders ahead of the Livewire scripts). --}}
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('smsShell', (activeGroups, items) => ({
            collapsed: localStorage.getItem('sms-sidebar') === '1',
            drawer: false,
            groups: [],
            items: items,
            palette: false,
            q: '',
            idx: 0,

            init() {
                let stored = [];
                try { stored = JSON.parse(localStorage.getItem('sms-groups') || '[]'); } catch (e) {}
                this.groups = [...new Set([...stored, ...activeGroups])];
            },

            isOpen(group) { return this.groups.includes(group); },

            toggleGroup(group) {
                if (this.collapsed && window.innerWidth >= 1024) {
                    this.setCollapsed(false);
                    if (!this.isOpen(group)) this.groups.push(group);
                } else {
                    this.groups = this.isOpen(group) ? this.groups.filter((g) => g !== group) : [...this.groups, group];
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
                this.$nextTick(() => this.$refs.q && this.$refs.q.focus());
            },

            get results() {
                const q = this.q.trim().toLowerCase();
                return q ? this.items.filter((i) => (i.label + ' ' + i.group).toLowerCase().includes(q)) : this.items;
            },

            go(item) {
                if (!item) return;
                this.palette = false;
                if (item.legacy) window.location.assign(item.url);
                else Livewire.navigate(item.url);
            },

            key(e) {
                const n = this.results.length;
                if (e.key === 'ArrowDown') { e.preventDefault(); this.idx = n ? (this.idx + 1) % n : 0; }
                else if (e.key === 'ArrowUp') { e.preventDefault(); this.idx = n ? (this.idx - 1 + n) % n : 0; }
                else if (e.key === 'Enter') { e.preventDefault(); this.go(this.results[this.idx]); }
                else if (e.key === 'Escape') { this.palette = false; }
            },
        }));
    });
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
