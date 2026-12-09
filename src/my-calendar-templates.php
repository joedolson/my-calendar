<?php
/**
 * Draw templates for My Calendar events.
 *
 * @category Calendar
 * @package  My Calendar
 * @author   Joe Dolson
 * @license  GPLv2
 * @link     https://www.joedolson.com/my-calendar/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echoing version of mc_draw_template(). Draws and prints a template.
 *
 * @param array  $tags associative array of information to be parsed.
 * @param string $template Template containing tags wrapped in curly braces using keys of passed array.
 * @param string $type Information about view type to inform templates of variations in rendering.
 */
function mc_template( $tags, $template, $type = 'list' ) {
	echo wp_kses( mc_draw_template( $tags, $template, $type ), mc_kses_elements() );
}

/**
 * Draw array of information into a template with {$key} formatted tags
 *
 * @param array       $data associative array of information to be parsed.
 * @param string      $template template containing braced tags (e.g. `{title}`) using keys of passed array.
 * @param string      $type my calendar needs to render a different link for list versions and other views.
 * @param object|bool $event Event object. Optional.
 *
 * @return string HTML output of template.
 */
function mc_draw_template( $data, $template, $type = 'list', $event = false ) {
	// Get the default list variant.
	$original_default = mc_widget_default_list_template();
	$default_template = mc_get_option( 'list_template', 'list' );
	$is_custom        = ( $template !== $original_default && $template !== $default_template ) ? true : false;
	if ( 'list' === $default_template && ! $is_custom && ! str_contains( $template, 'list_preset_' ) ) {
		$template = $original_default;
	}
	if ( str_contains( $template, 'list_preset_' ) ) {
		$meta_type = 'list';
		$template  = ( str_contains( $template, 'list_preset_' ) ) ? $template : $default_template;
		$template  = mc_get_preset_template( $template );
	} else {
		$meta_type = $type;
	}
	if ( is_object( $event ) ) {
		$description_fields = array( 'excerpt', 'description', 'description_raw', 'description_stripped', 'ical_excerpt', 'shortdesc', 'shortdesc_raw', 'shortdesc_stripped', 'ical_desc' );
		/**
		 * Filter fields that `mc_inner_content` runs on in templates.
		 *
		 * @hook mc_inner_content_template_fields
		 *
		 * @param array  $description_fields Array of template tags containing event description data.
		 * @param object $event Event object.
		 */
		$description_fields = apply_filters( 'mc_inner_content_template_fields', $description_fields, $event );
		foreach ( $description_fields as $field ) {
			if ( isset( $data[ $field ] ) ) {
				/**
				 * Filter event content inside wrapper.
				 *
				 * @hook mc_inner_content
				 *
				 * @param string $detail Event details.
				 * @param object $event My Calendar event object.
				 * @param string $type View type.
				 * @param string $time View timeframe. Empty when run as a pre-templating filter.
				 *
				 * @return string Returning any non-empty string will shortcircuit template drawing.
				 */
				$data[ $field ] = apply_filters( 'mc_inner_content', $data[ $field ], $event, $meta_type, '' );
			}
		}
	}
	$original = $template;
	add_filter( 'wp_kses_force_legacy_parser', '__return_true' );
	$template = wp_kses_post( wp_unslash( $template ) );
	remove_filter( 'wp_kses_force_legacy_parser', '__return_true' );
	$template = mc_kses_replacement( $template, $original );
	// If there are no brace characters, there is nothing to replace.
	if ( strpos( $template, '{' ) === false ) {
		return trim( $template );
	}
	// If the data passed is not an array or is empty, return empty string.
	if ( ! is_array( $data ) || empty( $data ) ) {
		return '';
	}
	foreach ( $data as $key => $value ) {
		if ( is_object( $value ) ) {
			_doing_it_wrong( 'mc_draw_template', esc_html__( 'Passing an object to mc_draw_template() is not supported. Pass an array instead.', 'my-calendar' ), '3.8.12' );
		} elseif ( strpos( $template, '{' . $key ) !== false ) {
			if ( 'list' !== $meta_type ) {
				if ( 'link' === $key && '' === $value ) {
					$value = mc_get_uri( false, $data );
				}
				if ( 'guid' !== $key ) {
					$value = htmlentities( $value );
				}
			}
			if ( strpos( $template, '{' . $key . ' ' ) !== false ) {
				// only do preg_match if appropriate.
				preg_match_all( '/{' . $key . '\b(?>\s+(?:before="([^"]*)"|after="([^"]*)"|format="([^"]*)")|[^\s}]+|\s+){0,3}}/', $template, $matches, PREG_PATTERN_ORDER );
				if ( $matches ) {
					$number = count( $matches[0] );
					for ( $i = 0; $i < $number; $i++ ) {
						$orig   = $value;
						$before = $matches[1][ $i ];
						$after  = $matches[2][ $i ];
						$format = $matches[3][ $i ];
						if ( '' !== $format ) {
							$value = date_i18n( wp_unslash( $format ), strtotime( wp_unslash( $value ) ) );
						}
						$value    = ( '' === (string) trim( $value ) ) ? '' : $before . $value . $after;
						$search   = $matches[0][ $i ];
						$template = str_replace( $search, $value, $template );
						$value    = $orig;
					}
				}
			} else {
				// don't do preg match for simple templates.
				$template = wp_unslash( str_replace( '{' . $key . '}', $value, $template ) );
			}
			// End {$key check.
		}
	}
	/**
	 * Filter a rendered My Calendar template after parsing.
	 *
	 * @hook mc_template
	 *
	 * @param string $template Formatted HTML output of a template.
	 * @param array  $array Array of arguments passed to template.
	 * @param string $type Type of view being rendered.
	 * @param object $event Event object.
	 *
	 * @return string Formatted HTML.
	 */
	$template = apply_filters( 'mc_template', $template, $data, $meta_type, $event );

	return wp_kses( wp_unslash( trim( $template ) ), mc_kses_elements() );
}

/**
 * Convert a legacy event template into the contents of a PHP template.
 *
 * The discarded list contains the tag, attribute, and value of each ignored
 * modifier. Custom tags are retained and resolved when the template is rendered.
 *
 * @param string $template Legacy template markup.
 * @param string $type Legacy template type.
 *
 * @return array|WP_Error Original and converted templates, target file, and discarded modifiers, or an invalid-type error.
 */
