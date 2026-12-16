<?php
/**
 * Bundle offer: on the cart page, above "Proceed to checkout", offer a discounted product
 * based on what's in the cart. Set up per product in the "Bundle offer" fields
 * (acf/group_6710c3a5b7d21.json): an offered product and a backup product, each with
 * its own message and discount %.
 *
 * Rules:
 * - Only one offer shows: the first cart item (in cart order) that has a usable offer.
 * - The offered product is skipped if it has no discount set, is already in the cart, can't be
 *   bought, is variable, or a logged-in customer has already bought it. Then the backup is tried.
 * - Only one bundled item per cart. Once one is added, no further offer shows.
 * - The discount is rechecked on every cart calculation: if the product that triggered it
 *   leaves the cart, the bundled item goes back to full price.
 * - Coupons don't apply to a discounted bundled item.
 */

if ( ! function_exists( 'WC' ) ) {
    return;
}

/**
 * ACF field names for each offer slot.
 */
function commons_bundle_slot_fields( $slot ) {
    if ( 'backup' === $slot ) {
        return array(
            'product'  => 'bundle_offer_backup_product',
            'message'  => 'bundle_offer_backup_message',
            'discount' => 'bundle_offer_backup_discount',
        );
    }
    return array(
        'product'  => 'bundle_offer_product',
        'message'  => 'bundle_offer_message',
        'discount' => 'bundle_offer_discount',
    );
}

/**
 * Discount % for a trigger product's offer slot ('primary' or 'backup'), or 0 if none is set.
 * Clamped to 0–100.
 */
function commons_bundle_discount( $trigger_id, $slot = 'primary' ) {
    $fields   = commons_bundle_slot_fields( $slot );
    $discount = (float) get_field( $fields['discount'], $trigger_id );
    return max( 0, min( 100, $discount ) );
}

/**
 * "50" instead of "50.00", "12.5" stays "12.5".
 */
function commons_bundle_format_discount( $discount ) {
    return rtrim( rtrim( number_format( (float) $discount, 2, '.', '' ), '0' ), '.' );
}

/**
 * The discounted price of an offer, as the customer will see it in the cart
 * (same calculation as commons_bundle_apply_prices, with the store's tax display setting).
 */
function commons_bundle_offer_price( $offer ) {
    $base = (float) $offer['product']->get_price();
    return wc_get_price_to_display( $offer['product'], array( 'price' => $base * ( 100 - $offer['discount'] ) / 100 ) );
}

/**
 * Where the offer links to. Videos (product category "Paid Videos") open their popout on the
 * home page, e.g. /?pop=videos&post_id=8276. The post is found from the product's first
 * Checkout link (the same link the thank-you page's Watch Now button uses). Everything else,
 * or a video whose post can't be found, goes to the product page.
 */
function commons_bundle_product_link( $product ) {
    $product_id = $product->get_id();

    if ( has_term( array( 'Paid Videos', 'paid-videos' ), 'product_cat', $product_id ) ) {
        $links = get_field( 'checkout_links', $product_id );
        $link  = ! empty( $links[0]['link'] ) ? $links[0]['link'] : '';

        if ( $link ) {
            // The link may already be a popout URL (?post_id=...) or the video post's own URL
            $query = array();
            wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $query );
            $post_id = ! empty( $query['post_id'] ) ? absint( $query['post_id'] ) : url_to_postid( $link );

            if ( $post_id ) {
                return add_query_arg(
                    array(
                        'pop'     => 'videos',
                        'post_id' => $post_id,
                    ),
                    home_url( '/' )
                );
            }
        }
    }

    return $product->get_permalink();
}

/**
 * The product to offer, or false if it can't be offered to this customer right now.
 */
function commons_bundle_eligible_product( $product_id, $in_cart_ids ) {
    $product_id = absint( $product_id );
    if ( ! $product_id ) {
        return false;
    }
    $product = wc_get_product( $product_id );
    // Variable products need options chosen, which a one-click button can't do
    if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() || $product->is_type( 'variable' ) ) {
        return false;
    }
    if ( in_array( $product->get_id(), $in_cart_ids, true ) ) {
        return false;
    }
    // Already owned. Only possible to check for logged-in customers.
    if ( is_user_logged_in() && wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) {
        return false;
    }
    return $product;
}

/**
 * The offer to show for the current cart, or null.
 * Returns array( 'trigger_id', 'slot', 'product', 'discount', 'message' ).
 */
