<?php
/**
 * Interview Title block template.
 *
 * "Interview", a rule, then "# comments" on the left and a "Jump to comments" link on the right.
 * The link points at #comments (the comments section in comments.php). On a post's own page the
 * browser scrolls there normally; inside a popout, js/home.js scrolls the popout instead.
 *
 * @param array $block      The block settings and attributes.
 * @param bool  $is_preview True when rendering the preview in the editor.
 * @param int   $post_id    The post the block is in.
 */

$class_name = 'interview-title-block';
if ( ! empty( $block['className'] ) ) {
    $class_name .= ' ' . $block['className'];
}

$count_post_id = ! empty( $post_id ) ? $post_id : get_the_ID();
$comment_count = $count_post_id ? (int) get_comments_number( $count_post_id ) : 0;
?>
<div class="<?php echo esc_attr( $class_name ); ?>">
    <p class="interview-title-heading">Interview</p>
    <hr class="interview-title-rule">
    <p class="interview-title-meta">
        <span class="interview-title-count"><?php echo esc_html( sprintf( _n( '%s comment', '%s comments', $comment_count ), number_format_i18n( $comment_count ) ) ); ?></span>
        <a class="interview-jump-link" href="#comments">Jump to comments</a>
    </p>
</div>
