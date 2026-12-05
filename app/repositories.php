<?php

function find_user_by_username(string $username): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
    $stmt->execute(['username' => $username]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function find_user_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function list_users(): array
{
    $stmt = db()->query('SELECT * FROM users ORDER BY created_at DESC');
    return $stmt->fetchAll();
}

function create_user(string $username, string $password, string $displayName, string $role = 'user'): int
{
    $time = now();
    $stmt = db()->prepare(
        'INSERT INTO users (username, password_hash, display_name, role, created_at, updated_at)
         VALUES (:username, :password_hash, :display_name, :role, :created_at, :updated_at)'
    );
    $stmt->execute([
        'username' => trim($username),
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'display_name' => trim($displayName),
        'role' => $role === 'admin' ? 'admin' : 'user',
        'created_at' => $time,
        'updated_at' => $time,
    ]);

    return (int) db()->lastInsertId();
}

function update_user_profile(int $id, string $displayName, ?string $newPassword = null): void
{
    $time = now();
    if ($newPassword !== null && $newPassword !== '') {
        $stmt = db()->prepare('UPDATE users SET display_name = :display_name, password_hash = :password_hash, updated_at = :updated_at WHERE id = :id');
        $stmt->execute([
            'id' => $id,
            'display_name' => trim($displayName),
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'updated_at' => $time,
        ]);
    } else {
        $stmt = db()->prepare('UPDATE users SET display_name = :display_name, updated_at = :updated_at WHERE id = :id');
        $stmt->execute([
            'id' => $id,
            'display_name' => trim($displayName),
            'updated_at' => $time,
        ]);
    }
}

function update_user_role(int $id, string $role): void
{
    $stmt = db()->prepare('UPDATE users SET role = :role, updated_at = :updated_at WHERE id = :id');
    $stmt->execute([
        'id' => $id,
        'role' => $role === 'admin' ? 'admin' : 'user',
        'updated_at' => now(),
    ]);
}

function count_admin_users(): int
{
    return (int) (db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() ?: 0);
}

function list_tags(bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM tags';
    if ($onlyActive) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';

    return db()->query($sql)->fetchAll();
}

function find_tag_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM tags WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $tag = $stmt->fetch();

    return $tag ?: null;
}

function create_tag(string $name, string $color = '#2563eb', int $sortOrder = 0): int
{
    $time = now();
    $stmt = db()->prepare(
        'INSERT INTO tags (name, color, sort_order, is_active, created_at, updated_at)
         VALUES (:name, :color, :sort_order, 1, :created_at, :updated_at)'
    );
    $stmt->execute([
        'name' => trim($name),
        'color' => trim($color) ?: '#2563eb',
        'sort_order' => $sortOrder,
        'created_at' => $time,
        'updated_at' => $time,
    ]);

    return (int) db()->lastInsertId();
}

function update_tag(int $id, string $name, string $color, int $sortOrder, int $isActive): void
{
    $stmt = db()->prepare(
        'UPDATE tags
         SET name = :name, color = :color, sort_order = :sort_order, is_active = :is_active, updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'name' => trim($name),
        'color' => trim($color) ?: '#2563eb',
        'sort_order' => $sortOrder,
        'is_active' => $isActive ? 1 : 0,
        'updated_at' => now(),
    ]);
}

function list_manufacturers(bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM manufacturers';
    if ($onlyActive) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';

    return db()->query($sql)->fetchAll();
}

/**
 * 只列出「当前状态（待办 / 已办）的待办事项里实际使用过」的厂家，用于筛选标签。
 */
