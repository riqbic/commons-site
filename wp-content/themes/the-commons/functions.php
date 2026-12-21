<?php
add_action('wp_enqueue_scripts','commons_theme_assets');
function commons_theme_assets() {
    $version = '1.72'; //For cache busting css/js
    //Theme CSS
    wp_enqueue_style( 'style', get_stylesheet_uri(), false, $version, 'all' );
    //Theme JS
	wp_enqueue_script( 'commons-main', get_template_directory_uri().'/js/commons-js-main.js', array(), $version, true );
    $is_home = false;
    if(is_home() || is_front_page()) {
        $is_home = true;
    }
    $commons_main_args = array( 
        'blog_url' => home_url('/'),
        'current_url' => get_permalink(),
        'is_home' => $is_home
    );
    wp_localize_script( 'commons-main', 'commons_main', $commons_main_args );
    
    //Home js
    wp_register_script( 'commons-home', get_template_directory_uri().'/js/home.js', array('jquery'), $version, true );
    if(is_home() || is_front_page()) {
        wp_enqueue_script( 'commons-home' );
        // Popouts can contain Product Box blocks with variation dropdowns; the script must already be on the page
        wp_enqueue_script( 'wc-add-to-cart-variation' );
        $localized = array( 
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'blog_url' => home_url('/'),
        );
        wp_localize_script( 'commons-home', 'home_js', $localized );
    }
    if(is_home() || is_front_page() || is_single()) {
        wp_enqueue_script( 'comment-reply' );
    }
    if ( is_page_template( 'page-pie-chart.php' ) ) {
        wp_enqueue_script( 'pie-chart' );
        wp_enqueue_style( 'pie-chart-style' );
    }
    //Comic
    wp_register_script( 'commons-comic', get_template_directory_uri().'/js/commons-comic.js', array('jquery'), $version, true );

    // Pie chart feature
    wp_register_script( 'pie-chart', get_template_directory_uri().'/js/pie-chart.js', array(), $version, true );
    wp_register_style( 'pie-chart-style', get_template_directory_uri() . '/css/pie-chart.css', array(), $version );

    //Slick slider
    wp_register_script( 'slick-js', get_template_directory_uri().'/includes/slick/slick.js', array('jquery'), '1.8.1', true );
    wp_register_style( 'slick-css', get_template_directory_uri().'/includes/slick/slick.css', array(), '1.8.1' );

    //Hover image text (posts and popouts)
    wp_enqueue_script( 'commons-hover-image', get_template_directory_uri().'/js/hover-image.js', array(), filemtime( get_template_directory().'/js/hover-image.js' ), true );
}

/**
 * Hover image: toolbar button in the block editor (js/hover-image-editor.js)
 */
add_action( 'enqueue_block_editor_assets', 'commons_hover_image_editor_script' );
function commons_hover_image_editor_script() {
    wp_enqueue_script(
        'commons-hover-image-editor',
        get_template_directory_uri().'/js/hover-image-editor.js',
        array( 'wp-rich-text', 'wp-block-editor', 'wp-element', 'wp-components' ),
        filemtime( get_template_directory().'/js/hover-image-editor.js' ),
        true
    );
}

/**
 * Hover image: editor styling. enqueue_block_assets also reaches the editor's content iframe.
 */
add_action( 'enqueue_block_assets', 'commons_hover_image_editor_style' );
function commons_hover_image_editor_style() {
    if ( is_admin() ) {
        wp_enqueue_style(
            'commons-hover-image-editor',
            get_template_directory_uri().'/css/hover-image-editor.css',
            array(),
            filemtime( get_template_directory().'/css/hover-image-editor.css' )
        );
    }
}

/**
 * Remove related products output
 */
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );

/**
 * Remove "Add to cart" button from shop/archive pages
 */
remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10 );

/**
 * Product listings: show the product's first gallery image on hover (crossfade in CSS).
 * Applies wherever WooCommerce's product loop is used (home page shop preview, /shop, categories, popout sidebar),
 * except on single product, cart, and checkout pages. Products without a gallery image are unchanged.
 */
remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10 );
add_action( 'woocommerce_before_shop_loop_item_title', 'commons_loop_product_thumbnail_with_hover', 10 );
function commons_loop_product_thumbnail_with_hover() {
    global $product;
    $thumbnail = woocommerce_get_product_thumbnail();

    $gallery_ids = $product ? $product->get_gallery_image_ids() : array();
    // No hover image for sold-out products, or on single product / cart / checkout pages
    if ( empty( $gallery_ids ) || ! $product->is_in_stock() || is_product() || is_cart() || is_checkout() ) {
        echo $thumbnail;
        return;
    }

    $hover_image = wp_get_attachment_image( $gallery_ids[0], 'woocommerce_thumbnail', false, array(
        'class'       => 'product-hover-image',
        'alt'         => '',
        'aria-hidden' => 'true',
        'loading'     => 'lazy',
    ) );

    echo '<div class="product-image-wrap">' . $thumbnail . $hover_image . '</div>';
}

/**
 * Add "sold-out" class to out-of-stock products on shop pages
 */
add_filter( 'woocommerce_post_class', 'add_sold_out_class_to_products', 10, 2 );
function add_sold_out_class_to_products( $classes, $product ) {
    if ( ! $product->is_in_stock() ) {
        $classes[] = 'sold-out';
    }
    return $classes;
}

/**
 * Replace price with "SOLD OUT" for out-of-stock products on shop pages
 */
add_filter( 'woocommerce_get_price_html', 'replace_price_with_sold_out', 10, 2 );
function replace_price_with_sold_out( $price, $product ) {
    // Product Box blocks set commons_rendering_product_box while rendering (they can appear in popouts, which load over AJAX)
    $in_product_box = ! empty( $GLOBALS['commons_rendering_product_box'] );
    if ( ! $product->is_in_stock() && ( $in_product_box || ( ! is_admin() && ( is_shop() || is_product_category() || is_product_tag() || is_front_page() ) ) ) ) {
        return '<span class="sold-out-text">SOLD OUT</span>';
    }
    return $price;
}

/**
 * Remove the "Continue shopping" button from the added-to-cart notice.
 * WooCommerce only shows it when "Redirect to the cart page after successful addition" is on.
 * Targets the link inside this one message, because .wc-forward is also used by "Proceed to checkout", "View cart", etc.
 */
add_filter( 'wc_add_to_cart_message_html', 'commons_remove_continue_shopping_link' );
function commons_remove_continue_shopping_link( $message ) {
    if ( 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
        $message = trim( preg_replace( '/<a [^>]*class="[^"]*wc-forward[^"]*"[^>]*>.*?<\/a>/s', '', $message ) );
    }
    return $message;
}

/**
 * Popout sidebar: random mix of in-stock, catalog-visible products and posts from the videos category.
 * Products render with WooCommerce's loop template (image, title, price), same as the home page shop preview.
 * Videos render as .blog-item so home.js still loads them into the popout on click.
 */
function commons_popout_sidebar_items( $product_count = 4, $video_count = 6 ) {
    $product_ids = array();
    if ( function_exists( 'wc_get_product_visibility_term_ids' ) ) {
        $visibility    = wc_get_product_visibility_term_ids();
        $exclude_terms = array_filter( array( $visibility['exclude-from-catalog'], $visibility['outofstock'] ) );
        $product_args  = array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $product_count,
            'orderby'        => 'rand',
            'fields'         => 'ids',
        );
        if ( $exclude_terms ) {
            $product_args['tax_query'] = array(
                array(
                    'taxonomy' => 'product_visibility',
                    'field'    => 'term_taxonomy_id',
                    'terms'    => $exclude_terms,
                    'operator' => 'NOT IN',
                ),
            );
        }
        $product_ids = get_posts( $product_args );
    }

    $video_ids = get_posts( array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => $video_count,
        'category_name'  => 'videos',
        'orderby'        => 'rand',
        'fields'         => 'ids',
    ) );

    $item_ids = array_merge( $product_ids, $video_ids );
    if ( empty( $item_ids ) ) {
        echo '<p>There are no posts to show right now.</p>';
        return;
    }
    shuffle( $item_ids );

    $items_query = new WP_Query( array(
        'post_type'           => array( 'post', 'product' ),
        'post__in'            => $item_ids,
        'orderby'             => 'post__in',
        'posts_per_page'      => count( $item_ids ),
        'ignore_sticky_posts' => true,
    ) );

    if ( function_exists( 'wc_setup_loop' ) ) {
        wc_setup_loop( array( 'columns' => 1 ) );
    }

    $blog_item_count = 0;
    while ( $items_query->have_posts() ) {
        $items_query->the_post();
        if ( get_post_type() === 'product' ) { ?>
            <div class="woocommerce sidebar-product">
                <ul class="products columns-1">
                    <?php wc_get_template_part( 'content', 'product' ); ?>
                </ul>
            </div>
        <?php } else {
            ++$blog_item_count; ?>
            <div class="blog-item blog-item-<?php echo $blog_item_count; ?>" data-id="<?php echo get_the_ID(); ?>">
                <h2><?php the_title(); ?></h2>
                <div class="blog-thumbnail-container"><?php the_post_thumbnail( 'blog-thumbnail' ); ?></div>
                <div class="newsy"><?php the_excerpt(); ?></div>
                <div class="read-more">+ open +</div>
            </div>
        <?php }
    }

    wp_reset_postdata();
    if ( function_exists( 'wc_reset_loop' ) ) {
        wc_reset_loop();
    }
}

