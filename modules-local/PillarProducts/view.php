<?php
/* PillarProducts/view.php v8.0 */
declare(strict_types=1);

defined("ABSPATH") || exit();

use TWODT\Helpers\Modules as Mod;
use TWODT\Modules\PillarProducts\Logic;

$ids = isset($args["ids"]) && is_array($args["ids"]) ? $args["ids"] : [];
$note = isset($args["note"]) ? (string) $args["note"] : "";
$more = isset($args["more"]) ? (string) $args["more"] : "";

if ($ids === []) {
  return;
}
$label = $note !== "" ? $note : __("کالاهای مرتبط", "twodt");
?>
<aside class="pil" aria-label="<?php echo esc_attr($label); ?>">
  <div class="pil__head">
    <span><?php echo esc_html($label); ?></span>
    <?php if ($more !== ""): ?>
      <a class="pil__more" href="<?php echo esc_url($more); ?>"><?php esc_html_e("مشاهده همه", "twodt"); ?></a>
    <?php endif; ?>
  </div>
  <ul class="products p-strip__list" data-scroll-strip="arrows">
          <?php
          global $post, $product;
          $keep_post = $post;
          $keep_product = $product;
          foreach ($ids as $pid) {
            $pid = (int) $pid;
            $item = wc_get_product($pid);
            if (!$item instanceof WC_Product) {
              continue;
            }
            $post = get_post($pid);
            setup_postdata($post);
            $product = $item;
            Mod::part("Shop/view-card", null, [
              "actions" => true,
              "hint" => Logic::hint($pid),
              "title_tag" => "span",
            ]);
          }
          $post = $keep_post;
          $product = $keep_product;
          wp_reset_postdata();
          ?>
  </ul>
</aside>
