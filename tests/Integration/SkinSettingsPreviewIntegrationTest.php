<?php

namespace Cocoon\Tests\Integration;

class SkinSettingsPreviewIntegrationTest extends IntegrationTestCase
{
    private const PREVIEW_FORMS = [
        'all-forms.php' => ['all'],
        'header-forms.php' => ['header'],
        'skin-forms.php' => ['skin'],
        'column-forms.php' => ['column'],
        '404-forms.php' => ['404'],
        'mobile-buttons-forms.php' => ['mobile'],
        'appeal-forms.php' => ['appeal'],
        'carousel-forms.php' => ['carousel'],
        'footer-forms.php' => ['footer'],
        'notice-forms.php' => ['notice'],
        'recommended-forms.php' => ['recommended'],
        'blogcard-in-forms.php' => ['internal_blogcard'],
        'blogcard-out-forms.php' => ['external_blogcard'],
        'buttons-forms.php' => ['buttons'],
        'code-forms.php' => ['code'],
        'image-forms.php' => ['images'],
        'index-forms.php' => ['index'],
        'single-forms.php' => ['singular_categories_tags', 'singular_related_entries', 'singular_pager_post_navi'],
        'sns-follow-forms.php' => ['sns_follow'],
        'sns-share-forms-top.php' => ['sns_share_top'],
        'sns-share-forms-bottom.php' => ['sns_share_bottom'],
        'title-forms.php' => ['title_front', 'title_singular', 'title_category'],
        'toc-forms.php' => ['toc'],
    ];

    public function testAllPreviewFormsStartOpen(): void
    {
        $types = cocoon_get_settings_preview_panel_types();
        $this->assertSame(array_merge(...array_values(self::PREVIEW_FORMS)), $types);
        $html = $this->renderPreviewForms($types, [], true);
        foreach ($types as $type) {
            $details = $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="' . $type . '" and @data-preview-state="open"]/details[@open]');
            $this->assertCount(1, $details, $type);
        }

        $frames = $this->getHtmlElementsByXPath($html, '//div[@class="cocoon-settings-preview"]/details[@open]//iframe[not(ancestor::template) and @loading="lazy"]');
        $this->assertCount(count(get_cocoon_settings_preview_types()), $frames);
    }

    public function testEachPreviewRestoresItsOwnSavedState(): void
    {
        $html = $this->renderPreviewForms(['skin', 'header', 'notice'], ['skin' => 'closed', 'header' => 'open', 'notice' => 'closed']);
        $closed = $this->getHtmlElementsByXPath($html, '//div[@data-preview-state="closed"]/details[not(@open)]');
        $this->assertCount(2, $closed);
        $this->assertCount(0, $this->getHtmlElementsByXPath($html, '//iframe[@id="skin-demo" and not(ancestor::template)]'));
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="header"]/details[@open]//iframe[not(ancestor::template)]'));
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="notice"]/details[not(@open)]/div[@class="demo notice-area-demo"]'));

        $links = $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="skin"]/details/a[@target="_blank" and @rel="noopener"]');
        $this->assertCount(1, $links);
        $this->assertSame(get_cocoon_settings_preview_url('skin'), $links->item(0)->getAttribute('href'));
    }

    public function testPreviewsInTheSameTabHaveIndependentStates(): void
    {
        $html = $this->renderPreviewForms(['title_front', 'title_singular', 'title_category'], ['title_front' => 'closed']);
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="title_front"]/details[not(@open)]'));
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="title_singular"]/details[@open]'));
        $this->assertCount(1, $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="title_category"]/details[@open]'));
    }

    public function testIndexPreviewIsOptIn(): void
    {
        $html = $this->renderPreviewForms(['index']);
        $this->assertCount(0, $this->getHtmlElementsByXPath($html, '//div[@data-preview-type="index"]'));
    }

    /**
     * 型の異なる保存済みスキン設定をスキン未適用として表示することの検証
     */
    public function testMalformedSelectedSkinFallsBackToNoSkin(): void
    {
        $filter = static fn() => ['unexpected'];
        add_filter('theme_mod_' . OP_SKIN_URL, $filter);
        try {
            $images = $this->getHtmlElementsByXPath(
                $this->renderPreviewForms(['skin']),
                '//img[@class="cocoon-settings-preview-thumbnail"]'
            );
            $this->assertCount(1, $images);
            $this->assertSame(get_cocoon_template_directory_uri() . '/images/skin-none.svg', $images->item(0)->getAttribute('src'));
        } finally {
            remove_filter('theme_mod_' . OP_SKIN_URL, $filter);
        }
    }

    private function renderPreviewForms(array $types, array $states = [], bool $enableIndex = false): string
    {
        $previousUser = get_current_user_id();
        $administrators = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        $this->assertNotEmpty($administrators);
        wp_set_current_user((int) $administrators[0]);
        $filters = [];
        foreach ($types as $type) {
            $hook = 'get_user_option_' . cocoon_get_settings_preview_state_option($type);
            $filters[$hook] = static fn() => $states[$type] ?? false;
            add_filter($hook, $filters[$hook]);
        }
        if ($enableIndex) {
            add_filter('cocoon_setting_preview_index', '__return_true');
        }
        ob_start();
        try {
            foreach (self::PREVIEW_FORMS as $form => $previewTypes) {
                if (array_intersect($types, $previewTypes)) {
                    require get_cocoon_template_directory() . '/lib/page-settings/' . $form;
                }
            }
            return ob_get_contents();
        } finally {
            ob_end_clean();
            if ($enableIndex) {
                remove_filter('cocoon_setting_preview_index', '__return_true');
            }
            foreach ($filters as $hook => $filter) {
                remove_filter($hook, $filter);
            }
            wp_set_current_user($previousUser);
        }
    }
}
