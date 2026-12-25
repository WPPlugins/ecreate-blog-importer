<?php
/**
 * Turns a post's HTML from another platform into blocks.
 *
 * The walk is the one used in Ecreate HTML Importer and Ecreate Builder to
 * Blocks, with what imported posts need on top: pictures pointed at their new
 * copies in the Media Library, the platforms' own clutter left out (Substack
 * subscribe boxes, share buttons, tracking pixels, Jetpack sharing), and
 * nothing from another site that could run code on this one.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts imported HTML into block markup.
 */
class Ecbimp_Html {

	/**
	 * Tags left out entirely: they run code, collect input or only make sense
	 * on the old site.
	 *
	 * @var array
	 */
	private static $drop = array( 'script', 'style', 'noscript', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'canvas', 'object', 'embed', 'template', 'head', 'meta', 'link', 'title', 'base', 'source', 'track', 'map', 'area' );

	/**
	 * Class names of the platforms' own clutter: subscribe boxes, share
	 * buttons, related posts and the like.
	 *
	 * @var string Regular expression.
	 */
	private static $clutter = '/\b(subscription-widget[\w-]*|subscribe-widget|subscribe-prompt|share-dialog|post-ufi[\w-]*|paywall-jump|sharedaddy|sd-sharing[\w-]*|jp-relatedposts[\w-]*|feedflare|mailchimp[\w-]*|newsletter-signup)\b/i';

	/**
	 * Pictures already brought into the Media Library: original address to
	 * an array with id and url. Set by the importer before converting.
	 *
	 * @var array
	 */
	public static $images = array();

	/**
	 * Convert a post's HTML.
	 *
	 * @param string $html HTML.
	 * @return string Block markup.
	 */
	public static function to_blocks( $html ) {

		$root = self::load( $html );

		if ( ! $root ) {
			$text = trim( wp_strip_all_tags( (string) $html ) );
			return '' === $text ? '' : Ecbimp_Blocks::paragraph( esc_html( $text ) );
		}

		$blocks = array();
		$buffer = '';

		self::walk( $root, $blocks, $buffer );
		self::flush( $blocks, $buffer );

		return Ecbimp_Blocks::join( $blocks );
	}

	/**
	 * The addresses of the pictures in a post, in reading order, without
	 * tracking pixels and repeats.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function image_sources( $html ) {

		$html = (string) $html;

		if ( false === stripos( $html, '<img' ) ) {
			return array();
		}

		$root = self::load( $html );

		if ( ! $root ) {
			return array();
		}

		$found = array();

		foreach ( $root->getElementsByTagName( 'img' ) as $img ) {
			if ( self::inside_clutter( $img ) ) {
				continue;
			}
			$src = self::img_src( $img );
			if ( $src && ! in_array( $src, $found, true ) ) {
				$found[] = $src;
			}
		}

		return $found;
	}

	/**
	 * Load HTML into a document, returning the element that holds it.
	 *
	 * @param string $html HTML.
	 * @return DOMElement|null
	 */
	private static function load( $html ) {

		$html = trim( (string) $html );

		if ( '' === $html ) {
			return null;
		}

		// A whole page, as some exports give, is cut down to its body.
		if ( preg_match( '#<body[^>]*>(.*)</body>#is', $html, $match ) ) {
			$html = $match[1];
		}

		// Text written without paragraph tags, as some feeds are, gets them.
		if ( ! preg_match( '#<(p|div|h[1-6]|ul|ol|figure|blockquote|table|pre|section|article)[\s>]#i', $html ) ) {
			$html = wpautop( $html );
		}

		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML( '<?xml encoding="UTF-8"><html><body><div id="ecbimp-root">' . $html . '</div></body></html>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return null;
		}

		return $dom->getElementById( 'ecbimp-root' );
	}