function commons_get_bundle_offer() {
    if ( ! WC()->cart ) {
        return null;
    }
    $items = WC()->cart->get_cart();

    $in_cart_ids = array();
    foreach ( $items as $item ) {
        // One bundled item per cart
        if ( ! empty( $item['commons_bundle'] ) ) {
            return null;
        }
        $in_cart_ids[] = (int) $item['product_id'];
        if ( ! empty( $item['variation_id'] ) ) {
            $in_cart_ids[] = (int) $item['variation_id'];
        }
    }

    foreach ( $items as $item ) {
        $trigger_id = (int) $item['product_id'];
        foreach ( array( 'primary', 'backup' ) as $slot ) {
            $discount = commons_bundle_discount( $trigger_id, $slot );
            if ( ! $discount ) {
                continue;
            }
            $fields  = commons_bundle_slot_fields( $slot );
            $product = commons_bundle_eligible_product( get_field( $fields['product'], $trigger_id ), $in_cart_ids );
            if ( $product ) {
                return array(
                    'trigger_id' => $trigger_id,
                    'slot'       => $slot,
                    'product'    => $product,
                    'discount'   => $discount,
                    'message'    => (string) get_field( $fields['message'], $trigger_id ),
                );
            }
        }
    }
    return null;
}

/**
 * Discount % currently earned by a cart line: 0 unless it's a bundled item
 * and the product that triggered it is still in the cart.
 */
function commons_bundle_line_discount( $cart_item ) {
    if ( empty( $cart_item['commons_bundle']['trigger'] ) || ! WC()->cart ) {
        return 0;
    }
    $trigger_id = (int) $cart_item['commons_bundle']['trigger'];
    $slot       = ( isset( $cart_item['commons_bundle']['slot'] ) && 'backup' === $cart_item['commons_bundle']['slot'] ) ? 'backup' : 'primary';
    foreach ( WC()->cart->get_cart() as $item ) {
        if ( empty( $item['commons_bundle'] ) && (int) $item['product_id'] === $trigger_id ) {
            return commons_bundle_discount( $trigger_id, $slot );
        }
    }
    return 0;
}

/**
 * Show the offer above the "Proceed to checkout" button (which WooCommerce adds at priority 20).
 */
add_action( 'woocommerce_proceed_to_checkout', 'commons_bundle_render_offer', 5 );
function commons_bundle_render_offer() {
    $offer = commons_get_bundle_offer();
    if ( ! $offer ) {
        return;
    }
    $product = $offer['product'];
    $link    = commons_bundle_product_link( $product );
    ?>
    <div class="commons-bundle-offer">
        <a class="commons-bundle-offer-thumb" href="<?php echo esc_url( $link ); ?>" aria-hidden="true" tabindex="-1">
            <?php echo $product->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </a>
        <div class="commons-bundle-offer-body">
            <?php if ( $offer['message'] ) : ?>
                <div class="commons-bundle-offer-message"><?php echo nl2br( esc_html( $offer['message'] ) ); ?></div>
            <?php endif; ?>
            <form class="commons-bundle-offer-form" method="post" action="<?php echo esc_url( wc_get_cart_url() ); ?>">
                <span class="commons-bundle-offer-text">
                    Would you like to add <a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
                    for <?php echo wp_kses_post( wc_price( commons_bundle_offer_price( $offer ) ) ); ?>?
                </span>
                <?php wp_nonce_field( 'commons_bundle_add', 'commons_bundle_nonce' ); ?>
                <input type="hidden" name="commons_bundle_slot" value="<?php echo esc_attr( $offer['slot'] ); ?>">
                <button type="submit" class="button" name="commons_bundle_add" value="<?php echo esc_attr( $offer['trigger_id'] ); ?>">Add</button>
            </form>
        </div>
    </div>
    <?php
}

/**
 * Handle the "Add" button. The offer is worked out again here from the cart,
 * so the discount can't be applied to anything the cart doesn't qualify for.
 */
