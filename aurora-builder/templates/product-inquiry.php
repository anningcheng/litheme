<?php
use Litheme\Core\Inquiries;
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;
if ( ! Inquiries::enabled( get_post() ) ) return;
$lt_error = Inquiries::$error;
$lt_sent = ! $lt_error && ( $_GET['inquiry'] ?? '' ) === 'sent';
?>
<div id="lt-inquiry">
	<?php if ( $lt_sent ) : ?><p class="lt-inquiry-success" role="status"><?php echo Icons::render( 'circle-check' ); ?> 询价已提交，请留意电话或邮件回复。</p><?php endif; ?>
	<details <?php if ( $lt_error ) echo 'open'; ?>>
		<summary class="lt-btn"><?php echo Icons::render( 'message-circle' ); ?>咨询这款产品</summary>
		<form action="<?php echo esc_url( get_permalink() . '#lt-inquiry' ); ?>" method="post">
			<?php wp_nonce_field( 'lt_inquire_' . get_the_ID(), 'lt_inquiry_nonce', false ); ?>
			<?php if ( $lt_error ) : ?><p role="alert"><?php echo esc_html( $lt_error ); ?></p><?php endif; ?>
			<label>称呼<input name="lt_name" autocomplete="name" maxlength="60" required value="<?php echo esc_attr( Inquiries::field( 'lt_name' ) ); ?>"></label>
			<label>电话或邮箱<input name="lt_contact" required maxlength="120" value="<?php echo esc_attr( Inquiries::field( 'lt_contact' ) ); ?>"></label>
			<label>需求说明（选填）<textarea name="lt_message" rows="3" maxlength="1000" placeholder="例如数量、交付时间或规格要求"><?php echo esc_textarea( Inquiries::field( 'lt_message' ) ); ?></textarea></label>
			<label hidden>请留空<input name="lt_website" autocomplete="off" tabindex="-1"></label>
			<label><input type="checkbox" name="lt_consent" value="1" required <?php checked( Inquiries::field( 'lt_consent' ), '1' ); ?>> 同意本站保存以上信息，用于回复本次询价。<?php echo get_the_privacy_policy_link(); ?></label>
			<button type="submit" class="lt-btn">提交询价</button>
		</form>
	</details>
</div>