/**
 * Popouts load posts by AJAX, so CSS that blocks queue while rendering (e.g. WooCommerce's Single Product
 * block, column layout gaps) is never printed. This returns that CSS as HTML so home.js can add it to the popout.
 */
function commons_get_block_styles_since( $queue_before ) {
    $styles = wp_styles();
    $new_handles = array_diff( $styles->queue, $queue_before );

    ob_start();
    if ( $new_handles ) {
        // Prints <link> tags (plus any inline CSS) for these styles and their dependencies
        $styles->do_items( $new_handles );
    }
    // Layout CSS generated per block while rendering (e.g. .wp-container-* gap and alignment rules)
    if ( function_exists( 'wp_style_engine_get_stylesheet_from_context' ) ) {
        $support_css = wp_style_engine_get_stylesheet_from_context( 'block-supports', array( 'optimize' => true ) );
        if ( $support_css ) {
            echo '<style>' . $support_css . '</style>';
        }
    }
    return ob_get_clean();
}

/**
 * WooCommerce 11.1+ skips registering its block types on AJAX requests (see BlockRegistrationContext),
 * so WooCommerce blocks in a popout rendered empty. Register them on demand, the same way WooCommerce
 * does for product descriptions. Guarded so a future WooCommerce change just makes this do nothing.
 */
function commons_register_woocommerce_blocks_for_ajax() {
    if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Package' ) || ! class_exists( '\Automattic\WooCommerce\Blocks\BlockTypesController' ) ) {
        return;
    }
    $controller = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\BlockTypesController::class );
    if ( ! method_exists( $controller, 'register_blocks' ) ) {
        return;
    }
    if ( method_exists( $controller, 'register_blocks_has_run' ) && $controller->register_blocks_has_run() ) {
        return;
    }
    // admin-ajax counts as an admin request, where WooCommerce swaps each block's front-end CSS for one editor
    // stylesheet. Keep the front-end CSS so it's queued when the blocks render and sent back with the popout.
    remove_filter( 'block_type_metadata_settings', array( $controller, 'use_single_block_editor_style' ), 10 );
    $controller->register_blocks();
}

