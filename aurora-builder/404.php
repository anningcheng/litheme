<?php
/**
 * 404 template (Module style).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

get_header();
litheme_banner();
?>
<div class="container breadcrumb-wrap">
	<?php litheme_breadcrumb(); ?>
</div>
<div class="container wrap <?php echo esc_attr(litheme_layout_classes()); ?>">
	<div class="main main-full">
		<div class="entry-content">
			<div class="entry e404-page">
				<div class="e404-page-icon">
					<svg width="240" height="184" viewBox="0 0 280 214" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
						<g fill="none" fill-rule="evenodd">
							<circle cx="140" cy="107" r="88" fill="#F1F4FA"/>
							<rect x="64" y="54" width="152" height="106" rx="10" fill="#FFFFFF" stroke="#D8E1F0" stroke-width="2"/>
							<rect x="64" y="54" width="152" height="24" rx="10" fill="#EBF2FF"/>
							<circle cx="80" cy="66" r="4" fill="#94A3B8"/>
							<circle cx="94" cy="66" r="4" fill="#CBD5E1"/>
							<circle cx="108" cy="66" r="4" fill="#CBD5E1"/>
							<text x="140" y="130" text-anchor="middle" fill="#197DFF" font-family="-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif" font-size="42" font-weight="700">404</text>
						</g>
					</svg>
				</div>
				<div class="e404-page-text">
					<h2 class="entry-title">页面不存在或已被移动</h2>
					<p>抱歉，您访问的地址不存在。请检查链接是否正确，或返回首页继续浏览。</p>
					<p style="margin-top:20px;">
						<a class="lt-btn btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a>
					</p>
				</div>
			</div>
		</div>
	</div>
</div>
<?php
get_footer();
