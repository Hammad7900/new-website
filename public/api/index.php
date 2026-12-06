<?php
/**
 * Hostinger PHP Backend for CJ Dropshipping API
 * Handles Hostinger PHP API routes for CJ products/orders, admin auth, and store settings.
 */

// Allow CORS from any origin
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, CJ-Access-Token, X-Admin-Password');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$configFile = __DIR__ . '/config.php';
$appConfig = is_file($configFile) ? (require $configFile) : [];
$CJ_API_KEY = getenv('CJ_API_KEY') ?: ($appConfig['cj_api_key'] ?? 'CJ5799036@api@68240b5fc55f4b8db42e75c858c29b05');
$ADMIN_PASSWORD = getenv('ADMIN_PASSWORD') ?: ($appConfig['admin_password'] ?? 'admin123');
$ADMIN_AUTH_DISABLED = true; // Temporary: admin routes are open until this is turned off.
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
$endpoint = isset($_GET['endpoint']) ? $_GET['endpoint'] : '';

function sendJson($status, $payload) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
}

function whopMetadataValue($record, $key) {
    if (!is_array($record)) return '';
    $metadataCandidates = [
        $record['metadata'] ?? null,
        $record['payment']['metadata'] ?? null,
        $record['membership']['metadata'] ?? null,
        $record['checkout_session']['metadata'] ?? null,
        $record['order']['metadata'] ?? null,
    ];
    foreach ($metadataCandidates as $metadata) {
        if (is_array($metadata) && isset($metadata[$key]) && is_scalar($metadata[$key])) {
            return trim((string)$metadata[$key]);
        }
    }
    return '';
}

function matchPendingWhopOrder($pendingOrders, $planId, $orderId, $buyerEmail) {
    if (!is_array($pendingOrders)) return null;
    $orderId = trim((string)$orderId);
    $planId = trim((string)$planId);
    $buyerEmail = strtolower(trim((string)$buyerEmail));
    if ($orderId !== '') {
        foreach ($pendingOrders as $pending) {
            if (trim((string)($pending['id'] ?? '')) === $orderId) return $pending;
        }
    }
    if ($planId === '') return null;
    $planMatches = array_values(array_filter($pendingOrders, function ($pending) use ($planId) {
        return trim((string)($pending['whopPlanId'] ?? '')) === $planId;
    }));
    if ($buyerEmail !== '') {
        $emailMatches = array_values(array_filter($planMatches, function ($pending) use ($buyerEmail) {
            return strtolower(trim((string)($pending['customer']['email'] ?? ''))) === $buyerEmail;
        }));
        if (count($emailMatches) === 1) return $emailMatches[0];
    }
    return count($planMatches) === 1 ? $planMatches[0] : null;
}

function matchWhopPaymentForOrder($payments, $order) {
    if (!is_array($payments) || !is_array($order)) return null;
    $orderId = trim((string)($order['id'] ?? ''));
    $planId = trim((string)($order['whopPlanId'] ?? ''));
    $email = strtolower(trim((string)($order['customer']['email'] ?? '')));
    foreach ($payments as $payment) {
        if ($orderId !== '' && whopMetadataValue($payment, 'order_id') === $orderId) return $payment;
    }
    $candidates = array_values(array_filter($payments, function ($payment) use ($planId) {
        return $planId !== '' && trim((string)($payment['variant_id'] ?? $payment['membership_id'] ?? '')) === $planId;
    }));
    if ($email !== '') {
        $emailMatches = array_values(array_filter($candidates ?: $payments, function ($payment) use ($email) {
            return strtolower(trim((string)($payment['customer_email'] ?? $payment['user']['email'] ?? ''))) === $email;
        }));
        if (count($emailMatches) === 1) return $emailMatches[0];
    }
    return count($candidates) === 1 ? $candidates[0] : null;
}

function loadStoreState() {
    $path = dirname(__DIR__) . '/.aura-store-data.json';
    $defaults = [
        'shippingCost' => 1.00,
        'shippingRules' => [
            'baseRate' => 1.0,
            'additionalItemRate' => 1.0,
            'tier1' => 1.0,
            'tier2' => 2.0,
            'tier3' => 3.0,
            'tier4' => 4.0,
            'tier5' => 5.0,
            'tier6' => 6.0,
            'tier7' => 7.0,
            'tier8' => 8.0,
            'tier9' => 9.0,
            'tier10' => 10.0,
            'tierBeyond10' => 1.0,
        ],
        'collections' => [
            ['id' => 'col-frontal-lace-hair', 'name' => 'Frontal Lace Hair', 'slug' => 'frontal-lace-hair', 'description' => '13x4, 13x6 & 360 HD Frontal Lace Human Hair Wigs.', 'image' => ''],
            ['id' => 'col-curly-hair', 'name' => 'Curly Hair', 'slug' => 'curly-hair', 'description' => 'Deep Wave, Water Wave & Kinky Curly Human Hair Wigs.', 'image' => ''],
            ['id' => 'col-straight-hair', 'name' => 'Straight Hair', 'slug' => 'straight-hair', 'description' => 'Silky Straight & Yaki Straight Human Hair Wigs.', 'image' => ''],
            ['id' => 'col-closure-wigs', 'name' => 'Closure Wigs', 'slug' => 'closure-wigs', 'description' => '5x5, 6x6 & 7x7 HD Lace Closure Wigs.', 'image' => ''],
            ['id' => 'col-color-wigs', 'name' => 'Color Wigs', 'slug' => 'color-wigs', 'description' => 'Burgundy, Honey Blonde, Highlight & Ombre Human Hair Wigs.', 'image' => ''],
        ],
        'adminPassword' => '',
        'adminMasterKey' => '',
        'adminAuthRequired' => false,
        'coupons' => [],
        'orders' => [],
        'products' => [],
        'contactEmail' => 'concierge@auraatelier.com',
        'contactPhone' => '+1 (800) AURA-LUX',
        'contactHours' => 'Mon–Fri, 9am–6pm EST',
        'inquiries' => [],
        'abandonedCheckouts' => [],
        'pendingWhopOrders' => [],
        'cjProductMappings' => [],
        'catalogImportedKey' => '',
        'nextOrderNumber' => 1000,
    ];
    if (!is_file($path)) return $defaults;
    $state = json_decode(@file_get_contents($path), true);
    if (!is_array($state)) return $defaults;
    $merged = array_merge($defaults, $state);
    if (isset($state['collections']) && is_array($state['collections'])) {
        $merged['collections'] = array_values($state['collections']);
    }
    return $merged;
}

function allocateNextOrderNumber(&$state) {
    $next = isset($state['nextOrderNumber']) ? (int)$state['nextOrderNumber'] : 1000;
    if ($next < 1000) $next = 1000;
    $used = [];
    $maxNumeric = 999;
    foreach (($state['orders'] ?? []) as $o) {
        $oid = trim((string)($o['id'] ?? ''));
        if ($oid !== '') {
            $used[$oid] = true;
            if (preg_match('/^\d+$/', $oid) && (int)$oid > $maxNumeric) {
                $maxNumeric = (int)$oid;
            }
        }
    }
    foreach (($state['pendingWhopOrders'] ?? []) as $po) {
        $poid = trim((string)($po['id'] ?? ''));
        if ($poid !== '') {
            $used[$poid] = true;
            if (preg_match('/^\d+$/', $poid) && (int)$poid > $maxNumeric) {
                $maxNumeric = (int)$poid;
            }
        }
    }
    if ($next <= $maxNumeric) {
        $next = $maxNumeric + 1;
    }
    while (!empty($used[(string)$next])) {
        $next++;
    }
    $state['nextOrderNumber'] = $next + 1;
    saveStoreState(['nextOrderNumber' => $state['nextOrderNumber']]);
    return (string)$next;
}

function orderStatusPriority($status) {
    $s = strtoupper(trim((string)$status));
    if ($s === 'DISPATCHED') return 60;
    if ($s === 'CJ ORDER CREATED' || $s === 'PLACED_ON_CJ') return 50;
    if ($s === 'PAID') return 40;
    if ($s === 'CJ ERROR') return 35;
    if ($s === 'PAYMENT_REVIEW') return 20;
    return 10;
}

function mergeDuplicateOrders($a, $b) {
    // Keep the one with higher fulfillment/payment priority as base, then enrich missing fields from the other
    $aPri = orderStatusPriority($a['status'] ?? '');
    $bPri = orderStatusPriority($b['status'] ?? '');
    // Prefer entry with cjOrderId or whopPaymentId when status priority ties
    if ($aPri === $bPri) {
        $aScore = (!empty($a['cjOrderId']) ? 4 : 0) + (!empty($a['whopPaymentId']) ? 2 : 0) + (!empty($a['couponCode']) ? 1 : 0);
        $bScore = (!empty($b['cjOrderId']) ? 4 : 0) + (!empty($b['whopPaymentId']) ? 2 : 0) + (!empty($b['couponCode']) ? 1 : 0);
        $primary = ($bScore > $aScore) ? $b : $a;
        $secondary = ($bScore > $aScore) ? $a : $b;
    } else {
        $primary = ($bPri > $aPri) ? $b : $a;
        $secondary = ($bPri > $aPri) ? $a : $b;
    }

    $merged = $primary;
    foreach (['whopPaymentId', 'whopPlanId', 'whopBuyer', 'paidAt', 'cjOrderId', 'cjTrackingNumber', 'cjStatus', 'couponCode'] as $k) {
        if (empty($merged[$k]) && !empty($secondary[$k])) {
            $merged[$k] = $secondary[$k];
        }
    }
    if ((float)($merged['discountAmount'] ?? 0) <= 0 && (float)($secondary['discountAmount'] ?? 0) > 0) {
        $merged['discountAmount'] = $secondary['discountAmount'];
    }
    // Prefer real payment method (e.g. Visa/Mastercard) over generic "Embedded Confirmed"
    $pmPrimary = (string)($merged['paymentMethod'] ?? '');
    $pmSecondary = (string)($secondary['paymentMethod'] ?? '');
    if ((stripos($pmPrimary, 'Embedded Confirmed') !== false || stripos($pmPrimary, 'awaiting') !== false || $pmPrimary === '')
        && $pmSecondary !== '' && stripos($pmSecondary, 'Embedded Confirmed') === false) {
        $merged['paymentMethod'] = $pmSecondary;
    }
    // Prefer real catalog items over placeholder "Order Payment" / "Whop Product"
    $pItems = $merged['items'] ?? [];
    $sItems = $secondary['items'] ?? [];
    $pGeneric = empty($pItems) || (($pItems[0]['name'] ?? '') === 'Order Payment' || ($pItems[0]['name'] ?? '') === 'Whop Product');
    $sGeneric = empty($sItems) || (($sItems[0]['name'] ?? '') === 'Order Payment' || ($sItems[0]['name'] ?? '') === 'Whop Product');
    if ($pGeneric && !$sGeneric) {
        $merged['items'] = $sItems;
    }
    // Prefer fuller customer / shipping info
    foreach (['name', 'email', 'phone'] as $ck) {
        if (empty($merged['customer'][$ck]) && !empty($secondary['customer'][$ck])) {
            $merged['customer'][$ck] = $secondary['customer'][$ck];
        }
    }
    foreach (['street', 'city', 'state', 'zip', 'country', 'countryCode'] as $sk) {
        if (empty($merged['shippingAddress'][$sk]) && !empty($secondary['shippingAddress'][$sk])) {
            $merged['shippingAddress'][$sk] = $secondary['shippingAddress'][$sk];
        }
    }
    // Clear stale CJ error if primary already has cjOrderId or status is PAID/DISPATCHED
    if (!empty($merged['cjOrderId'])) {
        unset($merged['cjError'], $merged['cjErrorAt']);
    }
    return $merged;
}

function deduplicateAndSortOrders(&$state, $persist = false) {
    $orders = $state['orders'] ?? [];
    if (!is_array($orders)) $orders = [];
    $originalCount = count($orders);
    $originalJson = json_encode($orders);

    $unique = [];
    $byId = [];
    $byPayId = [];

    foreach ($orders as $ord) {
        if (!is_array($ord)) continue;
        $oid = trim((string)($ord['id'] ?? ''));
        $payId = trim((string)($ord['whopPaymentId'] ?? ''));

        $matchIdx = null;
        if ($oid !== '' && isset($byId[$oid])) {
            $matchIdx = $byId[$oid];
        } elseif ($payId !== '' && isset($byPayId[$payId])) {
            $matchIdx = $byPayId[$payId];
        } else {
            // Merge same-customer orders created within 10 minutes (e.g. Embedded Confirmed + Whop Card Sync)
            $cEmail = strtolower(trim((string)($ord['customer']['email'] ?? '')));
            $cName  = strtolower(trim((string)($ord['customer']['name'] ?? '')));
            $cTime  = strtotime((string)($ord['createdAt'] ?? '')) ?: 0;
            $cPm    = (string)($ord['paymentMethod'] ?? '');
            foreach ($unique as $uIdx => $uOrd) {
                $uEmail = strtolower(trim((string)($uOrd['customer']['email'] ?? '')));
                $uName  = strtolower(trim((string)($uOrd['customer']['name'] ?? '')));
                $uTime  = strtotime((string)($uOrd['createdAt'] ?? '')) ?: 0;
                $uPm    = (string)($uOrd['paymentMethod'] ?? '');
                $sameCustomer = ($cEmail !== '' && $cEmail === $uEmail) || ($cName !== '' && $cName === $uName);
                $closeInTime = ($cTime > 0 && $uTime > 0 && abs($cTime - $uTime) <= 600);
                $oneEmbedded = (stripos($cPm, 'Embedded Confirmed') !== false || stripos($uPm, 'Embedded Confirmed') !== false);
                if ($sameCustomer && $closeInTime && $oneEmbedded) {
                    $matchIdx = $uIdx;
                    break;
                }
            }
        }

        if ($matchIdx !== null) {
            $unique[$matchIdx] = mergeDuplicateOrders($unique[$matchIdx], $ord);
            $mergedId = trim((string)($unique[$matchIdx]['id'] ?? ''));
            $mergedPay = trim((string)($unique[$matchIdx]['whopPaymentId'] ?? ''));
            if ($mergedId !== '') $byId[$mergedId] = $matchIdx;
            if ($mergedPay !== '') $byPayId[$mergedPay] = $matchIdx;
        } else {
            $idx = count($unique);
            if ($oid !== '') $ord['id'] = $oid;
            $unique[] = $ord;
            if ($oid !== '') $byId[$oid] = $idx;
            if ($payId !== '') $byPayId[$payId] = $idx;
        }
    }

    // Sort strictly descending: numeric IDs (1012 > 1011 > 1004) first, then legacy IDs by createdAt desc
    usort($unique, function ($a, $b) {
        $idA = trim((string)($a['id'] ?? ''));
        $idB = trim((string)($b['id'] ?? ''));
        $numA = preg_match('/^\d+$/', $idA) ? (int)$idA : null;
        $numB = preg_match('/^\d+$/', $idB) ? (int)$idB : null;

        if ($numA !== null && $numB !== null) {
            if ($numA !== $numB) return $numB <=> $numA;
        } elseif ($numA !== null) {
            return -1; // Sequential numeric IDs appear above legacy ORD-... IDs
        } elseif ($numB !== null) {
            return 1;
        }

        $tA = strtotime((string)($a['createdAt'] ?? '')) ?: 0;
        $tB = strtotime((string)($b['createdAt'] ?? '')) ?: 0;
        if ($tA !== $tB) return $tB <=> $tA;
        return strcmp($idB, $idA);
    });

    $state['orders'] = $unique;
    $changed = ($originalCount !== count($unique)) || (json_encode($unique) !== $originalJson);

    // Ensure nextOrderNumber stays ahead of all existing numeric order IDs
    $maxNum = 999;
    foreach ($unique as $o) {
        $oid = trim((string)($o['id'] ?? ''));
        if (preg_match('/^\d+$/', $oid) && (int)$oid > $maxNum) {
            $maxNum = (int)$oid;
        }
    }
    $curNext = (int)($state['nextOrderNumber'] ?? 1000);
    $nextChanged = false;
    if ($curNext <= $maxNum) {
        $state['nextOrderNumber'] = $maxNum + 1;
        $nextChanged = true;
    }

    if ($persist && ($changed || $nextChanged)) {
        $patch = ['orders' => $unique];
        if ($nextChanged) $patch['nextOrderNumber'] = $state['nextOrderNumber'];
        // Remove paid customers from abandonedCheckouts so Overview & Abandoned counts stay accurate
        $paidEmails = [];
        foreach ($unique as $o) {
            $em = strtolower(trim((string)($o['customer']['email'] ?? '')));
            if ($em !== '') $paidEmails[$em] = true;
        }
        if (!empty($state['abandonedCheckouts']) && !empty($paidEmails)) {
            $filteredAb = array_values(array_filter($state['abandonedCheckouts'], function ($ab) use ($paidEmails) {
                $em = strtolower(trim((string)($ab['email'] ?? '')));
                return $em === '' || empty($paidEmails[$em]);
            }));
            if (count($filteredAb) !== count($state['abandonedCheckouts'])) {
                $state['abandonedCheckouts'] = $filteredAb;
                $patch['abandonedCheckouts'] = $filteredAb;
            }
        }
        saveStoreState($patch);
    }
    return $unique;
}

