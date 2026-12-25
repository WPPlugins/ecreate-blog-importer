<?php
/**
 * Reads RSS and Atom feeds.
 *
 * Written on DOMDocument rather than SimplePie on purpose: SimplePie strips
 * pictures, videos and other markup it does not trust before anybody can see
 * it, and an importer needs the post exactly as it was written. Every piece
 * of markup is cleaned later, when the post is turned into blocks.
 *
 * Handles RSS 2.0 (WordPress, Substack, Medium, Ghost, Wix, Squarespace,
 * Blogger and most others), RSS 1.0 and Atom.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns feed XML into a list of posts.
 */
class Ecbimp_Feed {

	const NS_ATOM    = 'http://www.w3.org/2005/Atom';
	const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';
	const NS_DC      = 'http://purl.org/dc/elements/1.1/';
	const NS_MEDIA   = 'http://search.yahoo.com/mrss/';
	const NS_RSS1    = 'http://purl.org/rss/1.0/';

	/**
	 * Whether a piece of text looks like a feed rather than a web page.
	 *
	 * @param string $body Response body.
	 * @return bool
	 */
	public static function looks_like_feed( $body ) {

		$start = strtolower( substr( ltrim( (string) $body ), 0, 1000 ) );

		if ( false !== strpos( $start, '<html' ) || false !== strpos( $start, '<!doctype html' ) ) {
			return false;
		}

		return (bool) preg_match( '/<(rss|feed|rdf:rdf)[\s>]/', $start );
	}

	/**
	 * Read a feed.
	 *
	 * @param string $xml      Feed XML.
	 * @param string $base_url Address the feed came from, for relative links.
	 * @return array|WP_Error Array with title, link, generator, next and items.
	 */
	public static function parse( $xml, $base_url = '' ) {

		$xml = (string) $xml;

		// Strip a byte order mark and anything before the XML starts.
		$xml = preg_replace( '/^\xEF\xBB\xBF/', '', $xml );
		$xml = ltrim( $xml );

		if ( '' === $xml ) {
			return new WP_Error( 'ecbimp_empty', __( 'The feed is empty.', 'ecreate-blog-importer' ) );
		}

		// A feed has no reason to declare its own entities. Refusing them
		// closes the door on entity expansion attacks.
		if ( preg_match( '/<!ENTITY/i', substr( $xml, 0, 5000 ) ) ) {
			return new WP_Error( 'ecbimp_entities', __( 'This feed could not be read safely.', 'ecreate-blog-importer' ) );
		}

		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );

