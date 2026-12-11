//ここにスキンで利用するJavaScriptを記入する

//スムーズスクロール
jQuery(function(){
   // Cocoon標準の目次を除いたページ内リンクのスクロール
   jQuery('a[href^="#"]').not('.entry-content .toc a').on('click', function() {
	  // スクロールの速度
	  var speed = 400; // ミリ秒
	  // アンカーの値取得
	  var href= jQuery(this).attr("href");
	  // 移動先を取得
	  var target = jQuery(href == "#" || href == "" ? 'html' : href);
	  // 移動先を数値で取得
	  var position = target.offset().top;
	  // スムーススクロール
	  jQuery('body,html').animate({scrollTop:position}, speed, 'swing');
	  return false;
   });
});
