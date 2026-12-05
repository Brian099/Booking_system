<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

function render_memos_sidebar(?array $user, array $queryParams): void
{
    $activeRoute = route_name();
    $isAdminViewer = is_admin();
    $filterRoute = in_array($activeRoute, ['posts', 'my-posts', 'recycle-bin'], true)
        ? $activeRoute
        : ($isAdminViewer ? 'posts' : 'my-posts');
    $currentKeyword = (string) ($queryParams['keyword'] ?? '');
    $selectedTag = (string) ($queryParams['tag_id'] ?? '');
    $isUntaggedSelected = in_array($selectedTag, ['untagged', '-1', 'none'], true);
    $selectedTagId = (!$isUntaggedSelected && is_numeric($selectedTag)) ? (int) $selectedTag : 0;
    $selectedDate = (string) ($queryParams['date_from'] ?? '');
    if ($selectedDate !== '' && $selectedDate !== (string) ($queryParams['date_to'] ?? '')) {
        $selectedDate = ''; // 不是单日筛选
    }

    // 计算月历逻辑
    $calYm = (string) ($_GET['cal_ym'] ?? date('Y-m'));
    if (!preg_match('/^\d{4}-\d{2}$/', $calYm)) {
        $calYm = date('Y-m');
    }
    $calTime = strtotime($calYm . '-01');
    $prevYm = date('Y-m', strtotime('-1 month', $calTime));
    $nextYm = date('Y-m', strtotime('+1 month', $calTime));
    $currentYearMonthText = date('Y年n月', $calTime);

    $scope = ($filterRoute === 'my-posts' || ($filterRoute === 'recycle-bin' && !$isAdminViewer)) ? 'mine' : 'all';
    $activeDays = get_active_post_dates($calYm, $scope, (int) ($user['id'] ?? 0));
    $tags = list_tags_with_counts(true);
    $untaggedCount = count_untagged_posts($scope, (int) ($user['id'] ?? 0));
    $isPendingSelected = $selectedTag === 'pending';
    $pendingCount = count_pending_posts($scope, (int) ($user['id'] ?? 0));

    // 计算日历网格
    $firstDayOfWeek = (int) date('w', $calTime); // 0 (Sunday) to 6 (Saturday)
    $daysInMonth = (int) date('t', $calTime);
    $todayStr = today();
    ?>
    <aside class="app-sidebar">
        <div class="sidebar-header">
            <div class="sidebar-brand">
                <div class="sidebar-logo">M</div>
                <div class="sidebar-title"><?= h(app_config('app_name')) ?></div>
            </div>
            <div class="sidebar-header-actions">
                <button type="button" class="sidebar-cal-toggle-btn" id="sidebar-cal-toggle-btn" onclick="toggleMobileCalendar()" aria-label="弹出/收起日历" title="弹出/收起日历">
                    <span class="cal-btn-icon">📅</span>
                </button>
                <button type="button" class="sidebar-toggle-btn" id="sidebar-toggle-btn" onclick="toggleMobileSidebar()" aria-label="展开/收起菜单" title="展开/收起菜单">
                    <span class="hamburger-line"></span>
                    <span class="hamburger-line"></span>
                    <span class="hamburger-line"></span>
                </button>
            </div>
        </div>

        <!-- 搜索框：手机端仅在「全部记录 / 我的记录」显示 -->
        <?php $showMobileSearch = in_array($activeRoute, ['posts', 'my-posts'], true); ?>
        <form method="get" action="/" class="search-form <?= $showMobileSearch ? '' : 'search-form-hide-mobile' ?>">
            <input type="hidden" name="route" value="<?= h($filterRoute) ?>">
            <span class="search-icon">🔍</span>
            <input type="text" name="keyword" class="search-input" value="<?= h($currentKeyword) ?>" placeholder="搜索内容 / 订单号 / 运单号 / 金额…">
        </form>

        <!-- 独立月历组件区 (手机端通过日历按钮弹出/收起，PC端常驻显示) -->
        <div class="sidebar-calendar-section" id="sidebar-calendar-section">
            <div class="calendar-card">
                <div class="calendar-header">
                    <span><?= h($currentYearMonthText) ?></span>
                    <div>
                        <a href="/?route=<?= h($filterRoute) ?>&cal_ym=<?= h($prevYm) ?>" class="calendar-nav-btn">&lt;</a>
                        <a href="/?route=<?= h($filterRoute) ?>&cal_ym=<?= h($nextYm) ?>" class="calendar-nav-btn">&gt;</a>
                    </div>
                </div>
                <div class="calendar-grid">
                    <div class="calendar-weekday">日</div>
                    <div class="calendar-weekday">一</div>
                    <div class="calendar-weekday">二</div>
                    <div class="calendar-weekday">三</div>
                    <div class="calendar-weekday">四</div>
                    <div class="calendar-weekday">五</div>
                    <div class="calendar-weekday">六</div>

                    <?php for ($i = 0; $i < $firstDayOfWeek; $i++): ?>
                        <div class="calendar-day other-month"></div>
                    <?php endfor; ?>

                    <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                        <?php
                        $dayStr = sprintf('%s-%02d', $calYm, $day);
                        $hasPost = !empty($activeDays[$dayStr]);
                        $isSelected = ($selectedDate === $dayStr);
                        $isToday = ($dayStr === $todayStr);

                        $targetUrl = $isSelected
                            ? '/?route=' . h($filterRoute) // 点击已选中的日期取消筛选
                            : '/?route=' . h($filterRoute) . '&date_from=' . $dayStr . '&date_to=' . $dayStr;
                        ?>
                        <a href="<?= $targetUrl ?>"
                           class="calendar-day <?= $hasPost ? 'has-post' : '' ?> <?= $isSelected ? 'is-selected' : '' ?> <?= $isToday ? 'is-today' : '' ?>"
                           title="<?= $dayStr ?><?= $hasPost ? ' (' . $activeDays[$dayStr] . '条记录)' : '' ?>">
                            <?= $day ?>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <!-- 手机端可折叠内容区 (三条杠控制：菜单、标签、用户信息) -->
        <div class="sidebar-collapsible" id="sidebar-collapsible">
            <!-- 导航菜单 -->
            <nav class="sidebar-menu">
                <?php if ($isAdminViewer): ?>
                    <a class="nav-item <?= ($activeRoute === 'posts' && !$isPendingSelected) ? 'active' : '' ?>" href="/?route=posts">
                        <span class="icon">📋</span> 全部记录
                    </a>
                <?php endif; ?>
                <a class="nav-item <?= ($activeRoute === 'my-posts' && !$isPendingSelected) ? 'active' : '' ?>" href="/?route=my-posts">
                    <span class="icon">👤</span> 我的记录
                </a>
                <a class="nav-item <?= ($activeRoute === $filterRoute && $isPendingSelected) ? 'active' : '' ?>" href="/?route=<?= h($isAdminViewer ? 'posts' : 'my-posts') ?>&tag_id=pending" title="既没有标签、也没有注释的记录">
                    <span class="icon">🕒</span> 待处理记录
                    <span class="tag-badge" id="pending-count-badge" style="margin-left: auto; <?= $pendingCount > 0 ? '' : 'display: none;' ?>"><?= $pendingCount ?></span>
                </a>
                <?php if ($isAdminViewer): ?>
                    <a class="nav-item <?= $activeRoute === 'pending-comments' ? 'active' : '' ?>" href="/?route=pending-comments">
                        <span class="icon">✅</span> 待办事项
                    </a>
                <?php endif; ?>
                <a class="nav-item <?= $activeRoute === 'recycle-bin' && !$isPendingSelected ? 'active' : '' ?>" href="/?route=recycle-bin">
                    <span class="icon">🗑️</span> 回收站
                </a>
                <?php if ($isAdminViewer): ?>
                    <a class="nav-item <?= $activeRoute === 'freight' ? 'active' : '' ?>" href="/?route=freight">
                        <span class="icon">🚚</span> 运费录入
                    </a>
                <?php endif; ?>
                <a class="nav-item <?= in_array($activeRoute, ['freight-report'], true) ? 'active' : '' ?>" href="/?route=freight-report">
                    <span class="icon">📊</span> 运费报表
                </a>
                <a class="nav-item <?= $activeRoute === 'profit-report' ? 'active' : '' ?>" href="/?route=profit-report">
                    <span class="icon">📈</span> 利润统计
                </a>
            </nav>

            <!-- 标签区 -->
            <div>
                <div class="sidebar-section-title">
                    <span>标签分类</span>
                </div>
                <div class="tag-tree-list">
                    <a href="/?route=<?= h($filterRoute) ?>&tag_id=untagged" class="tag-tree-item <?= ($isUntaggedSelected && in_array($activeRoute, ['posts', 'my-posts', 'recycle-bin'], true)) ? 'active' : '' ?>">
                        <span style="display: flex; align-items: center; gap: 6px;">
                            <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #94a3b8;"></span>
                            无标签
                        </span>
                        <?php if ($untaggedCount > 0): ?>
                            <span class="tag-badge" id="untagged-count-badge"><?= $untaggedCount ?></span>
                        <?php else: ?>
                            <span class="tag-badge" id="untagged-count-badge" style="display: none;">0</span>
                        <?php endif; ?>
                    </a>
                    <?php foreach ($tags as $tag): ?>
                        <a href="/?route=<?= h($filterRoute) ?>&tag_id=<?= (int) $tag['id'] ?>" class="tag-tree-item <?= ($selectedTagId === (int) $tag['id'] && in_array($activeRoute, ['posts', 'my-posts', 'recycle-bin'], true)) ? 'active' : '' ?>">
                            <span style="display: flex; align-items: center; gap: 6px;">
                                <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: <?= h($tag['color']) ?>;"></span>
                                <?= h($tag['name']) ?>
                            </span>
                            <?php if ((int) $tag['post_count'] > 0): ?>
                                <span class="tag-badge"><?= (int) $tag['post_count'] ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 底部用户信息（点击进入设置） -->
            <?php if ($user): ?>
                <div class="sidebar-user">
                    <a href="/?route=settings" class="user-info-btn <?= $activeRoute === 'settings' ? 'active' : '' ?>" title="点击进入系统与个人设置">
                        <div class="user-avatar"><?= mb_substr($user['display_name'], 0, 1, 'UTF-8') ?></div>
                        <div class="user-meta-box">
                            <div class="user-name"><?= h($user['display_name']) ?> <span class="settings-badge-icon">⚙️</span></div>
                            <div class="user-role"><?= $user['role'] === 'admin' ? '系统管理员' : '订货员' ?></div>
                        </div>
                    </a>
                    <form method="post" action="/?route=logout">
                        <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                        <button class="logout-btn" type="submit" title="退出登录">退出</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </aside>
    <?php
}

function render_header(string $title, ?array $user = null): void
{
    ?>
    <!doctype html>
    <html lang="zh-CN">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h(page_title($title)) ?></title>
        <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
        <link rel="stylesheet" href="/assets/app.css">
    </head>
    <body>
    <div id="toast-container" class="toast-container" aria-live="polite">
        <?php foreach (['success', 'error'] as $flashType): ?>
            <?php if ($message = flash($flashType)): ?>
                <div class="toast-item toast-<?= $flashType ?>" data-auto-dismiss="3500">
                    <span class="toast-icon"><?= $flashType === 'success' ? '✓' : '!' ?></span>
                    <span class="toast-message"><?= h($message) ?></span>
                    <button type="button" class="toast-close" onclick="dismissToast(this.closest('.toast-item'))" aria-label="关闭">&times;</button>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <div class="app-layout">
    <?php
    if ($user) {
        render_memos_sidebar($user, $_GET);
    }
    ?>
    <main class="app-main">
    <?php
}

