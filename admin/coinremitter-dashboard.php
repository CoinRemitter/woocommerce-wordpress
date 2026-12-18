<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fetch aggregated CoinRemitter dashboard metrics for the selected date range.
 *
 * @param string $range One of '7d', '30d', 'all'.
 * @return array
 */
function coinremitter_get_dashboard_data($range = '7d')
{
    global $wpdb;

    $orders_table = $wpdb->prefix . 'coinremitter_orders';
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $orders_table));

    $data = array(
        'total'     => 0,
        'paid'      => 0,
        'overpaid'  => 0,
        'pending'   => 0,
        'underpaid' => 0,
        'expired'   => 0,
        'timeline'  => array(),
        'coins'     => array(),
    );

    if ($table_exists !== $orders_table) {
        return $data;
    }

    $now_ts   = time();
    $start_dt = '1970-01-01 00:00:00';

    if ($range === '7d') {
        $start_dt = gmdate('Y-m-d 00:00:00', strtotime('-6 days', $now_ts));
    } elseif ($range === '30d') {
        $start_dt = gmdate('Y-m-d 00:00:00', strtotime('-29 days', $now_ts));
    }

    // Single deduplicated query (latest row per order_id) so we can exclude trashed/deleted WC orders.
    $agg_sql = $wpdb->prepare(
        "SELECT
            o.order_id,
            o.order_status,
            o.crypto_amount,
            o.paid_crypto_amount,
            UPPER(COALESCE(NULLIF(o.coin_symbol, ''), 'UNKNOWN')) AS coin_symbol,
            DATE(o.created_at) AS order_date
        FROM {$orders_table} o
        INNER JOIN (
            SELECT MAX(id) AS max_id
            FROM {$orders_table}
            GROUP BY order_id
        ) latest ON o.id = latest.max_id
        WHERE o.created_at >= %s
        ORDER BY order_date ASC",
        $start_dt
    );

    $rows      = $wpdb->get_results($agg_sql, ARRAY_A);
    $daily_map = array();
    $coin_map  = array();
    $has_wc    = function_exists('wc_get_order');

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $order_id        = intval($row['order_id'] ?? 0);
            $status          = intval($row['order_status'] ?? -1);
            $paid_crypto     = floatval($row['paid_crypto_amount'] ?? 0);
            $req_crypto      = floatval($row['crypto_amount'] ?? 0);
            $is_partial_paid = ($paid_crypto > 0 && $req_crypto > 0 && round($paid_crypto, 8) < round($req_crypto, 8));
            $symbol          = sanitize_text_field($row['coin_symbol'] ?? '');
            $o_date          = isset($row['order_date']) ? $row['order_date'] : '';

            if ($has_wc) {
                $wc_order = wc_get_order($order_id);
                if (!$wc_order || !is_a($wc_order, 'WC_Order') || $wc_order->get_status() === 'trash') {
                    continue;
                }
                if (
                    $status === COINREMITTER_INV_PENDING
                    && !$is_partial_paid
                    && $wc_order->has_status(array('cancelled', 'failed'))
                ) {
                    $status = COINREMITTER_INV_EXPIRED;
                }
            }

            $data['total']++;

            if ($status === COINREMITTER_INV_PAID) {
                $data['paid']++;
            } elseif ($status === COINREMITTER_INV_OVER_PAID) {
                $data['overpaid']++;
            } elseif ($status === COINREMITTER_INV_PENDING) {
                $data['pending']++;
            } elseif ($status === COINREMITTER_INV_UNDER_PAID || ($status === COINREMITTER_INV_EXPIRED && $is_partial_paid)) {
                $data['underpaid']++;
            } elseif ($status === COINREMITTER_INV_EXPIRED) {
                $data['expired']++;
            }

            if (!empty($o_date) && strpos($o_date, '0000') !== 0) {
                $daily_map[$o_date] = ($daily_map[$o_date] ?? 0) + 1;
            }

            if ($symbol !== '') {
                $coin_map[$symbol] = ($coin_map[$symbol] ?? 0) + 1;
            }
        }
    }

    if ($range === '7d' || $range === '30d') {
        $days = ($range === '7d') ? 7 : 30;
        for ($i = $days - 1; $i >= 0; $i--) {
            $ts    = strtotime("-{$i} days", $now_ts);
            $key   = gmdate('Y-m-d', $ts);
            $data['timeline'][] = array(
                'label' => gmdate('M d', $ts),
                'date'  => $key,
                'count' => isset($daily_map[$key]) ? $daily_map[$key] : 0,
            );
        }
    } elseif (!empty($daily_map)) {
        ksort($daily_map);
        $dates     = array_keys($daily_map);
        $first_ts  = strtotime($dates[0]);
        $last_ts   = strtotime(end($dates));
        $span_days = ($first_ts > 0 && $last_ts >= $first_ts) ? (int) floor(($last_ts - $first_ts) / DAY_IN_SECONDS) + 1 : 0;

        if ($span_days > 0 && $span_days <= 31) {
            for ($ts = $first_ts; $ts <= $last_ts; $ts += DAY_IN_SECONDS) {
                $key = gmdate('Y-m-d', $ts);
                $data['timeline'][] = array(
                    'label' => gmdate('M d', $ts),
                    'date'  => $key,
                    'count' => isset($daily_map[$key]) ? $daily_map[$key] : 0,
                );
            }
        } else {
            $monthly_map = array();
            foreach ($daily_map as $d_key => $d_count) {
                $m_key = substr($d_key, 0, 7);
                $monthly_map[$m_key] = ($monthly_map[$m_key] ?? 0) + $d_count;
            }
            foreach ($monthly_map as $m_key => $m_count) {
                $m_ts = strtotime($m_key . '-01');
                $data['timeline'][] = array(
                    'label' => $m_ts ? gmdate('M Y', $m_ts) : $m_key,
                    'date'  => $m_key,
                    'count' => $m_count,
                );
            }
        }
    }

    arsort($coin_map);
    foreach ($coin_map as $symbol => $count) {
        $pct = ($data['total'] > 0) ? (int) round(($count / $data['total']) * 100) : 0;
        $data['coins'][] = array(
            'symbol' => $symbol,
            'count'  => $count,
            'pct'    => $pct,
        );
    }

    return $data;
}

