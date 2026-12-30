# 北京睿尊健康客户管理系统 · 第一批业务模块增量包

本包适用于**已自行创建好 Laravel 12 / PHP 8.2+ / MySQL 8.0 项目**的情况。无需重新创建项目，也不将 Laravel 框架、vendor 或 Composer 配置打包进来。前后端一体化 Blade，无 Node.js 安装步骤。第一批实现客户、分中心、负责人、项目字典、客户服务状态和历史。

## 接入步骤

1. 先备份现有项目和数据库（建议使用 Git 提交一下当前版本）。解压，将 ZIP 根目录中的 app、config、database、public、resources、routes、tests 目录合并至你已创建的 Laravel 项目根目录。**不要把 ZIP 解压成项目根目录里的另一个项目，也不要覆盖已有文件。** 本包没有同名的常规 Laravel 骨架文件。若你的项目已有这些业务模块路径或五个业务表，请先核对后再合并。
2. 在原有 `routes/web.php` 文件末尾添加以下一行（仅添加一次，放在 PHP 代码内、如有兜底路由则放在其之前）：

```php
require __DIR__ . '/health.php';
```

3. 保留自己的 .env 和数据库配置，确认 MySQL 8.0 已连通。北京业务时间应使用 Asia/Shanghai：检查现有 config/app.php 的 timezone（若当前是 UTC，请根据自身项目统一调整）。测试阶段建议使用独立空数据库。
4. 在项目根目录执行（已安装原 Laravel 依赖的情况下，无需重复 composer install）：

```bash
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan db:seed --class="Database\Seeders\Health\HealthFoundationSeeder"
php artisan route:list --path=health
```

字典初始化重复执行不会重建已有数据。默认不导入客户。若需虚构演示数据（仅 local/testing）可执行：

```bash
php artisan db:seed --class="Database\Seeders\Health\HealthDemoSeeder"
```

5. 已配置 Nginx/PHP-FPM 可直接访问现有域名下的 `/health`，Nginx root 必须指向项目的 public 目录；也可启动本地开发服务：

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

访问 http://127.0.0.1:8000/health 。

如果希望原首页直接跳转到本模块，可以自行调整已有根路由为：

```php
Route::get('/', fn () => redirect()->route('health.dashboard'));
```

不要重复注册已有的 / 路由或破坏其他模块。

## 文件落点

| 路径 | 用途 |
|---|---|
| app/Health/Http/Controllers | MVC 控制器 |
| app/Health/Http/Middleware | 内部访问控制 |
| app/Health/Models | Eloquent 模型 |
| app/Health/Services | 业务及操作历史 |
| config/rui_health.php | 模块专用配置 |
| database/migrations | 第一批迁移（centers、staff、customers、catalogs、operation_logs） |
| database/seeders/Health | 独立业务 Seeder 与资料字典 |
| resources/views/rui-health | 模块 Blade 页面 |
| public/rui-health/css | 模块 CSS |
| routes/health.php | 独立业务路由（health.*） |
| tests/Feature/Health | 独立 Feature 测试 |

不包含 composer.json、composer.lock、.env、bootstrap/app.php、routes/web.php、DatabaseSeeder.php、原项目全局配置。与已有 Laravel 业务并存，后续批次也沿用该模块结构和五张表；若已经运行过前一版完整源码包迁移，迁移文件名一致，请不要重复建表或清空数据。

## 单管理员模式 / 数据保护

无多账号/角色系统。本机 local 环境访问无需单独登录。若通过 Docker/Nginx 或局域网请求导致 IP 不为本机，或者 APP_ENV 不为 local，可在原 .env **追加**：

```dotenv
OFFICE_USER=admin
OFFICE_PASSWORD=请设置强密码而非示例值
```

清理缓存后，浏览器会弹出单管理员 HTTP Basic 验证。正式环境必须使用 HTTPS、APP_DEBUG=false、强密码、内网限制、数据库备份并通过数据保护检查；不要将健康客户资料暴露到公网。当前仅开发验收，暂无真实短信发送。第一批只记录客户授权及状态停用条件，后续接入实际发送端。内置校验文案随你已有 Laravel 的语言设置，主要业务页面为中文。

## 测试

```bash
php artisan test --filter=HealthFoundationTest
```

要求 PHPUnit、pdo_sqlite，测试会显式切换到 SQLite 内存数据库，并要求 APP_ENV=testing。只在新建开发项目（无其他自定义破坏性迁移）中测试，先清除配置缓存，切勿在生产服务器执行。未修改你的 phpunit.xml。此包经过文件结构和引用静态检查，制作环境没有 PHP CLI、Composer 或 MySQL，尚未执行 Laravel 运行测试。请按验收清单本地验收。

## 后续

本批次保留第二至第六批入口，并标明尚未开发。下一批补健康档案、报告附件及指标人工录入、自动数值对比。仅进行数据比较，人工确认医疗方案。后续增量更新同一项目，使用新增迁移，不删除第一批已有业务数据。