function deduplicateProducts($items) {
    $seenIds = [];
    $seenNames = [];
    $out = [];
    foreach ($items as $p) {
        if (!is_array($p)) continue;
        $pid = trim((string)($p['id'] ?? ''));
        $normName = strtolower(preg_replace('/\s+/', ' ', trim((string)($p['name'] ?? ''))));
        if ($pid === '' || $normName === '') continue;
        if (isset($seenIds[$pid]) || isset($seenNames[$normName])) continue;
        $seenIds[$pid] = true;
        $seenNames[$normName] = true;
        $out[] = $p;
    }
    return $out;
}

function maybeApplyCatalogImport($state) {
    $importKey = 'only_new_196_v5';
    $importFile = __DIR__ . '/import_catalog.json';
    if (($state['catalogImportedKey'] ?? '') === $importKey || !is_file($importFile)) {
        return $state;
    }
    $decoded = json_decode(@file_get_contents($importFile), true);
    if (!is_array($decoded) || count($decoded) === 0) {
        return $state;
    }

    // Update collectionSlug & category on existing matching items (preserves CJ VIDs & listedAt)
    $catalogById = [];
    foreach ($decoded as $item) {
        if (!empty($item['id'])) $catalogById[$item['id']] = $item;
    }
    $existingProducts = is_array($state['products'] ?? null) ? $state['products'] : [];
    // Remove only products from the previous bundled demo catalog. Keep all
    // unrelated/admin-created products and every other saved store setting.
    $legacyIdsFile = __DIR__ . '/legacy_catalog_ids.json';
    $legacyIds = is_file($legacyIdsFile) ? json_decode(@file_get_contents($legacyIdsFile), true) : [];
    $legacyIdSet = array_fill_keys(is_array($legacyIds) ? $legacyIds : [], true);
    $existingProducts = array_values(array_filter($existingProducts, function ($product) use ($legacyIdSet) {
        return empty($legacyIdSet[(string)($product['id'] ?? '')]);
    }));
    foreach ($existingProducts as &$ep) {
        $epId = $ep['id'] ?? '';
        if ($epId !== '' && isset($catalogById[$epId])) {
            $ep['collectionSlug'] = $catalogById[$epId]['collectionSlug'] ?? ($ep['collectionSlug'] ?? '');
            $ep['category'] = $catalogById[$epId]['category'] ?? ($ep['category'] ?? '');
        }
    }
    unset($ep);

    $clean = deduplicateProducts($decoded);
    foreach ($clean as &$prod) {
        if (empty($prod['listedAt'])) $prod['listedAt'] = gmdate('c');
    }
    unset($prod);

    // Replace collections with clean curlygrily hair collections matching the 196 products.
    $collections = [
        ['id' => 'col-frontal-lace-hair', 'slug' => 'frontal-lace-hair', 'name' => 'Frontal Lace Hair', 'description' => '13x4, 13x6 & 360 HD Frontal Lace Human Hair Wigs.', 'image' => ''],
        ['id' => 'col-curly-hair', 'slug' => 'curly-hair', 'name' => 'Curly Hair', 'description' => 'Deep Wave, Water Wave & Kinky Curly Human Hair Wigs.', 'image' => ''],
        ['id' => 'col-straight-hair', 'slug' => 'straight-hair', 'name' => 'Straight Hair', 'description' => 'Silky Straight & Yaki Straight Human Hair Wigs.', 'image' => ''],
        ['id' => 'col-closure-wigs', 'slug' => 'closure-wigs', 'name' => 'Closure Wigs', 'description' => '5x5, 6x6 & 7x7 HD Lace Closure Wigs.', 'image' => ''],
        ['id' => 'col-color-wigs', 'slug' => 'color-wigs', 'name' => 'Color Wigs', 'description' => 'Burgundy, Honey Blonde, Highlight & Ombre Human Hair Wigs.', 'image' => ''],
    ];

    return saveStoreState([
        'products' => $clean,
        'collections' => $collections,
        'catalogImportedKey' => $importKey,
    ]);
}

function mapCjProductDetail($item, $productId, $price) {
    $price = round((float)$price, 2);
    $images = $item['productImageSet'] ?? [];
    if (is_string($images)) $images = json_decode($images, true) ?: [$images];
    if (!is_array($images)) $images = [];
    $images = array_values(array_filter($images, function($image) { return is_string($image) && $image !== ''; }));
    if (count($images) === 0 && !empty($item['bigImage'])) $images[] = $item['bigImage'];
    $variants = array_values(array_map(function($v) use ($price) {
        $inventory = array_sum(array_map(function($entry) { return (int)($entry['totalInventory'] ?? 0); }, $v['inventories'] ?? []));
        return [
            'vid' => $v['vid'] ?? '',
            'name' => $v['variantNameEn'] ?? $v['variantKeyEn'] ?? $v['variantKey'] ?? $v['variantName'] ?? ($v['variantSku'] ?? ''),
            'sku' => $v['variantSku'] ?? '',
            'price' => $price,
            'stock' => $inventory
        ];
    }, array_filter($item['variants'] ?? [], function($variant) { return !empty($variant['vid']); })));
    return [
        'id' => $item['pid'] ?? $productId,
        'name' => $item['productNameEn'] ?? $item['productName'] ?? '',
        'price' => $price,
        'compareAtPrice' => 0,
        'images' => $images,
        'description' => $item['description'] ?? '',
        'category' => $item['categoryName'] ?? '',
        'sku' => $item['productSku'] ?? '',
        'stock' => array_sum(array_column($variants, 'stock')),
        'rating' => 0,
        'reviewsCount' => 0,
        'variants' => $variants
    ];
}

function saveStoreState($changes) {
    $path = dirname(__DIR__) . '/.aura-store-data.json';
    $lock = fopen($path . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Could not lock store settings.');
    $state = loadStoreState();
    $state = array_merge($state, $changes);
    $ok = file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    flock($lock, LOCK_UN);
    fclose($lock);
    if ($ok === false) throw new RuntimeException('Could not write store settings. Check PHP folder permissions.');
    return $state;
}

function adminPasswordIsValid($expected) {
    $state = loadStoreState();
    if (empty($state['adminAuthRequired']) || empty($state['adminPassword'])) {
        return true;
    }
    $provided = $_SERVER['HTTP_X_ADMIN_PASSWORD'] ?? '';
    return $provided !== '' && hash_equals((string)$state['adminPassword'], $provided);
}

// Robust HTTP POST helper with SSL compatibility for Hostinger
function sendJsonPost($url, $data, $headers = []) {
    if (!function_exists('curl_init')) {
        // Fallback to file_get_contents if curl is not installed
        $opts = [
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
                'content' => json_encode($data),
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ]
        ];
        $ctx = stream_context_create($opts);
        $res = @file_get_contents($url, false, $ctx);
        return $res ? json_decode($res, true) : null;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    $defaultHeaders = ['Content-Type: application/json'];
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($defaultHeaders, $headers));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    $response = curl_exec($ch);
    curl_close($ch);
        return is_string($response) ? json_decode($response, true) : null;
}