/**
 * Render an inline responsive SVG area/line chart for daily crypto order counts.
 *
 * @param array $timeline List of ['label' => string, 'date' => string, 'count' => int].
 * @param int   $total    Total orders in the selected range (for hover percentage).
 * @return string
 */
function coinremitter_render_orders_line_svg($timeline, $total = 0)
{
    if (empty($timeline)) {
        return '<div class="text-center text-muted py-5">' . esc_html__('No crypto orders found for this period.', 'coinremitter-crypto-payment-gateway') . '</div>';
    }

    // Ensure at least 2 points for a valid horizontal line path when only 1 bucket exists.
    $single_point = (count($timeline) === 1);
    if ($single_point) {
        $only = $timeline[0];
        $timeline = array(
            array('label' => $only['label'], 'date' => $only['date'], 'count' => $only['count']),
            array('label' => $only['label'], 'date' => $only['date'], 'count' => $only['count']),
        );
    }

    $width   = 780;
    $height  = 250;
    $pad_l   = 36;
    $pad_r   = 32;
    $pad_t   = 20;
    $pad_b   = 36;
    $plot_w  = $width - $pad_l - $pad_r;
    $plot_h  = $height - $pad_t - $pad_b;

    $max_val = 0;
    foreach ($timeline as $pt) {
        if ($pt['count'] > $max_val) {
            $max_val = $pt['count'];
        }
    }

    $y_max = max(4, (int) ceil($max_val / 4) * 4);
    $n     = count($timeline);
    $pts   = array();

    foreach ($timeline as $idx => $pt) {
        $x = $pad_l + ($n > 1 ? ($idx / ($n - 1)) * $plot_w : $plot_w / 2);
        $y = $pad_t + $plot_h - (($pt['count'] / $y_max) * $plot_h);
        $pts[] = array(
            'x'     => round($x, 2),
            'y'     => round($y, 2),
            'label' => $pt['label'],
            'count' => $pt['count'],
        );
    }

    // Build smooth path segments using midpoint cubic handles.
    $line_d = 'M ' . $pts[0]['x'] . ' ' . $pts[0]['y'];
    for ($i = 0; $i < $n - 1; $i++) {
        $p0   = $pts[$i];
        $p1   = $pts[$i + 1];
        $midx = round(($p0['x'] + $p1['x']) / 2, 2);
        $line_d .= " C {$midx} {$p0['y']}, {$midx} {$p1['y']}, {$p1['x']} {$p1['y']}";
    }

    $base_y = $pad_t + $plot_h;
    $area_d = $line_d . ' L ' . $pts[$n - 1]['x'] . " {$base_y} L " . $pts[0]['x'] . " {$base_y} Z";

    $svg  = '<svg viewBox="0 0 ' . $width . ' ' . $height . '" class="cr-line-svg" role="img" aria-label="' . esc_attr__('Crypto Order History', 'coinremitter-crypto-payment-gateway') . '">';
    $svg .= '<defs><linearGradient id="crAreaGrad" x1="0" y1="0" x2="0" y2="1">';
    $svg .= '<stop offset="0%" stop-color="#f7931a" stop-opacity="0.35"/>';
    $svg .= '<stop offset="100%" stop-color="#f7931a" stop-opacity="0.02"/>';
    $svg .= '</linearGradient></defs>';

    // Horizontal grid lines (5 ticks: 0, 25%, 50%, 75%, 100%).
    for ($step = 0; $step <= 4; $step++) {
        $val   = (int) round(($y_max / 4) * $step);
        $gy    = round($pad_t + $plot_h - (($step / 4) * $plot_h), 2);
        $dash  = ($step === 0) ? '' : ' stroke-dasharray="3,3"';
        $svg  .= '<line x1="' . $pad_l . '" y1="' . $gy . '" x2="' . ($width - $pad_r) . '" y2="' . $gy . '" stroke="#e5e7eb" stroke-width="1"' . $dash . '/>';
        $svg  .= '<text x="' . ($pad_l - 8) . '" y="' . ($gy + 4) . '" text-anchor="end" font-size="12" fill="#6b7280">' . esc_html($val) . '</text>';
    }

    $svg .= '<path d="' . esc_attr($area_d) . '" fill="url(#crAreaGrad)"/>';
    $svg .= '<path d="' . esc_attr($line_d) . '" fill="none" stroke="#e68416" stroke-width="3" stroke-linecap="round"/>';

    // X-axis labels (thin out when displaying 30 days) and interactive hover dots.
    $label_step = ($n > 10) ? (int) ceil($n / 7) : 1;
    foreach ($pts as $idx => $pt) {
        $show_label = $single_point ? ($idx === 0) : ($idx % $label_step === 0 || $idx === $n - 1);
        if ($show_label) {
            $svg .= '<text x="' . $pt['x'] . '" y="' . ($height - 10) . '" text-anchor="middle" font-size="12" fill="#6b7280">' . esc_html($pt['label']) . '</text>';
        }
        $pct      = ($total > 0) ? round(($pt['count'] / $total) * 100) : 0;
        $tip_text = $pt['label'] . ' — ' . $pt['count'] . ' ' . _n('order', 'orders', $pt['count'], 'coinremitter-crypto-payment-gateway') . ' (' . $pct . '%)';
        $svg .= '<circle cx="' . $pt['x'] . '" cy="' . $pt['y'] . '" r="4.5" fill="#ffffff" stroke="#e68416" stroke-width="2.5"/>';
        $svg .= '<circle cx="' . $pt['x'] . '" cy="' . $pt['y'] . '" r="14" fill="transparent" class="cr-tip-target" style="cursor:pointer;" data-cr-tip="' . esc_attr($tip_text) . '"/>';
    }

    $svg .= '</svg>';
    return $svg;
}

