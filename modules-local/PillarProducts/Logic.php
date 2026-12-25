<?php
/* PillarProducts/Logic.php v3.7 */
declare(strict_types=1);

namespace TWODT\Modules\PillarProducts;

defined("ABSPATH") || exit();

use TWODT\Helpers\Assets as Asset;
use TWODT\Helpers\Modules as Mod;

/**
 * پیلارِ کالا — لِی‌اوت جدا، متن‌محور.
 *
 * `Layout/view-pillar.php` و `Router` دست نمی‌خورند: مسیر تازه از همان نقطه‌ی
 * توسعه‌ای گرفته می‌شود که راوتر برای همین گذاشته — فیلتر `twodt_route` و
 * اکشن `twodt/route/{route}`.
 *
 * کالا لابه‌لای متن با شورت‌کد می‌آید، نه شبکه‌ی ته صفحه:
 *   [kala cat="shelter-sleep" limit="3"]
 *   [kala ids="2041,1997" note="دو چادر گتردار"]
 */
final class Logic
{
  public const ROUTE = "pillar-shop";
  public const TAG = "kala";
  public const META_ON = "_twodt_pillar_shop";

  private const MAX = 8;

  public static function register(): void
  {
    add_shortcode(self::TAG, [self::class, "shortcode"]);
    add_filter("twodt_route", [self::class, "route"]);
    add_action("twodt/route/" . self::ROUTE, [self::class, "render"]);
  }

  public static function is_ours(int $post_id = 0): bool
  {
    $post_id = $post_id > 0 ? $post_id : (int) get_queried_object_id();
    if ($post_id <= 0 || get_post_type($post_id) !== "page") {
      return false;
    }

    return get_post_meta($post_id, self::META_ON, true) === "1";
  }

  public static function route(string $route): string
  {
    return is_page() && self::is_ours() ? self::ROUTE : $route;
  }

  public static function render(): void
  {
    Mod::part("PillarProducts/view-layout");
  }

  /** @param array<string,string>|string $atts */
  public static function shortcode($atts = []): string
  {
    if (!class_exists(\WooCommerce::class)) {
      return "";
    }

    $a = shortcode_atts(
      ["cat" => "", "ids" => "", "limit" => "", "note" => "", "more" => ""],
      is_array($atts) ? $atts : [],
      self::TAG,
    );

    /* limit که داده نشده باشد: فهرست دستی همان‌قدر که هست، وگرنه سه‌تا.
       وگرنه ids="a,b,c,d" بی‌صدا به سه قلم بریده می‌شد. */
    $given = trim((string) $a["limit"]);
    $picked_n = count(preg_split('/[^\d]+/', (string) $a["ids"], -1, PREG_SPLIT_NO_EMPTY) ?: []);
    $limit = $given !== ""
      ? (int) $given
      : ($picked_n > 0 || trim((string) $a["more"]) !== "" ? self::MAX : 3);
    $limit = max(1, min(self::MAX, $limit));
    $ids = self::resolve((string) $a["ids"], (string) $a["cat"], $limit, (string) $a["more"]);
    if ($ids === []) {
      return "";
    }

    self::assets();

    ob_start();
    Mod::part("PillarProducts/view", "", [
      "ids" => $ids,
      "note" => (string) $a["note"],
      "more" => self::more_url((string) $a["more"], (string) $a["cat"]),
    ]);

    return trim((string) ob_get_clean());
  }

  public static function assets(): void
  {
    if (class_exists(\TWODT\Modules\Shop\Logic::class)) {
      \TWODT\Modules\Shop\Logic::card_assets();
      \TWODT\Modules\Shop\Logic::actions_assets();
    }
  }