function sendJsonPatch($url, $data, $headers = []) {
    $requestHeaders = array_merge(['Content-Type: application/json'], $headers);
    if (!function_exists('curl_init')) {
        $context = stream_context_create([
            'http' => [
                'method' => 'PATCH',
                'header' => implode("\r\n", $requestHeaders),
                'content' => json_encode($data),
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $response = @file_get_contents($url, false, $context);
        return $response ? json_decode($response, true) : null;
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    $response = curl_exec($ch);
    curl_close($ch);
    return is_string($response) ? json_decode($response, true) : null;
}

// Robust HTTP GET helper with SSL compatibility for Hostinger
function sendGet($url, $headers = []) {
    if (!function_exists('curl_init')) {
        $opts = [
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ]
        ];
        $ctx = stream_context_create($opts);
        $res = @file_get_contents($url, false, $ctx);
        return $res ? json_decode($res, true) : null;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $defaultHeaders = ['Content-Type: application/json'];
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($defaultHeaders, $headers));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    $response = curl_exec($ch);
    curl_close($ch);
    return is_string($response) ? json_decode($response, true) : null;
}

// Access Token Getter with dual-location caching (temp dir or local dir)
function getAccessToken($apiKey) {
    if (!$apiKey) return null;
    $cacheId = hash('sha256', $apiKey);
    $tempFile = sys_get_temp_dir() . '/aura_cj_token_' . $cacheId . '.json';
    $localFile = __DIR__ . '/.cj_token_' . $cacheId . '.json';
    $cacheFile = is_writable(sys_get_temp_dir()) ? $tempFile : $localFile;

    if (file_exists($cacheFile)) {
        $cached = json_decode(@file_get_contents($cacheFile), true);
        if ($cached && isset($cached['token']) && isset($cached['expiry']) && time() < ($cached['expiry'] - 300)) {
            return $cached['token'];
        }
    }

    $res = sendJsonPost('https://developers.cjdropshipping.com/api2.0/v1/authentication/getAccessToken', [
        'apiKey' => $apiKey
    ]);

    if ($res && isset($res['code']) && $res['code'] === 200 && isset($res['data']['accessToken'])) {
        $token = $res['data']['accessToken'];
        $expiry = time() + (86400 * 15); // default 15 days
        @file_put_contents($cacheFile, json_encode(['token' => $token, 'expiry' => $expiry]));
        return $token;
    }

    return null;
}

if (str_ends_with($uri, '/admin-auth') || $endpoint === 'admin-auth') {
    $state = loadStoreState();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        sendJson(200, [
            'success' => true,
            'passwordRequired' => !empty($state['adminAuthRequired']),
            'hasPassword' => !empty($state['adminPassword']),
            'hasMasterKey' => !empty($state['adminMasterKey']),
        ]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendJson(405, ['success' => false, 'error' => 'GET or POST required.']);
    
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = $body['action'] ?? '';

    // Set Initial Password & Master Security Key
    if ($action === 'set') {
        $newPass = trim((string)($body['newPassword'] ?? ''));
        $masterKey = trim((string)($body['masterKey'] ?? ''));
        $requireAuth = isset($body['requireAuth']) ? (bool)$body['requireAuth'] : true;

        $changes = [];
        if ($newPass !== '') $changes['adminPassword'] = $newPass;
        if ($masterKey !== '') $changes['adminMasterKey'] = $masterKey;
        $changes['adminAuthRequired'] = ($requireAuth && (!empty($newPass) || !empty($state['adminPassword'])));

        $saved = saveStoreState($changes);
        sendJson(200, [
            'success' => true,
            'message' => 'Admin security settings and Master Key configured.',
            'passwordRequired' => !empty($saved['adminAuthRequired']),
            'hasMasterKey' => !empty($saved['adminMasterKey']),
        ]);
    }

    // Change Password (PROTECTED by Master Security Key)
    if ($action === 'change') {
        if (!empty($state['adminMasterKey'])) {
            $providedKey = trim((string)($body['masterKey'] ?? ''));
            if ($providedKey === '' || !hash_equals((string)$state['adminMasterKey'], $providedKey)) {
                sendJson(403, [
                    'success' => false,
                    'error' => 'Unauthorized: Incorrect Master Security Key. Password change blocked.'
                ]);
            }
        } elseif (!empty($state['adminPassword'])) {
            $curr = (string)($body['currentPassword'] ?? '');
            if (!hash_equals((string)$state['adminPassword'], $curr)) {
                sendJson(401, ['success' => false, 'error' => 'Current password does not match.']);
            }
        }

        $newPass = trim((string)($body['newPassword'] ?? ''));
        $newMaster = trim((string)($body['newMasterKey'] ?? ''));
        $changes = [];
        if ($newPass !== '') $changes['adminPassword'] = $newPass;
        if ($newMaster !== '') $changes['adminMasterKey'] = $newMaster;
        if (isset($body['requireAuth'])) $changes['adminAuthRequired'] = (bool)$body['requireAuth'];

        $saved = saveStoreState($changes);
        sendJson(200, [
            'success' => true,
            'message' => 'Admin password updated securely with Master Security authorization.',
            'passwordRequired' => !empty($saved['adminAuthRequired']),
        ]);
    }

    if (empty($state['adminAuthRequired']) || empty($state['adminPassword'])) {
        sendJson(200, ['success' => true, 'passwordRequired' => false]);
    }

    $provided = (string)($body['password'] ?? '');
    if (!hash_equals((string)$state['adminPassword'], $provided)) {
        sendJson(401, ['success' => false, 'error' => 'Incorrect administrator password.']);
    }
    sendJson(200, ['success' => true]);
}

// Collections Endpoint
if (str_ends_with($uri, '/collections') || $endpoint === 'collections') {
    $state = loadStoreState();
    $state = maybeApplyCatalogImport($state);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        sendJson(200, ['success' => true, 'collections' => $state['collections'] ?? []]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim((string)($body['name'] ?? ''));
        $slug = trim((string)($body['slug'] ?? ''));
        if ($slug === '' && $name !== '') {
            $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
        }
        $desc = trim((string)($body['description'] ?? ''));
        $image = trim((string)($body['image'] ?? ''));

        if ($name === '' || $slug === '') {
            sendJson(400, ['success' => false, 'error' => 'Collection name and slug are required.']);
        }

        $cols = $state['collections'] ?? [];
        $id = !empty($body['id']) ? $body['id'] : ('col-' . uniqid());
        $found = false;
        foreach ($cols as &$c) {
            if (($c['id'] ?? '') === $id || ($c['slug'] ?? '') === $slug) {
                $c['name'] = $name;
                $c['slug'] = $slug;
                $c['description'] = $desc;
                if ($image !== '' || isset($body['image'])) {
                    $c['image'] = $image;
                }
                $found = true;
                break;
            }
        }
        if (!$found) {
            $cols[] = ['id' => $id, 'name' => $name, 'slug' => $slug, 'description' => $desc, 'image' => $image];
        }
        $saved = saveStoreState(['collections' => $cols]);
        sendJson(200, ['success' => true, 'collections' => $saved['collections']]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $id = trim((string)($_GET['id'] ?? ''));
        $slug = trim((string)($_GET['slug'] ?? ''));
        $cols = array_values(array_filter($state['collections'] ?? [], function($c) use ($id, $slug) {
            return ($c['id'] ?? '') !== $id && ($c['slug'] ?? '') !== $slug;
        }));
        $saved = saveStoreState(['collections' => $cols]);
        sendJson(200, ['success' => true, 'collections' => $saved['collections']]);
    }

    sendJson(405, ['success' => false, 'error' => 'GET, POST, or DELETE required.']);
}

// Bulk catalog replace (admin only, deduplicated, preserves all collections & orders)
if ((str_ends_with($uri, '/replace-catalog') || $endpoint === 'replace-catalog') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $items = $body['products'] ?? null;
    if (!is_array($items)) {
        $importFile = __DIR__ . '/import_catalog.json';
        $items = is_file($importFile) ? (json_decode(@file_get_contents($importFile), true) ?: []) : [];
    }
    $clean = deduplicateProducts($items);
    foreach ($clean as &$prod) {
        if (empty($prod['listedAt'])) $prod['listedAt'] = gmdate('c');
    }
    unset($prod);
    $saved = saveStoreState([
        'products' => $clean,
        'catalogImportedKey' => 'hair_colors_v3',
    ]);
    sendJson(200, ['success' => true, 'total' => count($saved['products']), 'data' => $saved['products']]);
}

// The public storefront reads only products explicitly listed by the admin.
if (str_ends_with($uri, '/store-products') || $endpoint === 'store-products') {
    $state = maybeApplyCatalogImport(loadStoreState());
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $products = array_values($state['products']);
        $id = trim((string)($_GET['id'] ?? ''));
        if ($id !== '') $products = array_values(array_filter($products, function($product) use ($id) { return (string)($product['id'] ?? '') === $id; }));
        $search = strtolower(trim((string)($_GET['search'] ?? '')));
        $category = strtolower(trim((string)($_GET['category'] ?? '')));
        $collection = strtolower(trim((string)($_GET['collection'] ?? '')));
        if ($search !== '') $products = array_values(array_filter($products, function($product) use ($search) { return strpos(strtolower(($product['name'] ?? '') . ' ' . ($product['sku'] ?? '')), $search) !== false; }));
        if ($category !== '' && $category !== 'all') $products = array_values(array_filter($products, function($product) use ($category) { return strpos(strtolower($product['category'] ?? ''), $category) !== false; }));
        if ($collection !== '' && $collection !== 'all') $products = array_values(array_filter($products, function($product) use ($collection) {
            return strtolower($product['collectionSlug'] ?? '') === $collection || strpos(strtolower($product['category'] ?? ''), $collection) !== false;
        }));
        sendJson(200, ['success' => true, 'data' => $products, 'total' => count($products), 'source' => 'admin_listed_products']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $productId = trim((string)($body['id'] ?? ''));
        if ($productId === '') sendJson(400, ['success' => false, 'error' => 'Product ID is required.']);

        $updatedProduct = null;
        $products = $state['products'] ?? [];
        foreach ($products as &$p) {
            if ((string)($p['id'] ?? '') === $productId) {
                if (isset($body['collectionSlug'])) $p['collectionSlug'] = trim((string)$body['collectionSlug']);
                if (isset($body['price']) && is_numeric($body['price']) && (float)$body['price'] >= 0) $p['price'] = round((float)$body['price'], 2);
                if (!empty($body['name'])) $p['name'] = trim((string)$body['name']);
                $updatedProduct = $p;
                break;
            }
        }
        if (!$updatedProduct) sendJson(404, ['success' => false, 'error' => 'Product not found.']);
        saveStoreState(['products' => $products]);
        sendJson(200, ['success' => true, 'product' => $updatedProduct]);
    }

    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $productId = trim((string)($body['id'] ?? ''));
        $price = filter_var($body['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($productId === '' || $price === false || $price < 0 || $price > 1000000) sendJson(400, ['success' => false, 'error' => 'Enter a valid CJ product ID and selling price.']);
        $token = getAccessToken($CJ_API_KEY);
        if (!$token) sendJson(503, ['success' => false, 'error' => 'CJ authentication failed. Check the server-side CJ_API_KEY.']);
        $detailRes = sendGet('https://developers.cjdropshipping.com/api2.0/v1/product/query?pid=' . urlencode($productId), ['CJ-Access-Token: ' . $token]);
        $detail = $detailRes['data'] ?? null;
        if (!$detail || (int)($detailRes['code'] ?? 0) !== 200) sendJson(502, ['success' => false, 'error' => $detailRes['message'] ?? 'CJ product details could not be loaded.']);
        $product = mapCjProductDetail($detail, $productId, $price);
        if ($product['name'] === '' || count($product['variants']) === 0) sendJson(422, ['success' => false, 'error' => 'CJ did not return a product name and orderable variants.']);
        $state['products'] = array_values(array_filter($state['products'], function($saved) use ($productId) { return (string)($saved['id'] ?? '') !== $productId; }));
        $product['listedAt'] = gmdate('c');
        $collectionSlug = trim((string)($body['collectionSlug'] ?? ''));
        if ($collectionSlug !== '') {
            $product['collectionSlug'] = $collectionSlug;
        }
        $state = saveStoreState(['products' => deduplicateProducts(array_merge([$product], $state['products']))]);
        sendJson(200, ['success' => true, 'product' => $product]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $id = trim((string)($_GET['id'] ?? ''));
        if ($id === '') sendJson(400, ['success' => false, 'error' => 'Product ID is required.']);
        $products = array_values(array_filter($state['products'], function($product) use ($id) { return (string)($product['id'] ?? '') !== $id; }));
        $state = saveStoreState(['products' => $products]);
        sendJson(200, ['success' => true, 'data' => $products]);
    }
    sendJson(405, ['success' => false, 'error' => 'GET, POST, PATCH, or DELETE required.']);
}

if (str_ends_with($uri, '/store-settings') || $endpoint === 'store-settings') {
    $state = loadStoreState();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        sendJson(200, [
            'success' => true,
            'shippingCost' => (float)($state['shippingCost'] ?? 1.00),
            'shippingRules' => $state['shippingRules'] ?? [
                'baseRate' => 1.0,
                'additionalItemRate' => 1.0,
                'tier1' => 1.0,
                'tier2' => 2.0,
                'tier3' => 3.0,
                'tier4' => 4.0,
                'tier5' => 5.0,
                'tier6' => 6.0,
                'tier7' => 7.0,
                'tier8' => 8.0,
                'tier9' => 9.0,
                'tier10' => 10.0,
                'tierBeyond10' => 1.0,
            ],
            'adminAuthRequired' => !empty($state['adminAuthRequired']),
            'hasPassword' => !empty($state['adminPassword']),
            'maintenanceMode' => !empty($state['maintenanceMode']),
            'maintenancePassword' => $state['maintenancePassword'] ?? '',
            'contactEmail' => $state['contactEmail'] ?? 'concierge@auraatelier.com',
            'contactPhone' => $state['contactPhone'] ?? '+1 (800) AURA-LUX',
            'contactHours' => $state['contactHours'] ?? 'Mon–Fri, 9am–6pm EST',
        ]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendJson(405, ['success' => false, 'error' => 'GET or POST required.']);
    
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $changes = [];

    if (isset($body['shippingCost'])) {
        $amount = filter_var($body['shippingCost'], FILTER_VALIDATE_FLOAT);
        if ($amount !== false && $amount >= 0) {
            $changes['shippingCost'] = round($amount, 2);
        }
    }
    if (isset($body['shippingRules']) && is_array($body['shippingRules'])) {
        $sr = $body['shippingRules'];
        $changes['shippingRules'] = [
            'baseRate' => (float)($sr['baseRate'] ?? 1.0),
            'additionalItemRate' => (float)($sr['additionalItemRate'] ?? 1.0),
            'tier1' => (float)($sr['tier1'] ?? $sr['baseRate'] ?? 1.0),
            'tier2' => (float)($sr['tier2'] ?? 2.0),
            'tier3' => (float)($sr['tier3'] ?? 3.0),
            'tier4' => (float)($sr['tier4'] ?? 4.0),
            'tier5' => (float)($sr['tier5'] ?? 5.0),
            'tier6' => (float)($sr['tier6'] ?? 6.0),
            'tier7' => (float)($sr['tier7'] ?? 7.0),
            'tier8' => (float)($sr['tier8'] ?? 8.0),
            'tier9' => (float)($sr['tier9'] ?? 9.0),
            'tier10' => (float)($sr['tier10'] ?? 10.0),
            'tierBeyond10' => (float)($sr['tierBeyond10'] ?? 1.0),
        ];
    }
    if (isset($body['adminAuthRequired'])) {
        $changes['adminAuthRequired'] = (bool)$body['adminAuthRequired'];
    }
    if (isset($body['adminPassword'])) {
        $changes['adminPassword'] = trim((string)$body['adminPassword']);
    }
    if (isset($body['contactEmail'])) {
        $changes['contactEmail'] = trim((string)$body['contactEmail']);
    }
    if (isset($body['contactPhone'])) {
        $changes['contactPhone'] = trim((string)$body['contactPhone']);
    }
    if (isset($body['contactHours'])) {
        $changes['contactHours'] = trim((string)$body['contactHours']);
    }
    if (isset($body['maintenanceMode'])) {
        $changes['maintenanceMode'] = (bool)$body['maintenanceMode'];
    }
    if (isset($body['maintenancePassword'])) {
        $changes['maintenancePassword'] = trim((string)$body['maintenancePassword']);
    }

    try {
        $saved = saveStoreState($changes);
        sendJson(200, [
            'success' => true,
            'shippingCost' => (float)$saved['shippingCost'],
            'shippingRules' => $saved['shippingRules'],
            'adminAuthRequired' => (bool)$saved['adminAuthRequired'],
            'maintenanceMode' => !empty($saved['maintenanceMode']),
            'contactEmail' => $saved['contactEmail'] ?? 'concierge@auraatelier.com',
            'contactPhone' => $saved['contactPhone'] ?? '+1 (800) AURA-LUX',
            'contactHours' => $saved['contactHours'] ?? 'Mon–Fri, 9am–6pm EST',
        ]);
    } catch (Throwable $error) {
        sendJson(500, ['success' => false, 'error' => $error->getMessage()]);
    }
}

// Route: /api/inquiries
if (str_ends_with($uri, '/inquiries') || $endpoint === 'inquiries') {
    $state = loadStoreState();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (!adminPasswordIsValid($ADMIN_PASSWORD)) {
            sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
        }
        sendJson(200, ['success' => true, 'inquiries' => $state['inquiries'] ?? []]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim($body['name'] ?? '');
        $email = trim($body['email'] ?? '');
        $subject = trim($body['subject'] ?? 'General Inquiry');
        $message = trim($body['message'] ?? '');

        if (!$name || !$email || !$message) {
            sendJson(400, ['success' => false, 'error' => 'Name, email, and message are required.']);
        }

        $inquiry = [
            'id' => 'inq_' . uniqid(),
            'name' => $name,
            'email' => $email,
            'subject' => $subject,
            'message' => $message,
            'date' => date('c'),
            'status' => 'new',
        ];

        $currentInquiries = $state['inquiries'] ?? [];
        $updatedInquiries = array_merge([$inquiry], $currentInquiries);
        saveStoreState(['inquiries' => $updatedInquiries]);

        // Email notification to the configured store email
        $recipient = $state['contactEmail'] ?? '';
        if ($recipient && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'store.com') . "\r\n";
            $headers .= "Reply-To: {$email}\r\n";
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $mailSubject = "New Client Inquiry from {$name}: {$subject}";
            $mailBody = "You received a new inquiry on your store:\n\nName: {$name}\nEmail: {$email}\nSubject: {$subject}\n\nMessage:\n{$message}\n\nDate: " . date('Y-m-d H:i:s');
            @mail($recipient, $mailSubject, $mailBody, $headers);
        }

        sendJson(201, ['success' => true, 'message' => 'Inquiry submitted successfully.', 'inquiry' => $inquiry]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        if (!adminPasswordIsValid($ADMIN_PASSWORD)) {
            sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
        }
        $id = $_GET['id'] ?? '';
        if (!$id) sendJson(400, ['success' => false, 'error' => 'Inquiry ID required.']);
        $currentInquiries = $state['inquiries'] ?? [];
        $filtered = array_values(array_filter($currentInquiries, function($inq) use ($id) {
            return ($inq['id'] ?? '') !== $id;
        }));
        saveStoreState(['inquiries' => $filtered]);
        sendJson(200, ['success' => true, 'inquiries' => $filtered]);
    }

    sendJson(405, ['success' => false, 'error' => 'GET, POST, or DELETE required.']);
}

if (str_ends_with($uri, '/coupons')) {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
    $state = loadStoreState();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') sendJson(200, ['success' => true, 'coupons' => $state['coupons']]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $code = strtoupper(trim((string)($body['code'] ?? '')));
        $type = $body['type'] ?? '';
        $value = filter_var($body['value'] ?? null, FILTER_VALIDATE_FLOAT);
        $expiry = trim((string)($body['expiry'] ?? ''));
        if (!preg_match('/^[A-Z0-9_-]{2,20}$/', $code) || !in_array($type, ['percentage', 'fixed'], true) || $value === false || $value <= 0 || ($type === 'percentage' && $value > 100) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
            sendJson(400, ['success' => false, 'error' => 'Enter a valid code, discount, type, and expiry date.']);
        }
        foreach ($state['coupons'] as $coupon) if (strtoupper($coupon['code'] ?? '') === $code) sendJson(409, ['success' => false, 'error' => 'A coupon with this code already exists.']);
        $coupon = ['code' => $code, 'type' => $type, 'value' => (float)$value, 'expiry' => $expiry, 'createdAt' => gmdate('c')];
        $state = saveStoreState(['coupons' => array_merge($state['coupons'], [$coupon])]);
        sendJson(200, ['success' => true, 'coupons' => $state['coupons']]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $code = strtoupper(trim((string)($_GET['code'] ?? '')));
        $coupons = array_values(array_filter($state['coupons'], function($coupon) use ($code) { return strtoupper($coupon['code'] ?? '') !== $code; }));
        $state = saveStoreState(['coupons' => $coupons]);
        sendJson(200, ['success' => true, 'coupons' => $state['coupons']]);
    }
    sendJson(405, ['success' => false, 'error' => 'GET, POST, or DELETE required.']);
}

if (str_ends_with($uri, '/coupon-validate') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $code = strtoupper(trim((string)($body['code'] ?? '')));
    $subtotal = max(0, (float)($body['subtotal'] ?? 0));
    $state = loadStoreState();
    $coupon = null;
    foreach ($state['coupons'] as $stored) if (strtoupper($stored['code'] ?? '') === $code) { $coupon = $stored; break; }
    if (!$coupon) sendJson(200, ['success' => false, 'error' => 'Invalid coupon code.']);
    if (strtotime(($coupon['expiry'] ?? '') . ' 23:59:59 UTC') < time()) sendJson(200, ['success' => false, 'error' => 'This coupon has expired.']);
    $discount = ($coupon['type'] ?? '') === 'percentage' ? round($subtotal * ((float)$coupon['value']) / 100, 2) : min($subtotal, (float)$coupon['value']);
    sendJson(200, ['success' => true, 'coupon' => $coupon, 'discount' => $discount]);
}

// Route: /api/check-order-status?orderId=XXX  (frontend polls this after Whop payment)
if (strpos($uri, 'check-order-status') !== false || $endpoint === 'check-order-status') {
    $orderId = trim($_GET['orderId'] ?? '');
    if (!$orderId) sendJson(400, ['success' => false, 'error' => 'orderId required']);
    $state = loadStoreState();
    // Check confirmed orders first
    foreach ($state['orders'] as $o) {
        if ($o['id'] === $orderId) {
            sendJson(200, ['success' => true, 'status' => $o['status'], 'paid' => in_array($o['status'], ['PAID','PLACED_ON_CJ','CJ ORDER CREATED','CJ Error','DISPATCHED']), 'order' => $o]);
        }
    }
    // Check pending
    foreach ($state['pendingWhopOrders'] ?? [] as $p) {
        if ($p['id'] === $orderId) {
            sendJson(200, ['success' => true, 'status' => 'PENDING_PAYMENT', 'paid' => false]);
        }
    }
    sendJson(200, ['success' => false, 'status' => 'NOT_FOUND', 'paid' => false]);
}

function backfillOrderDetailsFromPendingAndAbandoned(&$state) {
    $changed = false;
    $orders = $state['orders'] ?? [];
    $pending = $state['pendingWhopOrders'] ?? [];
    $abandoned = $state['abandonedCheckouts'] ?? [];

    foreach ($orders as &$ord) {
        $hasCode = !empty($ord['couponCode']);
        $firstItemName = strtolower(trim((string)($ord['items'][0]['name'] ?? '')));
        $isGenericItem = ($firstItemName === '' || $firstItemName === 'order payment' || $firstItemName === 'whop product');
        if ($hasCode && !$isGenericItem) continue;

        $ordEmail = strtolower(trim((string)($ord['customer']['email'] ?? '')));
        $ordPlan  = trim((string)($ord['whopPlanId'] ?? ''));

        // Try matching pendingWhopOrders first
        $matchP = null;
        foreach ($pending as $po) {
            $pEmail = strtolower(trim((string)($po['customer']['email'] ?? '')));
            $pPlan  = trim((string)($po['whopPlanId'] ?? ''));
            if (($ordPlan !== '' && $pPlan === $ordPlan) || ($ordEmail !== '' && $pEmail === $ordEmail)) {
                $matchP = $po;
                break;
            }
        }
        if ($matchP) {
            if (!$hasCode && !empty($matchP['couponCode'])) {
                $ord['couponCode'] = $matchP['couponCode'];
                $ord['discountAmount'] = (float)($matchP['discountAmount'] ?? 0);
                if (!empty($matchP['subtotal'])) $ord['subtotal'] = (float)$matchP['subtotal'];
                $changed = true;
            }
            if ($isGenericItem && !empty($matchP['items'])) {
                $ord['items'] = $matchP['items'];
                $changed = true;
            }
        }

        // Fallback: check abandonedCheckouts for items/coupon if still generic
        if (empty($ord['couponCode']) || $isGenericItem) {
            foreach ($abandoned as $ab) {
                $aEmail = strtolower(trim((string)($ab['email'] ?? '')));
                if ($ordEmail !== '' && $aEmail === $ordEmail) {
                    if (empty($ord['couponCode']) && !empty($ab['couponCode'])) {
                        $ord['couponCode'] = $ab['couponCode'];
                        $changed = true;
                    }
                    if ($isGenericItem && !empty($ab['items']) && is_array($ab['items'])) {
                        $ord['items'] = $ab['items'];
                        $changed = true;
                    }
                    break;
                }
            }
        }
    }
    unset($ord);

    if ($changed) {
        $state['orders'] = $orders;
        saveStoreState(['orders' => $orders]);
    }
}

if (str_ends_with($uri, '/orders')) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
        $state = loadStoreState();
        backfillOrderDetailsFromPendingAndAbandoned($state);
        deduplicateAndSortOrders($state, true);
        sendJson(200, ['success' => true, 'orders' => $state['orders']]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $customer = $body['customer'] ?? [];
        $address = $body['shippingAddress'] ?? [];
        $items = $body['items'] ?? [];
        if (empty($customer['name']) || empty($customer['email']) || empty($address['street']) || empty($address['city']) || empty($address['country']) || !is_array($items) || count($items) === 0) {
            sendJson(400, ['success' => false, 'error' => 'Customer, shipping details, and order items are required.']);
        }
        foreach ($items as $item) {
            if ((int)($item['quantity'] ?? 0) < 1) sendJson(400, ['success' => false, 'error' => 'Each order item needs a positive quantity.']);
        }
        $state = loadStoreState();
        $catalogById = [];
        foreach ($state['products'] as $product) $catalogById[(string)($product['id'] ?? '')] = $product;
        $verifiedItems = [];
        $subtotal = 0.0;
        $shipping = (float)$state['shippingCost'];
        foreach ($items as $item) {
            $product = $catalogById[(string)($item['id'] ?? '')] ?? null;
            $quantity = (int)($item['quantity'] ?? 0);
            if ($quantity < 1 || $quantity > 99) sendJson(400, ['success' => false, 'error' => 'Invalid item quantity.']);
            $variant = null;
            if ($product && !empty($product['variants'])) {
                foreach ($product['variants'] as $savedVariant) {
                    if (!empty($item['vid']) && (string)($savedVariant['vid'] ?? '') === (string)$item['vid']) { $variant = $savedVariant; break; }
                    if (!empty($item['sku']) && (string)($savedVariant['sku'] ?? '') === (string)$item['sku']) { $variant = $savedVariant; break; }
                }
                if (!$variant) $variant = $product['variants'][0];
            }
            $unitPrice = $variant ? (float)($variant['price'] ?? ($product['price'] ?? ($item['price'] ?? 0))) : (float)($product['price'] ?? ($item['price'] ?? 0));
            $subtotal += $unitPrice * $quantity;
            $verifiedItems[] = [
                'id' => $product['id'] ?? ($item['id'] ?? ''),
                'name' => $product['name'] ?? ($item['name'] ?? 'Order Item'),
                'sku' => $variant['sku'] ?? ($product['sku'] ?? ($item['sku'] ?? '')),
                'vid' => $variant['vid'] ?? ($item['vid'] ?? ''),
                'variant' => $variant['name'] ?? ($item['variant'] ?? ''),
                'price' => $unitPrice,
                'quantity' => $quantity,
                'image' => $product['images'][0] ?? ($item['image'] ?? ''),
            ];
        }
        $couponCode = strtoupper(trim((string)($body['couponCode'] ?? '')));
        $discount = 0.0;
        if ($couponCode !== '') {
            foreach ($state['coupons'] as $savedCoupon) {
                if (strtoupper($savedCoupon['code'] ?? '') === $couponCode && strtotime(($savedCoupon['expiry'] ?? '') . ' 23:59:59 UTC') >= time()) {
                    $discount = ($savedCoupon['type'] ?? '') === 'percentage'
                        ? round($subtotal * ((float)$savedCoupon['value']) / 100, 2)
                        : min($subtotal, (float)$savedCoupon['value']);
                    break;
                }
            }
        }
        // Determine order status — if already marked PAID by checkout flow, honor it
        $requestedStatus = $body['status'] ?? 'PAYMENT_REVIEW';
        $allowedStatuses = ['PAYMENT_REVIEW', 'PAID', 'PLACED_ON_CJ', 'CJ ORDER CREATED', 'CJ Error', 'DISPATCHED'];
        $orderStatus = in_array($requestedStatus, $allowedStatuses, true) ? $requestedStatus : 'PAYMENT_REVIEW';

        $requestedId = trim((string)($body['id'] ?? ''));
        if (str_starts_with($requestedId, 'PEND-')) $requestedId = '';
        $requestedPlanId = trim((string)($body['whopPlanId'] ?? ''));
        $existingOrderIdx = -1;
        foreach ($state['orders'] as $idx => $existingOrd) {
            $eid = trim((string)($existingOrd['id'] ?? ''));
            $eplan = trim((string)($existingOrd['whopPlanId'] ?? ''));
            if (($requestedId !== '' && $eid === $requestedId) || ($requestedPlanId !== '' && $eplan === $requestedPlanId)) {
                $existingOrderIdx = $idx;
                if ($requestedId === '' && $eid !== '') $requestedId = $eid;
                break;
            }
        }
        $assignedId = $requestedId !== '' ? $requestedId : allocateNextOrderNumber($state);

        $order = [
            'id' => $assignedId,
            'createdAt' => gmdate('c'),
            'status' => $orderStatus,
            'customer' => $customer,
            'shippingAddress' => $address,
            'items' => $verifiedItems,
            'subtotal' => round($subtotal, 2),
            'shipping' => $shipping,
            'discountAmount' => $discount,
            'total' => round(max(0, $subtotal - $discount) + $shipping, 2),
            'couponCode' => $couponCode ?: null,
            'paymentMethod' => $body['paymentMethod'] ?? 'Whop (awaiting manual verification)',
            'whopPlanId' => $requestedPlanId ?: null,
        ];
        if ($existingOrderIdx >= 0) {
            $order = mergeDuplicateOrders($state['orders'][$existingOrderIdx], $order);
            $state['orders'][$existingOrderIdx] = $order;
        } else {
            $state['orders'] = array_merge([$order], $state['orders']);
        }
        deduplicateAndSortOrders($state, false);
        // Remove matching pendingWhopOrders entry so webhook/sync never re-creates it
        $state['pendingWhopOrders'] = array_values(array_filter($state['pendingWhopOrders'] ?? [], function ($po) use ($assignedId, $requestedPlanId) {
            if (trim((string)($po['id'] ?? '')) === $assignedId) return false;
            if ($requestedPlanId !== '' && trim((string)($po['whopPlanId'] ?? '')) === $requestedPlanId) return false;
            return true;
        }));
        $state = saveStoreState(['orders' => $state['orders'], 'pendingWhopOrders' => $state['pendingWhopOrders']]);

        // ── Email notification to admin ──────────────────────────────────────
        $adminEmail = $state['contactEmail'] ?? '';
        if ($adminEmail && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $host = $_SERVER['HTTP_HOST'] ?? 'store.com';
            $itemLines = '';
            foreach ($verifiedItems as $it) {
                $lineTotal = round((float)$it['price'] * (int)$it['quantity'], 2);
                $itemLines .= "  - {$it['name']} (Qty: {$it['quantity']}) — \${$lineTotal}\n";
            }
            $orderTotal = number_format($order['total'], 2);
            $orderSubtotal = number_format($order['subtotal'], 2);
            $orderShipping = number_format($order['shipping'], 2);
            $couponTag = !empty($order['couponCode']) ? " ({$order['couponCode']})" : '';
            $orderDiscount = ($order['discountAmount'] > 0 || !empty($order['couponCode']))
                ? "\n  Discount{$couponTag}: -\$" . number_format((float)($order['discountAmount'] ?? 0), 2)
                : '';
            $custName  = $customer['name'] ?? '';
            $custEmail = $customer['email'] ?? '';
            $custPhone = $customer['phone'] ?? 'N/A';
            $shipStreet  = $address['street'] ?? '';
            $shipCity    = $address['city'] ?? '';
            $shipState   = $address['state'] ?? '';
            $shipZip     = $address['zip'] ?? '';
            $shipCountry = $address['country'] ?? '';
            $statusLabel = $orderStatus === 'PAID' ? 'PAID ✓' : 'PAYMENT REVIEW (verify in Whop)';
            $mailSubject = "🛍 New Order {$order['id']} — \${$orderTotal} USD";
            $mailBody = "NEW ORDER RECEIVED — curlygrily\n"
                . str_repeat('=', 50) . "\n\n"
                . "Order ID  : {$order['id']}\n"
                . "Date      : " . date('Y-m-d H:i:s') . " UTC\n"
                . "Status    : {$statusLabel}\n"
                . "Payment   : {$order['paymentMethod']}\n\n"
                . "CUSTOMER\n" . str_repeat('-', 30) . "\n"
                . "Name   : {$custName}\n"
                . "Email  : {$custEmail}\n"
                . "Phone  : {$custPhone}\n\n"
                . "SHIPPING ADDRESS\n" . str_repeat('-', 30) . "\n"
                . "{$shipStreet}\n"
                . "{$shipCity}, {$shipState} {$shipZip}\n"
                . "{$shipCountry}\n\n"
                . "ORDER ITEMS\n" . str_repeat('-', 30) . "\n"
                . $itemLines . "\n"
                . "Subtotal : \${$orderSubtotal}"
                . $orderDiscount . "\n"
                . "Shipping : \${$orderShipping}\n"
                . "TOTAL    : \${$orderTotal} USD\n\n"
                . str_repeat('=', 50) . "\n"
                . "Log in to your admin panel to dispatch this order.\n";

            $mailHeaders  = "From: orders@{$host}\r\n";
            $mailHeaders .= "Reply-To: {$custEmail}\r\n";
            $mailHeaders .= "Content-Type: text/plain; charset=UTF-8\r\n";
            @mail($adminEmail, $mailSubject, $mailBody, $mailHeaders);
        }

        // ── Customer confirmation email ───────────────────────────────────────
        $custEmail2 = $customer['email'] ?? '';
        if ($custEmail2 && filter_var($custEmail2, FILTER_VALIDATE_EMAIL)) {
            $host2 = $_SERVER['HTTP_HOST'] ?? 'store.com';
            $itemLinesCust = '';
            foreach ($verifiedItems as $it) {
                $lineTotal = round((float)$it['price'] * (int)$it['quantity'], 2);
                $itemLinesCust .= "  - {$it['name']} x{$it['quantity']}  \$" . number_format($lineTotal, 2) . "\n";
            }
            $custSubject = "Order Confirmed — {$order['id']} | curlygrily";
            $custBody = "Thank you for your order, {$customer['name']}!\n\n"
                . "Your order has been received and payment is being verified.\n\n"
                . "ORDER SUMMARY\n" . str_repeat('-', 30) . "\n"
                . "Order ID : {$order['id']}\n"
                . "Date     : " . date('Y-m-d H:i:s') . " UTC\n\n"
                . "ITEMS\n"
                . $itemLinesCust . "\n"
                . "Subtotal : \$" . number_format($order['subtotal'], 2) . "\n"
                . "Shipping : \$" . number_format($order['shipping'], 2) . "\n"
                . "TOTAL    : \$" . number_format($order['total'], 2) . " USD\n\n"
                . "SHIPPING TO\n" . str_repeat('-', 30) . "\n"
                . "{$address['street']}\n"
                . "{$address['city']}, {$address['state']} {$address['zip']}\n"
                . "{$address['country']}\n\n"
                . "We will notify you once your order is dispatched.\n"
                . "For any questions, reply to this email or visit our store.\n\n"
                . "— curlygrily Team\n";
            $custHeaders  = "From: orders@{$host2}\r\n";
            $custHeaders .= "Content-Type: text/plain; charset=UTF-8\r\n";
            @mail($custEmail2, $custSubject, $custBody, $custHeaders);
        }

        sendJson(201, ['success' => true, 'order' => $order]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
        if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $allowed = ['PAYMENT_REVIEW', 'PAID', 'PLACED_ON_CJ', 'CJ ORDER CREATED', 'CJ Error', 'DISPATCHED', 'DELIVERED', 'CANCELLED'];
        if (empty($body['id'])) sendJson(400, ['success' => false, 'error' => 'Order ID required.']);
        $hasStatus = isset($body['status']);
        if ($hasStatus && !in_array($body['status'], $allowed, true)) sendJson(400, ['success' => false, 'error' => 'Invalid order status update.']);
        $state = loadStoreState();
        $found = false;
        foreach ($state['orders'] as &$order) {
            if ($order['id'] === $body['id']) {
                if ($hasStatus) $order['status'] = $body['status'];
                if (!empty($body['cjOrderId'])) $order['cjOrderId'] = $body['cjOrderId'];
                if (array_key_exists('couponCode', $body)) {
                    $codeVal = strtoupper(trim((string)$body['couponCode']));
                    $order['couponCode'] = $codeVal !== '' ? $codeVal : null;
                }
                if (isset($body['discountAmount'])) $order['discountAmount'] = round((float)$body['discountAmount'], 2);
                $found = true;
                break;
            }
        }
        unset($order);
        if (!$found) sendJson(404, ['success' => false, 'error' => 'Order not found.']);
        $state = saveStoreState(['orders' => $state['orders']]);
        sendJson(200, ['success' => true, 'orders' => $state['orders']]);
    }
    sendJson(405, ['success' => false, 'error' => 'GET, POST, or PATCH required.']);
}

// Route: /api/create-whop-checkout (Dynamic live checkout for exact order amount)
if (strpos($uri, 'create-whop-checkout') !== false || $endpoint === 'create-whop-checkout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJson(405, ['success' => false, 'error' => 'POST required.']);
    }

    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $amount = isset($body['amount']) ? (float)$body['amount'] : 0.0;
    if ($amount <= 0) {
        sendJson(400, ['success' => false, 'error' => 'Valid positive amount required.']);
    }

    // Official Whop credentials
    $whopApiKey = 'apik_qYfDyFfYthB1i_C8592368_C_1ba510a01ebb7f0cca4d7d584f3474b14216ff746a6cfeb7b8b0b1a4004057';
    $accountId = 'biz_0DSMZeYhX5GeRy';
    $productId = 'prod_8lUVRU6hM1Bdo';

    // ── Pre-save order as PENDING_PAYMENT with a temporary PEND- ID (real 1000+ order number is only assigned once PAID) ──
    $state = loadStoreState();
    $orderId = 'PEND-' . strtoupper(bin2hex(random_bytes(4)));
    $customerEmail = !empty($body['customerEmail']) ? trim($body['customerEmail']) : '';
    $customerName  = !empty($body['customerName'])  ? trim($body['customerName'])  : '';
    $linkedPlanId = !empty($body['whopPlanIdToLink']) ? trim((string)$body['whopPlanIdToLink']) : null;
    $pendingOrder = [
        'id'              => $orderId,
        'createdAt'       => gmdate('c'),
        'status'          => 'PENDING_PAYMENT',
        'customer'        => $body['customer'] ?? ['name' => $customerName, 'email' => $customerEmail, 'phone' => $body['customerPhone'] ?? ''],
        'shippingAddress' => $body['shippingAddress'] ?? [],
        'items'           => $body['items'] ?? [],
        'subtotal'        => (float)($body['subtotal'] ?? $amount),
        'shipping'        => (float)($body['shipping'] ?? 0),
        'discountAmount'  => (float)($body['discountAmount'] ?? 0),
        'total'           => round($amount, 2),
        'couponCode'      => !empty($body['couponCode']) ? strtoupper(trim((string)$body['couponCode'])) : null,
        'paymentMethod'   => 'Whop (awaiting payment confirmation)',
        'whopPlanId'      => $linkedPlanId,
    ];
    // Only add if not duplicate orderId
    $exists = false;
    foreach ($state['pendingWhopOrders'] as $po) { if ($po['id'] === $orderId) { $exists = true; break; } }
    if (!$exists) {
        $state['pendingWhopOrders'] = array_merge([$pendingOrder], $state['pendingWhopOrders'] ?? []);
        saveStoreState(['pendingWhopOrders' => $state['pendingWhopOrders']]);
    }

    if ($linkedPlanId) {
        sendJson(200, [
            'success'     => true,
            'checkoutUrl' => 'https://whop.com/checkout/' . $linkedPlanId . '/',
            'planId'      => $linkedPlanId,
            'orderId'     => $orderId,
            'amount'      => round($amount, 2),
        ]);
    }

    $ch = curl_init('https://api.whop.com/api/v1/plans');
    $payload = json_encode([
        'account_id'    => $accountId,
        'product_id'    => $productId,
        'initial_price' => round($amount, 2),
        'currency'      => 'usd',
        'billing_type'  => 'one_time',
        'release_method'=> 'buy_now',
        'visibility'    => 'hidden',
        'metadata'      => [
            'order_id'    => $orderId,
            'coupon_code' => (string)($pendingOrder['couponCode'] ?? ''),
        ],
    ]);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $whopApiKey,
        'Content-Type: application/json',
        'Content-Length: ' . mb_strlen($payload, '8bit')
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $curlError = '';
    $response = curl_exec($ch);
    if ($response === false) { $curlError = curl_error($ch); }
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $resData = json_decode($response, true) ?: [];
    if ($httpCode >= 200 && $httpCode < 300 && !empty($resData['purchase_url'])) {
        // Store whopPlanId in pending order for webhook matching
        $planId = $resData['id'] ?? null;
        if ($planId) {
            $state2 = loadStoreState();
            foreach ($state2['pendingWhopOrders'] as &$po) {
                if ($po['id'] === $orderId) { $po['whopPlanId'] = $planId; break; }
            }
            unset($po);
            saveStoreState(['pendingWhopOrders' => $state2['pendingWhopOrders']]);
        }
        sendJson(200, [
            'success'     => true,
            'checkoutUrl' => $resData['purchase_url'],
            'planId'      => $planId,
            'orderId'     => $orderId,
            'amount'      => round($amount, 2),
        ]);
    } else {
        sendJson(200, [
            'success'    => false,
            'error'      => 'Whop plan creation failed',
            'httpCode'   => $httpCode,
            'curlError'  => $curlError,
            'orderId'    => $orderId,
        ]);
    }
}

// Helper: Write CJ fulfillment debug logs to file and PHP error_log
function logCjFulfillment($label, $data = null) {
    $entry = '[' . date('Y-m-d H:i:s') . '] ' . $label;
    if ($data !== null) {
        $entry .= ' | ' . (is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_SLASHES));
    }
    @file_put_contents(dirname(__DIR__) . '/cj-fulfillment.log', $entry . "\n", FILE_APPEND);
    @error_log('[CJ Fulfillment] ' . $entry);
}

// Helper: Map 2-letter ISO code to full country name for CJ shippingCountry
function countryCodeToName($code) {
    $map = [
        'US' => 'United States', 'GB' => 'United Kingdom', 'UK' => 'United Kingdom',
        'CA' => 'Canada', 'AU' => 'Australia', 'PK' => 'Pakistan', 'AE' => 'United Arab Emirates',
        'SA' => 'Saudi Arabia', 'DE' => 'Germany', 'FR' => 'France', 'IT' => 'Italy',
        'ES' => 'Spain', 'NL' => 'Netherlands', 'SE' => 'Sweden', 'NO' => 'Norway',
        'DK' => 'Denmark', 'CH' => 'Switzerland', 'NZ' => 'New Zealand', 'SG' => 'Singapore',
        'JP' => 'Japan', 'KR' => 'South Korea', 'BR' => 'Brazil', 'MX' => 'Mexico',
        'ZA' => 'South Africa', 'IN' => 'India', 'IE' => 'Ireland', 'BE' => 'Belgium',
    ];
    $upper = strtoupper(trim((string)$code));
    return $map[$upper] ?? ($upper ?: 'United States');
}

// Helper: Persist CJ Error status and message onto an order
function markOrderCjError($orderId, $errorMessage) {
    $state = loadStoreState();
    $orders = $state['orders'] ?? [];
    foreach ($orders as &$o) {
        if (($o['id'] ?? '') === $orderId) {
            $o['status'] = 'CJ Error';
            $o['cjError'] = $errorMessage;
            $o['cjErrorAt'] = gmdate('c');
            break;
        }
    }
    unset($o);
    saveStoreState(['orders' => $orders]);
}

// Helper: Fetch products from CJ listV2 (with list fallback) and update DB cjProductMappings
function syncCjProductMappings($cjApiKey, $manualMappings = []) {
    $state = loadStoreState();
    $mappings = is_array($state['cjProductMappings'] ?? null) ? $state['cjProductMappings'] : [];
    $storeProducts = is_array($state['products'] ?? null) ? $state['products'] : [];

    // Apply any explicit manual mappings sent by admin first
    foreach ($manualMappings as $mm) {
        if (empty($mm['vid']) && empty($mm['sku'])) continue;
        $key = (string)($mm['whopProductId'] ?? $mm['sku'] ?? $mm['cjPid'] ?? $mm['vid']);
        $mappings[$key] = [
            'whopProductId' => (string)($mm['whopProductId'] ?? ''),
            'cjPid'         => (string)($mm['cjPid'] ?? ''),
            'vid'           => (string)($mm['vid'] ?? ''),
            'sku'           => (string)($mm['sku'] ?? ''),
            'name'          => (string)($mm['name'] ?? ''),
            'updatedAt'     => gmdate('c'),
        ];
    }

    $token = getAccessToken($cjApiKey);
    $syncedFromCj = 0;

    if ($token) {
        // Call CJ GET /api2.0/v1/product/listV2
        $listRes = sendGet('https://developers.cjdropshipping.com/api2.0/v1/product/listV2?page=1&size=50', [
            'CJ-Access-Token: ' . $token
        ]);
        logCjFulfillment('CJ product/listV2 sync response', $listRes);

        $cjList = [];
        if (!empty($listRes['result'])) {
            $cjList = $listRes['data']['content'][0]['productList'] ?? ($listRes['data']['list'] ?? ($listRes['data'] ?? []));
        }
        // Fallback to v1 product/list if listV2 returned empty
        if (!is_array($cjList) || count($cjList) === 0) {
            $listV1 = sendGet('https://developers.cjdropshipping.com/api2.0/v1/product/list?pageNum=1&pageSize=50', [
                'CJ-Access-Token: ' . $token
            ]);
            $cjList = $listV1['data']['list'] ?? [];
        }

        if (is_array($cjList)) {
            foreach ($cjList as $item) {
                $pid  = (string)($item['id'] ?? $item['pid'] ?? '');
                $sku  = (string)($item['sku'] ?? $item['productSku'] ?? '');
                $name = (string)($item['nameEn'] ?? $item['productNameEn'] ?? $item['productName'] ?? '');
                $vid  = (string)($item['vid'] ?? ($item['variants'][0]['vid'] ?? ''));

                // If listV2 didn't include variant vid, fetch product details once for listed store products
                if ($vid === '' && $pid !== '') {
                    foreach ($storeProducts as $sp) {
                        if ((string)($sp['id'] ?? '') === $pid || ($sku !== '' && (string)($sp['sku'] ?? '') === $sku)) {
                            $detailRes = sendGet('https://developers.cjdropshipping.com/api2.0/v1/product/query?pid=' . urlencode($pid), [
                                'CJ-Access-Token: ' . $token
                            ]);
                            $vid = (string)($detailRes['data']['variants'][0]['vid'] ?? '');
                            break;
                        }
                    }
                }

                if ($vid === '' && $sku === '') continue;

                // Match against our local store products (which carry Whop/store IDs or SKUs)
                $matchedWhopId = '';
                foreach ($storeProducts as &$sp) {
                    $spName = strtolower(trim((string)($sp['name'] ?? '')));
                    $spPid  = (string)($sp['id'] ?? '');
                    $spSku  = (string)($sp['sku'] ?? '');
                    if (($pid !== '' && $spPid === $pid) || ($sku !== '' && $spSku === $sku) || ($name !== '' && $spName === strtolower(trim($name)))) {
                        $matchedWhopId = (string)($sp['whopProductId'] ?? 'prod_8lUVRU6hM1Bdo');
                        if ($vid !== '' && empty($sp['variants'][0]['vid'])) {
                            $sp['variants'] = [['vid' => $vid, 'sku' => $sku, 'name' => $name, 'price' => $sp['price'] ?? 0, 'stock' => 100]];
                        }
                        break;
                    }
                }
                unset($sp);

                $mapKey = $matchedWhopId ?: ($pid ?: $sku);
                $mappings[$mapKey] = [
                    'whopProductId' => $matchedWhopId,
                    'cjPid'         => $pid,
                    'vid'           => $vid,
                    'sku'           => $sku,
                    'name'          => $name,
                    'updatedAt'     => gmdate('c'),
                ];
                $syncedFromCj++;
            }
        }
    }

    // Ensure every local store product (which already has CJ variants) is indexed in cjProductMappings too
    foreach ($storeProducts as $sp) {
        $spVid = (string)($sp['variants'][0]['vid'] ?? '');
        $spSku = (string)($sp['variants'][0]['sku'] ?? ($sp['sku'] ?? ''));
        $spPid = (string)($sp['id'] ?? '');
        $whopId = (string)($sp['whopProductId'] ?? '');
        if ($spVid === '' && $spSku === '') continue;
        $mapKey = $whopId ?: ($spPid ?: $spSku);
        if (!isset($mappings[$mapKey])) {
            $mappings[$mapKey] = [
                'whopProductId' => $whopId,
                'cjPid'         => $spPid,
                'vid'           => $spVid,
                'sku'           => $spSku,
                'name'          => (string)($sp['name'] ?? ''),
                'updatedAt'     => gmdate('c'),
            ];
        }
    }

    saveStoreState(['cjProductMappings' => $mappings, 'products' => $storeProducts]);
    return [
        'success'      => true,
        'syncedFromCj' => $syncedFromCj,
        'totalMappings'=> count($mappings),
        'mappings'     => $mappings,
    ];
}

// Helper: Resolve CJ Variant ID (vid) or SKU from item, cjProductMappings DB table, or store products
function resolveCjVidForItem($item, $state) {
    if (!empty($item['vid'])) {
        return ['vid' => (string)$item['vid'], 'sku' => (string)($item['sku'] ?? '')];
    }
    $itemId        = (string)($item['id'] ?? '');
    $itemSku       = (string)($item['sku'] ?? '');
    $itemName      = strtolower(trim((string)($item['name'] ?? '')));
    $whopProductId = (string)($item['whopProductId'] ?? $item['product_id'] ?? '');

    $mappings = is_array($state['cjProductMappings'] ?? null) ? $state['cjProductMappings'] : [];
    $storeProducts = is_array($state['products'] ?? null) ? $state['products'] : [];

    // 1. Check dedicated cjProductMappings dictionary first
    foreach ($mappings as $m) {
        $mVid = (string)($m['vid'] ?? '');
        $mSku = (string)($m['sku'] ?? '');
        if ($mVid === '' && $mSku === '') continue;

        if ($whopProductId !== '' && (string)($m['whopProductId'] ?? '') === $whopProductId) return ['vid' => $mVid, 'sku' => $mSku];
        if ($itemId !== '' && (string)($m['cjPid'] ?? '') === $itemId) return ['vid' => $mVid, 'sku' => $mSku];
        if ($itemSku !== '' && $mSku === $itemSku) return ['vid' => $mVid, 'sku' => $mSku];
        if ($itemName !== '' && strtolower(trim((string)($m['name'] ?? ''))) === $itemName) return ['vid' => $mVid, 'sku' => $mSku];
    }

    // 2. Check store catalog products ($state['products'])
    foreach ($storeProducts as $prod) {
        $variants = $prod['variants'] ?? [];
        $firstVid = '';
        $firstSku = (string)($prod['sku'] ?? '');
        foreach ($variants as $v) {
            if (!empty($v['vid'])) { $firstVid = (string)$v['vid']; $firstSku = (string)($v['sku'] ?? $firstSku); break; }
        }
        if ($firstVid === '' && $firstSku === '') continue;

        if ($whopProductId !== '' && (string)($prod['whopProductId'] ?? '') === $whopProductId) return ['vid' => $firstVid, 'sku' => $firstSku];
        if ($itemId !== '' && (string)($prod['id'] ?? '') === $itemId) return ['vid' => $firstVid, 'sku' => $firstSku];
        if ($itemSku !== '' && (string)($prod['sku'] ?? '') === $itemSku) return ['vid' => $firstVid, 'sku' => $firstSku];
        foreach ($variants as $v) {
            if ($itemSku !== '' && (string)($v['sku'] ?? '') === $itemSku && (!empty($v['vid']) || !empty($v['sku']))) {
                return ['vid' => (string)($v['vid'] ?? ''), 'sku' => (string)$v['sku']];
            }
        }
        if ($itemName !== '' && strtolower(trim((string)($prod['name'] ?? ''))) === $itemName) return ['vid' => $firstVid, 'sku' => $firstSku];
    }

    // 3. Generic Whop checkout fallback (price match or single-product store)
    $isGenericWhopItem = ($itemName === '' || $itemName === 'order payment' || $itemName === 'whop product' || $itemName === 'aura luxury hair collection');
    if ($isGenericWhopItem) {
        $itemPrice = (float)($item['price'] ?? 0);
        $shipFee = (float)($state['shippingCost'] ?? 0);
        if ($itemPrice > 0) {
            foreach ($storeProducts as $prod) {
                $pPrice = (float)($prod['price'] ?? 0);
                if (abs($pPrice - $itemPrice) < 0.05 || ($shipFee > 0 && abs(($pPrice + $shipFee) - $itemPrice) < 0.05)) {
                    $v = $prod['variants'][0] ?? [];
                    if (!empty($v['vid']) || !empty($v['sku']) || !empty($prod['sku'])) {
                        return ['vid' => (string)($v['vid'] ?? ''), 'sku' => (string)($v['sku'] ?? ($prod['sku'] ?? ''))];
                    }
                }
            }
        }
        if (count($storeProducts) === 1 && !empty($storeProducts[0]['variants'][0]['vid'])) {
            return [
                'vid' => (string)$storeProducts[0]['variants'][0]['vid'],
                'sku' => (string)($storeProducts[0]['variants'][0]['sku'] ?? ($storeProducts[0]['sku'] ?? '')),
            ];
        }
        if (count($mappings) === 1) {
            $only = reset($mappings);
            if (!empty($only['vid']) || !empty($only['sku'])) {
                return ['vid' => (string)($only['vid'] ?? ''), 'sku' => (string)($only['sku'] ?? '')];
            }
        }
    }

    $refId = $whopProductId ?: ($itemId ?: ($itemSku ?: ($item['name'] ?? 'UNKNOWN')));
    throw new RuntimeException("Missing CJ VID mapping for Whop Product ID: {$refId}");
}

// Helper: Build strict CJ createOrderV2 payload, dispatch to CJ, log payload & response, and update order status
function fulfillOrderOnCJ($orderId, $cjApiKey, $appConfig, $overridePayload = null) {
    $state = loadStoreState();
    $orders = $state['orders'] ?? [];
    $orderIndex = null;
    $storedOrder = null;

    foreach ($orders as $idx => $savedOrder) {
        if (($savedOrder['id'] ?? '') === $orderId) {
            $orderIndex = $idx;
            $storedOrder = $savedOrder;
            break;
        }
    }

    if (!$storedOrder) {
        return ['success' => false, 'httpCode' => 404, 'error' => "Order {$orderId} not found in database."];
    }
    if (in_array($storedOrder['status'] ?? '', ['CJ ORDER CREATED', 'PLACED_ON_CJ', 'DISPATCHED'], true)) {
        return [
            'success' => true,
            'alreadyPlaced' => true,
            'cjOrderId' => $storedOrder['cjOrderId'] ?? ('CJ-' . $orderId),
            'status' => $storedOrder['status'],
        ];
    }
    if (!in_array($storedOrder['status'] ?? '', ['PAID', 'CJ Error'], true)) {
        return ['success' => false, 'httpCode' => 409, 'error' => 'Order must be saved and payment verified (PAID) before dispatch.'];
    }

    $token = getAccessToken($cjApiKey);
    if (!$token) {
        $err = 'CJ authentication failed. Check server credentials.';
        markOrderCjError($orderId, $err);
        return ['success' => false, 'httpCode' => 503, 'error' => $err];
    }

    // Merge stored Whop/checkout data with any incoming payload without wiping existing saved fields
    $inCustomer = is_array($overridePayload['customer'] ?? null) ? $overridePayload['customer'] : [];
    $inAddress  = is_array($overridePayload['shippingAddress'] ?? null) ? $overridePayload['shippingAddress'] : [];
    $customer   = array_merge($inCustomer, array_filter($storedOrder['customer'] ?? [], fn($v) => $v !== null && $v !== ''));
    $address    = array_merge($inAddress, array_filter($storedOrder['shippingAddress'] ?? [], fn($v) => $v !== null && $v !== ''));

    $recipientName = trim((string)($address['name'] ?? $customer['name'] ?? ''));
    $rawPhone      = trim((string)($customer['phone'] ?? $address['phone'] ?? ''));
    $phoneDigits   = preg_replace('/[^0-9+]/', '', $rawPhone);
    if ($phoneDigits === '') {
        $fallbackDigits = preg_replace('/[^0-9]/', '', (string)($state['contactPhone'] ?? ''));
        $phoneDigits = strlen($fallbackDigits) >= 7 ? $fallbackDigits : '18000000000';
        logCjFulfillment("Order {$orderId} missing customer phone; using fallback", $phoneDigits);
    }

    $street      = trim((string)($address['street'] ?? $address['address'] ?? $address['line1'] ?? ''));
    $city        = trim((string)($address['city'] ?? ''));
    $province    = trim((string)($address['state'] ?? $address['province'] ?? ''));
    $zip         = trim((string)($address['zip'] ?? $address['postalCode'] ?? $address['postal_code'] ?? ''));
    $country     = trim((string)($address['country'] ?? ''));
    $countryCode = strtoupper(trim((string)($address['countryCode'] ?? '')));
    if ($countryCode === '' && strlen($country) === 2) $countryCode = strtoupper($country);
    if ($countryCode === '') $countryCode = 'US';
    if ($country === '' || strlen($country) === 2) {
        $country = countryCodeToName($countryCode);
    }

    $missingFields = [];
    if ($recipientName === '') $missingFields[] = 'shippingCustomerName';
    if ($street === '')        $missingFields[] = 'shippingAddress';
    if ($city === '')          $missingFields[] = 'shippingCity';
    if ($countryCode === '')   $missingFields[] = 'shippingCountryCode';
    if ($zip === '')           $missingFields[] = 'shippingZip';

    $overrideItems = is_array($overridePayload['items'] ?? null) ? $overridePayload['items'] : [];
    $hasOverrideVid = !empty($overrideItems[0]['vid']);
    $items = $hasOverrideVid ? $overrideItems : (!empty($storedOrder['items']) ? $storedOrder['items'] : $overrideItems);
    if (!is_array($items) || count($items) === 0) {
        $missingFields[] = 'products';
    }
    if (count($missingFields) > 0) {
        $err = 'Complete shipping details and at least one product are required. Missing: ' . implode(', ', $missingFields);
        logCjFulfillment("Order {$orderId} validation failed", $err);
        markOrderCjError($orderId, $err);
        return ['success' => false, 'httpCode' => 400, 'error' => $err];
    }

    // Resolve CJ VIDs (with SKU fallback) from cjProductMappings / products table
    $cjProducts = [];
    try {
        foreach ($items as $item) {
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $resolved = resolveCjVidForItem($item, $state);
            if (!empty($resolved['vid'])) {
                $cjProducts[] = ['vid' => $resolved['vid'], 'quantity' => $qty];
            } elseif (!empty($resolved['sku'])) {
                $cjProducts[] = ['sku' => $resolved['sku'], 'quantity' => $qty];
            }
        }
    } catch (RuntimeException $e) {
        logCjFulfillment("Order {$orderId} VID mapping error", $e->getMessage());
        markOrderCjError($orderId, $e->getMessage());
        return ['success' => false, 'httpCode' => 400, 'error' => $e->getMessage()];
    }

    // Quote cheapest available CJ logistics method
    $freightPayload = [
        'startCountryCode' => strtoupper($appConfig['cj_start_country_code'] ?? 'CN'),
        'endCountryCode'   => $countryCode,
        'zip'              => $zip,
        'products'         => $cjProducts,
    ];
    $freightRes = sendJsonPost('https://developers.cjdropshipping.com/api2.0/v1/logistic/freightCalculate', $freightPayload, [
        'CJ-Access-Token: ' . $token
    ]);
    logCjFulfillment("Order {$orderId} freightCalculate response", $freightRes);

    $freightOptions = $freightRes['data'] ?? [];
    if (empty($freightRes['result']) || !is_array($freightOptions) || count($freightOptions) === 0) {
        $err = $freightRes['message'] ?? 'CJ has no shipping method for this destination.';
        markOrderCjError($orderId, $err);
        return ['success' => false, 'httpCode' => 502, 'error' => $err, 'cjResponse' => $freightRes];
    }
    usort($freightOptions, function($a, $b) { return (float)($a['logisticPrice'] ?? INF) <=> (float)($b['logisticPrice'] ?? INF); });
    $logisticName = $freightOptions[0]['logisticName'] ?? '';
    if ($logisticName === '') {
        $err = 'CJ freight quote did not include a shipping method.';
        markOrderCjError($orderId, $err);
        return ['success' => false, 'httpCode' => 502, 'error' => $err, 'cjResponse' => $freightRes];
    }

    // Strict CJ createOrderV2 payload
    $orderPayload = [
        'orderNumber'          => $orderId,
        'fromCountryCode'      => strtoupper($appConfig['cj_start_country_code'] ?? 'CN'),
        'shippingCustomerName' => $recipientName,
        'shippingCountryCode'  => $countryCode,
        'shippingCountry'      => $country,
        'shippingProvince'     => $province !== '' ? $province : $city,
        'shippingCity'         => $city,
        'shippingAddress'      => $street,
        'shippingZip'          => $zip,
        'shippingPhone'        => $phoneDigits,
        'logisticName'         => $logisticName,
        'payType'              => 3,
        'products'             => $cjProducts,
    ];

    // Log exact JSON payload right before sending to CJ API
    logCjFulfillment("Order {$orderId} exact createOrderV2 JSON payload", $orderPayload);

    $cjOrderRes = sendJsonPost('https://developers.cjdropshipping.com/api2.0/v1/shopping/order/createOrderV2', $orderPayload, [
        'CJ-Access-Token: ' . $token
    ]);
    logCjFulfillment("Order {$orderId} full createOrderV2 API response", $cjOrderRes);

    if ($cjOrderRes && !empty($cjOrderRes['result'])) {
        $cjOrderId = $cjOrderRes['data']['orderId'] ?? ('CJ-' . time());
        $freshState = loadStoreState();
        foreach ($freshState['orders'] as &$ord) {
            if (($ord['id'] ?? '') === $orderId) {
                $ord['status'] = 'CJ ORDER CREATED';
                $ord['cjOrderId'] = $cjOrderId;
                unset($ord['cjError'], $ord['cjErrorAt']);
                break;
            }
        }
        unset($ord);
        saveStoreState(['orders' => $freshState['orders']]);

        return [
            'success'      => true,
            'cjOrderId'    => $cjOrderId,
            'status'       => 'CJ ORDER CREATED',
            'source'       => 'cj_live_order',
            'debugPayload' => $orderPayload,
            'cjResponse'   => $cjOrderRes,
        ];
    }

    $errMsg = $cjOrderRes['message'] ?? 'CJ order was not created. Verify CJ_API_KEY and CJ response.';
    markOrderCjError($orderId, $errMsg);

    return [
        'success'      => false,
        'httpCode'     => 502,
        'error'        => $errMsg,
        'debugPayload' => $orderPayload,
        'cjResponse'   => $cjOrderRes,
    ];
}

// Route: /api/whop-webhook  (Whop calls this when payment is confirmed)
if (strpos($uri, 'whop-webhook') !== false || $endpoint === 'whop-webhook') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendJson(405, ['success' => false, 'error' => 'POST required.']);
    $raw  = file_get_contents('php://input');
    $event = json_decode($raw, true) ?: [];

    $action   = $event['action'] ?? $event['type'] ?? '';
    $data     = $event['data'] ?? $event;
    $metadataOrderId = whopMetadataValue($data, 'order_id');
    $metadataCouponCode = strtoupper(whopMetadataValue($data, 'coupon_code'));
    $metadataDiscount = (float)whopMetadataValue($data, 'discount_amount');
    $planId   = $data['membership']['plan_id'] ?? $data['variant_id'] ?? $data['plan_id'] ?? $data['object']['plan_id'] ?? null;
    $payId    = $data['id'] ?? $data['payment']['id'] ?? null;
    $whopProdId = $data['product_id'] ?? ($data['line_items'][0]['product_id'] ?? '');
    $buyerEmail = $data['customer_email'] ?? $data['membership']['user']['email'] ?? $data['user']['email'] ?? $data['customer']['email'] ?? '';
    $buyerPhone = $data['customer_phone'] ?? $data['customer']['phone'] ?? '';
    $whopShipping = $data['shipping_address'] ?? $data['billing_address'] ?? [];
    $buyerName  = $whopShipping['name'] ?? $data['user']['name'] ?? $data['membership']['user']['username'] ?? $data['user']['username'] ?? $data['customer']['name'] ?? '';
    $paidAmount = (float)($data['total']['amount'] ?? $data['amount_charged']['amount'] ?? $data['payment']['subtotal'] ?? $data['amount'] ?? 0);

    // Log webhook for debugging
    @file_put_contents(dirname(__DIR__) . '/whop-webhook.log',
        date('Y-m-d H:i:s') . " action={$action} planId={$planId} payId={$payId} email={$buyerEmail}\n" . substr($raw, 0, 800) . "\n---\n",
        FILE_APPEND
    );

    $isPayment = (
        strpos($action, 'payment') !== false ||
        strpos($action, 'order.created') !== false ||
        strpos($action, 'membership.went_valid') !== false ||
        strpos($action, 'sale') !== false
    );
    if (!$isPayment || (!$planId && !$payId && !$buyerEmail)) {
        sendJson(200, ['received' => true, 'note' => 'not a payment/order event']);
    }

    $state = loadStoreState();

    // Prefer the checkout's exact order reference; only fall back to an unambiguous plan/customer match.
    $matched = matchPendingWhopOrder($state['pendingWhopOrders'] ?? [], $planId, $metadataOrderId, $buyerEmail);

    $mappedShipping = [
        'name'        => $whopShipping['name'] ?? $buyerName,
        'street'      => trim(($whopShipping['line1'] ?? '') . ' ' . ($whopShipping['line2'] ?? '')),
        'city'        => $whopShipping['city'] ?? '',
        'state'       => $whopShipping['state'] ?? '',
        'zip'         => $whopShipping['postal_code'] ?? '',
        'country'     => $whopShipping['country'] ?? '',
        'countryCode' => $whopShipping['country'] ?? '',
    ];

    if ($matched) {
        // Promote from pendingWhopOrders -> real confirmed order with sequential 1000+ ID
        $realId = preg_match('/^\d{4,}$/', (string)($matched['id'] ?? '')) ? (string)$matched['id'] : allocateNextOrderNumber($state);
        $order = array_merge($matched, [
            'id'            => $realId,
            'status'        => 'PAID',
            'paymentMethod' => 'Whop (Webhook Confirmed)',
            'paidAt'        => gmdate('c'),
            'whopBuyer'     => $buyerEmail,
            'whopPaymentId' => $payId,
        ]);
        if (empty($order['couponCode']) && $metadataCouponCode !== '') $order['couponCode'] = $metadataCouponCode;
        if ((float)($order['discountAmount'] ?? 0) <= 0 && $metadataDiscount > 0) $order['discountAmount'] = $metadataDiscount;
        if (empty($order['customer']['name']) && $buyerName)  $order['customer']['name']  = $buyerName;
        if (empty($order['customer']['email']) && $buyerEmail) $order['customer']['email'] = $buyerEmail;
        if (empty($order['customer']['phone']) && $buyerPhone) $order['customer']['phone'] = $buyerPhone;
        if (empty($order['shippingAddress']['street']) && !empty($mappedShipping['street'])) {
            $order['shippingAddress'] = $mappedShipping;
        }

        // Add or merge into real orders without duplicating
        $existingIdx = null;
        foreach ($state['orders'] as $idx => $o) {
            if (trim((string)($o['id'] ?? '')) === trim((string)$order['id'])
                || (!empty($payId) && ($o['whopPaymentId'] ?? '') === $payId)
                || (!empty($planId) && ($o['whopPlanId'] ?? '') === $planId)) {
                $existingIdx = $idx;
                break;
            }
        }
        if ($existingIdx !== null) {
            $order = mergeDuplicateOrders($state['orders'][$existingIdx], $order);
            $state['orders'][$existingIdx] = $order;
        } else {
            $state['orders'] = array_merge([$order], $state['orders']);
        }
        deduplicateAndSortOrders($state, false);
        $state['pendingWhopOrders'] = array_values(array_filter($state['pendingWhopOrders'], fn($p) => trim((string)($p['id'] ?? '')) !== trim((string)$order['id'])));
        saveStoreState(['orders' => $state['orders'], 'pendingWhopOrders' => $state['pendingWhopOrders']]);

        // Immediately trigger automated CJ fulfillment
        $cjResult = fulfillOrderOnCJ($order['id'], $CJ_API_KEY, $appConfig);
        logCjFulfillment("Webhook auto-fulfillment for {$order['id']}", $cjResult);

        // ── Send admin email ──────────────────────────────────────────────────
        $adminEmail = $state['contactEmail'] ?? 'muhammadhammadali958@gmail.com';
        $host = $_SERVER['HTTP_HOST'] ?? 'store';
        $itemLines = '';
        foreach ($order['items'] as $it) {
            $itemLines .= "  - {$it['name']} x{$it['quantity']}  \$" . number_format((float)$it['price'] * (int)$it['quantity'], 2) . "\n";
        }
        $cjStatusNote = !empty($cjResult['success'])
            ? "CJ Auto-Fulfillment: CREATED ({$cjResult['cjOrderId']})"
            : "CJ Auto-Fulfillment: PENDING MANUAL CHECK (" . ($cjResult['error'] ?? 'unknown error') . ")";
        $mailSubject = "✅ PAID Order {$order['id']} — \$" . number_format($order['total'], 2) . " USD";
        $mailBody = "NEW PAID ORDER — curlygrily\n"
            . str_repeat('=', 50) . "\n\n"
            . "Order ID : {$order['id']}\n"
            . "Date     : " . date('Y-m-d H:i:s') . " UTC\n"
            . "Status   : PAID ✓ (Whop Webhook Confirmed)\n"
            . "{$cjStatusNote}\n\n"
            . "CUSTOMER\n" . str_repeat('-', 30) . "\n"
            . "Name     : " . ($order['customer']['name'] ?? '') . "\n"
            . "Email    : " . ($order['customer']['email'] ?? '') . "\n"
            . "Phone    : " . ($order['customer']['phone'] ?? 'N/A') . "\n\n"
            . "SHIPPING\n" . str_repeat('-', 30) . "\n"
            . ($order['shippingAddress']['street'] ?? '') . "\n"
            . ($order['shippingAddress']['city'] ?? '') . ", " . ($order['shippingAddress']['state'] ?? '') . " " . ($order['shippingAddress']['zip'] ?? '') . "\n"
            . ($order['shippingAddress']['country'] ?? '') . "\n\n"
            . "ITEMS\n" . str_repeat('-', 30) . "\n"
            . $itemLines . "\n"
            . (!empty($order['couponCode']) ? "Discount Code : {$order['couponCode']} (-\$" . number_format((float)($order['discountAmount'] ?? 0), 2) . ")\n" : '')
            . "Total : \$" . number_format($order['total'], 2) . " USD\n";
        $mailHeaders = "From: orders@{$host}\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        @mail($adminEmail, $mailSubject, $mailBody, $mailHeaders);
        @mail('muhammadhammadali958@gmail.com', $mailSubject, $mailBody, $mailHeaders);

        sendJson(200, ['success' => true, 'orderId' => $order['id'], 'cjFulfillment' => $cjResult]);
    }

    // No matching pending order — check for this specific payment/order, not its reusable plan.
    $existingWebhookIdx = null;
    foreach ($state['orders'] as $idx => $eo) {
        if (($metadataOrderId !== '' && trim((string)($eo['id'] ?? '')) === $metadataOrderId)
            || (!empty($payId) && ($eo['whopPaymentId'] ?? '') === $payId)) {
            $existingWebhookIdx = $idx;
            break;
        }
    }
    if ($existingWebhookIdx !== null) {
        $existingOrd = $state['orders'][$existingWebhookIdx];
        $enriched = false;
        if (empty($existingOrd['whopPaymentId']) && $payId) $existingOrd['whopPaymentId'] = $payId;
        if (empty($existingOrd['whopPlanId']) && $planId) $existingOrd['whopPlanId'] = $planId;
        if (empty($existingOrd['whopBuyer']) && $buyerEmail) $existingOrd['whopBuyer'] = $buyerEmail;
        if (empty($existingOrd['couponCode']) && $metadataCouponCode !== '') { $existingOrd['couponCode'] = $metadataCouponCode; $enriched = true; }
        if ((float)($existingOrd['discountAmount'] ?? 0) <= 0 && $metadataDiscount > 0) { $existingOrd['discountAmount'] = $metadataDiscount; $enriched = true; }
        $state['orders'][$existingWebhookIdx] = $existingOrd;
        deduplicateAndSortOrders($state, true);
        sendJson(200, ['received' => true, 'orderId' => $existingOrd['id'], 'note' => 'already recorded']);
    }

    $newOrderId = allocateNextOrderNumber($state);
    $whopItems = [];
    if (!empty($data['line_items']) && is_array($data['line_items'])) {
        foreach ($data['line_items'] as $li) {
            $whopItems[] = [
                'name'          => $li['product_title'] ?? $li['label'] ?? 'Order Item',
                'whopProductId' => $li['product_id'] ?? $whopProdId,
                'sku'           => $li['sku'] ?? '',
                'quantity'      => max(1, (int)($li['quantity'] ?? 1)),
                'price'         => (float)($li['subtotal']['amount'] ?? $paidAmount),
            ];
        }
    } elseif ($whopProdId !== '') {
        $whopItems[] = [
            'name'          => 'Whop Product',
            'whopProductId' => $whopProdId,
            'quantity'      => 1,
            'price'         => $paidAmount,
        ];
    }

    $fallbackOrder = [
        'id'              => $newOrderId,
        'createdAt'       => gmdate('c'),
        'status'          => 'PAID',
        'customer'        => ['name' => $buyerName ?: 'Whop Customer', 'email' => $buyerEmail, 'phone' => $buyerPhone],
        'shippingAddress' => $mappedShipping,
        'items'           => $whopItems,
        'subtotal'        => $paidAmount,
        'shipping'        => 0,
        'total'           => $paidAmount,
        'couponCode'      => $metadataCouponCode !== '' ? $metadataCouponCode : null,
        'discountAmount'  => max(0, $metadataDiscount),
        'paymentMethod'   => 'Whop (Webhook Confirmed)',
        'whopPlanId'      => $planId,
        'whopPaymentId'   => $payId,
        'whopBuyer'       => $buyerEmail,
    ];
    $state['orders'] = array_merge([$fallbackOrder], $state['orders']);
    deduplicateAndSortOrders($state, true);

    // Immediately trigger automated CJ fulfillment
    $cjResult = fulfillOrderOnCJ($newOrderId, $CJ_API_KEY, $appConfig);
    logCjFulfillment("Webhook auto-fulfillment (direct) for {$newOrderId}", $cjResult);

    $adminEmail2 = $state['contactEmail'] ?? 'muhammadhammadali958@gmail.com';
    $host2 = $_SERVER['HTTP_HOST'] ?? 'store';
    $sub2 = "✅ Whop Payment Received — \$" . number_format($paidAmount, 2) . " from {$buyerEmail}";
    $body2 = "WHOP PAYMENT RECEIVED\n\nOrder ID: {$newOrderId}\nBuyer: {$buyerEmail}\nAmount: \${$paidAmount}\nPlan: {$planId}\nCJ Auto-Fulfillment: " . (!empty($cjResult['success']) ? "CREATED ({$cjResult['cjOrderId']})" : ($cjResult['error'] ?? 'Failed')) . "\n";
    @mail($adminEmail2, $sub2, $body2, "From: orders@{$host2}\r\nContent-Type: text/plain; charset=UTF-8\r\n");
    @mail('muhammadhammadali958@gmail.com', $sub2, $body2, "From: orders@{$host2}\r\nContent-Type: text/plain; charset=UTF-8\r\n");

    sendJson(200, ['received' => true, 'orderId' => $newOrderId, 'cjFulfillment' => $cjResult]);
}

// Route: /api/abandoned-checkouts (save + get abandoned checkout data)
if (strpos($uri, 'abandoned-checkouts') !== false || $endpoint === 'abandoned-checkouts') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $state = loadStoreState();
        $entry = [
            'id'        => 'AB-' . strtoupper(bin2hex(random_bytes(4))),
            'savedAt'   => gmdate('c'),
            'name'      => trim($body['name'] ?? ''),
            'email'     => trim($body['email'] ?? ''),
            'phone'     => trim($body['phone'] ?? ''),
            'country'   => trim($body['country'] ?? ''),
            'street'    => trim($body['street'] ?? ''),
            'city'      => trim($body['city'] ?? ''),
            'state'     => trim($body['state'] ?? ''),
            'zip'       => trim($body['zip'] ?? ''),
            'items'     => $body['items'] ?? [],
            'total'     => (float)($body['total'] ?? 0),
            'couponCode' => !empty($body['couponCode']) ? strtoupper(trim((string)$body['couponCode'])) : null,
            'cartSummary' => $body['cartSummary'] ?? '',
        ];
        $abList = $state['abandonedCheckouts'] ?? [];
        $abEmail = strtolower($entry['email']);
        $updatedAb = false;
        if ($abEmail !== '') {
            foreach ($abList as $i => $prevAb) {
                if (strtolower(trim((string)($prevAb['email'] ?? ''))) === $abEmail) {
                    $entry['id'] = $prevAb['id'];
                    $abList[$i] = $entry;
                    $updatedAb = true;
                    break;
                }
            }
        }
        $state['abandonedCheckouts'] = $updatedAb ? $abList : array_merge([$entry], $abList);
        saveStoreState(['abandonedCheckouts' => $state['abandonedCheckouts']]);
        sendJson(201, ['success' => true]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Admin auth required.']);
        $state = loadStoreState();
        sendJson(200, ['success' => true, 'abandonedCheckouts' => $state['abandonedCheckouts'] ?? []]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Admin auth required.']);
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $delId = $body['id'] ?? '';
        $state = loadStoreState();
        $state['abandonedCheckouts'] = array_values(array_filter($state['abandonedCheckouts'] ?? [], fn($a) => $a['id'] !== $delId));
        saveStoreState(['abandonedCheckouts' => $state['abandonedCheckouts']]);
        sendJson(200, ['success' => true]);
    }
    sendJson(405, ['success' => false, 'error' => 'GET, POST or DELETE required.']);
}

// Route: /api/pending-orders (admin view of PENDING_PAYMENT orders)
if (strpos($uri, 'pending-orders') !== false || $endpoint === 'pending-orders') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Admin auth required.']);
    $state = loadStoreState();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        sendJson(200, ['success' => true, 'pendingOrders' => $state['pendingWhopOrders'] ?? []]);
    }
    // PATCH: manually confirm a pending order as PAID (admin override)
    if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $confirmId = $body['id'] ?? '';
        $matched = null;
        foreach ($state['pendingWhopOrders'] as $po) { if ($po['id'] === $confirmId) { $matched = $po; break; } }
        if (!$matched) sendJson(404, ['success' => false, 'error' => 'Pending order not found.']);
        $realId = preg_match('/^\d{4,}$/', (string)($matched['id'] ?? '')) ? (string)$matched['id'] : allocateNextOrderNumber($state);
        $order = array_merge($matched, ['id' => $realId, 'status' => 'PAID', 'paymentMethod' => 'Whop (Admin Confirmed)', 'paidAt' => gmdate('c')]);
        $state['orders'] = array_merge([$order], $state['orders']);
        $state['pendingWhopOrders'] = array_values(array_filter($state['pendingWhopOrders'], fn($p) => $p['id'] !== $confirmId));
        saveStoreState(['orders' => $state['orders'], 'pendingWhopOrders' => $state['pendingWhopOrders']]);
        sendJson(200, ['success' => true, 'order' => $order]);
    }
    sendJson(405, ['success' => false, 'error' => 'GET or PATCH required.']);
}

// Route: /api/sync-whop-orders (Fetch confirmed payments directly from Whop v1 API and import missing orders)
if (strpos($uri, 'sync-whop-orders') !== false || $endpoint === 'sync-whop-orders') {
    $whopKey = 'apik_qYfDyFfYthB1i_C8592368_C_1ba510a01ebb7f0cca4d7d584f3474b14216ff746a6cfeb7b8b0b1a4004057';
    $whopRes = sendGet('https://api.whop.com/api/v1/payments', [
        'Authorization: Bearer ' . $whopKey
    ]);

    if (!$whopRes || !isset($whopRes['data'])) {
        sendJson(502, ['success' => false, 'error' => 'Failed to reach Whop payments API.', 'raw' => $whopRes]);
    }

    $payments = $whopRes['data'] ?? [];
    $state = loadStoreState();
    $existingOrders = $state['orders'] ?? [];
    $newOrdersCount = 0;

    foreach ($payments as $pay) {
        $status = strtolower($pay['status'] ?? '');
        $substatus = strtolower($pay['substatus'] ?? '');
        if ($status !== 'paid' && $substatus !== 'succeeded') continue;

        $payId = trim((string)($pay['id'] ?? ''));
        $planId = trim((string)($pay['variant_id'] ?? $pay['membership_id'] ?? ''));
        $metadataOrderId = whopMetadataValue($pay, 'order_id');
        $metadataCouponCode = strtoupper(whopMetadataValue($pay, 'coupon_code'));
        $metadataDiscount = (float)whopMetadataValue($pay, 'discount_amount');

        // Check if matched in pendingWhopOrders
        $customerEmail = $pay['customer_email'] ?? $pay['user']['email'] ?? '';
        $matchedPending = matchPendingWhopOrder($state['pendingWhopOrders'] ?? [], $planId, $metadataOrderId, $customerEmail);
        $pendingId = $matchedPending ? trim((string)($matchedPending['id'] ?? '')) : '';

        // Check if already in orders by whopPaymentId, whopPlanId, id, or pendingId
        $existingIdx = null;
        foreach ($existingOrders as $idx => $o) {
            $oid = trim((string)($o['id'] ?? ''));
            if (($metadataOrderId !== '' && $oid === $metadataOrderId)
                || ($payId !== '' && ($o['whopPaymentId'] ?? '') === $payId)
                || ($payId !== '' && $oid === $payId)
                || ($pendingId !== '' && $oid === $pendingId)) {
                $existingIdx = $idx;
                break;
            }
        }

        $paymentMethod = 'Whop (' . ($pay['payment_instrument']['display_name'] ?? $pay['payment_method_type'] ?? 'Card') . ')';

        if ($existingIdx !== null) {
            // Enrich existing order instead of creating a duplicate
            $prev = $existingOrders[$existingIdx];
            $changedExisting = false;
            if (empty($prev['whopPaymentId']) && $payId !== '') { $prev['whopPaymentId'] = $payId; $changedExisting = true; }
            if (empty($prev['whopPlanId']) && $planId !== '') { $prev['whopPlanId'] = $planId; $changedExisting = true; }
            if (stripos((string)($prev['paymentMethod'] ?? ''), 'Embedded Confirmed') !== false && $paymentMethod !== '') {
                $prev['paymentMethod'] = $paymentMethod;
                $changedExisting = true;
            }
            if ($matchedPending) {
                $prev = mergeDuplicateOrders($prev, $matchedPending);
                $state['pendingWhopOrders'] = array_values(array_filter($state['pendingWhopOrders'], fn($p) => trim((string)($p['id'] ?? '')) !== $pendingId));
                $changedExisting = true;
            }
            if (empty($prev['couponCode']) && $metadataCouponCode !== '') { $prev['couponCode'] = $metadataCouponCode; $changedExisting = true; }
            if ((float)($prev['discountAmount'] ?? 0) <= 0 && $metadataDiscount > 0) { $prev['discountAmount'] = $metadataDiscount; $changedExisting = true; }
            if ($changedExisting) {
                $existingOrders[$existingIdx] = $prev;
                $enrichedExisting = true;
            }
            continue;
        }

        $customerName = $pay['shipping_address']['name'] ?? $pay['billing_address']['name'] ?? $pay['user']['name'] ?? $pay['user']['username'] ?? 'Customer';
        $customerPhone = $pay['customer_phone'] ?? '';
        $amount = (float)($pay['total']['amount'] ?? $pay['amount_charged']['amount'] ?? 19.99);

        $shippingAddr = [
            'name'        => $pay['shipping_address']['name'] ?? $customerName,
            'street'      => trim(($pay['shipping_address']['line1'] ?? '') . ' ' . ($pay['shipping_address']['line2'] ?? '')),
            'city'        => $pay['shipping_address']['city'] ?? '',
            'state'       => $pay['shipping_address']['state'] ?? '',
            'zip'         => $pay['shipping_address']['postal_code'] ?? '',
            'country'     => $pay['shipping_address']['country'] ?? 'US',
            'countryCode' => $pay['shipping_address']['country'] ?? 'US',
        ];

        $paymentMethod = 'Whop (' . ($pay['payment_instrument']['display_name'] ?? $pay['payment_method_type'] ?? 'Card') . ')';

        if ($matchedPending) {
            $realId = preg_match('/^\d{4,}$/', (string)($matchedPending['id'] ?? '')) ? (string)$matchedPending['id'] : allocateNextOrderNumber($state);
            $order = array_merge($matchedPending, [
                'id'            => $realId,
                'status'        => 'PAID',
                'whopPaymentId' => $payId,
                'paidAt'        => $pay['paid_at'] ?? gmdate('c'),
                'paymentMethod' => $paymentMethod,
            ]);
            if (empty($order['couponCode']) && $metadataCouponCode !== '') $order['couponCode'] = $metadataCouponCode;
            if ((float)($order['discountAmount'] ?? 0) <= 0 && $metadataDiscount > 0) $order['discountAmount'] = $metadataDiscount;
            if (empty($order['customer']['email']) && $customerEmail) $order['customer']['email'] = $customerEmail;
            if (empty($order['shippingAddress']['street']) && !empty($shippingAddr['street'])) $order['shippingAddress'] = $shippingAddr;
            $existingOrders = array_merge([$order], $existingOrders);
            $state['pendingWhopOrders'] = array_values(array_filter($state['pendingWhopOrders'], fn($p) => $p['id'] !== $matchedPending['id']));
        } else {
            $order = [
                'id'              => allocateNextOrderNumber($state),
                'createdAt'       => $pay['paid_at'] ?? $pay['created_at'] ?? gmdate('c'),
                'status'          => 'PAID',
                'customer'        => [
                    'name'  => $customerName,
                    'email' => $customerEmail,
                    'phone' => $customerPhone,
                ],
                'shippingAddress' => $shippingAddr,
                'items'           => [
                    [
                        'name'          => $pay['line_items'][0]['product_title'] ?? 'AURA Luxury Hair Collection',
                        'whopProductId' => $pay['product_id'] ?? ($pay['line_items'][0]['product_id'] ?? ''),
                        'sku'           => $pay['line_items'][0]['sku'] ?? '',
                        'price'         => $amount,
                        'quantity'      => max(1, (int)($pay['line_items'][0]['quantity'] ?? 1)),
                    ]
                ],
                'subtotal'        => $amount,
                'shipping'        => 0,
                'discountAmount'  => max(0, $metadataDiscount),
                'total'           => $amount,
                'couponCode'      => $metadataCouponCode !== '' ? $metadataCouponCode : null,
                'paymentMethod'   => $paymentMethod,
                'whopPaymentId'   => $payId,
                'whopPlanId'      => $planId,
                'paidAt'          => $pay['paid_at'] ?? gmdate('c'),
            ];
            $existingOrders = array_merge([$order], $existingOrders);
        }
        $importedOrderIds[] = $order['id'];
        $newOrdersCount++;
    }

    if ($newOrdersCount > 0 || !empty($enrichedExisting)) {
        $state['orders'] = $existingOrders;
        deduplicateAndSortOrders($state, false);
        saveStoreState(['orders' => $state['orders'], 'pendingWhopOrders' => $state['pendingWhopOrders'] ?? []]);
        foreach (($importedOrderIds ?? []) as $impId) {
            fulfillOrderOnCJ($impId, $CJ_API_KEY, $appConfig);
        }
        $fresh = loadStoreState();
        $existingOrders = deduplicateAndSortOrders($fresh, true);
    } else {
        $existingOrders = deduplicateAndSortOrders($state, true);
    }

    sendJson(200, [
        'success'        => true,
        'syncedCount'    => $newOrdersCount,
        'totalOrders'    => count($existingOrders),
        'orders'         => $existingOrders,
    ]);
}

// Route: /api/cj-products
if (strpos($uri, 'cj-products') !== false || $endpoint === 'cj-products') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required to browse the CJ catalog.']);
    $token = getAccessToken($CJ_API_KEY);
    if (!$token) {
        sendJson(503, ['success' => false, 'error' => $CJ_API_KEY === '' ? 'CJ API key is missing. Set cj_api_key in api/config.php or CJ_API_KEY on the PHP server.' : 'CJ authentication failed. Verify the API key in CJ Authorization > API.']);
    }

    $pageNum = isset($_GET['pageNum']) ? (int)$_GET['pageNum'] : 1;
    $pageSize = isset($_GET['pageSize']) ? (int)$_GET['pageSize'] : 20;
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $category = isset($_GET['category']) ? trim($_GET['category']) : '';
    $productId = isset($_GET['id']) ? trim($_GET['id']) : '';

    // If querying single product
    if ($productId) {
        $detailRes = sendGet('https://developers.cjdropshipping.com/api2.0/v1/product/query?pid=' . urlencode($productId), [
            'CJ-Access-Token: ' . $token
        ]);
        if ($detailRes && isset($detailRes['data'])) {
            $item = $detailRes['data'];
            $retailPrice = 0;
            $comparePrice = 0;

            $mappedSingle = [
                'id' => $item['pid'] ?? $productId,
                'name' => $item['productNameEn'] ?? $item['productName'] ?? '',
                'price' => $retailPrice,
                'compareAtPrice' => $comparePrice,
                'images' => !empty($item['productImageSet']) ? $item['productImageSet'] : [$item['bigImage'] ?? ''],
                'description' => $item['description'] ?? '',
                'category' => $item['categoryName'] ?? '',
                'sku' => $item['productSku'] ?? '',
                'stock' => 0,
                'rating' => 0,
                'reviewsCount' => 0,
                'variants' => array_values(array_map(function($v) use ($retailPrice) {
                    $inventory = array_sum(array_map(function($inventory) {
                        return (int)($inventory['totalInventory'] ?? 0);
                    }, $v['inventories'] ?? []));
                    return [
                        'vid' => $v['vid'] ?? '',
                        'name' => $v['variantNameEn'] ?? $v['variantKeyEn'] ?? $v['variantKey'] ?? $v['variantName'] ?? ($v['variantSku'] ?? ''),
                        'sku' => $v['variantSku'] ?? '',
                        'price' => $retailPrice,
                        'stock' => $inventory
                    ];
                }, array_filter($item['variants'] ?? [], function($variant) { return !empty($variant['vid']); })))
            ];

            echo json_encode(['success' => true, 'data' => [$mappedSingle], 'source' => 'cj_live_php_detail']);
            exit();
        }
        sendJson(404, ['success' => false, 'error' => $detailRes['message'] ?? 'CJ product was not found.']);
    }

    $keyword = $search ?: ($category && $category !== 'All' ? $category : '');
    $cjUrl = 'https://developers.cjdropshipping.com/api2.0/v1/product/listV2?page=' . max(1, $pageNum) . '&size=' . min(100, max(1, $pageSize));
    if ($keyword) {
        $cjUrl .= '&keyWord=' . urlencode($keyword);
    }

    $listRes = sendGet($cjUrl, ['CJ-Access-Token: ' . $token]);
    if (!$listRes || (int)($listRes['code'] ?? 0) !== 200) {
        sendJson(502, ['success' => false, 'error' => $listRes['message'] ?? 'CJ product search failed.', 'requestId' => $listRes['requestId'] ?? null]);
    }
    $rawList = $listRes['data']['content'][0]['productList'] ?? $listRes['data']['list'] ?? $listRes['data']['productList'] ?? [];

    $mapped = [];
    foreach (is_array($rawList) ? $rawList : [] as $p) {
        $productIdFromCJ = $p['id'] ?? $p['pid'] ?? '';
        $productNameFromCJ = trim((string)($p['nameEn'] ?? $p['productNameEn'] ?? ''));
        if ($productIdFromCJ === '' || $productNameFromCJ === '') continue;
        $retail = 0;
        $compare = 0;
        $mapped[] = [
            'id' => $productIdFromCJ,
            'name' => $productNameFromCJ,
            'price' => $retail,
            'compareAtPrice' => $compare,
            'images' => array_values(array_filter([$p['bigImage'] ?? $p['productImage'] ?? ''])),
            'description' => $p['description'] ?? '',
            'category' => $p['threeCategoryName'] ?? $p['twoCategoryName'] ?? '',
            'sku' => $p['sku'] ?? '',
            'stock' => isset($p['warehouseInventoryNum']) ? (int)$p['warehouseInventoryNum'] : null,
            'rating' => 0,
            'reviewsCount' => 0,
            'variants' => []
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => $mapped,
        'total' => count($mapped),
        'source' => 'cj_live_php_api'
    ]);
    exit();
}

// Route: /api/cj-order (Manual "CREATE CJ ORDER" button for existing orders)
if ((strpos($uri, 'cj-order') !== false || $endpoint === 'cj-order') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $orderId = trim((string)($payload['orderId'] ?? ''));
    if ($orderId === '') {
        sendJson(400, ['success' => false, 'error' => 'orderId is required.']);
    }

    $result = fulfillOrderOnCJ($orderId, $CJ_API_KEY, $appConfig, $payload);
    $httpStatus = !empty($result['success']) ? 200 : ($result['httpCode'] ?? 400);
    sendJson($httpStatus, $result);
}

// Route: /api/sync-cj-mappings (Sync product list & VIDs from CJ product/listV2 into DB)
if (strpos($uri, 'sync-cj-mappings') !== false || $endpoint === 'sync-cj-mappings') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $manual = is_array($body['mappings'] ?? null) ? $body['mappings'] : [];
    $res = syncCjProductMappings($CJ_API_KEY, $manual);
    sendJson(200, $res);
}