/**
 * Render an inline responsive SVG donut chart + legend for Orders by Coin.
 *
 * @param array $coins List of ['symbol' => string, 'count' => int, 'pct' => int].
 * @param int   $total Total unique orders.
 * @return string
 */
function coinremitter_render_coins_donut_svg($coins, $total)
{
    $brand_colors = array(
        'BTC'       => '#f7931a',
        'ETH'       => '#627eea',
        'USDTTRC20' => '#22a06b',
        'USDTERC20' => '#0d9488',
        'USDCERC20' => '#2775ca',
        'BNB'       => '#f3ba2f',
        'LTC'       => '#8c95a6',
        'BCH'       => '#0ac18e',
        'DOGE'      => '#c2a633',
        'DASH'      => '#008ce7',
        'TRX'       => '#ef0027',
        'ZANO'      => '#6366f1',
        'TCN'       => '#f59e0b',
    );
    $palette = array('#174230', '#4b6cb7');

    $size   = 240;
    $cx     = 120;
    $cy     = 120;
    $r      = 88;
    $stroke = 34;
    $circ   = 2 * M_PI * $r;

    // Precompute display color (brand color first, dynamic palette fallback) & tooltip once per coin.
    $coin_items = array();
    foreach ($coins as $idx => $coin) {
        $sym   = strtoupper($coin['symbol']);
        $color = isset($brand_colors[$sym]) ? $brand_colors[$sym] : $palette[$idx % count($palette)];
        $coin_items[] = array(
            'symbol' => $coin['symbol'],
            'count'  => $coin['count'],
            'pct'    => $coin['pct'],
            'color'  => $color,
            'tip'    => $coin['symbol'] . ' — ' . $coin['count'] . ' ' . _n('order', 'orders', $coin['count'], 'coinremitter-crypto-payment-gateway') . ' (' . $coin['pct'] . '%)',
        );
    }

    $svg  = '<div class="cr-donut-layout">';
    $svg .= '<div class="cr-donut-chart">';
    $svg .= '<svg viewBox="0 0 ' . $size . ' ' . $size . '" class="cr-donut-svg" role="img" aria-label="' . esc_attr__('Orders by Coin', 'coinremitter-crypto-payment-gateway') . '">';

    if ($total <= 0 || empty($coin_items)) {
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="#e5e7eb" stroke-width="' . $stroke . '"/>';
    } else {
        $offset = 0;
        foreach ($coin_items as $item) {
            $fraction = $item['count'] / $total;
            $seg_len  = $fraction * $circ;
            $gap      = (count($coin_items) > 1 && $seg_len > 2) ? 2.5 : 0;
            $draw_len = max(0, $seg_len - $gap);
            $dash_arr = round($draw_len, 2) . ' ' . round($circ, 2);
            $dash_off = round(-$offset, 2);

            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="' . esc_attr($item['color']) . '" stroke-width="' . $stroke . '" stroke-dasharray="' . esc_attr($dash_arr) . '" stroke-dashoffset="' . esc_attr($dash_off) . '" transform="rotate(-90 ' . $cx . ' ' . $cy . ')" class="cr-tip-target" style="cursor:pointer;" data-cr-tip="' . esc_attr($item['tip']) . '"/>';

            $offset += $seg_len;
        }
    }

    $svg .= '<text x="' . $cx . '" y="' . ($cy - 2) . '" text-anchor="middle" font-size="32" font-weight="700" fill="#111827">' . esc_html($total) . '</text>';
    $svg .= '<text x="' . $cx . '" y="' . ($cy + 20) . '" text-anchor="middle" font-size="13" fill="#6b7280">' . esc_html(_n('Order', 'Orders', $total, 'coinremitter-crypto-payment-gateway')) . '</text>';
    $svg .= '</svg>';
    $svg .= '</div>';

    $svg .= '<div class="cr-donut-legend">';
    if (empty($coin_items)) {
        $svg .= '<p class="cr-donut-empty">' . esc_html__('No coin orders yet.', 'coinremitter-crypto-payment-gateway') . '</p>';
    } else {
        $svg .= '<ul class="cr-donut-list">';
        foreach ($coin_items as $item) {
            $svg .= '<li class="cr-donut-item cr-tip-target" data-cr-tip="' . esc_attr($item['tip']) . '">';
            $svg .= '<span class="cr-donut-dot" style="background:' . esc_attr($item['color']) . ';"></span>';
            $svg .= '<span>' . esc_html($item['symbol'] . ' — ' . $item['count'] . ' (' . $item['pct'] . '%)') . '</span>';
            $svg .= '</li>';
        }
        $svg .= '</ul>';
    }
    $svg .= '</div>';
    $svg .= '</div>';

    return $svg;
}

