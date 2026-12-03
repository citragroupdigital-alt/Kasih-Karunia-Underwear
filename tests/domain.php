<?php
require __DIR__ . '/wp-shim.php';
$checks = 0;
function check($condition, $label) {
    global $checks; $checks++;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
}
function rejects($fn, $label) {
    try { $fn(); } catch (Throwable $e) { check(true, $label); return; }
    check(false, $label);
}
check(kkg_reference(strtotime('2026-12-31T16:59:59Z'), 1) === 'KK-GA260001', 'year WIB before rollover');
check(kkg_reference(strtotime('2026-12-31T17:00:00Z'), 1) === 'KK-GA270001', 'year WIB after rollover');
check(kkg_reference(time(), 9999) !== '', 'capacity last number');
rejects(function () { kkg_reference(time(), 10000); }, 'capacity guard');
rejects(function () { kkg_reference(time(), 0); }, 'zero sequence');
foreach (array('KK-GA2601', 'KK-GA260000', 'KK-GA2610000', 'kk-ga260001', "KK-GA260001\n") as $bad) check(!kkg_valid_reference($bad), 'reference format rejected');
check(kkg_valid_reference('KK-GA260001'), 'valid ref');
rejects(function () { kkg_parse_utc('2026-02-30T00:00:00Z'); }, 'invalid calendar date');
rejects(function () { kkg_parse_utc('2026-11-11T00:00:00'); }, 'timezone mandatory');
$s = kkg_settings(); $s['privacy_reviewed'] = 1;
$body = array('request_id' => str_repeat('a',48), 'token' => str_repeat('b',64), 'cta_context' => 'hero',
    'landing_path' => '/grosir/', 'consent' => array('version'=>'draft-1','storage'=>true,'advertising'=>true),
    'click' => array('gclid'=>'test-click-1'));
$input = kkg_validate_handoff($body, $s);
check($input['click']['gclid'] === 'test-click-1' && strlen($input['token']) === 64, 'authorized capture');
$s['privacy_reviewed'] = 0; $input = kkg_validate_handoff($body, $s);
check($input['click']['gclid'] === '' && $input['token'] === '', 'audit gate');
$s['privacy_reviewed'] = 1; $body['consent']['advertising'] = false;
check(kkg_validate_handoff($body, $s)['click']['gclid'] === '', 'denied ads discarded');
$body['reference_code'] = 'KK-GA260001';
rejects(function () use ($body, $s) { kkg_validate_handoff($body, $s); }, 'browser reference forbidden');
unset($body['reference_code']); $body['landing_path'] = '/grosir/?phone=private';
rejects(function () use ($body, $s) { kkg_validate_handoff($body, $s); }, 'no URL personal data');
$body['landing_path'] = '/grosir/';
foreach (array('header', 'hero', 'category', 'sticky', 'final_cta', 'footer') as $ctx) {
    $body['cta_context'] = $ctx;
    check(kkg_validate_handoff($body, $s)['cta_context'] === $ctx, 'allowed context ' . $ctx);
}
$body['cta_context'] = 'unknown';
rejects(function () use ($body, $s) { kkg_validate_handoff($body, $s); }, 'unknown context rejected');
$body['cta_context'] = 'hero'; $body['consent']['advertising'] = true; $body['click'] = array('gclid' => 'bad<script>');
rejects(function () use ($body, $s) { kkg_validate_handoff($body, $s); }, 'invalid click chars rejected');
check(kkg_settings()['phone'] === '62895339293140', 'official WA CS default');
$waDefault = kkg_wa_url('KK-GA260001');
check(strpos($waDefault, 'https://wa.me/62895339293140?text=') === 0 && strpos($waDefault, 'KK-GA260001') !== false, 'WA URL uses official CS number and ref code');
$GLOBALS['kkg_test_options']['kkg_settings']['phone'] = '';
check(kkg_wa_url() === '', 'missing number no fabricated URL');
$GLOBALS['kkg_test_options']['kkg_settings']['phone'] = '6281234567890';
$waWithCode = kkg_wa_url('KK-GA260001');
check(strpos($waWithCode, 'https://wa.me/6281234567890?text=') === 0 && strpos($waWithCode, 'KK-GA260001') !== false, 'WA URL contains ref code');
$waFallback = urldecode(kkg_wa_url(''));
check(strpos($waFallback, "\n\n") === false && strpos($waFallback, '{reference}') === false, 'fallback WA URL has clean newlines');
$blockers = kkg_release_blockers(kkg_settings());
check(count($blockers) >= 7 && in_array('assets_reviewed', $blockers, true), 'release blocked cleanly by review and setup gates');
$seoStaging = kkg_settings(); $seoStaging['mode'] = 'staging';
check(strpos(kkg_seo_robots($seoStaging), 'noindex') !== false, 'staging robots noindex');
check(kkg_seo_title_text() === 'Grosir Pakaian Dalam Surabaya | Supplier KK Underwear' && strlen(kkg_seo_title_text()) <= 65, 'SEO title matches B2B wholesale target');
check(kkg_seo_description() === 'Supplier grosir pakaian dalam Surabaya untuk toko, agen, dan distributor. Minimum 50 lusin. Bra, celana dalam, kaos kaki, handuk. Minta katalog.', 'SEO meta description matches exact 144-char B2B target');
check(strlen(kkg_seo_description()) === 144, 'SEO meta description length is exactly 144 chars');
$ld = kkg_seo_json_ld($seoStaging);
check(count($ld['@graph']) === 5, 'JSON-LD graph has 5 nodes');
check($ld['@graph'][0]['address']['addressLocality'] === 'Surabaya', 'Verified Surabaya locality in Schema');
check(!isset($ld['@graph'][0]['address']['streetAddress']), 'No fabricated streetAddress when address empty');
check(($ld['@graph'][1]['publisher']['@id'] ?? '') === $ld['@graph'][0]['@id'], 'WebPage schema includes valid publisher reference without duplicate nodes');
check(($ld['@graph'][1]['isPartOf']['publisher']['@id'] ?? '') === $ld['@graph'][0]['@id'], 'WebSite isPartOf schema includes valid publisher reference');
$seoWithAddr = $seoStaging; $seoWithAddr['address'] = 'Jl. Contoh Terverifikasi No. 1';
$ldAddr = kkg_seo_json_ld($seoWithAddr);
check(($ldAddr['@graph'][0]['address']['streetAddress'] ?? '') === 'Jl. Contoh Terverifikasi No. 1', 'Verified streetAddress propagated cleanly');
check(count($ld['@graph'][3]['itemListElement']) === count(kkg_catalog_items()) && count(kkg_catalog_items()) === 5, 'Catalog schema matches 5 categories');
check(count($ld['@graph'][4]['mainEntity']) === count(kkg_faq_items()) && count(kkg_faq_items()) === 9, 'FAQPage schema matches 9 FAQ items');
$ldJson = json_encode($ld);
check(strpos($ldJson, 'Review') === false && strpos($ldJson, 'AggregateRating') === false, 'No Review or AggregateRating schema emitted');
check(KKG_VERSION === '0.2.15', 'Plugin/asset version bumped to 0.2.15');
check(strpos((string) file_get_contents(KKG_DIR . 'kk-grosir.php'), 'Version: 0.2.15') !== false, 'Main plugin header version 0.2.15');
check(kkg_visible_testimonials(array('mode' => 'active'), array()) === array(), 'Empty dataset returns zero items');
check(kkg_visible_testimonials(array('mode' => 'staging'), array()) === array(), 'Empty dataset returns zero items in staging too');
check(kkg_testimonial_asset_url('../secrets.webp') === '', 'Path traversal rejected in testimonial asset helper');
check(kkg_testimonial_asset_url('assets/testimonials/chat-pak-aan.webp') === '', 'Removed Pak Aan asset absent from plugin directory');
check(kkg_testimonial_asset_url('assets/testimonials/chat-cv-anindiya.webp') !== '', 'Valid redacted WebP resolves inside plugin directory');

