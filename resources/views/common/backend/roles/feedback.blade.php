@if (session('role_status'))
    <p role="status" class="mt-3 text-sm">{{ session('role_status') }}</p>
@endif

@if ($errors->any())
    <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-destructive">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