/**
 * Render the CoinRemitter · Dashboard admin page.
 */
function coinremitter_wp_dashboard_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $range = isset($_GET['range']) ? sanitize_key($_GET['range']) : '7d';
    if (!in_array($range, array('7d', '30d', 'all'), true)) {
        $range = '7d';
    }

    $stats        = coinremitter_get_dashboard_data($range);
    $base_url     = admin_url('admin.php?page=coinremitter');
    $wallets_url  = admin_url('admin.php?page=coinremitter-wallets');
    $settings_url = admin_url('admin.php?page=wc-settings&tab=checkout&section=coinremitterpayments');

    $filters = array(
        '7d'  => __('Last 7 Days', 'coinremitter-crypto-payment-gateway'),
        '30d' => __('Last 30 Days', 'coinremitter-crypto-payment-gateway'),
        'all' => __('All Time', 'coinremitter-crypto-payment-gateway'),
    );

    $cards = array(
        array(
            'label' => __('Total Orders', 'coinremitter-crypto-payment-gateway'),
            'value' => $stats['total'],
            'dot'   => '',
        ),
        array(
            'label' => __('Paid', 'coinremitter-crypto-payment-gateway'),
            'value' => $stats['paid'],
            'dot'   => '#00a32a',
        ),
        array(
            'label' => __('Overpaid', 'coinremitter-crypto-payment-gateway'),
            'value' => $stats['overpaid'],
            'dot'   => '#2271b1',
        ),
        array(
            'label' => __('Pending', 'coinremitter-crypto-payment-gateway'),
            'value' => $stats['pending'],
            'dot'   => '#dba617',
        ),
        array(
            'label' => __('Underpaid', 'coinremitter-crypto-payment-gateway'),
            'value' => $stats['underpaid'],
            'dot'   => '#d63638',
        ),
        array(
            'label' => __('Expired / Cancelled', 'coinremitter-crypto-payment-gateway'),
            'value' => $stats['expired'],
            'dot'   => '#8c8f94',
        ),
    );
