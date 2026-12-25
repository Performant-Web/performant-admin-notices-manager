<?php
/**
 * Sanitiser: held markup to safe markup.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\Sanitiser;
use WP_UnitTestCase;

/**
 * Covers Sanitiser (SPEC §9 component 8, §13 Escaping, F2).
 */
class SanitiserTest extends WP_UnitTestCase {

	public function test_scripts_styles_iframes_and_forms_are_removed() {
		$cases = array(
			'<script>alert(1)</script><p>Hi</p>',
			'<style>p{color:red}</style><p>Hi</p>',
			'<iframe src="https://example.test/"></iframe><p>Hi</p>',
			'<form action="/x"><input type="text" name="a"></form><p>Hi</p>',
			'<select><option>a</option></select><p>Hi</p>',
			'<textarea>x</textarea><p>Hi</p>',
		);
		foreach ( $cases as $markup ) {
			$out = Sanitiser::clean( $markup );
			$this->assertTrue( $out['removed'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<script', $out['html'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<style', $out['html'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<iframe', $out['html'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<form', $out['html'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<input', $out['html'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<select', $out['html'], $markup );
			$this->assertStringNotContainsStringIgnoringCase( '<textarea', $out['html'], $markup );
		}
	}

	public function test_event_handlers_and_javascript_links_are_removed() {
		$out = Sanitiser::clean( '<a href="#" onclick="x()">Go</a>' );
		$this->assertTrue( $out['removed'] );
		$this->assertStringContainsString( '<a href="#">Go</a>', $out['html'] );
		$this->assertStringNotContainsStringIgnoringCase( 'onclick', $out['html'] );

		$out = Sanitiser::clean( '<a href="javascript:alert(1)">Go</a>' );
		$this->assertTrue( $out['removed'] );
		$this->assertStringNotContainsStringIgnoringCase( 'href', $out['html'] );
		$this->assertStringNotContainsStringIgnoringCase( 'javascript', $out['html'] );
	}

	public function test_link_with_nonce_is_kept() {
		$url = 'https://example.test/wp-admin/admin.php?page=x&action=y&_wpnonce=abc123';
		$out = Sanitiser::clean( '<a href="' . $url . '">Open</a>' );
		$this->assertFalse( $out['removed'] );
		$this->assertStringContainsString( '_wpnonce=abc123', html_entity_decode( $out['html'] ) );
	}

	public function test_button_is_kept_and_dismiss_class_is_dropped() {
		$out = Sanitiser::clean( '<button type="button" class="button">Ok</button>' );
		$this->assertFalse( $out['removed'] );
		// wp_kses may reorder attributes, so check each one rather than the exact string.
		$this->assertMatchesRegularExpression( '/^<button(?=[^>]*\btype="button")(?=[^>]*\bclass="button")[^>]*>Ok<\/button>$/', $out['html'] );

		$out = Sanitiser::clean( '<div class="notice is-dismissible"><p>Hi</p></div>' );
		$this->assertStringContainsString( '<div class="notice">', $out['html'] );
		$this->assertStringNotContainsString( 'is-dismissible', $out['html'] );
	}

	public function test_plain_notice_comes_back_unchanged() {
		$html = '<div class="notice notice-info"><p><strong>Hi</strong></p></div>';
		$out  = Sanitiser::clean( $html );
		$this->assertSame( $html, $out['html'] );
		$this->assertFalse( $out['removed'] );
	}

	public function test_cut_markup_is_balanced() {
		$out = Sanitiser::clean( '<div class="notice"><p>Hel' );
		$this->assertStringContainsString( '</p>', $out['html'] );
		$this->assertStringContainsString( '</div>', $out['html'] );
	}
}
