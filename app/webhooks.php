<?php

function dispatch_post_webhook(string $eventType, int $postId): void
{
    $post = find_post_by_id($postId, true);
    if (!$post) {
        return;
    }

    $textContent = build_post_webhook_text($post, $eventType);

    // 标准机器人与客户端接收的 JSON 格式
    $payloadArray = [
        'msgtype' => 'text',
        'text' => [
            'content' => $textContent,
        ],
    ];

    $payload = json_encode($payloadArray, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $subscriptions = array_filter(list_webhooks(), static function ($item) {
        return (int) $item['is_active'] === 1;
    });

    foreach ($subscriptions as $subscription) {
        send_webhook_request($subscription, $eventType, $payload);
    }
}

/**
 * 把订单（产品 / 备注 / 金额 / 单号）拼成一段连续文案，用于 Webhook 推送。
 */
function build_post_webhook_text(array $post, string $eventType): string
{
    $actionText = [
        'post.created' => '发布',
        'post.updated' => '修改',
        'post.deleted' => '删除',
        'post.restored' => '恢复',
    ][$eventType] ?? '更新';

    $creator = !empty($post['author_name']) ? $post['author_name'] : ($post['author_username'] ?? '订货员');

    // 拼接详细信息链接
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $detailUrl = $scheme . '://' . $host . '/?route=post-view&id=' . (int) $post['id'];

    // 产品 + 备注拼成连续文案（不输出表格）
    $productNames = [];
    foreach (get_post_products((int) $post['id']) as $product) {
        $name = trim((string) $product['name']);
        if ($name !== '') {
            $productNames[] = $name;
        }
    }

    $lines = ["{$creator} [{$actionText}] 了订单！请及时查看并处理！"];

    if ($productNames) {
        $lines[] = '- 产品：' . implode('、', $productNames);
    }

    $notes = trim((string) ($post['notes'] ?? ''));
    if ($notes !== '') {
        $lines[] = '- 备注：' . preg_replace('/\s*\n\s*/u', '；', $notes);
    }

    return implode("\n", $lines) . "\n\n查看详细信息：\n{$detailUrl}";
}

function send_webhook_request(array $subscription, string $eventType, string $payload): void
{
    $headers = [
        'Content-Type: application/json',
        'X-Webhook-Event: ' . $eventType,
    ];

    $ch = curl_init($subscription['target_url']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 10,
    ]);

    $responseBody = curl_exec($ch);
    $errorMessage = null;
    $statusCode = null;
    $isSuccess = false;

    if ($responseBody === false) {
        $errorMessage = curl_error($ch);
    } else {
        $statusCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $isSuccess = $statusCode >= 200 && $statusCode < 300;
    }

    curl_close($ch);

    record_webhook_log(
        (int) $subscription['id'],
        $eventType,
        $payload,
        $statusCode,
        $responseBody === false ? null : (string) $responseBody,
        $isSuccess,
        $errorMessage
    );
}
