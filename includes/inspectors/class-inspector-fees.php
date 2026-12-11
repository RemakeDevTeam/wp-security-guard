<?php
/**
 * WP Security Guard - Fees Inspector (会費・キャンペーンバナー)
 *
 * 集中管理側（WPSM）の「会費・キャンペーン」ページ用。
 * 次の3つを、同梱(共通)トークンでも読める範囲に絞って返す。
 *
 *   plans    … 会費の設定（WP Full Pay のフォームのプラン＝Stripe の価格、BankPay の月額/年額/入会金 等）。
 *              金額・通貨・月/年・プラン名だけ。Stripe の価格ID・会員数・鍵などは返さない。
 *              ページに埋め込まれているフォームかどうか（used）も返す（古いフォームとの区別用）。
 *   pages    … 会員登録ページ（Ultimate Member の登録ページ）と特商法ページのURL。
 *   campaign … キャンペーンバナーのプラグイン（CampaignSP / CampaignQuo）の有効・無効と、
 *              設定「バナーの表示」（block＝表示 / none＝非表示）、プレゼント金額、
 *              ショートコードを置いているページ。
 *   signup   … 会員登録したときに実際に使われる会費を決める設定（★v2.12.0）。
 *              um      … Ultimate Member の登録フォームが付ける会員区分と、区分ごとの「登録後の移動先」
 *                         （そのページに置いてある WP Full Pay のフォーム・BankPay の申込ページか）。
 *              members … WP Full Pay Members の「会員区分 ↔ プラン」の対応を、プランの金額・周期に置き換えたもの
 *                         （Stripe の価格IDは返さない）。
 *              bankpay … BankPay の課金サイクル（月額／年額）と、月会費・年会費の欄に入っている金額（複数可）。
 *
 * いずれも各サイトの公開ページに表示している内容か、その設定値。読み取り専用。
 *
 * @package WPSecurityGuard
 * @subpackage SiteInspector
 * @since 2.11.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPSG_Inspector_Fees extends WPSG_Inspector_Base {

    /** プランとして返す項目（これ以外は捨てる）。 */
    const PLAN_FIELDS = array(
        'implementation', 'product_type', 'form_type', 'form_slug', 'form_name', 'plan_name', 'name',
        'amount', 'currency', 'interval', 'interval_count', 'trial_days', 'setup_fee', 'entrance_fee',
        'tax_rate_percent', 'payment_method',
    );

    /** キャンペーンバナーのプラグイン。 */
    const CAMPAIGN_PLUGINS = array(
        'campaignsp' => array(
            'file'      => 'campaignsp/campaignsp.php',
            'option'    => 'campaignsp_settings',
            'shortcode' => 'campaignSP',
        ),
        'campaignquo' => array(
            'file'      => 'campaignquo-shortcode/campaignquo-shortcode.php',
            'option'    => 'campaignquo_settings',
            'shortcode' => 'campaignquo',
        ),
    );

    /** WP Full Pay Members の会員区分。 */
    const WPFS_ROLES = array('wpfs_basic', 'wpfs_bronze', 'wpfs_silver', 'wpfs_gold', 'wpfs_all_access');

    /** プラン（Stripe の価格IDつき・内部用）。signup() が会員区分とプランの対応を引くのに使い、外へは返さない。 */
    private $raw_products = array();

    /**
     * @inheritDoc
     */
    public function inspect() {
        $plans = $this->plans();
        return array(
            'plans'    => $plans,
            'pages'    => $this->pages(),
            'campaign' => $this->campaign(),
            'signup'   => $this->signup(),
        );
    }

    // ------------------------------------------------------------------
    // 会費の設定
    // ------------------------------------------------------------------

    private function plans() {
        $out = array(
            'implementations' => array(),
            'items'           => array(),
            'forms_on_pages'  => null, // ページに埋め込まれている WP Full Pay のフォーム名（不明なら null）
        );
        if (!class_exists('WPSG_Membership_Dispatcher')) {
            return $out;
        }
        $dispatcher = new WPSG_Membership_Dispatcher();
        $result     = $dispatcher->inspect_all();
        foreach ($dispatcher->get_warnings() as $w) {
            if (isset($w['level']) && 'error' === $w['level']) {
                $this->warnings[] = $w;
            }
        }
        $out['implementations'] = isset($result['implementations']) ? array_values($result['implementations']) : array();
        $this->raw_products     = isset($result['products']) && is_array($result['products']) ? $result['products'] : array();

        $used = $this->wpfs_forms_on_pages();
        $out['forms_on_pages'] = $used;

        foreach ((array) (isset($result['products']) ? $result['products'] : array()) as $p) {
            if (!is_array($p) || !isset($p['amount']) || !is_numeric($p['amount'])) {
                continue; // 金額の無いもの（UM のロール等）は会費ではない。
            }
            $item = array();
            foreach (self::PLAN_FIELDS as $k) {
                if (array_key_exists($k, $p)) {
                    $item[$k] = $p[$k];
                }
            }
            $item['amount'] = (int) $p['amount'];
            if (isset($p['implementation']) && 'wp-full-stripe' === $p['implementation'] && is_array($used)) {
                $item['used'] = in_array((string) (isset($p['form_slug']) ? $p['form_slug'] : ''), $used, true);
            }
            $out['items'][] = $item;
        }
        return $out;
    }

    /**
     * 公開中のページ・投稿に置いてある [fullstripe_form name="…"] のフォーム名。
     * 1つも見つからなければ null（テーマ側で埋め込んでいる等で判断できない）。
     */
    private function wpfs_forms_on_pages() {
        $wpdb = $this->wpdb();
        $rows = $wpdb->get_col(
            "SELECT post_content FROM {$wpdb->posts}
             WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item')
               AND post_content LIKE '%fullstripe_form%' LIMIT 50"
        );
        $names = array();
        foreach ((array) $rows as $c) {
            if (preg_match_all('/\[fullstripe_form[^\]]*\bname\s*=\s*["\']?([^"\'\s\]]+)/i', (string) $c, $m)) {
                foreach ($m[1] as $n) {
                    $names[$n] = true;
                }
            }
        }
        return $names ? array_keys($names) : null;
    }

    // ------------------------------------------------------------------
    // 会員登録ページ・特商法ページ
    // ------------------------------------------------------------------

    private function pages() {
        $register = '';
        // Ultimate Member の登録ページ（設定「core_register」）。
        $um = get_option('um_options');
        if (is_array($um) && !empty($um['core_register'])) {
            $pid = (int) $um['core_register'];
            if ($pid > 0 && 'publish' === get_post_status($pid)) {
                $register = (string) get_permalink($pid);
            }
        }
        if ('' === $register) {
            $p = get_page_by_path('register');
            if ($p && 'publish' === $p->post_status) {
                $register = (string) get_permalink($p);
            }
        }

        // 特商法ページ：スラッグ tokushoho か、タイトルに「特定商取引」「特商法」を含む公開ページ。
        $tokushoho = array();
        $p = get_page_by_path('tokushoho');
        if ($p && 'publish' === $p->post_status) {
            $tokushoho[] = (string) get_permalink($p);
        }
        $wpdb = $this->wpdb();
        $ids  = $wpdb->get_col(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = 'page' AND post_status = 'publish'
               AND (post_title LIKE '%特定商取引%' OR post_title LIKE '%特商法%')
             ORDER BY menu_order, ID LIMIT 5"
        );
        foreach ((array) $ids as $id) {
            $u = (string) get_permalink((int) $id);
            if ('' !== $u && !in_array($u, $tokushoho, true)) {
                $tokushoho[] = $u;
            }
        }
        return array(
            'register'  => $register,
            'tokushoho' => $tokushoho,
        );
    }

    // ------------------------------------------------------------------
    // キャンペーンバナー
    // ------------------------------------------------------------------

    private function campaign() {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $out = array();
        foreach (self::CAMPAIGN_PLUGINS as $key => $def) {
            $installed = file_exists(WP_PLUGIN_DIR . '/' . $def['file']);
            $active    = $installed && (is_plugin_active($def['file']) || (is_multisite() && is_plugin_active_for_network($def['file'])));
            $row = array(
                'installed'   => $installed,
                'active'      => $active,
                'display'     => null,
                'gift_amount' => null,
                'used_on'     => array(),
            );
            if ($installed) {
                $s = get_option($def['option'], null);
                if (is_array($s)) {
                    // プラグインと同じ判定（block 以外は非表示）。設定を一度も保存していなければ null。
                    $row['display']     = (isset($s['display']) && 'block' === $s['display']) ? 'block' : 'none';
                    $row['gift_amount'] = isset($s['gift_amount']) ? (string) $s['gift_amount'] : null;
                }
                $row['used_on'] = $this->shortcode_pages($def['shortcode']);
            }
            $out[$key] = $row;
        }
        return $out;
    }

    /** ショートコードを置いている公開ページ・投稿のURL（最大5件）。 */
    private function shortcode_pages($tag) {
        $wpdb = $this->wpdb();
        $like = '%' . $wpdb->esc_like('[' . $tag) . '%';
        $ids  = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item')
               AND post_content LIKE %s ORDER BY ID LIMIT 5",
            $like
        ));
        $urls = array();
        foreach ((array) $ids as $id) {
            $u = (string) get_permalink((int) $id);
            if ('' !== $u) {
                $urls[] = $u;
            }
        }
        return $urls;
    }

    // ------------------------------------------------------------------
    // 会員登録の流れ（★v2.12.0）
    // ------------------------------------------------------------------

    private function signup() {
        $members = $this->members_signup();
        $bankpay = $this->bankpay_signup();
        return array(
            'um'      => $this->um_signup($members, $bankpay),
            'members' => $members,
            'bankpay' => $bankpay,
        );
    }

    /**
     * WP Full Pay Members の「会員区分 ↔ プラン」の対応（fullstripe_options の wpfs_members_role_plans）。
     * Members が無効なら null。
     */
    private function members_signup() {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $active = class_exists('MM_WPFSM') || class_exists('MM_WPFS_Members');
        foreach (array('wp-full-stripe-members/wp-full-stripe-members.php', 'wp-full-pay-members/wp-full-pay-members.php') as $f) {
            if (is_plugin_active($f)) {
                $active = true;
            }
        }
        if (!$active) {
            return null;
        }
        $opt = get_option('fullstripe_options');
        $map = (is_array($opt) && isset($opt['wpfs_members_role_plans']) && is_array($opt['wpfs_members_role_plans']))
            ? $opt['wpfs_members_role_plans'] : array();
        return array('roles' => self::resolve_role_plans($map, $this->raw_products));
    }

    /**
     * 会員区分 → プラン（Stripe の価格ID）の対応を、フォームに入っているプランの金額・周期に置き換える。
     * 価格IDそのものは返さない。どのフォームにも無い価格IDなら found=false（金額は分からない）。
     *
     * @param array $map      role => 価格ID（未使用は null / '' / 'none'）
     * @param array $products WPSG_Membership_Dispatcher の products（stripe_price_id つき）
     * @return array role => array(mapped, found, plan_name, amount, currency, interval, interval_count, trial_days, setup_fee, forms)
     */
    public static function resolve_role_plans(array $map, array $products) {
        $by_price = array();
        foreach ($products as $p) {
            if (is_array($p) && !empty($p['stripe_price_id'])) {
                $by_price[(string) $p['stripe_price_id']][] = $p;
            }
        }
        $out = array();
        foreach ($map as $role => $price) {
            $price = is_scalar($price) ? trim((string) $price) : '';
            if ('' === $price || 'none' === $price) {
                $out[(string) $role] = array('mapped' => false);
                continue;
            }
            $hits = isset($by_price[$price]) ? $by_price[$price] : array();
            $row  = array('mapped' => true, 'found' => (bool) $hits);
            if ($hits) {
                foreach (array('plan_name', 'amount', 'currency', 'interval', 'interval_count', 'trial_days', 'setup_fee') as $k) {
                    if (array_key_exists($k, $hits[0])) {
                        $row[$k] = $hits[0][$k];
                    }
                }
                $forms = array();
                foreach ($hits as $h) {
                    $s = isset($h['form_slug']) ? (string) $h['form_slug'] : '';
                    if ('' !== $s && !in_array($s, $forms, true)) {
                        $forms[] = $s;
                    }
                }
                $row['forms'] = $forms;
            }
            $out[(string) $role] = $row;
        }
        return $out;
    }

    /**
     * BankPay の課金サイクルと会費の欄。BankPay が無効なら null。
     * 課金サイクルが未保存・不正なら BankPay の申込ページと同じく「月額」とみなす。
     */
    private function bankpay_signup() {
        if (!class_exists('WPSG_Membership_BankPay')) {
            return null;
        }
        $bk = new WPSG_Membership_BankPay();
        if (!$bk->is_active()) {
            return null;
        }
        $saved = get_option('bkp_op_billing_cycle', '');
        $saved = is_scalar($saved) ? (string) $saved : '';
        $flag  = get_option('bkp_op_entrance_flag');
        $flag  = (is_array($flag) && in_array('1', array_map('strval', $flag), true)) || '1' === $flag || 1 === $flag;
        $paid  = get_option('bkp_op_paid_member_roles', array());
        return array(
            'cycle'        => in_array($saved, array('monthly', 'yearly'), true) ? $saved : 'monthly',
            'cycle_saved'  => $saved,
            'monthly'      => self::amount_list(get_option('bkp_op_monthly_fee', '')),
            'yearly'       => self::amount_list(get_option('bkp_op_yearly_fee', '')),
            'entrance_fee' => $flag ? (int) get_option('bkp_op_entrance_fee', 0) : 0,
            'tax_rate'     => (int) get_option('bkp_op_tax_rate', 0),
            'paid_roles'   => is_array($paid) ? array_values(array_filter(array_map('strval', $paid))) : array(),
        );
    }

    /**
     * BankPay の会費の欄（「5000,10000」のようにカンマ区切りで複数可）を金額の配列に。
     * BankPay の申込ページと同じく、数字以外の文字は捨てる。
     */
    public static function amount_list($v) {
        $out = array();
        foreach (explode(',', is_scalar($v) ? (string) $v : '') as $x) {
            $n = (int) preg_replace('/\D/', '', $x);
            if ($n > 0) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /**
     * Ultimate Member の登録フォーム（付ける会員区分・区分を選ばせる欄・置いているページ）と、
     * 関係する会員区分ごとの「登録後の移動先」。UM が無効なら null。
     */
    private function um_signup($members, $bankpay) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (!is_plugin_active('ultimate-member/ultimate-member.php') && !class_exists('UM')) {
            return null;
        }
        $wp_roles = wp_roles();
        $existing = array_keys((array) $wp_roles->roles);
        $names    = (array) $wp_roles->get_names();

        // UM と同じ決め方：UM の設定「登録時の区分」→ 無ければ WP の既定の区分。
        $um      = get_option('um_options');
        $default = (string) get_option('default_role');
        if (is_array($um) && !empty($um['register_role']) && in_array($um['register_role'], $existing, true)) {
            $default = (string) $um['register_role'];
        }

        $wpdb = $this->wpdb();
        $ids  = $wpdb->get_col(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_um_mode' AND m.meta_value = 'register'
             WHERE p.post_type = 'um_form' AND p.post_status = 'publish' ORDER BY p.ID LIMIT 20"
        );
        $forms = array();
        $want  = array();
        foreach ((array) $ids as $fid) {
            $fid  = (int) $fid;
            $role = '';
            if (get_post_meta($fid, '_um_register_use_custom_settings', true)) {
                $role = (string) get_post_meta($fid, '_um_register_role', true);
            }
            if ('' === $role || !in_array($role, $existing, true)) {
                $role = $default;
            }
            $choices = $this->um_role_choices($fid, $existing, $names);
            $forms[] = array(
                'id'      => $fid,
                'title'   => (string) get_post_field('post_title', $fid),
                'role'    => $role,
                'choices' => $choices, // 登録フォームで区分を選ばせている場合の選択肢（選んだ区分が付く）
                'pages'   => $this->um_form_pages($fid),
            );
            $want[$role] = true;
            foreach ($choices as $c) {
                $want[$c] = true;
            }
        }
        $want[$default] = true;
        if (is_array($members)) {
            foreach ($members['roles'] as $r => $row) {
                if (!empty($row['mapped'])) {
                    $want[$r] = true;
                }
            }
        }
        if (is_array($bankpay)) {
            foreach ($bankpay['paid_roles'] as $r) {
                $want[$r] = true;
            }
        }

        $roles = array();
        foreach (array_keys($want) as $r) {
            $r = (string) $r;
            if ('' === $r) {
                continue;
            }
            // UM の区分の設定は um_role_{ID}_meta（UM が作った区分「um_xxx」は um_ を外した ID）。
            $meta = get_option('um_role_' . (0 === strpos($r, 'um_') ? substr($r, 3) : $r) . '_meta');
            $meta = is_array($meta) ? $meta : array();
            $url  = isset($meta['_um_auto_approve_url']) ? trim((string) $meta['_um_auto_approve_url']) : '';
            $roles[$r] = array(
                'name'   => isset($names[$r]) ? translate_user_role($names[$r]) : '',
                'exists' => in_array($r, $existing, true),
                'status' => isset($meta['_um_status']) ? (string) $meta['_um_status'] : '',
                'after'  => isset($meta['_um_auto_approve_act']) ? (string) $meta['_um_auto_approve_act'] : '',
                'url'    => $url,
                'dest'   => '' !== $url ? $this->payment_page($url) : null,
            );
        }
        return array(
            'default_role' => $default,
            'forms'        => $forms,
            'roles'        => $roles,
        );
    }

    /** 登録フォームに「区分を選ぶ欄」（role_select / role_radio）があれば、その選択肢の区分ID。 */
    private function um_role_choices($fid, array $existing, array $names) {
        $fields = get_post_meta($fid, '_um_custom_fields', true);
        if (!is_array($fields)) {
            return array();
        }
        $out = array();
        foreach ($fields as $key => $f) {
            if (!is_array($f)) {
                continue;
            }
            $type = isset($f['type']) ? (string) $f['type'] : '';
            if (!in_array($type, array('role_select', 'role_radio'), true) && !in_array((string) $key, array('role_select', 'role_radio'), true)) {
                continue;
            }
            foreach ((array) (isset($f['options']) ? $f['options'] : array()) as $k => $v) {
                foreach (array((string) $k, is_scalar($v) ? (string) $v : '') as $cand) {
                    $id = in_array($cand, $existing, true) ? $cand : (string) array_search($cand, $names, true);
                    if ('' !== $id && in_array($id, $existing, true) && !in_array($id, $out, true)) {
                        $out[] = $id;
                    }
                }
                if (count($out) >= 10) {
                    break 2;
                }
            }
        }
        return $out;
    }

    /** UM の登録フォームを置いている公開ページのURL（最大3件）。 */
    private function um_form_pages($fid) {
        $wpdb = $this->wpdb();
        $rows = $wpdb->get_results(
            "SELECT ID, post_content FROM {$wpdb->posts}
             WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item','um_form')
               AND post_content LIKE '%ultimatemember%form_id%' ORDER BY ID LIMIT 50"
        );
        $urls = array();
        foreach ((array) $rows as $row) {
            if (preg_match('/\[ultimatemember[^\]]*\bform_id\s*=\s*["\']?' . (int) $fid . '\b/i', (string) $row->post_content)) {
                $u = (string) get_permalink((int) $row->ID);
                if ('' !== $u) {
                    $urls[] = $u;
                }
                if (count($urls) >= 3) {
                    break;
                }
            }
        }
        return $urls;
    }

    /**
     * 「登録後の移動先」がこのサイトのページなら、そこに置いてある支払いの入口。
     *   found     … このサイトの公開ページとして見つかったか
     *   wpfs      … 置いてある WP Full Pay のフォーム名（[fullstripe_form name="…"]）
     *   bkp_entry … BankPay の申込ページ（スラッグ bkp_entry か [bkp_entry] を含む）か
     */
    private function payment_page($url) {
        $out  = array('found' => false, 'wpfs' => array(), 'bkp_entry' => false);
        $host = wp_parse_url($url, PHP_URL_HOST);
        $home = wp_parse_url(home_url(), PHP_URL_HOST);
        if ($host && $home && strtolower($host) !== strtolower($home)) {
            return $out; // 外のサイト（Stripe の決済リンク等）
        }
        $pid = url_to_postid($url);
        if ($pid <= 0 || 'publish' !== get_post_status($pid)) {
            return $out;
        }
        $content          = (string) get_post_field('post_content', $pid);
        $out['found']     = true;
        $out['bkp_entry'] = 'bkp_entry' === get_post_field('post_name', $pid) || false !== stripos($content, '[bkp_entry');
        if (preg_match_all('/\[fullstripe_form[^\]]*\bname\s*=\s*["\']?([^"\'\s\]]+)/i', $content, $m)) {
            $out['wpfs'] = array_values(array_unique($m[1]));
        }
        return $out;
    }
}
