<?php
/**
 * A domain of its own for some languages, such as example.de for German. Folders, /de/, stay the normal way.
 *
 * The domain leads to this same WordPress, and says the language of the visit. It answers only for a language that is
 * online: before, who writes on the site sees it in its folder, where they are signed in.
 *
 *     define( 'OPENPLUG_TRANSLATIONS_DOMAINS', false );
 *
 * in wp-config.php brings every language back to its folder, whatever the settings say.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Name, in the address, of the question we ask a domain to know whether it leads here.
 */
const DOMAIN_QUESTION = 'openplug_domain';

/**
 * Whether languages can have a domain here. It is asked before WordPress has its words: see domains_problem().
 *
 * @return bool
 */
function domains_are_possible() {
	return ! is_multisite() && uses_folders() && ! ( defined( 'OPENPLUG_TRANSLATIONS_DOMAINS' ) && ! OPENPLUG_TRANSLATIONS_DOMAINS );
}

/**
 * Why no language can have a domain here.
 *
 * @return string Plain words. Empty when it can.
 */
function domains_problem() {
	if ( domains_are_possible() ) {
		return '';
	}
	if ( is_multisite() ) {
		return __( 'This site is part of a network, which decides the domains by itself. Here languages have a folder.', 'openplug-translations' );
	}
	if ( ! uses_folders() ) {
		return __( 'The addresses of this site are plain, such as ?p=12. Choose another structure in Settings, Permalinks, then come back.', 'openplug-translations' );
	}
	return __( 'The domains are turned off in wp-config.php, by OPENPLUG_TRANSLATIONS_DOMAINS. Every language is in its folder.', 'openplug-translations' );
}

/**
 * Domains that were saved, whether they work now or not.
 *
 * @return string[] Code => host.
 */
function saved_domains() {
	$saved = settings()->get( 'domains' );
	return is_array( $saved ) ? array_filter( array_intersect_key( $saved, other_languages() ), 'is_string' ) : array();
}

/**
 * Whether the domains were chosen for another address of the site: this is a copy to try things, or the site has moved.
 *
 * @return bool
 */
function domains_are_elsewhere() {
	$home = (string) settings()->get( 'domains_home' );
	return '' !== $home && main_host() !== $home;
}

/**
 * Domains in use.
 *
 * @param bool $fresh Whether to read them again.
 * @return string[] Code => host.
 */
function language_domains( $fresh = false ) {
	static $kept = null;
	if ( null === $kept || $fresh ) {
		$kept = saved_domains();
		if ( $kept && ( domains_are_elsewhere() || ! domains_are_possible() ) ) {
			$kept = array(); // A copy must not send its visitors to the real site.
		}
	}
	return $kept;
}

/**
 * Domain of a language, once visitors can see it.
 *
 * @param string $code Language.
 * @return string Empty when it is in a folder.
 */
function domain_of( $code ) {
	$all = language_domains();
	return isset( $all[ $code ] ) && is_public( $code ) ? $all[ $code ] : '';
}

/**
 * Domain in an address, with its port if there is one.
 *
 * @param string $url Address.
 * @return string Empty for a path.
 */
function host_of( $url ) {
	return preg_match( '~^(?:https?:)?//([^/?#]+)~i', $url, $match ) ? strtolower( $match[1] ) : '';
}

/**
 * Domain of the site, the one of the main language.
 *
 * @return string
 */
function main_host() {
	return host_of( (string) get_option( 'home' ) );
}

/**
 * Domain of this visit.
 *
 * @return string
 */
function visit_host() {
	$host = isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ? strtolower( $_SERVER['HTTP_HOST'] ) : ''; // phpcs:ignore WordPress.Security -- Checked right here.
	return preg_match( '~^[a-z0-9.-]+(?::\d+)?$~', $host ) ? (string) preg_replace( '~:(?:80|443)$~', '', $host ) : '';
}

/**
 * Language a domain is for, with or without www.
 *
 * @param string $host Domain.
 * @return string Code. Empty for the main one, and for those we don't know.
 */
function domain_language( $host ) {
	if ( '' === $host || main_host() === $host ) {
		return '';
	}
	foreach ( language_domains() as $code => $own ) {
		if ( preg_replace( '~^www\.~', '', $own ) === preg_replace( '~^www\.~', '', $host ) ) {
			return (string) $code;
		}
	}
	return '';
}

