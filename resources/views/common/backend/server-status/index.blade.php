@extends('common::backend.layout')

@section('page-title', '服务器状态')

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const button = document.querySelector('[data-network-test]');
            const output = document.querySelector('[data-network-result]');
            if (!button || !output) return;

            button.addEventListener('click', async () => {
                button.disabled = true;
                output.textContent = '测速中…';
                const started = performance.now();
                try {
                    const response = await fetch(button.dataset.networkUrl, { cache: 'no-store' });
                    if (!response.ok) throw new Error('network test failed');
                    const data = await response.arrayBuffer();
                    const seconds = Math.max((performance.now() - started) / 1000, 0.001);
                    const megabits = (data.byteLength * 8 / seconds / 1000000).toFixed(2);
                    output.textContent = `${megabits} Mbps，${data.byteLength.toLocaleString()} bytes`;
                } catch (error) {
                    output.textContent = '测速失败，请稍后重试。';
                } finally {
                    button.disabled = false;
                }
            });
        });
    </script>
@endpush

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
        <time datetime="{{ $status['server_time'] }}" class="text-sm text-muted-foreground">服务器时间 {{ $status['server_time'] }}</time>
    </div>

    <div class="my-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-semibold">服务器</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div><dt class="text-muted-foreground">主机名</dt><dd class="break-all">{{ $status['hostname'] }}</dd></div>
                <div><dt class="text-muted-foreground">操作系统</dt><dd>{{ $status['os'] }}</dd></div>
                <div><dt class="text-muted-foreground">PHP</dt><dd>{{ $status['php_version'] }}</dd></div>
                <div><dt class="text-muted-foreground">Laravel</dt><dd>{{ $status['laravel_version'] }}</dd></div>
            </dl>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-semibold">CPU</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div><dt class="text-muted-foreground">核心数</dt><dd>{{ $status['cpu']['cores'] }}</dd></div>
                <div><dt class="text-muted-foreground">1 分钟负载</dt><dd>{{ $status['cpu']['load_1m'] === null ? '不可用' : number_format($status['cpu']['load_1m'], 2) }}</dd></div>
                <div><dt class="text-muted-foreground">5 分钟负载</dt><dd>{{ $status['cpu']['load_5m'] === null ? '不可用' : number_format($status['cpu']['load_5m'], 2) }}</dd></div>
                <div><dt class="text-muted-foreground">15 分钟负载</dt><dd>{{ $status['cpu']['load_15m'] === null ? '不可用' : number_format($status['cpu']['load_15m'], 2) }}</dd></div>
            </dl>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-semibold">内存与磁盘</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div><dt class="text-muted-foreground">内存使用</dt><dd>{{ $status['memory']['used_percent'] === null ? '不可用' : $status['memory']['used_percent'].'%' }}</dd></div>
                <div><dt class="text-muted-foreground">可用内存</dt><dd>{{ $status['memory']['available_bytes'] === null ? '不可用' : number_format($status['memory']['available_bytes']).' bytes' }}</dd></div>
                <div><dt class="text-muted-foreground">磁盘使用</dt><dd>{{ $status['disk']['used_percent'] === null ? '不可用' : $status['disk']['used_percent'].'%' }}</dd></div>
                <div><dt class="text-muted-foreground">可用磁盘</dt><dd>{{ $status['disk']['free_bytes'] === null ? '不可用' : number_format($status['disk']['free_bytes']).' bytes' }}</dd></div>
            </dl>
        </section>

        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-semibold">服务连接</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div><dt class="text-muted-foreground">PostgreSQL</dt><dd>{{ $status['database']['ok'] ? '正常' : '不可用' }}{{ $status['database']['latency_ms'] === null ? '' : ' · '.$status['database']['latency_ms'].' ms' }}</dd></div>
                <div><dt class="text-muted-foreground">Redis</dt><dd>{{ $status['redis']['ok'] ? '正常' : '不可用' }}{{ $status['redis']['latency_ms'] === null ? '' : ' · '.$status['redis']['latency_ms'].' ms' }}</dd></div>
            </dl>
        </section>
    </div>

    <section class="rounded-xl border border-border bg-card p-5">
        <h2 class="font-semibold">服务器到当前设备的网络测速</h2>
        <p class="mt-2 text-sm text-muted-foreground">测速会从服务器下载 256 KiB 数据到当前浏览器，不会写入服务器。</p>
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <button type="button" data-network-test data-network-url="{{ route($statusRoute.'network-test', ['bytes' => 262144], absolute: false) }}"
                    class="min-h-11 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground">开始测速</button>
            <p role="status" aria-live="polite" data-network-result class="text-sm">尚未测速</p>
        </div>
    </section>
@endsection
