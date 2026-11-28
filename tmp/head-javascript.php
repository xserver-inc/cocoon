<?php //AMPページでは呼び出さない（通常ページのみで呼び出す）
/**
 * Cocoon WordPress Theme
 * @author: yhira
 * @link: https://wp-cocoon.com/
 * @license: http://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */
if ( !defined( 'ABSPATH' ) ) exit;
?>
<?php if (is_mobile_button_layout_type_footer_mobile_buttons() || is_mobile_button_layout_type_header_and_footer_mobile_buttons()): ?>
<script id="cocoon-mobile-footer-screen">
if (window.CSS && CSS.supports('-moz-appearance', 'none') && navigator.maxTouchPoints > 0) {
  // 回転や表示領域の変化に左右されにくい画面の短辺での端末判定
  const updateMobileFooterScreen = () => {
    const shortSide = Math.min(screen.width, screen.height);
    const root = document.documentElement;
    if (shortSide > 0) {
      root.dataset.cocoonMobileFooterScreen = shortSide < 600 ? 'compact' : 'large';
    } else {
      delete root.dataset.cocoonMobileFooterScreen;
    }
  };
  updateMobileFooterScreen();
  window.addEventListener('resize', updateMobileFooterScreen);
}
</script>
<?php endif; ?>
<?php //LinkSwitchスクリプト
if (is_all_linkswitch_enable()): ?>
<script type="text/javascript" language="javascript">
    var vc_pid = "<?php echo esc_attr(get_ad_linkswitch_id()); ?>";
</script><script type="text/javascript" src="//aml.valuecommerce.com/vcdal.js" async></script>
<?php endif; ?>