$approvedActiveTestimonials = kkg_visible_testimonials(array('mode' => 'active'));
check(count($approvedActiveTestimonials) === 3, 'Three approved WhatsApp testimonials visible on public active mode');
check(array_column($approvedActiveTestimonials, 'id') === array('cv-anindiya', 'bunda-hidayati', 'algo-jaya'), 'Pak Aan removed and exact 3 approved testimonials returned in order');
foreach ($approvedActiveTestimonials as $item) {
    check(!empty($item['is_verified']) && empty($item['is_placeholder']) && !empty($item['is_approved_for_publication']), 'All live testimonials marked verified, approved, and non-placeholder');
    check(!empty($item['chat_proof_images']) && count($item['chat_proof_images']) >= 1, 'Each live testimonial includes valid proof image');
}

// Privacy gate fixture checks: unapproved records & placeholders must stay blocked on active/non-admin modes.
$unapprovedFixture = array(
    array(
        'id' => 'unapproved-real',
        'name' => 'Mitra Belum Disetujui',
        'category' => 'Mitra Grosir',
        'quote' => 'Tidak boleh tampil publik sebelum disetujui.',
        'chat_proof_images' => array(array('rel' => 'assets/testimonials/chat-cv-anindiya.webp')),
        'is_verified' => true,
        'is_approved_for_publication' => false,
        'is_placeholder' => false,
    ),
);
check(kkg_visible_testimonials(array('mode' => 'active'), $unapprovedFixture) === array(), 'Unapproved real records stay hidden on public active mode');
check(kkg_visible_testimonials(array('mode' => 'off'), $unapprovedFixture) === array(), 'Unapproved real records stay hidden when mode off');
$GLOBALS['kkg_test_can_manage'] = false;
check(kkg_visible_testimonials(array('mode' => 'staging'), $unapprovedFixture) === array(), 'Unapproved records hidden from non-admins in staging');
$GLOBALS['kkg_test_can_manage'] = true;
check(count(kkg_visible_testimonials(array('mode' => 'staging'), $unapprovedFixture)) === 1, 'Unapproved candidate visible only to staging admin');

// Simulated fixture check (multi-image proof + strict placeholder exclusion even when approved).
$simApproved = array(
    array(
        'id' => 'sim-placeholder',
        'name' => 'Fake Placeholder',
        'category' => 'Mitra',
        'quote' => 'Tidak boleh muncul.',
        'chat_proof_images' => array(array('rel' => 'assets/testimonials/chat-cv-anindiya.webp')),
        'is_verified' => true,
        'is_approved_for_publication' => true,
        'is_placeholder' => true,
    ),
    array(
        'id' => 'sim-multi',
        'name' => 'Simulasi Mitra Multi',
        'category' => 'Distributor',
        'quote' => 'Simulasi kutipan untuk pengujian.',
        'order_highlight' => 'Simulasi Multi Halaman',
        'chat_proof_images' => array(
            array('rel' => 'assets/testimonials/chat-cv-anindiya.webp'),
            array('rel' => 'assets/testimonials/chat-bunda-hidayati.webp'),
        ),
        'is_verified' => true,
        'is_approved_for_publication' => true,
        'is_placeholder' => false,
    ),
);
$visibleSim = kkg_visible_testimonials(array('mode' => 'active'), $simApproved);
check(count($visibleSim) === 1 && $visibleSim[0]['id'] === 'sim-multi' && count($visibleSim[0]['chat_proof_images']) === 2, 'Active mode permits only verified approved non-placeholder items including multi-image proofs');

