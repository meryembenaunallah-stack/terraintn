@if (session('success'))
    <div class="mx-auto mt-5 max-w-7xl rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-900 sm:px-6 lg:px-8" role="status">
        {{ session('success') }}
    </div>
@endif

@if ($errors->any())
    <div class="mx-auto mt-5 max-w-7xl rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-900 sm:px-6 lg:px-8" role="alert">
        <ul class="list-inside list-disc">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