add_action( 'wp_ajax_nopriv_load_commons_blog_post', 'load_commons_blog_post' );
add_action( 'wp_ajax_load_commons_blog_post', 'load_commons_blog_post' );
function load_commons_blog_post($paged = NULL) {
    $post_id = $_GET['post_id'];
    $title = get_the_title($post_id);
    $author_id = get_post_field( 'post_author', $post_id );
    $author_name = get_the_author_meta( 'display_name', $author_id );
    $date = get_the_date("l F j, Y", $post_id);
    //WooCommerce doesn't register its blocks on AJAX requests anymore; do it so in-article products render
    commons_register_woocommerce_blocks_for_ajax();
    //Set up this post as the current post while rendering, so blocks that read it
    //(e.g. the Interview Title comment count) get this post and not nothing
    global $post;
    $post = get_post( absint( $post_id ) );
    if ( $post ) {
        setup_postdata( $post );
    }
    //Note which styles are queued before rendering, so we can send back the ones the post's blocks add
    $styles_before = wp_styles()->queue;
    $the_content = apply_filters('the_content', get_post_field('post_content', $post_id));
    $post_styles = commons_get_block_styles_since( $styles_before );
    wp_reset_postdata();

    //only display author and date for articles
    /*if( in_category(31, $post_id) ){
        $content = '<h3>'.$title.'</h3>'.'<div class="post-content">'.$content.'</div>'.'<div class="post-author italic">'.$author_name.'</div>'.'<div class="post-date italic">'.$date.'</div>';
    }
    else{
        $content = '<h3>'.$title.'</h3>'.'</div>'.'<div class="post-content">'.$content.'</div>';
    }*/
    
    //Start capturing output using output buffer. The comments template doesn't have a get_X equivalent so we output it and capture the output instead
    ob_start();
    $post_args = array(
        'p'	=> $post_id,
        'post_type'	=> 'post',
        'post_status' => 'publish',
    );
    $posts_query = new WP_Query( $post_args );
    if( $posts_query->have_posts() ) {
        while($posts_query->have_posts() ) {
            $posts_query->the_post(); 
            echo '<h4>'.$title.'</h4>';
            echo '<div class="post-content newsy">'.$the_content.'</div>';
            if( in_category(31, $post_id) ){
                echo '<div class="post-author italic">'.$author_name.'</div>';
                echo '<div class="post-date italic">'.$date.'</div>';
            }
            //Require comments, which can only be used on single and page tpl, https://stackoverflow.com/questions/4299093/wordpress-comments-template-not-working-on-ajax-call
            global $withcomments;
            $withcomments = true; 
            echo comments_template('',true);
        }
    } 
    //Reset query
    wp_reset_query();
  
    //Capture buffered content
    $content = ob_get_clean();
    
    echo json_encode(
        array(
            'post_content'  =>  $content,
            'post_styles'   =>  $post_styles,
            'post_title'    =>  $title,
            'post_author'   =>  $author_name,
            'post_date'     =>  $date
        )
    );
    wp_die();
}

add_action( 'init', 'register_acf_blocks' );
function register_acf_blocks() {
    register_block_type( __DIR__ . '/blocks/blog-caption' );
    register_block_type( __DIR__ . '/blocks/product-box' );
    register_block_type( __DIR__ . '/blocks/interview-title' );
}

//Remove admin bar for all users
add_filter('show_admin_bar', '__return_false');

//Add responsive videos in gutenberg
add_theme_support( 'responsive-embeds' );

//Add post thumbnails
add_theme_support( 'post-thumbnails' );

//Add ACF Options page 
if(function_exists('get_field')) {
    require( get_template_directory() .'/includes/acf.php' );
    //Cart page "add this video for X% off" offer (fields are set on each product)
    require( get_template_directory() .'/includes/bundle-offer.php' );
}

function get_latest_post_link(){
    global $post;
    $placeholder = $post;
    $args = array(
        'numberposts'     => 1,
        'offset'          => 0,
        'orderby'         => 'post_date',
        'order'           => 'DESC',
        'post_status'     => 'publish',
        'category_name'   => 'articles'  );
    $sorted_posts = get_posts( $args );
    $permalink = get_permalink($sorted_posts[0]->ID);
    $post = $placeholder;
    return $permalink;
}

//Add blocks category to Gutenberg
//Traditionally, you'd specify a priority like 10,20,30 but Genesis uses PHP_INT_MAX so we're using that
//If you want to put it below Genesis blocks, just change it to 99 or something
add_filter( 'block_categories_all','tcb_block_categories',PHP_INT_MAX);
function tcb_block_categories( $categories ) {
    //Create a new array for the category. 
    //We could append to the existing $categories array by entering $categories[] = array... but using array merge will make this the first category in the block selector, ie at the top
	$tcb_blocks[] = array(
		'slug'  => 'tcb-blocks',
		'title' => 'The Commons Boston'
	);
    $categories = array_merge($tcb_blocks,$categories);

	return $categories;
}

/**
 * Filter the default woocommerce memberships message
 */
function cb_memberships_thank_you_override(){
	//Change the message
    /*$thank_you_message = "My custom thank you message here." ;
	return $thank_you_message;*/
    //Stop the message entirely
    return false;
}
add_filter( 'woocommerce_memberships_thank_you_message', 'cb_memberships_thank_you_override' );

/**
 * Add extra links defined in the products
 */

 //FIVERR HERE