$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging', 'phone' => '62895339293140');
$stagingHtml = kkg_render();
$posOrder = strpos($stagingHtml, 'data-section="order"');
$posTesti = strpos($stagingHtml, 'data-section="testimonials"');
$posInvoices = strpos($stagingHtml, 'data-section="invoices"');
$posFaq = strpos($stagingHtml, 'data-section="faq"');
check($posOrder !== false && $posTesti !== false && $posInvoices !== false && $posFaq !== false && $posOrder < $posTesti && $posTesti < $posInvoices && $posInvoices < $posFaq, 'Testimonials and staging invoices placed in order between Order and FAQ');
check(strpos($stagingHtml, 'Bukti Transaksi Grosir Nyata') !== false && strpos($stagingHtml, 'data-kkg-invoice-data') !== false, 'Invoice section headline and isolated JSON payload rendered in staging');
check(strpos($stagingHtml, 'Cerita Mitra Kasih Karunia') !== false, 'Exact owner-requested testimonial headline rendered');
check(strpos($stagingHtml, 'data-kkg-lightbox') !== false && strpos($stagingHtml, 'closedby="any"') !== false && strpos($stagingHtml, 'data-kkg-proof-data') !== false, 'Lightbox dialog and proof JSON rendered');
check(strpos($stagingHtml, 'CONTOH TESTIMONI') === false && strpos($stagingHtml, 'Pak Agus') === false && strpos($stagingHtml, 'Pak Aan') === false, 'Old placeholders and removed Pak Aan absent from staging HTML');

