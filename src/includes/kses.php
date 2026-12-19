<?php
/**
 * Custom KSES to allow some otherwise excluded attributes.
 *
 * @category Utilities
 * @package  My Calendar
 * @author   Joe Dolson
 * @license  GPLv2
 * @link     https://www.joedolson.com/my-calendar/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replace quotes that have been changed to double quotes by `wp_kses_hair` with single quotes.
 *
 * @param string $modified Templates that have been processed by `wp_kses`.
 * @param string $original Template originally passed to `wp_kses`.
 *
 * @return string Fixed template.
 */
function mc_kses_replacement( $modified, $original ) {
	// wp_kses_hair replaces single quoted attributes with double quotes, breaking templates.
	// Replace single quotes from the original string that are now double quotes.
	$original  = str_split( wp_unslash( $original ) );
	$sanitized = str_split( $modified );
	foreach ( $sanitized as $position => $char ) {
		if ( '"' === $char && isset( $original[ $position ] ) && $char !== $original[ $position ] ) {
			$sanitized[ $position ] = $original[ $position ];
		}
	}
	$template = implode( '', $sanitized );

	return $template;
}

/**
 * Execute KSES post on strings, otherwise, return as is.
 *
 * @param string $input Any string.
 *
 * @return string Value passed or cleaned string
 */
function mc_kses_post( $input ) {
	if ( ! is_string( $input ) ) {
		return $input;
	} else {
		return wp_kses( $input, 'mycalendar' );
	}
}

/**
 * Decode HTML entities (including multiply-encoded ones) so that encoded markup is exposed before filtering.
 *
 * @param string $input Any string.
 *
 * @return string Decoded string.
 */
function mc_decode_entities( $input ) {
	if ( ! is_string( $input ) ) {
		return $input;
	}
	for ( $i = 0; $i < 3; $i++ ) {
		$decoded = html_entity_decode( $input, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $decoded === $input ) {
			break;
		}
		$input = $decoded;
	}

	return $input;
}

/**
 * Sanitize a title: decode entities, then run KSES so encoded markup is stripped.
 *
 * @param string $input Title string.
 *
 * @return string Cleaned string.
 */
function mc_kses_title( $input ) {
	return mc_kses_post( mc_decode_entities( $input ) );
}

add_filter( 'wp_kses_allowed_html', 'mc_allowed_tags', 10, 2 );
/**
 * My Calendar needs to allow input and select in posts and a variety of other key elements; also provide support for schema.org data.
 * Call using wp_kses( $data, 'mycalendar' );
 *
 * @param array  $tags Original allowed tags.
 * @param string $context Custom context for My Calendar to avoid running elsewhere.
 *
 * @return array tags
 */
function mc_allowed_tags( $tags, $context ) {
	if ( 'mycalendar' === $context ) {
		global $allowedposttags;
		$tags = $allowedposttags;

		if ( current_user_can( 'unfiltered_html' ) ) {
			$tags['input'] = array(
				'type'             => true,
				'value'            => true,
				'name'             => true,
				'class'            => true,
				'aria-labelledby'  => true,
				'aria-describedby' => true,
				'disabled'         => true,
				'readonly'         => true,
				'min'              => true,
				'max'              => true,
				'id'               => true,
				'checked'          => true,
				'required'         => true,
			);

			$tags['select'] = array(
				'name'  => true,
				'id'    => true,
				'class' => true,
			);

			$tags['option'] = array(
				'value'    => true,
				'selected' => true,
			);

			$formtags     = ( isset( $tags['form'] ) && is_array( $tags['form'] ) ) ? $tags['form'] : array();
			$tags['form'] = array_merge(
				$formtags,
				array(
					'action' => true,
					'method' => true,
					'class'  => true,
					'id'     => true,
				)
			);
		}

		$tags['time'] = array(
			'datetime' => true,
			'class'    => true,
		);

		$tags['button'] = array_merge(
			$tags['button'],
			array(
				'name'     => true,
				'type'     => true,
				'disabled' => true,
				'class'    => true,
			)
		);

		$tags['div'] = array_merge(
			$tags['div'],
			array(
				'class'     => true,
				'id'        => true,
				'aria-live' => true,
			)
		);

		$tags['fieldset'] = array_merge( $tags['fieldset'], array() );
		$tags['legend']   = array_merge( $tags['legend'], array() );
		$tags['p']        = array_merge(
			$tags['p'],
			array(
				'class' => true,
			)
		);

		$tags['img'] = array_merge(
			$tags['img'],
			array(
				'class'    => true,
				'src'      => true,
				'alt'      => true,
				'width'    => true,
				'height'   => true,
				'id'       => true,
				'longdesc' => true,
				'tabindex' => true,
			)
		);

		$tags['svg'] = array(
			'class'           => true,
			'style'           => true,
			'focusable'       => true,
			'role'            => true,
			'aria-labelledby' => true,
			'xmlns'           => true,
			'viewbox'         => true,
		);

		$tags['g'] = array(
			'fill' => true,
		);

		$tags['title'] = array(
			'id'    => true,
			'title' => true,
		);

		$tags['path'] = array(
			'd'     => true,
			'title' => true,
		);

		$tags['iframe'] = array(
			'width'           => true,
			'height'          => true,
			'src'             => true,
			'frameborder'     => true,
			'title'           => true,
			'allow'           => true,
			'allowfullscreen' => true,
		);

		$tags['th'] = array(
			'aria-sort' => true,
		);

		$tags['a'] = array(
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'href'             => true,
			'class'            => true,
			'target'           => true,
			'aria-pressed'     => true,
			'aria-current'     => true,
		);
	}

	return apply_filters( 'mc_kses_post', $tags );
}