/**
 * Whether this visit is on the domain of its language.
 *
 * @return bool
 */
function on_domain() {
	return language_domains() && '' !== visit_language() && domain_language( visit_host() ) === visit_language();
}

/**
 * The same address on another domain.
 *
 * @param string $url  Address.
 * @param string $host Domain.
 * @return string
 */
function with_host( $url, $host ) {
	return (string) preg_replace( '~^((?:https?:)?//)[^/?#]+~i', '${1}' . $host, $url );
}

/**
 * Scheme and domain this visit is on.
 *
 * @return string Such as https://example.com, without the last slash.
 */
function visit_origin() {
	$code = domain_language( visit_host() );
	return (string) preg_replace( '~^(https?://[^/]+).*$~', '$1', '' === $code ? home_base() : with_host( home_base(), language_domains()[ $code ] ) );
}

/**
 * Where a visit goes when its language has a domain, and it is not there: from the folder it had before, or from www.
 *
 * @return string Empty when it is in the right place.
 */
function domain_address() {
	$host   = domain_of( visit_language() );
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET'; // phpcs:ignore WordPress.Security -- Only compared.
	$path   = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/'; // phpcs:ignore WordPress.Security -- Cleaned by wp_safe_redirect().
	if ( '' === $host || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		return '';
	}
	$here = visit_origin() . '/' . ltrim( $path, '/' );
	$own  = address_in( $here, visit_language() );
	return $own === $here && visit_host() === $host ? '' : $own;
}

/**
 * What a page needs from the domain it is on: styles, fonts and requests from another one can be refused by browsers.
 */
function start_domain() {
	$move = static function ( $url ) {
		return is_string( $url ) && host_of( $url ) === main_host() ? with_host( $url, host_of( visit_origin() ) ) : $url;
	};
	foreach ( array( 'content_url', 'plugins_url', 'includes_url', 'theme_root_uri', 'script_loader_src', 'style_loader_src', 'script_module_loader_src' ) as $hook ) {
		add_filter( $hook, $move, 99 );
	}
	add_filter(
		'admin_url',
		static function ( $url, $path ) use ( $move ) {
			return 0 === strpos( ltrim( (string) $path, '/' ), 'admin-ajax.php' ) ? $move( $url ) : $url;
		},
		99,
		2
	);
	// Its sitemap has only its pages.
	add_filter(
		'wp_sitemaps_post_types',
		static function ( $types ) {
			return array_intersect_key( $types, array_flip( translatable_types() ) );
		}
	);
	add_filter(
		'wp_sitemaps_taxonomies',
		static function ( $taxonomies ) {
			return array_intersect_key( $taxonomies, array_flip( translatable_taxonomies() ) );
		}
	);
}

/**
 * Address to look at a post before it is online: on the main domain, where who writes is signed in.
 *
 * @param string   $url  Address.
 * @param \WP_Post $post Post.
 * @return string
 */
function preview_on_main( $url, $post ) {
	if ( ! language_domains() || ! has_language( $post->ID ) || '' === domain_of( post_language( $post->ID ) ) ) {
		return $url;
	}
	$query = array();
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	$which = 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array(
		'p'         => $post->ID,
		'post_type' => $post->post_type,
	);
	return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $which + array_filter( $query, 'is_scalar' ) ) ), home_base() . '/' );
}

/**
 * Answers to our own question: whether a domain leads to this WordPress. Only while somebody is asking.
 */
function answer_domain() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security -- Compared with the one we wrote.
	$asked = isset( $_GET[ DOMAIN_QUESTION ] ) && is_string( $_GET[ DOMAIN_QUESTION ] ) ? $_GET[ DOMAIN_QUESTION ] : '';
	$token = '' === $asked ? '' : (string) get_transient( 'openplug_translations_domain' );
	if ( '' !== $token && hash_equals( $token, $asked ) ) {
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( domain_answer( $token ) );
		exit;
	}
}

/**
 * The right answer to our question.
 *
 * @param string $token What was asked.
 * @return string
 */
function domain_answer( $token ) {
	return 'openplug-' . hash( 'sha256', $token . 'here' );
}

/**
 * A domain as it is kept: without https://, path and capital letters.
 *
 * @param string $host What was typed.
 * @param string $code Language it is for.
 * @return string|\WP_Error
 */