// Verify public active mode renders the 3 approved testimonials and 3 approved invoices cleanly without staging badge or removed Pak Aan.
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'active', 'phone' => '62895339293140');
$activePublicHtml = kkg_render();
check(strpos($activePublicHtml, 'data-section="testimonials"') !== false && strpos($activePublicHtml, 'data-section="invoices"') !== false && strpos($activePublicHtml, 'data-kkg-invoice-data') !== false && strpos($activePublicHtml, 'data-kkg-lightbox') !== false, 'Public active mode renders approved testimonials, approved invoices, and shared lightbox');
check(strpos($activePublicHtml, '29 Oktober 2026') !== false && strpos($activePublicHtml, '22 Oktober 2026') !== false && strpos($activePublicHtml, '1 Oktober 2026') !== false, 'Public active mode renders all 3 approved invoice dates');
check(strpos($activePublicHtml, 'kkg-testimonial-stage-badge') === false && strpos($activePublicHtml, 'kkg-testimonial-quote-icon') === false && strpos($activePublicHtml, 'data-kkg-carousel-autoplay-toggle') === false && strpos($activePublicHtml, 'data-carousel-autoplay') === false && strpos($activePublicHtml, 'Pak Aan') === false && strpos($activePublicHtml, 'Pak Agus') === false, 'Public active HTML omits staging badge, quote icon, Jeda/autoplay control, Pak Aan, and placeholders');
check(strpos($activePublicHtml, 'Pesan grosir pakaian dalam mulai 50 lusin hingga 100 lusin atau lebih. Hubungi CS untuk katalog dan informasi harga.') !== false, 'Shortened SEO Final CTA paragraph rendered cleanly');
check(strpos($activePublicHtml, 'Bunda Lusi') !== false && strpos($activePublicHtml, 'Bunda Hidayati') !== false && strpos($activePublicHtml, 'Algo Jaya') !== false, 'Public active HTML includes exact 3 approved testimonials');
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging', 'phone' => '62895339293140');
$allSeoAndBodyText = strtolower($stagingHtml . "\n" . $ldJson . "\n" . kkg_seo_description() . "\n" . kkg_seo_title_text());
foreach (array('1 lusin', '12 pcs', 'mulai kulakan', 'mulai 1', 'siap kulakan', 'kulakan grosir') as $forbiddenMoq) {
    check(strpos($allSeoAndBodyText, $forbiddenMoq) === false, 'Old MOQ/kulakan phrase absent everywhere: ' . $forbiddenMoq);
}
check(strpos(strtolower($stagingHtml), '50 lusin') !== false && strpos($stagingHtml, 'Minimum Grosir 50 Lusin') !== false && strpos($stagingHtml, '100 lusin atau lebih') !== false, '50 lusin & 100 lusin wholesale messaging present in landing HTML');
check(strpos($ldJson, '50 lusin') !== false && strpos($ldJson, '100 lusin atau lebih') !== false, '50 lusin & 100 lusin messaging synced into JSON-LD');
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'active', 'phone' => '62895339293140');
$activeHtml = kkg_render();
check(strpos($activeHtml, 'Pak Agus') === false && strpos($activeHtml, 'Pak Budi') === false && strpos($activeHtml, 'Ibu Lala') === false && strpos($activeHtml, 'Pak Aan') === false, 'No testimonial placeholder or removed item leaked in active mode HTML');
check(kkg_consent_mode(array('privacy_reviewed' => 0, 'consent_mode' => 'standalone')) === 'disabled', 'Unreviewed privacy forces disabled consent mode');
check(kkg_consent_mode(array('privacy_reviewed' => 1, 'consent_mode' => 'disabled')) === 'disabled', 'Disabled consent mode preserved');
check(kkg_consent_mode(array('privacy_reviewed' => 1, 'consent_mode' => 'standalone')) === 'standalone', 'Reviewed standalone consent mode allowed');
check(kkg_consent_mode(array('privacy_reviewed' => 1, 'consent_mode' => 'external')) === 'external', 'Reviewed external consent mode allowed');
check(strpos($activeHtml, 'data-kkg-settings') === false, 'Disabled/unreviewed HTML omits active privacy settings trigger');
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging', 'phone' => '62895339293140', 'privacy_reviewed' => 1, 'consent_mode' => 'standalone');
$standaloneHtml = kkg_render();
$posSupport = strrpos($standaloneHtml, 'Melayani Pengiriman Seluruh Indonesia');
$posPrivacyBtn = strpos($standaloneHtml, 'data-kkg-settings');
check($posSupport !== false && $posPrivacyBtn !== false && $posPrivacyBtn > $posSupport && strpos($standaloneHtml, '<footer') === false, 'Privacy reopen button placed after Final CTA support text with no footer');
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging', 'phone' => '62895339293140', 'privacy_reviewed' => 1, 'consent_mode' => 'external');
check(strpos(kkg_render(), 'data-kkg-settings') !== false, 'External audited mode renders privacy settings trigger');
// T04: shared fixture host, permalink/attachment resolution & fallback, and page-isolated SEO hooks
check(kkg_seo_canonical(array()) === 'https://example.test/grosir/', 'Canonical fallback uses shared fixture host');
$GLOBALS['kkg_test_permalinks'] = array(42 => 'https://example.test/custom-grosir/');
check(kkg_seo_canonical(array('page_id' => 42)) === 'https://example.test/custom-grosir/', 'Canonical uses permalink when page exists');
check(kkg_seo_canonical(array('page_id' => 999)) === 'https://example.test/grosir/', 'Canonical falls back cleanly when permalink empty');
$GLOBALS['kkg_test_attachments'] = array(77 => 'https://example.test/wp-content/uploads/custom-logo.webp');
check(kkg_seo_asset_image(77, 'assets/logo-kk.webp') === 'https://example.test/wp-content/uploads/custom-logo.webp', 'SEO asset image resolves valid WordPress attachment');
check(kkg_seo_asset_image(88, 'assets/logo-kk.webp') === 'https://example.test/assets/logo-kk.webp', 'SEO asset image falls back to bundled asset on missing attachment');
$ldT04 = json_encode(kkg_seo_json_ld($seoStaging), JSON_UNESCAPED_SLASHES);
check(strpos($ldT04, 'https://example.test/grosir/') !== false && strpos($ldT04, 'https://example.test/assets/logo-kk.webp') !== false && strpos($ldT04, 'kk-underwear.id') === false, 'JSON-LD uses fixture origin and bundled logo rather than hardcoded production domain');
$GLOBALS['kkg_test_removed_actions'] = array();
$GLOBALS['kkg_test_added_filters'] = array();
$GLOBALS['kkg_test_is_page'] = false;
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging', 'page_id' => 42);
check(kkg_seo_filter_title('Tema Lain') === 'Tema Lain', 'Title filter ignores pages outside /grosir/');
check(kkg_seo_language_attributes('lang="en-US"') === 'lang="en-US"', 'Language filter leaves other WordPress/WooCommerce pages unchanged');
ob_start();
kkg_seo_wp_head();
check(ob_get_clean() === '', 'wp_head renders nothing outside /grosir/');
kkg_seo_page_isolation();
check(empty($GLOBALS['kkg_test_removed_actions']) && empty($GLOBALS['kkg_test_added_filters']), 'Isolation hook leaves other pages untouched');
$GLOBALS['kkg_test_is_page'] = true;
check(kkg_seo_filter_title('Tema Lain') === kkg_seo_title_text(), 'Title filter overrides title on /grosir/');
check(kkg_seo_language_attributes('lang="en-US"') === 'lang="id-ID"', 'Language filter sets lang="id-ID" strictly on /grosir/');
check(kkg_seo_language_attributes('dir="ltr" lang="en-US"') === 'dir="ltr" lang="id-ID"', 'Language filter preserves non-lang HTML attributes');
ob_start();
kkg_seo_wp_head();
$headHtml = ob_get_clean();
check(substr_count($headHtml, '<title>' . kkg_seo_title_text() . '</title>') === 1, 'wp_head renders exact single <title> on /grosir/');
check(substr_count($headHtml, '<meta name="description"') === 1, 'wp_head renders exact single meta description on /grosir/');
check(strpos($headHtml, '<meta name="keywords"') === false, 'No meta keywords tag emitted');
check(strpos($headHtml, 'https://example.test/custom-grosir/') !== false, 'wp_head renders canonical on /grosir/');
foreach (array('og:locale" content="id_ID"', 'og:type" content="website"', 'og:site_name" content="KK Underwear') as $ogTag) {
    check(substr_count($headHtml, $ogTag) === 1, 'wp_head renders single ' . $ogTag);
}
kkg_seo_page_isolation();
check(!empty($GLOBALS['kkg_test_removed_actions']) && !empty($GLOBALS['kkg_test_added_filters']), 'Isolation hook isolates SEO plugins on /grosir/');
$removedHooks = array_map(static function ($item) { return $item[1]; }, $GLOBALS['kkg_test_removed_actions']);
check(in_array('_wp_render_title_tag', $removedHooks, true), 'Isolation removes core _wp_render_title_tag to prevent duplicate <title>');
check(in_array('wp_robots', $removedHooks, true) && in_array('noindex', $removedHooks, true), 'Isolation removes core wp_robots and legacy noindex on /grosir/');
$registeredFilters = array();
foreach ($GLOBALS['kkg_test_added_filters'] as $entry) { $registeredFilters[$entry[0]] = $entry[1]; }
foreach (array('wp_robots', 'wpseo_robots_array', 'wpseo_frontend_presenter_classes', 'wpseo_frontend_presenters', 'wpseo_json_ld_output', 'wpseo_schema_graph') as $emptyHook) {
    check(($registeredFilters[$emptyHook] ?? '') === '__return_empty_array' && call_user_func($registeredFilters[$emptyHook], array('noindex' => true, 'nofollow' => true)) === array(), 'WP/Yoast robots & array hook cleared on /grosir/: ' . $emptyHook);
}
foreach (array('wpseo_locale', 'wpseo_opengraph_type', 'wpseo_opengraph_site_name', 'wpseo_opengraph_title') as $falseHook) {
    check(($registeredFilters[$falseHook] ?? '') === '__return_false' && call_user_func($registeredFilters[$falseHook], 'en_US') === false, 'Yoast scalar OG hook suppressed on /grosir/: ' . $falseHook);
}
// Robots meta & X-Robots-Tag checks across off / staging / active-with-blockers / active-without-blockers.
$GLOBALS['kkg_test_is_page'] = false;
check(kkg_seo_filter_headers(array('X-Robots-Tag' => 'noindex, nofollow')) === array('X-Robots-Tag' => 'noindex, nofollow'), 'X-Robots-Tag filter leaves other pages untouched');
check(kkg_seo_robots(array('mode' => 'off')) === 'noindex, nofollow', 'Mode off remains noindex');
$GLOBALS['kkg_test_is_page'] = true;
check(kkg_seo_filter_headers(array('x-robots-tag' => 'index', 'Cache-Control' => 'max-age=60')) === array('Cache-Control' => 'max-age=60', 'X-Robots-Tag' => 'noindex, nofollow'), 'Staging enforces non-conflicting X-Robots-Tag noindex');
$GLOBALS['kkg_test_privacy_url'] = 'https://example.test/kebijakan-privasi/';
$GLOBALS['kkg_test_post_statuses'][5010] = 'publish';
$GLOBALS['kkg_test_options']['wp_page_for_privacy_policy'] = 5010;
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'active', 'page_id' => 42, 'phone' => '62895339293140', 'consent_mode' => 'external', 'privacy_reviewed' => 1, 'claims_reviewed' => 0, 'assets_reviewed' => 1, 'release_reviewed' => 1);
check(kkg_seo_robots() === 'noindex, nofollow', 'Active mode with release blocker keeps noindex, nofollow');
ob_start();
kkg_seo_wp_head();
$blockedHead = ob_get_clean();
check(substr_count($blockedHead, '<meta name="robots"') === 1 && strpos($blockedHead, 'content="noindex, nofollow"') !== false, 'Active with blocker renders single noindex meta robots');
$GLOBALS['kkg_test_options']['kkg_settings']['claims_reviewed'] = 1;
check(kkg_release_blockers(kkg_settings()) === array(), 'Zero blockers verified for indexable active mode');
check(strpos(kkg_seo_robots(), 'index, follow') === 0 && strpos(kkg_seo_robots(), 'noindex') === false, 'Active mode without blockers returns index, follow');
ob_start();
kkg_seo_wp_head();
$indexHead = ob_get_clean();
check(substr_count($indexHead, '<meta name="robots"') === 1 && strpos($indexHead, 'content="index, follow') !== false && strpos($indexHead, 'noindex') === false, 'Active without blockers renders single index, follow meta robots');
check(kkg_seo_filter_headers(array('X-Robots-Tag' => 'noindex, nofollow', 'Vary' => 'Accept-Encoding')) === array('Vary' => 'Accept-Encoding'), 'Active without blockers removes conflicting X-Robots-Tag');
$jupiterHead = '<script id="Cookiebot" src="https://consent.cookiebot.com/uc.js"></script><meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0" /><script>var t="<meta name=\'viewport\' content=\'keep\'>";</script><meta name="robots" content="index, follow">';
$cleanHead = kkg_seo_sanitize_wp_head($jupiterHead);
check(strpos($cleanHead, 'user-scalable=0') === false && strpos($cleanHead, '<meta charset="UTF-8"') === false && strpos($cleanHead, 'Cookiebot') !== false && strpos($cleanHead, 'var t=') !== false && strpos($cleanHead, 'content="index, follow"') !== false, 'Head sanitizer strips theme duplicate charset/viewport while keeping Cookiebot, scripts, and SEO meta');
unset($GLOBALS['kkg_test_privacy_url'], $GLOBALS['kkg_test_post_statuses'], $GLOBALS['kkg_test_options']['wp_page_for_privacy_policy']);
unset($GLOBALS['kkg_test_permalinks'], $GLOBALS['kkg_test_attachments'], $GLOBALS['kkg_test_is_page'], $GLOBALS['kkg_test_removed_actions'], $GLOBALS['kkg_test_added_filters']);
// PRIV-01 & PRIV-05: Privacy Policy status/identity guards and premature approval warning.
$baseActive = array_merge(kkg_settings(), array('mode' => 'active', 'page_id' => 5008, 'phone' => '62895339293140', 'consent_mode' => 'standalone',
    'privacy_reviewed' => 1, 'claims_reviewed' => 1, 'assets_reviewed' => 1, 'release_reviewed' => 1));
