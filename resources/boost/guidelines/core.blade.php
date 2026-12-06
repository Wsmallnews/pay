## Pay 包（wsmallnews/pay）

`wsmallnews/pay` 是公共支付包：为任何实现了 `Payable` 契约的单据（订单、充值单、续费单…）收款与退款。命名空间根为 `Wsmallnews\Pay`，Blade 视图前缀为 `sn-pay`，配置文件为 `config/sn-pay.php`。单据是金额与币种的唯一来源，pay 不换算、不重定价；渠道底层是 yansongda/pay，yansongda 不承载的渠道经 `Pay::extend()` 接入。

### 入口（`Wsmallnews\Pay\Facades\Pay`）

| 方法 | 说明 |
|---|---|
| `Pay::options($payable, $payer)` | 可选支付方式：`channel:method` 瓦片数组（`value`、`channel`、`method`、`label`、`method_label`、`icon`、`color`、`unavailable`） |
| `Pay::checkout($payable, $payer)->via($channel, $method)->with([...])->pay($amount?)` | 发起一次支付尝试，返回 `PaymentResult`（`record`、`pending`、`payload`、`isPaid()`）；`$amount` 省略即收齐待付 |
| `Pay::refund($payableOrRecord)->amount($money)->reason($text)->submit()` | 退款，返回 `RefundResult`（`refunds`、`amount`、`isCompleted()`、`isPending()`、`failed()`） |
| `Pay::received()` / `Pay::refundable()` / `Pay::remaining()` | 单据的已收、可退、待付（`Money`） |
| `Pay::sync($payable?)` | 向渠道核对未结束的支付单与退款单（命令 `sn-pay:sync`） |
| `Pay::extend($code, $creator)` / `Pay::channel($code)` | 注册自定义渠道 / 取得渠道实例 |

`with()` 传终端所需参数：`openid`（微信 mp / mini，必填）、`client_ip`（微信 h5）、`return_url`（支付宝 web / wap）。

### 让单据可支付（`Contracts\Payable`）

模型 `implements Payable` 并 `use Models\Concerns\HasPayments`（提供 `payRecords()`、`payRefunds()`、`received()`、`refundable()` 与读行上 `team_id` 的 `getTenantId()`）：

| 方法 | 说明 |
|---|---|
| `getPayableNo()` / `getPayableTitle()` | 业务单号与标题，快照到每张支付单 |
| `getPayableAmount(): Money` | 最终币种的最终应付，创建单据时冻结 |
| `getPayableExpiredAt()` | 停止收款的时间，`null` 表示不过期 |
| `getPayableStatus(): PayableStatus` | `Pending` 才收钱；`Paid` / `Closed` 时到账的钱成为搁浅款 |
| `getScopeable()` / `getTenantId()` | 数据空间与租户，复制到每张支付单上 |
| `acceptPayment(PayRecord $record, PaymentApplied $payment)` | 一笔支付已入账 |
| `acceptRefund(Refund $refund, RefundApplied $state)` | 一笔退款已完成 |

两个钩子在把支付单标记已付（退款标记成功）的同一事务内、持单据行锁时被调用：实现必须幂等、只写数据库，不发通知、不调外部接口。

- `PaymentApplied`：`$amount` 是**单据总额**、`$received` 是累计已收、`$fulfilled` 是否付清（部分支付时为 `false`）。
- `RefundApplied`：`$received` / `$refunded` 是单据已收 / 已退，`isFullyRefunded()`、`remaining()`；`$stranded` 表示退的是单据从未入账的搁浅款。

### 渠道契约（`Contracts\`）

| 契约 | 方法 | 调用时序 |
|---|---|---|
| `Channel` | `getChannel()`、`getMethods()`、`supports()`、`unavailableReason()`、`refundPriority()`、`getMethodLabel()`、`getLabel()`、`getIcon()`、`getColor()` | 无时序约束 |
| `RemoteChannel`（extends Channel） | `prepay()`、`query()`、`close()`、`verifyNotify()`、`notifyResponse()`、`refund()`、`queryRefund()` | **一律在数据库事务外**调用，返回 `Data\ChannelReceipt` |
| `LocalChannel`（extends Channel） | `pay()`、`refundUnits()`、`refund()` | 在收银 / 退款结算的同一事务内调用 |
| `BalanceProvider` | `methods()`、`methodLabel()`、`supports()`、`sufficient()`、`charge()`、`refundPriority()`、`refundUnits()`、`credit()` | 由钱包类扩展实现并 `bind` 到容器，`wallet` 通道才存在 |
| `PayConfigProvider` | `enabled()`、`methods()`、`accountFor()`、`credentials()` | 默认读 `sn-pay.php`，可整体替换（如按租户存库） |