function clean_domain( $host, $code ) {
	$host = strtolower( trim( (string) preg_replace( '~^\s*(?:https?:)?//|[/?#].*$~i', '', trim( $host ) ) ) );
	if ( preg_match( '/[^\x20-\x7e]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
		$host = (string) idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
	}
	if ( ! preg_match( '~^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]*[a-z][a-z0-9-]*(?::\d+)?$~', $host ) ) {
		return new \WP_Error( 'openplug_domain', __( 'Write a domain, such as example.de or de.example.com. Nothing has changed.', 'openplug-translations' ), array( 'status' => 400 ) );
	}
	$bare = static function ( $one ) {
		return preg_replace( '~^www\.~', '', $one );
	};
	if ( $bare( main_host() ) === $bare( $host ) ) {
		return new \WP_Error( 'openplug_domain', __( 'This is the domain of your main language. Each language needs a different one. Nothing has changed.', 'openplug-translations' ), array( 'status' => 400 ) );
	}
	foreach ( saved_domains() as $other => $taken ) {
		if ( (string) $other !== $code && $bare( $taken ) === $bare( $host ) ) {
			/* translators: %s: name of a language. */
			return new \WP_Error( 'openplug_domain', sprintf( __( 'This domain is already the one of %s. Nothing has changed.', 'openplug-translations' ), language_name( (string) $other ) ), array( 'status' => 409 ) );
		}
	}
	return $host;
}

/**
 * Looks whether a domain is ready to be the one of a language, and says what is missing. Nothing changes on the site.
 *
 * @param string $host Domain, already cleaned.
 * @return array host, ready (bool), and steps: each with good (bool, or null for what to do later) and text.
 */
function check_domain( $host ) {
	$answer = array(
		'host'  => $host,
		'ready' => false,
		'steps' => array(),
	);
	$name   = (string) preg_replace( '~:\d+$~', '', $host );
	$to     = gethostbyname( $name );
	$here   = gethostbyname( (string) preg_replace( '~:\d+$~', '', main_host() ) );
	if ( $to === $name ) {
		$answer['steps'][] = array(
			'good' => false,
			'text' => filter_var( $here, FILTER_VALIDATE_IP )
				/* translators: 1: domain, 2: IP address. */
				? sprintf( __( '%1$s leads nowhere yet. Where you bought the domain, open its DNS settings and add a record of type A with the value %2$s, the one of this site. It can take some hours before everybody sees it.', 'openplug-translations' ), $name, $here )
				/* translators: %s: domain. */
				: sprintf( __( '%s leads nowhere yet. Where you bought the domain, open its DNS settings and make it lead to the server of this site: your hosting provider knows the address. It can take some hours before everybody sees it.', 'openplug-translations' ), $name ),
		);
		return $answer;
	}
	$answer['steps'][] = array(
		'good' => true,
		/* translators: 1: domain, 2: IP address. */
		'text' => sprintf( __( '%1$s exists, and leads to the server %2$s.', 'openplug-translations' ), $name, $to ),
	);
	$token = wp_generate_password( 32, false );
	set_transient( 'openplug_translations_domain', $token, 5 * MINUTE_IN_SECONDS );
	$url  = add_query_arg( DOMAIN_QUESTION, $token, with_host( home_base() . '/', $host ) );
	$got  = wp_remote_get(
		$url,
		array(
			'timeout'             => 12,
			'redirection'         => 0,
			'sslverify'           => 'local' !== wp_get_environment_type(),
			'limit_response_size' => 2000,
		)
	);
	delete_transient( 'openplug_translations_domain' );
	$status = is_wp_error( $got ) ? 0 : (int) wp_remote_retrieve_response_code( $got );
	if ( is_wp_error( $got ) ) {
		$why  = $got->get_error_message();
		$text = preg_match( '~ssl|certificate|cURL error (?:35|51|60)\b~i', $why )
			/* translators: %s: domain. */
			? sprintf( __( 'The server answers, but it has no valid certificate for %s: visitors would see a warning. In the panel of your hosting, ask for a certificate for this domain. It is usually free, and ready in a few minutes.', 'openplug-translations' ), $name )
			/* translators: 1: domain, 2: technical message. */
			: sprintf( __( 'This site could not open %1$s. If you changed its DNS settings today, wait some hours and check again. Otherwise ask your hosting provider, and tell them this message: %2$s', 'openplug-translations' ), $name, $why );
	} elseif ( 200 === $status && domain_answer( $token ) === trim( wp_remote_retrieve_body( $got ) ) ) {
		$answer['ready'] = true;
		/* translators: %s: domain. */
		$text = sprintf( __( '%s opens this same WordPress, and its connection is fine.', 'openplug-translations' ), $name );
	} elseif ( $status >= 300 && $status < 400 ) {
		/* translators: 1: domain, 2: address. */
		$text = sprintf( __( '%1$s sends visitors to %2$s, in place of showing this site. In the panel of your hosting, take that redirect away and make the domain an alias of this site: some panels say “parked domain”, or “additional domain” with the same folder.', 'openplug-translations' ), $name, (string) wp_remote_retrieve_header( $got, 'location' ) );
	} elseif ( 401 === $status || 403 === $status ) {
		/* translators: %s: domain. */
		$text = sprintf( __( '%s refuses the visit, maybe because the site asks for a password or a protection stops us. Turn that off for a moment and check again.', 'openplug-translations' ), $name );
	} else {
		/* translators: 1: domain, 2: main domain of the site. */
		$text = sprintf( __( '%1$s opens something else, not this site. In the panel of your hosting, add it as an alias of %2$s: some panels say “parked domain”, or “additional domain” with the same folder.', 'openplug-translations' ), $name, main_host() );
	}
	$answer['steps'][] = array(
		'good' => $answer['ready'],
		'text' => $text,
	);
	if ( $answer['ready'] ) {
		$answer['steps'][] = array(
			'good' => null,
			'text' => __( 'When it is on, the addresses with the folder lead to the new ones by themselves. Add the domain to the tools you use for search engines and statistics.', 'openplug-translations' ),
		);
	}
	return $answer;
}

/**
 * Gives a language its domain, or takes it away.
 *
 * @param string $code Language.
 * @param string $host Domain, already cleaned. Empty for the folder.
 */
function save_domain( $code, $host ) {
	$all = saved_domains();
	$was = isset( $all[ $code ] ) ? $all[ $code ] : '';
	if ( $was !== $host ) {
		way_back(
			'set-domain',
			array(
				'language' => $code,
				'domain'   => $was,
			),
			array( array( __( 'Domain', 'openplug-translations' ), $was, $host ) ),
			array( 'language-' . $code => language_name( $code ) )
		);
	}
	unset( $all[ $code ] );
	if ( '' !== $host ) {
		$all[ $code ] = $host;
	}
	settings()->update(
		array(
			'domains'      => $all,
			'domains_home' => $all ? main_host() : '',
		)
	);
	language_domains( true );
}

/**
 * Settings about addresses and search engines.
 *
 * @return array[]
 */
function address_sections() {
	$fields = array(
		'missing' => array(
			'type'    => 'radio',
			'label'   => __( 'Its address in the other language', 'openplug-translations' ),
			'options' => array(
				'original' => array( __( 'Open the original', 'openplug-translations' ), __( 'Who opens /en/contact/ reads the page in your main language, until the translation is online.', 'openplug-translations' ) ),
				'none'     => array( __( 'Say that the page is not there', 'openplug-translations' ), __( 'Better only when each language has its own pages. The home always opens.', 'openplug-translations' ) ),
			),
		),
		'untranslated' => array(
			'type'    => 'radio',
			'label'   => __( 'In the menu', 'openplug-translations' ),
			'options' => array(
				'hide' => array( __( 'Leave it out', 'openplug-translations' ), __( 'It appears as soon as its translation is published.', 'openplug-translations' ) ),
				'keep' => array( __( 'Keep it', 'openplug-translations' ), __( 'The link leads to the page in the main language.', 'openplug-translations' ) ),
			),
		),
	);
	if ( other_languages() ) {
		/* translators: %s: name of a language. */
		$options = array( '' => sprintf( __( '%s, your main language', 'openplug-translations' ), main_language()['name'] ) );
		foreach ( other_languages() as $code => $language ) {
			$options[ (string) $code ] = $language['name'];
		}
		$fields['x_default'] = array(
			'type'    => 'select',
			'label'   => __( 'For who speaks none of your languages', 'openplug-translations' ),
			'options' => $options,
			'help'    => __( 'The version search engines offer to them. English is a good choice if you sell abroad. Pages without that version offer the main one.', 'openplug-translations' ),
			'local'   => true,
		);
	}
	return array(
		array(
			'title'  => __( 'Pages without a translation', 'openplug-translations' ),
			'text'   => __( 'What visitors and search engines find in their place. You keep one menu for all the languages.', 'openplug-translations' ),
			'id'     => 'addresses',
			'closed' => true,
			'fields' => $fields,
		),
	);
}

/**
 * Prints the domains of the languages, under the settings: each is checked before it is turned on.
 */
function render_domains() {
	if ( ! other_languages() || rival() ) {
		return;
	}
	$saved   = saved_domains();
	$checks  = get_transient( 'openplug_translations_checked' );
	$checks  = is_array( $checks ) ? $checks : array();
	$problem = domains_problem();
	$closed  = ! $saved && ! $checks;
	settings()->open_panel( __( 'A domain for each language', 'openplug-translations' ), __( 'Such as example.de in place of example.com/de/. Folders are the right choice for most sites: they cost nothing, and everything the site has earned stays in one place. A domain is worth it when each country already knows its own.', 'openplug-translations' ), $closed, 'openplug-group-domains' );
	if ( '' !== $problem ) {
		echo '<div class="openplug-body"><p>' . esc_html( $problem ) . '</p></div>';
		settings()->close_panel( $closed );
		return;
	}
	if ( $saved && domains_are_elsewhere() ) {
		/* translators: 1: domain the settings were made for, 2: domain of now. */
		echo '<div class="openplug-body"><p><strong>' . esc_html( sprintf( __( 'These domains were chosen when the site was at %1$s. Now it is at %2$s, so every language is in its folder. If this is not a copy, check them and turn them on again.', 'openplug-translations' ), (string) settings()->get( 'domains_home' ), main_host() ) ) . '</strong></p></div>';
	}
	echo '<ul class="openplug-tongues">';
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		render_domain( $code, isset( $saved[ $code ] ) ? $saved[ $code ] : '', isset( $checks[ $code ] ) && is_array( $checks[ $code ] ) ? $checks[ $code ] : array() );
	}
	echo '</ul><div class="openplug-body"><p class="description">' . esc_html__( 'If a domain stops working and you can’t reach the site, this line in wp-config.php brings every language back to its folder:', 'openplug-translations' ) . '</p>';
	settings()->copy( "define( 'OPENPLUG_TRANSLATIONS_DOMAINS', false );", __( 'Line for wp-config.php', 'openplug-translations' ) );
	echo '</div>';
	settings()->close_panel( $closed );
}