$GLOBALS['kkg_test_privacy_url'] = '';
$GLOBALS['kkg_test_options']['wp_page_for_privacy_policy'] = 0;
check(strpos(implode('|', kkg_release_blockers($baseActive)), 'Privacy Policy belum ditetapkan') !== false, 'Missing privacy policy blocks active mode');
$GLOBALS['kkg_test_options']['wp_page_for_privacy_policy'] = 5008;
$GLOBALS['kkg_test_privacy_url'] = 'https://example.test/grosir/';
check(strpos(implode('|', kkg_release_blockers($baseActive)), 'menunjuk ke halaman /grosir/') !== false, 'Landing page cannot double as Privacy Policy');
$GLOBALS['kkg_test_options']['wp_page_for_privacy_policy'] = 5010;
$GLOBALS['kkg_test_post_statuses'][5010] = 'draft';
check(strpos(implode('|', kkg_release_blockers($baseActive)), 'masih berstatus draft') !== false, 'Draft Privacy Policy blocks active mode');
$GLOBALS['kkg_test_post_statuses'][5010] = 'publish';
$GLOBALS['kkg_test_privacy_url'] = 'https://example.test/kebijakan-privasi/';
check(kkg_release_blockers($baseActive) === array(), 'Published separate Privacy Policy with all approvals clears blockers');
function wp_nonce_field($a = '') {}
function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; }
function selected($a, $b, $e = true) { return ''; }
function checked($a, $b, $e = true) { return $a == $b ? 'checked' : ''; }
function esc_textarea($t) { return esc_html($t); }
function submit_button($t = 'Save') {}
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging', 'page_id' => 5008, 'privacy_reviewed' => 1, 'release_reviewed' => 1, 'cleanup_enabled' => 1);
$GLOBALS['kkg_test_post_statuses'][5010] = 'draft';
ob_start();
kkg_admin_page();
$admWarn = ob_get_clean();
check(strpos($admWarn, 'Peringatan Status Approval (PRIV-01 / PRIV-05)') !== false && strpos($admWarn, 'masih berstatus draft') !== false, 'Admin page shows specific PRIV-01/PRIV-05 warning for premature approval');
unset($GLOBALS['kkg_test_privacy_url'], $GLOBALS['kkg_test_post_statuses'], $GLOBALS['kkg_test_options']['wp_page_for_privacy_policy']);
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging');
// Task A: Server-side cleanup guard & execution checks against isolated mock DB.
if (!defined('DB_NAME')) { define('DB_NAME', 'kkg_tests'); }
require_once KKG_DIR . 'includes/store.php';
class KkgMockCleanupWpdb {
    public $prefix = 'wp_';
    public $queries = array();
    public function prepare($sql, ...$args) {
        $i = 0;
        return preg_replace_callback('/%[ds]/', function ($m) use (&$i, $args) {
            $v = $args[$i++];
            return $m[0] === '%d' ? (string) (int) $v : "'" . addslashes((string) $v) . "'";
        }, $sql);
    }
    public function query($sql) { $this->queries[] = $sql; return 1; }
    public function get_var($sql) {
        $this->queries[] = $sql;
        if (strpos($sql, 'GET_LOCK(') !== false || strpos($sql, 'RELEASE_LOCK(') !== false) { return 1; }
        if (strpos($sql, 'MAX(id)') !== false) { return 42; }
        return 0;
    }
}
$GLOBALS['wpdb'] = new KkgMockCleanupWpdb();
$cleanupCases = array(
    array('privacy_reviewed=0', array('mode' => 'staging', 'page_id' => 5008, 'privacy_reviewed' => 0, 'cleanup_enabled' => 1), 5010, 'publish', 'https://example.test/kebijakan-privasi/', false),
    array('cleanup_enabled=0', array('mode' => 'staging', 'page_id' => 5008, 'privacy_reviewed' => 1, 'cleanup_enabled' => 0), 5010, 'publish', 'https://example.test/kebijakan-privasi/', false),
    array('privacy_unset', array('mode' => 'staging', 'page_id' => 5008, 'privacy_reviewed' => 1, 'cleanup_enabled' => 1), 0, 'publish', '', false),
    array('privacy_draft', array('mode' => 'staging', 'page_id' => 5008, 'privacy_reviewed' => 1, 'cleanup_enabled' => 1), 5010, 'draft', 'https://example.test/kebijakan-privasi/', false),
    array('privacy_points_to_grosir_id', array('mode' => 'staging', 'page_id' => 5008, 'privacy_reviewed' => 1, 'cleanup_enabled' => 1), 5008, 'publish', 'https://example.test/grosir/', false),
    array('privacy_points_to_grosir_slug_with_page_id_0', array('mode' => 'staging', 'page_id' => 0, 'privacy_reviewed' => 1, 'cleanup_enabled' => 1), 5008, 'publish', 'https://example.test/pmnov/grosir/', false),
    array('all_prerequisites_met', array('mode' => 'active', 'page_id' => 5008, 'privacy_reviewed' => 1, 'cleanup_enabled' => 1, 'retention_days' => 180), 5010, 'publish', 'https://example.test/kebijakan-privasi/', true),
);
foreach ($cleanupCases as $case) {
    list($label, $cfg, $ppId, $ppStatus, $ppUrl, $shouldDelete) = $case;
    $GLOBALS['wpdb']->queries = array();
    $GLOBALS['kkg_test_options']['kkg_settings'] = $cfg;
    $GLOBALS['kkg_test_options']['wp_page_for_privacy_policy'] = $ppId;
    $GLOBALS['kkg_test_post_statuses'][$ppId] = $ppStatus;
    $GLOBALS['kkg_test_privacy_url'] = $ppUrl;
    unset($GLOBALS['kkg_test_options']['kkg_health']);
    kkg_cleanup();
    check(empty($GLOBALS['kkg_test_options']['kkg_health']), 'kkg_cleanup ' . $label . ' runs without error');
    $log = implode("\n", $GLOBALS['wpdb']->queries);
    $deletedAttribution = strpos($log, 'DELETE FROM wp_kkg_events') !== false || strpos($log, 'DELETE FROM wp_kkg_references') !== false;
    check($deletedAttribution === $shouldDelete, 'kkg_cleanup ' . $label . ($shouldDelete ? ' runs retention delete' : ' blocks attribution delete'));
}
check((int) ($GLOBALS['kkg_test_options']['kkg_retention_cursor'] ?? 0) === 42, 'kkg_cleanup updates retention cursor when prerequisites pass');
unset($GLOBALS['kkg_test_privacy_url'], $GLOBALS['kkg_test_post_statuses'], $GLOBALS['kkg_test_options']['wp_page_for_privacy_policy'], $GLOBALS['kkg_test_options']['kkg_retention_cursor'], $GLOBALS['wpdb']);

