@if(session('success'))
    <x-alert :message="session('success')" class="mb-4" />
@endif
@if(session('status'))
    <x-alert :message="session('status')" class="mb-4" />
@endif
@if(session('warning'))
    <x-alert :message="session('warning')" type="warning" class="mb-4" />
@endif
@if(session('error'))
    <x-alert :message="session('error')" type="error" class="mb-4" />
@endif
@if($errors->any())
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
        <p class="font-extrabold">Please check the following:</p>
        <ul class="mt-1.5 list-disc space-y-1 pl-5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