/**
 * Prints the domain of a language.
 *
 * @param string $code  Language.
 * @param string $host  Its domain. Empty when it is in a folder.
 * @param array  $check Answer of check_domain(), if somebody has just asked.
 */
function render_domain( $code, $host, array $check ) {
	$id    = 'openplug-domain-' . $code;
	$on    = '' !== $host && isset( language_domains()[ $code ] );
	$typed = isset( $check['host'] ) ? $check['host'] : $host;
	echo '<li><div class="openplug-tongue"><strong>' . esc_html( language_name( $code ) ) . '</strong> <code>' . esc_html( $on ? $host : '/' . $code . '/' ) . '</code>';
	if ( $on ) {
		echo ' <span class="openplug-mood openplug-' . ( is_public( $code ) ? 'good' : 'off' ) . '">' . esc_html( is_public( $code ) ? __( 'On', 'openplug-translations' ) : __( 'Waiting', 'openplug-translations' ) ) . '</span>' . ( is_public( $code ) ? '' : '<p>' . esc_html__( 'The domain opens when the language is online. Until then you see it in its folder.', 'openplug-translations' ) . '</p>' );
	}
	foreach ( isset( $check['steps'] ) ? $check['steps'] : array() as $step ) {
		echo '<p><span class="dashicons dashicons-' . esc_attr( null === $step['good'] ? 'info-outline' : ( $step['good'] ? 'yes-alt' : 'warning' ) ) . '" aria-hidden="true"></span> ' . ( null === $step['good'] ? '' : '<strong>' . esc_html( $step['good'] ? __( 'Fine:', 'openplug-translations' ) : __( 'Missing:', 'openplug-translations' ) ) . '</strong> ' ) . esc_html( $step['text'] ) . '</p>';
	}
	echo '</div><div class="openplug-tongue-buttons">';
	settings()->open_form( 'openplug_translations_domain' );
	echo '<input type="hidden" name="to" value="' . esc_attr( $code ) . '"><label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html(
		/* translators: %s: name of a language. */
		sprintf( __( 'Domain for %s', 'openplug-translations' ), language_name( $code ) )
	) . '</label><input type="text" class="regular-text code" id="' . esc_attr( $id ) . '" name="host" value="' . esc_attr( $typed ) . '" placeholder="' . esc_attr( 'example.' . substr( $code, 0, 2 ) ) . '" inputmode="url" autocapitalize="none" spellcheck="false"> <button type="submit" class="button" name="do" value="check">' . esc_html__( 'Check the domain', 'openplug-translations' ) . '</button></form>';
	if ( isset( $check['ready'] ) && ( ! $on || $typed !== $host ) ) {
		$fields = array(
			'to'   => $code,
			'host' => $typed,
			'do'   => 'on',
		);
		if ( $check['ready'] ) {
			button_form( 'domain', __( 'Turn it on', 'openplug-translations' ), $fields, '', 'button button-primary' );
		} else {
			/* translators: 1: name of a language, 2: domain. */
			button_form( 'domain', __( 'Turn it on all the same', 'openplug-translations' ), $fields, sprintf( __( 'Visitors who choose %1$s will be sent to %2$s. If the domain is not ready, they will not see the site. Go on only if you know that it works, for example because your hosting does not let the site open itself.', 'openplug-translations' ), language_name( $code ), $typed ), 'button-link' );
		}
	}
	if ( '' !== $host ) {
		button_form(
			'domain',
			__( 'Go back to the folder', 'openplug-translations' ),
			array(
				'to' => $code,
				'do' => 'off',
			),
			/* translators: %s: address of a folder, such as /de/. */
			sprintf( __( 'The pages go back to %s. The addresses with the domain, those found by search engines too, stop leading to them.', 'openplug-translations' ), '/' . $code . '/' ),
			'button-link button-link-delete'
		);
	}
	echo '</div></li>';
}