// Route: /api/bulk-fulfill-cj (One-time / batch sync for existing Pending Dispatch & CJ Error orders)
if (strpos($uri, 'bulk-fulfill-cj') !== false || $endpoint === 'bulk-fulfill-cj') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);

    // Ensure product VID mappings are synced first
    $state = loadStoreState();
    if (empty($state['cjProductMappings'])) {
        syncCjProductMappings($CJ_API_KEY);
        $state = loadStoreState();
    }

    $targetIds = [];
    foreach (($state['orders'] ?? []) as $o) {
        $st = $o['status'] ?? '';
        if (in_array($st, ['PAID', 'CJ Error'], true) && empty($o['cjOrderId'])) {
            $targetIds[] = $o['id'];
        }
    }

    $results = [];
    $succeeded = 0;
    $failed = 0;
    foreach ($targetIds as $oid) {
        $r = fulfillOrderOnCJ($oid, $CJ_API_KEY, $appConfig);
        if (!empty($r['success'])) $succeeded++;
        else $failed++;
        $results[] = [
            'orderId'   => $oid,
            'success'   => !empty($r['success']),
            'cjOrderId' => $r['cjOrderId'] ?? null,
            'status'    => $r['status'] ?? 'CJ Error',
            'error'     => $r['error'] ?? null,
        ];
    }

    sendJson(200, [
        'success'   => true,
        'processed' => count($targetIds),
        'succeeded' => $succeeded,
        'failed'    => $failed,
        'results'   => $results,
    ]);
}