add_action('woocommerce_thankyou', 'custom_thankyou_page', 5);
function custom_thankyou_page($order_id) {
    // Get the order object
    $order = wc_get_order($order_id);

    // Initialize an empty array to store product links
    $product_links = array();

    // Loop through order items
    foreach ($order->get_items() as $item_id => $item) {
        $product_id = $item->get_product_id();
        $checkout_links = get_field('checkout_links', $product_id);

        if ($checkout_links) {
            foreach ($checkout_links as $link) {
                $title = esc_html($link['title']);
                $link_url = esc_url($link['link']);
                $product_links[] = '<a href="' . $link_url . '" title="' . $title . '">' . $title . '</a>';
                $product_urls[] = $link_url;
            }
        }
    }

    // Output the HTML for product links and the "Watch Now" button
    if (!empty($product_links)) {
        echo '<p class="thank-you-message-text">Your purchase gives you access to ' . implode(', ', $product_links) . '.</p>';
        // A single link styled as a button (a link nested inside <button> is invalid and kept link styling)
        echo '<a class="button watch-now-button" href="' . $product_urls[0] . '" title="Watch Now">Watch Now</a>';
    }
}

//auto complete virtual and downloadable orders
add_action('woocommerce_thankyou', 'wpd_autocomplete_virtual_orders', 10, 1 );
function wpd_autocomplete_virtual_orders( $order_id ) {
  
    if( ! $order_id ) return;
  
    // Get order
    $order = wc_get_order( $order_id );
  
    // get order items = each product in the order
    $items = $order->get_items();
  
    // Set variable
    $only_virtual = true;
  
    foreach ( $items as $item ) {
          
        // Get product object
        if ( isset($item['variation_id']) && ! empty($item['variation_id']) ) {
 
            $product = wc_get_product( $item['variation_id'] );
 
        } else {
 
            $product = wc_get_product( $item['product_id'] );
 
        }
 
        // Safety check
        if ( ! is_object($product) ) {
 
            return false;
 
        }
                 
        // Is virtual
        $is_virtual = $product->is_virtual();
  
        // Is_downloadable
        $is_downloadable = $product->is_downloadable();
  
        if ( ! $is_virtual && ! $is_downloadable  ) {
  
            $only_virtual = false;
  
        }
  
    }
  
    // true
    if ( $only_virtual ) {
  
        $order->update_status( 'completed' );
  
    }
 
}

/** Change comments heading */
add_filter( 'comment_form_defaults', 'commons_comment_form_title_reply' );
function commons_comment_form_title_reply( $defaults ) {  
    $defaults['title_reply'] = __( 'Leave a note!' );  
    return $defaults;
}

/** Ajax for comments, adapted from https://rudrastyh.com/wordpress/ajax-comments.html */
add_action( 'wp_ajax_commons_ajaxcomments', 'commons_submit_ajax_comment' ); // wp_ajax_{action} for registered user
add_action( 'wp_ajax_nopriv_commons_ajaxcomments', 'commons_submit_ajax_comment' ); // wp_ajax_nopriv_{action} for not registered users
function commons_submit_ajax_comment(){
	/*
	 * Wow, this cool function appeared in WordPress 4.4.0, before that my code was muuuuch mooore longer
	 *
	 * @since 4.4.0
	 */
	$comment = wp_handle_comment_submission( wp_unslash( $_POST ) );
	if ( is_wp_error( $comment ) ) {
		$error_data = intval( $comment->get_error_data() );
		if ( ! empty( $error_data ) ) {
			wp_die( '<p>' . $comment->get_error_message() . '</p>', __( 'Comment Submission Failure' ), array( 'response' => $error_data, 'back_link' => true ) );
		} else {
			wp_die( 'Unknown error' );
		}
	}
 
	/*
	 * Set Cookies
	 */
	$user = wp_get_current_user();
	do_action('set_comment_cookies', $comment, $user);
 
	/*
	 * If you do not like this loop, pass the comment depth from JavaScript code
	 */
	$comment_depth = 1;
	$comment_parent = $comment->comment_parent;
	while( $comment_parent ){
		$comment_depth++;
		$parent_comment = get_comment( $comment_parent );
		$comment_parent = $parent_comment->comment_parent;
	}
 
 	/*
 	 * Set the globals, so our comment functions below will work correctly
 	 */
	$GLOBALS['comment'] = $comment;
	$GLOBALS['comment_depth'] = $comment_depth;
	
	/*
	 * Here is the comment template, you can configure it for your website
	 * or you can try to find a ready function in your theme files
	 */
	$comment_html = '<li ' . comment_class('', null, null, false ) . ' id="comment-' . get_comment_ID() . '">
		<article class="comment-body" id="div-comment-' . get_comment_ID() . '">
			<footer class="comment-meta">
				<div class="comment-author vcard">
					' . get_avatar( $comment, 100 ) . '
					<b class="fn">' . get_comment_author_link() . '</b> <span class="says">says:</span>
				</div>
				<div class="comment-metadata">
					<a href="' . esc_url( get_comment_link( $comment->comment_ID ) ) . '">' . sprintf('%1$s at %2$s', get_comment_date(),  get_comment_time() ) . '</a>';
					
					if( $edit_link = get_edit_comment_link() )
						$comment_html .= '<span class="edit-link"><a class="comment-edit-link" href="' . $edit_link . '">Edit</a></span>';
					
				$comment_html .= '</div>';
				if ( $comment->comment_approved == '0' )
					$comment_html .= '<p class="comment-awaiting-moderation">Your comment is awaiting moderation.</p>';

			$comment_html .= '</footer>
			<div class="comment-content">' . apply_filters( 'comment_text', get_comment_text( $comment ), $comment ) . '</div>
		</article>
	</li>';
	echo $comment_html;

	die();
	
}