/**
 * Answers to the forms about the domains.
 *
 * @param string $code Language.
 */
function handle_domain( $code ) {
	// phpcs:disable WordPress.Security.NonceVerification -- Checked by on_form().
	$do   = isset( $_POST['do'] ) && is_string( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : 'check';
	$host = isset( $_POST['host'] ) && is_string( $_POST['host'] ) ? sanitize_text_field( wp_unslash( $_POST['host'] ) ) : '';
	// phpcs:enable
	if ( ! isset( other_languages()[ $code ] ) || '' !== domains_problem() ) {
		settings()->finish( 'settings', '' === domains_problem() ? __( 'This language is not on the site any more. Nothing has changed.', 'openplug-translations' ) : domains_problem(), 'error' );
	}
	if ( 'off' === $do ) {
		save_domain( $code, '' );
		/* translators: 1: name of a language, 2: address of a folder. */
		settings()->finish( 'settings', sprintf( __( '%1$s is back at %2$s.', 'openplug-translations' ), language_name( $code ), '/' . $code . '/' ) );
	}
	$host = clean_domain( $host, $code );
	if ( is_wp_error( $host ) ) {
		settings()->finish( 'settings', $host->get_error_message(), 'error' );
	}
	if ( 'on' === $do ) {
		save_domain( $code, $host );
		delete_transient( 'openplug_translations_checked' );
		/* translators: 1: name of a language, 2: domain. */
		settings()->finish( 'settings', sprintf( is_public( $code ) ? __( '%1$s is now at %2$s.', 'openplug-translations' ) : __( '%1$s will be at %2$s as soon as it is online.', 'openplug-translations' ), language_name( $code ), $host ) );
	}
	$check = check_domain( $host );
	set_transient( 'openplug_translations_checked', array( $code => $check ), HOUR_IN_SECONDS );
	settings()->finish( 'settings', $check['ready'] ? __( 'The domain is ready. You can turn it on at the bottom of this page.', 'openplug-translations' ) : __( 'The domain is not ready yet. What is missing is at the bottom of this page.', 'openplug-translations' ), $check['ready'] ? 'success' : 'warning' );
}

/**
 * The actions about addresses.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function address_actions( array $language ) {
	$host = array(
		'type'        => 'string',
		'description' => 'Such as example.de or de.example.com.',
	);
	return array(
		'check-domain'    => array(
			'label'       => __( 'Check the domain of a language', 'openplug-translations' ),
			'description' => 'Looks whether a domain is ready to be the address of a language, in place of its folder, and says in plain words what is missing. The site opens that domain once. Nothing changes.',
			'input'       => array(
				'language' => $language,
				'domain'   => $host,
			),
			'required'    => array( 'language', 'domain' ),
			'returns'     => 'host, ready, steps: good (null: something to do later) and text.',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				$clean = is_wp_error( $known ) ? $known : clean_domain( $input['domain'], $input['language'] );
				if ( ! is_wp_error( $clean ) && '' !== domains_problem() ) {
					$clean = new \WP_Error( 'openplug_domain', domains_problem(), array( 'status' => 409 ) );
				}
				return is_wp_error( $clean ) ? $clean : check_domain( $clean );
			},
		),
		'set-domain'      => array(
			'label'       => __( 'Give a language its own domain', 'openplug-translations' ),
			'told'        => __( 'Domain of a language changed', 'openplug-translations' ),
			'description' => 'Moves a language from its folder to a domain, or back with an empty domain. Folders are right for most sites: do it only if the person asked. The domain is checked first, and refused if it does not lead here.',
			'kind'        => 'change',
			'input'       => array(
				'language' => $language,
				'domain'   => $host,
			),
			'required'    => array( 'language', 'domain' ),
			'returns'     => 'done, address, and undo.',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$code  = $input['language'];
				$saved = saved_domains();
				$was   = isset( $saved[ $code ] ) ? $saved[ $code ] : '';
				$new   = '';
				if ( '' !== trim( $input['domain'] ) ) {
					if ( '' !== domains_problem() ) {
						return new \WP_Error( 'openplug_domain', domains_problem(), array( 'status' => 409 ) );
					}
					$new = clean_domain( $input['domain'], $code );
					if ( is_wp_error( $new ) ) {
						return $new;
					}
					$check = check_domain( $new );
					if ( ! $check['ready'] ) {
						$last = end( $check['steps'] );
						return new \WP_Error( 'openplug_domain', $last['text'] . ' Nothing has changed.', array( 'status' => 409 ) );
					}
				}
				save_domain( $code, $new );
				return array(
					'done'    => true,
					'address' => home_of( $code ),
					'undo'    => array(
						'action' => 'openplug-translations/set-domain',
						'input'  => array(
							'language' => $code,
							'domain'   => $was,
						),
					),
				);
			},
		),
	);
}

add_action(
	'admin_init',
	static function () {
		if ( function_exists( __NAMESPACE__ . '\\on_form' ) ) {
			on_form( 'domain', __NAMESPACE__ . '\\handle_domain' );
		}
	}
);
foreach ( array( 'update_option_openplug_translations', 'add_option_openplug_translations', 'update_option_' . LANGUAGES ) as $openplug_translations_hook ) {
	add_action(
		$openplug_translations_hook,
		static function () {
			language_domains( true );
		},
		1,
		0
	);
}
unset( $openplug_translations_hook );

if ( isset( $_GET[ DOMAIN_QUESTION ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Compared in answer_domain().
	add_action( 'plugins_loaded', __NAMESPACE__ . '\\answer_domain', 0 );
}

if ( is_active() ) {
	add_filter( 'preview_post_link', __NAMESPACE__ . '\\preview_on_main', 20, 2 );
	add_filter(
		'allowed_redirect_hosts',
		static function ( $hosts ) {
			// The main one too: WordPress knows only the home of the visit.
			$all = language_domains() ? array_merge( array( main_host() ), array_values( language_domains() ) ) : array();
			return array_merge( (array) $hosts, (array) preg_replace( '~:\d+$~', '', $all ) );
		}
	);
	add_filter(
		'allowed_http_origins',
		static function ( $origins ) {
			foreach ( language_domains() as $host ) {
				$origins[] = 'https://' . $host;
				$origins[] = 'http://' . $host;
			}
			return $origins;
		}
	);
	add_action(
		'init',
		static function () {
			// The dashboard is only on the main domain, where one can sign in.
			if ( is_admin() && ! wp_doing_ajax() && '' !== domain_language( visit_host() ) && isset( $_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'] ) {
				wp_safe_redirect( with_host( visit_origin() . '/' . ltrim( (string) $_SERVER['REQUEST_URI'], '/' ), main_host() ), 302, 'OpenPlugWP' ); // phpcs:ignore WordPress.Security -- Cleaned by wp_safe_redirect().
				exit;
			}
		},
		0
	);
}