?>
    <div class="wrap">
        <div class="cr-dash-header">
            <div>
                <h1 class="wp-heading-inline">
                    <?php esc_html_e('CoinRemitter Dashboard', 'coinremitter-crypto-payment-gateway'); ?>
                </h1>
                <p class="description">
                    <?php esc_html_e('Crypto order & coin overview', 'coinremitter-crypto-payment-gateway'); ?>
                </p>
            </div>
            <div>
                <a href="https://coinremitter.com/" target="_blank" rel="noopener noreferrer">
                    <img src="<?php echo esc_url(CR_PLUGIN_PATH . 'images/coinremitter.png'); ?>" alt="<?php esc_attr_e('CoinRemitter', 'coinremitter-crypto-payment-gateway'); ?>" class="cr-dash-logo">
                </a>
            </div>
        </div>
        <hr class="wp-header-end">

        <!-- WordPress Native Filter Bar + Shortcut Buttons -->
        <div class="cr-dash-toolbar">
            <ul class="subsubsub">
                <?php
                $filter_keys = array_keys($filters);
                $last_key    = end($filter_keys);
                foreach ($filters as $key => $label) :
                    $is_active = ($range === $key);
                    $url       = add_query_arg('range', $key, $base_url);
                ?>
                    <li>
                        <a href="<?php echo esc_url($url); ?>"<?php echo $is_active ? ' class="current" aria-current="page"' : ''; ?>>
                            <?php echo esc_html($label); ?>
                        </a><?php echo ($key !== $last_key) ? ' |' : ''; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="cr-dash-actions">
                <a href="<?php echo esc_url($wallets_url); ?>" class="button">
                    <?php esc_html_e('Manage Wallets', 'coinremitter-crypto-payment-gateway'); ?>
                </a>
                <a href="<?php echo esc_url($settings_url); ?>" class="button">
                    <?php esc_html_e('Gateway Settings', 'coinremitter-crypto-payment-gateway'); ?>
                </a>
            </div>
        </div>

        <!-- Row 1: 6 WordPress Postbox Status Cards -->
        <div class="cr-kpi-grid">
            <?php foreach ($cards as $card) : ?>
                <div class="postbox cr-kpi-card">
                    <div class="inside">
                        <div class="cr-kpi-label">
                            <?php if (!empty($card['dot'])) : ?>
                                <span class="cr-kpi-dot" style="background:<?php echo esc_attr($card['dot']); ?>;"></span>
                            <?php endif; ?>
                            <span><?php echo esc_html($card['label']); ?></span>
                        </div>
                        <div class="cr-kpi-value">
                            <?php echo esc_html($card['value']); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Row 2: 2 WordPress Postbox Charts -->
        <div class="cr-charts-grid">
            <div class="postbox cr-chart-card">
                <div class="postbox-header">
                    <h2 class="hndle">
                        <?php esc_html_e('Crypto Order History', 'coinremitter-crypto-payment-gateway'); ?>
                    </h2>
                </div>
                <div class="inside">
                    <?php echo coinremitter_render_orders_line_svg($stats['timeline'], $stats['total']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                    ?>
                </div>
            </div>

            <div class="postbox cr-chart-card">
                <div class="postbox-header">
                    <h2 class="hndle">
                        <?php esc_html_e('Orders by Coin', 'coinremitter-crypto-payment-gateway'); ?>
                    </h2>
                </div>
                <div class="inside">
                    <?php echo coinremitter_render_coins_donut_svg($stats['coins'], $stats['total']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                    ?>
                </div>
            </div>
        </div>
    </div>

    <div id="cr-chart-tooltip"></div>
<?php
}
