<?php
/**
 * Title: North Loom home
 * Slug: agwp-north/home
 * Categories: agwp-shop
 * Inserter: no
 *
 * @package AgwpNorth
 */

$shop  = esc_url( home_url( '/shop/' ) );
$hero  = esc_url( agwp_shop_asset( 'images/hero.webp' ) );
$story = esc_url( agwp_shop_asset( 'images/story.webp' ) );
?>
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"1240px"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--40)">
<!-- wp:heading {"level":1,"align":"wide","className":"agwp-giant"} -->
<h1 class="wp-block-heading alignwide agwp-giant">Woven for<br>slow homes.</h1>
<!-- /wp:heading -->
<!-- wp:columns {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|40"}}}} -->
<div class="wp-block-columns alignwide" style="margin-top:var(--wp--preset--spacing--40)">
<!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%">
<!-- wp:paragraph {"className":"agwp-eyebrow","textColor":"muted"} -->
<p class="agwp-eyebrow has-muted-color has-text-color">Sofia · Linen and wool</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size">Textiles from three weaving mills in Bulgaria and Lithuania. Fewer things, made to last, and returns within 60 days, opened or not.</p>
<!-- /wp:paragraph -->
<!-- wp:paragraph -->
<p><a href="<?php echo $shop; ?>">Shop the collection →</a></p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:column -->
</div>
<!-- /wp:columns -->
</div>
<!-- /wp:group -->

<!-- wp:image {"align":"full","sizeSlug":"full","linkDestination":"none","className":"agwp-hero-image"} -->
<figure class="wp-block-image alignfull size-full agwp-hero-image"><img src="<?php echo $hero; ?>" alt="A calm Scandinavian bedroom with folded white and grey linen and a grey wool throw on a low bed" srcset="<?php echo esc_attr( agwp_shop_hero_srcset() ); ?>" sizes="100vw" fetchpriority="high" width="1920" height="1080"/></figure>
<!-- /wp:image -->

<!-- wp:group {"align":"full","className":"agwp-reveal","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained","contentSize":"1240px"}} -->
<div class="wp-block-group alignfull agwp-reveal" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)">
<!-- wp:group {"align":"wide","className":"agwp-rule","layout":{"type":"flex","justifyContent":"space-between","verticalAlignment":"bottom"}} -->
<div class="wp-block-group alignwide agwp-rule">
<!-- wp:heading {"fontSize":"x-large"} -->
<h2 class="wp-block-heading has-x-large-font-size">Collection</h2>
<!-- /wp:heading -->
<!-- wp:paragraph {"className":"agwp-eyebrow"} -->
<p class="agwp-eyebrow"><a href="<?php echo $shop; ?>">All products</a></p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
<!-- wp:html -->
<div class="alignwide agwp-products"><?php echo do_shortcode( '[products limit="4" columns="4" orderby="date" order="DESC"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
<!-- /wp:html -->
</div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","backgroundColor":"contrast","textColor":"base","className":"agwp-reveal","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}},"elements":{"link":{"color":{"text":"var:preset|color|base"}}}},"layout":{"type":"constrained","contentSize":"1240px"}} -->
<div class="wp-block-group alignfull agwp-reveal has-base-color has-contrast-background-color has-text-color has-background has-link-color" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"left":"var:preset|spacing|60"}}}} -->
<div class="wp-block-columns alignwide">
<!-- wp:column {"width":"40%"} -->
<div class="wp-block-column" style="flex-basis:40%">
<!-- wp:paragraph {"className":"agwp-eyebrow","textColor":"stone"} -->
<p class="agwp-eyebrow has-stone-color has-text-color">Agent-ready</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:heading {"fontSize":"x-large"} -->
<h2 class="wp-block-heading has-x-large-font-size">Your AI can shop here. You still decide.</h2>
<!-- /wp:heading -->
<!-- wp:paragraph {"textColor":"stone","fontSize":"large"} -->
<p class="has-stone-color has-text-color has-large-font-size">North Loom publishes an open agent network. Ask our assistant, or let your own agent compare us with other shops. Nothing goes into your cart without your yes.</p>
<!-- /wp:paragraph -->
<!-- wp:buttons -->
<div class="wp-block-buttons">
<!-- wp:button {"backgroundColor":"base","textColor":"contrast"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-contrast-color has-base-background-color has-text-color has-background wp-element-button" href="#assistant">Ask North Loom</a></div>
<!-- /wp:button -->
</div>
<!-- /wp:buttons -->
</div>
<!-- /wp:column -->
</div>
<!-- /wp:columns -->
</div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","className":"agwp-reveal","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained","contentSize":"1240px"}} -->
<div class="wp-block-group alignfull agwp-reveal" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)">
<!-- wp:columns {"verticalAlignment":"center","align":"wide","style":{"spacing":{"blockGap":{"left":"var:preset|spacing|60"}}}} -->
<div class="wp-block-columns alignwide are-vertically-aligned-center">
<!-- wp:column {"verticalAlignment":"center","width":"50%"} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:50%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full"><img src="<?php echo $story; ?>" alt="A grey lambswool throw folded on a concrete surface" loading="lazy" width="1024" height="1280"/></figure>
<!-- /wp:image -->
</div>
<!-- /wp:column -->
<!-- wp:column {"verticalAlignment":"center"} -->
<div class="wp-block-column is-vertically-aligned-center">
<!-- wp:list {"className":"agwp-facts"} -->
<ul class="wp-block-list agwp-facts">
<!-- wp:list-item -->
<li><strong>1–3 days</strong> EU delivery</li>
<!-- /wp:list-item -->
<!-- wp:list-item -->
<li><strong>Free</strong> shipping over $60</li>
<!-- /wp:list-item -->
<!-- wp:list-item -->
<li><strong>60 days</strong> to return, opened too</li>
<!-- /wp:list-item -->
<!-- wp:list-item -->
<li><strong>3 mills</strong> in Bulgaria and Lithuania</li>
<!-- /wp:list-item -->
</ul>
<!-- /wp:list -->
</div>
<!-- /wp:column -->
</div>
<!-- /wp:columns -->
</div>
<!-- /wp:group -->
