# bx.imshop.integration

Webhook-и IMSHOP Retail Protocol для интернет-магазина 1C-Bitrix.

Origin: `https://github.com/dimabresky/bx.imshop.integration.git`.

Модуль размещается в `local/modules/bx.imshop.integration` и может подключаться как git submodule. Установка копирует `install/imshop/` в `/local/imshop/`. Удаление модуля удаляет этот каталог.

Ключ передаётся заголовком `Authorization: Bearer <key>` или полем `key` в JSON. Ключ задаётся в настройках модуля после установки и в репозиторий не попадает. Пустой ключ закрывает endpoint.

Вкладка «Статусы» хранит URL и токен исходящей синхронизации и таблицу стандартных статусов заказа Bitrix (тип `O`) плюс отдельную строку отмены (`CANCELED = Y`). Для каждой строки — флаг «Отправлять» (по умолчанию выключен: после обновления модуля статусы нужно отметить явно) и необязательный шаблон `message`. Пустой шаблон подставляет название статуса Bitrix; для отмены — «Отменен». Плейсхолдеры: `#ORDER_ID#`, `#ACCOUNT_NUMBER#`. Код отмены настраивается (по умолчанию `cn`, уходит в нижнем регистре). Системные статусы IMSHOP сайт не мапит: в исходящем запросе уходит свой код Bitrix (или код отмены). Сопоставление хранит IMSHOP.

Файловые фиды модуль не собирает. Карта магазинов и остальные такие файлы формирует проект по своей логике и по документации IMSHOP. В приложение передаётся ссылка на готовый файл.

## Реализованные webhooks

Список пополняется при добавлении endpoint.