// Cookiebot Consent Bridge enqueue & script attribute filter tests (non-/grosir/, disabled, standalone, external).
$runAssetCase = function (bool $isPage, string $consentMode, int $privacyReviewed = 1): array {
    $GLOBALS['kkg_test_is_page'] = $isPage;
    $GLOBALS['kkg_test_can_manage'] = true;
    $GLOBALS['kkg_test_options']['kkg_settings'] = array(
        'mode' => 'staging',
        'page_id' => 5009,
        'privacy_reviewed' => $privacyReviewed,
        'consent_mode' => $consentMode,
    );
    $GLOBALS['kkg_test_styles'] = array();
    $GLOBALS['kkg_test_scripts'] = array();
    $GLOBALS['kkg_test_inline_scripts'] = array();
    kkg_assets();
    return array($GLOBALS['kkg_test_styles'], $GLOBALS['kkg_test_scripts'], $GLOBALS['kkg_test_inline_scripts']);
};
list($wcStyles, $wcScripts) = $runAssetCase(false, 'external');
check($wcStyles === array() && $wcScripts === array(), 'non-/grosir/ page (WooCommerce/shop) enqueues no KK Grosir assets');
$otherTag = '<script src="https://example.test/pys.js"></script>';
check(kkg_script_loader_tag($otherTag, 'kk-grosir-cookiebot') === $otherTag, 'script_loader_tag skips non-/grosir/ pages');
check(kkg_inline_script_attributes(array('id' => 'kk-grosir-js-before')) === array('id' => 'kk-grosir-js-before'), 'inline_script_attributes skips non-/grosir/ pages');

