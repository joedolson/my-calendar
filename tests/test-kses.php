<?php
/**
 * KSES allowlist tests.
 *
 * @package MyCalendar
 */

/**
 * Covers calendar markup and submitted content sanitization.
 */
class Tests_My_Calendar_Kses extends WP_UnitTestCase {
	/**
	 * Calendar markup retains post rules and the extra form and calendar attributes.
	 */
	public function test_elements_extend_post_rules() {
		$post_rules = wp_kses_allowed_html( 'post' );
		$mc_rules   = mc_kses_elements();

		foreach ( $post_rules as $element => $attributes ) {
			$this->assertArrayHasKey( $element, $mc_rules );
			foreach ( $attributes as $attribute => $rule ) {
				$this->assertArrayHasKey( $attribute, $mc_rules[ $element ] );
				$this->assertSame( $rule, $mc_rules[ $element ][ $attribute ] );
			}
		}

		$html = '<h2 title="Heading">Events</h2><a href="https://example.com" rel="next">Link</a>'
			. '<form method="post"><input name="search" data-action="filter" />'
			. '<button type="submit" aria-pressed="false" data-action="search">Search</button></form>'
			. '<table><tr><th scope="col" aria-sort="ascending">Date</th></tr></table>'
			. '<time datetime="2026-01-01" data-label="Date">January</time>'
			. '<svg viewbox="0 0 10 10"><path d="M0 0" fill="red"></path></svg>';

		if ( method_exists( $this, 'assertEqualHTML' ) ) {
			$this->assertEqualHTML( $html, wp_kses( $html, $mc_rules ) );
		} else {
			$this->assertSame( $html, wp_kses( $html, $mc_rules ) );
		}

		$unsafe = '<script>alert(1)</script><a href="javascript:alert(1)" onclick="alert(1)">Bad link</a>';
		$this->assertSame( wp_kses_post( $unsafe ), wp_kses( $unsafe, $mc_rules ) );
	}

	/**
	 * Input sanitization remains separate from the form-rendering allowlist.
	 */
	public function test_post_sanitization_restricts_forms_for_unprivileged_users() {
		wp_set_current_user( 0 );
		$html = '<form method="post">Example<input name="search" /></form>';

		$this->assertSame( 'Example', mc_kses_post( $html ) );
		if ( method_exists( $this, 'assertEqualHTML' ) ) {
			$this->assertEqualHTML( $html, wp_kses( $html, mc_kses_elements() ) );
		} else {
			$this->assertSame( $html, wp_kses( $html, mc_kses_elements() ) );
		}
		$this->assertSame( 42, mc_kses_post( 42 ) );
	}
}