- `POST /local/imshop/deliveries` — расчёт способов доставки. Временный заказ Sale не сохраняется. Цена и пункты самовывоза совпадают с `bitrix:sale.order.ajax`. Службы из опции «Службы доставки ПВЗ» тоже отдаются как самовывоз. Опция «Только склады со всеми товарами» оставляет в штатном списке склады, где свободного остатка хватает на всю корзину. После складов модуль вызывает событие `onPickupLocationsBuild`. Если в запросе есть `addressData.lat` и `addressData.lon`, в ответ попадают до 10 ближайших точек в радиусе 10 км.
- `POST /local/imshop/payments` — список способов оплаты. Временный заказ Sale не сохраняется. Состав совпадает с ограничениями `bitrix:sale.order.ajax` для выбранной доставки.
- `POST /local/imshop/payments/create` — создание онлайн-оплаты (`command: create`). Заказ уже оформлен. Модуль находит платёж, берёт блокировку и вызывает `onPaymentCreate` с `ORDER`, `PAYMENT`, `SERVICE`, `ACTION_FILE` и `PAYLOAD`. Последний успешный `RESULT` с полем `success` становится ответом (`paymentId`, `paymentUrl`, `successRegex`, `failureRegex`). Уже оплаченный заказ новый платёж не создаёт. Нет `RESULT` — способ оплаты не поддерживает онлайн-оплату. Заказ модуль не сохраняет.
- `POST /local/imshop/payments/check` — проверка списания (`command: capture`). Платёж ищется по `PS_INVOICE_ID`. Оплаченный платёж отвечает успехом без события. Иначе модуль вызывает `onPaymentCapture` с теми же объектами и внешним `PAYMENT_ID`. Последний успешный `RESULT` становится ответом (`paymentCaptured`, `pending`, `error`). Нет `RESULT` — способ оплаты не поддерживает онлайн-оплату.
- `POST /local/imshop/orders/status` — смена статуса из приложения. `id` — id заказа Bitrix, как в ответе оформления; если такого id нет, ищется `ACCOUNT_NUMBER`. По умолчанию модуль обрабатывает только отмену: `status` = `canceled` или `cancelled` (без учёта регистра и пробелов по краям). Заказ получает стандартный `CANCELED = Y`, причина пишется в `REASON_CANCELED`, если нет оплаченного платежа и отгруженной отгрузки. Уже отменённый заказ отвечает успехом без сохранения. В ответе `status` — настроенный код отмены в нижнем регистре (по умолчанию `cn`), `message` — шаблон отмены или «Отменен». Перед ответом вызывается `onOrderStatusIncoming` с `ORDER`, `PAYLOAD` и `RESPONSE`: последний успешный результат с ключом `RESPONSE` заменяет ответ (в том числе для других статусов IMSHOP на стороне сайта). Если после события `RESPONSE` пустой и статус не отмена — ответ «Поддерживается только отмена заказа». Когда статус или отмену меняет сайт, модуль шлёт на URL из настроек только отмеченные в таблице строки: для статуса — `code` = id статуса Bitrix в нижнем регистре и `message` из шаблона/названия; для отмены — настроенный код и `message` отмены. Снятие отмены (`CANCELED = N`) повторно отправляет текущий `STATUS_ID`, если он отмечен. Перед HTTP POST вызывается `onOrderStatusSyncBuild` с `ORDER`, `STATUS_ID`, `CANCELED`, `PAYLOAD`, `SEND`: последний успешный результат может заменить `PAYLOAD` (например `message`, `code`, `trackingUrl`, `payment`) или отменить отправку (`SEND => false`). Заголовок `app-locale: ru`, URL должен начинаться с `https://`. Пустой URL отправку выключает. Подписки на `OnSaleStatusOrderChange` и `OnSaleOrderCanceled` пишутся в `installEvents` и при сохранении настроек; уже установленный модуль подхватывает `OnSaleOrderCanceled` при следующем подключении `include.php`.
- `POST /local/imshop/orders/history` — история заказов покупателя. `userIdentifier` — id пользователя. Страница по 20 заказов, новые сверху. `nextPage` есть только когда следующая страница не пустая. Неизвестный пользователь отвечает пустым `orders`. После сборки каждой строки вызывается `onOrderHistoryItemBuild` с `ORDER` и `ITEM`: последний успешный результат с массивом `ITEM` заменяет строку (например `statusMessage` или `status` для отменённых заказов).
- `POST /local/imshop/orders/create` — оформление заказа. Корзина пересчитывается Sale, заказ сохраняется. Повтор с тем же `uuid` возвращает уже созданный заказ. Цены из запроса, бонусы и флаг `paymentProcessed` не применяются. Подарок, который всё ещё даёт правило корзины, сохраняется с нулевой ценой. После последнего обнуления вызывается `onBasketCalculated` с `ORDER`, `PAYLOAD` и `GIFTS`, до `onOrderBeforeSave`. Покупатель берётся из `externalUserId`. Если id нет, заказ привязывается к пользователю с этим телефоном. Если пользователя нет, создаётся активный из имени, телефона и email; после создания вызывается `onOrderBuyerCreated` с `USER_ID` (результат не читается). Без телефона заказ не оформляется. Перед сохранением модуль вызывает `onOrderBeforeSave` с `ORDER` и `PAYLOAD` — объект Sale и один заказ из запроса. Результат события не читается.
- `POST /local/imshop/availability` — проверка наличия. `configurationIds` — id элементов каталога из YML. В ответе свободный остаток (`AMOUNT` минус резерв) по пунктам выдачи и по складам из опции «Интернет-склады» (`online: true`, город ответа — город запроса). Склад попадает в ответ, если у товара есть запись остатка на этом складе, в том числе с нулевым свободным остатком. Склад без записи остатка не отдаётся. Цену ответ не содержит. Город запроса (`addressData.city`, `addressData.settlement` или `city`) модуль сам склады не отсекает: после сборки списков вызывается `onAvailabilityWarehousesBuild` с `CITY`, `WAREHOUSES` и `AVAILABILITY`. Последний успешный результат с обоими массивами заменяет ответ; строки наличия без оставшегося склада отбрасываются.
- `POST /local/imshop/otp` — запрос SMS-кода. Перед работой вызывается `onOtpAvailabilityCheck`: последний успешный результат с непустой строкой `ERROR` блокирует endpoint. Номер ищется в phone auth и в телефонах профиля. Существующему пользователю уходит штатный код Bitrix. Если номера нет и в запросе нет `fullName`, ответ `dataRequired` с `fullName`, `birthday` и `email`; `birthday` и `email` также в `dataOptional`. Перед отдачей этого ответа модуль вызывает `onOtpRegistrationDataBuild` с `RESPONSE` и `PAYLOAD`; последний успешный результат с массивом `RESPONSE` заменяет ответ. Email, дата рождения и пол сохраняются, когда они уже есть в запросе. Повтор с ФИО в порядке «фамилия имя отчество» создаёт неактивного пользователя, вызывает `onUserRegistered` с `USER_ID` и отправляет код. Повтор внутри минуты новую SMS не шлёт. Юрлица и согласия не сохраняются.
- `POST /local/imshop/otp/confirm` — проверка кода. Верный код активирует нового пользователя, вызывает `onUserAuthorized` с `USER_ID` и возвращает `user` (`id`, имя, телефон, email, пол, возраст, дата рождения; бонусы и уровень лояльности — через `onUserProfileBuild`). Сессия Bitrix не открывается. Неверный код и исчерпанные попытки приходят как `error.message`.
- `POST /local/imshop/users` — профиль по `userIdentifier` (id пользователя из `user.id` после входа). Ответ — тот же объект `user`. Неактивный и неизвестный id приходят как `error.message`. После сборки `user` модуль вызывает `onUserProfileBuild` с `USER` и `USER_ID`. Последний успешный результат с массивом `USER` заменяет объект (бонусы, уровень лояльности, доп. фильтр email). То же событие получают `PATCH /local/imshop/users/update` и `POST /local/imshop/otp/confirm`: они собирают профиль тем же методом.
- `PATCH /local/imshop/users/update` — правка имени, телефона, email и даты рождения. Обновляются только поля, которые есть в JSON. Ответ — полный `user`. Чужой телефон не записывается. Юрлица, согласия и бонусы из запроса не сохраняются.
- `POST /local/imshop/users/otp` — SMS на номер из `phone` для уже существующего пользователя. Пользователь не создаётся. Повтор внутри интервала Bitrix новую SMS не шлёт. Код хранится в кэше и не меняет телефон входа.
- `POST /local/imshop/users/otp/confirm` — проверка этого кода. Верный код отвечает `success: true` и не открывает сессию. Неверный код отвечает `success: false` и строкой `error`.
- `POST /local/imshop/basket` — пересчёт корзины. Временный заказ Sale не сохраняется. Цены и скидки совпадают с правилами корзины сайта: купон из `promocode`, пользователь из `externalUserId`. В итог входят только отмеченные доступные позиции, без доставки и без вычета бонусов. Отложенные позиции не двигают порог правила. Подарки правил Bitrix приходят в `promoGroups`: `all` сразу строками с `gift`, `one` как `giftOptions`, выбранный подарок — по `promoGroup`. После пересчёта вызывается `onBasketCalculated` с `ORDER`, `PAYLOAD` и `GIFTS`; последний успешный результат с массивом `GIFTS` заменяет строки подарка, а с `BONUS_QUOTE` (`canSpend`, `lines` по id позиции корзины) заполняет `bonuses.canSpend` в ответе и на строках. Баланс при этом не меняется. Подарочные карты не применяются.