function list_used_manufacturers(bool $isDone): array
{
    $stmt = db()->prepare('
        SELECT DISTINCT m.id, m.name, m.sort_order
        FROM post_comments c
        INNER JOIN posts p ON p.id = c.post_id
        INNER JOIN manufacturers m ON m.id = c.manufacturer_id
        WHERE c.is_picked = :is_picked
        AND p.deleted_at IS NULL
        ORDER BY m.sort_order ASC, m.id ASC
    ');
    $stmt->execute(['is_picked' => $isDone ? 1 : 0]);

    return $stmt->fetchAll();
}

/**
 * 统计当前状态（待办 / 已办）里「还没标记厂家」的事项数量，用于「无厂家」筛选标签。
 */
function count_comments_without_manufacturer(bool $isDone): int
{
    $stmt = db()->prepare('
        SELECT COUNT(*) AS count
        FROM post_comments c
        INNER JOIN posts p ON p.id = c.post_id
        WHERE c.is_picked = :is_picked
        AND p.deleted_at IS NULL
        AND c.manufacturer_id IS NULL
    ');
    $stmt->execute(['is_picked' => $isDone ? 1 : 0]);

    return (int) ($stmt->fetchColumn() ?: 0);
}

function create_manufacturer(string $name, int $sortOrder = 0): int
{
    $time = now();
    $stmt = db()->prepare(
        'INSERT INTO manufacturers (name, sort_order, is_active, created_at, updated_at)
         VALUES (:name, :sort_order, 1, :created_at, :updated_at)'
    );
    $stmt->execute([
        'name' => trim($name),
        'sort_order' => $sortOrder,
        'created_at' => $time,
        'updated_at' => $time,
    ]);

    return (int) db()->lastInsertId();
}

function update_manufacturer(int $id, string $name, int $sortOrder, int $isActive): void
{
    $stmt = db()->prepare(
        'UPDATE manufacturers
         SET name = :name, sort_order = :sort_order, is_active = :is_active, updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'name' => trim($name),
        'sort_order' => $sortOrder,
        'is_active' => $isActive ? 1 : 0,
        'updated_at' => now(),
    ]);
}

function set_comment_manufacturer(int $commentId, ?int $manufacturerId): void
{
    $stmt = db()->prepare('UPDATE post_comments SET manufacturer_id = :manufacturer_id, updated_at = :updated_at WHERE id = :id');
    $stmt->execute([
        'id' => $commentId,
        'manufacturer_id' => $manufacturerId,
        'updated_at' => now(),
    ]);
}

function create_post(int $authorId, string $content, string $orderNo, string $waybillNo, float $receivedAmount, string $notes, array $products, array $images): int
{
    $time = now();
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO posts (author_id, content, order_no, waybill_no, received_amount, notes, created_at, updated_at)
             VALUES (:author_id, :content, :order_no, :waybill_no, :received_amount, :notes, :created_at, :updated_at)'
        );
        $stmt->execute([
            'author_id' => $authorId,
            'content' => trim($content),
            'order_no' => trim($orderNo) !== '' ? trim($orderNo) : null,
            'waybill_no' => trim($waybillNo) !== '' ? trim($waybillNo) : null,
            'received_amount' => max(0, $receivedAmount),
            'notes' => trim($notes) !== '' ? trim($notes) : null,
            'created_at' => $time,
            'updated_at' => $time,
        ]);

        $postId = (int) $pdo->lastInsertId();

        if ($images) {
            $imageStmt = $pdo->prepare(
                'INSERT INTO post_images (post_id, file_path, original_name, sort_order, created_at)
                 VALUES (:post_id, :file_path, :original_name, :sort_order, :created_at)'
            );
            foreach ($images as $index => $image) {
                $imageStmt->execute([
                    'post_id' => $postId,
                    'file_path' => $image['file_path'],
                    'original_name' => $image['original_name'],
                    'sort_order' => $index + 1,
                    'created_at' => $time,
                ]);
            }
        }

        insert_post_products($pdo, $postId, $products);

        $pdo->commit();

        return $postId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * 更新订单。$touchUpdatedAt=false 时不刷新 updated_at（不触发列表重新排序）。
 */
function update_post_record(int $postId, string $content, string $orderNo, string $waybillNo, float $receivedAmount, string $notes, array $newImages, array $removeImageIds = [], bool $touchUpdatedAt = true): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $fields = 'content = :content, order_no = :order_no, waybill_no = :waybill_no,
                   received_amount = :received_amount, notes = :notes';
        $params = [
            'id' => $postId,
            'content' => trim($content),
            'order_no' => trim($orderNo) !== '' ? trim($orderNo) : null,
            'waybill_no' => trim($waybillNo) !== '' ? trim($waybillNo) : null,
            'received_amount' => max(0, $receivedAmount),
            'notes' => trim($notes) !== '' ? trim($notes) : null,
        ];

        if ($touchUpdatedAt) {
            $fields .= ', updated_at = :updated_at';
            $params['updated_at'] = now();
        }

        $stmt = $pdo->prepare('UPDATE posts SET ' . $fields . ' WHERE id = :id');
        $stmt->execute($params);

        if ($removeImageIds) {
            $placeholders = implode(',', array_fill(0, count($removeImageIds), '?'));
            $fetchStmt = $pdo->prepare("SELECT * FROM post_images WHERE post_id = ? AND id IN ($placeholders)");
            $fetchStmt->execute(array_merge([$postId], $removeImageIds));
            $images = $fetchStmt->fetchAll();

            foreach ($images as $image) {
                $absolutePath = app_config('upload_dir') . '/' . ltrim($image['file_path'], '/');
                if (is_file($absolutePath)) {
                    @unlink($absolutePath);
                }
            }

            $deleteStmt = $pdo->prepare("DELETE FROM post_images WHERE post_id = ? AND id IN ($placeholders)");
            $deleteStmt->execute(array_merge([$postId], $removeImageIds));
        }

        if ($newImages) {
            $maxSort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM post_images WHERE post_id = ' . (int) $postId)->fetchColumn();
            $imageStmt = $pdo->prepare(
                'INSERT INTO post_images (post_id, file_path, original_name, sort_order, created_at)
                 VALUES (:post_id, :file_path, :original_name, :sort_order, :created_at)'
            );
            foreach ($newImages as $offset => $image) {
                $imageStmt->execute([
                    'post_id' => $postId,
                    'file_path' => $image['file_path'],
                    'original_name' => $image['original_name'],
                    'sort_order' => $maxSort + $offset + 1,
                    'created_at' => now(),
                ]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function soft_delete_post(int $postId, int $deletedByUserId): void
{
    $stmt = db()->prepare(
        'UPDATE posts
         SET deleted_at = :deleted_at, deleted_by_user_id = :deleted_by_user_id, updated_at = :updated_at
         WHERE id = :id'
    );
    $time = now();
    $stmt->execute([
        'id' => $postId,
        'deleted_at' => $time,
        'deleted_by_user_id' => $deletedByUserId,
        'updated_at' => $time,
    ]);
}

function restore_post(int $postId): void
{
    $stmt = db()->prepare(
        'UPDATE posts
         SET deleted_at = NULL, deleted_by_user_id = NULL, updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $postId,
        'updated_at' => now(),
    ]);
}

function find_post_by_id(int $postId, bool $includeDeleted = false): ?array
{
    $sql = '
        SELECT p.*, u.display_name AS author_name, u.username AS author_username
        FROM posts p
        INNER JOIN users u ON u.id = p.author_id
        WHERE p.id = :id
    ';

    if (!$includeDeleted) {
        $sql .= ' AND p.deleted_at IS NULL';
    }

    $stmt = db()->prepare($sql . ' LIMIT 1');
    $stmt->execute(['id' => $postId]);
    $post = $stmt->fetch();

    return $post ?: null;
}

function get_post_images(int $postId): array
{
    $stmt = db()->prepare('SELECT * FROM post_images WHERE post_id = :post_id ORDER BY sort_order ASC, id ASC');
    $stmt->execute(['post_id' => $postId]);
    return $stmt->fetchAll();
}

function get_post_tags(int $postId): array
{
    $stmt = db()->prepare(
        'SELECT t.*, pt.tagged_by_user_id, u.display_name AS tagged_by_name
         FROM post_tags pt
         INNER JOIN tags t ON t.id = pt.tag_id
         LEFT JOIN users u ON u.id = pt.tagged_by_user_id
         WHERE pt.post_id = :post_id
         ORDER BY t.sort_order ASC, t.id ASC'
    );
    $stmt->execute(['post_id' => $postId]);
    return $stmt->fetchAll();
}

function get_post_comments(int $postId): array
{
    $stmt = db()->prepare(
        'SELECT c.*, u.display_name AS user_name
         FROM post_comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.post_id = :post_id
         ORDER BY c.created_at ASC, c.id ASC'
    );
    $stmt->execute(['post_id' => $postId]);
    return $stmt->fetchAll();
}

/**
 * 列表查询。
 *
 * $cursor 用于「加载更多」的游标分页：传上一页最后一条的 ['updated_at' => ..., 'id' => ...]，
 * 就按 (updated_at, id) 继续往后取。相比 OFFSET 分页，即使列表顶部新增/被编辑过记录
 * （updated_at 变化导致顺序变化），也不会重复或漏掉记录。
 */
function list_posts(array $filters, string $scope, int $currentUserId, bool $includeDeleted = false, int $limit = 0, int $offset = 0, array $cursor = []): array
{
    $conditions = [];
    $params = [];

    if ($scope === 'mine') {
        $conditions[] = 'p.author_id = :author_scope_id';
        $params['author_scope_id'] = $currentUserId;
    }

    if (!empty($cursor['updated_at']) && !empty($cursor['id'])) {
        $conditions[] = '(p.updated_at < :cursor_updated_at OR (p.updated_at = :cursor_updated_at AND p.id < :cursor_id))';
        $params['cursor_updated_at'] = (string) $cursor['updated_at'];
        $params['cursor_id'] = (int) $cursor['id'];
    }

    if ($includeDeleted) {
        $conditions[] = 'p.deleted_at IS NOT NULL';
    } else {
        $conditions[] = 'p.deleted_at IS NULL';
    }

    if (!empty($filters['keyword'])) {
        // 搜索范围：正文 / 备注 / 订单号 / 运单号 / 实收金额 / 作者 / 标签 / 产品名
        $conditions[] = '(p.content LIKE :keyword
            OR p.notes LIKE :keyword
            OR p.order_no LIKE :keyword
            OR p.waybill_no LIKE :keyword
            OR CAST(p.received_amount AS TEXT) LIKE :keyword
            OR u.display_name LIKE :keyword
            OR EXISTS (
                SELECT 1
                FROM post_tags pt2
                INNER JOIN tags t2 ON t2.id = pt2.tag_id
                WHERE pt2.post_id = p.id AND t2.name LIKE :keyword
            )
            OR EXISTS (
                SELECT 1
                FROM post_products pp
                WHERE pp.post_id = p.id AND pp.name LIKE :keyword
            )
        )';
        $params['keyword'] = '%' . trim($filters['keyword']) . '%';
    }

    if (!empty($filters['author_id'])) {
        $conditions[] = 'p.author_id = :author_id';
        $params['author_id'] = (int) $filters['author_id'];
    }

    if (!empty($filters['date_from'])) {
        $conditions[] = 'date(p.updated_at) >= :date_from';
        $params['date_from'] = $filters['date_from'];
    }

    if (!empty($filters['date_to'])) {
        $conditions[] = 'date(p.updated_at) <= :date_to';
        $params['date_to'] = $filters['date_to'];
    }

    if (!empty($filters['tag_id'])) {
        if ($filters['tag_id'] === 'pending') {
            // 待处理记录：既没有标签、也没有注释
            $conditions[] = 'NOT EXISTS (
                SELECT 1 FROM post_tags pt
                WHERE pt.post_id = p.id
            )';
            $conditions[] = 'NOT EXISTS (
                SELECT 1 FROM post_comments pc
                WHERE pc.post_id = p.id
            )';
        } elseif ($filters['tag_id'] === 'untagged' || $filters['tag_id'] === 'none' || (int) $filters['tag_id'] === -1) {
            $conditions[] = 'NOT EXISTS (
                SELECT 1 FROM post_tags pt
                WHERE pt.post_id = p.id
            )';
        } else {
            $conditions[] = 'EXISTS (
                SELECT 1 FROM post_tags pt
                WHERE pt.post_id = p.id AND pt.tag_id = :tag_id
            )';
            $params['tag_id'] = (int) $filters['tag_id'];
        }
    }

    $sql = '
        SELECT p.*, u.display_name AS author_name, u.username AS author_username
        FROM posts p
        INNER JOIN users u ON u.id = p.author_id
    ';

    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' ORDER BY p.updated_at DESC, p.id DESC';

    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $posts = $stmt->fetchAll();

    $postIds = array_map('intval', array_column($posts, 'id'));
    $imagesMap = get_images_for_posts($postIds);
    $tagsMap = get_tags_for_posts($postIds);
    $commentsMap = get_comments_for_posts($postIds);
    $productsMap = get_products_for_posts($postIds);
    $freightMap = get_freight_map_by_track_nos(array_column($posts, 'waybill_no'));

    foreach ($posts as &$post) {
        $postId = (int) $post['id'];
        $post['images'] = $imagesMap[$postId] ?? [];
        $post['tags'] = $tagsMap[$postId] ?? [];
        $post['comments'] = $commentsMap[$postId] ?? [];
        $post['comment_count'] = count($post['comments']);
        $post['products'] = $productsMap[$postId] ?? [];
        $waybillNo = trim((string) ($post['waybill_no'] ?? ''));
        $post['freight'] = $waybillNo !== '' ? ($freightMap[$waybillNo] ?? null) : null;
    }
    unset($post);

    return $posts;
}