add_action( 'wp_loaded', 'commons_bundle_handle_add', 25 );
function commons_bundle_handle_add() {
    if ( empty( $_POST['commons_bundle_add'] ) || ! WC()->cart ) {
        return;
    }
    $redirect = wc_get_cart_url();

    $nonce = isset( $_POST['commons_bundle_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['commons_bundle_nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'commons_bundle_add' ) ) {
        wc_add_notice( 'Sorry, that offer expired. Please try again.', 'error' );
        wp_safe_redirect( $redirect );
        exit;
    }

    $offer      = commons_get_bundle_offer();
    $trigger_id = absint( wp_unslash( $_POST['commons_bundle_add'] ) );
    $slot       = isset( $_POST['commons_bundle_slot'] ) ? sanitize_key( wp_unslash( $_POST['commons_bundle_slot'] ) ) : '';

    if ( $offer && $offer['trigger_id'] === $trigger_id && $offer['slot'] === $slot ) {
        $added = WC()->cart->add_to_cart(
            $offer['product']->get_id(),
            1,
            0,
            array(),
            array(
                'commons_bundle' => array(
                    'trigger' => $trigger_id,
                    'slot'    => $offer['slot'],
                ),
            )
        );
        if ( $added ) {
            wc_add_notice( sprintf(
                '%s was added to your cart for %s.',
                esc_html( $offer['product']->get_name() ),
                wp_kses_post( wc_price( commons_bundle_offer_price( $offer ) ) )
            ) );
        }
    } else {
        wc_add_notice( 'That offer is no longer available.', 'notice' );
    }

    wp_safe_redirect( $redirect );
    exit;
}

/**
 * Apply the discount. Always works from the product's real price, so repeated
 * calculations never stack the discount.
 */
add_action( 'woocommerce_before_calculate_totals', 'commons_bundle_apply_prices', 20 );
function commons_bundle_apply_prices( $cart ) {
    if ( is_admin() && ! wp_doing_ajax() ) {
        return;
    }
    foreach ( $cart->get_cart() as $item ) {
        if ( empty( $item['commons_bundle'] ) ) {
            continue;
        }
        $original = wc_get_product( $item['data']->get_id() );
        if ( ! $original ) {
            continue;
        }
        $base     = (float) $original->get_price();
        $discount = commons_bundle_line_discount( $item );
        $item['data']->set_price( $base * ( 100 - $discount ) / 100 );
    }
}

/**
 * Cart price column: original price crossed out next to the discounted one.
 */
add_filter( 'woocommerce_cart_item_price', 'commons_bundle_cart_item_price', 10, 2 );
function commons_bundle_cart_item_price( $price_html, $cart_item ) {
    if ( ! commons_bundle_line_discount( $cart_item ) ) {
        return $price_html;
    }
    $original = wc_get_product( $cart_item['data']->get_id() );
    if ( ! $original ) {
        return $price_html;
    }
    return wc_format_sale_price( wc_get_price_to_display( $original ), wc_get_price_to_display( $cart_item['data'] ) );
}

/**
 * "Bundle discount: 50% off" under the item name in the cart and at checkout.
 */
add_filter( 'woocommerce_get_item_data', 'commons_bundle_item_data', 10, 2 );
function commons_bundle_item_data( $item_data, $cart_item ) {
    $discount = commons_bundle_line_discount( $cart_item );
    if ( $discount ) {
        $item_data[] = array(
            'key'   => 'Bundle discount',
            'value' => commons_bundle_format_discount( $discount ) . '% off',
        );
    }
    return $item_data;
}

/**
 * Keep the bundled item at quantity 1 (no quantity box), so the discount covers one copy.
 */
add_filter( 'woocommerce_cart_item_quantity', 'commons_bundle_cart_item_quantity', 10, 3 );
function commons_bundle_cart_item_quantity( $quantity_html, $cart_item_key, $cart_item ) {
    return empty( $cart_item['commons_bundle'] ) ? $quantity_html : '1';
}

/**
 * Coupons skip a discounted bundled item. WooCommerce's "exclude sale items" setting
 * doesn't catch it, because this discount isn't a WooCommerce sale price.
 */
add_filter( 'woocommerce_coupon_is_valid_for_product', 'commons_bundle_coupon_valid', 10, 4 );
function commons_bundle_coupon_valid( $valid, $product, $coupon, $values ) {
    if ( is_array( $values ) && commons_bundle_line_discount( $values ) ) {
        return false;
    }
    return $valid;
}

/**
 * Record the discount on the order line, so it's visible in the order admin and emails.
 */
add_action( 'woocommerce_checkout_create_order_line_item', 'commons_bundle_order_line_meta', 10, 3 );
function commons_bundle_order_line_meta( $item, $cart_item_key, $values ) {
    $discount = commons_bundle_line_discount( $values );
    if ( $discount ) {
        $item->add_meta_data( 'Bundle discount', commons_bundle_format_discount( $discount ) . '% off' );
    }
}