  /** @return array<int,int> */
  private static function resolve(string $ids_raw, string $cat_raw, int $limit, string $more = ""): array
  {
    $picked = [];
    $spare = [];
    foreach (preg_split('/[^\d]+/', $ids_raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $chunk) {
      $id = (int) $chunk;
      if ($id > 0 && get_post_type($id) === "product" && get_post_status($id) === "publish") {
        if (get_post_meta($id, "_stock_status", true) === "outofstock") {
          $spare[] = $id;
        } else {
          $picked[] = $id;
        }
      }
    }

    $slugs = array_values(array_filter(array_map("trim", explode(",", $cat_raw))));
    if ($slugs === [] && $more !== "") {
      $path = trim((string) wp_parse_url($more, PHP_URL_PATH), "/");
      $last = $path !== "" ? basename($path) : "";
      if ($last !== "" && term_exists(sanitize_title(urldecode($last)), "product_cat")) {
        $slugs = [sanitize_title(urldecode($last))];
      }
    }
    if ($slugs !== [] && count($picked) < $limit) {
      $args = [
        "post_type" => "product",
        "post_status" => "publish",
        "posts_per_page" => $limit - count($picked),
        "fields" => "ids",
        "ignore_sticky_posts" => true,
        "post__not_in" => array_merge($picked, $spare),
        "meta_query" => [["key" => "_stock_status", "value" => "outofstock", "compare" => "!="]],
        "tax_query" => [
          [
            "taxonomy" => "product_cat",
            "field" => "slug",
            "terms" => $slugs,
            "include_children" => true,
          ],
        ],
        /* پرفروش اول؛ فروشگاه تازه که آمار ندارد، تازه‌ترین‌ها بالا می‌آیند.
           ترتیب الفبایی بدترین حالت است — لوازم جانبی سرِ فهرست می‌نشینند. */
        "meta_key" => "total_sales",
        "orderby" => ["meta_value_num" => "DESC", "date" => "DESC"],
        "suppress_filters" => false,
        "twodt_stock_last" => true,
      ];
      $picked = array_merge($picked, get_posts($args));
    }

    $live = array_slice(array_values(array_unique(array_map("intval", $picked))), 0, $limit);
    $pad = max(0, min(3, $limit) - count($live));
    $ids = array_merge($live, array_slice(array_map("intval", $spare), 0, $pad));
    if (!class_exists(\TWODT\Modules\Shop\Filters::class)) {
      return $ids;
    }
    \TWODT\Modules\Shop\Tile::warm_ids($ids);
    $products = array_values(array_filter(array_map("wc_get_product", $ids)));

    return array_map(
      static fn(\WC_Product $p): int => $p->get_id(),
      \TWODT\Modules\Shop\Filters::stock_last_products($products),
    );
  }

  private static function more_url(string $more, string $cat_raw): string
  {
    if ($more !== "") {
      /* نشانی نسبی هم پذیرفته می‌شود — نوشتن /shop/... در متن راحت‌تر از آدرس کامل است */
      if (filter_var($more, FILTER_VALIDATE_URL)) {
        return $more;
      }
      if (str_starts_with($more, "/")) {
        return home_url($more);
      }
    }
    $slugs = array_values(array_filter(array_map("trim", explode(",", $cat_raw))));
    if (count($slugs) !== 1) {
      return "";
    }
    $term = get_term_by("slug", $slugs[0], "product_cat");
    if (!$term instanceof \WP_Term) {
      return "";
    }
    $link = get_term_link($term);

    return is_string($link) ? $link : "";
  }

  /** یک مشخصه‌ی کوتاه زیر نام کالا — همان چیزی که خریدار با آن مقایسه می‌کند */
  public static function hint(int $product_id): string
  {
    $specs = json_decode((string) get_post_meta($product_id, "_twodt_specs", true), true);
    $cat = json_decode((string) get_post_meta($product_id, "_twodt_specs_catalog", true), true);
    $all = array_merge(is_array($specs) ? $specs : [], is_array($cat) ? $cat : []);
    foreach (["تعداد نفر", "ظرفیت", "لومن", "ستون آب", "وزن", "جنس"] as $key) {
      $val = trim((string) ($all[$key] ?? ""));
      if ($val !== "") {
        return $val;
      }
    }

    return "";
  }
}