// Route: /api/sync-tracking (Pull CJ shipping status + tracking number, and push to Whop Shipments API)
if (strpos($uri, 'sync-tracking') !== false || $endpoint === 'sync-tracking') {
    if (!adminPasswordIsValid($ADMIN_PASSWORD)) sendJson(401, ['success' => false, 'error' => 'Administrator authentication required.']);
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $targetOrderId = trim((string)($body['orderId'] ?? $_GET['orderId'] ?? ''));
    $manualTracking = trim((string)($body['trackingNumber'] ?? ''));

    $whopKey = 'apik_qYfDyFfYthB1i_C8592368_C_1ba510a01ebb7f0cca4d7d584f3474b14216ff746a6cfeb7b8b0b1a4004057';
    $whopCompanyId = 'biz_0DSMZeYhX5GeRy';
    $cjToken = getAccessToken($CJ_API_KEY);

    $state = loadStoreState();
    $orders = $state['orders'] ?? [];

    // Fetch existing Whop payments & shipments once for lookup/matching
    $whopPaymentsRes = sendGet('https://api.whop.com/api/v1/payments?first=100', ['Authorization: Bearer ' . $whopKey]);
    $whopPayments = $whopPaymentsRes['data'] ?? [];
    $whopShipmentsRes = sendGet('https://api.whop.com/api/v1/shipments?account_id=' . rawurlencode($whopCompanyId), ['Authorization: Bearer ' . $whopKey]);
    $whopShipments = $whopShipmentsRes['data'] ?? [];

    $shipmentsByPayment = [];
    foreach ($whopShipments as $sh) {
        if (!empty($sh['payment_id'])) {
            $shipmentsByPayment[$sh['payment_id']] = $sh;
        }
    }

    $updatedCount = 0;
    $pushedToWhop = 0;
    $details = [];

    foreach ($orders as &$ord) {
        if ($targetOrderId !== '' && ($ord['id'] ?? '') !== $targetOrderId) continue;

        $changed = false;

        // 1. Match whopPaymentId if missing
        if (empty($ord['whopPaymentId']) && count($whopPayments) > 0) {
            $matchedPayment = matchWhopPaymentForOrder($whopPayments, $ord);
            if ($matchedPayment && !empty($matchedPayment['id'])) {
                $ord['whopPaymentId'] = $matchedPayment['id'];
                $changed = true;
            }
        }

        // 2. Apply manual tracking if provided for this order
        if ($manualTracking !== '' && $targetOrderId !== '' && ($ord['id'] ?? '') === $targetOrderId) {
            $ord['trackingNumber'] = $manualTracking;
            $ord['cjShippingStatus'] = 'SHIPPED';
            if (($ord['status'] ?? '') !== 'DELIVERED') $ord['status'] = 'DISPATCHED';
            $changed = true;
        }

        // 3. Query CJ getOrderDetail if order has cjOrderId
        if (!empty($ord['cjOrderId']) && $cjToken) {
            $cjDetail = sendGet('https://developers.cjdropshipping.com/api2.0/v1/shopping/order/getOrderDetail?orderId=' . urlencode($ord['cjOrderId']), [
                'CJ-Access-Token: ' . $cjToken
            ]);
            logCjFulfillment("Order {$ord['id']} CJ getOrderDetail response", $cjDetail);
            if (!empty($cjDetail['result']) && is_array($cjDetail['data'] ?? null)) {
                $d = $cjDetail['data'];
                $cjStatus = strtoupper(trim((string)($d['orderStatus'] ?? '')));
                $trackNo  = trim((string)($d['trackNumber'] ?? ''));
                $carrier  = trim((string)($d['logisticName'] ?? ''));

                if ($cjStatus !== '' && ($ord['cjShippingStatus'] ?? '') !== $cjStatus) {
                    $ord['cjShippingStatus'] = $cjStatus;
                    $changed = true;
                }
                $storeStatus = ['SHIPPED' => 'DISPATCHED', 'DELIVERED' => 'DELIVERED', 'CANCELLED' => 'CANCELLED'][$cjStatus] ?? null;
                if ($storeStatus && ($ord['status'] ?? '') !== $storeStatus) {
                    $ord['status'] = $storeStatus;
                    $changed = true;
                }
                if ($trackNo !== '' && ($ord['trackingNumber'] ?? '') !== $trackNo) {
                    $ord['trackingNumber'] = $trackNo;
                    $changed = true;
                }
                if ($carrier !== '' && ($ord['trackingCarrier'] ?? '') !== $carrier) {
                    $ord['trackingCarrier'] = $carrier;
                    $changed = true;
                }
            }
        }

        $payId = $ord['whopPaymentId'] ?? '';
        $track = trim((string)($ord['trackingNumber'] ?? ''));

        // 4. Refresh existing Whop shipment status if already in Whop
        if ($payId !== '' && isset($shipmentsByPayment[$payId])) {
            $sh = $shipmentsByPayment[$payId];
            foreach (['id' => 'whopShipmentId', 'status' => 'whopShipmentStatus', 'tracking_url' => 'whopTrackingUrl'] as $remoteKey => $localKey) {
                if (!empty($sh[$remoteKey]) && ($ord[$localKey] ?? '') !== $sh[$remoteKey]) {
                    $ord[$localKey] = $sh[$remoteKey];
                    $changed = true;
                }
            }
            if (!empty($sh['tracking_number']) && ($ord['whopTrackingNumber'] ?? '') !== $sh['tracking_number']) {
                $ord['whopTrackingNumber'] = $sh['tracking_number'];
                $changed = true;
            }
            if (!empty($ord['whopShipmentId']) && $track !== '' && $track !== ($sh['tracking_number'] ?? '')) {
                $patchRes = sendJsonPatch('https://api.whop.com/api/v1/shipments/' . rawurlencode($ord['whopShipmentId']), [
                    'tracking_number' => $track,
                ], ['Authorization: Bearer ' . $whopKey]);
                logCjFulfillment("Order {$ord['id']} Whop PATCH shipment response", $patchRes);
                if (!empty($patchRes['id'])) {
                    $ord['whopTrackingNumber'] = $patchRes['tracking_number'] ?? $track;
                    $ord['whopShipmentStatus'] = $patchRes['status'] ?? $ord['whopShipmentStatus'];
                    $ord['whopTrackingUrl'] = $patchRes['tracking_url'] ?? $ord['whopTrackingUrl'];
                    $changed = true;
                } elseif (!empty($patchRes['error']['message'])) {
                    $whopErrors[] = "{$ord['id']}: " . $patchRes['error']['message'];
                }
            }
        }
        // 5. Push tracking number to Whop Shipments API if we have tracking + payment_id and not yet in Whop
        elseif ($payId !== '' && $track !== '' && empty($ord['whopShipmentId'])) {
            $shipRes = sendJsonPost('https://api.whop.com/api/v1/shipments', [
                'account_id'      => $whopCompanyId,
                'payment_id'      => $payId,
                'tracking_number' => $track,
            ], ['Authorization: Bearer ' . $whopKey]);
            logCjFulfillment("Order {$ord['id']} Whop POST /shipments response", $shipRes);

            if (!empty($shipRes['id'])) {
                $ord['whopShipmentId'] = $shipRes['id'];
                $ord['whopShipmentStatus'] = $shipRes['status'] ?? 'pre_transit';
                $ord['whopTrackingUrl'] = $shipRes['tracking_url'] ?? '';
                $pushedToWhop++;
                $changed = true;
            } elseif (!empty($shipRes['error']['message'])) {
                $whopErrors[] = "{$ord['id']}: " . $shipRes['error']['message'];
            }
        }

        if ($changed) $updatedCount++;
        $details[] = [
            'orderId'            => $ord['id'],
            'cjOrderId'          => $ord['cjOrderId'] ?? null,
            'cjShippingStatus'   => $ord['cjShippingStatus'] ?? null,
            'trackingNumber'     => $ord['trackingNumber'] ?? null,
            'whopPaymentId'      => $payId ?: null,
            'whopShipmentId'     => $ord['whopShipmentId'] ?? null,
            'whopShipmentStatus' => $ord['whopShipmentStatus'] ?? null,
        ];
    }
    unset($ord);

    if ($updatedCount > 0) {
        saveStoreState(['orders' => $orders]);
    }

    sendJson(200, [
        'success'      => true,
        'updatedCount' => $updatedCount,
        'pushedToWhop' => $pushedToWhop,
        'whopErrors'   => $whopErrors ?? [],
        'details'      => $details,
        'orders'       => $orders,
    ]);
}

http_response_code(404);
echo json_encode(['error' => 'Endpoint not found', 'uri' => $uri]);