## События модуля

Все события модуля: `new Event('bx.imshop.integration', '<name>', [...])`. Где ответ читается — последний `EventResult::SUCCESS` с нужным ключом побеждает.

| Событие | Параметры | Результат (`EventResult::SUCCESS`) |
|---------|-----------|-------------------------------------|
| `onBasketCalculated` | `ORDER`, `PAYLOAD`, `GIFTS` | `GIFTS` — замена строк подарка; `BONUS_QUOTE` — `{canSpend: float (>=0), lines: array<int, float>}` (id позиции корзины → лимит; для квоты читать `PAYLOAD['authorizedBonuses']`) |
| `onOrderBeforeSave` | `ORDER`, `PAYLOAD` | не читается |
| `onOrderBuyerCreated` | `USER_ID` | не читается |
| `onUserRegistered` | `USER_ID` | не читается |
| `onUserAuthorized` | `USER_ID` | не читается |
| `onUserProfileBuild` | `USER`, `USER_ID` | `USER` — замена объекта профиля |
| `onTechnicalEmailCheck` | `EMAIL` | `TECHNICAL` — `true` скрывает / отклоняет email |
| `onOtpAvailabilityCheck` | _(пусто)_ | `ERROR` — непустая строка блокирует OTP |
| `onOtpRegistrationDataBuild` | `RESPONSE`, `PAYLOAD` | `RESPONSE` — замена `dataRequired` / `dataOptional` |
| `onPaymentCreate` | `ORDER`, `PAYMENT`, `SERVICE`, `ACTION_FILE`, `PAYLOAD` | `RESULT` — тело ответа webhook |
| `onPaymentCapture` | `ORDER`, `PAYMENT`, `SERVICE`, `ACTION_FILE`, `PAYLOAD`, `PAYMENT_ID` | `RESULT` — тело ответа webhook |
| `onOrderStatusIncoming` | `ORDER`, `PAYLOAD`, `RESPONSE` | `RESPONSE` — замена ответа |
| `onOrderStatusSyncBuild` | `ORDER`, `STATUS_ID`, `CANCELED`, `PAYLOAD`, `SEND` | `PAYLOAD` и/или `SEND` |
| `onOrderHistoryItemBuild` | `ORDER`, `ITEM` | `ITEM` — замена строки истории |
| `onAvailabilityWarehousesBuild` | `CITY`, `WAREHOUSES`, `AVAILABILITY` | `WAREHOUSES` + `AVAILABILITY` |
| `onPickupLocationsBuild` | `DELIVERY_ID`, `DELIVERY_CLASS`, `DELIVERY_NAME`, `LOCATIONS`, `CITY`, `LOCATION_CODE`, `PRICE`, `MIN`, `TIME_LABEL`, `LAT`, `LON`, `ORDER` | `LOCATIONS` — замена списка точек |

Сайт-специфичная логика (бонусы, лояльность, Aspro OTP, хуки `UserAddEvents`) живёт в `local/php_interface/`: подпишитесь на события выше. Для бывшего `onAfterUserRegister` нужны оба события — `onUserRegistered` (OTP) и `onOrderBuyerCreated` (оформление заказа).

## Тесты

Локальный прогон без Bitrix и без Composer (нужны PHP с расширениями `mbstring` и `json`):

```bash
php tests/run.php
```

Раннер подключает минимальные D7-stubs из `tests/stubs/` и гоняет `tests/*Test.php`. CI на GitHub Actions повторяет `php -l` по всем `.php` и этот же прогон.