/**
 * 批量取多个 Post 的产品明细。
 */
function get_products_for_posts(array $postIds): array
{
    if (!$postIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($postIds), '?'));
    $stmt = db()->prepare("SELECT * FROM post_products WHERE post_id IN ($placeholders) ORDER BY sort_order ASC, id ASC");
    $stmt->execute($postIds);

    $result = [];
    foreach ($stmt->fetchAll() as $product) {
        $result[(int) $product['post_id']][] = $product;
    }

    return $result;
}

function get_post_products(int $postId): array
{
    $stmt = db()->prepare('SELECT * FROM post_products WHERE post_id = :post_id ORDER BY sort_order ASC, id ASC');
    $stmt->execute(['post_id' => $postId]);

    return $stmt->fetchAll();
}

/**
 * 覆盖某个 Post 的产品明细（空名称的行会被忽略）。调用方负责事务。
 */
function insert_post_products(PDO $pdo, int $postId, array $products): void
{
    $pdo->prepare('DELETE FROM post_products WHERE post_id = :post_id')->execute(['post_id' => $postId]);

    $stmt = $pdo->prepare(
        'INSERT INTO post_products (post_id, name, unit_price, quantity, sort_order, created_at, updated_at)
         VALUES (:post_id, :name, :unit_price, :quantity, :sort_order, :created_at, :updated_at)'
    );

    $time = now();
    $sort = 0;
    foreach ($products as $product) {
        $name = trim((string) ($product['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $sort++;
        $stmt->execute([
            'post_id' => $postId,
            'name' => $name,
            'unit_price' => max(0, (float) ($product['unit_price'] ?? 0)),
            'quantity' => max(0, (float) ($product['quantity'] ?? 0)),
            'sort_order' => $sort,
            'created_at' => $time,
            'updated_at' => $time,
        ]);
    }
}

/* ==================== 运费统计（原「运费统计系统」功能） ==================== */

/**
 * 按运单号取运费记录。
 */
function find_freight_by_track_no(string $trackNo): ?array
{
    $trackNo = trim($trackNo);
    if ($trackNo === '') {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM freight_logs WHERE track_no = :track_no ORDER BY id DESC LIMIT 1');
    $stmt->execute(['track_no' => $trackNo]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * 新增一条运费记录；同一运单号已存在时不重复写入。
 *
 * @return array{status: string, id?: int}
 */
function create_freight_log(string $trackNo, float $fee, ?string $createdAt = null): array
{
    $trackNo = trim($trackNo);
    if ($trackNo === '') {
        return ['status' => 'invalid'];
    }

    if (find_freight_by_track_no($trackNo)) {
        return ['status' => 'duplicate'];
    }

    $time = $createdAt !== null && trim($createdAt) !== '' ? trim($createdAt) : now();
    $stmt = db()->prepare(
        'INSERT INTO freight_logs (track_no, carrier, fee, created_at, updated_at)
         VALUES (:track_no, :carrier, :fee, :created_at, :updated_at)'
    );
    $stmt->execute([
        'track_no' => $trackNo,
        'carrier' => detect_freight_carrier($trackNo),
        'fee' => max(0, $fee),
        'created_at' => $time,
        'updated_at' => $time,
    ]);

    return ['status' => 'ok', 'id' => (int) db()->lastInsertId()];
}

/**
 * 构造运费查询条件（报表与统计共用）。
 * $onlyUserId 不为空时，只保留与该业务员订单运单号匹配的运费记录。
 */
function freight_query_parts(string $startDate, string $endDate, string $trackNo, ?int $onlyUserId = null): array
{
    $conditions = [];
    $params = [];

    if (trim($startDate) !== '') {
        $conditions[] = 'freight_logs.created_at >= :start_date';
        $params['start_date'] = trim($startDate) . ' 00:00:00';
    }
    if (trim($endDate) !== '') {
        $conditions[] = 'freight_logs.created_at <= :end_date';
        $params['end_date'] = trim($endDate) . ' 23:59:59';
    }
    if (trim($trackNo) !== '') {
        $conditions[] = 'freight_logs.track_no LIKE :track_no';
        $params['track_no'] = '%' . trim($trackNo) . '%';
    }
    if ($onlyUserId !== null && $onlyUserId > 0) {
        // 只显示「该业务员的订单用到的运单号」对应的运费记录
        $conditions[] = 'EXISTS (
            SELECT 1 FROM posts p
            WHERE p.waybill_no = freight_logs.track_no
              AND p.deleted_at IS NULL
              AND p.author_id = :only_user_id
        )';
        $params['only_user_id'] = $onlyUserId;
    }

    return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
}

function list_freight_logs(string $startDate = '', string $endDate = '', string $trackNo = '', int $limit = 200, ?int $onlyUserId = null): array
{
    [$where, $params] = freight_query_parts($startDate, $endDate, $trackNo, $onlyUserId);

    $sql = 'SELECT * FROM freight_logs' . $where . ' ORDER BY created_at DESC, id DESC';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * @return array{count: int, fee: float}
 */
function freight_stats(string $startDate = '', string $endDate = '', string $trackNo = '', ?int $onlyUserId = null): array
{
    [$where, $params] = freight_query_parts($startDate, $endDate, $trackNo, $onlyUserId);

    $stmt = db()->prepare('SELECT COUNT(*) AS total_count, COALESCE(SUM(fee), 0) AS total_fee FROM freight_logs' . $where);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return [
        'count' => (int) ($row['total_count'] ?? 0),
        'fee' => (float) ($row['total_fee'] ?? 0),
    ];
}

/**
 * 批量按运单号取运费，返回 track_no => 记录。
 */
function get_freight_map_by_track_nos(array $trackNos): array
{
    $trackNos = array_values(array_unique(array_filter(array_map(static function ($v) {
        return trim((string) $v);
    }, $trackNos), static function ($v) {
        return $v !== '';
    })));

    if (!$trackNos) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($trackNos), '?'));
    $stmt = db()->prepare("SELECT * FROM freight_logs WHERE track_no IN ($placeholders) ORDER BY id ASC");
    $stmt->execute($trackNos);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[(string) $row['track_no']] = $row;
    }

    return $result;
}

/**
 * 覆盖某个 Post 的产品明细（自带事务）。
 */
function replace_post_products(int $postId, array $products): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        insert_post_products($pdo, $postId, $products);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * 管理员修改单价 / 数量（输入即保存）。
 */
function update_product_values(int $productId, float $unitPrice, float $quantity): void
{
    $stmt = db()->prepare(
        'UPDATE post_products
         SET unit_price = :unit_price, quantity = :quantity, updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $productId,
        'unit_price' => max(0, $unitPrice),
        'quantity' => max(0, $quantity),
        'updated_at' => now(),
    ]);
}

/* ==================== 业务员利润统计 ==================== */

/**
 * 按业务员汇总某时间段内的利润。
 * 利润 = 实收金额 − 产品成本合计（单价×数量）− 运费（按运单号关联运费表）
 *
 * @return array<int, array{user_id: int, user_name: string, post_count: int, received: float, cost: float, freight: float, profit: float}>
 */
function profit_report_by_user(string $startDate, string $endDate, ?int $onlyUserId = null): array
{
    $conditions = ['p.deleted_at IS NULL'];
    $params = [];

    if ($startDate !== '') {
        $conditions[] = 'date(p.created_at) >= :start_date';
        $params['start_date'] = $startDate;
    }
    if ($endDate !== '') {
        $conditions[] = 'date(p.created_at) <= :end_date';
        $params['end_date'] = $endDate;
    }
    if ($onlyUserId !== null && $onlyUserId > 0) {
        $conditions[] = 'p.author_id = :only_user_id';
        $params['only_user_id'] = $onlyUserId;
    }

    $sql = '
        SELECT u.id AS user_id, u.display_name AS user_name,
               COUNT(p.id) AS post_count,
               COALESCE(SUM(p.received_amount), 0) AS received,
               COALESCE(SUM(COALESCE((
                   SELECT SUM(pp.unit_price * pp.quantity) FROM post_products pp WHERE pp.post_id = p.id
               ), 0)), 0) AS cost,
               COALESCE(SUM(COALESCE((
                   SELECT f.fee FROM freight_logs f WHERE f.track_no = p.waybill_no ORDER BY f.id DESC LIMIT 1
               ), 0)), 0) AS freight
        FROM posts p
        INNER JOIN users u ON u.id = p.author_id
        WHERE ' . implode(' AND ', $conditions) . '
        GROUP BY u.id, u.display_name
    ';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $received = (float) $row['received'];
        $cost = (float) $row['cost'];
        $freight = (float) $row['freight'];

        $rows[] = [
            'user_id' => (int) $row['user_id'],
            'user_name' => (string) $row['user_name'],
            'post_count' => (int) $row['post_count'],
            'received' => $received,
            'cost' => $cost,
            'freight' => $freight,
            'profit' => $received - $cost - $freight,
        ];
    }

    usort($rows, static function ($a, $b) {
        return $b['profit'] <=> $a['profit'];
    });

    return $rows;
}

/**
 * 某时间段内的订单利润明细（最多 $limit 条）。
 */
function profit_report_posts(string $startDate, string $endDate, ?int $onlyUserId = null, int $limit = 200): array
{
    $conditions = ['p.deleted_at IS NULL'];
    $params = [];

    if ($startDate !== '') {
        $conditions[] = 'date(p.created_at) >= :start_date';
        $params['start_date'] = $startDate;
    }
    if ($endDate !== '') {
        $conditions[] = 'date(p.created_at) <= :end_date';
        $params['end_date'] = $endDate;
    }
    if ($onlyUserId !== null && $onlyUserId > 0) {
        $conditions[] = 'p.author_id = :only_user_id';
        $params['only_user_id'] = $onlyUserId;
    }

    $sql = '
        SELECT p.id, p.order_no, p.waybill_no, p.received_amount, p.created_at,
               p.author_id, u.display_name AS author_name,
               COALESCE((
                   SELECT SUM(pp.unit_price * pp.quantity) FROM post_products pp WHERE pp.post_id = p.id
               ), 0) AS cost,
               COALESCE((
                   SELECT f.fee FROM freight_logs f WHERE f.track_no = p.waybill_no ORDER BY f.id DESC LIMIT 1
               ), 0) AS freight
        FROM posts p
        INNER JOIN users u ON u.id = p.author_id
        WHERE ' . implode(' AND ', $conditions) . '
        ORDER BY p.created_at DESC, p.id DESC
        LIMIT ' . (int) $limit;

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $received = (float) $row['received_amount'];
        $cost = (float) $row['cost'];
        $freight = (float) $row['freight'];

        $rows[] = [
            'id' => (int) $row['id'],
            'order_no' => (string) ($row['order_no'] ?? ''),
            'waybill_no' => (string) ($row['waybill_no'] ?? ''),
            'author_id' => (int) $row['author_id'],
            'author_name' => (string) $row['author_name'],
            'created_at' => (string) $row['created_at'],
            'received' => $received,
            'cost' => $cost,
            'freight' => $freight,
            'profit' => $received - $cost - $freight,
        ];
    }

    return $rows;
}

