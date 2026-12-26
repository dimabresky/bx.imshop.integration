<?php

/**
 * Admin settings page for bx.imshop.integration.
 */

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bx\Imshop\Integration\Config;
use Bx\Imshop\Integration\Sale\OrderStatusSync;
use Bx\Imshop\Integration\Sale\StatusSyncSettings;

global $APPLICATION;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

Loc::loadMessages(__FILE__);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$mid = 'bx.imshop.integration';
$MODULE_RIGHT = $APPLICATION->GetGroupRight($mid);
if ($MODULE_RIGHT < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

if (!Loader::includeModule($mid)) {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

$actionMessage = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $MODULE_RIGHT >= 'W'
    && check_bitrix_sessid()
    && !empty($_REQUEST['Update'])
) {
    Option::set($mid, 'enabled', !empty($_REQUEST['enabled']) ? 'Y' : 'N');
    Option::set($mid, 'api_key', trim((string) ($_REQUEST['api_key'] ?? '')));
    Option::set($mid, 'site_id', trim((string) ($_REQUEST['site_id'] ?? '')));
    Option::set($mid, 'person_type_id', (string) max(0, (int) ($_REQUEST['person_type_id'] ?? 0)));
    Option::set($mid, 'person_type_legal_id', (string) max(0, (int) ($_REQUEST['person_type_legal_id'] ?? 0)));
    Option::set($mid, 'logging', !empty($_REQUEST['logging']) ? 'Y' : 'N');
    Option::set($mid, 'logging_secrets', !empty($_REQUEST['logging_secrets']) ? 'Y' : 'N');
    Option::set($mid, 'stores_require_all_products', !empty($_REQUEST['stores_require_all_products']) ? 'Y' : 'N');
    Option::set($mid, 'status_sync_url', trim((string) ($_REQUEST['status_sync_url'] ?? '')));
    Option::set($mid, 'status_sync_token', trim((string) ($_REQUEST['status_sync_token'] ?? '')));
    if (Loader::includeModule('sale')) {
        Option::set($mid, 'pickup_delivery_ids', implode(',', pickupDeliveryIdsFromRequest()));
        $statusSyncPosted = $_REQUEST['status_sync'] ?? [];
        StatusSyncSettings::saveFromRequest(
            is_array($statusSyncPosted) ? $statusSyncPosted : [],
            StatusSyncSettings::orderStatusNames()
        );
    }
    if (Loader::includeModule('catalog')) {
        Option::set($mid, 'online_store_ids', implode(',', onlineStoreIdsFromRequest()));
    }
    OrderStatusSync::installHandler();
    $actionMessage = (string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_SAVED');
}

$enabled = Option::get($mid, 'enabled', 'Y') === 'Y';
$apiKey = (string) Option::get($mid, 'api_key', '');
$siteId = (string) Option::get($mid, 'site_id', '');
$personTypeId = (string) Option::get($mid, 'person_type_id', '0');
$personTypeLegalId = (string) Option::get($mid, 'person_type_legal_id', '0');
$logging = Option::get($mid, 'logging', 'N') === 'Y';
$loggingSecrets = Option::get($mid, 'logging_secrets', 'N') === 'Y';
$storesRequireAllProducts = Option::get($mid, 'stores_require_all_products', 'N') === 'Y';
$statusSyncUrl = (string) Option::get($mid, 'status_sync_url', '');
$statusSyncToken = (string) Option::get($mid, 'status_sync_token', '');
$pickupDeliveryIds = array_fill_keys(Config::pickupDeliveryIds(), true);
$deliveryServices = activeDeliveryServices();
$onlineStoreIds = array_fill_keys(Config::onlineStoreIds(), true);
$catalogStores = catalogStores();
$saleLoaded = Loader::includeModule('sale');
$orderStatuses = $saleLoaded ? StatusSyncSettings::orderStatusNames() : [];
$statusSyncSettings = StatusSyncSettings::load();

$APPLICATION->SetTitle((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_TITLE'));

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

if ($actionMessage !== '') {
    CAdminMessage::ShowMessage([
        'MESSAGE' => $actionMessage,
        'TYPE' => 'OK',
    ]);
}
$tabs = [
    [
        'DIV' => 'bx_imshop_main',
        'TAB' => (string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_TAB_MAIN'),
        'TITLE' => (string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_TAB_MAIN'),
    ],
    [
        'DIV' => 'bx_imshop_statuses',
        'TAB' => (string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_TAB_STATUSES'),
        'TITLE' => (string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_TAB_STATUSES'),
    ],
];
$tabControl = new CAdminTabControl('bxImshopOptions', $tabs);
$tabControl->Begin();
?>
<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= htmlspecialcharsbx($mid) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->BeginNextTab(); ?>
        <tr>
            <td width="40%"><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_ENABLED')) ?></td>
            <td><input type="checkbox" name="enabled" value="Y"<?= $enabled ? ' checked' : '' ?>></td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_API_KEY')) ?></td>
            <td>
                <input type="password" name="api_key" value="<?= htmlspecialcharsbx($apiKey) ?>" size="50" autocomplete="off">
                <div class="adm-info-message-wrap" style="margin-top:8px;">
                    <?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_API_KEY_HINT')) ?>
                </div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_SITE_ID')) ?></td>
            <td>
                <input type="text" name="site_id" value="<?= htmlspecialcharsbx($siteId) ?>" size="10">
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_SITE_ID_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_PERSON_TYPE')) ?></td>
            <td>
                <input type="number" min="0" name="person_type_id" value="<?= htmlspecialcharsbx($personTypeId) ?>">
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_PERSON_TYPE_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_PERSON_TYPE_LEGAL')) ?></td>
            <td>
                <input type="number" min="0" name="person_type_legal_id" value="<?= htmlspecialcharsbx($personTypeLegalId) ?>">
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_PERSON_TYPE_LEGAL_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_ONLINE_STORES')) ?></td>
            <td>
                <select name="online_store_ids[]" multiple size="8">
                    <?php foreach ($catalogStores as $storeId => $storeName) { ?>
                        <option value="<?= (int) $storeId ?>"<?= isset($onlineStoreIds[$storeId]) ? ' selected' : '' ?>>
                            <?= htmlspecialcharsbx($storeId . ' — ' . $storeName) ?>
                        </option>
                    <?php } ?>
                </select>
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_ONLINE_STORES_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_PICKUP_DELIVERIES')) ?></td>
            <td>
                <select name="pickup_delivery_ids[]" multiple size="8">
                    <?php foreach ($deliveryServices as $deliveryId => $deliveryName) { ?>
                        <option value="<?= (int) $deliveryId ?>"<?= isset($pickupDeliveryIds[$deliveryId]) ? ' selected' : '' ?>>
                            <?= htmlspecialcharsbx($deliveryId . ' — ' . $deliveryName) ?>
                        </option>
                    <?php } ?>
                </select>
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_PICKUP_DELIVERIES_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STORES_FULL_BASKET')) ?></td>
            <td>
                <input type="checkbox" name="stores_require_all_products" value="Y"<?= $storesRequireAllProducts ? ' checked' : '' ?>>
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STORES_FULL_BASKET_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_LOGGING')) ?></td>
            <td>
                <input type="checkbox" name="logging" value="Y"<?= $logging ? ' checked' : '' ?>>
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_LOGGING_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_LOGGING_SECRETS')) ?></td>
            <td>
                <input type="checkbox" name="logging_secrets" value="Y"<?= $loggingSecrets ? ' checked' : '' ?>>
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_LOGGING_SECRETS_HINT')) ?></div>
            </td>
        </tr>
    <?php $tabControl->BeginNextTab(); ?>
        <tr>
            <td width="40%"><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_SYNC_URL')) ?></td>
            <td>
                <input type="text" name="status_sync_url" value="<?= htmlspecialcharsbx($statusSyncUrl) ?>" size="60">
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_SYNC_URL_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_SYNC_TOKEN')) ?></td>
            <td>
                <input type="password" name="status_sync_token" value="<?= htmlspecialcharsbx($statusSyncToken) ?>" size="50" autocomplete="off">
                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_SYNC_TOKEN_HINT')) ?></div>
            </td>
        </tr>
        <tr>
            <td colspan="2"><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUSES_HINT')) ?></td>
        </tr>
        <tr>
            <td colspan="2"><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_MESSAGE_HINT')) ?></td>
        </tr>
        <?php if (!$saleLoaded) { ?>
            <tr>
                <td colspan="2"><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_SALE_MISSING')) ?></td>
            </tr>
        <?php } else { ?>
            <tr>
                <td colspan="2">
                    <table class="internal" style="width:100%;">
                        <tr class="heading">
                            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_COL_STATUS')) ?></td>
                            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_COL_CODE')) ?></td>
                            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_COL_SYNC')) ?></td>
                            <td><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_COL_MESSAGE')) ?></td>
                        </tr>
                        <?php
                        $cancel = $statusSyncSettings['cancel'];
                        $cancelCode = (string) $cancel['code'];
                        $cancelMessage = (string) $cancel['message'];
                        $cancelEnabled = !empty($cancel['enabled']);
                        ?>
                        <tr>
                            <td>
                                <?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_CANCEL_ROW')) ?>
                                <div><?= htmlspecialcharsbx((string) Loc::getMessage('BX_IMSHOP_INTEGRATION_OPTIONS_STATUS_CANCEL_ROW_HINT')) ?></div>
                            </td>
                            <td>
                                <input
                                    type="text"
                                    name="status_sync[cancel][code]"
                                    value="<?= htmlspecialcharsbx($cancelCode) ?>"
                                    size="8"
                                    maxlength="<?= (int) StatusSyncSettings::CODE_MAX ?>"
                                >
                            </td>
                            <td>
                                <input type="checkbox" name="status_sync[cancel][enabled]" value="Y"<?= $cancelEnabled ? ' checked' : '' ?>>
                            </td>
                            <td>
                                <input
                                    type="text"
                                    name="status_sync[cancel][message]"
                                    value="<?= htmlspecialcharsbx($cancelMessage) ?>"
                                    size="50"
                                    maxlength="<?= (int) StatusSyncSettings::MESSAGE_MAX ?>"
                                    placeholder="<?= htmlspecialcharsbx(StatusSyncSettings::CANCEL_FALLBACK_MESSAGE) ?>"
                                >
                            </td>
                        </tr>
                        <?php foreach ($orderStatuses as $statusId => $statusName) {
                            $row = $statusSyncSettings['statuses'][$statusId] ?? ['enabled' => false, 'message' => ''];
                            $enabled = !empty($row['enabled']);
                            $message = (string) ($row['message'] ?? '');
                            ?>
                            <tr>
                                <td>
                                    <?= htmlspecialcharsbx((string) $statusId) ?>
                                    <div><?= htmlspecialcharsbx((string) $statusName) ?></div>
                                </td>
                                <td><?= htmlspecialcharsbx(mb_strtolower((string) $statusId)) ?></td>
                                <td>
                                    <input
                                        type="checkbox"
                                        name="status_sync[statuses][<?= htmlspecialcharsbx((string) $statusId) ?>][enabled]"
                                        value="Y"<?= $enabled ? ' checked' : '' ?>
                                    >
                                </td>
                                <td>
                                    <input
                                        type="text"
                                        name="status_sync[statuses][<?= htmlspecialcharsbx((string) $statusId) ?>][message]"
                                        value="<?= htmlspecialcharsbx($message) ?>"
                                        size="50"
                                        maxlength="<?= (int) StatusSyncSettings::MESSAGE_MAX ?>"
                                        placeholder="<?= htmlspecialcharsbx((string) $statusName) ?>"
                                    >
                                </td>
                            </tr>
                        <?php } ?>
                    </table>
                </td>
            </tr>
        <?php } ?>
    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="Update" value="<?= htmlspecialcharsbx((string) Loc::getMessage('MAIN_SAVE')) ?>" class="adm-btn-save">
    <?php $tabControl->End(); ?>
</form>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';

/**
 * @return list<int>
 */
function onlineStoreIdsFromRequest(): array
{
    return positiveIdsFromRequest('online_store_ids');
}

/**
 * @return list<int>
 */
function pickupDeliveryIdsFromRequest(): array
{
    return positiveIdsFromRequest('pickup_delivery_ids');
}

/**
 * @return list<int>
 */
function positiveIdsFromRequest(string $name): array
{
    $picked = $_REQUEST[$name] ?? [];
    if (!is_array($picked)) {
        return [];
    }

    $ids = [];
    foreach ($picked as $id) {
        if (is_numeric($id) && (int) $id > 0) {
            $ids[] = (int) $id;
        }
    }

    return array_values(array_unique($ids));
}

/**
 * @return array<int, string>
 */
function catalogStores(): array
{
    if (!Loader::includeModule('catalog')) {
        return [];
    }

    $stores = [];
    $dbList = \CCatalogStore::GetList(
        ['SORT' => 'ASC', 'TITLE' => 'ASC', 'ID' => 'ASC'],
        [
            'ACTIVE' => 'Y',
            '+SITE_ID' => Config::getSiteId(),
        ],
        false,
        false,
        ['ID', 'TITLE']
    );
    if (!is_object($dbList)) {
        return [];
    }

    while ($store = $dbList->Fetch()) {
        if (!is_array($store)) {
            continue;
        }
        $id = (int) ($store['ID'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $stores[$id] = trim((string) ($store['TITLE'] ?? ''));
    }

    return $stores;
}

/**
 * @return array<int, string>
 */
function activeDeliveryServices(): array
{
    if (!Loader::includeModule('sale')) {
        return [];
    }

    $services = [];
    $rows = \Bitrix\Sale\Delivery\Services\Table::getList([
        'select' => ['ID', 'NAME'],
        'filter' => ['=ACTIVE' => 'Y'],
        'order' => ['SORT' => 'ASC', 'NAME' => 'ASC'],
    ]);
    while ($row = $rows->fetch()) {
        if (!is_array($row)) {
            continue;
        }
        $id = (int) ($row['ID'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $services[$id] = trim((string) ($row['NAME'] ?? ''));
    }

    return $services;
}
