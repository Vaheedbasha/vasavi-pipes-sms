{{-- Asked by entry forms (smsGuard) before unsaved input is left behind. Part of the page rather than a browser pop-up, so
     it looks like the rest of the app and also shows where browser pop-ups are suppressed. Escape keeps editing. --}}
<dialog id="sms-unsaved" aria-labelledby="sms-unsaved-title" aria-describedby="sms-unsaved-text"
        class="m-auto w-[min(24rem,calc(100vw-2rem))] rounded-lg border border-line bg-surface p-5 text-ink shadow-xl backdrop:bg-black/50">
    <h2 id="sms-unsaved-title" class="text-base font-semibold">Leave without saving?</h2>
    <p id="sms-unsaved-text" class="mt-1 text-sm text-muted">What you have entered on this form will be lost.</p>
    <form method="dialog" class="mt-5 flex flex-wrap justify-end gap-2">
        <button value="leave" class="h-9 rounded-md border border-danger px-3 text-sm font-medium text-danger hover:bg-danger/10">Leave without saving</button>
        <button value="stay" autofocus class="h-9 rounded-md bg-primary-700 px-3 text-sm font-medium text-white hover:bg-primary-600">Keep editing</button>
    </form>
</dialog>
