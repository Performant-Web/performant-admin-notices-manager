<?php
/**
 * NoticeParser: captured output to notices.
 *
 * @package Performant\AdminNoticesManager
 */

namespace Performant\AdminNoticesManager\Tests;

use Performant\AdminNoticesManager\NoticeParser;
use WP_UnitTestCase;

/**
 * Covers NoticeParser.
 */
class NoticeParserTest extends WP_UnitTestCase {

	private const SRC = array(
		'kind' => 'plugin',
		'slug' => 'a',
	);

	public function test_one_warning_notice() {
		$html = '<div class="notice notice-warning is-dismissible"><p>A</p></div>';
		$out  = NoticeParser::parse( $html, self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( 'warning', $out[0]['type'] );
		$this->assertSame( 'A', $out[0]['text'] );
		$this->assertSame( $html, $out[0]['markup'] );
	}

	public function test_type_table() {
		$rows = array(
			'notice-error'    => 'error',
			'error'           => 'error',
			'notice-warning'  => 'warning',
			'update-nag'      => 'warning',
			'notice-success'  => 'success',
			'updated'         => 'success',
			'notice-info'     => 'info',
			'my-plugin-alert' => 'none',
		);
		foreach ( $rows as $class => $type ) {
			$out = NoticeParser::parse( '<div class="' . $class . '"><p>x</p></div>', self::SRC );
			$this->assertSame( $type, $out[0]['type'], $class );
		}
		$out = NoticeParser::parse( '<div><p>x</p></div>', self::SRC );
		$this->assertSame( 'none', $out[0]['type'] );
	}

	public function test_siblings_and_nesting() {
		$out = NoticeParser::parse( "<div class=\"notice\"><p>One</p></div>\n<div class=\"notice\"><p>Two</p></div>", self::SRC );
		$this->assertCount( 2, $out );
		$this->assertSame( 'One', $out[0]['text'] );
		$this->assertSame( 'Two', $out[1]['text'] );

		$nested = '<div class="notice"><div class="notice notice-error"><p>In</p></div><p>Out</p></div>';
		$out    = NoticeParser::parse( $nested, self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( $nested, $out[0]['markup'] );
	}

	public function test_empty_and_plain_text() {
		$this->assertSame( array(), NoticeParser::parse( " \n\t ", self::SRC ) );
		$out = NoticeParser::parse( 'Hello', self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( 'none', $out[0]['type'] );
		$this->assertSame( 'Hello', $out[0]['text'] );
	}

	public function test_hash_stability() {
		$a = '<div class="notice"><p>Hi <a href="?_wpnonce=111">go</a></p></div>';
		$b = '<div class="notice"><p>Hi <a href="?_wpnonce=222">go</a></p></div>';
		$c = '<div class="notice"><p>Hi <a href="?_wpnonce=111">stop</a></p></div>';
		$h = NoticeParser::parse( $a, self::SRC )[0]['hash'];
		$this->assertSame( $h, NoticeParser::parse( $a, self::SRC )[0]['hash'] );
		$this->assertSame( $h, NoticeParser::parse( $b, self::SRC )[0]['hash'] );
		$this->assertNotSame( $h, NoticeParser::parse( $c, self::SRC )[0]['hash'] );
		$other = array(
			'kind' => 'plugin',
			'slug' => 'b',
		);
		$this->assertNotSame( $h, NoticeParser::parse( $a, $other )[0]['hash'] );
	}

	public function test_top_level_comment_before_notice_is_not_a_notice() {
		$out = NoticeParser::parse( "<!-- plugin x -->\n<div class=\"notice notice-error\"><p>E</p></div>", self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( 'error', $out[0]['type'] );
		$this->assertSame( 'E', $out[0]['text'] );
	}

	public function test_top_level_comment_after_notice_is_not_a_notice() {
		$out = NoticeParser::parse( "<div class=\"notice notice-error\"><p>E</p></div>\n<!-- end -->", self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( 'error', $out[0]['type'] );
	}

	public function test_top_level_comment_between_notices_is_not_a_notice() {
		$out = NoticeParser::parse( '<div class="notice notice-error"><p>A</p></div><!-- mid --><div class="notice notice-info"><p>B</p></div>', self::SRC );
		$this->assertCount( 2, $out );
		$this->assertSame( 'error', $out[0]['type'] );
		$this->assertSame( 'info', $out[1]['type'] );
	}

	public function test_comment_only_output_gives_no_notice() {
		$this->assertSame( array(), NoticeParser::parse( '<!-- a -->  <!-- b -->', self::SRC ) );
	}

	public function test_text_around_a_comment_is_kept_byte_for_byte() {
		$text = 'Text <!-- c --> more';
		$out  = NoticeParser::parse( $text, self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( $text, $out[0]['markup'] );
	}

	public function test_comment_inside_a_notice_stays_in_its_markup() {
		$html = '<div class="notice notice-error"><!-- in --><p>A</p></div>';
		$out  = NoticeParser::parse( $html, self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( $html, $out[0]['markup'] );
	}

	public function test_invalid_utf8() {
		$out = NoticeParser::parse( "<div class=\"notice\"><p>Bad \xC3\x28 byte</p></div>", self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( $out[0]['text'], wp_check_invalid_utf8( $out[0]['text'] ) );
		$this->assertStringStartsWith( 'Bad', $out[0]['text'] );
		$this->assertStringEndsWith( 'byte', $out[0]['text'] );
	}

	public function test_one_megabyte_notice() {
		$html = '<div class="notice"><p>' . str_repeat( '<b>x</b> ', 115000 ) . '</p></div>';
		$this->assertGreaterThan( 1000000, strlen( $html ) );
		$out = NoticeParser::parse( $html, self::SRC );
		$this->assertCount( 1, $out );
		$this->assertSame( strlen( $html ), strlen( $out[0]['markup'] ) );
	}
}