function render_footer(): void
{
    ?>
    </main>
    </div>
    <script>
        window.APP = window.APP || {};
        window.APP.listSource = <?= json_encode(route_name(), JSON_UNESCAPED_SLASHES) ?>;

        // 刷新侧边栏「待处理记录」「无标签」计数
        async function refreshPendingCount() {
            const source = (window.APP && window.APP.listSource) || 'posts';
            try {
                const response = await fetch('/?route=pending-count&source=' + encodeURIComponent(source), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                const data = await response.json();
                if (typeof data.pending === 'number') {
                    const badge = document.getElementById('pending-count-badge');
                    if (badge) {
                        badge.textContent = data.pending;
                        badge.style.display = data.pending > 0 ? '' : 'none';
                    }
                }
                if (typeof data.untagged === 'number') {
                    const badge = document.getElementById('untagged-count-badge');
                    if (badge) {
                        badge.textContent = data.untagged;
                        badge.style.display = data.untagged > 0 ? '' : 'none';
                    }
                }
            } catch (err) {
                console.error('刷新待处理数量失败', err);
            }
        }

        // Toast 消息提示管理与自动隐藏
        function dismissToast(el) {
            if (!el || el.classList.contains('toast-hiding')) return;
            el.classList.add('toast-hiding');
            setTimeout(function () {
                if (el.parentNode) el.parentNode.removeChild(el);
            }, 300);
        }

        function initToastAutoDismiss() {
            document.querySelectorAll('.toast-item').forEach(function (el) {
                const duration = parseInt(el.getAttribute('data-auto-dismiss') || '3500', 10);
                let timer = null;
                function startTimer() {
                    timer = setTimeout(function () {
                        dismissToast(el);
                    }, duration);
                }
                el.addEventListener('mouseenter', function () {
                    if (timer) clearTimeout(timer);
                });
                el.addEventListener('mouseleave', function () {
                    startTimer();
                });
                startTimer();
            });
        }
        initToastAutoDismiss();

        // 产品单价 / 数量：管理员输入即保存（元素动态追加，用事件委托）
        (function () {
            var timers = {};
            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            var token = csrfMeta ? csrfMeta.getAttribute('content') : '';

            function saveProductRow(row) {
                var priceInput = row.querySelector('input[data-field="unit_price"]');
                var qtyInput = row.querySelector('input[data-field="quantity"]');
                if (!priceInput || !qtyInput) {
                    return;
                }

                var table = row.closest('.product-table');
                var postId = table ? table.getAttribute('data-post-id') : '';

                var fd = new FormData();
                fd.append('_token', token);
                fd.append('product_id', row.getAttribute('data-product-id'));
                fd.append('unit_price', priceInput.value === '' ? '0' : priceInput.value);
                fd.append('quantity', qtyInput.value === '' ? '0' : qtyInput.value);

                fetch('/?route=product-update', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: fd
                })
                .then(function (resp) { return resp.json(); })
                .then(function (data) {
                    if (!data.success) {
                        alert(data.message || '保存失败');
                        return;
                    }

                    var subtotalEl = row.querySelector('.product-subtotal');
                    if (subtotalEl) {
                        subtotalEl.textContent = '¥' + data.subtotal;
                    }

                    var card = postId ? document.getElementById('memo-card-' + postId) : null;
                    if (!card) {
                        return;
                    }
                    var totalEl = card.querySelector('.product-total');
                    if (totalEl) {
                        totalEl.textContent = '¥' + data.total;
                    }
                    var profitEl = card.querySelector('.memo-profit-value');
                    if (profitEl) {
                        profitEl.textContent = '¥' + data.profit;
                    }
                    var profitBox = card.querySelector('.memo-profit');
                    if (profitBox) {
                        profitBox.classList.toggle('negative', !!data.profit_negative);
                    }
                })
                .catch(function () {
                    alert('保存失败，请重试');
                });
            }

            function scheduleSave(input, delay) {
                var row = input.closest('tr');
                if (!row) {
                    return;
                }
                var id = row.getAttribute('data-product-id');
                clearTimeout(timers[id]);
                if (delay > 0) {
                    timers[id] = setTimeout(function () { saveProductRow(row); }, delay);
                } else {
                    saveProductRow(row);
                }
            }

            document.addEventListener('input', function (event) {
                var input = event.target;
                if (input.classList && input.classList.contains('product-input')) {
                    scheduleSave(input, 700);
                }
            });

            document.addEventListener('change', function (event) {
                var input = event.target;
                if (input.classList && input.classList.contains('product-input')) {
                    scheduleSave(input, 0);
                }
            });
        })();

        window.showToast = function (message, type, duration) {
            type = type || 'success';
            duration = duration || 3500;
            let container = document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                container.className = 'toast-container';
                document.body.appendChild(container);
            }
            const item = document.createElement('div');
            item.className = 'toast-item toast-' + (type === 'error' ? 'error' : 'success');
            item.setAttribute('data-auto-dismiss', duration);

            const icon = document.createElement('span');
            icon.className = 'toast-icon';
            icon.textContent = type === 'error' ? '!' : '✓';

            const msg = document.createElement('span');
            msg.className = 'toast-message';
            msg.textContent = message;

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'toast-close';
            closeBtn.innerHTML = '&times;';
            closeBtn.onclick = function () { dismissToast(item); };

            item.appendChild(icon);
            item.appendChild(msg);
            item.appendChild(closeBtn);
            container.appendChild(item);

            let timer = setTimeout(function () { dismissToast(item); }, duration);
            item.addEventListener('mouseenter', function () { if (timer) clearTimeout(timer); });
            item.addEventListener('mouseleave', function () { timer = setTimeout(function () { dismissToast(item); }, duration); });
        };

        // 手机端独立月历折叠/展开
        function toggleMobileCalendar() {
            const cal = document.getElementById('sidebar-calendar-section');
            const btn = document.getElementById('sidebar-cal-toggle-btn');
            if (!cal) return;
            cal.classList.toggle('open');
            if (btn) btn.classList.toggle('active');
        }

        // 手机端侧边栏菜单折叠/展开
        function toggleMobileSidebar() {
            const el = document.getElementById('sidebar-collapsible');
            const btn = document.getElementById('sidebar-toggle-btn');
            if (!el) return;
            el.classList.toggle('open');
            if (btn) btn.classList.toggle('active');
        }

        // 初始化剪贴板与文件上传实时缩略图预览
        function initPasteAndUpload(config) {
            const textarea = document.getElementById(config.textareaId);
            const fileInput = document.getElementById(config.fileInputId);
            const previewBox = document.getElementById(config.previewBoxId);
            const statusNode = document.getElementById(config.statusId);
            if (!textarea || !fileInput) return;

            let fileList = [];

            function syncToFileTransfer() {
                if (typeof DataTransfer === 'undefined') return;
                const dt = new DataTransfer();
                fileList.forEach(function (f) { dt.items.add(f); });
                fileInput.files = dt.files;
            }

            function updatePreview() {
                if (!previewBox) return;
                previewBox.innerHTML = '';
                if (fileList.length === 0) {
                    previewBox.style.display = 'none';
                    if (statusNode) statusNode.textContent = '';
                    return;
                }

                previewBox.style.display = 'flex';
                if (statusNode) statusNode.textContent = '📎 待上传 ' + fileList.length + ' 张图片';

                fileList.forEach(function (file, index) {
                    const item = document.createElement('div');
                    item.className = 'memo-preview-item';

                    const img = document.createElement('img');
                    img.src = URL.createObjectURL(file);
                    img.onload = function() { URL.revokeObjectURL(this.src); };

                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'memo-preview-remove';
                    removeBtn.innerHTML = '✕';
                    removeBtn.title = '删除此图片';
                    removeBtn.onclick = function (e) {
                        e.preventDefault();
                        fileList.splice(index, 1);
                        syncToFileTransfer();
                        updatePreview();
                    };

                    item.appendChild(img);
                    item.appendChild(removeBtn);
                    previewBox.appendChild(item);
                });
            }

            // 监听文件 input change
            fileInput.addEventListener('change', function () {
                Array.from(this.files || []).forEach(function (f) {
                    if (f.type.indexOf('image/') === 0) {
                        fileList.push(f);
                    }
                });
                syncToFileTransfer();
                updatePreview();
            });

            // 监听 textarea 的 paste 事件
            textarea.addEventListener('paste', function (e) {
                if (!e.clipboardData) return;
                const items = Array.from(e.clipboardData.items || []);
                const files = Array.from(e.clipboardData.files || []);

                let added = false;

                // 优先从 files 读取
                files.forEach(function (f) {
                    if (f.type && f.type.indexOf('image/') === 0) {
                        fileList.push(f);
                        added = true;
                    }
                });

                // 从 items (截图二进制数据流) 读取
                if (!added) {
                    items.forEach(function (item, idx) {
                        if (item.type && item.type.indexOf('image/') === 0) {
                            const blob = item.getAsFile();
                            if (blob) {
                                const ext = (blob.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                                const newFile = new File([blob], 'paste-' + Date.now() + '-' + idx + '.' + ext, { type: blob.type });
                                fileList.push(newFile);
                                added = true;
                            }
                        }
                    });
                }

                if (added) {
                    syncToFileTransfer();
                    updatePreview();
                }
            });
        }

        // 初始化主页发帖框粘贴与预览（粘贴到产品/备注输入框即可上传截图）
        initPasteAndUpload({
            textareaId: 'product-lines-input',
            fileInputId: 'quick-image-input',
            previewBoxId: 'quick-image-preview-box',
            statusId: 'quick-image-status'
        });

        // 编辑页：同样支持粘贴/选择图片预览
        initPasteAndUpload({
            textareaId: 'edit-product-lines',
            fileInputId: 'edit-images-input',
            previewBoxId: 'edit-image-preview-box',
            statusId: 'edit-images-input-status'
        });

        // 标签下拉框切换 (创建框)
        function toggleTagPopover(btn) {
            const container = btn.closest('.tag-select-container');
            if (container) {
                container.classList.toggle('open');
            }
        }

        // 快捷打标签异步无刷新切换
        async function togglePostTagAsync(postId, tagId) {
            // 点击选择标签后自动隐藏标签气泡/菜单
            document.querySelectorAll('.reaction-popover-container.open').forEach(function(el) {
                el.classList.remove('open');
            });

            const formData = new FormData();
            formData.append('_token', '<?= h(csrf_token()) ?>');
            formData.append('post_id', postId);
            formData.append('tag_id', tagId);

            try {
                const response = await fetch('/?route=post-tag-toggle', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    const card = document.getElementById('memo-card-' + postId);
                    if (!card) return;
                    const chipsContainer = card.querySelector('.reaction-chips-container');
                    const pickerMenu = card.querySelector('.reaction-picker-menu');

                    // 更新底部展示的胶囊
                    if (chipsContainer) {
                        chipsContainer.innerHTML = '';
                        (data.tags || []).forEach(function (tag) {
                            const chip = document.createElement('span');
                            chip.className = 'reaction-chip active';
                            chip.style.background = tag.color + '18';
                            chip.style.color = tag.color;
                            chip.style.borderColor = tag.color + '55';
                            chip.title = '点击移除此标签';
                            chip.onclick = function() { togglePostTagAsync(postId, tag.id); };
                            chip.innerHTML = '<span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: ' + tag.color + ';"></span> ' + tag.name;
                            chipsContainer.appendChild(chip);
                        });
                    }

                    // 更新下拉菜单里的对勾与高亮状态
                    if (pickerMenu) {
                        const currentTagIds = (data.tags || []).map(function(t) { return parseInt(t.id, 10); });
                        pickerMenu.querySelectorAll('.reaction-menu-item').forEach(function(item) {
                            const tId = parseInt(item.getAttribute('data-tag-id'), 10);
                            const checkSpan = item.querySelector('.tag-check-mark');
                            if (currentTagIds.indexOf(tId) !== -1) {
                                item.classList.add('tagged');
                                if (!checkSpan) {
                                    const span = document.createElement('span');
                                    span.className = 'tag-check-mark';
                                    span.textContent = '✓';
                                    item.appendChild(span);
                                }
                            } else {
                                item.classList.remove('tagged');
                                if (checkSpan) {
                                    checkSpan.remove();
                                }
                            }
                        });
                    }

                    // 标签变化后，刷新侧边栏「待处理记录」「无标签」计数
                    refreshPendingCount();
                }
            } catch (err) {
                console.error('标签切换失败', err);
            }
        }

        // 展开/收起卡片内快速添加注释框
        function toggleQuickCommentForm(postId) {
            const form = document.getElementById('quick-comment-form-' + postId);
            if (!form) return;
            form.classList.toggle('open');
            if (form.classList.contains('open')) {
                const input = document.getElementById('quick-comment-input-' + postId);
                if (input) input.focus();
            }
        }

        // 提交单行注释
        async function submitQuickComment(e, postId) {
            e.preventDefault();
            const input = document.getElementById('quick-comment-input-' + postId);
            if (!input) return;
            const content = input.value.trim();
            if (!content) return;

            const formData = new FormData();
            formData.append('_token', '<?= h(csrf_token()) ?>');
            formData.append('post_id', postId);
            formData.append('content', content);

            try {
                const response = await fetch('/?route=comment-add', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                });
                const data = await response.json();
                if (data.success && data.comment) {
                    input.value = '';
                    const list = document.getElementById('card-comment-list-' + postId);
                    if (list) {
                        list.style.display = 'flex';
                        const row = document.createElement('div');
                        row.className = 'card-comment-row';
                        row.id = 'comment-row-' + data.comment.id;
                        row.innerHTML = `
                            <div class="card-comment-flags">
                                <label class="flag-box" title="已订货">
                                    <input type="checkbox" class="card-comment-checkbox" data-field="ordered" onchange="toggleCommentStatusAsync(${data.comment.id}, 'ordered')">
                                    <span>订</span>
                                </label>
                                <label class="flag-box" title="已取货">
                                    <input type="checkbox" class="card-comment-checkbox" data-field="picked" onchange="toggleCommentStatusAsync(${data.comment.id}, 'picked')">
                                    <span>取</span>
                                </label>
                            </div>
                            <span class="card-comment-text">${data.comment.content.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</span>
                            <button type="button" class="card-comment-delete" title="删除该待办" onclick="deleteCardComment(this, ${data.comment.id}, ${postId})">✕</button>
                        `;
                        list.appendChild(row);
                    }
                    // 更新卡片右上角评论数
                    const card = document.getElementById('memo-card-' + postId);
                    if (card) {
                        const countLink = card.querySelector('.memo-header-ops a[title="详情"]');
                        if (countLink && data.comments) {
                            countLink.textContent = '💬 ' + data.comments.length;
                        }
                    }

                    // 新增注释后，刷新侧边栏「待处理记录」「无标签」计数
                    refreshPendingCount();
                } else if (data.message) {
                    alert(data.message);
                }
            } catch (err) {
                console.error('添加注释失败', err);
            }
        }

        // 切换注释完成状态
        async function toggleCommentStatusAsync(commentId, field) {
            const formData = new FormData();
            formData.append('_token', '<?= h(csrf_token()) ?>');
            formData.append('comment_id', commentId);
            formData.append('field', field || 'picked');

            try {
                const response = await fetch('/?route=comment-toggle', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    const row = document.getElementById('comment-row-' + commentId);
                    if (row) {
                        const orderedBox = row.querySelector('input[data-field="ordered"]');
                        const pickedBox = row.querySelector('input[data-field="picked"]');
                        if (orderedBox) orderedBox.checked = data.is_ordered === 1;
                        if (pickedBox) pickedBox.checked = data.is_picked === 1;
                        row.classList.toggle('is-ordered', data.is_ordered === 1);
                        row.classList.toggle('is-done', data.is_picked === 1);
                    }
                } else if (data.message) {
                    alert(data.message);
                }
            } catch (err) {
                console.error('切换注释状态失败', err);
            }
        }

        // 删除卡片下的待办（注释）：确认后无刷新移除
        window.deleteCardComment = function (btn, commentId, postId) {
            if (!window.confirm('确认删除这条待办吗？删除后不可恢复。')) {
                return;
            }

            const formData = new FormData();
            formData.append('_token', '<?= h(csrf_token()) ?>');
            formData.append('comment_id', commentId);

            btn.disabled = true;
            fetch('/?route=comment-delete', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(function (resp) { return resp.json(); })
            .then(function (data) {
                if (!data.success) {
                    btn.disabled = false;
                    alert(data.message || '删除失败');
                    return;
                }

                const row = btn.closest('.card-comment-row');
                if (row) {
                    row.remove();
                }

                const list = document.getElementById('card-comment-list-' + postId);
                if (list && !list.querySelector('.card-comment-row')) {
                    list.style.display = 'none';
                }

                // 更新卡片右上角评论数
                const card = document.getElementById('memo-card-' + postId);
                if (card) {
                    const countLink = card.querySelector('.memo-header-ops a[title="详情"]');
                    if (countLink) {
                        const current = parseInt((countLink.textContent || '').replace(/[^\d]/g, ''), 10) || 0;
                        countLink.textContent = '💬 ' + Math.max(0, current - 1);
                    }
                }

                if (typeof window.refreshPendingCount === 'function') {
                    window.refreshPendingCount();
                }
            })
            .catch(function () {
                btn.disabled = false;
                alert('删除失败，请重试');
            });
        };

        // 切换弹出菜单
        function toggleReactionMenu(btn) {
            const container = btn.closest('.reaction-popover-container');
            if (container) {
                const isOpen = container.classList.contains('open');
                document.querySelectorAll('.reaction-popover-container.open').forEach(function(el) {
                    el.classList.remove('open');
                });
                if (!isOpen) {
                    container.classList.add('open');
                }
            }
        }

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.tag-select-container')) {
                document.querySelectorAll('.tag-select-container.open').forEach(function(el) {
                    el.classList.remove('open');
                });
            }
            if (!e.target.closest('.reaction-popover-container')) {
                document.querySelectorAll('.reaction-popover-container.open').forEach(function(el) {
                    el.classList.remove('open');
                });
            }
        });

        // 列表「加载更多」：请求下一页并追加到记录流
        function loadMorePosts(btn) {
            if (!btn || btn.dataset.loading === '1') return;
            var stream = document.querySelector('.memos-stream');
            if (!stream) return;

            var page = parseInt(btn.dataset.page || '2', 10);
            var params = new URLSearchParams(window.location.search);
            var source = params.get('route') || 'posts';
            params.set('route', 'posts-more');
            params.set('source', source);
            params.set('page', String(page));

            // 用最后一条记录作为游标，避免翻页过程中顶部有新增/编辑导致重复
            var loadedCards = stream.querySelectorAll('.memo-card');
            var lastCard = loadedCards.length ? loadedCards[loadedCards.length - 1] : null;
            if (lastCard && lastCard.dataset.updatedAt && lastCard.dataset.postId) {
                params.set('after_updated_at', lastCard.dataset.updatedAt);
                params.set('after_id', lastCard.dataset.postId);
            }

            btn.dataset.loading = '1';
            btn.disabled = true;
            var originalText = btn.textContent;
            btn.textContent = '加载中…';

            fetch('/?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.html) {
                        // 追加时按 post id 去重，已存在的卡片（含回收站的恢复按钮组）直接跳过
                        var temp = document.createElement('div');
                        temp.innerHTML = data.html;
                        Array.prototype.slice.call(temp.children).forEach(function (node) {
                            var card = node.classList && node.classList.contains('memo-card')
                                ? node
                                : (node.querySelector ? node.querySelector('.memo-card') : null);
                            if (card && card.id && document.getElementById(card.id)) {
                                return;
                            }
                            stream.appendChild(node);
                        });
                    }
                    if (data.has_more) {
                        btn.dataset.page = String(page + 1);
                        btn.dataset.loading = '';
                        btn.disabled = false;
                        btn.textContent = originalText;
                    } else {
                        btn.remove();
                    }
                })
                .catch(function () {
                    btn.dataset.loading = '';
                    btn.disabled = false;
                    btn.textContent = '加载失败，点击重试';
                });
        }

        // 图片灯箱：在当前窗口内放大查看，支持同一 post 内多图翻页
        var lightboxImages = [];
        var lightboxIndex = 0;

        function renderLightbox() {
            var box = document.getElementById('image-lightbox');
            if (!box || lightboxImages.length === 0) return;
            var img = box.querySelector('.lightbox-image');
            var counter = box.querySelector('.lightbox-counter');
            img.src = lightboxImages[lightboxIndex].src;
            img.alt = lightboxImages[lightboxIndex].alt || '';
            if (counter) {
                counter.textContent = (lightboxIndex + 1) + ' / ' + lightboxImages.length;
            }
            var multiple = lightboxImages.length > 1;
            box.querySelectorAll('.lightbox-nav').forEach(function (btn) {
                btn.style.display = multiple ? '' : 'none';
            });
        }

        function openLightbox(anchor, event) {
            if (event) event.preventDefault();
            var box = document.getElementById('image-lightbox');
            if (!box) return false;
            var gallery = anchor.closest('.memo-image-gallery');
            var items = gallery
                ? Array.prototype.slice.call(gallery.querySelectorAll('.memo-image-item'))
                : [anchor];
            lightboxImages = items.map(function (item) {
                var thumb = item.querySelector('img');
                return {
                    src: item.getAttribute('href'),
                    alt: thumb ? thumb.getAttribute('alt') : ''
                };
            });
            lightboxIndex = Math.max(0, items.indexOf(anchor));
            renderLightbox();
            box.hidden = false;
            document.body.style.overflow = 'hidden';
            return false;
        }

        function closeLightbox() {
            var box = document.getElementById('image-lightbox');
            if (!box) return;
            box.hidden = true;
            document.body.style.overflow = '';
        }

        function stepLightbox(delta) {
            if (lightboxImages.length === 0) return;
            lightboxIndex = (lightboxIndex + delta + lightboxImages.length) % lightboxImages.length;
            renderLightbox();
        }

        document.addEventListener('keydown', function (e) {
            var box = document.getElementById('image-lightbox');
            if (!box || box.hidden) return;
            if (e.key === 'Escape') {
                closeLightbox();
            } else if (e.key === 'ArrowLeft') {
                stepLightbox(-1);
            } else if (e.key === 'ArrowRight') {
                stepLightbox(1);
            }
        });

        // 防止重复提交：提交中禁用按钮并显示“保存中…”，跳转后自然复位
        function guardDoubleSubmit(event) {
            var form = event.target;
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return false;
            }
            form.dataset.submitting = '1';
            var btn = form.querySelector('button[type="submit"]');
            if (btn) {
                btn.disabled = true;
                btn.dataset.originalText = btn.textContent;
                btn.textContent = '保存中…';
            }
        }

        // 浏览器后退恢复页面时，复位提交状态
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
                delete form.dataset.submitting;
                var btn = form.querySelector('button[type="submit"]');
                if (btn && btn.disabled) {
                    btn.disabled = false;
                    if (btn.dataset.originalText) btn.textContent = btn.dataset.originalText;
                }
            });
        });

        /**
         * 产品明细输入框：单输入框 + 每行行首标签。
         * 空行之前每行算一款产品，空行之后的文字算备注（发布页与编辑页一致）。
         */
        window.initProductLines = function (inputId, labelsId) {
            var input = document.getElementById(inputId);
            var labelBox = document.getElementById(labelsId);
            if (!input || !labelBox) {
                return;
            }

            function syncHeight() {
                input.style.height = 'auto';
                input.style.height = Math.max(input.scrollHeight, 30) + 'px';
            }

            function refresh() {
                var value = input.value;
                var lines = value.split('\n');

                // 第一个空行 = 分隔行；空输入时默认还是「产品1」
                var blankIndex = -1;
                if (value !== '') {
                    for (var i = 0; i < lines.length; i++) {
                        if (lines[i].trim() === '') {
                            blankIndex = i;
                            break;
                        }
                    }
                }

                var html = '';
                var productIndex = 0;
                for (var j = 0; j < lines.length; j++) {
                    var label = '';
                    var cls = 'product-line-label';

                    if (blankIndex === -1 || j < blankIndex) {
                        productIndex++;
                        label = '产品' + productIndex;
                    } else if (j === blankIndex) {
                        label = '—';
                        cls += ' is-separator';
                    } else {
                        label = '备注';
                        cls += ' is-note';
                    }

                    html += '<span class="' + cls + '">' + label + '</span>';
                }

                labelBox.innerHTML = html;
                syncHeight();
            }

            input.addEventListener('input', refresh);
            input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    setTimeout(refresh, 0);
                }
            });
            refresh();
        };

        initProductLines('product-lines-input', 'product-line-labels');
        initProductLines('edit-product-lines', 'edit-product-line-labels');
    </script>

    <div id="image-lightbox" class="lightbox" hidden>
        <div class="lightbox-backdrop" onclick="closeLightbox()"></div>
        <button type="button" class="lightbox-close" onclick="closeLightbox()" aria-label="关闭">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <button type="button" class="lightbox-nav lightbox-prev" onclick="stepLightbox(-1)" aria-label="上一张">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
        </button>
        <img class="lightbox-image" src="" alt="">
        <button type="button" class="lightbox-nav lightbox-next" onclick="stepLightbox(1)" aria-label="下一张">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5l7 7-7 7"/></svg>
        </button>
        <div class="lightbox-counter"></div>
    </div>
    </body>
    </html>
    <?php
}

