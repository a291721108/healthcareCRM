# 北京睿尊健康管理系统 · 第五批增量包
## 自动到期提醒、联麓短信、同客户合并及回执

适用：已安装第一至第四批的 Laravel 12 / PHP 8.2 64 位 / MySQL 8.0 Blade 项目。增量包不覆盖现有 .env、composer.json、routes/web.php、routes/console.php。未新增第三方 Composer 依赖（使用 Laravel HTTP Client）。

## 一、升级安装（先备份项目及数据库）
将压缩包内的 app、config、database、resources、routes、tests 等目录合并复制到你已有 Laravel 根目录，允许覆盖同路径业务文件，不要删除其他目录。

从项目根目录执行：
```shell
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan health:sms:run --sync-only
```
本批无需 db:seed，migration 新建一条短信配置。严禁 migrate:fresh 或 db:wipe。新增 4 张短信表（health_sms_settings、health_sms_notices、health_sms_attempts、health_sms_events）及 customer_projects 的预约提醒对象、发送时刻两列。已有项目默认工作人员提醒；可编辑为客户、双方或不发送。客户仍须授权且国内手机号有效才能对其发短信。

初次安装默认 **mock 模拟模式，自动发送关闭**，不连接联麓。短信中心 /health/sms 可以看到已生成或被拦截的任务；短信配置 /health/sms/settings。客户详情和项目详情都有短信历史入口。请确保前四批业务正常。

## 二、先模拟验收
1. 工作人员资料添加用于测试的虚构有效格式国内手机号；或给虚构客户设置短信授权及号码。默认预约对象工作人员；项目方案可修改对象及发送时刻。
2. 建立两个独立项目，安排在明天同一预约日期，使用同一负责人和相同默认提醒时间。点短信页“同步待发送任务”，应合并为一个工作人员预约提醒（双方时分别给客户和工作人员生成；不同类型、时间、负责人号码仍分组）。
3. 若目标提醒日为今天，可进入详情点击确认模拟发送（手工确认原因）；该条成为“模拟发送”，无联麓网络请求，也不会标记业务完成。没有有效手机号、客户没授权、员工停用等条件不满足的任务会标出阻塞原因。
4. 今日已过默认时刻才新建/变更的任务标记待人工确认，不会无确认自动补发。已存在、未变更、当天错过调度的正常待发送在当天可继续提交；过期日期不会自动补发。
5. 同日改期、修改客户或工作人员联系方式、成交、项目取消、客户停止服务等变更将重新计算未提交组。预约改期后的新日期对应新提醒；同组已提交/结果不明后又追加的事项标在详情，需人工联系，不自动再发相同组短信。已人工取消的同组不自动复活。
6. 模拟记录和正式记录使用独立业务键，测试不会阻挡以后真实模式生成；正式启用前仍要复核待发任务，测试请使用开发数据库/虚构数据。

## 三、联麓对接参数（已按官方网站公开文档实现）
签名机制：https://www.shlianlu.com/console/document/Signature
模板短信：https://www.shlianlu.com/console/document/api_4_4
拉取报告：https://www.shlianlu.com/console/document/api_4_6

发送地址：POST https://apis.shlianlu.com/sms/trade/template/send
JSON 请求，Type=3，Version=1.2.0，MchId、AppId、TemplateId、PhoneNumberSet、TemplateParamSet、TimeStamp（13位毫秒时间戳）、SignType=MD5、Tag、Signature。签名按字典序排序，过滤文档列出的内容、号码、签名字段及空值（数值0保留），最后拼接 &key=密钥，再计算 MD5 并转大写，不对字符串 URL 编码。

模板发送不提交 TaskTime；全部未来任务保存在本地，直到发送时再次核对业务状态。每请求一个手机号（多业务事项合并为一条模板短信），联麓返回 status="00" 且 taskId 存在才记录“平台已受理”，不是“已送达”。

回执地址：POST https://apis.shlianlu.com/sms/trade/report，使用 TaskId 及公共签名字段；核对相同手机号的状态，status=1 且 respCode=DELIVRD 记为已送达，status=2 记送达失败。状态未知不当作成功。查询不改变客户业务状态，不会补发。

### 3.1 .env
只追加 .env.sms.example 中的参数（不要覆盖你已有 .env）；账号数据从联麓通知短信应用概览获取。不要把 AppKey 发给聊天、提交 Git 或粘到浏览器页面。建议先使用独立测试应用。

```dotenv
RUI_SMS_MODE=mock
RUI_SMS_ALLOW_LIVE=false
RUI_SMS_MCH_ID=
RUI_SMS_APP_ID=
RUI_SMS_APP_KEY=
RUI_SMS_TEST_PHONES=
RUI_SMS_RETRY_CODES=
```

完成模拟测试并获取真实账号后，正式测试由部署人员改为 RUI_SMS_MODE=lianlu、RUI_SMS_ALLOW_LIVE=true，同时填写真实 MchId/AppId/AppKey 和公司授权测试手机的 RUI_SMS_TEST_PHONES（多号码半角逗号分隔；为空则没有白名单限制）。执行 php artisan optimize:clear。
正式模式开关默认仍无效：数据库自动发送需要在当前模式下单独确认，模拟模式的自动确认不沿用到正式模式。正式测试优先关闭自动开关，人工确认一条公司的自有测试号码短信。完成测试及合规核对后再按正式业务移除测试白名单、启用自动发送。未配置完整账号、模板、授权或白名单不符合，任务阻塞，不发送。

### 3.2 联麓签名与模板
请先在联麓控制台申请本公司正式签名和通知短信模板（必须审核通过），模板各使用 **两个按顺序排列的变量，第1个日期 YYYY-MM-DD，第2个合并事项数量**；每变量不超过20字符。下面仅为建议文案，实际以联麓审核版本及变量语法为准。