add_filter('comment_form_logged_in','commons_comment_form_logged_in');
function commons_comment_form_logged_in($args_logged_in) {
    $args_logged_in = 'Gregg';
    global $current_user;
    wp_get_current_user();
    $args_logged_in = 'Logged in as '. $current_user->display_name.'.';
    $args_logged_in .= ' <a href="'.wp_logout_url().'">Log out?</a>';
    return $args_logged_in;
}

//facebook feature image set

// function add_open_graph_tags() {
//     echo '<meta property="og:title" content="' . get_the_title() . '" />' . "\n";
//     echo '<meta property="og:description" content="' . get_the_excerpt() . '" />' . "\n";

//     // Check if a featured image is set, otherwise, use the default image
//     if (has_post_thumbnail()) {
//         $thumbnail = wp_get_attachment_image_src(get_post_thumbnail_id(), 'full');
//         echo '<meta property="og:image" content="' . esc_url($thumbnail[0]) . '" />' . "\n";
//     } else {
//         // Use your default image URL
//         echo '<meta property="og:image" content="https://thecommons.boston/wp-content/uploads/2023/06/JOD_group_pallets-scaled-e1686195668487.jpg" />' . "\n";
//     }
// }

// add_action('wp_head', 'add_open_graph_tags');

function add_open_graph_tags() {
    echo '<meta property="og:title" content="The Commons" />' . "\n";
    echo '<meta property="og:description" content="By the People, for the People." />' . "\n";
    echo '<meta property="og:image" content="https://thecommons.boston/wp-content/uploads/2023/06/JOD_group_pallets-scaled-e1686195668487.jpg" />' . "\n";
}
add_action('wp_head', 'add_open_graph_tags');

add_action( 'init', 'wk_custom_endpoint' );
function wk_custom_endpoint() {
    add_rewrite_endpoint( 'my-videos', EP_ROOT | EP_PAGES );
}

add_action( "woocommerce_account_my-videos_endpoint", 'my_courses_tab_content');
function my_courses_tab_content() {
    $user = wp_get_current_user();
    $user_id = $user->ID;
    $customer_orders = wc_get_orders(
        array(
            'type'        => 'shop_order',
            'limit'       => - 1,
            'customer_id' => $user_id,
            'status'      => 'completed',
        )
    );
    if(empty($customer_orders)) {
        echo 'You have not purchased any videos.';
    } else {
        echo '<div class="archive-grid">';
        $purchased_products = array();
        foreach($customer_orders as $order) {
            foreach ( $order->get_items() as $item_id => $item ) {
                $product_id = $item->get_product_id();
                if(!in_array($product_id,$purchased_products)) {
                    $purchased_products[] = $product_id;
                    $checkout_links = get_field('checkout_links', $product_id);
                    $image = wp_get_attachment_image_src( get_post_thumbnail_id( $product_id ), 'single-post-thumbnail' );
                    if ($checkout_links) {
                        foreach ($checkout_links as $link) {
                            $title = esc_html($link['title']);
                            $link_url = esc_url($link['link']);
                            //echo '<li class="my-videos-item"><a href="' . $link_url . '" title="' . $title . '">' . '<img src="' . $image[0] . '">' . '</a></li>';
                            echo '<div class="archive-item">';
                                echo '<a class="archive-link" href="'.$link_url.'" title="'.$title.'">';
                                    echo '<div class="image"><img src="' . $image[0] . '" /></div>';
                                    echo '<h2 class="title">'.$title.'</h2>';
                                echo '</a>';
                            echo '</div>';
                        }
                    }
                }
            }
        }
        echo '</div>';
    }
}