function render_post_card(array $post, array $user): void
{
    $canEdit = can_edit_post($post, $user);
    static $allTagsCache = null;
    if ($allTagsCache === null) {
        $allTagsCache = list_tags(true);
    }
    $postTagIds = array_map(static function ($t) { return (int) $t['id']; }, $post['tags'] ?? []);
    ?>
    <article class="memo-card" id="memo-card-<?= (int) $post['id'] ?>" data-post-id="<?= (int) $post['id'] ?>" data-updated-at="<?= h($post['updated_at']) ?>">
        <div class="memo-card-header">
            <div class="memo-header-top-row">
                <div class="memo-author-box">
                    <a class="author-tag" href="/?route=posts&author_id=<?= (int) $post['author_id'] ?>" title="筛选 <?= h($post['author_name']) ?> 的记录"><?= h($post['author_name']) ?></a>
                    <span class="memo-time-text"><?= h(date('m月d日 H:i', strtotime($post['created_at']))) ?></span>
                </div>
                <div class="memo-header-ops">
                    <a class="memo-op-btn" href="/?route=post-view&id=<?= (int) $post['id'] ?>" title="详情">💬 <?= (int) ($post['comment_count'] ?? 0) ?></a>
                    <?php if ($canEdit): ?>
                        <a class="memo-op-btn" href="/?route=post-edit&id=<?= (int) $post['id'] ?>" title="编辑">✏️</a>
                        <form method="post" action="/?route=post-delete" style="display:inline;" onsubmit="return confirm('确认将该记录移入回收站吗？');">
                            <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                            <button class="memo-op-btn" type="submit" title="删除" style="color: var(--danger);">🗑️</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <hr>
        </div>


        <?php
        $cardProducts = $post['products'] ?? [];
        $cardProductsTotal = 0.0;
        foreach ($cardProducts as $cardProduct) {
            $cardProductsTotal += (float) $cardProduct['unit_price'] * (float) $cardProduct['quantity'];
        }
        $cardReceived = (float) ($post['received_amount'] ?? 0);
        $cardFreightRow = $post['freight'] ?? null;
        $cardFreight = $cardFreightRow ? (float) $cardFreightRow['fee'] : 0.0;
        // 利润 = 实收金额 − 产品成本合计 − 运费（运费按运单号自动关联运费表）
        $cardProfit = $cardReceived - $cardProductsTotal - $cardFreight;
        ?>

        <?php if (!$cardProducts && trim((string) $post['content']) !== ''): ?>
            <?php /* 老数据（没有产品明细）仍显示原正文；新记录直接显示产品表 */ ?>
            <div class="memo-content"><?= nl2br(h($post['content'])) ?></div>
        <?php endif; ?>
        <div class="memo-order-meta">
            <span class="order-meta-item">订单号：<strong><?= ($post['order_no'] ?? '') !== '' && $post['order_no'] !== null ? h($post['order_no']) : '—' ?></strong></span>
            <span class="order-meta-item">运单号：<strong><?= ($post['waybill_no'] ?? '') !== '' && $post['waybill_no'] !== null ? h($post['waybill_no']) : '—' ?></strong></span>
            <span class="order-meta-item">实收金额：<strong class="memo-amount-value">¥<?= number_format($cardReceived, 2) ?></strong></span>
            <span class="order-meta-item memo-freight" title="<?= $cardFreightRow ? h('运费表：' . ($cardFreightRow['carrier'] ?: '未知') . ' / ' . $cardFreightRow['track_no']) : '运单号未匹配到运费记录' ?>">运费：<strong class="memo-freight-value"><?= $cardFreightRow ? '¥' . number_format($cardFreight, 2) : '—' ?></strong></span>
            <span class="order-meta-item memo-profit <?= $cardProfit < 0 ? 'negative' : '' ?>">利润：<strong class="memo-profit-value">¥<?= number_format($cardProfit, 2) ?></strong></span>
        </div>

        <?php if ($cardProducts): ?>
            <div class="product-table-wrap">
                <table class="product-table" data-post-id="<?= (int) $post['id'] ?>">
                    <thead>
                    <tr>
                        <th class="product-col-name">产品</th>
                        <th class="product-col-num">单价</th>
                        <th class="product-col-num">数量</th>
                        <th class="product-col-num">小计</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($cardProducts as $cardProduct): ?>
                        <?php
                        $cardSubtotal = (float) $cardProduct['unit_price'] * (float) $cardProduct['quantity'];
                        // 单价 / 数量为 0 时输入框留空，方便管理员直接输入
                        $cardPriceValue = (float) $cardProduct['unit_price'] > 0 ? number_format((float) $cardProduct['unit_price'], 2, '.', '') : '';
                        $cardQtyValue = (float) $cardProduct['quantity'] > 0 ? number_format((float) $cardProduct['quantity'], 2, '.', '') : '';
                        ?>
                        <tr data-product-id="<?= (int) $cardProduct['id'] ?>">
                            <td class="product-name"><?= h($cardProduct['name']) ?></td>
                            <td class="product-col-num">
                                <?php if (is_admin()): ?>
                                    <input type="number" class="product-input" data-field="unit_price" step="0.01" min="0"
                                           value="<?= h($cardPriceValue) ?>" placeholder="—"
                                           title="单价（输入即保存）">
                                <?php else: ?>
                                    <?= number_format((float) $cardProduct['unit_price'], 2) ?>
                                <?php endif; ?>
                            </td>
                            <td class="product-col-num">
                                <?php if (is_admin()): ?>
                                    <input type="number" class="product-input" data-field="quantity" step="0.01" min="0"
                                           value="<?= h($cardQtyValue) ?>" placeholder="—"
                                           title="数量（输入即保存）">
                                <?php else: ?>
                                    <?= number_format((float) $cardProduct['quantity'], 2) ?>
                                <?php endif; ?>
                            </td>
                            <td class="product-col-num product-subtotal">¥<?= number_format($cardSubtotal, 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <td colspan="3" class="product-total-label">合计</td>
                        <td class="product-col-num product-total">¥<?= number_format($cardProductsTotal, 2) ?></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>

        <?php if (($post['notes'] ?? '') !== '' && $post['notes'] !== null): ?>
            <div class="memo-notes">
                <span class="memo-notes-label">备注</span>
                <span class="memo-notes-text"><?= nl2br(h($post['notes'])) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($post['images'])): ?>
            <div class="memo-attachments-box">
                <div class="memo-attachments-title">📎 附件图片 (<?= count($post['images']) ?>)</div>
                <div class="memo-image-gallery">
                    <?php foreach ($post['images'] as $image): ?>
                        <a class="memo-image-item" href="<?= h(image_url($image['file_path'])) ?>" title="<?= h($image['original_name']) ?>" onclick="return openLightbox(this, event)">
                            <img src="<?= h(thumb_url($image['file_path'])) ?>" alt="<?= h($image['original_name']) ?>" loading="lazy">
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="memo-card-footer">
            <!-- 像打表情一样的快捷打标签区域 -->
            <div class="memo-tags-reactions" data-post-id="<?= (int) $post['id'] ?>">
                <!-- 快捷打标签按钮固定在最左侧 -->
                <div class="reaction-popover-container">
                    <button type="button" class="add-reaction-btn" onclick="toggleReactionMenu(this)" title="快捷打标签/分类">
                        <span>🏷️</span>
                    </button>
                    <div class="reaction-picker-menu">
                        <?php foreach ($allTagsCache as $availableTag): ?>
                            <?php $isTagged = in_array((int) $availableTag['id'], $postTagIds, true); ?>
                            <button type="button"
                                    class="reaction-menu-item <?= $isTagged ? 'tagged' : '' ?>"
                                    data-tag-id="<?= (int) $availableTag['id'] ?>"
                                    onclick="togglePostTagAsync(<?= (int) $post['id'] ?>, <?= (int) $availableTag['id'] ?>)">
                                <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: <?= h($availableTag['color']) ?>;"></span>
                                <span><?= h($availableTag['name']) ?></span>
                                <?php if ($isTagged): ?><span class="tag-check-mark">✓</span><?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="reaction-chips-container" style="display: inline-flex; flex-wrap: wrap; gap: 6px;">
                    <?php if (!empty($post['tags'])): ?>
                        <?php foreach ($post['tags'] as $tag): ?>
                            <span class="reaction-chip active"
                                  style="background: <?= h($tag['color']) ?>18; color: <?= h($tag['color']) ?>; border-color: <?= h($tag['color']) ?>55;"
                                  onclick="togglePostTagAsync(<?= (int) $post['id'] ?>, <?= (int) $tag['id'] ?>)"
                                  title="点击移除此标签">
                                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: <?= h($tag['color']) ?>;"></span>
                                <?= h($tag['name']) ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="memo-interactive-tools">
                <button type="button" class="comment-btn-link" onclick="toggleQuickCommentForm(<?= (int) $post['id'] ?>)" style="background:none;border:none;cursor:pointer;">
                    <span>✍️ 展开/添加待办</span>
                </button>
            </div>
        </div>

        <!-- 注释显示在标签下面，一行显示一条注释 -->
        <?php
        $comments = $post['comments'] ?? [];
        ?>
        <div class="card-comment-list" id="card-comment-list-<?= (int) $post['id'] ?>" style="<?= empty($comments) ? 'display:none;' : '' ?>">
            <?php foreach ($comments as $cmt): ?>
                <?php
                $cmtOrdered = (int) ($cmt['is_ordered'] ?? 0) === 1;
                $cmtPicked = (int) ($cmt['is_picked'] ?? ($cmt['is_done'] ?? 0)) === 1;
                ?>
                <div class="card-comment-row <?= $cmtPicked ? 'is-done' : '' ?> <?= $cmtOrdered ? 'is-ordered' : '' ?>" id="comment-row-<?= (int) $cmt['id'] ?>">
                    <div class="card-comment-flags">
                        <label class="flag-box" title="已订货">
                            <input type="checkbox"
                                   class="card-comment-checkbox"
                                   data-field="ordered"
                                   <?= $cmtOrdered ? 'checked' : '' ?>
                                   onchange="toggleCommentStatusAsync(<?= (int) $cmt['id'] ?>, 'ordered')">
                            <span>订</span>
                        </label>
                        <label class="flag-box" title="已取货">
                            <input type="checkbox"
                                   class="card-comment-checkbox"
                                   data-field="picked"
                                   <?= $cmtPicked ? 'checked' : '' ?>
                                   onchange="toggleCommentStatusAsync(<?= (int) $cmt['id'] ?>, 'picked')">
                            <span>取</span>
                        </label>
                    </div>
                    <span class="card-comment-text"><?= h($cmt['content']) ?></span>
                    <button type="button" class="card-comment-delete" title="删除该待办" onclick="deleteCardComment(this, <?= (int) $cmt['id'] ?>, <?= (int) $post['id'] ?>)">✕</button>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- 快速添加单行注释输入框 -->
        <form class="card-quick-comment-form" id="quick-comment-form-<?= (int) $post['id'] ?>" onsubmit="submitQuickComment(event, <?= (int) $post['id'] ?>)">
            <input type="text"
                   class="quick-comment-input"
                   id="quick-comment-input-<?= (int) $post['id'] ?>"
                   placeholder="写下单行注释，按回车添加..."
                   autocomplete="off">
            <button type="submit" class="btn-primary" style="padding: 5px 12px; font-size: 12.5px; white-space: nowrap;">发表</button>
        </form>
    </article>
    <?php
}

/**
 * 列表中的一条记录（含回收站的恢复按钮），供首屏与「加载更多」复用。
 */
function render_post_list_item(array $post, array $user, string $route): void
{
    render_post_card($post, $user);
    if ($route === 'recycle-bin') {
        ?>
        <div style="margin-top: -8px; margin-bottom: 16px; text-align: right;">
            <form method="post" action="/?route=post-restore" style="display: inline;">
                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                <button class="btn-primary" type="submit" style="background: var(--success); font-size: 12px; padding: 4px 10px;">♻️ 恢复此记录</button>
            </form>
        </div>
        <?php
    }
}

function post_filters_from_request(): array
{
    return [
        'keyword' => trim((string) ($_GET['keyword'] ?? '')),
        'author_id' => (string) ($_GET['author_id'] ?? ''),
        'date_from' => (string) ($_GET['date_from'] ?? ''),
        'date_to' => (string) ($_GET['date_to'] ?? ''),
        'tag_id' => (string) ($_GET['tag_id'] ?? ''),
    ];
}

if (!file_exists(app_config('db_path'))) {
    render_header('初始化');
    ?>
    <div class="panel-card empty-placeholder">
        <h2>数据库尚未初始化</h2>
        <p style="margin: 10px 0;">请先执行数据库初始化脚本：</p>
        <pre style="background: #e2e8f0; padding: 8px 12px; border-radius: 6px; display: inline-block;">php scripts/init_db.php</pre>
        <p style="margin-top: 10px;">默认管理员账号：<code>admin</code>，默认密码：<code>admin123</code></p>
    </div>
    <?php
    render_footer();
    exit;
}

$route = route_name();

if ($route === 'login' && is_post_request()) {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $user = find_user_by_username($username);

    if (!$user || !password_verify($password, $user['password_hash'])) {
        flash('error', '账号或密码错误');
        redirect('/?route=login');
    }

    login_user($user);
    flash('success', '登录成功');
    redirect('/?route=' . (($user['role'] ?? 'user') === 'admin' ? 'posts' : 'my-posts'));
}

if ($route === 'logout' && is_post_request()) {
    verify_csrf();
    logout_user();
    flash('success', '已退出登录');
    redirect('/?route=login');
}

$user = current_user();

if (!$user && $route !== 'login') {
    redirect('/?route=login');
}

// 分类权限：管理员可看「全部记录」「待办事项」；普通用户只能看自己的记录
if ($user && !is_admin()) {
    if ($route === 'posts') {
        $query = $_GET;
        $query['route'] = 'my-posts';
        redirect('/?' . http_build_query($query));
    }

    if ($route === 'pending-comments') {
        flash('error', '「待办事项」仅管理员可查看');
        redirect('/?route=my-posts');
    }
}