- 渠道基类：`Channels\BaseChannel`（给出 `Channel` 的默认实现）；yansongda/pay 承载的渠道继承 `Channels\YansongdaChannel`，只需实现 `code()`、`driver()`、`currencies()`、`order()`、`refundOrder()`、`paymentReceipt()`、`refundReceipt()`、`notifyReceipt()`、`isUnknownOrder()`。
- 内置渠道：`WechatChannel`（仅 CNY；`mp` / `mini` / `h5` / `app` / `scan`）、`AlipayChannel`（仅 CNY；`web` / `wap` / `app` / `scan`）、`WalletChannel`（方法名即钱包类型引用）。
- 自定义渠道在 ServiceProvider 启动期注册：`Pay::extend('huifu', HuifuChannel::class)`（类名或闭包；同名可覆盖内置渠道）。渠道实例每次经容器解析，不得保存请求级状态。

### 模型与枚举

| 类别 | 类 |
|---|---|
| 支付单 / 退款单 | `Models\PayRecord`（`sn_pay_records`，morph 别名 `sn_pay_record`）、`Models\Refund`（`sn_pay_refunds`，`sn_pay_refund`）；经 `sn-pay.models` 可替换，取类名用 `Support\Utils::getPayRecordModel()` / `getRefundModel()` |
| 金额字段 | `pay_fee` / `real_fee` / `refunded_fee`、`refund_fee` / `real_refund_fee` 均为 `MoneyCast` + `currency` 行内快照 |
| 状态 | `Enums\PayStatus`（pending / paid / closed / refunded）、`Enums\RefundStatus`（processing / succeeded / failed）、`Enums\PayableStatus`、`Enums\ChannelState` |
| 原因 | `Enums\CloseReason`（superseded / expired / prepay_failed / channel_closed）、`Enums\StrandReason`（payable_paid / payable_closed / payable_missing / amount_mismatch） |
| 支付方式 | `Enums\PayMethod`（mp / mini / app / h5 / scan / web / wap） |

### 回调（没有站点与租户上下文）

- 路由：`POST {sn-pay.route_prefix}/notify/{channel}/{account}`，路由名 `sn-pay.notify`，无 middleware；内置渠道自动把它作为 `notify_url` 发给渠道。
- `Services\NotifyHandler` 按单号找行并核对 `channel` + `account`，验签失败或不属于本安装一律回失败应答。
- 结算与退款的租户、站点只从支付单行读取：支付链路里不要读 `SiteContext` / `current_tenant()`。

### 事件（均在事务提交后派发）

| 事件 | payload | 说明 |
|---|---|---|
| `Events\PaySucceeded` | `record`、`payable` | 一笔支付单到账；**不等于单据已付清**（多笔可付一个单据，付清看 `acceptPayment()` 里的 `$payment->fulfilled`） |
| `Events\PayClosed` | `record`、`reason` | 待支付尝试无钱结束 |
| `Events\PayStranded` | `record`、`payable`、`reason` | 到账但单据收不了；`Listeners\RefundStrandedPayment` 默认自动原路退回 |
| `Events\RefundSucceeded` | `refund`、`state`（`RefundApplied`） | 退款完成 |
| `Events\RefundFailed` | `refund`、`reason` | 渠道拒绝退款 |

### 后台与收银组件

- `Filament\PayBundle`：支付单 / 退款单两组只读资源。pay 自己不往面板注册，由拥有站点的插件挂载：`->bundle(PayBundle::make())`；支付单复制单据的数据空间，所以每个站点只看得到自己数据空间的记录。
- `Livewire\Components\PayMethods`：`<livewire:sn-pay::components.pay-methods :options="Pay::options($payable, $payer)" />`，props `options`、`only`（保留的 `channel:method`）、`current`（选中值）、`contained`。组件只派发 `sn-pay-method-selected`（`channel`、`method`），不发起支付，由宿主决定后续。

### 常见错误

- **单据模型必须 `implements Payable`**，否则支付链路锁单据行时抛异常。
- **`acceptPayment()` / `acceptRefund()` 里不要发通知、调接口**：它们在持锁事务内运行，耗时操作放到事件的监听器里。
- **`RemoteChannel` 的方法不得在数据库事务内调用**：慢网关会长时间持有单据行锁。
- **渠道回调请求体必须显式交给 SDK**（`Support\YansongdaSdk::callback($driver, $account, ServerRequest|array)`）：SDK 会自行读取 `php://input`，常驻进程下读不到新请求。
- **微信 `mp` / `mini` 必须 `with(['openid' => ...])`**，否则下单抛异常。
- **微信 / 支付宝只收 CNY**：非 CNY 单据的可选方式里不会出现它们。
- **钱包通道需要两样东西**：容器里有 `BalanceProvider` 绑定，且付款人实现 `Wsmallnews\Support\Contracts\HasSnIdentifiable`。
- **发起支付要求可写的站点上下文**（`SiteContext::assertWritable()`）；回调、同步、退款结算不要求。
