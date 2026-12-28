@php
    $backendSidebarNonce = null;

    if (function_exists('csp_nonce')) {
        $backendSidebarNonce = csp_nonce();
    } elseif (class_exists(\Illuminate\Support\Facades\Vite::class)) {
        $backendSidebarNonce = \Illuminate\Support\Facades\Vite::cspNonce();
    }
@endphp
<script src="{{ asset('common/js/backend-sidebar-aria.js') }}?v=5" @if($backendSidebarNonce) nonce="{{ $backendSidebarNonce }}" @endif></script>