if ($route === 'user-save' && is_post_request()) {
    require_admin();
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $displayName = trim((string) ($_POST['display_name'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $role = (string) ($_POST['role'] ?? 'user');

    if ($username === '' || $displayName === '' || $password === '') {
        flash('error', '用户名、显示名、密码不能为空');
        redirect('/?route=settings&tab=users');
    }

    if (find_user_by_username($username)) {
        flash('error', '用户名已存在');
        redirect('/?route=settings&tab=users');
    }

    create_user($username, $password, $displayName, $role);
    flash('success', '用户创建成功');
    redirect('/?route=settings&tab=users');
}

if ($route === 'user-role' && is_post_request()) {
    require_admin();
    verify_csrf();
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $newRole = (string) ($_POST['role'] ?? '');
    $target = $targetId > 0 ? find_user_by_id($targetId) : null;

    if (!$target) {
        flash('error', '用户不存在');
        redirect('/?route=settings&tab=users');
    }

    if (!in_array($newRole, ['admin', 'user'], true)) {
        flash('error', '无效的角色');
        redirect('/?route=settings&tab=users');
    }

    if ($target['role'] === $newRole) {
        flash('success', '角色未发生变化');
        redirect('/?route=settings&tab=users');
    }

    if ($target['role'] === 'admin' && $newRole === 'user' && count_admin_users() <= 1) {
        flash('error', '系统至少需要保留一名管理员，无法取消最后一位管理员');
        redirect('/?route=settings&tab=users');
    }

    update_user_role($targetId, $newRole);
    $roleLabel = $newRole === 'admin' ? '系统管理员' : '普通用户（订货员）';
    flash('success', '已将「' . $target['display_name'] . '」的角色改为' . $roleLabel);

    if ($targetId === (int) $user['id'] && $newRole !== 'admin') {
        redirect('/?route=settings&tab=profile');
    }

    redirect('/?route=settings&tab=users');
}

if ($route === 'tag-save' && is_post_request()) {
    require_admin();
    verify_csrf();
    $tagId = (int) ($_POST['id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $color = trim((string) ($_POST['color'] ?? '#2563eb'));
    $sortOrder = (int) ($_POST['sort_order'] ?? 0);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    if ($name === '') {
        flash('error', '标签名称不能为空');
        redirect('/?route=settings&tab=tags');
    }

    if ($tagId > 0) {
        update_tag($tagId, $name, $color, $sortOrder, $isActive);
        flash('success', '标签更新成功');
    } else {
        create_tag($name, $color, $sortOrder);
        flash('success', '标签创建成功');
    }

    redirect('/?route=settings&tab=tags');
}

if ($route === 'manufacturer-save' && is_post_request()) {
    require_admin();
    verify_csrf();
    $manufacturerId = (int) ($_POST['id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $sortOrder = (int) ($_POST['sort_order'] ?? 0);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    if ($name === '') {
        flash('error', '厂家名称不能为空');
        redirect('/?route=settings&tab=manufacturers');
    }

    if ($manufacturerId > 0) {
        update_manufacturer($manufacturerId, $name, $sortOrder, $isActive);
        flash('success', '厂家更新成功');
    } else {
        create_manufacturer($name, $sortOrder);
        flash('success', '厂家创建成功');
    }

    redirect('/?route=settings&tab=manufacturers');
}

if ($route === 'webhook-save' && is_post_request()) {
    require_admin();
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $targetUrl = trim((string) ($_POST['target_url'] ?? ''));

    if ($name === '' || $targetUrl === '') {
        flash('error', 'Webhook 名称和推送目标 URL 不能为空');
        redirect('/?route=settings&tab=webhooks');
    }

    create_webhook($name, $targetUrl);
    flash('success', 'Webhook 订阅已添加');
    redirect('/?route=settings&tab=webhooks');
}

if ($route === 'webhook-toggle' && is_post_request()) {
    require_admin();
    verify_csrf();
    toggle_webhook((int) ($_POST['id'] ?? 0));
    flash('success', 'Webhook 状态已切换');
    redirect('/?route=settings&tab=webhooks');
}

if ($route === 'webhook-delete' && is_post_request()) {
    require_admin();
    verify_csrf();
    delete_webhook((int) ($_POST['id'] ?? 0));
    flash('success', 'Webhook 订阅已删除');
    redirect('/?route=settings&tab=webhooks');
}

if ($route === 'profile-save' && is_post_request()) {
    $user = require_login();
    verify_csrf();
    $displayName = trim((string) ($_POST['display_name'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($displayName === '') {
        flash('error', '显示姓名不能为空');
        redirect('/?route=settings&tab=profile');
    }

    update_user_profile((int) $user['id'], $displayName, $password !== '' ? $password : null);
    flash('success', '个人资料已更新');
    redirect('/?route=settings&tab=profile');
}

if ($route === 'post-tag-toggle' && is_post_request()) {
    $user = require_login();
    verify_csrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    $tagId = (int) ($_POST['tag_id'] ?? 0);

    $isTagged = toggle_post_tag($postId, $tagId, (int) $user['id']);

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'is_tagged' => $isTagged,
            'tags' => get_post_tags($postId),
        ]);
        exit;
    }

    flash('success', '标签已更新');
    redirect($_SERVER['HTTP_REFERER'] ?? '/?route=posts');
}

if ($route === 'post-store' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $orderNo = trim((string) ($_POST['order_no'] ?? ''));
    $waybillNo = trim((string) ($_POST['waybill_no'] ?? ''));
    $rawReceivedAmount = trim((string) ($_POST['received_amount'] ?? ''));
    $parsedProductLines = parse_product_lines((string) ($_POST['product_lines'] ?? ''));
    $products = $parsedProductLines['products'];
    $notes = $parsedProductLines['notes'];
    $tagIds = array_map('intval', $_POST['tag_ids'] ?? []);

    // 订单号 / 运单号可选，实收金额必填
    if ($rawReceivedAmount === '' || !is_numeric($rawReceivedAmount)) {
        flash('error', '请填写实收金额');
        redirect('/?route=posts');
    }
    $receivedAmount = (float) $rawReceivedAmount;

    // 卡片上不再单独显示正文：正文由产品名（或备注）自动生成，仅用于搜索与推送
    $content = $products ? implode('、', array_column($products, 'name')) : $notes;

    if ($content === '') {
        flash('error', '请至少输入一款产品或备注');
        redirect('/?route=posts');
    }

    try {
        $images = store_uploaded_images($_FILES['images'] ?? []);
        $postId = create_post((int) $user['id'], $content, $orderNo, $waybillNo, $receivedAmount, $notes, $products, $images);
        replace_post_tags($postId, $tagIds, (int) $user['id']);
        flash('success', '订货记录已发布');
        redirect_then('/?route=posts', static function () use ($postId): void {
            dispatch_post_webhook('post.created', $postId);
        });
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('/?route=posts');
    }
}

if ($route === 'post-update' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $postId = (int) ($_POST['id'] ?? 0);
    $post = find_post_by_id($postId);
    if (!$post || !can_edit_post($post, $user)) {
        flash('error', '无权编辑该订货记录');
        redirect('/?route=posts');
    }

    // 正文由产品/备注生成，编辑时按最新内容重新生成，保持搜索/推送一致
    $orderNo = trim((string) ($_POST['order_no'] ?? ''));
    $waybillNo = trim((string) ($_POST['waybill_no'] ?? ''));
    $rawReceivedAmount = trim((string) ($_POST['received_amount'] ?? ''));
    $removeImageIds = array_map('intval', $_POST['remove_image_ids'] ?? []);

    // 产品 + 备注：与发布页同一个输入框解析（产品每行一款，空行之后是备注）
    $linesSubmitted = isset($_POST['product_lines']);
    $parsedEditLines = $linesSubmitted
        ? parse_product_lines((string) $_POST['product_lines'])
        : ['products' => [], 'notes' => (string) ($post['notes'] ?? '')];

    $existingProducts = get_post_products($postId);
    $existingProductNames = array_map(static function ($product) {
        return (string) $product['name'];
    }, $existingProducts);

    $notes = $parsedEditLines['notes'];
    $products = [];
    if ($linesSubmitted) {
        // 同名产品保留原来的单价 / 数量
        $existingByName = [];
        foreach ($existingProducts as $existingProduct) {
            $existingByName[(string) $existingProduct['name']] = $existingProduct;
        }
        foreach ($parsedEditLines['products'] as $parsedProduct) {
            $productName = (string) $parsedProduct['name'];
            $products[] = [
                'name' => $productName,
                'unit_price' => isset($existingByName[$productName]) ? max(0, (float) $existingByName[$productName]['unit_price']) : 0,
                'quantity' => isset($existingByName[$productName]) ? max(0, (float) $existingByName[$productName]['quantity']) : 0,
            ];
        }
    }

    if ($rawReceivedAmount === '' || !is_numeric($rawReceivedAmount)) {
        flash('error', '请填写实收金额');
        redirect('/?route=post-edit&id=' . $postId);
    }
    $receivedAmount = (float) $rawReceivedAmount;

    $content = $linesSubmitted
        ? ($products ? implode('、', array_column($products, 'name')) : $notes)
        : (string) ($post['content'] ?? '');

    // 只有「商品信息 / 备注 / 图片」变化才刷新 updated_at（触发置顶排序）并推送 Webhook；
    // 订单号 / 运单号 / 实收金额 / 成本 等改动既不排序也不通知
    $productsChanged = $linesSubmitted && array_column($products, 'name') !== $existingProductNames;
    $notesChanged = $notes !== (string) ($post['notes'] ?? '');

    try {
        $newImages = store_uploaded_images($_FILES['images'] ?? []);
        $imagesChanged = !empty($newImages) || !empty($removeImageIds);
        $contentChanged = $productsChanged || $notesChanged || $imagesChanged;

        update_post_record($postId, $content, $orderNo, $waybillNo, $receivedAmount, $notes, $newImages, $removeImageIds, $contentChanged);
        if ($linesSubmitted) {
            replace_post_products($postId, $products);
        }
        flash('success', '订货记录已更新');

        // 排序与通知用同一判定：商品 / 备注 / 图片变化
        if ($contentChanged) {
            redirect_then('/?route=post-view&id=' . $postId, static function () use ($postId): void {
                dispatch_post_webhook('post.updated', $postId);
            });
        }

        redirect('/?route=post-view&id=' . $postId);
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('/?route=post-edit&id=' . $postId);
    }
}

if ($route === 'post-delete' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $postId = (int) ($_POST['id'] ?? 0);
    $post = find_post_by_id($postId);
    if (!$post || !can_edit_post($post, $user)) {
        flash('error', '无权删除该订货记录');
        redirect('/?route=posts');
    }

    soft_delete_post($postId, (int) $user['id']);
    flash('success', '订货记录已移入回收站');
    redirect_then('/?route=posts', static function () use ($postId): void {
        dispatch_post_webhook('post.deleted', $postId);
    });
}

if ($route === 'post-restore' && is_post_request()) {
    $user = require_login();
    verify_csrf();
    restore_post((int) ($_POST['id'] ?? 0));
    flash('success', '订货记录已恢复');
    redirect('/?route=recycle-bin');
}

// 管理员修改产品单价 / 数量（输入即保存）
if ($route === 'product-update' && is_post_request()) {
    require_admin();
    verify_csrf();

    $productId = (int) ($_POST['product_id'] ?? 0);
    $unitPrice = (float) ($_POST['unit_price'] ?? 0);
    $quantity = (float) ($_POST['quantity'] ?? 0);

    $stmt = db()->prepare('SELECT * FROM post_products WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $productId]);
    $product = $stmt->fetch();

    header('Content-Type: application/json; charset=utf-8');
    if (!$product) {
        echo json_encode(['success' => false, 'message' => '产品不存在']);
        exit;
    }

    update_product_values($productId, $unitPrice, $quantity);

    $postId = (int) $product['post_id'];
    $total = 0.0;
    foreach (get_post_products($postId) as $row) {
        $total += (float) $row['unit_price'] * (float) $row['quantity'];
    }
    $post = find_post_by_id($postId);
    $received = (float) ($post['received_amount'] ?? 0);
    $freightRow = find_freight_by_track_no((string) ($post['waybill_no'] ?? ''));
    $freight = $freightRow ? (float) $freightRow['fee'] : 0.0;
    $profit = $received - $total - $freight;

    echo json_encode([
        'success' => true,
        'product_id' => $productId,
        'subtotal' => number_format(max(0, $unitPrice) * max(0, $quantity), 2),
        'total' => number_format($total, 2),
        'freight' => number_format($freight, 2),
        'profit' => number_format($profit, 2),
        'profit_negative' => $profit < 0,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($route === 'post-tags' && is_post_request()) {
    $user = require_login();
    verify_csrf();
    $postId = (int) ($_POST['post_id'] ?? 0);
    $post = find_post_by_id($postId);
    if (!$post) {
        flash('error', '记录不存在');
        redirect('/?route=posts');
    }

    $tagIds = array_map('intval', $_POST['tag_ids'] ?? []);
    replace_post_tags($postId, $tagIds, (int) $user['id']);
    flash('success', '标签已更新');
    redirect('/?route=post-view&id=' . $postId);
}

if ($route === 'comment-add' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $postId = (int) ($_POST['post_id'] ?? 0);
    $content = trim((string) ($_POST['content'] ?? ''));
    $returnRoute = (string) ($_POST['return_route'] ?? 'posts');
    $post = find_post_by_id($postId);

    if (!$post) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '订货记录不存在']);
            exit;
        }
        flash('error', '订货记录不存在');
        redirect('/?route=posts');
    }

    if ($content === '') {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '注释内容不能为空']);
            exit;
        }
        flash('error', '注释内容不能为空');
        redirect('/?route=' . $returnRoute);
    }

    $commentId = create_comment($postId, (int) $user['id'], $content);

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'comment' => [
                'id' => $commentId,
                'post_id' => $postId,
                'content' => $content,
                'user_name' => $user['display_name'],
                'is_done' => 0,
                'is_ordered' => 0,
                'is_picked' => 0,
                'created_at' => date('m-d H:i')
            ],
            'comments' => get_post_comments($postId),
        ]);
        exit;
    }

    flash('success', '注释已添加');
    if ($returnRoute === 'post-view') {
        redirect('/?route=post-view&id=' . $postId);
    }
    redirect('/?route=' . $returnRoute);
}

if ($route === 'comment-toggle' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $commentId = (int) ($_POST['comment_id'] ?? 0);
    $field = ($_POST['field'] ?? 'picked') === 'ordered' ? 'ordered' : 'picked';
    $returnRoute = (string) ($_POST['return_route'] ?? 'pending-comments');
    $returnStatus = ($_POST['return_status'] ?? '') === 'done' ? 'done' : '';
    $comment = find_comment_by_id($commentId);

    if (!$comment) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '注释不存在']);
            exit;
        }
        flash('error', '注释不存在');
        redirect('/?route=' . $returnRoute . ($returnStatus === 'done' ? '&status=done' : ''));
    }

    // 「订」与「取」两个独立状态：取消「订」会同时取消「取」；勾「取」自动视为已「订」
    $isOrdered = (int) ($comment['is_ordered'] ?? 0);
    $isPicked = (int) ($comment['is_picked'] ?? ($comment['is_done'] ?? 0));

    if ($field === 'ordered') {
        $isOrdered = $isOrdered === 1 ? 0 : 1;
        if ($isOrdered === 0) {
            $isPicked = 0;
        }
    } else {
        $isPicked = $isPicked === 1 ? 0 : 1;
        if ($isPicked === 1) {
            $isOrdered = 1;
        }
    }

    set_comment_flags($commentId, $isOrdered, $isPicked);

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'is_ordered' => $isOrdered,
            'is_picked' => $isPicked,
            'is_done' => $isPicked,
            'comment_id' => $commentId
        ]);
        exit;
    }

    if ($returnRoute === 'post-view') {
        redirect('/?route=post-view&id=' . (int) $comment['post_id']);
    }

    redirect('/?route=' . $returnRoute . ($returnStatus === 'done' ? '&status=done' : ''));
}

if ($route === 'comment-manufacturer' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $commentId = (int) ($_POST['comment_id'] ?? 0);
    $manufacturerId = (int) ($_POST['manufacturer_id'] ?? 0);
    $comment = find_comment_by_id($commentId);
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if (!$comment) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '待办事项不存在']);
            exit;
        }
        flash('error', '待办事项不存在');
        redirect('/?route=pending-comments');
    }

    set_comment_manufacturer($commentId, $manufacturerId > 0 ? $manufacturerId : null);

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'manufacturer_id' => ($manufacturerId > 0 ? $manufacturerId : null)]);
        exit;
    }

    flash('success', '厂家已更新');
    redirect('/?route=pending-comments');
}

// 删除一条待办（注释）：本人或管理员
if ($route === 'comment-delete' && is_post_request()) {
    $user = require_login();
    verify_csrf();

    $commentId = (int) ($_POST['comment_id'] ?? 0);
    $comment = find_comment_by_id($commentId);
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if (!$comment) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '待办事项不存在']);
            exit;
        }
        flash('error', '待办事项不存在');
        redirect('/?route=pending-comments');
    }

    if ((int) $comment['user_id'] !== (int) $user['id'] && !is_admin()) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '无权删除该待办']);
            exit;
        }
        flash('error', '无权删除该待办');
        redirect('/?route=pending-comments');
    }

    delete_comment($commentId);

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'comment_id' => $commentId]);
        exit;
    }

    flash('success', '待办已删除');
    redirect('/?route=pending-comments');
}

if ($route === 'login') {
    render_header('登录');
    ?>
    <div style="max-width: 380px; margin: 80px auto;">
        <div class="panel-card" style="padding: 28px;">
            <div style="text-align: center; margin-bottom: 20px;">
                <div class="sidebar-logo" style="margin: 0 auto 10px; width: 42px; height: 42px; font-size: 20px;">M</div>
                <h2 style="font-size: 20px; font-weight: 600;">订货记录系统</h2>
                <p style="color: var(--text-muted); font-size: 13px; margin-top: 4px;">内部协同 · 标签管理 · 待办跟踪</p>
            </div>
            <form method="post" action="/?route=login">
                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                <div class="form-group">
                    <label>用户名</label>
                    <input type="text" name="username" class="form-control" placeholder="请输入用户名" required autofocus>
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label>密码</label>
                    <input type="password" name="password" class="form-control" placeholder="请输入密码" required>
                </div>
                <button class="btn-primary" type="submit" style="width: 100%; padding: 10px;">登 录</button>
            </form>
            <div style="margin-top: 16px; font-size: 12px; color: var(--text-subtle); text-align: center;">
                深圳利佳盛科技
            </div>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

$user = require_login();

// ==================== 待处理/无标签计数（AJAX 刷新） ====================
if ($route === 'pending-count') {
    $source = (string) ($_GET['source'] ?? '');
    if (!in_array($source, ['posts', 'my-posts', 'recycle-bin'], true)) {
        $source = is_admin() ? 'posts' : 'my-posts';
    }
    $scope = ($source === 'my-posts' || ($source === 'recycle-bin' && !is_admin())) ? 'mine' : 'all';

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'pending' => count_pending_posts($scope, (int) $user['id']),
        'untagged' => count_untagged_posts($scope, (int) $user['id']),
    ]);
    exit;
}

