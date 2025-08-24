<?php
/*
Plugin Name: Testimonial Carousel (Merged Google + CPT)
Description: Unified testimonial carousel that merges Google Reviews (direct via API) with a custom Testimonials CPT, matching a Google-like UI with optional before/after images.
Version: 2.0.0
Author: Meherban Shah
*/

if (!defined('ABSPATH')) exit;
class TCM_Testimonial_Carousel_Merged {
    const CPT = 'testimonial';
    const OPT_API_KEY     = 'tcm_api_key';
    const OPT_PLACE_ID    = 'tcm_place_id';
    const OPT_INCLUDE_G   = 'tcm_include_google';
    const OPT_INCLUDE_CPT = 'tcm_include_cpt';
    const OPT_ORDER_MODE  = 'tcm_order_mode'; // random|grouped
    const OPT_MIN_STAR    = 'tcm_min_star';
    const OPT_LIMIT       = 'tcm_google_limit';
    const OPT_CACHE_HRS   = 'tcm_cache_hours';
    const TRANSIENT_KEY   = 'tcm_google_reviews_cache';

    public function __construct() {
        add_action('init', [$this, 'register_cpt']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post', [$this, 'save_meta']);
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_shortcode('testimonial_carousel', [$this, 'shortcode']);

        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_post_tcm_refresh_cache', [$this, 'handle_refresh_cache']);
    }

    public function register_cpt() {
        register_post_type(self::CPT, [
            'labels' => [
                'name' => __('Testimonials','tcm'),
                'singular_name' => __('Testimonial','tcm'),
            ],
            'public' => true,
            'supports' => ['title','editor','thumbnail'],
            'menu_icon' => 'dashicons-format-quote',
            'show_in_rest' => true,
        ]);
    }
    public function add_meta_boxes() {
        add_meta_box('tcm_details', __('Testimonial Details','tcm'), [$this,'render_meta_box'], self::CPT, 'normal', 'high');
    }
    private function get_meta($id,$key,$default=''){ $v=get_post_meta($id,$key,true); return $v!==''?$v:$default; }
    public function render_meta_box($post) {
        wp_nonce_field('tcm_save_meta','tcm_nonce');
        $rating = $this->get_meta($post->ID,'tcm_rating');
        $badge  = $this->get_meta($post->ID,'tcm_badge');
        $avatar = $this->get_meta($post->ID,'tcm_avatar');
        $before = $this->get_meta($post->ID,'tcm_before');
        $after  = $this->get_meta($post->ID,'tcm_after');
        ?>
<style>
    .tcm-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px
    }

    .tcm-grid input[type=text] {
        width: 100%
    }
</style>
<div class="tcm-grid">
    <p><label><strong><?php _e('Rating (1–5)','tcm');?></strong></label><br />
        <input type="number" min="0" max="5" step="0.1" name="tcm_rating" value="<?php echo esc_attr($rating);?>"></p>
    <p><label><strong><?php _e('Badge Text (optional, e.g., 4.9)','tcm');?></strong></label><br />
        <input type="text" name="tcm_badge" value="<?php echo esc_attr($badge);?>"></p>
    <p><label><strong><?php _e('Avatar Image URL (optional)','tcm');?></strong></label><br />
        <input type="text" id="tcm_avatar" name="tcm_avatar" value="<?php echo esc_url($avatar);?>">
        <button class="button tcm-media" data-target="tcm_avatar"><?php _e('Upload','tcm');?></button></p>
    <p><label><strong><?php _e('Before Image URL','tcm');?></strong></label><br />
        <input type="text" id="tcm_before" name="tcm_before" value="<?php echo esc_url($before);?>">
        <button class="button tcm-media" data-target="tcm_before"><?php _e('Upload','tcm');?></button></p>
    <p><label><strong><?php _e('After Image URL','tcm');?></strong></label><br />
        <input type="text" id="tcm_after" name="tcm_after" value="<?php echo esc_url($after);?>">
        <button class="button tcm-media" data-target="tcm_after"><?php _e('Upload','tcm');?></button></p>
</div>
<?php
    }
    public function save_meta($post_id) {
        if (!isset($_POST['tcm_nonce']) || !wp_verify_nonce($_POST['tcm_nonce'],'tcm_save_meta')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post',$post_id)) return;
        $fields = ['tcm_rating','tcm_badge','tcm_avatar','tcm_before','tcm_after'];
        foreach ($fields as $f){
            if(isset($_POST[$f])){
                $val = in_array($f,['tcm_avatar','tcm_before','tcm_after']) ? esc_url_raw($_POST[$f]) : sanitize_text_field($_POST[$f]);
                update_post_meta($post_id,$f,$val);
            }
        }
    }
    public function admin_assets($hook) {
        if (in_array($hook,['post.php','post-new.php'])){
            wp_enqueue_media();
            wp_enqueue_script('tcm-admin', plugin_dir_url(__FILE__).'assets/admin.js',['jquery'],'1.0',true);
        }
    }
    public function enqueue_assets() {
        wp_enqueue_style('swiper','https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css',[], '11');
        wp_enqueue_script('swiper','https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js',[], '11', true);
        wp_enqueue_style('tcm-style', plugin_dir_url(__FILE__).'assets/style.css', [], '2.0.0');
        wp_enqueue_script('tcm-front', plugin_dir_url(__FILE__).'assets/script.js', ['swiper'], '2.0.0', true);
    }
    public function admin_menu() {
        add_submenu_page(
            'edit.php?post_type='.self::CPT,
            __('Carousel Settings','tcm'),
            __('Settings','tcm'),
            'manage_options',
            'tcm-settings',
            [$this,'render_settings_page']
        );
    }
    private function get_option($key,$default=''){ $v = get_option($key,$default); return $v === '' ? $default : $v; }
    public function render_settings_page() {
        if (isset($_POST['tcm_save']) && check_admin_referer('tcm_save_settings')) {
            update_option(self::OPT_API_KEY, sanitize_text_field($_POST['tcm_api_key']));
            update_option(self::OPT_PLACE_ID, sanitize_text_field($_POST['tcm_place_id']));
            update_option(self::OPT_INCLUDE_G, isset($_POST['tcm_include_google']) ? '1' : '0');
            update_option(self::OPT_INCLUDE_CPT, isset($_POST['tcm_include_cpt']) ? '1' : '0');
            update_option(self::OPT_ORDER_MODE, in_array($_POST['tcm_order_mode'],['random','grouped']) ? $_POST['tcm_order_mode'] : 'random');
            update_option(self::OPT_MIN_STAR, floatval($_POST['tcm_min_star']));
            update_option(self::OPT_LIMIT, max(1, intval($_POST['tcm_google_limit'])));
            update_option(self::OPT_CACHE_HRS, max(1, intval($_POST['tcm_cache_hours'])));
            echo '<div class="updated"><p>'.esc_html__('Settings saved.','tcm').'</p></div>';
        }
        $api   = $this->get_option(self::OPT_API_KEY,'');
        $place = $this->get_option(self::OPT_PLACE_ID,'');
        $incG  = $this->get_option(self::OPT_INCLUDE_G,'1');
        $incC  = $this->get_option(self::OPT_INCLUDE_CPT,'1');
        $order = $this->get_option(self::OPT_ORDER_MODE,'random');
        $min   = $this->get_option(self::OPT_MIN_STAR,'0');
        $limit = $this->get_option(self::OPT_LIMIT,'5');
        $hrs   = $this->get_option(self::OPT_CACHE_HRS,'12');
        $cache = get_transient(self::TRANSIENT_KEY);
        ?>
<div class="wrap">
    <h1><?php _e('Testimonial Carousel Settings','tcm'); ?></h1>
    <form method="post">
        <?php wp_nonce_field('tcm_save_settings'); ?>
        <table class="form-table">
            <tr>
                <th><?php _e('Google API Key','tcm'); ?></th>
                <td><input type="text" class="regular-text" name="tcm_api_key" value="<?php echo esc_attr($api);?>">
                </td>
            </tr>
            <tr>
                <th><?php _e('Google Place ID','tcm'); ?></th>
                <td><input type="text" class="regular-text" name="tcm_place_id" value="<?php echo esc_attr($place);?>">
                </td>
            </tr>
            <tr>
                <th><?php _e('Include Sources','tcm'); ?></th>
                <td>
                    <label><input type="checkbox" name="tcm_include_google" <?php checked($incG,'1');?> />
                        <?php _e('Include Google Reviews','tcm');?></label><br>
                    <label><input type="checkbox" name="tcm_include_cpt" <?php checked($incC,'1');?> />
                        <?php _e('Include Manual Testimonials (CPT)','tcm');?></label>
                </td>
            </tr>
            <tr>
                <th><?php _e('Order Mode','tcm'); ?></th>
                <td>
                    <label><input type="radio" name="tcm_order_mode" value="random" <?php checked($order,'random');?> />
                        <?php _e('Random Merge (recommended)','tcm');?></label><br>
                    <label><input type="radio" name="tcm_order_mode" value="grouped"
                            <?php checked($order,'grouped');?> />
                        <?php _e('Group by Source (Google then CPT)','tcm');?></label>
                </td>
            </tr>
            <tr>
                <th><?php _e('Minimum Star Rating','tcm');?></th>
                <td><input type="number" step="0.1" min="0" max="5" name="tcm_min_star"
                        value="<?php echo esc_attr($min);?>"> <span
                        class="description"><?php _e('Only show reviews at or above this rating.','tcm');?></span></td>
            </tr>
            <tr>
                <th><?php _e('Google Reviews Limit','tcm');?></th>
                <td><input type="number" min="1" max="10" name="tcm_google_limit"
                        value="<?php echo esc_attr($limit);?>"> <span
                        class="description"><?php _e('Google returns up to ~5 by default.','tcm');?></span></td>
            </tr>
            <tr>
                <th><?php _e('Cache Duration (hours)','tcm');?></th>
                <td><input type="number" min="1" max="72" name="tcm_cache_hours" value="<?php echo esc_attr($hrs);?>">
                </td>
            </tr>
        </table>
        <p><button class="button button-primary" name="tcm_save" value="1"><?php _e('Save Settings','tcm');?></button>
        </p>
    </form>

    <hr>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>">
        <?php wp_nonce_field('tcm_refresh_cache'); ?>
        <input type="hidden" name="action" value="tcm_refresh_cache">
        <p><button class="button"><?php _e('Fetch Google Reviews Now','tcm');?></button></p>
    </form>
    <p class="description">
        <?php _e('If fetching fails, the carousel will use the last cached data. Before/After images are not provided by Google.','tcm');?>
    </p>
    <?php if ($cache){ echo '<p><em>'.esc_html__('Cached reviews present.','tcm').'</em></p>'; } ?>
</div>
<?php
    }
    public function handle_refresh_cache() {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        check_admin_referer('tcm_refresh_cache');
        $this->refresh_google_cache(true);
        wp_redirect(add_query_arg(['post_type'=>self::CPT,'page'=>'tcm-settings','tcm_refreshed'=>1], admin_url('edit.php')));
        exit;
    }
    private function fetch_google_reviews_raw() {
        $api = $this->get_option(self::OPT_API_KEY,'');
        $place = $this->get_option(self::OPT_PLACE_ID,'');
        $limit = intval($this->get_option(self::OPT_LIMIT,5));
        if (!$api || !$place) return [];
        $endpoint = add_query_arg([
            'place_id' => $place,
            'fields'   => 'rating,reviews,user_ratings_total',
            'key'      => $api
        ], 'https://maps.googleapis.com/maps/api/place/details/json');
        $resp = wp_remote_get($endpoint, ['timeout'=>20]);
        if (is_wp_error($resp)) return [];
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        $out = [];
        if (isset($body['result']['reviews']) && is_array($body['result']['reviews'])) {
            $count = 0;
            foreach ($body['result']['reviews'] as $r) {
                $out[] = [
                    'source' => 'google',
                    'name'   => $r['author_name'] ?? 'Google User',
                    'rating' => isset($r['rating']) ? floatval($r['rating']) : '',
                    'text'   => $r['text'] ?? '',
                    'avatar' => $r['profile_photo_url'] ?? '',
                    'before' => '',
                    'after'  => '',
                ];
                $count++;
                if ($count >= $limit) break;
            }
        }
        return $out;
    }
    private function refresh_google_cache($force=false) {
        $hrs = intval($this->get_option(self::OPT_CACHE_HRS,12));
        $cached = get_transient(self::TRANSIENT_KEY);
        if (!$force && $cached) return $cached;
        $data = $this->fetch_google_reviews_raw();
        set_transient(self::TRANSIENT_KEY, $data, $hrs * HOUR_IN_SECONDS);
        return $data;
    }
    private function get_google_reviews_filtered() {
        $incG = $this->get_option(self::OPT_INCLUDE_G,'1') === '1';
        if (!$incG) return [];
        $min = floatval($this->get_option(self::OPT_MIN_STAR, 0));
        $list = $this->refresh_google_cache(false);
        if (!is_array($list)) $list = [];
        if ($min > 0) {
            $list = array_values(array_filter($list, function($it) use ($min){
                return isset($it['rating']) && floatval($it['rating']) >= $min;
            }));
        }
        return $list;
    }
    private function get_cpt_reviews() {
        $incC = $this->get_option(self::OPT_INCLUDE_CPT,'1') === '1';
        if (!$incC) return [];
        $q = new WP_Query([
            'post_type' => self::CPT,
            'posts_per_page' => -1,
            'post_status' => 'publish',
        ]);
        $out = [];
        if ($q->have_posts()){
            while ($q->have_posts()){ $q->the_post();
                $id = get_the_ID();
                $out[] = [
                    'source' => 'cpt',
                    'name'   => get_the_title(),
                    'rating' => floatval(get_post_meta($id,'tcm_rating', true)),
                    'text'   => apply_filters('the_content', get_the_content()),
                    'avatar' => get_post_meta($id,'tcm_avatar', true) ?: get_the_post_thumbnail_url($id,'thumbnail'),
                    'before' => get_post_meta($id,'tcm_before', true),
                    'after'  => get_post_meta($id,'tcm_after', true),
                ];
            }
            wp_reset_postdata();
        }
        return $out;
    }
    public function shortcode($atts) {
        $atts = shortcode_atts([
            'per_view_desktop' => 4,
            'per_view_tablet'  => 2,
            'autoplay'         => 'true',
        ], $atts, 'testimonial_carousel');
        $google = $this->get_google_reviews_filtered();
        $cpt    = $this->get_cpt_reviews();
        $order  = $this->get_option(self::OPT_ORDER_MODE,'random');
        $merged = array_merge($google, $cpt);
        if ($order !== 'grouped') shuffle($merged);
        ob_start();
        if (!empty($merged)): ?>
<div class="tcm-swiper swiper" data-per-desktop="3"
    data-per-tablet="<?php echo esc_attr($atts['per_view_tablet']);?>"
    data-autoplay="<?php echo esc_attr($atts['autoplay']);?>">
    <div class="swiper-wrapper">
        <?php foreach ($merged as $item): ?>
        <div class="swiper-slide tcm-card">
            <div class="tcm-card-inner">
                <div class="tcm-inline-badge">
                    <?php if (!empty($item['avatar'])): ?>
                    <img class="tcm-avatar" src="<?php echo esc_url($item['avatar']); ?>"
                        alt="<?php echo esc_attr($item['name']); ?>">
                    <?php endif; ?>
                    <span class="tcm-name"><?php echo esc_html($item['name']); ?></span>
                    <span class="tcm-rating-badge">
                        <span class="tcm-star">★</span>
                        <span class="tcm-score"><?php echo esc_html(number_format((float)$item['rating'], 1)); ?></span>
                    </span>
                </div>

                <div class="tcm-quote"><?php echo wp_kses_post($item['text']); ?></div>
                <?php if (!empty($item['before']) || !empty($item['after'])): ?>
                <div class="tcm-images">
                    <?php if (!empty($item['before'])): ?><img src="<?php echo esc_url($item['before']);?>"
                        alt="Before"><?php endif; ?>
                    <?php if (!empty($item['after'])): ?><img src="<?php echo esc_url($item['after']);?>"
                        alt="After"><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php else:
            echo '<p>'.esc_html__('No testimonials available to display.','tcm').'</p>';
        endif;
        return ob_get_clean();
    }
}
new TCM_Testimonial_Carousel_Merged();