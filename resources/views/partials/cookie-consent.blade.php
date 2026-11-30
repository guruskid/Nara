<div
    x-data="{ visible: false, init() { this.visible = window.localStorage.getItem('nara_cookie_consent') === null; } }"
    x-show="visible"
    x-cloak
    class="fixed inset-x-0 bottom-0 z-50 border-t border-line bg-white/95 p-4 shadow-2xl backdrop-blur"
    role="region"
    aria-label="Cookie notice"
>
    <div class="container-nara flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="max-w-3xl text-[0.72rem] leading-relaxed text-slate-600">
            NARA uses essential cookies for sign-in, security and payment sessions. We do not use advertising cookies.
            <a href="{{ route('privacy') }}" class="font-extrabold text-brand-900 underline">Privacy policy</a>
        </p>
        <div class="flex shrink-0 gap-2">
            <button type="button" class="btn btn-secondary btn-sm" @click="window.localStorage.setItem('nara_cookie_consent', 'essential'); visible = false">Essential only</button>
            <button type="button" class="btn btn-primary btn-sm" @click="window.localStorage.setItem('nara_cookie_consent', 'accepted'); visible = false">Got it</button>
        </div>
    </div>
</div>