// ==================== 加载更多（AJAX 追加列表） ====================
if ($route === 'posts-more') {
    $source = (string) ($_GET['source'] ?? 'posts');
    if (!in_array($source, ['posts', 'my-posts', 'recycle-bin'], true)) {
        $source = 'posts';
    }
    if ($source === 'posts' && !is_admin()) {
        $source = 'my-posts';
    }

    $filters = post_filters_from_request();
    $pageSize = 20;

    // 游标分页：带上上一页最后一条的 (updated_at, id)，避免列表顶部有新增/编辑时出现重复
    $cursor = [];
    $afterUpdatedAt = (string) ($_GET['after_updated_at'] ?? '');
    $afterId = (int) ($_GET['after_id'] ?? 0);
    if ($afterId > 0 && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $afterUpdatedAt)) {
        $cursor = ['updated_at' => $afterUpdatedAt, 'id' => $afterId];
    }

    $page = max(2, (int) ($_GET['page'] ?? 2));
    $offset = $cursor ? 0 : ($page - 1) * $pageSize;

    $posts = list_posts(
        $filters,
        ($source === 'my-posts' || ($source === 'recycle-bin' && !is_admin())) ? 'mine' : 'all',
        (int) $user['id'],
        $source === 'recycle-bin',
        $pageSize + 1,
        $offset,
        $cursor
    );
    $hasMore = count($posts) > $pageSize;
    if ($hasMore) {
        $posts = array_slice($posts, 0, $pageSize);
    }

    ob_start();
    foreach ($posts as $post) {
        render_post_list_item($post, $user, $source);
    }
    $html = (string) ob_get_clean();

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['html' => $html, 'has_more' => $hasMore], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==================== 主列表视图 (Memos 样式 Feed 流) ====================
if ($route === 'posts' || $route === 'my-posts' || $route === 'recycle-bin') {
    $filters = post_filters_from_request();
    $pageSize = 20;

    $posts = list_posts(
        $filters,
        ($route === 'my-posts' || ($route === 'recycle-bin' && !is_admin())) ? 'mine' : 'all',
        (int) $user['id'],
        $route === 'recycle-bin',
        $pageSize + 1
    );
    $hasMore = count($posts) > $pageSize;
    if ($hasMore) {
        $posts = array_slice($posts, 0, $pageSize);
    }
    $allTags = list_tags();

    $title = $route === 'my-posts' ? '我的记录' : ($route === 'recycle-bin' ? '回收站' : '订货时间流');
    render_header($title, $user);

    $hasActiveFilter = !empty($filters['keyword']) || !empty($filters['date_from']) || !empty($filters['tag_id']) || !empty($filters['author_id']);
    ?>

    <?php if ($hasActiveFilter): ?>
        <div class="filter-active-bar">
            <div>
                🔍 当前筛选：
                <?php if (!empty($filters['keyword'])): ?>关键词 <strong>"<?= h($filters['keyword']) ?>"</strong>；<?php endif; ?>
                <?php if (!empty($filters['date_from'])): ?>日期 <strong><?= h($filters['date_from']) ?></strong>；<?php endif; ?>
                <?php if (!empty($filters['tag_id'])): ?>
                    <?php
                    $activeTagName = '';
                    if ($filters['tag_id'] === 'pending') {
                        $activeTagName = '待处理记录（无标签且无注释）';
                    } elseif (in_array($filters['tag_id'], ['untagged', '-1', 'none'], true)) {
                        $activeTagName = '无标签';
                    } else {
                        foreach ($allTags as $t) { if ((int)$t['id'] === (int)$filters['tag_id']) { $activeTagName = $t['name']; break; } }
                    }
                    ?>
                    标签 <strong>#<?= h($activeTagName) ?></strong>；
                <?php endif; ?>
                <?php if (!empty($filters['author_id'])): ?>
                    <?php $activeAuthor = find_user_by_id((int) $filters['author_id']); ?>
                    作者 <strong><?= h($activeAuthor['display_name'] ?? ('#' . (int) $filters['author_id'])) ?></strong>；
                <?php endif; ?>
            </div>
            <a href="/?route=<?= h($route) ?>" style="font-weight: 600;">清除筛选 ✕</a>
        </div>
    <?php endif; ?>

    <!-- 顶部极速创建卡片 (仿 Memos 风格) -->
    <?php if ($route !== 'recycle-bin'): ?>
        <div class="memo-editor-card">
            <form method="post" action="/?route=post-store" enctype="multipart/form-data" onsubmit="return guardDoubleSubmit(event)">
                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">

                <div class="memo-editor-body">
                    <!-- 订单信息 -->
                    <div class="order-meta-grid">
                        <label class="order-meta-field">
                            <span class="order-meta-label">订单号</span>
                            <input type="text" name="order_no" class="form-control" placeholder="选填">
                        </label>
                        <label class="order-meta-field">
                            <span class="order-meta-label">运单号</span>
                            <input type="text" name="waybill_no" class="form-control" placeholder="选填">
                        </label>
                        <label class="order-meta-field">
                            <span class="order-meta-label">实收金额 <em class="required-mark">*</em></span>
                            <input type="number" name="received_amount" step="0.01" min="0" class="form-control" placeholder="0.00" required>
                        </label>
                    </div>

                    <!-- 产品明细：一个输入框，每行前面自动标记「产品N / 备注」 -->
                    <div class="product-lines">
                        <div class="product-line-labels" id="product-line-labels" aria-hidden="true">
                            <span class="product-line-label">产品1</span>
                        </div>
                        <textarea id="product-lines-input" name="product_lines" class="product-lines-input" rows="1"
                                  placeholder="每行一款产品；空一行之后的文字算备注（回车加一行）" autocomplete="off"></textarea>
                    </div>
                </div>

                <!-- 待上传图片缩略图实时预览栏 -->
                <div class="memo-upload-previews" id="quick-image-preview-box" style="display: none;"></div>

                <div class="memo-editor-footer">
                    <div class="editor-tools">
                        <!-- 图片上传按钮 -->
                        <label class="tool-btn" title="上传或粘贴图片">
                            <span>📎 图片</span>
                            <input type="file" id="quick-image-input" name="images[]" multiple accept="image/*" style="display: none;">
                        </label>
                        <span id="quick-image-status" style="font-size: 12px; color: var(--primary);"></span>

                        <!-- 标签选择下拉 -->
                        <div class="tag-select-container">
                            <button type="button" class="tool-btn" onclick="toggleTagPopover(this)">
                                <span>🏷️ 标签 ▾</span>
                            </button>
                            <div class="tag-checkbox-popup">
                                <div style="font-size: 11px; font-weight: 600; color: var(--text-subtle); margin-bottom: 4px;">选择渠道标签</div>
                                <?php foreach ($allTags as $tag): ?>
                                    <label class="tag-check-label">
                                        <input type="checkbox" name="tag_ids[]" value="<?= (int) $tag['id'] ?>">
                                        <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: <?= h($tag['color']) ?>;"></span>
                                        <span><?= h($tag['name']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="editor-action">
                        <button class="btn-primary" type="submit">保存订货单</button>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- 记录流 -->
    <div class="memos-stream">
        <?php if (!$posts): ?>
            <div class="panel-card empty-placeholder">
                <div style="font-size: 32px; margin-bottom: 8px;">📭</div>
                <div>暂无符合条件的订货记录</div>
            </div>
        <?php else: ?>
            <?php foreach ($posts as $post): ?>
                <?php render_post_list_item($post, $user, $route); ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($hasMore): ?>
        <div class="load-more-box">
            <button type="button" class="load-more-btn" id="load-more-btn" data-page="2" onclick="loadMorePosts(this)">加载更多</button>
        </div>
    <?php endif; ?>

    <?php
    render_footer();
    exit;
}

// ==================== 编辑订货单（与发布页同一套体验） ====================
if ($route === 'post-edit') {
    $postId = (int) ($_GET['id'] ?? 0);
    $post = find_post_by_id($postId);
    if (!$post || !can_edit_post($post, $user)) {
        flash('error', '无权编辑该订货记录');
        redirect('/?route=posts');
    }

    $images = get_post_images($postId);
    $editProducts = get_post_products($postId);
    $editNotes = (string) ($post['notes'] ?? '');

    // 回填到单输入框：产品每行一款，空一行之后是备注
    $editProductValue = implode("\n", array_column($editProducts, 'name'));
    if ($editNotes !== '') {
        $editProductValue = ($editProductValue !== '' ? $editProductValue . "\n\n" : '') . $editNotes;
    }

    render_header('编辑订货记录', $user);
    ?>
    <div class="memo-editor-card">
        <form method="post" action="/?route=post-update" enctype="multipart/form-data" id="edit-post-form" onsubmit="return guardDoubleSubmit(event)">
            <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">

            <div class="memo-editor-body">
                <div class="order-meta-grid">
                    <label class="order-meta-field">
                        <span class="order-meta-label">订单号</span>
                        <input type="text" name="order_no" class="form-control" value="<?= h((string) ($post['order_no'] ?? '')) ?>" placeholder="选填">
                    </label>
                    <label class="order-meta-field">
                        <span class="order-meta-label">运单号</span>
                        <input type="text" name="waybill_no" class="form-control" value="<?= h((string) ($post['waybill_no'] ?? '')) ?>" placeholder="选填">
                    </label>
                    <label class="order-meta-field">
                        <span class="order-meta-label">实收金额 <em class="required-mark">*</em></span>
                        <input type="number" name="received_amount" step="0.01" min="0" class="form-control" value="<?= h((string) ($post['received_amount'] ?? '0')) ?>" required>
                    </label>
                </div>

                <div class="product-lines">
                    <div class="product-line-labels" id="edit-product-line-labels" aria-hidden="true"></div>
                    <textarea id="edit-product-lines" name="product_lines" class="product-lines-input" rows="1"
                              placeholder="每行一款产品；空一行之后的文字算备注（回车加一行）" autocomplete="off"><?= h($editProductValue) ?></textarea>
                </div>
            </div>

            <?php if ($images): ?>
                <div class="memo-upload-previews" id="edit-existing-images">
                    <?php foreach ($images as $image): ?>
                        <div class="memo-preview-item" data-image-id="<?= (int) $image['id'] ?>">
                            <img src="<?= h(image_url($image['file_path'])) ?>" alt="<?= h($image['original_name']) ?>">
                            <button type="button" class="memo-preview-remove" title="删除此图片" onclick="removeExistingImage(this)">✕</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="memo-upload-previews" id="edit-image-preview-box" style="display: none;"></div>

            <div class="memo-editor-footer">
                <div class="editor-tools">
                    <label class="tool-btn" title="上传或粘贴图片">
                        <span>📎 图片</span>
                        <input type="file" id="edit-images-input" name="images[]" multiple accept="image/*" style="display: none;">
                    </label>
                    <span id="edit-images-input-status" style="font-size: 12px; color: var(--primary);"></span>
                </div>

                <div class="editor-action" style="display: flex; align-items: center; gap: 8px;">
                    <a href="/?route=post-view&id=<?= (int) $post['id'] ?>" class="tool-btn">取消</a>
                    <button class="btn-primary" type="submit">保存修改</button>
                </div>
            </div>
        </form>
    </div>
    <script>
        // 删除已有图片：点右上角 ✕，提交时带上 remove_image_ids[]
        window.removeExistingImage = function (btn) {
            var item = btn.closest('.memo-preview-item');
            if (!item) {
                return;
            }
            var imageId = item.getAttribute('data-image-id');
            var form = document.getElementById('edit-post-form');
            if (imageId && form) {
                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'remove_image_ids[]';
                hidden.value = imageId;
                form.appendChild(hidden);
            }
            item.remove();
        };
    </script>
    <?php
    render_footer();
    exit;
}

// ==================== 订货单详情与注释协作 ====================
if ($route === 'post-view') {
    $postId = (int) ($_GET['id'] ?? 0);
    $post = find_post_by_id($postId);
    if (!$post) {
        flash('error', '订货记录不存在或已删除');
        redirect('/?route=posts');
    }

    // 普通用户只能查看自己的记录
    if ((int) $post['author_id'] !== (int) $user['id'] && !is_admin()) {
        flash('error', '无权查看该订货记录');
        redirect('/?route=my-posts');
    }

    $post['images'] = get_post_images($postId);
    $post['tags'] = get_post_tags($postId);
    $post['products'] = get_post_products($postId);
    $post['freight'] = find_freight_by_track_no((string) ($post['waybill_no'] ?? ''));
    $post['comment_count'] = count_post_comments($postId);
    $comments = get_post_comments($postId);
    $allTags = list_tags();
    $currentTagIds = array_map(static function ($tag) { return (int) $tag['id']; }, $post['tags']);

    render_header('订货记录详情', $user);
    render_post_card($post, $user);
    ?>

    <!-- 标签管理面板 -->
    <div class="panel-card">
        <h3 class="panel-title" style="font-size: 14px;">🏷️ 渠道协作标签</h3>
        <form method="post" action="/?route=post-tags">
            <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
            <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                <?php foreach ($allTags as $tag): ?>
                    <label class="tool-btn" style="cursor: pointer;">
                        <input type="checkbox" name="tag_ids[]" value="<?= (int) $tag['id'] ?>" <?= in_array((int) $tag['id'], $currentTagIds, true) ? 'checked' : '' ?>>
                        <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: <?= h($tag['color']) ?>;"></span>
                        <span><?= h($tag['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <button class="btn-primary" type="submit" style="font-size: 12px; padding: 5px 12px;">保存标签变更</button>
        </form>
    </div>

    <!-- 注释与待办事项 -->
    <div class="panel-card">
        <h3 class="panel-title" style="font-size: 14px;">💬 跟进注释与待办 (<?= count($comments) ?>)</h3>

        <form method="post" action="/?route=comment-add" style="margin-bottom: 18px;">
            <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
            <div class="form-group">
                <textarea name="content" class="form-control" rows="3" required placeholder="添加跟进说明、渠道反馈或代办事项..."></textarea>
            </div>
            <button class="btn-primary" type="submit" style="font-size: 12.5px; padding: 6px 14px;">发表注释</button>
        </form>

        <div class="comment-section-box">
            <?php if (!$comments): ?>
                <div style="text-align: center; color: var(--text-subtle); padding: 12px; font-size: 13px;">暂无注释记录</div>
            <?php else: ?>
                <?php foreach ($comments as $comment): ?>
                    <?php
                    $commentOrdered = (int) ($comment['is_ordered'] ?? 0) === 1;
                    $commentPicked = (int) ($comment['is_picked'] ?? ($comment['is_done'] ?? 0)) === 1;
                    ?>
                    <div class="comment-row <?= $commentPicked ? 'done' : '' ?> <?= $commentOrdered ? 'is-ordered' : '' ?>">
                        <div class="comment-flags">
                            <form method="post" action="/?route=comment-toggle">
                                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="comment_id" value="<?= (int) $comment['id'] ?>">
                                <input type="hidden" name="return_route" value="post-view">
                                <input type="hidden" name="field" value="ordered">
                                <label class="flag-box" title="已订货">
                                    <input type="checkbox" onchange="this.form.submit()" <?= $commentOrdered ? 'checked' : '' ?>>
                                    <span>订</span>
                                </label>
                            </form>
                            <form method="post" action="/?route=comment-toggle">
                                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="comment_id" value="<?= (int) $comment['id'] ?>">
                                <input type="hidden" name="return_route" value="post-view">
                                <input type="hidden" name="field" value="picked">
                                <label class="flag-box" title="已取货">
                                    <input type="checkbox" onchange="this.form.submit()" <?= $commentPicked ? 'checked' : '' ?>>
                                    <span>取</span>
                                </label>
                            </form>
                        </div>
                        <div class="comment-body">
                            <div><?= nl2br(h($comment['content'])) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

// ==================== 待办事项汇总（待办 / 已办） ====================
if ($route === 'pending-comments') {
    $showDone = ($_GET['status'] ?? '') === 'done';
    $keyword = trim((string) ($_GET['keyword'] ?? ''));
    $comments = list_comments_by_status($showDone, $keyword);
    $manufacturers = list_manufacturers(true);
    $manufacturerChips = list_used_manufacturers($showDone);
    $unassignedCount = count_comments_without_manufacturer($showDone);
    $keywordQuery = $keyword !== '' ? '&keyword=' . urlencode($keyword) : '';

    render_header('待办事项', $user);
    ?>
    <div class="panel-card">
        <div class="todo-panel-header">
            <h2 class="panel-title" style="margin: 0;">✅ 待办事项</h2>
            <div class="todo-tabs">
                <a class="todo-tab <?= !$showDone ? 'active' : '' ?>" href="/?route=pending-comments<?= h($keywordQuery) ?>">待办</a>
                <a class="todo-tab <?= $showDone ? 'active' : '' ?>" href="/?route=pending-comments&status=done<?= h($keywordQuery) ?>">已办</a>
            </div>
        </div>

        <form method="get" action="/" class="todo-search-form">
            <input type="hidden" name="route" value="pending-comments">
            <?php if ($showDone): ?>
                <input type="hidden" name="status" value="done">
            <?php endif; ?>
            <input type="text" name="keyword" id="todo-search-input" class="form-control" value="<?= h($keyword) ?>" placeholder="搜索标注内容（输入即筛选）..." autocomplete="off">
            <button type="submit" class="btn-primary">搜索</button>
            <a class="todo-search-clear" id="todo-search-clear" href="/?route=pending-comments<?= $showDone ? '&status=done' : '' ?>" style="<?= $keyword !== '' ? '' : 'display: none;' ?>" data-server-keyword="<?= $keyword !== '' ? '1' : '0' ?>">清除</a>
        </form>

        <div class="todo-mfr-chips" id="todo-mfr-chips" style="<?= ($manufacturerChips || $unassignedCount > 0) ? '' : 'display: none;' ?>">
            <span class="todo-mfr-chips-label">厂家：</span>
            <?php if ($unassignedCount > 0): ?>
                <button type="button" class="todo-mfr-chip todo-mfr-chip-none" data-name="无厂家" title="筛选未标记厂家的事项（<?= $unassignedCount ?> 条）">无厂家</button>
            <?php endif; ?>
            <?php foreach ($manufacturerChips as $manufacturer): ?>
                <button type="button" class="todo-mfr-chip" data-name="<?= h($manufacturer['name']) ?>"><?= h($manufacturer['name']) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="comment-section-box" id="todo-list" data-done="<?= $showDone ? '1' : '0' ?>" style="border-top: none; padding-top: 0;">
            <?php if (!$comments): ?>
                <div class="empty-placeholder"><?= $keyword !== '' ? '没有匹配的标注' : ($showDone ? '暂无已办标注' : '暂无待办标注') ?></div>
            <?php else: ?>
                <?php foreach ($comments as $comment): ?>
                    <?php
                    $rowOrdered = (int) ($comment['is_ordered'] ?? 0) === 1;
                    $rowPicked = (int) ($comment['is_picked'] ?? ($comment['is_done'] ?? 0)) === 1;
                    ?>
                    <div class="todo-row <?= $rowPicked ? 'is-done' : '' ?> <?= $rowOrdered ? 'is-ordered' : '' ?>">
                        <div class="todo-flags">
                            <form method="post" action="/?route=comment-toggle">
                                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="comment_id" value="<?= (int) $comment['id'] ?>">
                                <input type="hidden" name="return_route" value="pending-comments">
                                <?php if ($showDone): ?>
                                    <input type="hidden" name="return_status" value="done">
                                <?php endif; ?>
                                <input type="hidden" name="field" value="ordered">
                                <label class="flag-box" title="已订货">
                                    <input type="checkbox" data-field="ordered" onchange="toggleTodoAsync(this, 'ordered')" <?= $rowOrdered ? 'checked' : '' ?>>
                                    <span>订</span>
                                </label>
                            </form>
                            <form method="post" action="/?route=comment-toggle">
                                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="comment_id" value="<?= (int) $comment['id'] ?>">
                                <input type="hidden" name="return_route" value="pending-comments">
                                <?php if ($showDone): ?>
                                    <input type="hidden" name="return_status" value="done">
                                <?php endif; ?>
                                <input type="hidden" name="field" value="picked">
                                <label class="flag-box" title="已取货">
                                    <input type="checkbox" data-field="picked" onchange="toggleTodoAsync(this, 'picked')" <?= $rowPicked ? 'checked' : '' ?>>
                                    <span>取</span>
                                </label>
                            </form>
                        </div>
                        <div class="todo-main">
                            <span class="todo-date"><?= h(relative_day_label($comment['created_at'])) ?></span><span class="todo-text" title="<?= h($comment['content']) ?>"><?= h($comment['content']) ?></span>
                        </div>
                        <div class="todo-sub">
                            <a class="todo-order"
                               href="/?route=post-view&id=<?= (int) $comment['post_id'] ?>"
                               title="关联订货单 #<?= (int) $comment['post_id'] ?> (<?= h($comment['post_author_name']) ?>)：<?= h($comment['post_content']) ?>">
                                #<?= (int) $comment['post_id'] ?> (<?= h($comment['post_author_name']) ?>)
                            </a>
                            <?php
                            // 行内下拉：启用中的厂家 + 该待办已选中的厂家（即使已被停用，也要能正确显示）
                            $rowMfrId = (int) ($comment['manufacturer_id'] ?? 0);
                            $rowMfrOptions = $manufacturers;
                            $rowMfrFound = false;
                            foreach ($manufacturers as $manufacturer) {
                                if ((int) $manufacturer['id'] === $rowMfrId) {
                                    $rowMfrFound = true;
                                    break;
                                }
                            }
                            if ($rowMfrId > 0 && !$rowMfrFound) {
                                $rowMfrOptions[] = [
                                    'id' => $rowMfrId,
                                    'name' => (string) ($comment['manufacturer_name'] ?? '') ?: ('#' . $rowMfrId),
                                ];
                            }
                            ?>
                            <select class="todo-mfr" data-comment-id="<?= (int) $comment['id'] ?>" title="选择厂家">
                                <option value="0">无厂家</option>
                                <?php foreach ($rowMfrOptions as $manufacturer): ?>
                                    <option value="<?= (int) $manufacturer['id'] ?>" <?= ($rowMfrId === (int) $manufacturer['id']) ? 'selected' : '' ?>><?= h($manufacturer['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="empty-placeholder" id="todo-filter-empty" style="display: none;">没有匹配的标注</div>
            <?php endif; ?>
        </div>
    </div>
    <script>
        (function () {
            var csrf = '<?= h(csrf_token()) ?>';
            var input = document.getElementById('todo-search-input');
            var list = document.getElementById('todo-list');
            var clear = document.getElementById('todo-search-clear');
            var empty = document.getElementById('todo-filter-empty');
            var chipsBox = document.getElementById('todo-mfr-chips');
            if (!input || !list) {
                return;
            }

            var rows = Array.prototype.slice.call(list.querySelectorAll('.todo-row'));

            function chips() {
                return chipsBox ? Array.prototype.slice.call(chipsBox.querySelectorAll('.todo-mfr-chip')) : [];
            }

            function manufacturerOf(row) {
                var select = row.querySelector('.todo-mfr');
                if (!select || select.selectedIndex < 0) {
                    return '';
                }
                var option = select.options[select.selectedIndex];
                return option ? option.textContent : '';
            }

            // 搜索文本 = 待办内容 + 厂家名称
            function haystackOf(row) {
                var textEl = row.querySelector('.todo-text');
                var text = textEl ? (textEl.getAttribute('title') || textEl.textContent || '') : '';
                return (text + ' ' + manufacturerOf(row)).toLowerCase();
            }

            function applyFilter() {
                var terms = input.value.trim().toLowerCase().split(/\s+/).filter(function (term) {
                    return term !== '';
                });
                var visible = 0;

                rows.forEach(function (row) {
                    var haystack = haystackOf(row);
                    var matched = terms.every(function (term) {
                        return haystack.indexOf(term) !== -1;
                    });
                    row.style.display = matched ? '' : 'none';
                    if (matched) {
                        visible++;
                    }
                });

                if (empty) {
                    empty.style.display = (rows.length > 0 && visible === 0) ? '' : 'none';
                }
                if (clear) {
                    clear.style.display = (terms.length > 0 || clear.dataset.serverKeyword === '1') ? '' : 'none';
                }

                // 厂家标签高亮：搜索框内容与该厂家一致时点亮
                var current = input.value.trim().toLowerCase();
                chips().forEach(function (chip) {
                    var name = (chip.getAttribute('data-name') || '').toLowerCase();
                    chip.classList.toggle('active', current !== '' && current === name);
                });
            }

            // 只保留「当前列表里实际用到」的厂家标签
            function refreshChips() {
                if (!chipsBox) {
                    return;
                }

                var used = [];
                rows.forEach(function (row) {
                    var select = row.querySelector('.todo-mfr');
                    if (!select || select.selectedIndex < 0) {
                        return;
                    }
                    // 未标记厂家的行，选项文字就是「无厂家」
                    var name = select.options[select.selectedIndex].textContent;
                    if (!used.some(function (item) { return item.name === name; })) {
                        used.push({ name: name });
                    }
                });

                var kept = {};
                chips().forEach(function (chip) {
                    var name = chip.getAttribute('data-name') || '';
                    var stillUsed = used.some(function (item) { return item.name === name; });
                    if (!stillUsed) {
                        chip.remove();
                    } else {
                        kept[name] = true;
                    }
                });

                used.forEach(function (item) {
                    if (kept[item.name]) {
                        return;
                    }
                    var chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'todo-mfr-chip';
                    chip.setAttribute('data-name', item.name);
                    chip.textContent = item.name;

                    if (item.name === '无厂家') {
                        chip.classList.add('todo-mfr-chip-none');
                        chip.title = '筛选未标记厂家的事项';
                        // 「无厂家」固定排在最前
                        chipsBox.insertBefore(chip, chipsBox.querySelector('.todo-mfr-chip'));
                    } else {
                        chipsBox.appendChild(chip);
                    }
                });

                chipsBox.style.display = chips().length > 0 ? '' : 'none';
            }

            input.addEventListener('input', applyFilter);
            input.addEventListener('search', applyFilter);

            if (clear) {
                clear.addEventListener('click', function (event) {
                    if (clear.dataset.serverKeyword === '1') {
                        return; // 服务端已有筛选，走链接跳转清除
                    }
                    event.preventDefault();
                    input.value = '';
                    applyFilter();
                    input.focus();
                });
            }

            // 点击厂家标签：填入搜索框筛选（再次点击同一厂家则清空）
            if (chipsBox) {
                chipsBox.addEventListener('click', function (event) {
                    var chip = event.target.closest('.todo-mfr-chip');
                    if (!chip) {
                        return;
                    }
                    var name = chip.getAttribute('data-name') || '';
                    if (input.value.trim() === name) {
                        input.value = '';
                    } else {
                        input.value = name;
                    }
                    applyFilter();
                    input.focus();
                });
            }

            // 每行选择厂家后立即保存
            rows.forEach(function (row) {
                var select = row.querySelector('.todo-mfr');
                if (!select) {
                    return;
                }
                select.addEventListener('change', function () {
                    var fd = new FormData();
                    fd.append('_token', csrf);
                    fd.append('comment_id', select.getAttribute('data-comment-id'));
                    fd.append('manufacturer_id', select.value);

                    select.classList.add('saving');
                    fetch('/?route=comment-manufacturer', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: fd
                    })
                    .then(function (resp) { return resp.json(); })
                    .then(function (data) {
                        if (!data.success) {
                            alert(data.message || '厂家保存失败');
                        }
                        refreshChips();
                        applyFilter();
                    })
                    .catch(function () {
                        alert('厂家保存失败');
                    })
                    .then(function () {
                        select.classList.remove('saving');
                    });
                });
            });

            // 勾选「订 / 取」：无刷新处理；当这条不再属于当前列表（待办↔已办）时只移除这一条，保留筛选
            window.toggleTodoAsync = function (checkbox, field) {
                var row = checkbox.closest ? checkbox.closest('.todo-row') : null;
                if (!row || row.classList.contains('removing')) {
                    return;
                }

                var form = checkbox.form;
                var idInput = form ? form.querySelector('input[name="comment_id"]') : null;
                if (!idInput) {
                    return;
                }

                var fd = new FormData();
                fd.append('_token', csrf);
                fd.append('comment_id', idInput.value);
                fd.append('field', field === 'ordered' ? 'ordered' : 'picked');

                checkbox.disabled = true;
                fetch('/?route=comment-toggle', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: fd
                })
                .then(function (resp) { return resp.json(); })
                .then(function (data) {
                    if (!data.success) {
                        checkbox.checked = !checkbox.checked;
                        checkbox.disabled = false;
                        alert(data.message || '操作失败');
                        return;
                    }

                    var orderedBox = row.querySelector('input[data-field="ordered"]');
                    var pickedBox = row.querySelector('input[data-field="picked"]');
                    if (orderedBox) orderedBox.checked = data.is_ordered === 1;
                    if (pickedBox) pickedBox.checked = data.is_picked === 1;
                    row.classList.toggle('is-ordered', data.is_ordered === 1);
                    row.classList.toggle('is-done', data.is_picked === 1);
                    checkbox.disabled = false;

                    // 待办页只看未取的，已办页只看已取的；不匹配则从当前列表移除
                    var showDoneTab = list.getAttribute('data-done') === '1';
                    var belongsHere = (data.is_picked === 1) === showDoneTab;
                    if (belongsHere) {
                        return;
                    }

                    row.classList.add('removing');
                    setTimeout(function () {
                        if (row.parentNode) {
                            row.parentNode.removeChild(row);
                        }
                        var index = rows.indexOf(row);
                        if (index !== -1) {
                            rows.splice(index, 1);
                        }
                        refreshChips();
                        applyFilter();
                        if (typeof window.refreshPendingCount === 'function') {
                            window.refreshPendingCount();
                        }
                    }, 160);
                })
                .catch(function () {
                    checkbox.checked = !checkbox.checked;
                    checkbox.disabled = false;
                    alert('操作失败，请重试');
                });
            };

            applyFilter();
        })();
    </script>
    <?php
    render_footer();
    exit;
}

// ==================== 业务员利润统计 ====================
if ($route === 'profit-report') {
    $startDate = trim((string) ($_GET['start_date'] ?? ''));
    $endDate = trim((string) ($_GET['end_date'] ?? ''));
    if ($startDate === '' && $endDate === '') {
        $startDate = date('Y-m-01');
        $endDate = today();
    }

    $viewerIsAdmin = is_admin();
    // 普通用户只能看自己的；管理员可按业务员筛选
    $filterUserId = $viewerIsAdmin ? (int) ($_GET['user_id'] ?? 0) : (int) $user['id'];
    $onlyUserId = $filterUserId > 0 ? $filterUserId : null;

    $profitUserRows = profit_report_by_user($startDate, $endDate, $onlyUserId);
    $profitDetailRows = profit_report_posts($startDate, $endDate, $onlyUserId, 200);

    $profitTotals = ['post_count' => 0, 'received' => 0.0, 'cost' => 0.0, 'freight' => 0.0, 'profit' => 0.0];
    foreach ($profitUserRows as $profitRow) {
        $profitTotals['post_count'] += $profitRow['post_count'];
        $profitTotals['received'] += $profitRow['received'];
        $profitTotals['cost'] += $profitRow['cost'];
        $profitTotals['freight'] += $profitRow['freight'];
        $profitTotals['profit'] += $profitRow['profit'];
    }

    $profitFilterUsers = $viewerIsAdmin ? list_users() : [];
    $profitQueryBase = 'start_date=' . urlencode($startDate) . '&end_date=' . urlencode($endDate);
    $profitColspan = $viewerIsAdmin ? 7 : 6;

    // 快捷时间段：本月 / 上月
    $thisMonthStart = date('Y-m-01');
    $thisMonthEnd = date('Y-m-t');
    $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
    $lastMonthEnd = date('Y-m-t', strtotime('first day of last month'));

    render_header('利润统计', $user);
    ?>
    <div class="panel-card">
        <h2 class="panel-title" style="margin-bottom: 12px;">📈 利润统计</h2>

        <form method="get" action="/" class="freight-filter-form">
            <input type="hidden" name="route" value="profit-report">
            <label class="freight-filter-field">
                <span>开始日期</span>
                <input type="date" name="start_date" class="form-control" value="<?= h($startDate) ?>">
            </label>
            <label class="freight-filter-field">
                <span>结束日期</span>
                <input type="date" name="end_date" class="form-control" value="<?= h($endDate) ?>">
            </label>
            <?php if ($viewerIsAdmin): ?>
                <label class="freight-filter-field">
                    <span>业务员</span>
                    <select name="user_id" class="form-control">
                        <option value="0">全部业务员</option>
                        <?php foreach ($profitFilterUsers as $profitUser): ?>
                            <option value="<?= (int) $profitUser['id'] ?>" <?= (int) $profitUser['id'] === $filterUserId ? 'selected' : '' ?>><?= h($profitUser['display_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <button class="btn-primary" type="submit">查询</button>
            <a class="tool-btn" href="/?route=profit-report&start_date=<?= h($thisMonthStart) ?>&end_date=<?= h($thisMonthEnd) ?>">本月</a>
            <a class="tool-btn" href="/?route=profit-report&start_date=<?= h($lastMonthStart) ?>&end_date=<?= h($lastMonthEnd) ?>">上月</a>
        </form>

        <div class="freight-stats-row">
            <div class="freight-stat">
                <span>订单数</span>
                <strong><?= (int) $profitTotals['post_count'] ?></strong>
            </div>
            <div class="freight-stat">
                <span>实收合计</span>
                <strong>¥<?= number_format($profitTotals['received'], 2) ?></strong>
            </div>
            <div class="freight-stat">
                <span>成本合计</span>
                <strong>¥<?= number_format($profitTotals['cost'], 2) ?></strong>
            </div>
            <div class="freight-stat">
                <span>运费合计</span>
                <strong>¥<?= number_format($profitTotals['freight'], 2) ?></strong>
            </div>
            <div class="freight-stat">
                <span>利润合计</span>
                <strong class="<?= $profitTotals['profit'] < 0 ? 'profit-negative' : 'profit-positive' ?>">¥<?= number_format($profitTotals['profit'], 2) ?></strong>
            </div>
        </div>

        <?php if ($viewerIsAdmin): ?>
            <h3 class="panel-title" style="font-size: 14px;">按业务员汇总</h3>
            <div class="freight-table-wrap">
                <table class="data-table">
                    <thead>
                    <tr>
                        <th>业务员</th>
                        <th>订单数</th>
                        <th>实收合计</th>
                        <th>成本合计</th>
                        <th>运费合计</th>
                        <th>利润合计</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$profitUserRows): ?>
                        <tr><td colspan="6" style="text-align: center; color: var(--text-subtle); padding: 20px;">该时间段内暂无数据</td></tr>
                    <?php else: ?>
                        <?php foreach ($profitUserRows as $profitRow): ?>
                            <tr>
                                <td>
                                    <a href="/?route=profit-report&<?= h($profitQueryBase) ?>&user_id=<?= (int) $profitRow['user_id'] ?>" title="只看该业务员"><?= h($profitRow['user_name']) ?></a>
                                </td>
                                <td><?= (int) $profitRow['post_count'] ?></td>
                                <td>¥<?= number_format($profitRow['received'], 2) ?></td>
                                <td>¥<?= number_format($profitRow['cost'], 2) ?></td>
                                <td>¥<?= number_format($profitRow['freight'], 2) ?></td>
                                <td class="<?= $profitRow['profit'] < 0 ? 'profit-negative' : 'profit-positive' ?>">¥<?= number_format($profitRow['profit'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                    <?php if ($profitUserRows): ?>
                        <tfoot>
                        <tr>
                            <td><strong>合计</strong></td>
                            <td><strong><?= (int) $profitTotals['post_count'] ?></strong></td>
                            <td><strong>¥<?= number_format($profitTotals['received'], 2) ?></strong></td>
                            <td><strong>¥<?= number_format($profitTotals['cost'], 2) ?></strong></td>
                            <td><strong>¥<?= number_format($profitTotals['freight'], 2) ?></strong></td>
                            <td class="<?= $profitTotals['profit'] < 0 ? 'profit-negative' : 'profit-positive' ?>"><strong>¥<?= number_format($profitTotals['profit'], 2) ?></strong></td>
                        </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>

        <h3 class="panel-title" style="font-size: 14px; margin-top: 18px;">订单明细（最多 200 条）</h3>
        <div class="freight-table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>日期</th>
                    <?php if ($viewerIsAdmin): ?><th>业务员</th><?php endif; ?>
                    <th>订单号</th>
                    <th>实收</th>
                    <th>成本</th>
                    <th>运费</th>
                    <th>利润</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$profitDetailRows): ?>
                    <tr><td colspan="<?= (int) $profitColspan ?>" style="text-align: center; color: var(--text-subtle); padding: 20px;">该时间段内暂无数据</td></tr>
                <?php else: ?>
                    <?php foreach ($profitDetailRows as $profitDetail): ?>
                        <tr>
                            <td><?= h(date('Y-m-d', strtotime($profitDetail['created_at']))) ?></td>
                            <?php if ($viewerIsAdmin): ?><td><?= h($profitDetail['author_name']) ?></td><?php endif; ?>
                            <td>
                                <a href="/?route=post-view&id=<?= (int) $profitDetail['id'] ?>">
                                    <?= $profitDetail['order_no'] !== '' ? h($profitDetail['order_no']) : ('#' . (int) $profitDetail['id']) ?>
                                </a>
                            </td>
                            <td>¥<?= number_format($profitDetail['received'], 2) ?></td>
                            <td>¥<?= number_format($profitDetail['cost'], 2) ?></td>
                            <td>¥<?= number_format($profitDetail['freight'], 2) ?></td>
                            <td class="<?= $profitDetail['profit'] < 0 ? 'profit-negative' : 'profit-positive' ?>">¥<?= number_format($profitDetail['profit'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="freight-table-note">
            统计口径：按订单发布日期（创建时间）筛选；利润 = 实收金额 − 产品成本合计 − 运费（按运单号自动关联运费表）。
            <?php if (!$viewerIsAdmin): ?>当前仅显示你自己的数据。<?php endif; ?>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

// ==================== 运费录入（融合原「运费统计系统」，UI 与原项目一致） ====================
if ($route === 'freight') {
    require_admin();

    $freightTodayStats = freight_stats(today(), today());

    render_header('运费录入', $user);
    ?>
    <div class="freight-app" id="freight-app">
        <div id="reader"><video></video></div>

        <div id="input-container">
            <div id="input-row">
                <input type="text" id="barcodeInput" placeholder="运单，支持扫描或输入" autocomplete="off">
                <input type="text" id="feeInput" placeholder="运费" readonly inputmode="none">
            </div>
            <div id="keypad-area">
                <div id="fee-keypad">
                    <button type="button" class="key" data-key="1">1</button>
                    <button type="button" class="key" data-key="2">2</button>
                    <button type="button" class="key" data-key="3">3</button>
                    <button type="button" class="key" data-key="4">4</button>
                    <button type="button" class="key" data-key="5">5</button>
                    <button type="button" class="key" data-key="6">6</button>
                    <button type="button" class="key" data-key="7">7</button>
                    <button type="button" class="key" data-key="8">8</button>
                    <button type="button" class="key" data-key="9">9</button>
                    <button type="button" class="key action" data-action="backspace">删除</button>
                    <button type="button" class="key" data-key="0">0</button>
                    <button type="button" class="key action" data-action="clear">清空</button>
                </div>
                <div id="today-panel">
                    <div class="today-title">本日数据</div>
                    <div class="today-stat"><span>单数</span><b id="todayCount"><?= (int) $freightTodayStats['count'] ?></b></div>
                    <div class="today-stat"><span>运费</span><b id="todayFee"><?= number_format($freightTodayStats['fee'], 2, '.', '') ?></b></div>
                </div>
            </div>
            <div id="action-row">
                <button id="sendButton" type="button">上传</button>
                <button id="nextScanButton" type="button">重新扫描</button>
            </div>
        </div>
    </div>

    <script src="/assets/html5-qrcode.min.js"></script>
    <script>
        (function () {
            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
            var barcodeInput = document.getElementById('barcodeInput');
            var feeInput = document.getElementById('feeInput');
            var sendButton = document.getElementById('sendButton');
            var nextScanButton = document.getElementById('nextScanButton');

            var html5QrcodeScanner = null;
            var scannerRunning = false;                 // 摄像头当前是否在运行
            var scannerStopPromise = Promise.resolve(); // 记录关闭动作，避免关闭未完成就重新启动
            var scanCompleted = false;                  // 确保上传前只扫描一次

            // 音频对象只创建一次并复用
            var okSound = new Audio('/assets/ok.mp3');
            var errorSound = new Audio('/assets/err.mp3');

            function playSound(audio) {
                try {
                    audio.currentTime = 0;
                    audio.play().catch(function () {});
                } catch (e) {
                    // 忽略播放失败（如浏览器自动播放策略限制）
                }
            }

            // 与原项目一致的居中提示框
            function showTemporaryAlert(message, backgroundColor, duration) {
                backgroundColor = backgroundColor || '#4CAF50';
                duration = duration || 500;

                var alertBox = document.createElement('div');
                alertBox.style.position = 'fixed';
                alertBox.style.top = '50%';
                alertBox.style.left = '50%';
                alertBox.style.transform = 'translate(-50%, -50%)';
                alertBox.style.padding = '20px';
                alertBox.style.color = 'white';
                alertBox.style.borderRadius = '5px';
                alertBox.style.boxShadow = '0px 0px 10px rgba(0, 0, 0, 0.1)';
                alertBox.style.whiteSpace = 'pre-line';
                alertBox.style.textAlign = 'center';
                alertBox.style.zIndex = '9999';
                alertBox.style.backgroundColor = backgroundColor;
                alertBox.textContent = message;
                document.body.appendChild(alertBox);

                setTimeout(function () {
                    if (alertBox.parentNode) {
                        alertBox.parentNode.removeChild(alertBox);
                    }
                }, duration);
            }

            // 与原项目一致的条码校验规则
            function isValidBarcode(text) {
                var upper = text.toUpperCase();
                var isNum = /^\d+$/.test(text);
                var len = text.length;

                if (isNum && (len === 15 || len === 12)) {
                    return true;
                }
                if (len === 12 && upper.indexOf('XF') === 0) {
                    return true;
                }
                if (len === 15 && upper.indexOf('SF') === 0) {
                    return true;
                }
                // 韵达常见写法：YD.434176491587502 / YD434176491587502
                if (/^YD\.?\d{10,}$/.test(upper)) {
                    return true;
                }
                return false;
            }

            function cameraSupportDiagnosis() {
                if (!window.isSecureContext) {
                    return '当前页面不是安全上下文（非 HTTPS 或证书不受信任）';
                }
                if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                    return '浏览器未提供摄像头 API（navigator.mediaDevices 不可用）';
                }
                return null;
            }

            async function startScanner() {
                await scannerStopPromise;
                if (scannerRunning) {
                    clearSnapshot();
                    return;
                }

                var problem = cameraSupportDiagnosis();
                if (problem) {
                    showTemporaryAlert('无法启动摄像头：' + problem, '#f5b93f', 6000);
                    return;
                }

                if (!html5QrcodeScanner) {
                    html5QrcodeScanner = new Html5Qrcode('reader');
                }

                scannerRunning = true;
                try {
                    await html5QrcodeScanner.start(
                        { facingMode: 'environment' },
                        { fps: 10, qrbox: { width: 250, height: 250 } },
                        function (decodedText) {
                            if (scanCompleted) {
                                return;
                            }

                            if (!isValidBarcode(decodedText)) {
                                playSound(errorSound);
                                showTemporaryAlert('条码格式无效！\n请检查是否为:\n- 12/15位纯数字\n- XF开头(12位)\n- SF开头(15位)', '#f5b93f', 2000);
                                return;
                            }

                            barcodeInput.value = decodedText;
                            scanCompleted = true;
                            playSound(okSound);
                            freezeFrame();
                        },
                        function () {
                            // 每帧解码失败都会回调，这里不做输出
                        }
                    );
                } catch (err) {
                    scannerRunning = false;
                    var msg = (err && err.message) ? err.message : String(err);
                    showTemporaryAlert('摄像头启动失败：' + msg, '#f5b93f', 6000);
                }
            }

            // 扫到单后把当前画面冻结成一张图片盖在取景框上，作为「已扫到」的视觉提示
            function freezeFrame() {
                var videoElement = document.querySelector('#reader video');
                if (!videoElement || !videoElement.videoWidth) {
                    return;
                }

                var maxWidth = 480;
                var scale = Math.min(1, maxWidth / videoElement.videoWidth);
                var canvas = document.createElement('canvas');
                canvas.width = Math.round(videoElement.videoWidth * scale);
                canvas.height = Math.round(videoElement.videoHeight * scale);
                canvas.getContext('2d').drawImage(videoElement, 0, 0, canvas.width, canvas.height);

                var img = document.createElement('img');
                img.src = canvas.toDataURL('image/jpeg', 0.6);
                img.className = 'snapshot';
                document.getElementById('reader').appendChild(img);
            }

            function clearSnapshot() {
                var old = document.querySelector('#reader .snapshot');
                if (old) {
                    old.remove();
                }
            }

            function stopScanner() {
                if (!html5QrcodeScanner || !scannerRunning) {
                    return scannerStopPromise;
                }
                scannerRunning = false;
                scannerStopPromise = html5QrcodeScanner.stop().catch(function () {});
                return scannerStopPromise;
            }

            // 加载本日数据（单数、运费合计）
            function loadTodayStats() {
                fetch('/?route=freight-today', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (!data || !data.success) {
                        return;
                    }
                    document.getElementById('todayCount').textContent = data.count;
                    document.getElementById('todayFee').textContent = data.fee;
                })
                .catch(function () {});
            }

            // 运费数字键盘：用屏幕按键输入，避免呼出系统键盘导致页面跳动
            document.querySelectorAll('#fee-keypad .key').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var action = btn.dataset.action;
                    var key = btn.dataset.key;

                    if (action === 'backspace') {
                        feeInput.value = feeInput.value.slice(0, -1);
                        return;
                    }
                    if (action === 'clear') {
                        feeInput.value = '';
                        return;
                    }
                    // 避免出现 0123 这样的前导零
                    feeInput.value = feeInput.value === '0' ? key : feeInput.value + key;
                });
            });

            // 防止点击运费输入框时呼出键盘（运费仅通过屏幕按键输入）
            feeInput.addEventListener('focus', function () { feeInput.blur(); });

            sendButton.addEventListener('click', function () {
                var feeValue = feeInput.value;
                var trackValue = barcodeInput.value;

                if (!feeValue || !trackValue) {
                    showTemporaryAlert('请填写有效的条形码和费用！', '#f5b93f');
                    return;
                }
                if (!/^\d+(\.\d{1,2})?$/.test(feeValue)) {
                    showTemporaryAlert('运费格式不正确，请重新输入！', '#f5b93f');
                    return;
                }

                var fd = new FormData();
                fd.append('_token', csrfToken);
                fd.append('track_no', trackValue);
                fd.append('fee', feeValue);

                fetch('/?route=freight-save', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (data.success) {
                        showTemporaryAlert('上传成功！');
                    } else if (data.message && data.message.indexOf('已录入') !== -1) {
                        showTemporaryAlert('该运单已存在，已跳过', '#f5b93f', 1500);
                    } else {
                        showTemporaryAlert(data.message || '上传失败，请重试！', '#f5b93f');
                        return;
                    }

                    feeInput.value = '';
                    barcodeInput.value = '';
                    scanCompleted = false;
                    startScanner();
                    loadTodayStats();
                })
                .catch(function () {
                    showTemporaryAlert('上传失败，请重试！', '#f5b93f');
                });
            });

            nextScanButton.addEventListener('click', function () {
                barcodeInput.value = '';
                feeInput.value = '';
                scanCompleted = false;
                startScanner();
            });

            // 切到后台时释放摄像头省电；回到前台重新打开，保证回来即可继续扫描
            document.addEventListener('visibilitychange', function () {
                if (document.hidden) {
                    stopScanner();
                } else {
                    startScanner();
                }
            });

            startScanner();
            loadTodayStats();
        })();
    </script>
    <?php
    render_footer();
    exit;
}

// 今日运费统计 + 最近 3 条（录入后局部刷新）
if ($route === 'freight-today') {
    require_admin();

    $stats = freight_stats(today(), today());
    $recent = list_freight_logs('', '', '', 3);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'count' => $stats['count'],
        'fee' => number_format($stats['fee'], 2),
        'recent' => array_map(static function ($row) {
            return [
                'track_no' => (string) $row['track_no'],
                'carrier' => (string) ($row['carrier'] ?: '未知'),
                'fee' => number_format((float) $row['fee'], 2),
                'time' => date('m-d H:i', strtotime((string) $row['created_at'])),
            ];
        }, $recent),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 保存一条运费
if ($route === 'freight-save' && is_post_request()) {
    $user = require_login();
    require_admin();
    verify_csrf();

    $trackNo = trim((string) ($_POST['track_no'] ?? ''));
    $rawFee = trim((string) ($_POST['fee'] ?? ''));

    header('Content-Type: application/json; charset=utf-8');

    if ($trackNo === '') {
        echo json_encode(['success' => false, 'message' => '请填写运单号']);
        exit;
    }
    if ($rawFee === '' || !is_numeric($rawFee)) {
        echo json_encode(['success' => false, 'message' => '请填写运费金额']);
        exit;
    }

    $result = create_freight_log($trackNo, (float) $rawFee);
    if ($result['status'] === 'duplicate') {
        echo json_encode(['success' => false, 'message' => '该运单号已录入过运费'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($result['status'] !== 'ok') {
        echo json_encode(['success' => false, 'message' => '保存失败']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'id' => $result['id'],
        'track_no' => $trackNo,
        'carrier' => detect_freight_carrier($trackNo),
        'fee' => number_format((float) $rawFee, 2),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 运费报表
if ($route === 'freight-report') {
    $startDate = trim((string) ($_GET['start_date'] ?? ''));
    $endDate = trim((string) ($_GET['end_date'] ?? ''));
    $trackNo = trim((string) ($_GET['track_no'] ?? ''));

    if ($startDate === '' && $endDate === '') {
        $startDate = date('Y-m-01');
        $endDate = today();
    }

    // 普通用户只看到「与自己订单运单号匹配」的运费记录；管理员看全部
    $freightScopeUserId = is_admin() ? null : (int) $user['id'];

    $stats = freight_stats($startDate, $endDate, $trackNo, $freightScopeUserId);
    $logs = list_freight_logs($startDate, $endDate, $trackNo, 200, $freightScopeUserId);

    // 快捷时间段：本月 / 上月
    $freightThisMonthStart = date('Y-m-01');
    $freightThisMonthEnd = date('Y-m-t');
    $freightLastMonthStart = date('Y-m-01', strtotime('first day of last month'));
    $freightLastMonthEnd = date('Y-m-t', strtotime('first day of last month'));

    render_header('运费报表', $user);
    ?>
    <div class="panel-card">
        <h2 class="panel-title" style="margin-bottom: 12px;">📊 运费报表</h2>

        <form method="get" action="/" class="freight-filter-form">
            <input type="hidden" name="route" value="freight-report">
            <label class="freight-filter-field">
                <span>开始日期</span>
                <input type="date" name="start_date" class="form-control" value="<?= h($startDate) ?>">
            </label>
            <label class="freight-filter-field">
                <span>结束日期</span>
                <input type="date" name="end_date" class="form-control" value="<?= h($endDate) ?>">
            </label>
            <label class="freight-filter-field">
                <span>运单号</span>
                <input type="text" name="track_no" class="form-control" value="<?= h($trackNo) ?>" placeholder="模糊匹配">
            </label>
            <button class="btn-primary" type="submit">查询</button>
            <a class="tool-btn" href="/?route=freight-report&start_date=<?= h($freightThisMonthStart) ?>&end_date=<?= h($freightThisMonthEnd) ?>">本月</a>
            <a class="tool-btn" href="/?route=freight-report&start_date=<?= h($freightLastMonthStart) ?>&end_date=<?= h($freightLastMonthEnd) ?>">上月</a>
        </form>

        <div class="freight-stats-row">
            <div class="freight-stat">
                <span>总单量</span>
                <strong><?= (int) $stats['count'] ?></strong>
            </div>
            <div class="freight-stat">
                <span>总运费</span>
                <strong>¥<?= number_format($stats['fee'], 2) ?></strong>
            </div>
        </div>

        <div class="freight-table-wrap">
            <table class="data-table freight-table">
                <thead>
                <tr>
                    <th>运单号</th>
                    <th>物流商</th>
                    <th>运费</th>
                    <th>录入时间</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$logs): ?>
                    <tr><td colspan="4" style="text-align: center; color: var(--text-subtle); padding: 24px;">该条件下暂无运费记录</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= h($log['track_no']) ?></td>
                            <td><?= h($log['carrier'] ?: '未知') ?></td>
                            <td>¥<?= number_format((float) $log['fee'], 2) ?></td>
                            <td><?= h(date('Y-m-d H:i', strtotime((string) $log['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="freight-table-note">
            最多显示最近 200 条；合计按当前筛选条件统计。
            <?php if ($freightScopeUserId !== null): ?>仅显示与你订单（运单号匹配）关联的运费记录。<?php endif; ?>
        </div>
    </div>

    <?php if (is_admin()): ?>
        <div class="panel-card">
            <h3 class="panel-title" style="font-size: 15px;">📥 批量导入（CSV）</h3>
            <form method="post" action="/?route=freight-import" enctype="multipart/form-data">
                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                <div class="form-group">
                    <label>CSV 文件（第一行表头，列顺序：运单号, 运费, 录入时间）</label>
                    <input type="file" name="csv" accept=".csv,text/csv" class="form-control" required>
                    <div class="form-hint">运单号重复的行会自动跳过；物流商按运单号自动识别。</div>
                </div>
                <button class="btn-primary" type="submit">开始导入</button>
            </form>
        </div>
    <?php endif; ?>
    <?php
    render_footer();
    exit;
}

// 运费 CSV 导入
if ($route === 'freight-import' && is_post_request()) {
    require_admin();
    verify_csrf();

    $file = $_FILES['csv'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        flash('error', '请选择要导入的 CSV 文件');
        redirect('/?route=freight-report');
    }

    $handle = fopen($file['tmp_name'], 'r');
    if ($handle === false) {
        flash('error', '无法读取上传的文件');
        redirect('/?route=freight-report');
    }

    $total = 0;
    $success = 0;
    $skipped = 0;
    $failed = 0;
    $isHeader = true;

    while (($data = fgetcsv($handle)) !== false) {
        if ($isHeader) {
            $isHeader = false;
            continue;
        }
        $total++;

        if (!is_array($data) || count($data) < 2) {
            $failed++;
            continue;
        }

        $trackNo = trim((string) $data[0]);
        if ($trackNo !== '') {
            $encoding = mb_detect_encoding($trackNo, ['UTF-8', 'GBK', 'GB2312'], true);
            if ($encoding && $encoding !== 'UTF-8') {
                $trackNo = mb_convert_encoding($trackNo, 'UTF-8', $encoding);
            }
        }

        $fee = (float) ($data[1] ?? 0);
        $createdAt = isset($data[2]) ? trim((string) $data[2]) : '';
        $timestamp = $createdAt !== '' ? strtotime($createdAt) : false;
        $createdAt = $timestamp ? date('Y-m-d H:i:s', $timestamp) : now();

        if ($trackNo === '') {
            $failed++;
            continue;
        }

        $result = create_freight_log($trackNo, $fee, $createdAt);
        if ($result['status'] === 'ok') {
            $success++;
        } elseif ($result['status'] === 'duplicate') {
            $skipped++;
        } else {
            $failed++;
        }
    }

    fclose($handle);

    flash('success', "导入完成：共 {$total} 行，成功 {$success} 条，重复跳过 {$skipped} 条，失败 {$failed} 条");
    redirect('/?route=freight-report');
}

// ==================== 旧路由兼容重定向 ====================
if ($route === 'tags') {
    redirect('/?route=settings&tab=tags');
}
if ($route === 'users') {
    redirect('/?route=settings&tab=users');
}
if ($route === 'webhooks') {
    redirect('/?route=settings&tab=webhooks');
}

// ==================== 系统与个人设置中心 (Memos Settings) ====================
if ($route === 'settings') {
    $currentTab = (string) ($_GET['tab'] ?? (is_admin() ? 'tags' : 'profile'));
    if (!is_admin() && in_array($currentTab, ['tags', 'users', 'webhooks', 'manufacturers'], true)) {
        $currentTab = 'profile';
    }

    render_header('设置中心', $user);
    ?>
    <div class="panel-card" style="padding-bottom: 8px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h2 style="font-size: 18px; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <span>⚙️ 系统设置</span>
            </h2>
        </div>

        <nav class="settings-tab-nav">
            <?php if (is_admin()): ?>
                <a href="/?route=settings&tab=tags" class="settings-tab-link <?= $currentTab === 'tags' ? 'active' : '' ?>">
                    🏷️ 标签管理
                </a>
                <a href="/?route=settings&tab=manufacturers" class="settings-tab-link <?= $currentTab === 'manufacturers' ? 'active' : '' ?>">
                    🏭 厂家管理
                </a>
                <a href="/?route=settings&tab=users" class="settings-tab-link <?= $currentTab === 'users' ? 'active' : '' ?>">
                    👥 用户管理
                </a>
                <a href="/?route=settings&tab=webhooks" class="settings-tab-link <?= $currentTab === 'webhooks' ? 'active' : '' ?>">
                    ⚡ Webhook
                </a>
            <?php endif; ?>
            <a href="/?route=settings&tab=profile" class="settings-tab-link <?= $currentTab === 'profile' ? 'active' : '' ?>">
                👤 账户与个人设置
            </a>
        </nav>
    </div>

    <?php if ($currentTab === 'tags' && is_admin()): ?>
        <?php $tags = list_tags(false); ?>
        <div style="display: grid; grid-template-columns: 1fr 1.6fr; gap: 20px;">
            <div class="panel-card">
                <h3 class="panel-title">➕ 新增标签</h3>
                <form method="post" action="/?route=tag-save">
                    <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                    <div class="form-group">
                        <label>标签名称</label>
                        <input type="text" name="name" class="form-control" placeholder="如：仓库、工厂、加急" required>
                    </div>
                    <div class="form-group">
                        <label>标签颜色</label>
                        <input type="color" name="color" value="#2563eb" style="height: 38px; width: 100%; border: 1px solid var(--border-color); border-radius: var(--radius-sm); cursor: pointer;">
                    </div>
                    <div class="form-group">
                        <label>显示排序 (越小越靠前)</label>
                        <input type="number" name="sort_order" class="form-control" value="0">
                    </div>
                    <button class="btn-primary" type="submit" style="margin-top: 10px; width: 100%;">创建标签</button>
                </form>
            </div>

            <div class="panel-card">
                <h3 class="panel-title">🏷️ 现有标签</h3>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <?php foreach ($tags as $tag): ?>
                        <form method="post" action="/?route=tag-save" style="display: flex; align-items: center; gap: 10px; background: #f8fafc; padding: 8px 12px; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                            <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $tag['id'] ?>">
                            <input type="text" name="name" class="form-control" value="<?= h($tag['name']) ?>" required style="flex: 1;">
                            <input type="color" name="color" value="<?= h($tag['color']) ?>" style="width: 42px; height: 34px; border: 1px solid var(--border-color); border-radius: 4px; cursor: pointer;">
                            <input type="number" name="sort_order" class="form-control" value="<?= (int) $tag['sort_order'] ?>" style="width: 70px;" title="排序">
                            <label style="font-size: 12px; display: flex; align-items: center; gap: 4px; white-space: nowrap; cursor: pointer;">
                                <input type="checkbox" name="is_active" value="1" <?= (int) $tag['is_active'] === 1 ? 'checked' : '' ?>> 启用
                            </label>
                            <button class="btn-primary" type="submit" style="font-size: 12px; padding: 6px 12px;">保存</button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    <?php elseif ($currentTab === 'manufacturers' && is_admin()): ?>
        <?php $manufacturers = list_manufacturers(false); ?>
        <div style="display: grid; grid-template-columns: 1fr 1.6fr; gap: 20px;">
            <div class="panel-card">
                <h3 class="panel-title">➕ 新增厂家</h3>
                <form method="post" action="/?route=manufacturer-save">
                    <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                    <div class="form-group">
                        <label>厂家名称</label>
                        <input type="text" name="name" class="form-control" placeholder="如：深圳华强厂、东莞模具厂" required>
                    </div>
                    <div class="form-group">
                        <label>显示排序 (越小越靠前)</label>
                        <input type="number" name="sort_order" class="form-control" value="0">
                    </div>
                    <button class="btn-primary" type="submit" style="margin-top: 10px; width: 100%;">创建厂家</button>
                </form>
            </div>

            <div class="panel-card">
                <h3 class="panel-title">🏭 现有厂家</h3>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <?php if (!$manufacturers): ?>
                        <div style="text-align: center; color: var(--text-subtle); padding: 12px; font-size: 13px;">暂无厂家，请先添加</div>
                    <?php else: ?>
                        <?php foreach ($manufacturers as $manufacturer): ?>
                            <form method="post" action="/?route=manufacturer-save" style="display: flex; align-items: center; gap: 10px; background: #f8fafc; padding: 8px 12px; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                                <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="id" value="<?= (int) $manufacturer['id'] ?>">
                                <input type="text" name="name" class="form-control" value="<?= h($manufacturer['name']) ?>" required style="flex: 1;">
                                <input type="number" name="sort_order" class="form-control" value="<?= (int) $manufacturer['sort_order'] ?>" style="width: 70px;" title="排序">
                                <label style="font-size: 12px; display: flex; align-items: center; gap: 4px; white-space: nowrap; cursor: pointer;">
                                    <input type="checkbox" name="is_active" value="1" <?= (int) $manufacturer['is_active'] === 1 ? 'checked' : '' ?>> 启用
                                </label>
                                <button class="btn-primary" type="submit" style="font-size: 12px; padding: 6px 12px;">保存</button>
                            </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($currentTab === 'users' && is_admin()): ?>
        <?php $users = list_users(); ?>
        <div>
            <div class="panel-card">
                <h3 class="panel-title">➕ 新增用户</h3>
                <form method="post" action="/?route=user-save" class="user-create-form">
                    <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                    <div class="form-group">
                        <label>用户名（登录账号）</label>
                        <input type="text" name="username" class="form-control" placeholder="如：zhangwei" required>
                    </div>
                    <div class="form-group">
                        <label>显示姓名</label>
                        <input type="text" name="display_name" class="form-control" placeholder="如：张伟" required>
                    </div>
                    <div class="form-group">
                        <label>初始密码</label>
                        <input type="password" name="password" class="form-control" placeholder="创建后可由用户自行修改" required>
                    </div>
                    <div class="form-group">
                        <label>角色权限</label>
                        <select name="role" class="form-control">
                            <option value="user">普通用户（订货员）</option>
                            <option value="admin">系统管理员</option>
                        </select>
                        <div class="form-hint">管理员可管理标签、用户与 Webhook；普通用户仅能维护自己的记录</div>
                    </div>
                    <div class="form-actions">
                        <span class="form-hint">创建后可在下方用户列表更改角色</span>
                        <button class="btn-primary" type="submit">创建用户</button>
                    </div>
                </form>
            </div>

            <div class="panel-card">
                <h3 class="panel-title">👥 用户列表</h3>
                <table class="data-table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>用户名</th>
                        <th>显示名</th>
                        <th>角色</th>
                        <th>注册时间</th>
                        <th>更改角色</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $item): ?>
                        <tr>
                            <td><?= (int) $item['id'] ?></td>
                            <td><strong><?= h($item['username']) ?></strong></td>
                            <td><?= h($item['display_name']) ?></td>
                            <td>
                                <span class="tag-pill" style="background: <?= $item['role'] === 'admin' ? '#fef3c7; color: #92400e;' : '#e0e7ff; color: #3730a3;' ?>">
                                    <?= $item['role'] === 'admin' ? '管理员' : '普通用户' ?>
                                </span>
                            </td>
                            <td><?= h(date('Y-m-d', strtotime($item['created_at']))) ?></td>
                            <td>
                                <form method="post" action="/?route=user-role" style="display: flex; align-items: center; gap: 6px; margin: 0;">
                                    <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                    <input type="hidden" name="user_id" value="<?= (int) $item['id'] ?>">
                                    <select name="role" class="form-control" style="padding: 4px 8px; font-size: 12px; width: auto;">
                                        <option value="user" <?= $item['role'] === 'user' ? 'selected' : '' ?>>普通用户</option>
                                        <option value="admin" <?= $item['role'] === 'admin' ? 'selected' : '' ?>>管理员</option>
                                    </select>
                                    <button class="btn-primary" type="submit" style="padding: 4px 10px; font-size: 12px; white-space: nowrap;">保存</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($currentTab === 'webhooks' && is_admin()): ?>
        <?php
        $webhooks = list_webhooks();
        $logs = list_recent_webhook_logs();
        ?>
        <div style="display: grid; grid-template-columns: 1fr 1.6fr; gap: 20px;">
            <div class="panel-card">
                <h3 class="panel-title">➕ 添加 Webhook 订阅</h3>
                <form method="post" action="/?route=webhook-save">
                    <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                    <div class="form-group">
                        <label>订阅名称</label>
                        <input type="text" name="name" class="form-control" placeholder="如：企业微信群机器人 / 钉钉通知" required>
                    </div>
                    <div class="form-group">
                        <label>推送目标 URL</label>
                        <input type="url" name="target_url" class="form-control" placeholder="https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=xxxx" required>
                        <div style="font-size: 12px; color: var(--text-subtle); margin-top: 3px;">支持直接粘贴企业微信、飞书、钉钉机器人或自建服务带参数的完整 URL</div>
                    </div>
                    <button class="btn-primary" type="submit" style="margin-top: 10px; width: 100%;">添加订阅</button>
                </form>
            </div>

            <div class="panel-card">
                <h3 class="panel-title">⚡ 订阅列表</h3>
                <?php if (!$webhooks): ?>
                    <div class="empty-placeholder">暂未配置 Webhook</div>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($webhooks as $hook): ?>
                            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                                <div style="flex: 1; min-width: 0;">
                                    <div style="font-weight: 600;"><?= h($hook['name']) ?></div>
                                    <div style="font-size: 12px; color: var(--text-subtle); margin-top: 2px; word-break: break-all;"><?= h($hook['target_url']) ?></div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                                    <form method="post" action="/?route=webhook-toggle" style="display: inline;">
                                        <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $hook['id'] ?>">
                                        <button class="tool-btn" type="submit" style="color: <?= (int) $hook['is_active'] === 1 ? 'var(--success)' : 'var(--text-subtle)' ?>;">
                                            <?= (int) $hook['is_active'] === 1 ? '● 运行中' : '○ 已停用' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/?route=webhook-delete" style="display: inline;" onsubmit="return confirm('确定要删除该 Webhook 订阅吗？');">
                                        <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $hook['id'] ?>">
                                        <button class="tool-btn" type="submit" style="color: var(--danger);" title="删除">🗑️</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel-card" style="margin-top: 20px;">
            <h3 class="panel-title">📜 最近推送日志</h3>
            <table class="data-table">
                <thead>
                <tr>
                    <th>时间</th>
                    <th>订阅名称</th>
                    <th>事件</th>
                    <th>结果</th>
                    <th>HTTP状态</th>
                    <th>错误详情</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$logs): ?>
                    <tr><td colspan="6" style="text-align: center; color: var(--text-subtle);">暂无日志</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= h(date('m-d H:i:s', strtotime($log['created_at']))) ?></td>
                            <td><?= h($log['webhook_name'] ?? '未知') ?></td>
                            <td><code><?= h($log['event_type']) ?></code></td>
                            <td>
                                <span class="tag-pill" style="background: <?= (int) $log['is_success'] === 1 ? '#dcfce7; color: #15803d;' : '#fee2e2; color: #b91c1c;' ?>">
                                    <?= (int) $log['is_success'] === 1 ? '成功' : '失败' ?>
                                </span>
                            </td>
                            <td><?= h((string) $log['response_status']) ?></td>
                            <td><small><?= h((string) $log['error_message']) ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($currentTab === 'profile'): ?>
        <div class="panel-card">
            <h3 class="panel-title">👤 个人资料与安全</h3>
            <div style="display: grid; grid-template-columns: 220px 1fr; gap: 32px; align-items: start; margin-top: 16px;">
                <!-- 左侧账号概览卡片 -->
                <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 24px 16px; text-align: center;">
                    <div class="user-avatar" style="width: 64px; height: 64px; font-size: 26px; margin: 0 auto 12px;">
                        <?= mb_substr($user['display_name'], 0, 1, 'UTF-8') ?>
                    </div>
                    <div style="font-size: 16px; font-weight: 600; color: var(--text-main);"><?= h($user['display_name']) ?></div>
                    <div style="font-size: 13px; color: var(--text-muted); margin-top: 2px;">@<?= h($user['username']) ?></div>
                    <div style="margin-top: 12px;">
                        <span class="tag-pill" style="background: <?= $user['role'] === 'admin' ? '#fef3c7; color: #92400e;' : '#e0e7ff; color: #3730a3;' ?>">
                            <?= $user['role'] === 'admin' ? '系统管理员' : '订货员' ?>
                        </span>
                    </div>
                    <div style="font-size: 12px; color: var(--text-subtle); margin-top: 16px; border-top: 1px solid var(--border-subtle); padding-top: 12px;">
                        创建时间：<?= h(date('Y-m-d', strtotime($user['created_at']))) ?>
                    </div>
                </div>

                <!-- 右侧表单 -->
                <form method="post" action="/?route=profile-save">
                    <input type="hidden" name="_token" value="<?= h(csrf_token()) ?>">
                    <div class="form-group">
                        <label>登录账号 (不可变更)</label>
                        <input type="text" class="form-control" value="<?= h($user['username']) ?>" disabled style="background: #f1f5f9; color: var(--text-muted);">
                    </div>
                    <div class="form-group">
                        <label>显示姓名</label>
                        <input type="text" name="display_name" class="form-control" value="<?= h($user['display_name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>修改密码 (留空则保持原密码不变)</label>
                        <input type="password" name="password" class="form-control" placeholder="输入新的登录密码">
                    </div>
                    <div style="margin-top: 16px;">
                        <button class="btn-primary" type="submit" style="padding: 8px 24px;">保存个人信息</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php
    render_footer();
    exit;
}

flash('error', '页面不存在');
redirect('/?route=posts');
