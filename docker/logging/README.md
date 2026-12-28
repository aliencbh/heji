# 容器错误日志接入

每个站点环境使用独立的采集器、转发端口、缓冲卷和令牌。日志通过站点后台域名写入该站点的 PostgreSQL，开发员在「开发者 → 错误日志」查看。

| 站点 | 后台域名                 | 本机转发端口示例 |
| ---- | ------------------------ | ---------------- |
| 店铺 | `shop.laravel.backend`   | `24224`          |
| 库存 | `stock.laravel.backend`  | `24225`          |
| 食谱 | `recipe.laravel.backend` | `24226`          |

1. 对应的 Laravel 站点应用错误日志迁移。在站点私有环境文件设置 `HEJI_LOG_INGEST_TOKEN`，值为随机生成的 64 位小写十六进制字符串。重新生成该站点的配置缓存并重启长期运行的 PHP 进程。Laravel 使用 stack 时，把 `container-errors` 加入已有的 `LOG_STACK`，例如 `single,container-errors`。
2. 为采集器设置 `HEJI_LOG_BACKEND_HOST`、`HEJI_LOG_FORWARD_PORT`、`HEJI_LOG_CA_FILE` 和同一站点的 `HEJI_LOG_INGEST_TOKEN`。CA 文件为采集器主机上用于验证后台 HTTPS 证书的 PEM。默认通过 Docker 的 `host-gateway` 访问该后台，也可用 `HEJI_LOG_BACKEND_ADDRESS` 指定采集器可达的后台地址；HTTPS 端口默认是 443，可用 `HEJI_LOG_BACKEND_PORT` 调整。以每个站点环境各自的 Compose 项目名运行 `compose.collector.yaml`。后端 Nginx 需将 `/internal/container-errors` 交给对应 Laravel 实例、保留 `Authorization` 请求头、只接受采集器所在的私有网络，并为该路径设置最多 12 MiB 的请求体。接收请求的 PHP 进程也应允许该大小（`post_max_size=12M` 或更大）。
3. 将 `compose.services.example.yaml` 中的日志设置合并进实际容器服务，使用该站点的转发端口后重建这些容器。独立运行的容器也可传入同样的 Docker 日志选项。标签有 `heji.nginx`、`heji.php`、`heji.postgresql`、`heji.redis` 和通用的 `heji.docker`；Laravel Web、队列和调度容器均使用 `heji.php`。跨站点共用的容器应指定一个站点存放其日志。
4. 容器须将需要采集的日志写到 stdout/stderr。Nginx 错误日志写 stderr，PostgreSQL 使用 stderr 输出，Redis 使用 stdout。PHP-FPM 应将主进程错误日志指向 `/proc/self/fd/2`，并在工作进程池启用 `catch_workers_output = yes`，使 Laravel 的容器日志通道可见。重建后可以从一个已接入的容器发出唯一的测试错误，再去对应后台检查来源和级别。

采集从配置启用后开始。采集器自身使用 Docker 本地轮转日志，以便在转发故障期间诊断。采集器使用磁盘缓冲和重试；每个站点的缓冲上限为 1 GiB，超限或采集器长时间离线时可能丢失容器日志。Laravel 日志通道省略了上下文和堆栈，常见凭据格式会在存储前遮盖。第三方容器仍应在源头禁用含有凭据的调试输出。