	/**
	 * The inline tags kept inside a block.
	 *
	 * @return array An allowed list for wp_kses().
	 */
	public static function allowed_inline() {
		return array(
			'a'      => array(
				'href'  => true,
				'title' => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'u'      => array(),
			'br'     => array(),
			'code'   => array(),
			'sub'    => array(),
			'sup'    => array(),
			'del'    => array(),
			's'      => array(),
			'mark'   => array(),
			'abbr'   => array( 'title' => true ),
		);
	}

	/**
	 * Clean a run of inline markup. Links keep only web and mail addresses.
	 *
	 * @param string $html Inline HTML.
	 * @return string
	 */
	public static function clean_inline( $html ) {

		// A link to anything but a web page, a mail address or a place on the
		// page loses its address, and becomes plain text.
		$html = preg_replace_callback(
			'/<a\b[^>]*>/i',
			function ( $tag ) {
				if ( ! preg_match( '/\shref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag[0], $href ) ) {
					return $tag[0];
				}
				$url = trim( html_entity_decode( end( $href ), ENT_QUOTES, 'UTF-8' ) );
				if ( preg_match( '#^(https?:|mailto:|/|\#)#i', $url ) || ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', preg_replace( '/[\s\x00-\x1f]+/', '', $url ) ) ) {
					return $tag[0];
				}
				return '<a>';
			},
			(string) $html
		);

		$html = wp_kses( (string) $html, self::allowed_inline(), array( 'http', 'https', 'mailto' ) );
		$html = preg_replace( '/[ \t\r\n]+/', ' ', $html );
		$html = preg_replace( '#^(\s*<br\s*/?>\s*)+|(\s*<br\s*/?>\s*)+$#i', '', $html );

		return trim( $html );
	}

	/**
	 * Read the children of an element.
	 *
	 * @param DOMNode $node   Element.
	 * @param array   $blocks Blocks so far.
	 * @param string  $buffer Loose inline markup waiting to become a paragraph.
	 */
	private static function walk( $node, &$blocks, &$buffer ) {

		foreach ( $node->childNodes as $child ) {

			if ( XML_TEXT_NODE === $child->nodeType ) {
				$text = preg_replace( '/\s+/', ' ', $child->nodeValue );
				if ( '' !== trim( $text ) ) {
					$buffer .= esc_html( $text );
				} elseif ( '' !== $buffer && ' ' !== substr( $buffer, -1 ) ) {
					// The space between two links or words still counts.
					$buffer .= ' ';
				}
				continue;
			}

			if ( XML_ELEMENT_NODE !== $child->nodeType ) {
				continue;
			}

			$tag = strtolower( $child->nodeName );

			if ( in_array( $tag, self::$drop, true ) || self::is_clutter( $child ) ) {
				continue;
			}

			switch ( $tag ) {

				case 'h1':
				case 'h2':
				case 'h3':
				case 'h4':
				case 'h5':
				case 'h6':
					self::flush( $blocks, $buffer );
					if ( self::has_media( $child ) ) {
						self::walk( $child, $blocks, $buffer );
						self::flush( $blocks, $buffer );
						break;
					}
					$html = self::clean_inline( self::inner_html( $child ) );
					if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
						self::add( $blocks, Ecbimp_Blocks::heading( $html, (int) substr( $tag, 1 ), self::align( $child ) ) );
					}
					break;

				case 'p':
					self::flush( $blocks, $buffer );
					self::paragraph( $child, $blocks );
					break;

				case 'img':
					self::flush( $blocks, $buffer );
					self::add( $blocks, self::image( $child ) );
					break;

				case 'figure':
					self::flush( $blocks, $buffer );
					self::figure( $child, $blocks );
					break;

				case 'ul':
				case 'ol':
					self::flush( $blocks, $buffer );
					if ( self::has_media( $child ) ) {
						// A list of pictures, such as a slideshow, keeps its
						// pictures rather than becoming a list of text.
						self::walk( $child, $blocks, $buffer );
						self::flush( $blocks, $buffer );
						break;
					}
					self::a_list( $child, $blocks, 'ol' === $tag );
					break;

				case 'blockquote':
					self::flush( $blocks, $buffer );
					self::blockquote( $child, $blocks );
					break;

				case 'pre':
					self::flush( $blocks, $buffer );
					if ( '' !== trim( $child->textContent ) ) {
						self::add( $blocks, Ecbimp_Blocks::code( trim( $child->textContent, "\r\n" ) ) );
					}
					break;

				case 'table':
					self::flush( $blocks, $buffer );
					if ( self::has_media( $child ) ) {
						self::walk( $child, $blocks, $buffer );
						self::flush( $blocks, $buffer );
						break;
					}
					self::table( $child, $blocks );
					break;

				case 'hr':
					self::flush( $blocks, $buffer );
					self::add( $blocks, Ecbimp_Blocks::separator() );
					break;

				case 'iframe':
					self::flush( $blocks, $buffer );
					self::add( $blocks, self::iframe( $child ) );
					break;

				case 'video':
					self::flush( $blocks, $buffer );
					self::add( $blocks, Ecbimp_Blocks::video( self::media_src( $child ) ) );
					break;

				case 'audio':
					self::flush( $blocks, $buffer );
					self::add( $blocks, Ecbimp_Blocks::audio( self::media_src( $child ) ) );
					break;

				case 'br':
					$buffer .= '<br />';
					break;

				case 'a':
					$images = $child->getElementsByTagName( 'img' );
					if ( $images->length && '' === trim( $child->textContent ) ) {
						self::flush( $blocks, $buffer );
						for ( $i = 0; $i < $images->length; $i++ ) {
							self::add( $blocks, self::image( $images->item( $i ), '', $child ) );
						}
						break;
					}
					$buffer .= self::clean_inline( self::outer_html( $child ) );
					break;

				case 'strong':
				case 'b':
				case 'em':
				case 'i':
				case 'u':
				case 'code':
				case 'span':
				case 'small':
				case 'sub':
				case 'sup':
				case 'abbr':
				case 'del':
				case 's':
				case 'mark':
				case 'time':
				case 'label':
				case 'font':
				case 'cite':
				case 'q':
					if ( $child->getElementsByTagName( 'img' )->length || $child->getElementsByTagName( 'iframe' )->length ) {
						// Pictures inside inline tags still come out as pictures.
						self::walk( $child, $blocks, $buffer );
						break;
					}
					$buffer .= self::clean_inline( self::outer_html( $child ) );
					break;

				default:
					// WordPress buttons stay buttons.
					if ( preg_match( '/\bwp-block-buttons\b/', $child->getAttribute( 'class' ) ) ) {
						self::flush( $blocks, $buffer );
						self::add( $blocks, self::buttons( $child ) );
						break;
					}

					// Substack writes YouTube videos as a box carrying the video id.
					if ( preg_match( '/\byoutube-wrap\b/', $child->getAttribute( 'class' ) ) && ! $child->getElementsByTagName( 'iframe' )->length ) {
						$attrs = json_decode( html_entity_decode( $child->getAttribute( 'data-attrs' ), ENT_QUOTES, 'UTF-8' ), true );
						if ( ! empty( $attrs['videoId'] ) && preg_match( '/^[\w\-]+$/', $attrs['videoId'] ) ) {
							self::flush( $blocks, $buffer );
							self::add( $blocks, Ecbimp_Blocks::embed( 'https://www.youtube.com/watch?v=' . $attrs['videoId'] ) );
							break;
						}
					}

					// A block-level box breaks the run of text before it.
					if ( in_array( $tag, array( 'div', 'section', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'details', 'summary', 'dl', 'dt', 'dd', 'address', 'center', 'li', 'tr', 'td', 'th', 'figcaption' ), true ) ) {
						self::flush( $blocks, $buffer );
						self::walk( $child, $blocks, $buffer );
						self::flush( $blocks, $buffer );
						break;
					}

					self::walk( $child, $blocks, $buffer );
					break;
			}
		}
	}

	/**
	 * Whether an element holds pictures, videos or embedded frames.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private static function has_media( $node ) {

		foreach ( array( 'img', 'iframe', 'video', 'audio' ) as $tag ) {
			if ( $node->getElementsByTagName( $tag )->length ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * WordPress buttons as a Buttons block.
	 *
	 * @param DOMElement $node The buttons element.
	 * @return string
	 */
	private static function buttons( $node ) {

		$buttons = array();

		foreach ( $node->getElementsByTagName( 'a' ) as $link ) {
			$href      = trim( $link->getAttribute( 'href' ) );
			$buttons[] = array(
				'text' => self::clean_inline( preg_replace( '#</?a\b[^>]*>#i', '', self::inner_html( $link ) ) ),
				'url'  => preg_match( '#^(https?:|mailto:|/)#i', $href ) ? $href : '',
			);
		}

		return Ecbimp_Blocks::buttons( $buttons );
	}

	/**
	 * Whether an element is a platform's clutter rather than the post.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private static function is_clutter( $node ) {

		$class = $node->getAttribute( 'class' );

		if ( $class && preg_match( self::$clutter, $class ) ) {
			return true;
		}

		// Substack's buttons: subscribe and share buttons are left out.
		if ( $class && preg_match( '/\bbutton-wrapper\b/', $class ) ) {
			$link = $node->getElementsByTagName( 'a' )->item( 0 );
			$href = $link ? $link->getAttribute( 'href' ) : '';
			if ( ! $link || preg_match( '#/subscribe|[?&]action=share|utm_content=share|/share\b|/account\b|/leaderboard|/comments\b#i', $href ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an element sits inside a platform's clutter.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private static function inside_clutter( $node ) {

		for ( $parent = $node->parentNode; $parent && XML_ELEMENT_NODE === $parent->nodeType; $parent = $parent->parentNode ) {
			if ( 'ecbimp-root' === $parent->getAttribute( 'id' ) ) {
				return false;
			}
			if ( in_array( strtolower( $parent->nodeName ), self::$drop, true ) || self::is_clutter( $parent ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Add a block, ignoring empty ones and repeated separators.
	 *
	 * @param array  $blocks Blocks so far.
	 * @param string $block  Block markup.
	 */
	private static function add( &$blocks, $block ) {

		if ( '' === $block ) {
			return;
		}

		if ( 0 === strpos( $block, '<!-- wp:separator' ) ) {
			$last = end( $blocks );
			if ( ! $blocks || 0 === strpos( (string) $last, '<!-- wp:separator' ) ) {
				return;
			}
		}

		$blocks[] = $block;
	}

	/**
	 * Turn loose inline markup into a paragraph.
	 *
	 * @param array  $blocks Blocks so far.
	 * @param string $buffer Markup waiting.
	 */
	private static function flush( &$blocks, &$buffer ) {

		$html   = self::clean_inline( $buffer );
		$buffer = '';

		self::add( $blocks, self::text_block( $html ) );
	}

	/**
	 * The block for a run of inline markup: an embed when it is only an
	 * address WordPress can embed, otherwise a paragraph.
	 *
	 * @param string $html  Inline markup.
	 * @param string $align Alignment.
	 * @return string
	 */
	private static function text_block( $html, $align = '' ) {

		$plain = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );

		if ( '' === $plain ) {
			return '';
		}

		// An address on a line of its own was an embed in WordPress.
		if ( preg_match( '#^https?://\S+$#i', $plain ) && $plain === $html && self::embeddable( $plain ) ) {
			return Ecbimp_Blocks::embed( $plain );
		}

		return Ecbimp_Blocks::paragraph( $html, $align );
	}