/**
 * 批量取多个 Post 的图片，避免列表页逐条查询（N+1）。
 */
function get_images_for_posts(array $postIds): array
{
    if (!$postIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($postIds), '?'));
    $stmt = db()->prepare("SELECT * FROM post_images WHERE post_id IN ($placeholders) ORDER BY sort_order ASC, id ASC");
    $stmt->execute($postIds);

    $result = [];
    foreach ($stmt->fetchAll() as $image) {
        $result[(int) $image['post_id']][] = $image;
    }

    return $result;
}

function get_tags_for_posts(array $postIds): array
{
    if (!$postIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($postIds), '?'));
    $stmt = db()->prepare(
        "SELECT pt.post_id, t.*, pt.tagged_by_user_id, u.display_name AS tagged_by_name
         FROM post_tags pt
         INNER JOIN tags t ON t.id = pt.tag_id
         LEFT JOIN users u ON u.id = pt.tagged_by_user_id
         WHERE pt.post_id IN ($placeholders)
         ORDER BY t.sort_order ASC, t.id ASC"
    );
    $stmt->execute($postIds);

    $result = [];
    foreach ($stmt->fetchAll() as $tag) {
        $result[(int) $tag['post_id']][] = $tag;
    }

    return $result;
}

function get_comments_for_posts(array $postIds): array
{
    if (!$postIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($postIds), '?'));
    $stmt = db()->prepare(
        "SELECT c.*, u.display_name AS user_name
         FROM post_comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.post_id IN ($placeholders)
         ORDER BY c.created_at ASC, c.id ASC"
    );
    $stmt->execute($postIds);

    $result = [];
    foreach ($stmt->fetchAll() as $comment) {
        $result[(int) $comment['post_id']][] = $comment;
    }

    return $result;
}