add_filter( 'woocommerce_account_menu_items', 'wk_new_menu_items' );
function wk_new_menu_items( $items ) {
    unset($items['dashboard']);
    $new_item = array('my-videos' => 'My Videos');
    $items = array_merge($new_item, $items);
    //$items[ 'my-videos' ] = __( 'My Videos', 'webkul' );
    return $items;
}

add_action('woocommerce_before_cart', 'common_open_grid');
add_action('woocommerce_checkout_before_customer_details','common_open_grid', 20);
function common_open_grid() {
    echo '<div class="common-2-col-grid">';
}

add_action('woocommerce_checkout_before_customer_details','common_open_group_div', 21);
add_action('woocommerce_checkout_before_order_review_heading','common_open_group_div', 11);
add_action('woocommerce_checkout_before_order_review_heading','common_open_group_div', 11);
function common_open_group_div() {
    echo '<div>';
}

add_action('woocommerce_after_cart', 'common_close_grid');
add_action('woocommerce_after_checkout_form','common_close_grid');
add_action('woocommerce_checkout_after_customer_details','common_close_grid', 30);
add_action('woocommerce_checkout_after_order_review','common_close_grid');
function common_close_grid() {
    echo '</div>';
}

//add_filter('comment_form_defaults','common_login_url');
function common_login_url($default) {
    $default['must_log_in'] = '<p class="must-log-in">You must be <a href="'.get_bloginfo('url').'/my-account/">NOT logged in</a> to post a comment.</p>';
    
    echo '<pre>'.print_r($default,true).'</pre>';
    return $default;
}


add_action( 'woocommerce_login_form', 'redirect_user_to_checkout' );
function redirect_user_to_checkout() {
    if( isset($_GET['redirect_to']) ) {
        $redirect = sanitize_url($_GET['redirect_to']);
        if(!is_account_page()) { ?>
                <input type="hidden" name="redirect-user" value="<?php echo $redirect; ?>"><?php
            }
        }
    }



function custom_woocommerce_login_redirect_to_checkout_page( $redirect, $user ) {
    if( isset( $_POST['redirect-user'] ) ) {
        $redirect = esc_url( $_POST['redirect-user'] );
    }
    return $redirect;
}
add_filter( 'woocommerce_login_redirect', 'custom_woocommerce_login_redirect_to_checkout_page', 10, 2 );
add_action('wp_logout','auto_redirect_after_logout');

function auto_redirect_after_logout(){
  wp_safe_redirect( home_url().'/my-account/' );
  exit;
}

/**
 * Custom comment format: author > comment > metadata
 */
function custom_comment_format( $comment, $args, $depth ) {
    $tag = ( 'div' === $args['style'] ) ? 'div' : 'li';
    ?>
    <<?php echo $tag; ?> id="comment-<?php comment_ID(); ?>" <?php comment_class( empty( $args['has_children'] ) ? '' : 'parent' ); ?>>
        <article id="div-comment-<?php comment_ID(); ?>" class="comment-body">
            <div class="comment-author">
                <?php echo get_comment_author_link(); ?> says:
            </div>

            <?php if ( '0' == $comment->comment_approved ) : ?>
                <p class="comment-awaiting-moderation"><?php _e( 'Your comment is awaiting moderation.' ); ?></p>
            <?php endif; ?>

            <div class="comment-content">
                <?php comment_text(); ?>
            </div>

            <div class="comment-metadata">
                <?php printf( __( '%1$s at %2$s' ), get_comment_date(), get_comment_time() ); ?>
            </div>
        </article>
    <?php
}
?>