list(, $unreviewedScripts, $unreviewedInline) = $runAssetCase(true, 'external', 0);
check(isset($unreviewedScripts['kk-grosir']) && !isset($unreviewedScripts['kk-grosir-cookiebot']), 'external without privacy_reviewed falls back to disabled and omits bridge');
check(strpos($unreviewedInline[0][1] ?? '', '"consentMode":"disabled"') !== false, 'unreviewed external exposes consentMode=disabled');

foreach (array('disabled', 'standalone') as $nonExtMode) {
    list(, $modeScripts, $modeInline) = $runAssetCase(true, $nonExtMode);
    check(isset($modeScripts['kk-grosir']) && !isset($modeScripts['kk-grosir-cookiebot']), "$nonExtMode mode omits cookiebot-bridge.js");
    check(strpos($modeInline[0][1] ?? '', '"consentMode":"' . $nonExtMode . '"') !== false, "$nonExtMode inline config matches mode");
    $kkgTag = '<script src="/assets/landing.js"></script>';
    check(kkg_script_loader_tag($kkgTag, 'kk-grosir') === $kkgTag, "$nonExtMode leaves kk-grosir script tag untouched");
    check(kkg_inline_script_attributes(array('id' => 'kk-grosir-js-before')) === array('id' => 'kk-grosir-js-before'), "$nonExtMode leaves inline attributes untouched");
}

list($extStyles, $extScripts, $extInline) = $runAssetCase(true, 'external');
check(isset($extStyles['kk-grosir']) && isset($extScripts['kk-grosir']), 'external mode enqueues core landing assets');
check(isset($extScripts['kk-grosir-cookiebot']) && $extScripts['kk-grosir-cookiebot'][1] === array('kk-grosir') && $extScripts['kk-grosir-cookiebot'][3] === true, 'external mode enqueues kk-grosir-cookiebot in footer after kk-grosir');
check(strpos($extInline[0][1] ?? '', '"consentMode":"external"') !== false, 'external mode exposes consentMode=external inline');
$landingTag = '<script src="/assets/landing.js" id="kk-grosir-js"></script>';
$bridgeTag = '<script src="/assets/cookiebot-bridge.js" id="kk-grosir-cookiebot-js"></script>';
$thirdPartyTag = '<script src="https://www.googletagmanager.com/gtag/js" id="google_gtagjs-js"></script>';
check(kkg_script_loader_tag($landingTag, 'kk-grosir') === '<script data-cookieconsent="ignore" src="/assets/landing.js" id="kk-grosir-js"></script>', 'external adds data-cookieconsent=ignore to kk-grosir');
$combinedTag = '<script data-cookieconsent="ignore" id="kk-grosir-js-before">window.KKG={"consentMode":"external"};</script>' . "\n" . '<script src="/assets/landing.js?ver=0.2.15" id="kk-grosir-js"></script>';
$expectedCombinedTag = '<script data-cookieconsent="ignore" id="kk-grosir-js-before">window.KKG={"consentMode":"external"};</script>' . "\n" . '<script data-cookieconsent="ignore" src="/assets/landing.js?ver=0.2.15" id="kk-grosir-js"></script>';
check(kkg_script_loader_tag($combinedTag, 'kk-grosir') === $expectedCombinedTag, 'external adds data-cookieconsent=ignore to both combined WP_Scripts tags without duplication');
$combinedExplicitTag = '<script data-cookieconsent="ignore" id="kk-grosir-js-before">window.KKG={"consentMode":"external"};</script>' . "\n" . '<script data-cookieconsent="necessary" src="/assets/landing.js?ver=0.2.15" id="kk-grosir-js"></script>';
check(kkg_script_loader_tag($combinedExplicitTag, 'kk-grosir') === $combinedExplicitTag, 'script_loader_tag preserves explicit data-cookieconsent on second tag in combined output');
check(kkg_script_loader_tag($bridgeTag, 'kk-grosir-cookiebot') === '<script data-cookieconsent="ignore" src="/assets/cookiebot-bridge.js" id="kk-grosir-cookiebot-js"></script>', 'external adds data-cookieconsent=ignore to kk-grosir-cookiebot');
check(kkg_script_loader_tag('<script data-cookieconsent="necessary" src="/assets/cookiebot-bridge.js"></script>', 'kk-grosir-cookiebot') === '<script data-cookieconsent="necessary" src="/assets/cookiebot-bridge.js"></script>', 'script_loader_tag preserves explicit data-cookieconsent attribute');
check(kkg_script_loader_tag($thirdPartyTag, 'google_gtagjs') === $thirdPartyTag, 'external never alters third-party Site Kit / PYS / WooCommerce scripts');
check(kkg_inline_script_attributes(array('id' => 'kk-grosir-js-before')) === array('id' => 'kk-grosir-js-before', 'data-cookieconsent' => 'ignore'), 'external adds data-cookieconsent=ignore to kk-grosir-js-before');
check(kkg_inline_script_attributes(array('id' => 'kk-grosir-js-before', 'data-cookieconsent' => 'necessary')) === array('id' => 'kk-grosir-js-before', 'data-cookieconsent' => 'necessary'), 'inline_script_attributes preserves explicit data-cookieconsent attribute');
check(kkg_inline_script_attributes(array('id' => 'woocommerce-inline-js')) === array('id' => 'woocommerce-inline-js'), 'external never alters non-KKG inline scripts');
unset($GLOBALS['kkg_test_is_page'], $GLOBALS['kkg_test_can_manage'], $GLOBALS['kkg_test_styles'], $GLOBALS['kkg_test_scripts'], $GLOBALS['kkg_test_inline_scripts']);

