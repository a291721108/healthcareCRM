# 北京睿尊健康管理系统 · 第四批增量包
## 出库、回输、实际执行、沟通随访与规则管理

环境：Laravel 12 / PHP 8.2（64位）/ MySQL 8.0，Blade 前后端一体。
本包建立在前三批已安装的项目上；不包含完整 Laravel、不覆盖 .env、composer.json、routes/web.php 或 routes/console.php。

## 1. 安装

1. 先备份本地项目及数据库。将本 ZIP 内的 app、database、resources、routes、tests 等目录合并复制到现有 Laravel 根目录，允许覆盖相同相对路径的业务文件，不要用新目录替换整个现有目录。
2. 从项目根目录执行（前三批 migration 必须已经运行）：

```shell
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan db:seed --class="Database\Seeders\Health\HealthBatch4Seeder"
php artisan health:followups:sync
```

请不要执行 migrate:fresh、db:wipe 或删除原数据库。第四批特别增加六张业务表、customers.followup_hold、health_records.result_tag；已完成的历史疗程补出一条最小执行记录，不伪造实际出库、数量、地点。旧待办仅按现在仍符合规则的当日及未来日期生成。

## 2. 页面入口

- /health：工作台（今日、未来、逾期沟通待办及原预约待办）。
- /health/executions：出库及实际执行列表；点击「选择预约录入」可进入各疗程。
- /health/followups：沟通随访列表，按今日、未来、逾期、全部有效、历史筛选。
- /health/rules：随访规则，启用、编辑、新建、预览、确认重算。
- 客户详情：独立客户随访、人工追加、沟通详情；项目详情、预约待办：出库 / 回输。
- 健康档案：报告人工标签，可与规则精确匹配。

出库与实际服务分开：出库登记不计算疗程完成、不触发单次完成沟通；实际完成由工作人员核对并确认后，才结算疗程进度和生成对应待办。批3的改期和独立项目排期保留。若延期后既有待出库安排与预约不一致，页面提示核对，绝不静默改写已记录出库时间。非细胞项目可以直接登记实际完成。本批仅记录出库业务，不做财务、库存扣减和统计报表。

## 3. 规则模板与业务确认

根据已有沟通周期 Word 和后续功能树 PDF，预置 20 个候选模板（11 个 Word、9 个 PDF），前提是第二批项目字典未删改。
为便于演示，默认启用下列 4 个**内部工作人员待办**（不发送短信）：
- 未成交：建档后每周五，成交时取消未完成的此规则任务；
- 细胞类：以单次实际完成日期为起点，第 1、5、30 天；
- 基因枪：整个项目实际全部完成日期后第 2 天；
- 肠道菌群移植：整个项目实际全部完成后 1、2、3 个月。

其余 16 个暂未启用：鼻炎、眼健康、肺健康、脑健康、甲基化相关三条，以及 9 条 PDF 候选。包括与原 Word 存在差异的细胞及未成交周期、项目分类与起算/停止条件待确认的规则。名单、默认启用和起算口径均需由本公司工作人员核对，不代表医疗方案或医疗建议。甲基化“每季度以上”未解释清楚，不预填时间；通过人工标签匹配，不依据报告数值自动判定。默认目标可编辑成客户、工作人员或双方，尚不触发对外通知。

如同组存在已启用的互斥模板，应先停用旧模板并确认重算，再启用新模板。自建规则亦请工作人员避免重复适用范围。规则修改后待办冻结，预览新增、更新、取消数量后人工确认重算；已完成沟通记录不删除。人工调整的仍适用任务保留改期、负责人、提醒对象及标题。已人工取消的同一规则发生项不自动再生。规则偏移次序对应发生项序号；已使用规则不宜随意重排偏移，确认重算结果。无限重复规则滚动生成未来90天（若无近期待办则生成最接近的未来一次）；明确指定的日期偏移按全部未来日期生成。过往日期不新增历史待办，原有效逾期待办仍显示。

## 4. 自动同步与停止

每次建档、客户资料变更、项目新建/变更、实际完成、更正、报告变更会在相应业务事务中同步规则。规则重算与手动同步页面可补充未来待办。周期任务需定期同步以延展滚动窗口。

在不覆盖原有 routes/console.php 的前提下，可将下列一行加入项目已有 routes/console.php（使用全限定名，避免 import 冲突）：

```php
\Illuminate\Support\Facades\Schedule::command('health:followups:sync')->dailyAt('00:10')->withoutOverlapping();
```

服务器还须运行 Laravel scheduler。Windows 开发环境可另开终端运行 `php artisan schedule:work`，仅在该进程运行期间触发。部署时配置现有服务器任务调度；确认公司时区 Asia/Shanghai。未安装调度器时仍可点击「同步规则待办」或执行上述 Artisan 命令。

工作人员标记暂停、终止或已故后，未完成沟通任务取消，保留原记录；恢复正常服务不自动恢复随访或各项目。需分别核对恢复随访与项目，此后仅生成符合条件的当日/未来任务。恢复不意味着客户端短信授权自动恢复。人工沟通完成、系统生成待办与短信发送是不同状态。本批不发短信、不调用第三方供应商、不合并发送；第五批才接入前一天预约通知、同客户同日合并、授权检查、发送记录与实际发送前停用拦截。

## 5. 测试说明

本包内含 HealthBatch4Test 与适配后的 HealthFoundationTest。当前制作环境未配置 PHP、Composer 或 MySQL，无法运行实际 Laravel 及数据库测试；请在你本地项目验证。测试类限定 testing 环境与 SQLite 内存库，需安装 pdo_sqlite；不要把测试连接生产库。

```shell
php artisan route:list --path=health
php artisan test --filter=HealthBatch4Test
php artisan test --filter=HealthBatch3Test
php artisan test --filter=HealthFoundationTest
```

医疗健康数据只在公司受控环境使用，勿直接将无登录保护的系统暴露公网。