| 模板 | 建议用途/文案 |
|---|---|
| 预约客户 | 您于【日期】有【数量】项健康服务预约，如需调整请联系健康顾问。 |
| 预约工作人员 | 【日期】有【数量】项服务预约待跟进，请登录公司系统查看。 |
| 随访客户 | 您于【日期】有【数量】项服务沟通事项，请联系健康顾问。 |
| 随访工作人员 | 【日期】有【数量】项沟通随访待办，请登录公司系统查看。 |

在系统“短信配置”中录入审核通过签名用于核对、四个模板 ID。模板接口不另传 SignName；签名以审核通过的实际模板为准。不要把客户姓名、具体病情、检测结果、用量、细胞名称等健康敏感信息放进短信变量。本系统对外只传正常国内手机号、日期、数量、模板 ID、必要接口参数及随机请求标记。

## 四、定时任务（必须配置才会自动执行）
在你现有的 routes/console.php 中增加以下一行（只加一次，不覆盖现有内容）：
```php
require __DIR__.'/health_sms_schedule.php';
```
交付的 health_sms_schedule.php 已配置每5分钟定时扫描与提交、每5分钟拉取回执，每个任务使用 withoutOverlapping。扫描调用 health:sms:run（先同步随访和短信任务，根据开关提交当天已到时刻的正常任务），每次最多处理100条候选；health:sms:reports 只查询已受理/已知TaskId的回执，50条/轮。请根据实际客户数量、吞吐量、联麓限流和服务器运行情况调整调度间隔及限额；不保证精确到秒。请确保 Laravel 的 app.timezone 设置 Asia/Shanghai（必要时编辑 config/app.php），和前三批日期逻辑一致；短信模块固定北京时间。

开发环境另开一个终端：
```shell
php artisan schedule:list
php artisan schedule:work
```
Windows 服务器长期运行：使用任务计划程序每分钟运行一次 `php artisan schedule:run`（工作目录为项目根目录、绝对 PHP 路径）。Linux 可设置：
```cron
* * * * * cd /path/to/laravel && php artisan schedule:run >> /dev/null 2>&1
```
如第四批已单独加入 health:followups:sync 定时命令，可保留（日常额外同步仍然幂等）或在确认后删去重复的第四批调度行；第五批 health:sms:run 已含随访同步。正式部署不建议多个节点未经共享锁配置同时运行同一 scheduler；数据库客户锁及唯一分组键仍会防止重复提交。

手动命令：
- `php artisan health:sms:run --sync-only`：只同步，不发短信，无论自动开关状态。
- `php artisan health:sms:run`：同步，并按当前有效自动开关及模式处理到期任务；在正式模式下可能真实发短信，慎用。
- `php artisan health:sms:reports`：只查联麓回执。
- 后台“同步待发送任务”只同步，不提交真实短信；单个发送/重试必须人工确认。

## 五、业务与状态处理
- 预约提前一天，沟通在到期日；统一默认 09:00（北京时间，可改），项目可自定预约发送时刻，随访规则/人工任务已有独立时刻。
- 同客户 / 同接收角色及手机号 / 同类型 / 同提醒日期 / 同发送时刻合并；不同接收对象与类型分别发送，业务事项不混淆。不合并不同客户，即使号码相同。
- 生成未来30天提醒窗口（预约日期包括再后一天），业务变更即时重算以及定时滚动。无预约日期不生成短信。首次安装不补建过期治疗预约，预约当天但未提醒可留人工核对；已生成的逾期随访保留人工处理入口，过去日期不自动补发。
- 发送记录、每次尝试及事件历史分离；发送状态与疗程/沟通完成状态互不影响。正式提交后的通知不保证撤回。
- 客户去世、暂停或终止时在同一个客户行锁下取消全部待发、受控重试任务（不仅客户收件者，也包括员工），恢复仍沿用第四批独立确认流程。发送前在同一客户行锁下再次核对最新客户、项目、计划、规则、授权及负责人；网络请求短超时不自动重试。标记停止若与已开始提交并发，状态变更等待已有短请求结束；已经受理不能承诺撤回。
- 明确拒绝且没有平台任务 ID 可人工重试；自动重试仅限你与联麓确认可安全重试的错误码（RUI_SMS_RETRY_CODES，默认空，即不自动重试）且有剩余次数、同日及当前状态有效。回执确认送达失败可人工复核重试，默认不自动补发。
- 超时、HTTP非成功、非预期响应、发送过程异常中断等记“结果待核实”，禁止盲目重发。若在联麓查到了该请求的真实任务ID，可人工关联并查询回执；无ID需先到平台核实并人工联系，不开放直接重置为待发送。配置修改、客户停发后仍允许查询已提交的历史回执，不允许借查询发新短信。
- 模拟状态仅代表本地模拟，从不记成真实送达；正式模式切换须重新确认。无法发送的原因会显示在列表。

## 六、开发与验收
制作环境当前没有 PHP、Composer、MySQL，已执行静态文件、路由引用和签名/模板逻辑核对，未执行真实 Laravel/MySQL 测试，未调用联麓真实发送。附带 HealthBatch5Test（PHPUnit SQLite 内存库、HTTP fake，不使用真实接口），请在本地 testing 环境验收，安装 pdo_sqlite 后执行：
```shell
php artisan route:list --path=health/sms
php artisan test --filter=HealthBatch5Test
php artisan test --filter=HealthBatch4Test
php artisan test --filter=HealthBatch3Test
```
真实接口须你用公司已审核签名、模板、密钥和授权测试号本地联调。正式环境沿用第一批已有 OfficeAccess、HTTPS/公司内网或密码保护，不要把客户健康数据或短信操作页暴露公网。
