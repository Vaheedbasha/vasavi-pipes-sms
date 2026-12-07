<div>
    <x-sms.page-header title="Dashboard" description="Your operational summary.">
        <x-slot:actions>
            <x-button text="Open current dashboard" href="{{ url('/admin') }}" color="secondary" outline />
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.panel flush>
        <x-sms.empty-state title="The new dashboard is on its way" description="Stock, approvals and consumption summaries move here in a later milestone. Everything you need today is in the menu, and the current dashboard stays available.">
            <x-button text="Open current dashboard" href="{{ url('/admin') }}" sm />
        </x-sms.empty-state>
    </x-sms.panel>
</div>