// Invoice proof module tests: asset validation, date formatting, approval/staging gating, independent rendering, zero PII leakage.
foreach (array('assets/invoices/../logo-kk.webp', 'assets/invoices/invoice-01.png', 'assets/invoices/missing.webp', '/etc/passwd') as $badAsset) {
    check(kkg_invoice_asset_url($badAsset) === '', 'Invalid invoice asset path rejected: ' . $badAsset);
}
foreach (array('assets/invoices/invoice-01.webp', 'assets/invoices/invoice-02.webp', 'assets/invoices/invoice-03.webp') as $goodAsset) {
    check(kkg_invoice_asset_url($goodAsset) !== '', 'Bundled redacted invoice WebP resolves: ' . $goodAsset);
}
check(kkg_invoice_format_date('2026-10-29') === '29 Oktober 2026' && kkg_invoice_format_date('2026-02-30') === '' && kkg_invoice_format_date('29-10-2026') === '', 'Invoice date formatter validates calendar dates');
check(count(kkg_invoices_data()) === 3, 'Three approved invoice records registered');
check(count(kkg_visible_invoices(array('mode' => 'active'))) === 3, 'Three approved invoices render publicly in active mode');
$unapprovedInvoiceOnly = array(
    array('id' => 'inv-pending', 'date' => '2026-10-15', 'category' => 'Bra Wanita', 'image' => 'assets/invoices/invoice-01.webp', 'is_verified' => true, 'is_approved_for_publication' => false, 'is_placeholder' => false),
);
check(kkg_visible_invoices(array('mode' => 'active'), $unapprovedInvoiceOnly) === array(), 'Unapproved invoices never render in active mode');
$GLOBALS['kkg_test_can_manage'] = false;
check(kkg_visible_invoices(array('mode' => 'staging'), $unapprovedInvoiceOnly) === array(), 'Non-admin cannot view unapproved invoice candidates in staging');
$GLOBALS['kkg_test_can_manage'] = true;
check(count(kkg_visible_invoices(array('mode' => 'staging'), $unapprovedInvoiceOnly)) === 1, 'Admin sees unapproved verified invoice candidates in staging');
$invoiceFilterOverride = array(
    array('id' => 'inv-ok', 'date' => '2026-10-15', 'category' => 'Bra Wanita', 'image' => 'assets/invoices/invoice-01.webp', 'is_verified' => true, 'is_approved_for_publication' => true, 'is_placeholder' => false),
    array('id' => 'inv-unapproved', 'date' => '2026-10-16', 'category' => 'Kaum', 'image' => 'assets/invoices/invoice-02.webp', 'is_verified' => true, 'is_approved_for_publication' => false, 'is_placeholder' => false),
    array('id' => 'inv-placeholder', 'date' => '2026-10-17', 'category' => 'Handuk', 'image' => 'assets/invoices/invoice-03.webp', 'is_verified' => true, 'is_approved_for_publication' => true, 'is_placeholder' => true),
    array('id' => 'inv-missing', 'date' => '2026-10-18', 'category' => 'Kaos Kaki', 'image' => 'assets/invoices/nonexistent.webp', 'is_verified' => true, 'is_approved_for_publication' => true, 'is_placeholder' => false),
);
$activeInv = kkg_visible_invoices(array('mode' => 'active'), $invoiceFilterOverride);
check(count($activeInv) === 1 && $activeInv[0]['id'] === 'inv-ok' && $activeInv[0]['date_label'] === '15 Oktober 2026', 'Active invoice filter admits only verified approved non-placeholder records with existing WebP');
// Independent rendering when testimonials is empty & invoices has approved data
$GLOBALS['kkg_test_filter_callbacks']['kkg_testimonials_items'][] = static function () { return array(); };
$GLOBALS['kkg_test_filter_callbacks']['kkg_invoices_items'][] = static function () use ($invoiceFilterOverride) { return $invoiceFilterOverride; };
$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'active', 'phone' => '62895339293140');
$independentHtml = kkg_render();
check(strpos($independentHtml, 'data-section="testimonials"') === false && strpos($independentHtml, 'data-kkg-proof-data') === false, 'Empty testimonials omits testimonial section and proof JSON');
check(strpos($independentHtml, 'data-section="invoices"') !== false && strpos($independentHtml, 'data-kkg-invoice-data') !== false && strpos($independentHtml, 'data-kkg-lightbox') !== false, 'Invoices section and lightbox render independently even when testimonials is empty');
check(strpos($independentHtml, 'kkg-invoices-grid--1') !== false, 'Single approved invoice receives centered single-card grid class');
foreach (array('031-5476283', '085.100', 'ADELIA', '010-2111590', '010-8899983', 'FADILMAN', 'DINA NUR', 'RATNA', '7.086.285', '21.522.250', '6.510.000', 'JN/KK-') as $sensitiveText) {
    check(stripos($stagingHtml . "\n" . $independentHtml, $sensitiveText) === false, 'No sensitive raw invoice PII/amount leaked into HTML: ' . $sensitiveText);
}
unset($GLOBALS['kkg_test_filter_callbacks']['kkg_testimonials_items'], $GLOBALS['kkg_test_filter_callbacks']['kkg_invoices_items'], $GLOBALS['kkg_test_can_manage']);

$GLOBALS['kkg_test_options']['kkg_settings'] = array('mode' => 'staging');
echo "PHP domain: $checks checks passed\n";