function mc_convert_legacy_template( $template, $type ) {
	$files = array(
		'grid'    => 'event/calendar.php',
		'list'    => 'event/list.php',
		'mini'    => 'event/mini.php',
		'card'    => 'event/card.php',
		'details' => 'event/single.php',
		'custom'  => 'event/upcoming.php',
	);
	if ( ! isset( $files[ $type ] ) ) {
		return new WP_Error( 'invalid_template_type', __( 'Invalid legacy template type.', 'my-calendar' ) );
	}

	$date_tags        = array(
		'date',
		'enddate',
		'date_utc',
		'date_end_utc',
		'time',
		'time24',
		'endtime',
		'dtstart',
		'dtend',
		'began',
		'ical_start',
		'ical_end',
		'ical_date_start',
		'ical_date_end',
	);
	$php_string       = static function ( $value ) {
		if ( '' === $value ) {
			return "''";
		}
		$parts = preg_split( '/(\r\n|\r|\n)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		foreach ( $parts as &$part ) {
			if ( "\r\n" === $part ) {
				$part = '"\r\n"';
			} elseif ( "\r" === $part ) {
				$part = '"\r"';
			} elseif ( "\n" === $part ) {
				$part = '"\n"';
			} else {
				$part = var_export( $part, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generate a safe PHP string literal.
			}
		}
		unset( $part );
		return implode( ' . ', $parts );
	};
	$normalize_markup = static function ( $markup ) {
		return preg_replace_callback(
			'~"[^"]*"(*SKIP)(*F)|(\s+[^\s=<>/\'"]+\s*=\s*)\'([^\']*)\'~',
			static function ( $attribute ) {
				if ( preg_match( '/\{[a-zA-Z_][a-zA-Z0-9_-]*\s+[^}]*"/', $attribute[2] ) ) {
					return $attribute[0];
				}
				return $attribute[1] . '"' . str_replace( '"', '&quot;', $attribute[2] ) . '"';
			},
			$markup
		);
	};
	$tag_pattern      = '\{([a-zA-Z_][a-zA-Z0-9_-]*)((?:\s+[a-zA-Z_][a-zA-Z0-9_-]*="[^"]*")*)\s*\}';
	$normalize_tags   = static function ( $markup ) use ( $normalize_markup, $tag_pattern ) {
		return preg_replace_callback(
			'~<!--.*?-->(*SKIP)(*F)|' . $tag_pattern . '(*SKIP)(*F)|<[a-zA-Z][a-zA-Z0-9:-]*(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~s',
			static function ( $tag ) use ( $normalize_markup ) {
				return $normalize_markup( $tag[0] );
			},
			$markup
		);
	};
	$working_template = $normalize_tags( trim( $template ) );
	$date_sources     = array(
		'date'         => 'occur_begin',
		'enddate'      => 'occur_end',
		'began'        => 'event_begin',
		'date_utc'     => 'ts_occur_begin',
		'date_end_utc' => 'ts_occur_end',
	);
	$converted        = "<?php\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\nob_start();\n";
	$discarded        = array();
	$offset           = 0;
	preg_match_all( '~' . $tag_pattern . '~', $working_template, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
	foreach ( $matches as $match ) {
		$literal = substr( $working_template, $offset, $match[0][1] - $offset );
		if ( '' !== $literal ) {
			$converted .= 'echo ' . $php_string( $literal ) . ";\n";
		}
		$key        = $match[1][0];
		$attributes = array();
		preg_match_all( '/\s+([a-zA-Z_][a-zA-Z0-9_-]*)="([^"]*)"/', $match[2][0], $attribute_matches, PREG_SET_ORDER );
		foreach ( $attribute_matches as $attribute ) {
			$name = $attribute[1];
			if ( ! in_array( $name, array( 'before', 'after', 'format' ), true ) || isset( $attributes[ $name ] ) ) {
				$discarded[] = array(
					'tag'       => $key,
					'attribute' => $name,
					'value'     => $attribute[2],
				);
			} else {
				$attributes[ $name ] = $attribute[2];
			}
		}
		if ( isset( $attributes['format'] ) && ! in_array( $key, $date_tags, true ) ) {
			$discarded[] = array(
				'tag'       => $key,
				'attribute' => 'format',
				'value'     => $attributes['format'],
			);
			unset( $attributes['format'] );
		}

		if ( empty( $attributes ) || ( 1 === count( $attributes ) && isset( $attributes['format'] ) && '' === $attributes['format'] ) ) {
			$converted .= 'mc_template_tag( $data, ' . $php_string( $key ) . " );\n";
			$offset     = $match[0][1] + strlen( $match[0][0] );
			continue;
		}

		$converted .= '$mc_template_value = (string) mc_get_template_tag( $data, ' . $php_string( $key ) . " );\n";
		$converted .= "if ( '' !== trim( \$mc_template_value ) ) {\n";
		if ( isset( $attributes['format'] ) && '' !== $attributes['format'] ) {
			$converted .= "\t\$mc_template_timestamp = strtotime( wp_unslash( \$mc_template_value ) );\n";
			if ( isset( $date_sources[ $key ] ) ) {
				$source     = $date_sources[ $key ];
				$converted .= "\tif ( isset( \$data->event->{$source} ) ) {\n";
				if ( 'date_utc' === $key || 'date_end_utc' === $key ) {
					$converted .= "\t\t\$mc_template_source = is_numeric( \$data->event->{$source} ) ? (int) \$data->event->{$source} : false;\n";
				} else {
					$converted .= "\t\t\$mc_template_source = strtotime( \$data->event->{$source} );\n";
				}
				$converted .= "\t\tif ( false !== \$mc_template_source ) {\n";
				$converted .= "\t\t\t\$mc_template_timestamp = \$mc_template_source;\n";
				$converted .= "\t\t}\n";
				$converted .= "\t}\n";
			}
			$converted .= "\tif ( false !== \$mc_template_timestamp ) {\n";
			$converted .= "\t\t\$mc_template_value = date_i18n( " . $php_string( $attributes['format'] ) . ", \$mc_template_timestamp );\n";
			$converted .= "\t}\n";
		}
		if ( isset( $attributes['before'] ) && '' !== $attributes['before'] ) {
			$converted .= "\techo " . $php_string( $normalize_tags( $attributes['before'] ) ) . ";\n";
		}
		$converted .= "\techo wp_kses( \$mc_template_value, 'mycalendar' );\n";
		if ( isset( $attributes['after'] ) && '' !== $attributes['after'] ) {
			$converted .= "\techo " . $php_string( $normalize_tags( $attributes['after'] ) ) . ";\n";
		}
		$converted .= "}\n";
		$offset     = $match[0][1] + strlen( $match[0][0] );
	}
	$literal = substr( $working_template, $offset );
	if ( '' !== $literal ) {
		$converted .= 'echo ' . $php_string( $literal ) . ";\n";
	}
	$converted .= "echo wp_kses_post( ob_get_clean() );\n";

	return array(
		'original'  => $template,
		'converted' => $converted,
		'file'      => $files[ $type ],
		'discarded' => $discarded,
	);
}

/**
 * Get a preset template for rendering.
 *
 * @param string $type Preset type.
 *
 * @return string
 */
function mc_get_preset_template( $type ) {
	switch ( $type ) {
		case 'list_preset_1':
			$template = '<div class="mc-group-1">{datebadge}</div><div class="mc-group-2">{linking_title after="<br>"}{timerange after="<br>"}<strong>{location}</strong>{city before=", "} {state}</div><div class="mc-group-3">{thumbnail}</div>';
			break;
		case 'list_preset_2':
			$template = '<div class="mc-group-1">{datebadge}</div><div class="mc-group-2"><a href="{permalink}">{timerange after="<br>"}<strong>{title}</strong><br />{location}{city before="<br>"} {state}</a></div><div class="mc-group-3">{thumbnail}</div>';
			break;
		case 'list_preset_3':
			$template = '<div class="mc-group-1">{daterange before="<strong>" after="</strong>"}{timerange before="<br>"}</div><div><a href="{permalink}">{title}</a></div><div class="mc-group-3">{hcard}</div>';
			break;
		case 'list_preset_4':
			$template = '<div class="mc-group-1">{image}</div><div class="list-card-contents"><div class="mc-group-2">{linking_title}<div class="mc-date-group">{daterange before="<strong>" after="</strong>"}{timerange before="<br>"}</div></div><div class="location mc-group-3">{city after=", "} {state}</div></div>';
			break;
		default:
			$template = '<div class="mc-group-1">{datebadge}</div><div class="mc-group-2"><a href="{permalink}">{title}</a><br />{timerange after="<br>"}{hcard}</div><div class="mc-group-3">{image}</div>';
	}

	/**
	 * Filter the HTML output of default list presets.
	 *
	 * @hook mc_preset_template
	 *
	 * @param string $template The HTML and template tags used to construct a template preset.
	 * @param string $type     The template preset type selected.
	 */
	$template = apply_filters( 'mc_preset_template', $template, $type );

	return $template;
}

/**
 * Set up a template based on a reference passed in shortcode or settings.
 *
 * @param string $template Template passed.
 * @param string $default_template Default template for this context.
 *
 * @return string
 */
function mc_setup_template( $template, $default_template ) {
	// allow reference by file to external template.
	$template        = ( 'default' === $template ) ? '' : $template;
	$legacy_template = get_transient( 'mc_legacy_file_template' );
	if ( '' !== $template && ! $legacy_template && mc_file_exists( $template ) ) {
		// Support for legacy file-based templates will be eliminated in version 3.9.
		$url = mc_get_current_url();
		set_transient( 'mc_legacy_file_template', sanitize_text_field( $url ), WEEK_IN_SECONDS );
		// Remove these lines in 3.9.
		global $wp_filesystem;
		require_once ABSPATH . '/wp-admin/includes/file.php';
		WP_Filesystem();

		$template = $wp_filesystem->get_contents( mc_get_file( $template ) );
	}
	if ( mc_key_exists( $template ) ) {
		$template = mc_get_custom_template( $template );
	}

	return ( '' !== $template ) ? $template : $default_template;
}

/**
 * Setup string version of address data
 *
 * @param object $event object containing location properties.
 * @param string $source event or location.
 *
 * @return string stringified address info
 */
function mc_map_string( $event, $source = 'event' ) {
	if ( ! is_object( $event ) ) {
		return '';
	}
	$map_string = '';
	$event      = mc_get_event_location( $event, $source );
	if ( $event ) {
		$map_string = $event->location_street . ' ' . $event->location_street2 . ' ' . $event->location_city . ' ' . $event->location_state . ' ' . $event->location_postcode . ' ' . $event->location_country;
	}

	return $map_string;
}

/**
 * Set up link to Mapping service.
 *
 * @param object $event object containing location properties.
 * @param string $request source of request.
 * @param string $source event/location.
 *
 * @return string URL or link depending on request
 */
function mc_maplink( $event, $request = 'map', $source = 'event' ) {
	$event = mc_get_event_location( $event, $source );
	if ( ! $event ) {
		return '';
	}
	$map_string = mc_map_string( $event, $source );
	// If the string is empty, then exit.
	if ( '' === $map_string ) {
		return '';
	}
	$map_target = mc_get_option( 'map_service' );
	if ( 'gcal' === $request ) {
		return $map_string;
	}

	$url        = $event->location_url;
	$map_label  = strip_tags( wp_unslash( ( '' !== trim( $event->location_label ) ) ? $event->location_label : '' ), mc_strip_tags() );
	$zoom       = ( '0' !== $event->location_zoom ) ? $event->location_zoom : '15';
	$map_string = str_replace( ' ', '+', $map_string );
	if ( '0.000000' !== $event->location_longitude && '0.000000' !== $event->location_latitude && 'mapquest' !== $map_target ) {
		$dir_lat    = ( $event->location_latitude > 0 ) ? 'N' : 'S';
		$latitude   = abs( $event->location_latitude );
		$dir_long   = ( $event->location_longitude > 0 ) ? 'E' : 'W';
		$longitude  = abs( $event->location_longitude );
		$map_string = $latitude . $dir_lat . ',' . $longitude . $dir_long;
	}
	// Translators: Name of location.
	$label = sprintf( __( 'Map<span> to %s</span>', 'my-calendar' ), $map_label );
	/**
	 * Label for link to Maps for event location.
	 *
	 * @hook mc_map_label
	 *
	 * @param string $label Map to {event name}.
	 * @param string $map_label Location name.
	 *
	 * @return string Label used inside map link.
	 */
	$label = apply_filters( 'mc_map_label', $label, $map_label );
	if ( strlen( trim( $map_string ) ) > 6 ) {
		switch ( $map_target ) {
			case 'bing':
				$map_url = "https://bing.com/maps/?level=$zoom&amp;where1=$map_string";
				break;
			case 'mapquest':
				$map_url = "https://mapquest.com/search/$map_string?zoom=$zoom&amp;center=$map_string";
				break;
			case 'none':
				$map_url = '';
				break;
			default:
				$map_url = "https://maps.google.com/maps?z=$zoom&amp;daddr=$map_string";
				break;
		}
		/**
		 * Google maps URL.
		 *
		 * @hook mc_map_url
		 *
		 * @param string $url Link to event location on Google Maps.
		 * @param object $event Event object.
		 *
		 * @return string Link.
		 */
		$map_url = apply_filters( 'mc_map_url', $map_url, $event );
		$map     = '<a href="' . esc_url( $map_url ) . '" class="map-link external"><span class="mc-icon" aria-hidden="true"></span>' . $label . '</a>';
	} elseif ( esc_url( $url ) ) {
		$map_url = $url;
		$map     = "<a href=\"$map_url\" class='map-link external map-url'><span class='mc-icon' aria-hidden='true'></span>" . $label . '</a>';
	} else {
		$map_url = '';
		$map     = '';
	}
	if ( 'url' === $request || 'location' === $source ) {
		return $map_url;
	} else {
		return $map;
	}
}

/**
 * Set up link to push events into Google Calendar.
 *
 * @param string $dtstart date begin.
 * @param string $dtend date end.
 * @param string $url link to event.
 * @param string $title Title of event.
 * @param string $location string version of location.
 * @param string $description info about event.
 *
 * @return string Google add to cal url
 */
function mc_google_cal( $dtstart, $dtend, $url, $title, $location, $description ) {
	$source = 'https://www.google.com/calendar/render?action=TEMPLATE';
	$base   = "&dates=$dtstart/$dtend";
	$base  .= '&sprop=website:' . $url;
	$base  .= '&text=' . rawurlencode( $title );
	/**
	 * Filter `location` parameter added to Google Calendar link. Default `&location=$location`. Return value needs to be URL encoded.
	 *
	 * @hook mc_gcal_location
	 *
	 * @param string $param Encoded parameter.
	 * @param string $location Unencoded original stringified location..
	 *
	 * @return string Encoded parameter.
	 */
	$base .= apply_filters( 'mc_gcal_location', '&location=' . rawurlencode( trim( $location ) ), $location );
	$base .= '&sprop=name:' . rawurlencode( get_bloginfo( 'name' ) );
	/**
	 * Filter `details` parameter added to Google Calendar link. Default `&details=$description`. Return value needs to be URL encoded.
	 *
	 * @hook mc_gcal_description
	 *
	 * @param string $param Encoded parameter.
	 * @param string $description Unencoded original description.
	 *
	 * @return string Encoded parameter.
	 */
	$base .= apply_filters( 'mc_gcal_description', '&details=' . rawurlencode( wp_unslash( trim( $description ) ) ), $description );
	$base .= '&sf=true&output=xml';

	return $source . $base;
}


/**
 * Generate Add to Outlook calendar.
 *
 * @param string $dtstart date begin.
 * @param string $dtend date end.
 * @param string $url link to event.
 * @param string $title Title of event.
 * @param string $location string version of location.
 * @param string $description info about event.
 * @param string $allday 'true' for all day events, default 'false'.
 *
 * @return string
 */
function mc_outlook_cal( $dtstart, $dtend, $url, $title, $location, $description, $allday ) {
	$start  = mc_date( 'Y-m-d\TH:i:s\Z', $dtstart, false );
	$end    = mc_date( 'Y-m-d\TH:i:s\Z', $dtend, false );
	$source = 'https://outlook.live.com/calendar/0/action/compose';

	$args = array(
		'path'     => '/calendar/action/compose/',
		'rru'      => 'addevent',
		'allday'   => $allday,
		'startdt'  => $start,
		'enddt'    => $end,
		'subject'  => rawurlencode( $title ),
		'location' => rawurlencode( wp_unslash( trim( $location ) ) ),
		'body'     => rawurlencode( wp_unslash( trim( $description . ' ' . $location . ' ' . $url ) ) ),
	);

	return add_query_arg( $args, $source );
}

/**
 * Generate Add to Office 365 calendar.
 *
 * @param string $dtstart date begin.
 * @param string $dtend date end.
 * @param string $url link to event.
 * @param string $title Title of event.
 * @param string $location string version of location.
 * @param string $description info about event.
 * @param string $allday 'true' for all day events, default 'false'.
 *
 * @return string
 */
function mc_office_cal( $dtstart, $dtend, $url, $title, $location, $description, $allday ) {
	$url = mc_outlook_cal( $dtstart, $dtend, $url, $title, $location, $description, $allday );
	$url = str_replace( 'outlook.live.com', 'outlook.office.com', $url );

	return $url;
}

/**
 * Get the featured image for a location.
 *
 * @param object $event object with location properties. Accepts either an event or location object.
 * @param string $source Source type.
 *
 * @return string
 */
function mc_location_image( $event, $source = 'event' ) {
	$event = mc_get_event_location( $event, $source );
	if ( ! $event ) {
		return '';
	}
	$post  = ( absint( $event->location_post ) ) ? $event->location_post : mc_get_location_post( $event->location_id );
	$image = get_the_post_thumbnail( $post, 'full' );

	return $image;
}

/**
 * Format an hcard for event location
 *
 * @param object $event object with location properties.
 * @param string $address Whether to return the address.
 * @param string $map Whether to return the map.
 * @param string $source event/location.
 *
 * @return string hcard
 */
function mc_hcard( $event, $address = 'true', $map = 'true', $source = 'event' ) {
	$event = mc_get_event_location( $event, $source );
	if ( ! is_object( $event ) ) {
		return '';
	}
	$source  = 'location';
	$maplink = mc_maplink( $event, 'url', $source );
	$url     = esc_url( $event->location_url );
	$label   = strip_tags( wp_unslash( $event->location_label ), mc_strip_tags() );
	$street  = strip_tags( wp_unslash( $event->location_street ), mc_strip_tags() );
	$street2 = strip_tags( wp_unslash( $event->location_street2 ), mc_strip_tags() );
	$city    = strip_tags( wp_unslash( $event->location_city ), mc_strip_tags() );
	$state   = strip_tags( wp_unslash( $event->location_state ), mc_strip_tags() );
	$state   = strip_tags( wp_unslash( $event->location_state ), mc_strip_tags() );
	$zip     = strip_tags( wp_unslash( $event->location_postcode ), mc_strip_tags() );
	$zip     = strip_tags( wp_unslash( $event->location_postcode ), mc_strip_tags() );
	$country = strip_tags( wp_unslash( $event->location_country ), mc_strip_tags() );
	$country = strip_tags( wp_unslash( $event->location_country ), mc_strip_tags() );
	$phone   = strip_tags( wp_unslash( $event->location_phone ), mc_strip_tags() );
	$loc_id  = absint( $event->location_id );
	if ( ! $url && ! $label && ! $street && ! $street2 && ! $city && ! $state && ! $zip && ! $country && ! $phone ) {
		return '';
	}
	$distance = '';
	if ( property_exists( $event, 'distance_in_miles' ) ) {
		$dist     = ( 'en_US' === get_locale() ) ? $event->distance_in_miles : ( 1.60934 * $event->distance_in_miles );
		$unit     = ( 'en_US' === get_locale() ) ? ' miles' : ' km';
		$dist     = round( $dist, 1 ) . $unit;
		$distance = ' (' . $dist . ')';
	}
	global $current_screen;
	if ( is_admin() && $current_screen && 'my-calendar_page_my-calendar-location-manager' === $current_screen->id ) {
		$link = "<a href='" . add_query_arg( 'location_id', $loc_id, admin_url( 'admin.php?page=my-calendar-locations&mode=edit' ) ) . "' class='location-link org edit p-name p-org u-url'><span class='dashicons dashicons-edit' aria-hidden='true'></span> <span id='location$event->location_id'>$label</span></a>";
	} else {
		$link = ( '' !== $url ) ? "<a href='$url' class='location-link external org p-name p-org u-url'><span class='mc-icon' aria-hidden='true'></span>$label</a>" : '<span class="location-link org edit p-name p-org">' . $label . '</span>';
		$link = $link . $distance;
	}
	$post   = ( property_exists( $event, 'location_post' ) && absint( $event->location_post ) ) ? $event->location_post : mc_get_location_post( $loc_id );
	$events = ( $post && ! is_single( $post ) && ! is_admin() && 'mc-locations' === get_post_type( $post ) ) ? '<a class="location-link" href="' . esc_url( get_the_permalink( $post ) ) . '">' . __( 'View Location', 'my-calendar' ) . '</a>' : '';
	/**
	 * Filter link to location-specific events in hcard.
	 *
	 * @hook mc_location_events_link
	 *
	 * @param string $events HTML link to location permalink.
	 * @param object $post Location post object.
	 * @param object $event Event object being mapped.
	 *
	 * @return string Link.
	 */
	$events = apply_filters( 'mc_location_events_link', $events, $post, $event );
	$data   = array(
		'address'     => $address,
		'include_map' => $map,
		'map_link'    => $maplink,
		'link'        => $link,
		'label'       => $label,
		'street'      => $street,
		'street2'     => $street2,
		'city'        => $city,
		'state'       => $state,
		'zip'         => $zip,
		'country'     => $country,
		'phone'       => $phone,
		'events_link' => $events,
	);
	$hcard  = mc_load_template( 'location/hcard', $data, $source );
	if ( '' === $hcard ) {
		$hcard = '<div class="address location vcard">';
		if ( 'true' === $address ) {
			$hcard .= '<div class="adr h-card">';
			$hcard .= ( '' !== $label ) ? '<div><strong class="location-label">' . $link . '</strong></div>' : '';
			$hcard .= ( '' === $street . $street2 . $city . $state . $zip . $country . $phone . $events ) ? '' : "<div class='sub-address'>";
			$hcard .= ( '' !== $street ) ? '<div class="street-address p-street-address">' . $street . '</div>' : '';
			$hcard .= ( '' !== $street2 ) ? '<div class="street-address p-extended-address">' . $street2 . '</div>' : '';
			$hcard .= ( '' !== $city . $state . $zip ) ? '<div>' : '';
			$hcard .= ( '' !== $city ) ? '<span class="locality p-locality">' . $city . '</span><span class="mc-sep">, </span>' : '';
			$hcard .= ( '' !== $state ) ? '<span class="region p-region">' . $state . '</span> ' : '';
			$hcard .= ( '' !== $zip ) ? ' <span class="postal-code p-postal-code">' . $zip . '</span>' : '';
			$hcard .= ( '' !== $city . $state . $zip ) ? '</div>' : '';
			$hcard .= ( '' !== $country ) ? '<div class="country-name p-country-name">' . $country . '</div>' : '';
			$hcard .= ( '' !== $phone ) ? '<div class="tel p-tel">' . $phone . '</div>' : '';
			$hcard .= ( '' !== $events ) ? '<div class="mc-events-link">' . $events . '</div>' : '';
			$hcard .= ( '' === $street . $street2 . $city . $state . $zip . $country . $phone . $events ) ? '' : '</div>';
			$hcard .= '</div>';
		}
		if ( 'true' === $map && false !== $maplink ) {
			$the_link = "<a href='" . esc_url( $maplink ) . "' class='url external'><span class='mc-icon' aria-hidden='true'></span>" . __( 'Map', 'my-calendar' ) . "<span class='screen-reader-text fn'> $label</span></a>";
			$hcard   .= ( '' !== $maplink ) ? "<div class='map'>$the_link</div>" : '';
		}
		$hcard .= '</div>';
		$hcard  = ( ( false !== $maplink && 'true' === $map ) || ( '' !== $link && 'true' === $address ) ) ? $hcard : '';
	}

	/**
	 * Filter location hcard HTML output.
	 *
	 * @hook mc_hcard
	 *
	 * @param string $hcard Formatted HTML output.
	 * @param object $event Event or location object.
	 * @param string $address 'true' to include the location address on the card.
	 * @param string $map 'true' to include the map link on the card.
	 * @param string $source 'event' or 'location'.
	 *
	 * @return string Formatted HTML hcard.
	 */
	return apply_filters( 'mc_hcard', $hcard, $event, $address, $map, $source );
}

/**
 * Produces the array of event details used for drawing templates
 *
 * @param object $event Event object.
 * @param string $context Context being executed in.
 * @param bool   $override Whether to override cached tags. Default false.
 * @param string $type Current view type, if available. Default empty.
 * @param string $process_date Date currently being processed, if available. Default empty.
 *
 * @return array event data
 */
function mc_create_tags( $event, $context = 'filters', $override = false, $type = '', $process_date = '' ) {
	if ( ! is_object( $event ) ) {
		return array();
	}
	static $tag_cache = array();
	$reference_id     = $event->occur_id . '_' . $type . '_' . $process_date;
	if ( ! $override && isset( $tag_cache[ $reference_id ] ) ) {
		return $tag_cache[ $reference_id ];
	}
	$location = mc_get_event_location( $event, 'event' );
	/**
	 * Execute action before tags are created.
	 *
	 * @hook mc_tags_created
	 *
	 * @param object $object Event object.
	 * @param string $context Current execution context.
	 * @param string $type Current view type.
	 * @param string $process_date Date being processed.
	 */
	do_action( 'mc_create_tags', $event, $context, $type, $process_date );
	$calendar_id = '';
	if ( 'filters' !== $context && 'related' !== $context ) {
		$calendar_id = $context;
	}
	$e           = array();
	$e['post']   = $event->event_post;
	$date_format = mc_date_format();
	/**
	 * Filter template tag array and add author data. Runs before other template tags are created. Use `mc_filter_shortcodes` to modify existing template tags.
	 *
	 * @hook mc_insert_author_data
	 *
	 * @param array  $e Array to hold event template tags.
	 * @param object $event Event object.
	 *
	 * @return array Template tag array.
	 */
	$e = apply_filters( 'mc_insert_author_data', $e, $event );

	/**
	 * Filter template tag array and add image data. Runs before other template tags are created. Use `mc_filter_shortcodes` to modify existing template tags.
	 *
	 * @hook mc_filter_image_data
	 *
	 * @param array  $e Array to hold event template tags.
	 * @param object $event Event object.
	 *
	 * @return array Template tag array.
	 */
	$e     = apply_filters( 'mc_filter_image_data', $e, $event );
	$notes = get_post_meta( $event->event_post, '_mc_event_access', true );
	if ( is_array( $notes ) ) {
		$notes = $notes['notes'];
	}
	$e['notes']  = $notes;
	$terms       = wp_get_object_terms( $event->event_post, 'mc-event-access' );
	$term_list   = implode( ', ', wp_list_pluck( $terms, 'name' ) );
	$e['access'] = $term_list;
	$is_all_day  = mc_is_all_day( $event );

	// Date & time fields.
	$real_end_date   = ( isset( $event->occur_end ) ) ? $event->occur_end : $event->event_end . ' ' . $event->event_endtime;
	$real_end_time   = ( $is_all_day ) ? strtotime( $real_end_date ) + 60 : strtotime( $real_end_date );
	$real_begin_date = ( isset( $event->occur_begin ) ) ? $event->occur_begin : $event->event_begin . ' ' . $event->event_time;
	$dtstart         = mc_format_timestamp( strtotime( $real_begin_date ) );
	$dtend           = mc_format_timestamp( $real_end_time );
	$recur_start     = mc_format_timestamp( strtotime( $event->event_begin . ' ' . $event->event_time ) );
	$recur_end       = mc_format_timestamp( strtotime( $event->event_end . ' ' . $event->event_endtime ) );
	/**
	 * Start date format used in 'date_utc'. Default from My Calendar settings.
	 *
	 * @hook mc_date_utc_format
	 *
	 * @param string $format Date Format in PHP date format.
	 * @param string $context 'template_begin_ts'.
	 *
	 * @return string Date format.
	 */
	$e['date_utc'] = date_i18n( apply_filters( 'mc_date_utc_format', $date_format, 'template_begin_ts' ), $event->ts_occur_begin );
	/**
	 * End date format used in 'date_end_utc'. Default from My Calendar settings.
	 *
	 * @hook mc_date_utc_format
	 *
	 * @param string $format Date Format in PHP date format.
	 * @param string $context 'template_end_ts'.
	 *
	 * @return string Date format.
	 */
	$e['date_end_utc'] = date_i18n( apply_filters( 'mc_date_utc_format', $date_format, 'template_end_ts' ), $event->ts_occur_end );
	$notime            = esc_html( mc_notime_label( $event ) );
	$e['time']         = ( $is_all_day ) ? $notime : mc_date( mc_time_format(), strtotime( $real_begin_date ), false );
	$e['time24']       = ( $is_all_day ) ? $notime : mc_date( 'G:i', strtotime( $real_begin_date ), false );
	$endtime           = ( '23:59:59' === $event->event_end ) ? '00:00:00' : mc_date( 'H:i:s', strtotime( $real_end_date ), false );
	$e['endtime']      = ( $real_end_date === $real_begin_date || '1' === $event->event_hide_end || '23:59:59' === mc_date( 'H:i:s', strtotime( $real_end_date ), false ) ) ? '' : date_i18n( mc_time_format(), strtotime( $endtime ) );
	$e['runtime']      = mc_runtime( $event->ts_occur_begin, $event->ts_occur_end, $event );
	$e['duration']     = mc_duration( $event );
	$e['dtstart']      = mc_date( 'Y-m-d\TH:i:s', strtotime( $real_begin_date ), false );  // Date: hcal formatted.
	$hcal_dt_end       = ( $is_all_day ) ? strtotime( $real_end_date ) + 60 : strtotime( $real_end_date );
	$e['dtend']        = mc_date( 'Y-m-d\TH:i:s', $hcal_dt_end, false );    // Date: hcal formatted end.
	$user_time_label   = esc_attr__( 'Local time:', 'my-calendar' );
	$e['userstart']    = '<time class="mc-user-time" data-type="datetime" data-label="' . $user_time_label . '">' . mc_date( 'Y-m-d\TH:i:s\Z', $event->ts_occur_begin, false ) . '</time>';
	$e['userend']      = '<time class="mc-user-time" data-type="datetime" data-label="' . $user_time_label . '">' . mc_date( 'Y-m-d\TH:i:s\Z', $event->ts_occur_end, false ) . '</time>';
	// User timezone containining only date or time.
	$e['userstartdate'] = '<time class="mc-user-time" data-type="date" data-label="' . $user_time_label . '">' . mc_date( 'Y-m-d\TH:i:s\Z', $event->ts_occur_begin, false ) . '</time>';
	$e['userenddate']   = '<time class="mc-user-time" data-type="date" data-label="' . $user_time_label . '">' . mc_date( 'Y-m-d\TH:i:s\Z', $event->ts_occur_end, false ) . '</time>';
	$e['userstarttime'] = '<time class="mc-user-time" data-type="time" data-label="' . $user_time_label . '">' . mc_date( 'Y-m-d\TH:i:s\Z', $event->ts_occur_begin, false ) . '</time>';
	$e['userendtime']   = '<time class="mc-user-time" data-type="time" data-label="' . $user_time_label . '">' . mc_date( 'Y-m-d\TH:i:s\Z', $event->ts_occur_end, false ) . '</time>';
	$e['datebadge']     = mc_date_badge( $real_begin_date );
	/**
	 * Start date format used in 'date' and 'daterange' template tags. Fallback value for `datespan`. Default from My Calendar settings.
	 *
	 * @hook mc_daterange_begin_format
	 *
	 * @param string $format Date Format in PHP date format.
	 * @param string $context 'template_begin'.
	 *
	 * @return string Date format.
	 */
	$date = date_i18n( apply_filters( 'mc_daterange_begin_format', $date_format, 'template_begin' ), strtotime( $real_begin_date ) );
	/**
	 * End date format used in 'enddate' and 'daterange' template tags. Default from My Calendar settings.
	 *
	 * @hook mc_daterange_end_format
	 *
	 * @param string $format Date Format in PHP date format.
	 * @param string $context 'template_end'.
	 *
	 * @return string Date format.
	 */
	$date_end = date_i18n( apply_filters( 'mc_daterange_end_format', $date_format, 'template_end' ), strtotime( $real_end_date ) );
	$date_arr = array(
		'occur_begin' => $real_begin_date,
		'occur_end'   => $real_end_date,
	);
	$date_obj = (object) $date_arr;
	if ( '1' === $event->event_span ) {
		$dates = mc_event_date_span( $event->event_group_id, $event->event_span, array( 0 => $date_obj ) );
	} else {
		$dates = array();
	}
	$e['datetime']  = mc_time_html( $event );
	$e['date']      = ( '1' !== $event->event_span ) ? $date : mc_format_date_span( $dates, 'simple', $date );
	$e['enddate']   = $date_end;
	$e['daterange'] = ( $date === $date_end ) ? "<span class='mc_db'>$date</span>" : "<span class='mc_db'>$date</span> <span>&ndash;</span> <span class='mc_de'>$date_end</span>";
	$e['timerange'] = ( ( $e['time'] === $e['endtime'] ) || 1 === (int) $event->event_hide_end || '23:59:59' === mc_date( 'H:i:s', strtotime( $real_end_date ), false ) ) ? $e['time'] : "<span class='mc_tb'>" . $e['time'] . "</span> <span>&ndash;</span> <span class='mc_te'>" . $e['endtime'] . '</span>';
	$e['datespan']  = ( 1 === (int) $event->event_span || ( $e['date'] !== $e['enddate'] ) ) ? mc_format_date_span( $dates ) : $date;
	$e['multidate'] = mc_format_date_span( $dates, 'complex', "<span class='fallback-date'>$date</span><span class='separator'>,</span> <span class='fallback-time'>$e[time]</span>&ndash;<span class='fallback-endtime'>$e[endtime]</span>" );
	$e['began']     = $event->event_begin; // returns date of first occurrence of an event.
	$e['recurs']    = mc_event_recur_string( $event, $real_begin_date );
	$e['repeats']   = $event->event_repeats;

	// Category fields.
	$e['cat_id']          = $event->event_category;
	$e['category_id']     = $event->event_category;
	$e['category']        = wp_unslash( $event->category_name );
	$e['ical_category']   = wp_strip_all_tags( wp_unslash( $event->category_name ) );
	$e['categories']      = ( property_exists( $event, 'categories' ) ) ? mc_categories_html( $event->categories, $event->event_category ) : mc_get_categories( $event, 'html' );
	$e['ical_categories'] = ( property_exists( $event, 'categories' ) ) ? mc_categories_html( $event->categories, $event->event_category, 'text' ) : mc_get_categories( $event, 'text' );
	$e['term']            = intval( $event->category_term );
	$e['icon']            = mc_category_icon( $event );
	$e['icon_html']       = $e['icon']; // Changed to an alias for icon.
	$e['color']           = $event->category_color;

	$hex          = ( strpos( $event->category_color, '#' ) !== 0 ) ? '#' : '';
	$color        = $hex . $event->category_color;
	$inverse      = mc_inverse_color( $color );
	$e['inverse'] = $inverse;

	// This is because widgets now strip out style attributes.
	$e['color_css']       = "<span style='background-color: $event->category_color; color: $inverse'>";
	$e['close_color_css'] = '</span>';

	// Special.
	$e['skip_holiday'] = ( 0 === (int) $event->event_holiday ) ? 'false' : 'true';
	$e['event_status'] = mc_event_states_label( $event->event_approved );
	$cancelled         = ( 3 === (int) $event->event_approved ) ? '<span class="mc-event-cancelled">' . trim( mc_get_option( 'cancel_text', mc_event_states_label( 3 ) . ':' ) ) . ' </span>' : '';

	// General text fields.
	$title                     = mc_search_highlight( $event->event_title );
	$e['title']                = $cancelled . wp_unslash( $title );
	$e['description']          = wpautop( wp_unslash( $event->event_desc ) );
	$e['description_raw']      = wp_unslash( $event->event_desc );
	$e['description_stripped'] = wp_strip_all_tags( wp_unslash( $event->event_desc ) );
	$e['shortdesc']            = wpautop( wp_unslash( $event->event_short ) );
	$e['shortdesc_raw']        = wp_unslash( $event->event_short );
	$e['shortdesc_stripped']   = wp_strip_all_tags( wp_unslash( $event->event_short ) );

	// Registration fields.
	$e['event_tickets']      = $event->event_tickets;
	$e['event_registration'] = wp_unslash( wp_kses_data( $event->event_registration ) );

	// Links.
	$templates  = mc_get_option( 'templates' );
	$e_template = ( ! empty( $templates['label'] ) ) ? wp_unslash( $templates['label'] ) : __( 'Details about', 'my-calendar' ) . ' {title}';
	/**
	 * Filter template for the `{details}` output. Default: `Details about {title}`.
	 *
	 * @hook mc_details_template
	 *
	 * @param string $e_template String with template tags.
	 * @param object $event Event object.
	 *
	 * @return string Unparsed template.
	 */
	$e_template   = apply_filters( 'mc_details_template', $e_template, $event );
	$tags         = array( '{title}', '{location}', '{color}', '{icon}', '{date}', '{time}' );
	$replacements = array(
		wp_unslash( $e['title'] ),
		wp_unslash( ( $location ) ? $location->location_label : '' ),
		$event->category_color,
		$event->category_icon,
		$e['date'],
		$e['time'],
	);

	$e_label   = str_replace( $tags, $replacements, $e_template );
	$classes   = mc_get_event_classes( $event, 'template' );
	$nofollow  = ( stripos( $classes, 'past-event' ) !== false ) ? 'rel="nofollow"' : '';
	$e_link    = mc_get_permalink( $event );
	$e['link'] = mc_event_link( $event );
	if ( $e['link'] ) {
		$e['link_image'] = str_replace( "alt=''", "alt='" . esc_attr( $e['title'] ) . "'", "<a href='" . esc_url( $e['link'] ) . "' $nofollow>" . $e['image'] . '</a>' );
		$e['link_title'] = "<a href='" . esc_url( $event->event_link ) . "' $nofollow>" . $e['title'] . '</a>';
	} else {
		$e['link_image'] = $e['image'];
		$e['link_title'] = $e['title'];
	}

	$e['details_link'] = $e_link;
	$e['permalink']    = $e_link;
	$e['details_ical'] = remove_query_arg( 'mc_id', $e_link ); // In ical series exports, it's impossible to get the actual details link.
	$e['details']      = "<a href='" . esc_url( $e_link ) . "' class='mc-details' $nofollow>$e_label</a>";
	$e['linking']      = ( '' !== $e['link'] ) ? $event->event_link : $e_link;

	$rel = $nofollow;
	if ( mc_external_link( $e['linking'] ) ) {
		if ( $rel ) {
			$rel = 'rel="external nofollow"';
		} else {
			$rel = 'rel="external"';
		}
	}
	$e['linking_title'] = ( '' !== $e['linking'] ) ? "<a href='" . esc_url( $e['linking'] ) . "' $rel><span class='mc-icon' aria-hidden='true'></span>" . $e['title'] . '</a>' : $e['title'];

	if ( 'related' !== $context && ( mc_is_single_event() ) ) {
		/**
		 * HTML format for displaying related events on a single event view. Default `{date}, {time}`.
		 *
		 * @hook mc_related_template
		 *
		 * @param string $template Template to use to draw a related event.
		 * @param object $event Event object.
		 *
		 * @return string Unparsed template.
		 */
		$related_template = apply_filters( 'mc_related_template', '{date}, {time}', $event );
		$e['related']     = '<ul class="related-events">' . mc_list_group( $event->event_group_id, $event->event_id, $related_template ) . '</ul>';
	} else {
		$e['related'] = '';
	}

	if ( 'recurring' !== $context && ( mc_is_single_event() ) ) {
		$e['recurring'] = '<ul class="recurring-events">' . mc_list_recurring( $event->event_id ) . '</ul>';
	} else {
		$e['recurring'] = current_user_can( 'manage_options' ) ? __( 'Admin note: the recurring events list only renders on single event views.', 'my-calendar' ) : '';
	}

	// location fields.
	$e['location_source'] = $event->event_location;
	$map_gcal             = '';
	if ( is_object( $location ) ) {
		$sitelink_html = "<div class='url link'><a href='" . esc_url( $location->location_url ) . "' class='location-link external'><span class='mc-icon' aria-hidden='true'></span>";

		// Translators: Location name.
		$sitelink_html     .= sprintf( __( 'Visit web site<span class="screen-reader-text">: %s</span>', 'my-calendar' ), $location->location_label );
		$sitelink_html     .= '</a></div>';
		$e['sitelink_html'] = $sitelink_html;
		$e['sitelink']      = $location->location_url;

		$map           = mc_maplink( $location, 'map', 'location' );
		$map_url       = mc_maplink( $location, 'url', 'location' );
		$map_gcal      = mc_maplink( $location, 'gcal', 'location' );
		$e['location'] = wp_unslash( $location->location_label );
		$e['street']   = wp_unslash( $location->location_street );
		$e['street2']  = wp_unslash( $location->location_street2 );
		/**
		 * Format a phone number for display in template tags.
		 *
		 * @hook mc_phone_format
		 *
		 * @param string $number Phone number as saved in `$location->location_phone`.
		 * @param string $context 'phone'.
		 *
		 * @return string Formatted number.
		 */
		$e['phone'] = apply_filters( 'mc_phone_format', wp_unslash( $location->location_phone ), 'phone' );
		/**
		 * Format a phone number for display in template tags.
		 *
		 * @hook mc_phone_format
		 *
		 * @param string $number Phone number as saved in `$location->location_phone`.
		 * @param string $context 'phone2'.
		 *
		 * @return string Formatted number.
		 */
		$e['phone2']          = apply_filters( 'mc_phone_format', wp_unslash( $location->location_phone2 ), 'phone2' );
		$e['city']            = wp_unslash( $location->location_city );
		$e['state']           = wp_unslash( $location->location_state );
		$e['postcode']        = wp_unslash( $location->location_postcode );
		$e['country']         = wp_unslash( $location->location_country );
		$e['region']          = $location->location_region;
		$e['hcard']           = wp_unslash( mc_hcard( $location, 'true', 'true', 'location' ) );
		$e['link_map']        = $map;
		$e['map_url']         = $map_url;
		$e['map']             = mc_generate_map( $location, 'location' );
		$terms                = wp_get_object_terms( $location->location_post, 'mc-location-access' );
		$term_list            = implode( ', ', wp_list_pluck( $terms, 'name' ) );
		$e['location_access'] = $term_list;
		$e['ical_location']   = trim( $location->location_label . ' ' . $location->location_street . ' ' . $location->location_street2 . ' ' . $location->location_city . ' ' . $location->location_state . ' ' . $location->location_postcode );
	} else {
		// Until 3.5, these were populated from the events table.
		$e['location']        = '';
		$e['street']          = '';
		$e['street2']         = '';
		$e['phone']           = '';
		$e['phone2']          = '';
		$e['city']            = '';
		$e['state']           = '';
		$e['postcode']        = '';
		$e['country']         = '';
		$e['region']          = '';
		$e['hcard']           = '';
		$e['link_map']        = '';
		$e['map_url']         = '';
		$e['map']             = '';
		$e['location_access'] = '';
		$e['ical_location']   = '';
	}

	$strip_desc = mc_newline_replace( wp_strip_all_tags( $event->event_desc ) ) . ' ' . $e['link'];
	if ( $is_all_day ) {
		$google_start = mc_date( 'Ymd', strtotime( $dtstart ), false );
		$google_end   = mc_date( 'Ymd', strtotime( $dtend ), false );
	} else {
		$google_start = $dtstart;
		$google_end   = $dtend;
	}
	$allday            = $is_all_day ? 'true' : 'false';
	$container_id      = ( $process_date && $type ) ? mc_event_container_id( $type, $process_date, $event ) : '';
	$aria_described    = ( $calendar_id && $container_id ) ? " aria-describedby='title-" . $container_id . "-$calendar_id'" : '';
	$e['gcal']         = mc_google_cal( $google_start, $google_end, $e_link, wp_unslash( $e['title'] ), $map_gcal, $strip_desc );
	$e['gcal_link']    = "<a href='" . esc_url( $e['gcal'] ) . "' class='gcal external' rel='nofollow'" . $aria_described . "><span class='mc-icon' aria-hidden='true'></span>" . __( 'Google', 'my-calendar' ) . '</a>';
	$e['office']       = mc_office_cal( $event->ts_occur_begin, $event->ts_occur_end, $e_link, wp_unslash( $e['title'] ), $map_gcal, $strip_desc, $allday );
	$e['office_link']  = "<a href='" . esc_url( $e['office'] ) . "' class='office external' rel='nofollow'" . $aria_described . "><span class='mc-icon' aria-hidden='true'></span>" . __( 'Office 365', 'my-calendar' ) . '</a>';
	$e['outlook']      = mc_outlook_cal( $event->ts_occur_begin, $event->ts_occur_end, $e_link, wp_unslash( $e['title'] ), $map_gcal, $strip_desc, $allday );
	$e['outlook_link'] = "<a href='" . esc_url( $e['outlook'] ) . "' class='outlook external' rel='nofollow'" . $aria_described . "><span class='mc-icon' aria-hidden='true'></span>" . __( 'Outlook Live', 'my-calendar' ) . '</a>';

	// IDs.
	$e['dateid']     = $event->occur_id; // Unique ID for this date of this event.
	$e['id']         = $event->event_id;
	$e['group']      = $event->event_group_id;
	$e['event_span'] = $event->event_span;

	// ICAL.
	$e['ical_desc']       = $strip_desc;
	$e['ical_start']      = ( $is_all_day ) ? mc_date( 'Ymd', strtotime( $recur_start ), false ) : $recur_start;
	$e['ical_end']        = ( $is_all_day ) ? mc_date( 'Ymd', strtotime( $recur_end ) + 60, false ) : $recur_end;
	$e['ical_date_start'] = ( $is_all_day ) ? mc_date( 'Ymd', strtotime( $dtstart ), false ) : $dtstart;
	$e['ical_date_end']   = ( $is_all_day ) ? mc_date( 'Ymd', strtotime( $dtend ) + 60, false ) : $dtend;
	$e['ical_recur']      = mc_generate_rrule( $event );
	$ical_link            = mc_build_url(
		array( 'vcal' => $event->occur_id ),
		array(
			'month',
			'dy',
			'yr',
			'ltype',
			'loc',
			'mcat',
			'format',
			'time',
		),
		mc_get_uri( $event )
	);
	$e['ical']            = $ical_link;
	$e['ical_html']       = "<a class='ical' rel='nofollow' href='" . esc_url( $ical_link ) . "'" . $aria_described . "><span class='mc-icon' aria-hidden='true'></span>" . __( 'iCal', 'my-calendar' ) . '</a>';

	/**
	 * Filter all template tags after generation.
	 *
	 * @hook mc_filter_shortcodes
	 *
	 * @param array  $e Array of values to be used in template tags.
	 * @param object $event Event object.
	 *
	 * @return array Array of template tags.
	 */
	$e = apply_filters( 'mc_filter_shortcodes', $e, $event );
	/**
	 * Execute action when tags are created.
	 *
	 * @hook mc_tags_created
	 *
	 * @param object $object Event object.
	 * @param string $context Current execution context.
	 */
	do_action( 'mc_tags_created', $event, $context );
	$tag_cache[ $reference_id ] = $e;

	return $e;
}

/**
 * Get the label for all day events.
 *
 * @param object $event Event object.
 *
 * @return string.
 */
function mc_notime_label( $event ) {
	$notime  = '';
	$default = mc_get_option( 'notime_text' );
	if ( is_object( $event ) && property_exists( $event, 'event_post' ) ) {
		$notime  = get_post_meta( $event->event_post, '_event_time_label', true );
		$default = ( metadata_exists( 'post', $event->event_post, '_event_time_label' ) ) ? '' : $default;
	}
	$notime = ( '' !== $notime ) ? $notime : $default;

	/**
	 * Label to use in place of time for an event with no fixed time.
	 *
	 * @hook mc_notime_label
	 *
	 * @param string $notime Default value from settings or event post meta.
	 * @param object $event Event object.
	 *
	 * @return string Text describing when the event occurs. E.g. 'all day' or 'to be determined'.
	 */
	return apply_filters( 'mc_notime_label', $notime, $event );
}

/**
 * Get link to event's details page. Alias for `mc_get_details_link`.
 *
 * @param object|int $event Full event object or event occurrence ID.
 *
 * @return string URL.
 */
function mc_get_permalink( $event ) {
	return mc_get_details_link( $event );
}

/**
 * Get link to event's details page.
 *
 * @param object|int $event Full event object or event occurrence ID.
 *
 * @return string URL.
 */
function mc_get_details_link( $event ) {
	$views = mc_get_option( 'views' );
	// If single event view is disabled, return an empty string.
	if ( ! in_array( 'single', $views, true ) ) {
		return '';
	}
	if ( is_numeric( $event ) ) {
		$event = mc_get_event( $event );
	}
	if ( ! is_object( $event ) ) {
		return '';
	}
	$restore = false;
	if ( is_multisite() && property_exists( $event, 'site_id' ) && get_current_blog_id() !== $event->site_id ) {
		$details = get_site( $event->site_id );
		$public  = ( $details ) ? $details->public : false;
		if ( $public || current_user_can_for_site( $event->site_id, 'read' ) ) {
			switch_to_blog( $event->site_id );
		}
		$restore = true;
	}
	$uri = mc_get_uri( $event );

	/**
	 * Check whether permalinks are enabled.
	 *
	 * @hook mc_use_permalinks
	 *
	 * @param string $option Value of mc_use_permalinks setting.
	 *
	 * @return bool Truthy value if permalinks are enabled.
	 */
	$permalinks = apply_filters( 'mc_use_permalinks', mc_get_option( 'use_permalinks' ) );
	$permalinks = ( 'true' === $permalinks ) ? true : false;
	$permalink  = '';
	if ( 0 !== (int) $event->event_post && 'true' !== mc_get_option( 'remote' ) && $permalinks ) {
		$permalink = get_permalink( $event->event_post );
		if ( mc_is_recurring( $event ) ) {
			$permalink = add_query_arg( 'mc_id', $event->occur_id, $permalink );
		}
	} elseif ( mc_get_uri( 'boolean' ) ) {
		$permalink = mc_build_url(
			array( 'mc_id' => $event->occur_id ),
			array(
				'month',
				'dy',
				'yr',
				'ltype',
				'loc',
				'mcat',
				'format',
				'feed',
				'page_id',
				'p',
				'mcs',
				'time',
				'page',
				'mode',
				'event_id',
			),
			$uri
		);
	}
	/**
	 * URL to an event's permalink page.
	 *
	 * @hook mc_customize_details_link
	 *
	 * @param string $permalink Link to event details page/permalink.
	 * @param object $event Event object.
	 *
	 * @return string URL.
	 */
	$permalink = apply_filters( 'mc_customize_details_link', $permalink, $event );

	if ( $restore ) {
		restore_current_blog();
	}

	return $permalink;
}

/**
 * Get primary My Calendar URI from settings.
 *
 * @param object|string|bool $event Event object, string requesting boolean result, or boolean false.
 * @param array              $args  Any arguments passed.
 *
 * @uses filter 'mc_get_uri'
 *
 * @return string|boolean URL or boolean.
 */
function mc_get_uri( $event = false, $args = array() ) {
	// For a brief period of time, mc_uri was a post ID.
	// Convert mc_uri to mc_uri_id.
	$mc_uri = mc_get_option( 'uri' );
	$mc_id  = mc_get_option( 'uri_id' );
	if ( is_numeric( $mc_uri ) && ! $mc_id ) {
		mc_update_option( 'uri_id', $mc_uri );
	}
	$mc_id = mc_get_option( 'uri_id' );
	$uri   = ( get_permalink( $mc_id ) ) ? get_permalink( $mc_id ) : false;

	if ( 'boolean' === $event ) {
		if ( ! _mc_is_url( $uri ) ) {
			return false;
		} else {
			return true;
		}
	}

	/**
	 * Link to the My Calendar main calendar view.
	 *
	 * @hook mc_get_uri
	 *
	 * @param string             $link String to return if event link is expired.
	 * @param object|string|bool $event Event object, string requesting boolean result, or boolean false.
	 * @param array              $args Current view arguments. (Optional).
	 *
	 * @return string URL.
	 */
	return apply_filters( 'mc_get_uri', $uri, $event, $args );
}

/**
 * Get the templated label for a details link
 *
 * @param object $event event.
 * @param array  $e tags array.
 *
 * @return string label
 */
function mc_get_details_label( $event, $e ) {
	$templates  = mc_get_option( 'templates' );
	$e_template = ( ! empty( $templates['label'] ) ) ? wp_unslash( $templates['label'] ) : __( 'Read more', 'my-calendar' );
	$e_label    = wp_kses(
		mc_draw_template( $e, $e_template ),
		array(
			'span' => array(
				'class' => array(
					'screen-reader-text',
				),
			),
			'em',
			'strong',
		)
	);

	return $e_label;
}

/**
 * Format a date into a badge.
 *
 * @param string $date Date in strtotime formattable string..
 *
 * @return string
 */
function mc_date_badge( $date ) {
	$time  = strtotime( $date );
	$badge = '<time class="mc-date-badge" datetime="' . mc_date( 'Y-m-d', $time, false ) . '"><span class="month">' . date_i18n( 'M', mc_date( '', $time, false ) ) . '</span><span class="day">' . mc_date( 'j', $time, false ) . '</span></time>';
	/**
	 * Filter the date badge HTML.
	 *
	 * @hook mc_date_badge
	 *
	 * @param string $badge HTML output of the badge.
	 * @param int    $time Timestamp used.
	 * @param string $date Date string passed into function.
	 *
	 * @return string
	 */
	$badge = apply_filters( 'mc_date_badge', $badge, $time, $date );

	return $badge;
}

/**
 * Format a timestamp for use in iCal.
 *
 * @param integer $os timestamp.
 *
 * @return string formatted time
 */
function mc_format_timestamp( $os ) {
	$os_time = mktime( mc_date( 'H', $os, false ), mc_date( 'i', $os, false ), mc_date( 's', $os, false ), mc_date( 'm', $os, false ), mc_date( 'd', $os, false ), mc_date( 'Y', $os, false ) );
	$time    = mc_date( 'Ymd\THi00', $os_time, false );

	return $time;
}

/**
 * Get a human-readable version of the duration of an event
 *
 * @param string $start start date/time.
 * @param string $end  end date/time.
 * @param object $event event object.
 *
 * @return string human readable time
 */
function mc_runtime( $start, $end, $event ) {
	$return = '';
	if ( ! ( $event->event_hide_end || $start === $end || '23:59:59' === mc_date( 'H:i:s', strtotime( $end ), false ) ) ) {
		$return = human_time_diff( $start, $end );
	}

	return $return;
}

/**
 * Return ISO8601 duration marker
 *
 * @param object $event event object.
 *
 * @return string ISO8601 duration format
 */
function mc_duration( $event ) {
	$start = $event->occur_begin;
	$end   = $event->occur_end;

	$datetime1 = new DateTime( $start );
	$datetime2 = new DateTime( $end );
	$interval  = $datetime1->diff( $datetime2 );

	$duration  = '';
	$duration .= ( 0 !== (int) $interval->y ) ? $interval->y . 'Y' : '';
	$duration .= ( 0 !== (int) $interval->m ) ? $interval->m . 'M' : '';
	if ( '23' === (string) $interval->h && '59' === (string) $interval->i ) {
		$d         = ( 0 === (int) $interval->d ) ? 1 : $interval->d + 1;
		$duration .= 'D' . $d;
		$duration .= 'TH0M0';
	} else {
		$duration .= ( 0 !== (int) $interval->d ) ? $interval->d . 'D' : '';
		$duration .= ( 0 !== (int) $interval->h ) ? 'T' . $interval->h . 'H' : '';
		$duration .= ( 0 !== (int) $interval->i ) ? $interval->i . 'M' : '';
	}
	$duration = 'P' . $duration;

	return $duration;
}

/**
 * Get event link if not designated to expire & expired.
 *
 * @param object $event Event Object.
 *
 * @return string
 */
function mc_event_link( $event ) {
	$link = '';
	if ( ! is_object( $event ) ) {
		return $link;
	}
	$expired = mc_event_expired( $event );
	if ( 0 === (int) $event->event_link_expires ) {
		$link = esc_url( $event->event_link );
	} elseif ( $expired ) {
		/**
		 * Link to return if an event's link has expired. Default empty string.
		 *
		 * @hook mc_event_expired_link
		 *
		 * @param string $link String to return if event link is expired.
		 * @param object $event Event object.
		 *
		 * @return string Link or empty string.
		 */
		$link = apply_filters( 'mc_event_expired_link', '', $event );
	} else {
		$link = esc_url( $event->event_link );
	}

	return $link;
}

/**
 * Test if event has already passed.
 *
 * @param object $event Event object.
 *
 * @return boolean
 */
function mc_event_expired( $event ) {
	if ( is_object( $event ) && property_exists( $event, 'occur_end' ) ) {
		if ( my_calendar_date_xcomp( $event->occur_end, current_time( 'Y-m-d' ) ) ) {
			/**
			 * Execute action once an event is over.
			 *
			 * @hook mc_event_expired
			 *
			 * @param object $object Event object.
			 */
			do_action( 'mc_event_expired', $event );

			return true;
		}
	}

	return false;
}

/**
 * Get location from event.
 *
 * @param object $event Either a location or an event object with location data.
 * @param string $source Source type being checked.
 *
 * @return object|bool
 */
function mc_get_event_location( $event, $source ) {
	if ( 'location' === $source ) {
		return $event;
	}
	// This is an event with a location object property.
	if ( 'event' === $source && property_exists( $event, 'location' ) && is_object( $event->location ) ) {
		$location = $event->location;

		return $location;
	}
	// This is an event with a location ID, but no attached object.
	if ( 'event' === $source && property_exists( $event, 'event_location' ) && $event->event_location && ( is_admin() || ! mc_location_is_draft( $event->event_location ) ) ) {
		$location = mc_get_location( $event->event_location );

		return $location;
	}

	// If we've gotten this far without finding location info, return false.
	return false;
}

/**
 * Generate script and HTML for Google Maps embed if API key present
 *
 * @param object|array $event Object containing location parameters or array of objects.
 * @param string       $source event or location.
 * @param bool         $multiple True if event contains multiple locations.
 * @param bool         $geolocate True if map is generated from geolocation data.
 *
 * @return string HTML
 */
function mc_generate_map( $event, $source = 'event', $multiple = false, $geolocate = false ) {
	// If map service is disabled, do not return a map.
	$map_target = mc_get_option( 'map_service' );
	if ( 'none' === $map_target ) {
		return '';
	}
	if ( ! is_object( $event ) && ! $multiple ) {
		return '';
	}
	if ( ! is_array( $event ) && $multiple ) {
		return '';
	}

	$event    = mc_get_event_location( $event, $source );
	$id       = '0';
	$api_key  = mc_get_option( 'gmap_api_key' );
	$markers  = '';
	$loc_list = '';
	$out      = '';
	/**
	 * Default map width. Default value `100%`.
	 *
	 * @hook mc_map_width
	 *
	 * @param string $width Width parameter passed to map container style attribute.
	 * @param object $event Event or location object containing location information.
	 *
	 * @return string Value.
	 */
	$width = apply_filters( 'mc_map_width', '100%', $event );
	/**
	 * Default map height. Default value `300px`.
	 *
	 * @hook mc_map_height
	 *
	 * @param string $height Height parameter passed to map container style attribute.
	 * @param object $event Event or location object containing location information.
	 *
	 * @return string Value.
	 */
	$height  = apply_filters( 'mc_map_height', '300px', $event );
	$styles  = " style='width: $width;height: $height'";
	$maptype = 'default';

	if ( $api_key ) {
		$locations = ( is_object( $event ) ) ? array( $event ) : $event;
		if ( is_array( $locations ) ) {
			$multiple = ( count( $locations ) > 1 ) ? true : false;
			foreach ( $locations as $location ) {
				$id      = wp_rand();
				$loc_id  = $location->location_id;
				$maptype = mc_location_custom_data( $loc_id, $location->location_post, 'maptype' );
				/**
				 * URL to Google Map marker image.
				 *
				 * @hook mc_map_icon
				 *
				 * @param string $icon    Formatted HTML to be returned.
				 * @param object $location Event or location object containing location information.
				 * @param string $source 'location'. Event source removed in 3.5.
				 *
				 * @return string URL to icon.
				 */
				$category_icon = apply_filters( 'mc_map_icon', '//maps.google.com/mapfiles/marker_green.png', $location, 'location' );
				$address       = addslashes( mc_map_string( $location, 'location' ) );

				if ( '0.000000' !== $location->location_longitude && '0.000000' !== $location->location_latitude ) {
					$lat    = $location->location_latitude;
					$lng    = $location->location_longitude;
					$latlng = true;
				} else {
					$lat    = '';
					$lng    = '';
					$latlng = false;
				}

				if ( strlen( $address ) < 10 && ! $latlng ) {
					return '';
				}
				$hcard  = mc_hcard( $location, 'true', false, 'location' );
				$title  = esc_attr( $location->location_label );
				$marker = wp_kses_post( $hcard );
				/**
				 * Source HTML for a single location marker.
				 *
				 * @hook mc_map_html
				 *
				 * @param string $marker Formatted HTML to be returned.
				 * @param object $location Event object containing location information.
				 *
				 * @return string Formatted HTML to be parsed by Google Maps JS.
				 */
				$html      = apply_filters( 'mc_map_html', $marker, $location );
				$markers  .= PHP_EOL . "<div class='marker' data-address='$address' data-title='$title' data-icon='$category_icon' data-lat='$lat' data-lng='$lng'>
					<div class='mc-google-marker'>
					$html
					</div>
				</div>" . PHP_EOL;
				$loc_list .= ( $multiple ) ? '<div class="mc-location-details" id="mc-location-' . $id . '-' . $loc_id . '">' . $hcard . '</div>' : '';
			}
			/**
			 * Source HTML for generating a map of calendar locations.
			 *
			 * @hook mc_gmap_html
			 *
			 * @param string       $output Formatted HTML to be returned.
			 * @param object|array $event Object or array of objects containing one or more objects with location information.
			 *
			 * @return string Formatted HTML to be parsed by Google Maps JS.
			 */
			$markers = apply_filters( 'mc_gmap_html', $markers, $event );
			$class   = ( $geolocate ) ? 'mc-geolocated' : 'mc-address';
			$maptype = ( $maptype && 'default' !== strtolower( $maptype ) ) ? strtolower( $maptype ) : mc_get_option( 'maptype' );
			$map     = "<div class='mc-gmap-markers $class' id='mc_gmap_$id' data-maptype='" . esc_attr( $maptype ) . "'$styles>" . $markers . '</div>';
			$locs    = ( $loc_list ) ? '<div class="mc-gmap-location-list"><h2 class="screen-reader-text">' . __( 'Locations', 'my-calendar' ) . '</h2>' . $loc_list . '</div>' : '';
			$out     = '<div class="mc-maps">' . $map . $locs . '</div>';
		}
	} elseif ( current_user_can( 'manage_options' ) ) {
		$out = wpautop( __( 'You need a Google Maps API key to display the location map.', 'my-calendar' ) );
	}

	return $out;
}

/**
 * Get the full date span of a set of events for display.
 *
 * @param int   $group_id Group ID.
 * @param int   $event_span Whether these events constitute one event.
 * @param array $dates Start and end dates of current event.
 *
 * @return array
 */
function mc_event_date_span( $group_id, $event_span, $dates = array() ) {
	$mcdb = mc_is_remote_db();
	// Cache as transient to save db queries.
	if ( get_transient( 'mc_event_date_span_' . $group_id . '_' . $event_span ) ) {
		return get_transient( 'mc_event_date_span_' . $group_id . '_' . $event_span );
	}
	$group_id = (int) $group_id;
	if ( 0 === (int) $group_id && 1 !== (int) $event_span ) {

		return $dates;
	} else {
		$dates = $mcdb->get_results( $mcdb->prepare( 'SELECT occur_begin, occur_end FROM ' . my_calendar_event_table() . ' WHERE occur_group_id = %d ORDER BY occur_begin ASC', $group_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		set_transient( 'mc_event_date_span_' . $group_id . '_' . $event_span, $dates, HOUR_IN_SECONDS );

		return $dates;
	}
}

/**
 * Format a date span.
 *
 * @param array  $dates to format.
 * @param string $display type of display to use.
 * @param string $default_output value if no dates passed.
 *
 * @return string
 */
function mc_format_date_span( $dates, $display = 'simple', $default_output = '' ) {
	if ( ! $dates ) {
		return $default_output;
	}
	$count = count( $dates );
	$last  = $count - 1;
	if ( 'simple' === $display ) {
		$begin = $dates[0]->occur_begin;
		$end   = $dates[ $last ]->occur_end;

		/**
		 * Starting date format used in 'date', 'datespan', and 'multidate' template tags. Default from My Calendar settings.
		 *
		 * @hook mc_date_format
		 *
		 * @param string $format Date Format in PHP date format.
		 * @param string $context 'date_span_begin'.
		 *
		 * @return string Date format.
		 */
		$begin = date_i18n( apply_filters( 'mc_date_format', mc_date_format(), 'date_span_begin' ), strtotime( $begin ) );
		/**
		 * End date format used in 'date', 'datespan', and 'multidate' template tags. Default from My Calendar settings.
		 *
		 * @hook mc_date_format
		 *
		 * @param string $format Date Format in PHP date format.
		 * @param string $context 'date_span_end'.
		 *
		 * @return string Date format.
		 */
		$end    = date_i18n( apply_filters( 'mc_date_format', mc_date_format(), 'date_span_end' ), strtotime( $end ) );
		$return = $begin . ' <span>&ndash;</span> ' . $end;
	} else {
		$return = '<ul class="multidate">';
		foreach ( $dates as $date ) {
			$begin         = $date->occur_begin;
			$end           = $date->occur_end;
			$day_begin     = mc_date( 'Y-m-d', strtotime( $begin ), false );
			$day_end       = mc_date( 'Y-m-d', strtotime( $end ), false );
			$bformat       = '<span class="multidate-date">' . date_i18n( mc_date_format(), strtotime( $begin ) ) . "</span> <span class='multidate-time'>" . date_i18n( mc_time_format(), strtotime( $begin ) ) . '</span>';
			$endtimeformat = ( '00:00:00' === $date->occur_end ) ? '' : ' ' . mc_time_format();
			$eformat       = ( $day_begin !== $day_end ) ? mc_date_format() . $endtimeformat : $endtimeformat;
			$span          = ( '' !== $eformat ) ? " <span>&ndash;</span> <span class='multidate-end'>" : '';
			$endspan       = ( '' !== $eformat ) ? '</span>' : '';
			$return       .= "<li>$bformat" . $span . date_i18n( $eformat, strtotime( $end ) ) . "$endspan</li>";
		}
		$return .= '</ul>';
	}

	return $return;
}

add_filter( 'mc_insert_author_data', 'mc_author_data', 10, 2 );
/**
 * Include data about event author in event array.
 *
 * Always returns empty values for public submitters.
 *
 * @param array  $e Array of event details.
 * @param object $event Event object.
 *
 * @return array $e
 */
function mc_author_data( $e, $event ) {
	if ( 0 !== (int) $event->event_author ) {
		$author = get_userdata( $event->event_author );
		if ( $author ) {
			$e['author']       = $author->display_name;
			$e['gravatar']     = get_avatar( $author->user_email );
			$e['author_email'] = $author->user_email;
			$e['author_id']    = $event->event_author;
		}
		if ( function_exists( 'mcs_submissions' ) && 'true' === get_option( 'mcs_custom_hosts' ) ) {
			if ( ! $event->event_host || ! ( get_post_type( $event->event_host ) ) ) {
				$host = false;
			} else {
				$host = get_post( $event->event_host );
			}
			if ( $host ) {
				$e['host']          = $host->post_title;
				$e['host_id']       = $event->event_host;
				$e['host_email']    = get_post_meta( $host->ID, '_mcs_host_email', true );
				$e['host_gravatar'] = ( '' === get_the_post_thumbnail( $host ) ) ? get_avatar( $e['host_email'] ) : get_the_post_thumbnail( $host );
				$e['host_phone']    = get_post_meta( $host->ID, '_mcs_host_phone', true );
				$e['host_url']      = get_post_meta( $host->ID, '_mcs_host_url', true );
				$e['host_bio']      = $host->post_content;
			}
		} else {
			$host = get_userdata( $event->event_host );
			if ( $host ) {
				$e['host']          = ( '' === $host->display_name ) ? $author->display_name : $host->display_name;
				$e['host_id']       = $event->event_host;
				$e['host_email']    = ( '' === $host->user_email ) ? $author->user_email : $host->user_email;
				$e['host_gravatar'] = ( '' === $host->user_email ) ? $e['gravatar'] : get_avatar( $host->user_email );
			}
		}
	} else {
		$e['author']        = 'Public Submitter';
		$e['host']          = 'Public Submitter';
		$e['host_email']    = '';
		$e['author_email']  = '';
		$e['gravatar']      = '';
		$e['host_gravatar'] = '';
		$e['author_id']     = false;
		$e['host_id']       = false;
	}

	return $e;
}

add_filter( 'mc_filter_shortcodes', 'mc_auto_excerpt', 10, 1 );
/**
 * Custom excerpt for use in templates.
 *
 * @param array $e Array of event details.
 *
 * @return array $e
 */
function mc_auto_excerpt( $e ) {
	$description = $e['description'];
	$shortdesc   = $e['shortdesc'];
	$excerpt     = $shortdesc;
	$autoexcerpt = '';
	if ( '' !== trim( $description ) ) { // if description is empty, this won't work, so skip it.
		/**
		 * Length of My Calendar generated excerpts in words. Default 55.
		 *
		 * @hook mc_excerpt_length
		 *
		 * @param int $num_words Number of words to use.
		 *
		 * @return int
		 */
		$num_words   = apply_filters( 'mc_excerpt_length', 55 );
		$autoexcerpt = wp_trim_words( $description, $num_words );
	}
	if ( '' === trim( $shortdesc ) ) {
		$excerpt = $autoexcerpt;
	}

	$e['search_excerpt'] = mc_search_highlight( $description, $shortdesc );
	$e['auto_excerpt']   = $autoexcerpt;
	$e['excerpt']        = $excerpt;
	$e['ical_excerpt']   = mc_newline_replace( wp_strip_all_tags( $excerpt ) );

	return $e;
}

/**
 * Generate a string with highlighted search terms.
 *
 * @param string $string1 Default highlight text.
 * @param string $string2 Alternate text to use if first might be blank.
 * @param string $term Search term.
 *
 * @return string
 */
function mc_search_highlight( $string1, $string2 = '', $term = '' ) {
	$append = '';
	$term   = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $term );

	if ( '' !== $term ) {
		$append = ' ' . trim( $term );
	}
	if ( isset( $_REQUEST['mcs'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$term = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $_REQUEST['mcs'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$term = sanitize_text_field( trim( $term ) ) . $append;
	} else {
		return $string1;
	}
	$terms = explode( ' ', $term );
	// If neither description nor short, return early.
	if ( '' === $string1 . $string2 ) {
		return '';
	}
	// If no full description, use short.
	if ( '' === $string1 ) {
		$use = $string2;
	} else {
		$use = $string1;
	}
	$use       = wp_strip_all_tags( $use );
	$length    = strlen( $use );
	$start     = 0;
	$positions = array();
	if ( $length > 160 ) {
		foreach ( $terms as $t ) {
			$positions[] = stripos( $use, $t );
		}
		// Use the first term referenced for positioning.
		sort( $positions );
		$position = $positions[0] ?? false;
		// Search term not found.
		if ( false === $position ) {
			return substr( $use, 0, 160 );
		}
		if ( 0 === $position ) {
			$start = 0;
		} else {
			$start = ( ( $position - 20 ) > 0 ) ? ( $position - 15 ) : 0;
		}
	}
	$extract  = substr( $use, $start, 160 );
	$ellipsis = '';
	if ( strlen( $extract ) < $length ) {
		$ellipsis = '...';
		// Remove first and last words, which are likely to be partial.
		$clean = explode( ' ', $extract );
		unset( $clean[0] );
		array_pop( $clean );
		$extract = implode( ' ', $clean );
	}

	foreach ( $terms as $t ) {
		$extract = mc_str_replace_word_i( $t, $extract );
	}

	$excerpt = $ellipsis . $extract . $ellipsis;

	return $excerpt;
}

/**
 * Search text and wrap search terms.
 *
 * @param string $needle Word to find.
 * @param string $haystack Source text.
 *
 * @return string
 */
function mc_str_replace_word_i( $needle, $haystack ) {
	if ( '' === trim( (string) $needle ) ) {
		return $haystack;
	}
	$needle  = preg_quote( $needle, '/' ); // Also escapes '/' so it is allowed in keywords.
	$pattern = "/\b$needle(?!([^<]+)?>)\b/iu";
	$result  = preg_replace_callback(
		$pattern,
		function ( $m ) {
			return '<strong class="mc_search_term">' . $m[0] . '</strong>';
		},
		$haystack
	);

	// The /u flag returns null on invalid UTF-8; leave the text unchanged in that case.
	return ( null === $result ) ? $haystack : $result;
}

/**
 * Get template for a specific usage.
 *
 * @param string $template name of template.
 *
 * @return string Template HTML/tags
 */
function mc_get_template( $template ) {
	$templates = mc_get_option( 'templates' );
	$keys      = array( 'title', 'title_list', 'title_solo', 'title_card', 'link', 'mini', 'list', 'details', 'grid', 'card' );

	if ( ! in_array( $template, $keys, true ) ) {
		$template = '';
	} else {
		$template = ( isset( $templates[ $template ] ) ) ? $templates[ $template ] : '';
	}

	return trim( $template );
}

add_filter( 'mc_filter_image_data', 'mc_image_data', 10, 2 );
/**
 * Event image data.
 *
 * @param array  $e Array of event details.
 * @param object $event Event object.
 *
 * @return array $e
 */
function mc_image_data( $e, $event ) {
	/**
	 * Attributes added to My Calendar event images. Default `array( 'class' => 'mc-image' )`. See `get_the_post_thumbnail()` docs at WordPress.org.
	 *
	 * @hook mc_post_thumbnail_atts
	 *
	 * @param array $atts Array of image attributes.
	 *
	 * @return array Array of image attributes.
	 */
	$atts = apply_filters( 'mc_post_thumbnail_atts', array( 'class' => 'mc-image' ) );
	if ( isset( $event->event_post ) && is_numeric( $event->event_post ) && get_post_status( $event->event_post ) && has_post_thumbnail( $event->event_post ) ) {
		$e['full'] = get_the_post_thumbnail( $event->event_post );
		$sizes     = get_intermediate_image_sizes();
		$attach    = get_post_thumbnail_id( $event->event_post );
		foreach ( $sizes as $size ) {
			$src                 = wp_get_attachment_image_src( $attach, $size );
			$e[ $size ]          = get_the_post_thumbnail( $event->event_post, $size, $atts );
			$e[ $size . '_url' ] = $src[0];
		}
		if ( isset( $e['large'] ) && '' !== $e['large'] ) {
			$e['image_url'] = wp_strip_all_tags( $e['large'] );
			$e['image']     = $e['large'];
		} else {
			/**
			 * Default image size used for event listings when 'large' image not available. Default 'thumbnail'.
			 *
			 * @hook mc_default_image_size
			 *
			 * @param string $size Default image size
			 *
			 * @return string Image size description key.
			 */
			$image_size     = apply_filters( 'mc_default_image_size', 'thumbnail' );
			$e['image_url'] = wp_strip_all_tags( $e[ $image_size ] );
			$e['image']     = $e[ $image_size ];
		}
	} else {
		$sizes = get_intermediate_image_sizes();
		// create empty array values so that template tags will be removed even if post doesn't exist.
		foreach ( $sizes as $size ) {
			$e[ $size ]          = '';
			$e[ $size . '_url' ] = '';
		}
		$e['image_url'] = ( '' !== $event->event_image ) ? $event->event_image : '';
		$e['image']     = ( '' !== $event->event_image ) ? "<img src='$event->event_image' alt='' class='mc-image' />" : '';
	}

	return $e;
}

/**
 * Event recurrance string description.
 *
 * @param object $event Event Object.
 * @param string $begin Date event begins.
 *
 * @return string
 */
function mc_event_recur_string( $event, $begin ) {
	$recurs      = str_split( $event->event_recur, 1 );
	$recur       = $recurs[0];
	$every       = ( isset( $recurs[1] ) ) ? str_replace( $recurs[0], '', $event->event_recur ) : 1;
	$month_date  = mc_date( 'dS', strtotime( $begin ), false );
	$day_name    = date_i18n( 'l', strtotime( $begin ) );
	$week_number = mc_ordinal( mc_week_of_month( mc_date( 'j', strtotime( $begin ), false ) ) + 1 );
	switch ( $recur ) {
		case 'S':
			$event_recur = __( 'Does not recur', 'my-calendar' );
			break;
		case 'D':
			if ( 1 === (int) $every ) {
				$event_recur = __( 'Daily', 'my-calendar' );
			} else {
				// Translators: Number of days between recurrences.
				$event_recur = sprintf( __( 'Every %d days', 'my-calendar' ), $every );
			}
			break;
		case 'E':
			$event_recur = __( 'Daily, weekdays only', 'my-calendar' );
			break;
		case 'W':
			if ( 1 === (int) $every ) {
				$event_recur = __( 'Weekly', 'my-calendar' );
			} else {
				// Translators: Number of weeks between recurrences.
				$event_recur = sprintf( __( 'Every %d weeks', 'my-calendar' ), $every );
			}
			break;
		case 'B':
			$event_recur = __( 'Bi-weekly', 'my-calendar' );
			break;
		case 'M':
			if ( 1 === (int) $every ) {
				// Translators: The ordinal number of the month for the recurrence.
				$event_recur = sprintf( __( 'the %s of each month', 'my-calendar' ), $month_date );
			} else {
				// Translators: Ordinal number of each n months.
				$event_recur = sprintf( __( 'the %1$s of every %2$s months', 'my-calendar' ), $month_date, mc_ordinal( $every ) );
			}
			break;
		case 'U':
			// Translators: The {number} {day name} of each month.
			$event_recur = sprintf( __( 'the %1$s %2$s of each month', 'my-calendar' ), $week_number, $day_name );
			break;
		case 'Y':
			if ( 1 === (int) $every ) {
				$event_recur = __( 'Annually', 'my-calendar' );
			} else {
				// Translators: Number of years.
				$event_recur = sprintf( __( 'Every %d years', 'my-calendar' ), $every );
			}
			break;
		default:
			$event_recur = '';
	}

	/**
	 * Text representation of a recurring event pattern.
	 *
	 * @hook mc_event_recur_string
	 *
	 * @param string $event_recur Template HTML closing tag.
	 * @param object $event Event object.
	 *
	 * @return string
	 */
	return apply_filters( 'mc_event_recur_string', $event_recur, $event );
}

/**
 * Generate JSON/LD Schema for event.
 *
 * @param object $e Event object.
 * @param array  $tags Event tag array.
 *
 * @return array
 */
function mc_event_schema( $e, $tags = array() ) {
	if ( ! is_object( $e ) ) {
		return array();
	}
	$event   = ( empty( $tags ) ) ? mc_create_tags( $e ) : $tags;
	$wp_time = mc_ts( true )['db'];
	$wp_time = str_replace( array( ':30:00', ':00:00' ), array( ':30', ':00' ), $wp_time );
	$image   = ( $event['image_url'] ) ? $event['image_url'] : get_site_icon_url();
	$schema  = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Event',
		'name'        => $event['title'],
		'description' => $event['excerpt'],
		'image'       => $image,
		'url'         => $event['linking'],
		'startDate'   => $event['dtstart'] . $wp_time,
		'endDate'     => $event['dtend'] . $wp_time,
		'duration'    => $event['duration'],
	);
	// If an event is cancelled, reflect that in the schema.
	if ( 3 === (int) $e->event_approved ) {
		$schema['eventStatus'] = 'https://schema.org/EventCancelled';
	}
	if ( property_exists( $e, 'location' ) && is_object( $e->location ) ) {
		$location                      = $e->location;
		$loc                           = mc_location_schema( $location );
		$schema['eventAttendanceMode'] = 'https://schema.org/OfflineEventAttendanceMode';

	} else {
		// Location is a mandatory field for Google.
		$loc                           = array(
			'@type' => 'VirtualLocation',
			'url'   => $event['linking'],
		);
		$schema['eventAttendanceMode'] = 'https://schema.org/OnlineEventAttendanceMode';
	}
	$schema['location'] = $loc;
	/**
	 * Filter JSON/LD event schema data. https://schema.org/event.
	 *
	 * @hook mc_event_schema
	 *
	 * @param array  $schema Schema data.
	 * @param object $e Event data.
	 * @param array  $event Event tag array.
	 *
	 * @return array
	 */
	return apply_filters( 'mc_event_schema', $schema, $e, $event );
}

/**
 * Generate JSON/LD Schema for location.
 *
 * @param object $location Location object.
 *
 * @return array
 */
function mc_location_schema( $location ) {
	if ( ! is_object( $location ) || ! property_exists( $location, 'location_label' ) ) {
		return array();
	}
	$location_post = ( absint( $location->location_post ) ) ? $location->location_post : mc_get_location_post( $location->location_id );
	$schema        = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Place',
		'name'        => $location->location_label,
		'description' => '',
		'url'         => get_permalink( $location_post ),
		'address'     => array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $location->location_street,
			'addressLocality' => $location->location_city,
			'addressRegion'   => $location->location_state,
			'postalCode'      => $location->location_postcode,
			'addressCountry'  => $location->location_country,
		),
		'telephone'   => ( $location->location_phone ) ? $location->location_phone : 'n/a',
		'sameAs'      => $location->location_url,
	);
	if ( ! empty( $location->location_latitude ) && 0 !== (int) $location->location_latitude ) {
		$schema['geo'] = array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => $location->location_latitude,
			'longitude' => $location->location_longitude,
		);
	}
	/**
	 * Filter array used to generate location schema. See https://schema.org/location.
	 *
	 * @hook mc_location_schema
	 *
	 * @param array  $schema Schema data for an event venue.
	 * @param object $location My Calendar location object.
	 *
	 * @return array
	 */
	return apply_filters( 'mc_location_schema', $schema, $location );
}

/**
 * Get an author or host card for display on events.
 *
 * @param object $event Event object.
 * @param string $type Type of card.
 *
 * @return string
 */
function mc_template_user_card( $event, $type ) {
	/**
	 * Filter to enable or disable avatars.
	 *
	 * @hook mc_use_avatars
	 *
	 * @param bool   $avatars false to disable avatars.
	 * @param object $event My Calendar event object.
	 *
	 * @return bool
	 */
	$avatars = apply_filters( 'mc_use_avatars', true, $event );
	$card    = '';
	$type    = ( 'author' === $type ) ? 'author' : 'host';
	$user    = ( 'author' === $type ) ? $event->event_author : $event->event_host;
	$a       = false;
	if ( 0 !== (int) $user && is_numeric( $user ) ) {
		if ( function_exists( 'mcs_submissions' ) && 'true' === get_option( 'mcs_custom_hosts' ) && 'host' === $type ) {
			$a = get_post( $event->event_host );
			if ( $a ) {
				$avatar = ( '' === get_the_post_thumbnail( $a ) ) ? get_avatar( get_post_meta( $a->ID, '_mcs_host_email', true ) ) : get_the_post_thumbnail( $a );
				$name   = $a->post_title;
			} else {
				$avatar = ( $avatars ) ? get_avatar( $user ) : '';
				$a      = get_userdata( $user );
				$name   = $a->display_name;
			}
		} else {
			$avatar = ( $avatars ) ? get_avatar( $user ) : '';
			$a      = get_userdata( $user );
			if ( is_object( $a ) ) {
				$name = $a->display_name;
			} else {
				$name = '';
			}
		}
		if ( $a ) {
			if ( 'author' === $type ) {
				$text = ( '' !== mc_get_option( 'posted_by' ) ) ? mc_get_option( 'posted_by' ) : __( 'Posted by', 'my-calendar' );
			} else {
				$text = ( '' !== mc_get_option( 'hosted_by' ) ) ? mc_get_option( 'hosted_by' ) : __( 'Hosted by', 'my-calendar' );
			}
			$card = $avatar . '<p class="event-' . $type . '"><span class="posted">' . $text . '</span> <span class="' . $type . '-name">' . $name . "</span></p>\n";
			if ( $avatars ) {
				$card = '	<div class="mc-' . $type . '-card">' . $card . '</div>';
			}
		}
	}

	return $card;
}

/**
 * Templating getter for new templating system.
 *
 * @param object $event Object containing event and view data.
 * @param string $key Array key for data to fetch.
 *
 * @return string
 */
function mc_get_template_tag( $event, $key ) {
	if ( ! empty( $event->tags ) ) {
		$data = $event->tags;
	} else {
		$data = mc_create_tags( $event->event );
	}
	$value = ( isset( $data[ $key ] ) ) ? $data[ $key ] : '';

	return $value;
}

/**
 * Print template values for PHP templating system. Backwards compatible with display settings.
 *
 * @param object $data Calendar view object with (at minimum) property 'event' and 'tags'.
 * @param string $key Array key in the tags array for data to fetch.
 */
function mc_template_tag( $data, $key = 'calendar' ) {
	echo wp_kses( mc_get_template_tag( $data, $key ), 'mycalendar' );
}

/**
 * Print time in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 */
function mc_template_time( $data ) {
	$event = $data->event;
	echo wp_kses( mc_time_html( $event ), 'mycalendar' );
}

/**
 * Print author in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 */
function mc_template_author( $data, $type = 'calendar' ) {
	$event  = $data->event;
	$author = '';
	if ( mc_output_is_visible( 'author', $type, $event ) ) {
		$author = mc_template_user_card( $event, 'author' );
	}

	echo wp_kses_post( $author );
}

/**
 * Print host in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 */
function mc_template_host( $data, $type = 'calendar' ) {
	$event = $data->event;
	$host  = '';
	if ( mc_output_is_visible( 'host', $type, $event ) ) {
		$host = mc_template_user_card( $event, 'host' );
	}

	echo wp_kses_post( $host );
}

/**
 * Print accessibility features in PHP templates. Backwards compatible with display settings.
 *
 * @param object|array $data Calendar view data object. Array argument is deprecated.
 * @param string       $type View type.
 * @param string       $text Optional. Accessibility heading text.
 * @param string       $return_type return or echo.
 */
function mc_template_access( $data, $type = 'calendar', $text = '', $return_type = 'echo' ) {
	$event  = ( is_object( $data ) ) ? $data->event : $data['event'];
	$time   = ( is_object( $data ) ) ? $data->time : $data['time'];
	$output = '';
	if ( mc_output_is_visible( 'access', $type, $event ) ) {
		$access_heading = ( '' !== mc_get_option( 'event_accessibility', '' ) ) ? mc_get_option( 'event_accessibility' ) : __( 'Event Accessibility', 'my-calendar' );
		$access_heading = ( $text ) ? $text : $access_heading;
		$access_data    = get_post_meta( $event->event_post, '_mc_event_access', true );
		$notes          = ( is_array( $access_data ) ) ? $access_data['notes'] : $access_data;
		$sublevel       = mc_get_heading_level(
			array(
				'format' => $type,
			),
			''
		);
		if ( 'mini' === $type || 'list' === $type || 'list' === $time ) {
			// In some views, levels are reduced one because there are multiple events.
			if ( 'list' === $time ) {
				$sublevel = mc_get_heading_level(
					array(
						'format' => $type,
					),
					'',
					'tertiary'
				);
			} else {
				$sublevel = mc_get_heading_level(
					array(
						'format' => $type,
					),
					'',
					'secondary'
				);
			}
		}
		$terms  = wp_get_object_terms( $event->event_post, 'mc-event-access' );
		$access = array();
		foreach ( $terms as $term ) {
			$access[] = '<li class="' . esc_attr( $term->slug ) . '"><span>' . esc_html( $term->name ) . '</span></li>';
		}
		$access_content = implode( '', $access );
		/**
		 * Filter subheading levels inside event content.
		 *
		 * @hook mc_subheading_level
		 *
		 * @param string $sublevel Element name. Default 'h4' in grouped templates, h2 on single templates.
		 * @param string $type View type.
		 * @param string $time View timeframe.
		 * @param string $template Current template.
		 */
		$sublevel = apply_filters( 'mc_subheading_level', $sublevel, $type, $time, 'php' );
		if ( '' !== trim( $access_content ) ) {
			$output = '
			<div class="mc-accessibility">
				<' . $sublevel . '>' . $access_heading . '</' . $sublevel . '>
				<ul class="mc-access">' . $access_content . '</ul>
				<p>' . $notes . '</p>
			</div>';
		}
		$output = ( '' !== $output ) ? '<div class="mc-access-information">' . $output . '</div>' : '';
	}
	if ( 'return' === $return_type ) {
		return $output;
	} else {
		echo wp_kses_post( $output );
	}
}

/**
 * Print location accessibility features in PHP templates..
 *
 * @param object $data Calendar view data.
 * @param string $text Text for heading. Default 'false'.
 */
function mc_template_location_access( $data, $text = false ) {
	$location = $data->location;
	$output   = '';

	$access_heading = __( 'Location Accessibility', 'my-calendar' );
	$access_heading = ( $text ) ? $text : $access_heading;
	$sublevel       = mc_get_heading_level();

	$terms  = wp_get_object_terms( $location->location_post, 'mc-location-access' );
	$access = array();
	foreach ( $terms as $term ) {
		$access[] = '<li class="' . esc_attr( $term->slug ) . '"><span>' . esc_html( $term->name ) . '</span></li>';
	}
	$access_content = ! empty( $access ) ? '<ul class="mc-access">' . implode( '', $access ) . '</ul>' : '';
	/**
	 * Filter subheading levels inside event content.
	 *
	 * @hook mc_subheading_level
	 *
	 * @param string $sublevel Element name. Default 'h4' in grouped templates, h2 on single templates.
	 * @param string $template Current template.
	 * @param string $time View timeframe.
	 * @param string $template Current template.
	 */
	$sublevel = apply_filters( 'mc_subheading_level', $sublevel, 'php', '', '' );
	if ( $access_content ) {
		$output = '
		<div class="mc-accessibility">
			<' . $sublevel . '>' . $access_heading . '</' . $sublevel . '>
			' . $access_content . '
		</div>';
	}
	$output = ( '' !== $output ) ? '<div class="mc-access-information">' . $output . '</div>' : '';

	echo wp_kses_post( $output );
}

/**
 * Get the featured image for a location.
 *
 * @param object       $data Calendar view data.
 * @param string|array $size Image size to request. Default 'full'.
 */
function mc_template_location_image( $data, $size = 'full' ) {
	$location = $data->location;
	$output   = '';
	$post_id  = ( is_object( $location ) && property_exists( $location, 'location_post' ) ) ? $location->location_post : false;
	if ( $post_id ) {
		$image = get_the_post_thumbnail( $post_id, $size );
		if ( $image ) {
			$output = '<div class="mc-featured-image mc-location-image">' . $image . '</div>';
		}
	}

	echo wp_kses_post( $output );
}

/**
 * Print share features in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 * @param string $text Optional. Details link text.
 */
function mc_template_share( $data, $type = 'calendar', $text = '' ) {
	$event = $data->event;
	$more  = '';
	$gcal  = '';
	$vcal  = '';
	if ( mc_output_is_visible( 'more', $type, $event ) ) {
		$details_label = ( $text ) ? $text : mc_get_details_label( $event, $data->tags );
		$permalink     = mc_get_permalink( $event );
		$event_title   = mc_draw_event_title( $event, $data->tags, $type, '' );
		$aria          = '';
		// If the event title is already in the details label, omit ARIA.
		if ( false === stripos( wp_strip_all_tags( $details_label ), wp_strip_all_tags( $event_title ) ) ) {
			$aria = " aria-label='" . esc_attr( "$details_label: " . wp_strip_all_tags( $event_title ) ) . "'";
		}
		if ( _mc_is_url( $permalink ) ) {
			$more = "	<p class='mc-details'><span class='mc-icon' aria-hidden='true'></span><a$aria href='" . esc_url( $permalink ) . "'>$details_label</a></p>\n";
		}
	}
	$more = apply_filters( 'mc_details_grid_link', $more, $event );
	if ( mc_output_is_visible( 'gcal', $type, $event ) ) {
		$gcal  = "	<li class='gcal'><span class='mc-icon' aria-hidden='true'></span>" . mc_draw_template( $data->tags, '{gcal_link}' ) . '</li>';
		$gcal .= "	<li class='outlook'><span class='mc-icon' aria-hidden='true'></span>" . mc_draw_template( $data->tags, '{outlook_link}' ) . '</li>';
		$gcal .= "	<li class='office'><span class='mc-icon' aria-hidden='true'></span>" . mc_draw_template( $data->tags, '{office_link}' ) . '</li>';
	}

	if ( mc_output_is_visible( 'ical', $type, $event ) ) {
		$vcal = "	<li class='ical'><span class='mc-icon' aria-hidden='true'></span>" . mc_draw_template( $data->tags, '{ical_html}' ) . '</li>';
	}
	$sharing = ( '' === trim( $gcal . $vcal ) ) ? '' : $gcal . $vcal;

	if ( $sharing ) {
		$sharing = '
		<div class="mc-calendar-share sharing">
			<button class="mc-toggle-button has-popup" type="button" aria-expanded="false" aria-haspopup="true" aria-controls="mc-share-links-' . absint( $event->event_id ) . '-' . absint( $event->occur_id ) . '">' . __( 'Add to Calendar', 'my-calendar' ) . '</button>
			<ul id="mc-share-links-' . absint( $event->event_id ) . '-' . absint( $event->occur_id ) . '">
				' . $sharing . '
			</ul>
		</div>';
	}

	$sharing .= $more;
	echo wp_kses_post( $sharing );
}

/**
 * Print featured image in PHP templates. Backwards compatible with display settings.
 *
 * @param object       $data Calendar view data.
 * @param string       $type View type.
 * @param string|array $size Image size as expected by `get_the_post_thumbnail`.
 */
function mc_template_image( $data, $type = 'calendar', $size = '' ) {
	$event = $data->event;
	$img   = '';
	if ( mc_output_is_visible( 'image', $type, $event ) ) {
		$img = mc_get_event_image( $event, $data->tags, $size );
	}

	echo wp_kses( $img, mc_kses_elements() );
}

/**
 * Print description content in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 */
function mc_template_description( $data, $type = 'calendar' ) {
	$event       = $data->event;
	$description = '';
	if ( mc_output_is_visible( 'description', $type, $event ) ) {
		if ( '' !== trim( $event->event_desc ) ) {
			$description = wpautop( wp_unslash( $event->event_desc ), 1 );
			$description = "<div class='longdesc description'>$description</div>";
		}
	}

	echo wp_kses_post( $description );
}

/**
 * Print registration information in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 * @param string $text Optional. Visible link text.
 */
function mc_template_registration( $data, $type = 'calendar', $text = '' ) {
	$event   = $data->event;
	$tickets = '';
	$text    = ( $text ) ? $text : __( 'Buy Tickets', 'my-calendar' );
	if ( mc_output_is_visible( 'tickets', $type, $event ) ) {
		$info     = ( $event->event_registration ) ? wpautop( wp_unslash( $event->event_registration ) ) : '';
		$url      = ( $event->event_tickets ) ? esc_url( $event->event_tickets ) : false;
		$external = ( $url && mc_external_link( $url ) ) ? 'external' : '';
		$text     = ( '' !== mc_get_option( 'buy_tickets', '' ) ) ? mc_get_option( 'buy_tickets' ) : $text;
		$tickets  = ( $url ) ? "<a class='$external' href='" . $url . "'><span class='mc-icon' aria-hidden='true'></span>" . $text . '</a>' : '';
		if ( '' !== trim( $info . $tickets ) ) {
			$tickets = '<div class="mc-registration">' . $info . $tickets . '</div>';
		}
	}

	echo wp_kses_post( $tickets );
}

/**
 * Print excerpt in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 */
function mc_template_excerpt( $data, $type = 'calendar' ) {
	$event = $data->event;
	$short = '';
	if ( mc_output_is_visible( 'excerpt', $type, $event ) ) {
		if ( '' !== trim( $event->event_short ) ) {
			$short = wpautop( wp_unslash( $event->event_short ), 1 );
			$short = "<div class='shortdesc description'>$short</div>";
		}
	}

	echo wp_kses_post( $short );
}

/**
 * Print return link in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 * @param string $text Optional. Visible link text.
 */
function mc_template_return( $data, $type = 'calendar', $text = '' ) {
	$event = $data->event;
	$text  = ( $text ) ? $text : __( 'View full calendar', 'my-calendar' );
	/**
	 * Filter URL appended on single event view to return to calendar.
	 *
	 * @hook mc_return_uri
	 *
	 * @param string $url Calendar URL.
	 * @param object $event My Calendar event object.
	 *
	 * @return string
	 */
	$return_url = apply_filters( 'mc_return_uri', mc_get_uri( $event ), $event );
	$text       = ( '' !== mc_get_option( 'view_full', '' ) ) ? mc_get_option( 'view_full' ) : $text;
	$return     = ( 'single' === $type ) ? "	<p class='view-full'><a href='$return_url'>" . $text . '</a></p>' : '';

	echo wp_kses_post( $return );
}

/**
 * Print location in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar view data.
 * @param string $type View type.
 */
function mc_template_location( $data, $type = 'calendar' ) {
	$event   = $data->event;
	$address = '';
	$map     = '';

	if ( mc_output_is_visible( 'address', $type, $event ) ) {
		$show_add = mc_output_is_visible( 'address', $type, $event ) ? 'true' : 'false';
		$show_map = mc_output_is_visible( 'gmap_link', $type, $event ) ? 'true' : 'false';

		$address = mc_hcard( $event, $show_add, $show_map );
	}
	if ( mc_output_is_visible( 'gmap', $type, $event ) ) {
		$map = ( is_singular( 'mc-events' ) || 'single' === $type ) ? mc_generate_map( $event ) : '';
	}
	$location = ( '' === trim( $map . $address ) ) ? '' : '	<div class="mc-location">' . $map . $address . '</div>';

	echo wp_kses_post( $location );
}

/**
 * Print external link in PHP templates. Backwards compatible with display settings.
 *
 * @param object $data Calendar object.
 * @param string $type View type.
 * @param string $text Optional. Visible link text.
 */
function mc_template_link( $data, $type = 'calendar', $text = '' ) {
	$event      = $data->event;
	$event_link = mc_event_link( $event );
	$link       = '';
	if ( '' !== $event_link && mc_output_is_visible( 'link', $type, $event ) ) {
		$external_class = ( mc_external_link( $event_link ) ) ? "$type-link external url" : "$type-link url";
		if ( $text ) {
			$link_text = $text;
		} else {
			$link_template = ( '' !== mc_get_template( 'link' ) ) ? mc_get_template( 'link' ) : __( 'More information', 'my-calendar' );
			$link_text     = mc_draw_template( $data->tags, $link_template );
		}
		$link = "<p><a href='" . esc_url( $event_link ) . "' class='$external_class' aria-describedby='mc_{$event->occur_id}-title-$data->id'><span class='mc-icon' aria-hidden='true'></span>" . $link_text . '</a></p>';
	}

	echo wp_kses_post( $link );
}