	/**
	 * Whether WordPress can embed this address, worked out from its own list
	 * of providers without asking anyone.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function embeddable( $url ) {

		$oembed = _wp_oembed_get_object();

		return (bool) $oembed->get_provider( $url, array( 'discover' => false ) );
	}

	/**
	 * Read a paragraph, which may hold pictures or videos.
	 *
	 * @param DOMElement $node   Paragraph element.
	 * @param array      $blocks Blocks so far.
	 */
	private static function paragraph( $node, &$blocks ) {

		if ( $node->getElementsByTagName( 'img' )->length || $node->getElementsByTagName( 'iframe' )->length || $node->getElementsByTagName( 'video' )->length || $node->getElementsByTagName( 'audio' )->length ) {
			// Pictures and videos come out in reading order, with the words
			// around them as paragraphs.
			$buffer = '';
			self::walk( $node, $blocks, $buffer );
			self::flush( $blocks, $buffer );
			return;
		}

		self::add( $blocks, self::text_block( self::clean_inline( self::inner_html( $node ) ), self::align( $node ) ) );
	}

	/**
	 * Read a quote. A quote holding several paragraphs keeps them as one,
	 * separated by line breaks, which is what a quote block holds.
	 *
	 * @param DOMElement $node   Quote element.
	 * @param array      $blocks Blocks so far.
	 */
	private static function blockquote( $node, &$blocks ) {

		// Embedded tweets and posts are quotes with a link; the link is what
		// WordPress can embed.
		$class = $node->getAttribute( 'class' );

		if ( preg_match( '/\b(twitter-tweet|instagram-media|tiktok-embed)\b/', $class ) ) {
			$links = $node->getElementsByTagName( 'a' );
			for ( $i = $links->length - 1; $i >= 0; $i-- ) {
				$href = $links->item( $i )->getAttribute( 'href' );
				if ( preg_match( '#^https?://#i', $href ) && self::embeddable( $href ) ) {
					self::add( $blocks, Ecbimp_Blocks::embed( $href ) );
					return;
				}
			}
		}

		// A quote holding pictures, lists or headings, as Tumblr reblogs do,
		// keeps them as blocks inside the quote.
		foreach ( array( 'img', 'iframe', 'video', 'figure', 'ul', 'ol', 'h2', 'h3', 'h4', 'pre', 'table', 'blockquote' ) as $tag ) {
			if ( $node->getElementsByTagName( $tag )->length ) {
				$inner  = array();
				$buffer = '';
				self::walk( $node, $inner, $buffer );
				self::flush( $inner, $buffer );
				self::add( $blocks, Ecbimp_Blocks::quote_blocks( Ecbimp_Blocks::join( $inner ) ) );
				return;
			}
		}

		$parts = array();

		foreach ( $node->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType && 'p' === strtolower( $child->nodeName ) ) {
				$parts[] = self::clean_inline( self::inner_html( $child ) );
			}
		}