function count_post_comments(int $postId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM post_comments WHERE post_id = :post_id');
    $stmt->execute(['post_id' => $postId]);
    return (int) $stmt->fetchColumn();
}

function replace_post_tags(int $postId, array $tagIds, int $taggedByUserId): void
{
    $tagIds = array_values(array_unique(array_map('intval', $tagIds)));
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $deleteStmt = $pdo->prepare('DELETE FROM post_tags WHERE post_id = :post_id');
        $deleteStmt->execute(['post_id' => $postId]);

        if ($tagIds) {
            $insertStmt = $pdo->prepare(
                'INSERT INTO post_tags (post_id, tag_id, tagged_by_user_id, created_at)
                 VALUES (:post_id, :tag_id, :tagged_by_user_id, :created_at)'
            );
            foreach ($tagIds as $tagId) {
                $insertStmt->execute([
                    'post_id' => $postId,
                    'tag_id' => $tagId,
                    'tagged_by_user_id' => $taggedByUserId,
                    'created_at' => now(),
                ]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function toggle_post_tag(int $postId, int $tagId, int $taggedByUserId): bool
{
    $stmt = db()->prepare('SELECT id FROM post_tags WHERE post_id = :post_id AND tag_id = :tag_id LIMIT 1');
    $stmt->execute(['post_id' => $postId, 'tag_id' => $tagId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $del = db()->prepare('DELETE FROM post_tags WHERE post_id = :post_id AND tag_id = :tag_id');
        $del->execute(['post_id' => $postId, 'tag_id' => $tagId]);
        return false; // 已移除
    } else {
        $ins = db()->prepare('INSERT INTO post_tags (post_id, tag_id, tagged_by_user_id, created_at) VALUES (:post_id, :tag_id, :tagged_by_user_id, :created_at)');
        $ins->execute([
            'post_id' => $postId,
            'tag_id' => $tagId,
            'tagged_by_user_id' => $taggedByUserId,
            'created_at' => now(),
        ]);
        return true; // 已添加
    }
}

function create_comment(int $postId, int $userId, string $content): int
{
    $stmt = db()->prepare(
        'INSERT INTO post_comments (post_id, user_id, content, is_done, is_ordered, is_picked, done_at, created_at, updated_at)
         VALUES (:post_id, :user_id, :content, 0, 0, 0, NULL, :created_at, :updated_at)'
    );
    $time = now();
    $stmt->execute([
        'post_id' => $postId,
        'user_id' => $userId,
        'content' => trim($content),
        'created_at' => $time,
        'updated_at' => $time,
    ]);

    return (int) db()->lastInsertId();
}

function find_comment_by_id(int $commentId): ?array
{
    $stmt = db()->prepare('SELECT * FROM post_comments WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $commentId]);
    $comment = $stmt->fetch();

    return $comment ?: null;
}

/**
 * 写入「订 / 取」两个勾选状态。is_done 仍与「取」保持同步，兼容旧逻辑与旧数据。
 */
function set_comment_flags(int $commentId, int $isOrdered, int $isPicked): void
{
    $isOrdered = $isOrdered ? 1 : 0;
    $isPicked = $isPicked ? 1 : 0;

    $stmt = db()->prepare(
        'UPDATE post_comments
         SET is_ordered = :is_ordered, is_picked = :is_picked, is_done = :is_done,
             done_at = :done_at, updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $commentId,
        'is_ordered' => $isOrdered,
        'is_picked' => $isPicked,
        'is_done' => $isPicked,
        'done_at' => $isPicked ? now() : null,
        'updated_at' => now(),
    ]);
}

/**
 * 删除一条待办（注释）。
 */
function delete_comment(int $commentId): void
{
    $stmt = db()->prepare('DELETE FROM post_comments WHERE id = :id');
    $stmt->execute(['id' => $commentId]);
}

function list_comments_by_status(bool $isDone, string $keyword = ''): array
{
    $conditions = ['c.is_picked = :is_picked', 'p.deleted_at IS NULL'];
    $params = ['is_picked' => $isDone ? 1 : 0];

    if (trim($keyword) !== '') {
        $conditions[] = '(c.content LIKE :keyword OR m.name LIKE :keyword)';
        $params['keyword'] = '%' . trim($keyword) . '%';
    }

    $stmt = db()->prepare('
        SELECT c.*, p.content AS post_content, p.id AS post_id, u.display_name AS user_name, au.display_name AS post_author_name,
               m.name AS manufacturer_name
        FROM post_comments c
        INNER JOIN posts p ON p.id = c.post_id
        INNER JOIN users u ON u.id = c.user_id
        INNER JOIN users au ON au.id = p.author_id
        LEFT JOIN manufacturers m ON m.id = c.manufacturer_id
        WHERE ' . implode(' AND ', $conditions) . '
        ORDER BY c.created_at DESC, c.id DESC
    ');
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function list_webhooks(): array
{
    return db()->query('SELECT * FROM webhook_subscriptions ORDER BY created_at DESC')->fetchAll();
}

function create_webhook(string $name, string $targetUrl, string $secret = ''): int
{
    $time = now();
    $stmt = db()->prepare(
        'INSERT INTO webhook_subscriptions (name, target_url, secret, is_active, created_at, updated_at)
         VALUES (:name, :target_url, :secret, 1, :created_at, :updated_at)'
    );
    $stmt->execute([
        'name' => trim($name),
        'target_url' => trim($targetUrl),
        'secret' => trim($secret),
        'created_at' => $time,
        'updated_at' => $time,
    ]);

    return (int) db()->lastInsertId();
}

function toggle_webhook(int $id): void
{
    $stmt = db()->prepare(
        'UPDATE webhook_subscriptions
         SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END, updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'updated_at' => now(),
    ]);
}

function delete_webhook(int $id): void
{
    $stmt = db()->prepare('DELETE FROM webhook_subscriptions WHERE id = :id');
    $stmt->execute(['id' => $id]);
}

function record_webhook_log(?int $subscriptionId, string $eventType, string $payload, ?int $responseStatus, ?string $responseBody, bool $isSuccess, ?string $errorMessage): void
{
    $stmt = db()->prepare(
        'INSERT INTO webhook_logs (
            subscription_id, event_type, payload, response_status, response_body, is_success, error_message, created_at
         ) VALUES (
            :subscription_id, :event_type, :payload, :response_status, :response_body, :is_success, :error_message, :created_at
         )'
    );
    $stmt->execute([
        'subscription_id' => $subscriptionId,
        'event_type' => $eventType,
        'payload' => $payload,
        'response_status' => $responseStatus,
        'response_body' => $responseBody,
        'is_success' => $isSuccess ? 1 : 0,
        'error_message' => $errorMessage,
        'created_at' => now(),
    ]);
}

function list_recent_webhook_logs(): array
{
    $sql = '
        SELECT wl.*, ws.name AS webhook_name
        FROM webhook_logs wl
        LEFT JOIN webhook_subscriptions ws ON ws.id = wl.subscription_id
        ORDER BY wl.created_at DESC, wl.id DESC
        LIMIT 50
    ';

    return db()->query($sql)->fetchAll();
}

function list_tags_with_counts(bool $onlyActive = true): array
{
    $sql = '
        SELECT t.*, COUNT(pt.id) AS post_count
        FROM tags t
        LEFT JOIN post_tags pt ON pt.tag_id = t.id
        LEFT JOIN posts p ON p.id = pt.post_id AND p.deleted_at IS NULL
    ';
    if ($onlyActive) {
        $sql .= ' WHERE t.is_active = 1 ';
    }
    $sql .= ' GROUP BY t.id ORDER BY t.sort_order ASC, t.id ASC';

    return db()->query($sql)->fetchAll();
}

function count_untagged_posts(string $scope = 'all', int $currentUserId = 0): int
{
    $conditions = [
        'p.deleted_at IS NULL',
        'NOT EXISTS (
            SELECT 1 FROM post_tags pt WHERE pt.post_id = p.id
        )',
    ];
    $params = [];

    if ($scope === 'mine' && $currentUserId > 0) {
        $conditions[] = 'p.author_id = :author_id';
        $params['author_id'] = $currentUserId;
    }

    $sql = 'SELECT COUNT(*) AS count FROM posts p WHERE ' . implode(' AND ', $conditions);
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return (int) ($stmt->fetchColumn() ?: 0);
}

function count_pending_posts(string $scope = 'all', int $currentUserId = 0): int
{
    $conditions = [
        'p.deleted_at IS NULL',
        'NOT EXISTS (
            SELECT 1 FROM post_tags pt WHERE pt.post_id = p.id
        )',
        'NOT EXISTS (
            SELECT 1 FROM post_comments pc WHERE pc.post_id = p.id
        )',
    ];
    $params = [];

    if ($scope === 'mine' && $currentUserId > 0) {
        $conditions[] = 'p.author_id = :author_id';
        $params['author_id'] = $currentUserId;
    }

    $sql = 'SELECT COUNT(*) AS count FROM posts p WHERE ' . implode(' AND ', $conditions);
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return (int) ($stmt->fetchColumn() ?: 0);
}

function get_active_post_dates(string $yearMonth, string $scope = 'all', int $currentUserId = 0): array
{
    $conditions = [
        "strftime('%Y-%m', p.created_at) = :ym",
        'p.deleted_at IS NULL'
    ];
    $params = ['ym' => $yearMonth];

    if ($scope === 'mine' && $currentUserId > 0) {
        $conditions[] = 'p.author_id = :author_id';
        $params['author_id'] = $currentUserId;
    }

    $sql = '
        SELECT DISTINCT strftime("%Y-%m-%d", p.created_at) AS post_date, COUNT(*) AS count
        FROM posts p
        WHERE ' . implode(' AND ', $conditions) . '
        GROUP BY post_date
    ';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $result = [];
    foreach ($rows as $row) {
        $result[$row['post_date']] = (int) $row['count'];
    }

    return $result;
}