/**
 * Extend the post KSES allowed elements for rendering forms and calendar markup.
 *
 * @return array
 */
function mc_kses_elements() {
	$elements = array(
		'svg'              => array(
			'class'           => array(),
			'style'           => array(),
			'focusable'       => array(),
			'role'            => array(),
			'aria-labelledby' => array(),
			'xmlns'           => array(),
			'viewbox'         => array(),
		),
		'g'                => array(
			'fill' => array(),
		),
		'path'             => array(
			'd'    => array(),
			'fill' => array(),
		),
		'option'           => array(
			'value'       => array(),
			'selected'    => array(),
			'data-period' => array(),
		),
		'select'           => array(
			'id'               => array(),
			'aria-describedby' => array(),
			'aria-labelledby'  => array(),
			'name'             => array(),
			'disabled'         => array(),
			'min'              => array(),
			'max'              => array(),
			'required'         => array(),
			'readonly'         => array(),
			'autocomplete'     => array(),
			'class'            => array(),
		),
		'input'            => array(
			'id'               => array(),
			'class'            => array(),
			'aria-describedby' => array(),
			'aria-labelledby'  => array(),
			'value'            => array(),
			'type'             => array(),
			'name'             => array(),
			'size'             => array(),
			'checked'          => array(),
			'disabled'         => array(),
			'min'              => array(),
			'max'              => array(),
			'required'         => array(),
			'readonly'         => array(),
			'autocomplete'     => array(),
			'placeholder'      => array(),
			'data-variable'    => array(),
			'maxlength'        => array(),
			'step'             => array(),
			'data-context'     => array(),
			'data-action'      => array(),
		),
		'textarea'         => array(
			'required'    => array(),
			'placeholder' => array(),
			'tabindex'    => array(),
		),
		'form'             => array(
			'id'     => array(),
			'name'   => array(),
			'action' => array(),
			'method' => array(),
			'class'  => array(),
			'role'   => array(),
		),
		'button'           => array(
			'aria-disabled' => array(),
			'aria-selected' => array(),
			'aria-haspopup' => array(),
			'aria-pressed'  => array(),
		),
		'div'              => array(
			'tabindex' => array(),
		),
		'img'              => array(
			'tabindex' => true,
			'srcset'   => true,
			'sizes'    => true,
		),
		'th'               => array(
			'aria-sort' => array(),
		),
		'a'                => array(
			'aria-pressed' => array(),
		),
		'duet-date-picker' => array(
			'identifier'        => array(),
			'first-day-of-week' => array(),
			'name'              => array(),
			'value'             => array(),
			'required'          => array(),
		),
		'time'             => array(
			'data-label' => array(),
			'class'      => array(),
			'datetime'   => array(),
		),
		'iframe'           => array(
			'width'           => array(),
			'height'          => array(),
			'src'             => array(),
			'title'           => array(),
			'frameborder'     => array(),
			'allow'           => array(),
			'allowfullscreen' => array(),
		),
	);

	$allowed = wp_kses_allowed_html( 'post' );
	foreach ( $elements as $element => $attributes ) {
		if ( isset( $allowed[ $element ] ) ) {
			$allowed[ $element ] += $attributes;
		} else {
			$allowed[ $element ] = $attributes;
		}
	}

	return $allowed;
}