		$html = $parts ? implode( '<br>', array_filter( $parts, 'strlen' ) ) : self::clean_inline( self::inner_html( $node ) );

		if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
			self::add( $blocks, Ecbimp_Blocks::quote( $html ) );
		}
	}

	/**
	 * The address of a picture, including lazy-loaded ones; empty for
	 * tracking pixels and inline data.
	 *
	 * @param DOMElement $node Image element.
	 * @return string
	 */
	private static function img_src( $node ) {

		$src = trim( $node->getAttribute( 'src' ) );

		if ( ! $src || 0 === strpos( $src, 'data:' ) ) {
			$src = '';
			foreach ( array( 'data-src', 'data-lazy-src', 'data-original', 'data-orig-file' ) as $attribute ) {
				$lazy = trim( $node->getAttribute( $attribute ) );
				if ( $lazy && 0 !== strpos( $lazy, 'data:' ) ) {
					$src = $lazy;
					break;
				}
			}
		}

		if ( ! $src || ! preg_match( '#^(https?:)?//#i', $src ) ) {
			return '';
		}

		if ( 0 === strpos( $src, '//' ) ) {
			$src = 'https:' . $src;
		}

		// Tracking pixels: one pixel in size, or a known counter.
		if ( '1' === trim( $node->getAttribute( 'width' ) ) || '1' === trim( $node->getAttribute( 'height' ) ) ) {
			return '';
		}

		if ( preg_match( '#medium\.com/_/stat|feeds\.feedburner\.com/~r/|pixel\.wp\.com|stats\.wordpress\.com|/pixel(\.gif|\.png|\?)|/track(ing)?/|/open\.(gif|png)#i', $src ) ) {
			return '';
		}

		return html_entity_decode( $src, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Read an image.
	 *
	 * @param DOMElement      $node    Image element.
	 * @param string          $caption Caption, when it came from a figure.
	 * @param DOMElement|null $link    Link around the image, if any.
	 * @param string          $align   Alignment from a wrapper.
	 * @return string
	 */
	private static function image( $node, $caption = '', $link = null, $align = '' ) {

		$src = self::img_src( $node );

		if ( ! $src ) {
			return '';
		}

		$url = $src;
		$id  = 0;

		if ( isset( self::$images[ $src ] ) && is_array( self::$images[ $src ] ) ) {
			$url = self::$images[ $src ]['url'];
			$id  = (int) self::$images[ $src ]['id'];
		}

		if ( ! $align && preg_match( '/\balign(left|center|right)\b/', $node->getAttribute( 'class' ), $match ) ) {
			$align = $match[1];
		}

		// A link to the picture itself, often a larger copy on the old site's
		// servers, is dropped; a link to a page is kept.
		$href = $link ? trim( $link->getAttribute( 'href' ) ) : '';

		if ( $href && ( ! preg_match( '#^https?://#i', $href ) || preg_match( '/\.(jpe?g|png|gif|webp|avif|svg)(\?|#|$)/i', $href ) || preg_match( '/\bimage-link\b/', $link->getAttribute( 'class' ) ) || false !== strpos( $href, '/image/fetch/' ) ) ) {
			$href = '';
		}

		return Ecbimp_Blocks::image(
			array(
				'url'     => $url,
				'id'      => $id,
				'alt'     => trim( $node->getAttribute( 'alt' ) ),
				'caption' => $caption,
				'align'   => $align,
				'link'    => $href,
			)
		);
	}

	/**
	 * Read a figure, keeping its caption with its picture.
	 *
	 * @param DOMElement $node   Figure element.
	 * @param array      $blocks Blocks so far.
	 */
	private static function figure( $node, &$blocks ) {

		$images = array();

		foreach ( $node->getElementsByTagName( 'img' ) as $img ) {
			if ( self::img_src( $img ) ) {
				$images[] = $img;
			}
		}

		if ( ! $images ) {
			$buffer = '';
			self::walk( $node, $blocks, $buffer );
			self::flush( $blocks, $buffer );
			return;
		}

		$caption  = '';
		$captions = $node->getElementsByTagName( 'figcaption' );

		if ( $captions->length ) {
			$caption = self::clean_inline( self::inner_html( $captions->item( 0 ) ) );
		}

		$align = '';

		if ( preg_match( '/\balign(left|center|right)\b/', $node->getAttribute( 'class' ), $match ) ) {
			$align = $match[1];
		}

		foreach ( $images as $index => $img ) {
			$link = null;
			for ( $parent = $img->parentNode; $parent && $parent !== $node; $parent = $parent->parentNode ) {
				if ( 'a' === strtolower( $parent->nodeName ) ) {
					$link = $parent;
					break;
				}
			}
			self::add( $blocks, self::image( $img, 0 === $index ? $caption : '', $link, $align ) );
		}
	}

	/**
	 * Read a list. Nested lists follow as lists of their own.
	 *
	 * @param DOMElement $node    List element.
	 * @param array      $blocks  Blocks so far.
	 * @param bool       $ordered Numbered list.
	 */
	private static function a_list( $node, &$blocks, $ordered ) {

		$items  = array();
		$nested = array();

		foreach ( $node->childNodes as $child ) {

			if ( XML_ELEMENT_NODE !== $child->nodeType || 'li' !== strtolower( $child->nodeName ) ) {
				continue;
			}

			$clone = $child->cloneNode( true );

			foreach ( array( 'ul', 'ol' ) as $tag ) {
				$lists = $clone->getElementsByTagName( $tag );
				for ( $i = $lists->length - 1; $i >= 0; $i-- ) {
					$inner    = $lists->item( $i );
					$nested[] = array( $inner, 'ol' === $tag );
					if ( $inner->parentNode ) {
						$inner->parentNode->removeChild( $inner );
					}
				}
			}

			$html = self::clean_inline( self::inner_html( $clone ) );

			if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
				$items[] = $html;
			}
		}

		self::add( $blocks, Ecbimp_Blocks::a_list( $items, $ordered ) );

		foreach ( array_reverse( $nested ) as $inner ) {
			self::a_list( $inner[0], $blocks, $inner[1] );
		}
	}

	/**
	 * Read a table.
	 *
	 * @param DOMElement $node   Table element.
	 * @param array      $blocks Blocks so far.
	 */
	private static function table( $node, &$blocks ) {

		$rows   = array();
		$header = false;

		foreach ( $node->getElementsByTagName( 'tr' ) as $index => $row_node ) {

			$cells = array();

			foreach ( $row_node->childNodes as $cell ) {

				if ( XML_ELEMENT_NODE !== $cell->nodeType ) {
					continue;
				}

				$tag = strtolower( $cell->nodeName );

				if ( 'td' !== $tag && 'th' !== $tag ) {
					continue;
				}

				if ( 0 === $index && 'th' === $tag ) {
					$header = true;
				}

				$cells[] = self::clean_inline( self::inner_html( $cell ) );
			}

			if ( $cells ) {
				$rows[] = $cells;
			}
		}

		self::add( $blocks, Ecbimp_Blocks::table( $rows, $header ) );
	}

	/**
	 * An embedded frame becomes an embed of the address WordPress knows how
	 * to embed, or is left out. A frame from another site is never copied
	 * as it is.
	 *
	 * @param DOMElement $node Frame element.
	 * @return string
	 */
	private static function iframe( $node ) {

		$src = html_entity_decode( trim( $node->getAttribute( 'src' ) ? $node->getAttribute( 'src' ) : $node->getAttribute( 'data-src' ) ), ENT_QUOTES, 'UTF-8' );

		if ( 0 === strpos( $src, '//' ) ) {
			$src = 'https:' . $src;
		}

		if ( preg_match( '#(?:youtube(?:-nocookie)?\.com/embed/)([\w\-]+)#i', $src, $match ) ) {
			return Ecbimp_Blocks::embed( 'https://www.youtube.com/watch?v=' . $match[1] );
		}

		if ( preg_match( '#player\.vimeo\.com/video/(\d+)#i', $src, $match ) ) {
			return Ecbimp_Blocks::embed( 'https://vimeo.com/' . $match[1] );
		}

		if ( preg_match( '#open\.spotify\.com/embed/(track|album|playlist|episode|show|artist)/(\w+)#i', $src, $match ) ) {
			return Ecbimp_Blocks::embed( 'https://open.spotify.com/' . $match[1] . '/' . $match[2] );
		}

		if ( preg_match( '#^https?://#i', $src ) && self::embeddable( $src ) ) {
			return Ecbimp_Blocks::embed( $src );
		}

		return '';
	}

	/**
	 * The file address of a video or audio element.
	 *
	 * @param DOMElement $node Element.
	 * @return string
	 */
	private static function media_src( $node ) {

		$src = trim( $node->getAttribute( 'src' ) );

		if ( ! $src ) {
			foreach ( $node->getElementsByTagName( 'source' ) as $source ) {
				$src = trim( $source->getAttribute( 'src' ) );
				if ( $src ) {
					break;
				}
			}
		}

		return preg_match( '#^https?://#i', $src ) ? $src : '';
	}

	/**
	 * Text alignment set on an element.
	 *
	 * @param DOMElement $node Element.
	 * @return string
	 */
	private static function align( $node ) {

		if ( preg_match( '/text-align\s*:\s*(center|right)/i', $node->getAttribute( 'style' ), $match ) ) {
			return strtolower( $match[1] );
		}

		if ( preg_match( '/\b(?:has-text-align-|text-)(center|right)\b/', $node->getAttribute( 'class' ), $match ) ) {
			return $match[1];
		}

		return '';
	}

	/**
	 * The markup inside an element.
	 *
	 * @param DOMNode $node Element.
	 * @return string
	 */
	private static function inner_html( $node ) {

		$html = '';

		foreach ( $node->childNodes as $child ) {
			$html .= $node->ownerDocument->saveHTML( $child );
		}

		return $html;
	}

	/**
	 * The markup of an element, including its own tag.
	 *
	 * @param DOMNode $node Element.
	 * @return string
	 */
	private static function outer_html( $node ) {
		return $node->ownerDocument->saveHTML( $node );
	}
}
