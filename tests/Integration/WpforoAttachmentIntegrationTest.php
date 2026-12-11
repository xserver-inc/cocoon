<?php

namespace Cocoon\Tests\Integration;

class WpforoAttachmentIntegrationTest extends IntegrationTestCase
{
    /**
     * 旧順序と新順序の画像添付の変換とリンク属性の維持
     */
    public function test_属性の順序が異なっても添付画像をプレビュー表示(): void
    {
        $old_url = 'https://example.test/old.jpg';
        $new_url = 'https://example.test/new.PNG?download=1';
        $old_opening = '<div id="wpfa-21" class="wpforo-attached-file"><a class="wpforo-default-attachment" href="'.$old_url.'">';
        $new_opening = '<div class="wpforo-attached-file" id="wpfa-22"><a rel="noopener" href="'.$new_url.'" title="画像 > 詳細" class="wpforo-default-attachment">';
        $closing = '</a></div>';
        $body = $old_opening.'old.jpg'.$closing."\n".$new_opening.'new.PNG'.$closing;

        $preview = '<i class="fas fa-paperclip paperclip"></i><img alt="" src="';
        $expected = $old_opening.$preview.$old_url.'" />'.$closing."\n".$new_opening.$preview.$new_url.'" />'.$closing;

        $this->assertSame($expected, apply_filters('wpforo_body_text_filter', $body));
    }

    /**
     * PDFの添付リンクと標準の添付枠に該当しない画像リンクの維持
     */
    public function test_PDFと通常のリンクはプレビューへ変換しない(): void
    {
        $pdf = '<div class="wpforo-attached-file" id="wpfa-23"><a href="https://example.test/guide.pdf?cover=cover.jpg" class="wpforo-default-attachment">guide.pdf</a></div>';
        $ordinary_link = '<div data-id="wpfa-24" class="wpforo-attached-file"><a class="wpforo-default-attachment" href="https://example.test/cover.jpg">cover.jpg</a></div>';
        $body = $pdf."\n".$ordinary_link;

        $this->assertSame($body, apply_filters('wpforo_body_text_filter', $body));
    }
}
