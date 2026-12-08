<?php

namespace App\Modules\Settings\Services;

/**
 * 装修模板库：平台预置的多套页面模板，学校/代理可直接套用为独立页面方案。
 *
 * 模板只提供初始页面内容（区块与默认文案），套用后会生成普通页面方案，
 * 各学校可以继续自由修改，不会影响其他学校。
 */
class PageTemplateLibrary
{
    private const PAGE_LABELS = [
        'home' => '首页',
        'community' => '圈子',
        'discover' => '发现',
        'message' => '消息',
        'mall' => '商城',
        'account' => '我的',
    ];

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return array_values(self::templates());
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return self::templates()[$id] ?? null;
    }

    public function pageLabel(string $pageKey): string
    {
        return self::PAGE_LABELS[$pageKey] ?? $pageKey;
    }

    /** @return array<int, array{key:string,label:string}> */
    public function pageTypes(): array
    {
        return collect(self::PAGE_LABELS)
            ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])
            ->values()
            ->all();
    }

    /** @return array<string, array<string, mixed>> */
    private static function templates(): array
    {
        return [
            'home-campus-fresh' => [
                'id' => 'home-campus-fresh',
                'name' => '校园清新首页',
                'description' => '清新绿色主视觉，适合新学期、校园生活类学校首页。',
                'page_key' => 'home',
                'tags' => ['校园', '清新', '综合'],
                'accent' => '#0BBF63',
                'page' => [
                    'name' => '校园清新首页',
                    'title' => '校园生活，从这里开始',
                    'description' => '任务、商城与社区一站直达',
                    'cover_url' => '',
                    'background_color' => '#F6FBF8',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('fresh-banner', 'banner', [
                            'items' => [[
                                'image_url' => '', 'title' => '新学期，一起完成小目标', 'subtitle' => '做任务赚积分，兑换校园好物',
                                'button_text' => '去看看', 'link_type' => 'tasks', 'link_value' => '',
                            ]],
                            'autoplay' => true, 'interval_ms' => 4500, 'duration_ms' => 300,
                            'height_rpx' => 300, 'radius_rpx' => 24, 'indicator' => 'dots',
                            'indicator_position' => 'bottom-right', 'show_title' => true,
                            'data_source' => 'manual', 'limit' => 5,
                        ]),
                        self::section('fresh-quick', 'quick_grid', [
                            'columns' => 4, 'icon_shape' => 'rounded', 'icon_size_rpx' => 84,
                            'label_size_rpx' => 24, 'label_color' => '#3C4961', 'row_gap_rpx' => 20,
                            'data_source' => 'manual', 'limit' => 8,
                            'items' => [
                                ['id' => 'entry-task', 'label' => '做任务', 'mark' => '任', 'icon_url' => '', 'link_type' => 'tasks', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-mall', 'label' => '积分商城', 'mark' => '兑', 'icon_url' => '', 'link_type' => 'products', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-community', 'label' => '校园社区', 'mark' => '社', 'icon_url' => '', 'link_type' => 'community', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-second-hand', 'label' => '二手闲置', 'mark' => '二', 'icon_url' => '', 'link_type' => 'second_hand', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                            ],
                        ]),
                        self::section('fresh-notice', 'announcement', [
                            'icon_text' => '公', 'icon_url' => '', 'title' => '校园公告',
                            'content' => '新学期任务已上线，完成即可获得积分奖励。',
                            'link_type' => 'notifications', 'link_value' => '', 'scroll' => true, 'speed' => 3,
                            'title_size_rpx' => 28, 'text_color' => '#8A6A1F', 'icon_size_rpx' => 48, 'show_arrow' => true,
                            'data_source' => 'manual', 'limit' => 3,
                        ]),
                        self::section('fresh-products', 'product_section', [
                            'section_title' => '精选兑换', 'section_subtitle' => '积分、现金自由选择',
                            'cards' => [
                                ['id' => 'points-choice', 'eyebrow' => '积分好物', 'title' => '日常精选', 'price_text' => '积分兑换', 'tone' => 'blue', 'image_url' => '', 'background_url' => '', 'link_type' => 'products'],
                                ['id' => 'life-choice', 'eyebrow' => '限时推荐', 'title' => '生活补给', 'price_text' => '现金 / 积分', 'tone' => 'warm', 'image_url' => '', 'background_url' => '', 'link_type' => 'products'],
                            ],
                        ]),
                        self::section('fresh-tasks', 'task_list', [
                            'title' => '推荐任务', 'subtitle' => '完成后立即到账', 'limit' => 4, 'category' => '',
                        ]),
                    ],
                ],
            ],
            'home-task-market' => [
                'id' => 'home-task-market',
                'name' => '任务集市首页',
                'description' => '以任务大厅为核心，突出任务入口与最新任务。',
                'page_key' => 'home',
                'tags' => ['任务', '高效', '转化'],
                'accent' => '#1268DC',
                'page' => [
                    'name' => '任务集市首页',
                    'title' => '接任务，赚积分',
                    'description' => '校园任务一站接取',
                    'cover_url' => '',
                    'background_color' => '#F5F8FF',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('task-search', 'search_box', [
                            'placeholder' => '搜索任务、商品或帖子', 'link_type' => 'products',
                        ]),
                        self::section('task-quick', 'quick_grid', [
                            'columns' => 4, 'icon_shape' => 'rounded', 'icon_size_rpx' => 84,
                            'label_size_rpx' => 24, 'label_color' => '#3C4961', 'row_gap_rpx' => 20,
                            'data_source' => 'manual', 'limit' => 8,
                            'items' => [
                                ['id' => 'entry-hall', 'label' => '任务大厅', 'mark' => '任', 'icon_url' => '', 'link_type' => 'tasks', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-push', 'label' => '地推中心', 'mark' => '推', 'icon_url' => '', 'link_type' => 'push', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-orders', 'label' => '我的订单', 'mark' => '单', 'icon_url' => '', 'link_type' => 'orders', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-assets', 'label' => '我的资产', 'mark' => '资', 'icon_url' => '', 'link_type' => 'assets', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                            ],
                        ]),
                        self::section('task-list', 'task_list', [
                            'title' => '最新任务', 'subtitle' => '先到先得，完成即得', 'limit' => 6, 'category' => '',
                        ]),
                        self::section('task-divider', 'divider', [
                            'line_style' => 'dashed', 'color' => '#E7EBF2',
                        ]),
                        self::section('task-products', 'product_grid', [
                            'title' => '积分好物', 'subtitle' => '', 'limit' => 4, 'category_id' => '',
                            'price_mode' => 'default', 'columns' => 2, 'show_price' => true,
                            'show_subtitle' => true, 'show_category' => false,
                        ]),
                    ],
                ],
            ],
            'home-minimal' => [
                'id' => 'home-minimal',
                'name' => '极简首页',
                'description' => '区块精简，突出主视觉与少量精选内容，适合快速上线。',
                'page_key' => 'home',
                'tags' => ['极简', '快速上线'],
                'accent' => '#7C5CFC',
                'page' => [
                    'name' => '极简首页',
                    'title' => '简单一点，也很好',
                    'description' => '',
                    'cover_url' => '',
                    'background_color' => '#FAFAFC',
                    'background_url' => '',
                    'style_version' => 'v1',
                    'sections' => [
                        self::section('minimal-title', 'page_title', [
                            'title' => '今日校园', 'subtitle' => '精选任务与好物', 'align' => 'left',
                        ]),
                        self::section('minimal-banner', 'banner', [
                            'items' => [[
                                'image_url' => '', 'title' => '精选内容', 'subtitle' => '每天都有新发现',
                                'button_text' => '查看', 'link_type' => 'tasks', 'link_value' => '',
                            ]],
                            'autoplay' => false, 'interval_ms' => 4500, 'duration_ms' => 300,
                            'height_rpx' => 240, 'radius_rpx' => 20, 'indicator' => 'none',
                            'indicator_position' => 'bottom-right', 'show_title' => true,
                            'data_source' => 'manual', 'limit' => 3,
                        ]),
                        self::section('minimal-products', 'product_grid', [
                            'title' => '精选好物', 'subtitle' => '', 'limit' => 4, 'category_id' => '',
                            'price_mode' => 'default', 'columns' => 2, 'show_price' => true,
                            'show_subtitle' => false, 'show_category' => false,
                        ]),
                        self::section('minimal-posts', 'post_list', [
                            'title' => '校园动态', 'subtitle' => '', 'limit' => 3, 'category_code' => '',
                            'layout' => 'card', 'show_avatar' => true, 'show_excerpt' => false, 'show_stats' => true,
                        ]),
                    ],
                ],
            ],
            'home-bluefox-campus' => [
                'id' => 'home-bluefox-campus',
                'name' => '蓝狐校圈首页',
                'description' => '蓝狐吉祥物 + 校园背景 + 3D 标题 + 四宫格服务卡片，按设计稿还原的校园综合首页。',
                'page_key' => 'home',
                'tags' => ['校园', '蓝狐', '主视觉', '服务菜单'],
                'accent' => '#1E5AFF',
                'page' => [
                    'name' => '蓝狐校圈首页',
                    'title' => '',
                    'description' => '任务、商城、社区与校园服务一站直达',
                    'cover_url' => '/static/decoration/bg-campus.jpg',
                    'background_color' => '',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('bluefox-hero', 'campus_hero', [
                            'background_url' => '/static/decoration/bg-campus.jpg',
                            'mascot_url' => '/static/decoration/bluefox-full.jpg',
                            'brand_text' => '校圈',
                            'location_text' => '江西工程学院',
                            'title' => '校圈',
                            'subtitle' => '校园生活 · 轻松搞定',
                            'tagline' => '智慧校园新体验',
                            'hotline_time' => '12:09',
                            'hotline_label' => '校园热线',
                            'show_brand' => true,
                            'show_hotline' => true,
                            'show_tagline' => true,
                            'height_rpx' => 1180,
                            'items' => [
                                ['id' => 'svc-task', 'label' => '实习兼职', 'subtitle' => '日结 · 就近接单', 'mark' => '任', 'tone' => 'blue', 'icon_url' => '/static/decoration/icon-task.jpg', 'link_type' => 'tasks', 'link_value' => '', 'enabled' => true],
                                ['id' => 'svc-shop', 'label' => '零食小店', 'subtitle' => '校内 30 分钟达', 'mark' => '店', 'tone' => 'green', 'icon_url' => '/static/decoration/icon-shop.jpg', 'link_type' => 'products', 'link_value' => '', 'enabled' => true],
                                ['id' => 'svc-circle', 'label' => '圈子动态', 'subtitle' => '148 位圈友在线', 'mark' => '圈', 'tone' => 'purple', 'icon_url' => '/static/decoration/bluefox-face.jpg', 'link_type' => 'community', 'link_value' => '', 'enabled' => true],
                                ['id' => 'svc-delivery', 'label' => '校园外卖', 'subtitle' => '满 20 减 5', 'mark' => '外', 'tone' => 'yellow', 'icon_url' => '/static/decoration/icon-runner.jpg', 'link_type' => 'products', 'link_value' => '', 'enabled' => true],
                            ],
                        ]),
                        self::section('bluefox-quick', 'quick_grid', [
                            'columns' => 4, 'icon_shape' => 'rounded', 'icon_size_rpx' => 84,
                            'label_size_rpx' => 24, 'label_color' => '#1B3A6B', 'row_gap_rpx' => 20,
                            'data_source' => 'manual', 'limit' => 8,
                            'items' => [
                                ['id' => 'entry-task', 'label' => '做任务', 'mark' => '任', 'icon_url' => '/static/decoration/icon-task.jpg', 'link_type' => 'tasks', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-mall', 'label' => '积分商城', 'mark' => '兑', 'icon_url' => '/static/decoration/icon-shop.jpg', 'link_type' => 'products', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-community', 'label' => '圈子动态', 'mark' => '圈', 'icon_url' => '/static/decoration/bluefox-face.jpg', 'link_type' => 'community', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-second-hand', 'label' => '二手闲置', 'mark' => '二', 'icon_url' => '/static/decoration/product-bag.jpg', 'link_type' => 'second_hand', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-express', 'label' => '快递代取', 'mark' => '取', 'icon_url' => '/static/decoration/icon-runner.jpg', 'link_type' => 'express_pickup', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-material', 'label' => '资料共享', 'mark' => '资', 'icon_url' => '/static/decoration/icon-market.jpg', 'link_type' => 'material', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-orders', 'label' => '我的订单', 'mark' => '单', 'icon_url' => '', 'link_type' => 'orders', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                                ['id' => 'entry-assets', 'label' => '我的资产', 'mark' => '产', 'icon_url' => '', 'link_type' => 'assets', 'enabled' => true, 'badge_type' => 'none', 'badge_text' => '', 'badge_image' => ''],
                            ],
                        ]),
                        self::section('bluefox-ecom', 'product_section', [
                            'section_title' => '校园电商', 'section_subtitle' => '30 分钟达 · 校内好物',
                            'cards' => [
                                ['id' => 'ecom-tea', 'eyebrow' => '零食饮料', 'title' => '一杯奶茶', 'price_text' => '¥6.9 起', 'tone' => 'blue', 'image_url' => '/static/decoration/product-tea.jpg', 'background_url' => '', 'link_type' => 'products'],
                                ['id' => 'ecom-bag', 'eyebrow' => '校园文创', 'title' => '帆布好物', 'price_text' => '¥29.9', 'tone' => 'green', 'image_url' => '/static/decoration/product-bag.jpg', 'background_url' => '', 'link_type' => 'products'],
                                ['id' => 'ecom-noodle', 'eyebrow' => '食堂好物', 'title' => '热汤面', 'price_text' => '¥12 起', 'tone' => 'warm', 'image_url' => '/static/decoration/photo-noodle.jpg', 'background_url' => '', 'link_type' => 'products'],
                                ['id' => 'ecom-market', 'eyebrow' => '市集代购', 'title' => '校园市集', 'price_text' => '¥15.8', 'tone' => 'orange', 'image_url' => '/static/decoration/photo-market.jpg', 'background_url' => '', 'link_type' => 'products'],
                            ],
                        ]),
                        self::section('bluefox-tasks', 'task_list', [
                            'title' => '校园任务', 'subtitle' => '完成后立即到账', 'limit' => 4, 'category' => '',
                        ]),
                    ],
                ],
            ],
            'community-bluefox' => [
                'id' => 'community-bluefox',
                'name' => '蓝狐圈子',
                'description' => '蓝狐校园头部 + 话题筛选条，下方接真实校园帖子流。',
                'page_key' => 'community',
                'tags' => ['圈子', '蓝狐', '社区'],
                'accent' => '#1E5AFF',
                'page' => [
                    'name' => '蓝狐圈子',
                    'title' => '',
                    'description' => '发现有趣的同学与校园新鲜事',
                    'cover_url' => '/static/decoration/bg-campus.jpg',
                    'background_color' => '',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('bluefox-cm-hero', 'campus_page_hero', [
                            'background_url' => '/static/decoration/bg-campus.jpg',
                            'brand_text' => '校圈',
                            'location_text' => '江西工程学院',
                            'title' => '校园圈',
                            'ribbon' => '发现有趣的同学与校园新鲜事',
                            'show_brand' => true,
                            'show_search' => true,
                            'show_bell' => true,
                            'search_placeholder' => '搜索帖子、同学或话题',
                            'height_rpx' => 460,
                        ]),
                    ],
                ],
            ],
            'discover-bluefox' => [
                'id' => 'discover-bluefox',
                'name' => '蓝狐发现',
                'description' => '蓝狐校园头部 + 校圈墙 + 校园玩法宫格 + 热门话题。',
                'page_key' => 'discover',
                'tags' => ['发现', '蓝狐', '校园玩法'],
                'accent' => '#1E5AFF',
                'page' => [
                    'name' => '蓝狐发现',
                    'title' => '',
                    'description' => '发现校园 · 玩转生活',
                    'cover_url' => '/static/decoration/bg-campus.jpg',
                    'background_color' => '',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('bluefox-ds-hero', 'campus_page_hero', [
                            'background_url' => '/static/decoration/bg-campus.jpg',
                            'brand_text' => '校圈',
                            'location_text' => '江西工程学院',
                            'title' => '发现',
                            'ribbon' => '发现校园 · 玩转生活',
                            'show_brand' => true,
                            'show_search' => true,
                            'show_bell' => true,
                            'search_placeholder' => '搜索话题、同学、校园好物',
                            'height_rpx' => 460,
                        ]),
                        self::section('bluefox-ds-wall', 'image_banner', [
                            'image_url' => '/static/decoration/bg-campus.jpg',
                            'link_type' => 'community',
                            'link_value' => '',
                            'height_rpx' => 200,
                        ]),
                        self::section('bluefox-ds-grid', 'category_grid', [
                            'columns' => 3,
                            'tile_size_rpx' => 96,
                            'radius_rpx' => 22,
                            'label_color' => '#2B4E7E',
                            'items' => [
                                ['label' => '二手市集', 'mark' => '市', 'count_text' => '', 'tone' => 'blue', 'icon_url' => '/static/decoration/icon-market.jpg', 'link_type' => 'second_hand', 'link_value' => ''],
                                ['label' => '失物招领', 'mark' => '失', 'count_text' => '', 'tone' => 'green', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '拼车出行', 'mark' => '车', 'count_text' => '', 'tone' => 'yellow', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '组局搭子', 'mark' => '搭', 'count_text' => '', 'tone' => 'violet', 'icon_url' => '/static/decoration/bluefox-face.jpg', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '校园活动', 'mark' => '活', 'count_text' => '', 'tone' => 'pink', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '求助问答', 'mark' => '问', 'count_text' => '', 'tone' => 'blue', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                            ],
                        ]),
                        self::section('bluefox-ds-hot', 'hot_list', [
                            'title' => '热门话题',
                            'subtitle' => '',
                            'more_text' => '更多',
                            'link_type' => 'community',
                            'link_value' => '',
                            'data_source' => 'manual',
                            'limit' => 3,
                            'show_heat' => true,
                            'items' => [
                                ['title' => '#期末周自习好去处#', 'tag_text' => '热', 'tag_tone' => 'red', 'heat_text' => '2.4w', 'link_type' => 'community', 'link_value' => ''],
                                ['title' => '#食堂新窗口测评#', 'tag_text' => '新', 'tag_tone' => 'green', 'heat_text' => '1.8w', 'link_type' => 'community', 'link_value' => ''],
                                ['title' => '#周末去南昌西站拼车#', 'tag_text' => '', 'tag_tone' => 'none', 'heat_text' => '1.2w', 'link_type' => 'community', 'link_value' => ''],
                            ],
                        ]),
                    ],
                ],
            ],
            'message-bluefox' => [
                'id' => 'message-bluefox',
                'name' => '蓝狐消息',
                'description' => '蓝狐校园头部 + 未读提醒 + 消息分类 + 最近会话。',
                'page_key' => 'message',
                'tags' => ['消息', '蓝狐', '通知'],
                'accent' => '#1E5AFF',
                'page' => [
                    'name' => '蓝狐消息',
                    'title' => '',
                    'description' => '校园通知 · 即时触达',
                    'cover_url' => '/static/decoration/bg-campus.jpg',
                    'background_color' => '',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('bluefox-msg-hero', 'campus_page_hero', [
                            'background_url' => '/static/decoration/bg-campus.jpg',
                            'brand_text' => '校圈',
                            'location_text' => '江西工程学院',
                            'title' => '消息',
                            'ribbon' => '校园通知 · 即时触达',
                            'show_brand' => true,
                            'show_search' => false,
                            'show_bell' => false,
                            'search_placeholder' => '',
                            'height_rpx' => 460,
                        ]),
                        self::section('bluefox-msg-unread', 'announcement', [
                            'icon_text' => '信', 'icon_url' => '', 'title' => '未读消息',
                            'content' => '共 1 条未读消息，点击查看全部通知。',
                            'link_type' => 'notifications', 'link_value' => '', 'scroll' => false, 'speed' => 3,
                            'title_size_rpx' => 28, 'text_color' => '#173A6B', 'icon_size_rpx' => 48, 'show_arrow' => true,
                        ]),
                        self::section('bluefox-msg-cats', 'category_grid', [
                            'columns' => 4,
                            'tile_size_rpx' => 92,
                            'radius_rpx' => 22,
                            'label_color' => '#2B4E7E',
                            'items' => [
                                ['label' => '消息', 'mark' => '信', 'count_text' => '', 'tone' => 'blue', 'icon_url' => '', 'link_type' => 'notifications', 'link_value' => ''],
                                ['label' => '通知', 'mark' => '通', 'count_text' => '1', 'tone' => 'green', 'icon_url' => '', 'link_type' => 'notifications', 'link_value' => ''],
                                ['label' => '圈子', 'mark' => '圈', 'count_text' => '', 'tone' => 'violet', 'icon_url' => '/static/decoration/bluefox-face.jpg', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '私信', 'mark' => '私', 'count_text' => '', 'tone' => 'orange', 'icon_url' => '', 'link_type' => 'notifications', 'link_value' => ''],
                            ],
                        ]),
                        self::section('bluefox-msg-list', 'list_nav', [
                            'items' => [
                                ['icon_url' => '', 'title' => '系统通知', 'subtitle' => '你的任务赏金已到账，¥8.00 已存入钱包', 'link_type' => 'notifications', 'link_value' => ''],
                                ['icon_url' => '/static/decoration/bluefox-full.jpg', 'title' => '阿泽', 'subtitle' => '周五拼车还差你一个，16:30 南门见～', 'link_type' => 'community', 'link_value' => ''],
                                ['icon_url' => '/static/decoration/bluefox-face.jpg', 'title' => '校圈小助手', 'subtitle' => '你的动态「图书馆的夕阳」获得 26 个赞', 'link_type' => 'community', 'link_value' => ''],
                                ['icon_url' => '/static/decoration/icon-shop.jpg', 'title' => '校园商城', 'subtitle' => '你的订单已送达西区 6 栋，请及时取件', 'link_type' => 'orders', 'link_value' => ''],
                                ['icon_url' => '/static/decoration/icon-task.jpg', 'title' => '任务助手', 'subtitle' => '有 3 个新任务符合你的标签', 'link_type' => 'tasks', 'link_value' => ''],
                            ],
                        ]),
                    ],
                ],
            ],
            'account-bluefox' => [
                'id' => 'account-bluefox',
                'name' => '蓝狐我的',
                'description' => '蓝狐邀请好友横幅 + 我的服务入口，接在个人中心真实数据下方。',
                'page_key' => 'account',
                'tags' => ['我的', '蓝狐', '邀请'],
                'accent' => '#1E5AFF',
                'page' => [
                    'name' => '蓝狐我的',
                    'title' => '',
                    'description' => '让校园生活更简单',
                    'cover_url' => '/static/decoration/bluefox-face.jpg',
                    'background_color' => '',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('bluefox-acc-invite', 'announcement', [
                            'icon_text' => '邀', 'icon_url' => '', 'title' => '邀请好友',
                            'content' => '好友注册双方都得奖励，一起体验更多精彩。',
                            'link_type' => 'referrals', 'link_value' => '', 'scroll' => false, 'speed' => 3,
                            'title_size_rpx' => 28, 'text_color' => '#173A6B', 'icon_size_rpx' => 48, 'show_arrow' => true,
                        ]),
                        self::section('bluefox-acc-services', 'list_nav', [
                            'items' => [
                                ['icon_url' => '', 'title' => '学生认证', 'subtitle' => '校园身份认证，解锁更多权益', 'link_type' => 'identity', 'link_value' => ''],
                                ['icon_url' => '', 'title' => '收货地址', 'subtitle' => '管理常用收货地址', 'link_type' => 'address', 'link_value' => ''],
                                ['icon_url' => '', 'title' => '我的兼职', 'subtitle' => '查看接单与进行中的任务', 'link_type' => 'tasks', 'link_value' => ''],
                                ['icon_url' => '', 'title' => '我的资产', 'subtitle' => '积分、钱包与优惠券', 'link_type' => 'assets', 'link_value' => ''],
                                ['icon_url' => '', 'title' => '帮助与设置', 'subtitle' => '账号安全、隐私与常见问题', 'link_type' => 'identity', 'link_value' => ''],
                            ],
                        ]),
                    ],
                ],
            ],
            'community-topic' => [
                'id' => 'community-topic',
                'name' => '社区话题版',
                'description' => '今日话题 + 分类宫格 + 校园热榜，适合活跃校园社区。',
                'page_key' => 'community',
                'tags' => ['社区', '话题', '热榜'],
                'accent' => '#08A152',
                'page' => [
                    'name' => '社区话题版',
                    'title' => '校园正在聊',
                    'description' => '发现身边的新鲜事',
                    'cover_url' => '',
                    'background_color' => '#F7FAF8',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('topic-banner', 'today_topic', [
                            'data_source' => 'topic', 'tag_text' => '今日话题',
                            'title' => '#期末周的图书馆，你常坐哪一层？', 'hot_text' => '2.8万人在聊',
                            'subtitle' => '校园日常 · 逛学校', 'cover_url' => '', 'avatars' => [],
                            'overlay_opacity' => 45, 'height_rpx' => 360, 'radius_rpx' => 24,
                            'show_avatars' => true, 'link_type' => 'community', 'link_value' => '',
                        ]),
                        self::section('topic-categories', 'category_grid', [
                            'columns' => 6, 'tile_size_rpx' => 96, 'radius_rpx' => 22, 'label_color' => '#3C4961',
                            'items' => [
                                ['label' => '校园日常', 'mark' => '校', 'count_text' => '1.2k', 'tone' => 'green', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '学习互助', 'mark' => '学', 'count_text' => '862', 'tone' => 'blue', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '二手闲置', 'mark' => '二', 'count_text' => '547', 'tone' => 'orange', 'icon_url' => '', 'link_type' => 'second_hand', 'link_value' => ''],
                                ['label' => '运动健身', 'mark' => '动', 'count_text' => '318', 'tone' => 'violet', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '社团活动', 'mark' => '社', 'count_text' => '208', 'tone' => 'yellow', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                                ['label' => '美食探店', 'mark' => '食', 'count_text' => '184', 'tone' => 'pink', 'icon_url' => '', 'link_type' => 'community', 'link_value' => ''],
                            ],
                        ]),
                        self::section('topic-hot', 'hot_list', [
                            'title' => '校园热榜', 'subtitle' => '', 'more_text' => '完整榜单',
                            'link_type' => 'community', 'link_value' => '', 'data_source' => 'manual',
                            'limit' => 4, 'show_heat' => true,
                            'items' => [
                                ['title' => '南门快递站搬迁，取件改到体育馆', 'tag_text' => '热', 'tag_tone' => 'red', 'heat_text' => '3.1w', 'link_type' => 'community', 'link_value' => ''],
                                ['title' => '高数下册公式一张图，期末救命', 'tag_text' => '新', 'tag_tone' => 'green', 'heat_text' => '2.4w', 'link_type' => 'community', 'link_value' => ''],
                                ['title' => '食堂三楼新窗口，8 块钱吃到撑', 'tag_text' => '', 'tag_tone' => 'none', 'heat_text' => '1.8w', 'link_type' => 'community', 'link_value' => ''],
                                ['title' => '今晚篮球场 7 点，缺两个人', 'tag_text' => '荐', 'tag_tone' => 'purple', 'heat_text' => '9632', 'link_type' => 'community', 'link_value' => ''],
                            ],
                        ]),
                        self::section('topic-posts', 'post_list', [
                            'title' => '最新动态', 'subtitle' => '', 'limit' => 6, 'category_code' => '',
                            'layout' => 'card', 'show_avatar' => true, 'show_excerpt' => false, 'show_stats' => true,
                        ]),
                    ],
                ],
            ],
            'community-simple' => [
                'id' => 'community-simple',
                'name' => '社区简洁版',
                'description' => '搜索 + 帖子流，干净直接，加载更快。',
                'page_key' => 'community',
                'tags' => ['社区', '简洁', '轻量'],
                'accent' => '#F05F22',
                'page' => [
                    'name' => '社区简洁版',
                    'title' => '校园社区',
                    'description' => '看看同学们都在聊什么',
                    'cover_url' => '',
                    'background_color' => '#FFFFFF',
                    'background_url' => '',
                    'style_version' => 'v1',
                    'sections' => [
                        self::section('simple-search', 'search_box', [
                            'placeholder' => '搜索帖子、话题或同学', 'link_type' => 'community',
                        ]),
                        self::section('simple-posts', 'post_list', [
                            'title' => '最新帖子', 'subtitle' => '', 'limit' => 10, 'category_code' => '',
                            'layout' => 'card', 'show_avatar' => true, 'show_excerpt' => true, 'show_stats' => true,
                        ]),
                    ],
                ],
            ],
            'mall-promo' => [
                'id' => 'mall-promo',
                'name' => '商城促销版',
                'description' => '横幅 + 优惠券 + 商品列表，适合开学季、节日促销。',
                'page_key' => 'mall',
                'tags' => ['商城', '促销', '优惠券'],
                'accent' => '#D92D20',
                'page' => [
                    'name' => '商城促销版',
                    'title' => '校园好物，限时优惠',
                    'description' => '积分和现金都能买',
                    'cover_url' => '',
                    'background_color' => '#FFF7F5',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('promo-search', 'search_box', [
                            'placeholder' => '搜索校园好物', 'link_type' => 'products',
                        ]),
                        self::section('promo-banner', 'image_banner', [
                            'image_url' => '', 'link_type' => 'products', 'link_value' => '', 'height_rpx' => 220,
                        ]),
                        self::section('promo-coupon', 'coupon', [
                            'title' => '限时优惠券', 'source' => 'manual', 'limit' => 3,
                            'items' => [
                                ['title' => '新人券', 'value_text' => '¥10', 'condition' => '满 50 元可用', 'button_text' => '立即领取', 'link_type' => 'products'],
                                ['title' => '校园专享', 'value_text' => '¥5', 'condition' => '满 30 元可用', 'button_text' => '立即领取', 'link_type' => 'products'],
                            ],
                        ]),
                        self::section('promo-grid', 'product_grid', [
                            'title' => '热卖商品', 'subtitle' => '限时好价', 'limit' => 8, 'category_id' => '',
                            'price_mode' => 'default', 'columns' => 2, 'show_price' => true,
                            'show_subtitle' => true, 'show_category' => false,
                        ]),
                    ],
                ],
            ],
            'mall-fresh' => [
                'id' => 'mall-fresh',
                'name' => '商城清新版',
                'description' => '分类导航 + 商品列表，适合日常校园商城。',
                'page_key' => 'mall',
                'tags' => ['商城', '清新', '日常'],
                'accent' => '#19C6D1',
                'page' => [
                    'name' => '商城清新版',
                    'title' => '发现校园好物',
                    'description' => '',
                    'cover_url' => '',
                    'background_color' => '#F6FCFD',
                    'background_url' => '',
                    'style_version' => 'v1',
                    'sections' => [
                        self::section('mall-fresh-banner', 'banner', [
                            'items' => [[
                                'image_url' => '', 'title' => '校园精选', 'subtitle' => '积分兑换 / 现金购买',
                                'button_text' => '去逛逛', 'link_type' => 'products', 'link_value' => '',
                            ]],
                            'autoplay' => true, 'interval_ms' => 4500, 'duration_ms' => 300,
                            'height_rpx' => 260, 'radius_rpx' => 20, 'indicator' => 'dots',
                            'indicator_position' => 'bottom-right', 'show_title' => true,
                            'data_source' => 'manual', 'limit' => 3,
                        ]),
                        self::section('mall-fresh-categories', 'category_nav', [
                            'items' => [
                                ['label' => '全部分类', 'category_id' => '', 'link_type' => 'products'],
                                ['label' => '热销', 'category_id' => '', 'link_type' => 'products'],
                                ['label' => '新品', 'category_id' => '', 'link_type' => 'products'],
                            ],
                        ]),
                        self::section('mall-fresh-grid', 'product_grid', [
                            'title' => '全部商品', 'subtitle' => '', 'limit' => 10, 'category_id' => '',
                            'price_mode' => 'default', 'columns' => 2, 'show_price' => true,
                            'show_subtitle' => true, 'show_category' => false,
                        ]),
                    ],
                ],
            ],
            'account-member' => [
                'id' => 'account-member',
                'name' => '会员中心版',
                'description' => '会员卡 + 常用入口 + 资产说明，适合强调会员权益。',
                'page_key' => 'account',
                'tags' => ['我的', '会员', '权益'],
                'accent' => '#C08A2E',
                'page' => [
                    'name' => '会员中心版',
                    'title' => '我的',
                    'description' => '',
                    'cover_url' => '',
                    'background_color' => '#FFFBF2',
                    'background_url' => '',
                    'style_version' => 'v2',
                    'sections' => [
                        self::section('account-member-card', 'member_card', [
                            'title' => '会员中心', 'description' => '开通会员享专属权益',
                            'button_text' => '去开通', 'link_type' => 'none',
                        ]),
                        self::section('account-nav', 'list_nav', [
                            'items' => [
                                ['icon_url' => '', 'title' => '我的任务', 'subtitle' => '查看任务进度与奖励', 'link_type' => 'tasks'],
                                ['icon_url' => '', 'title' => '我的订单', 'subtitle' => '订单、物流与售后', 'link_type' => 'orders'],
                                ['icon_url' => '', 'title' => '我的资产', 'subtitle' => '积分、余额与明细', 'link_type' => 'assets'],
                                ['icon_url' => '', 'title' => '校园社区', 'subtitle' => '发现校园新鲜事', 'link_type' => 'community'],
                            ],
                        ]),
                        self::section('account-trust', 'trust_card', [
                            'title' => '每一笔资产都有记录',
                            'description' => '积分来源、有效期、退款和余额变动清晰可查',
                            'icon_url' => '', 'background_url' => '', 'link_type' => 'assets',
                        ]),
                    ],
                ],
            ],
            'account-simple' => [
                'id' => 'account-simple',
                'name' => '个人中心简洁版',
                'description' => '常用入口 + 引流二维码，适合轻量个人中心。',
                'page_key' => 'account',
                'tags' => ['我的', '简洁', '引流'],
                'accent' => '#1268DC',
                'page' => [
                    'name' => '个人中心简洁版',
                    'title' => '我的',
                    'description' => '',
                    'cover_url' => '',
                    'background_color' => '#F7F9FC',
                    'background_url' => '',
                    'style_version' => 'v1',
                    'sections' => [
                        self::section('account-simple-title', 'page_title', [
                            'title' => '常用功能', 'subtitle' => '一键直达', 'align' => 'left',
                        ]),
                        self::section('account-simple-nav', 'list_nav', [
                            'items' => [
                                ['icon_url' => '', 'title' => '我的订单', 'subtitle' => '订单与售后', 'link_type' => 'orders'],
                                ['icon_url' => '', 'title' => '我的资产', 'subtitle' => '积分与余额', 'link_type' => 'assets'],
                                ['icon_url' => '', 'title' => '消息通知', 'subtitle' => '系统消息与互动提醒', 'link_type' => 'notifications'],
                            ],
                        ]),
                        self::section('account-simple-qr', 'qr_code', [
                            'image_url' => '', 'title' => '扫码加入',
                            'description' => '扫码进入小程序，参与校园任务',
                        ]),
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function section(string $id, string $type, array $props): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'enabled' => true,
            'style' => self::defaultStyle(),
            'props' => $props,
        ];
    }

    /** @return array<string, mixed> */
    private static function defaultStyle(): array
    {
        return [
            'margin' => ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0],
            'padding' => ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0],
            'radius' => 0,
            'corner_radius' => false,
            'radius_corners' => ['top_left' => 0, 'top_right' => 0, 'bottom_left' => 0, 'bottom_right' => 0],
            'opacity' => 100,
            'display_daily_start' => '',
            'display_daily_end' => '',
            'background_type' => 'none',
            'background_color' => '',
            'background_image' => '',
            'background_gradient' => '',
            'border' => false,
            'border_color' => '#E7EBF2',
            'shadow' => false,
            'channels' => ['h5', 'miniapp'],
            'display_start' => '',
            'display_end' => '',
        ];
    }
}