		// LIBXML_NONET: never fetch anything the XML points at.
		$loaded = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT );

		if ( ! $loaded ) {
			// Many feeds in the wild carry stray control characters or a bare
			// ampersand. Clean those and try once more.
			$fixed  = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xml );
			$fixed  = preg_replace( '/&(?!(?:[a-zA-Z][a-zA-Z0-9]*|#[0-9]+|#x[0-9a-fA-F]+);)/', '&amp;', $fixed );
			$loaded = $dom->loadXML( $fixed, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT );
		}

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded || ! $dom->documentElement ) {
			return new WP_Error( 'ecbimp_not_xml', __( 'This is not a feed that can be read. Check the address, or upload the feed file instead.', 'ecreate-blog-importer' ) );
		}

		$root = $dom->documentElement;
		$name = strtolower( $root->localName );

		if ( 'feed' === $name ) {
			return self::tidy( self::atom( $root, $base_url ) );
		}

		if ( 'rss' === $name || 'rdf' === $name ) {
			return self::tidy( self::rss( $root, $base_url ) );
		}

		return new WP_Error( 'ecbimp_not_feed', __( 'This file is XML, but not an RSS or Atom feed.', 'ecreate-blog-importer' ) );
	}

	/**
	 * Fixes for particular platforms, once the feed is read.
	 *
	 * @param array|WP_Error $feed Parsed feed.
	 * @return array|WP_Error
	 */
	private static function tidy( $feed ) {

		if ( is_wp_error( $feed ) ) {
			return $feed;
		}

		// Medium ends every post address with an id, such as
		// my-post-faee8e712589. The new address is better without it.
		if ( false !== stripos( $feed['generator'], 'medium' ) ) {
			foreach ( $feed['items'] as $i => $item ) {
				$feed['items'][ $i ]['slug'] = preg_replace( '/-[0-9a-f]{10,12}$/', '', $item['slug'] );
			}
		}

		return $feed;
	}

	/**
	 * Read an RSS 2.0 or RSS 1.0 feed.
	 *
	 * @param DOMElement $root     Root element.
	 * @param string     $base_url Address of the feed.
	 * @return array
	 */
	private static function rss( $root, $base_url ) {

		$channel = self::child( $root, 'channel' );
		$scope   = $channel ? $channel : $root;

		$feed = array(
			'title'     => $channel ? self::clean_text( self::text( self::child( $channel, 'title' ) ) ) : '',
			'link'      => $channel ? trim( self::text( self::child( $channel, 'link' ) ) ) : '',
			'generator' => $channel ? trim( self::text( self::child( $channel, 'generator' ) ) ) : '',
			'next'      => '',
			'items'     => array(),
		);

		if ( $channel ) {
			foreach ( self::children( $channel, 'link', self::NS_ATOM ) as $link ) {
				if ( 'next' === strtolower( $link->getAttribute( 'rel' ) ) ) {
					$feed['next'] = self::absolute( $link->getAttribute( 'href' ), $base_url );
				}
			}
		}

		// RSS 2.0 keeps items in the channel, RSS 1.0 beside it.
		$items = self::children( $scope, 'item' );

		if ( ! $items ) {
			$items = self::children( $root, 'item' );
		}

		foreach ( $items as $node ) {

			$encoded     = self::child( $node, 'encoded', self::NS_CONTENT );
			$description = self::child( $node, 'description' );
			$content     = $encoded ? self::text( $encoded ) : '';
			$summary     = '' === trim( wp_strip_all_tags( $content ) ) && ! preg_match( '/<img|<iframe/i', $content );

			if ( $summary ) {
				$content = $description ? self::text( $description ) : '';
			}

			$link = trim( self::text( self::child( $node, 'link' ) ) );

			if ( '' === $link ) {
				// Some feeds put the address only in an Atom link.
				foreach ( self::children( $node, 'link', self::NS_ATOM ) as $alternate ) {
					if ( in_array( strtolower( $alternate->getAttribute( 'rel' ) ), array( '', 'alternate' ), true ) ) {
						$link = $alternate->getAttribute( 'href' );
						break;
					}
				}
			}

			$guid = trim( self::text( self::child( $node, 'guid' ) ) );
			$date = self::text( self::child( $node, 'pubDate' ) );

			if ( '' === trim( $date ) ) {
				$date = self::text( self::child( $node, 'date', self::NS_DC ) );
			}

			$author = self::text( self::child( $node, 'creator', self::NS_DC ) );

			if ( '' === trim( $author ) ) {
				$author = self::text( self::child( $node, 'author' ) );
			}

			$terms = array();

			foreach ( self::children( $node, 'category' ) as $category ) {
				$terms[] = self::text( $category );
			}

			foreach ( self::children( $node, 'subject', self::NS_DC ) as $category ) {
				$terms[] = self::text( $category );
			}

			$feed['items'][] = self::item(
				array(
					'key'          => '' !== $guid ? $guid : $link,
					'title'        => self::text( self::child( $node, 'title' ) ),
					'link'         => self::absolute( $link, $base_url ),
					'date'         => $date,
					'author'       => $author,
					'terms'        => $terms,
					'content'      => $content,
					'summary_only' => $summary && self::is_summary( $content ),
					'cover'        => self::cover( $node, $base_url ),
					'audio'        => self::audio( $node, $base_url ),
				)
			);
		}

		return $feed;
	}

	/**
	 * Read an Atom feed.
	 *
	 * @param DOMElement $root     Root element.
	 * @param string     $base_url Address of the feed.
	 * @return array
	 */
	private static function atom( $root, $base_url ) {

		$feed = array(
			'title'     => self::clean_text( self::text( self::child( $root, 'title', self::NS_ATOM ) ) ),
			'link'      => '',
			'generator' => trim( self::text( self::child( $root, 'generator', self::NS_ATOM ) ) ),
			'next'      => '',
			'items'     => array(),
		);

		foreach ( self::children( $root, 'link', self::NS_ATOM ) as $link ) {
			$rel = strtolower( $link->getAttribute( 'rel' ) );
			if ( 'next' === $rel ) {
				$feed['next'] = self::absolute( $link->getAttribute( 'href' ), $base_url );
			} elseif ( ( '' === $rel || 'alternate' === $rel ) && '' === $feed['link'] ) {
				$feed['link'] = $link->getAttribute( 'href' );
			}
		}

		foreach ( self::children( $root, 'entry', self::NS_ATOM ) as $node ) {

			$link = '';

			foreach ( self::children( $node, 'link', self::NS_ATOM ) as $candidate ) {
				$rel  = strtolower( $candidate->getAttribute( 'rel' ) );
				$type = strtolower( $candidate->getAttribute( 'type' ) );
				if ( ( '' === $rel || 'alternate' === $rel ) && ( '' === $type || false !== strpos( $type, 'html' ) ) ) {
					$link = $candidate->getAttribute( 'href' );
					break;
				}
			}

			$content = self::atom_text( self::child( $node, 'content', self::NS_ATOM ) );
			$summary = '' === trim( wp_strip_all_tags( $content ) ) && ! preg_match( '/<img|<iframe/i', $content );

			if ( $summary ) {
				$content = self::atom_text( self::child( $node, 'summary', self::NS_ATOM ) );
			}

			$date = self::text( self::child( $node, 'published', self::NS_ATOM ) );

			if ( '' === trim( $date ) ) {
				$date = self::text( self::child( $node, 'updated', self::NS_ATOM ) );
			}

			$author      = '';
			$author_node = self::child( $node, 'author', self::NS_ATOM );

			if ( $author_node ) {
				$author = self::text( self::child( $author_node, 'name', self::NS_ATOM ) );
			}

			$terms = array();

			foreach ( self::children( $node, 'category', self::NS_ATOM ) as $category ) {
				$label   = $category->getAttribute( 'label' );
				$term    = $category->getAttribute( 'term' );
				$value   = '' !== trim( $label ) ? $label : $term;
				$terms[] = $value;
			}

			$id = trim( self::text( self::child( $node, 'id', self::NS_ATOM ) ) );

			$feed['items'][] = self::item(
				array(
					'key'          => '' !== $id ? $id : $link,
					'title'        => self::atom_text( self::child( $node, 'title', self::NS_ATOM ) ),
					'link'         => self::absolute( $link, $base_url ),
					'date'         => $date,
					'author'       => $author,
					'terms'        => $terms,
					'content'      => $content,
					'summary_only' => $summary && self::is_summary( $content ),
					'cover'        => self::cover( $node, $base_url ),
					'audio'        => self::audio( $node, $base_url ),
				)
			);
		}

		return $feed;
	}

	/**
	 * Tidy the fields of one post into the shape the rest of the plugin uses.
	 *
	 * @param array $raw Fields as read.
	 * @return array
	 */
	private static function item( $raw ) {

		$title = self::clean_text( $raw['title'] );
		$terms = array();

		foreach ( (array) $raw['terms'] as $term ) {
			$term = self::clean_text( $term );
			// Blogger writes its labels as addresses; those are not names.
			if ( '' !== $term && ! preg_match( '#^https?://#i', $term ) && strlen( $term ) <= 190 ) {
				$terms[ strtolower( $term ) ] = $term;
			}
		}

		return array(
			'key'          => trim( (string) $raw['key'] ),
			'title'        => $title,
			'slug'         => self::slug_from_link( $raw['link'] ),
			'link'         => self::clean_link( $raw['link'] ),
			'date'         => self::gmt_date( $raw['date'] ),
			'author'       => self::clean_text( $raw['author'] ),
			'terms'        => array_values( $terms ),
			'content'      => (string) $raw['content'],
			'summary_only' => (bool) $raw['summary_only'],
			'cover'        => (string) $raw['cover'],
			'audio'        => (string) $raw['audio'],
		);
	}

	/**
	 * Whether text given in place of the post is only a summary of it. Some
	 * platforms, such as Tumblr, put the whole post in the description; Wix
	 * and others put the first lines.
	 *
	 * @param string $html Text from the feed.
	 * @return bool
	 */
	private static function is_summary( $html ) {

		$text = trim( html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) );

		if ( '' === $text ) {
			return false;
		}

		if ( preg_match( '/(\.\.\.|\x{2026}|\[\s*(\.\.\.|\x{2026})\s*\]|read more|continue reading)\s*$/iu', $text ) ) {
			return true;
		}

		return strlen( $text ) < 600 && ! preg_match( '/<(img|iframe|video|figure)\b/i', (string) $html );
	}

	/**
	 * An old address without the tracking added for feed readers, such as
	 * Medium's ?source=rss and utm_ parameters.
	 *
	 * @param string $link Address.
	 * @return string
	 */
	private static function clean_link( $link ) {

		$link  = trim( (string) $link );
		$query = (string) wp_parse_url( $link, PHP_URL_QUERY );

		if ( '' === $query ) {
			return $link;
		}

		parse_str( $query, $args );

		$keep = array();

		foreach ( $args as $name => $value ) {
			if ( ! preg_match( '/^(utm_|source$|ref$|rss$)/i', (string) $name ) ) {
				$keep[ $name ] = $value;
			}
		}

		$base = preg_replace( '/\?.*$/', '', $link );

		return $keep ? $base . '?' . http_build_query( $keep ) : $base;
	}

	/**
	 * The cover picture a feed gives for a post, if any: Media RSS, or an
	 * enclosure that is a picture.
	 *
	 * @param DOMElement $node     Item or entry.
	 * @param string     $base_url Address of the feed.
	 * @return string
	 */
	private static function cover( $node, $base_url ) {

		foreach ( array( 'content', 'thumbnail' ) as $tag ) {
			foreach ( self::children( $node, $tag, self::NS_MEDIA ) as $media ) {
				$medium = strtolower( $media->getAttribute( 'medium' ) );
				$type   = strtolower( $media->getAttribute( 'type' ) );
				$url    = $media->getAttribute( 'url' );
				if ( $url && ( 'image' === $medium || 0 === strpos( $type, 'image/' ) || ( '' === $medium && '' === $type && preg_match( '/\.(jpe?g|png|gif|webp)(\?|$)/i', $url ) ) ) ) {
					return self::absolute( $url, $base_url );
				}
			}
		}

		// Media RSS often wraps its pictures in a group.
		foreach ( self::children( $node, 'group', self::NS_MEDIA ) as $group ) {
			$found = self::cover( $group, $base_url );
			if ( $found ) {
				return $found;
			}
		}

		foreach ( self::children( $node, 'enclosure' ) as $enclosure ) {
			if ( 0 === strpos( strtolower( $enclosure->getAttribute( 'type' ) ), 'image/' ) && $enclosure->getAttribute( 'url' ) ) {
				return self::absolute( $enclosure->getAttribute( 'url' ), $base_url );
			}
		}

		foreach ( self::children( $node, 'link', self::NS_ATOM ) as $link ) {
			if ( 'enclosure' === strtolower( $link->getAttribute( 'rel' ) ) && 0 === strpos( strtolower( $link->getAttribute( 'type' ) ), 'image/' ) ) {
				return self::absolute( $link->getAttribute( 'href' ), $base_url );
			}
		}

		return '';
	}

	/**
	 * A podcast episode's audio file, if the post has one.
	 *
	 * @param DOMElement $node     Item or entry.
	 * @param string     $base_url Address of the feed.
	 * @return string
	 */
	private static function audio( $node, $base_url ) {

		foreach ( self::children( $node, 'enclosure' ) as $enclosure ) {
			if ( 0 === strpos( strtolower( $enclosure->getAttribute( 'type' ) ), 'audio/' ) && $enclosure->getAttribute( 'url' ) ) {
				return self::absolute( $enclosure->getAttribute( 'url' ), $base_url );
			}
		}

		return '';
	}

	/**
	 * The text of an Atom text construct: HTML, XHTML or plain text.
	 *
	 * @param DOMElement|null $node Element.
	 * @return string HTML.
	 */
	private static function atom_text( $node ) {

		if ( ! $node ) {
			return '';
		}

		$type = strtolower( $node->getAttribute( 'type' ) );

		if ( 'xhtml' === $type ) {
			$html = '';
			foreach ( $node->childNodes as $child ) {
				$html .= $node->ownerDocument->saveXML( $child );
			}
			// The XHTML is wrapped in a div that is not part of the post.
			$html = preg_replace( '#^\s*<div[^>]*>(.*)</div>\s*$#s', '$1', $html );
			return $html;
		}

		if ( 'html' === $type || 'text/html' === $type ) {
			return self::text( $node );
		}

		return esc_html( self::text( $node ) );
	}

	/**
	 * A post's address on its old site, made absolute.
	 *
	 * @param string $url  Address as written.
	 * @param string $base Address of the feed.
	 * @return string
	 */
	public static function absolute( $url, $base ) {

		$url = trim( (string) $url );

		if ( '' === $url || preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
			return $url;
		}

		$parts = wp_parse_url( $base );

		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $url;
		}

		$origin = $parts['scheme'] . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $url, '//' ) ) {
			return $parts['scheme'] . ':' . $url;
		}

		if ( 0 === strpos( $url, '/' ) ) {
			return $origin . $url;
		}

		$path = isset( $parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $parts['path'] ) : '/';

		return $origin . $path . $url;
	}

	/**
	 * The last part of a post's old address, used as its slug so the new
	 * address matches the old one as closely as WordPress allows.
	 *
	 * @param string $link Old address.
	 * @return string
	 */
	public static function slug_from_link( $link ) {

		$path = (string) wp_parse_url( (string) $link, PHP_URL_PATH );
		$path = trim( $path, '/' );

		if ( '' === $path ) {
			return '';
		}

		$last = basename( $path );
		$last = preg_replace( '/\.(html?|php|aspx?)$/i', '', $last );
		$last = rawurldecode( $last );

		// A bare number or a date part is not a useful slug.
		if ( preg_match( '/^\d+$/', $last ) ) {
			return '';
		}

		return sanitize_title( $last );
	}

	/**
	 * A date from a feed as a GMT database date.
	 *
	 * @param string $date Date as written in the feed.
	 * @return string Y-m-d H:i:s, or an empty string.
	 */
	public static function gmt_date( $date ) {

		$date = trim( (string) $date );

		if ( '' === $date ) {
			return '';
		}

		$time = strtotime( $date );

		if ( false === $time || $time <= 0 ) {
			return '';
		}

		return gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * Plain text, with HTML and entities removed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean_text( $text ) {

		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = wp_strip_all_tags( $text );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( (string) $text );
	}

	/**
	 * The text of an element, or an empty string.
	 *
	 * @param DOMNode|null $node Element.
	 * @return string
	 */
	private static function text( $node ) {
		return $node ? (string) $node->textContent : '';
	}

	/**
	 * The first child element with this name.
	 *
	 * @param DOMNode     $node  Parent.
	 * @param string      $local Local name.
	 * @param string|null $ns    Namespace; null for no namespace or the RSS one.
	 * @return DOMElement|null
	 */
	private static function child( $node, $local, $ns = null ) {
		$found = self::children( $node, $local, $ns );
		return $found ? $found[0] : null;
	}

	/**
	 * Child elements with this name. Without a namespace, elements in no
	 * namespace and in the RSS 1.0 one both count, since RSS 2.0 has none.
	 *
	 * @param DOMNode     $node  Parent.
	 * @param string      $local Local name.
	 * @param string|null $ns    Namespace.
	 * @return DOMElement[]
	 */
	private static function children( $node, $local, $ns = null ) {

		$found = array();

		if ( ! $node || ! $node->hasChildNodes() ) {
			return $found;
		}

		foreach ( $node->childNodes as $child ) {

			if ( XML_ELEMENT_NODE !== $child->nodeType || strtolower( $child->localName ) !== strtolower( $local ) ) {
				continue;
			}

			$uri = (string) $child->namespaceURI;

			if ( null === $ns ) {
				if ( '' === $uri || self::NS_RSS1 === $uri || 'http://backend.userland.com/rss2' === $uri ) {
					$found[] = $child;
				}
			} elseif ( $uri === $ns ) {
				$found[] = $child;
			}
		}

		return $found;
	}
}
