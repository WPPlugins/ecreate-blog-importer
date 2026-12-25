<?php
/**
 * Writes block editor markup.
 *
 * Every block here is written exactly the way the editor saves it, because
 * the editor checks each block against its own output when a post is opened
 * and marks any difference as invalid content. The same writers are used in
 * Ecreate Builder to Blocks, where every converted page is opened in the
 * editor by the tests.
 *
 * @package Ecreate_Blog_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small builders for core blocks.
 */
class Ecbimp_Blocks {

	/**
	 * Wrap markup in a block's comment delimiters.
	 *
	 * @param string $name  Block name without the core namespace.
	 * @param array  $attrs Block attributes.
	 * @param string $html  Inner markup.
	 * @return string
	 */
	public static function wrap( $name, $attrs, $html ) {

		$open = '<!-- wp:' . $name . ( $attrs ? ' ' . serialize_block_attributes( $attrs ) : '' ) . ' -->';

		return $open . "\n" . $html . "\n" . '<!-- /wp:' . $name . ' -->';
	}

	/**
	 * Join blocks the way the editor separates them.
	 *
	 * @param array $blocks Block markup.
	 * @return string
	 */
	public static function join( $blocks ) {
		return implode( "\n\n", array_filter( (array) $blocks, 'strlen' ) );
	}

	/**
	 * A paragraph.
	 *
	 * @param string $html  Inline markup.
	 * @param string $align center or right.
	 * @return string
	 */
	public static function paragraph( $html, $align = '' ) {

		$attrs = array();
		$class = '';

		if ( in_array( $align, array( 'center', 'right' ), true ) ) {
			$attrs['align'] = $align;
			$class          = ' class="has-text-align-' . $align . '"';
		}

		return self::wrap( 'paragraph', $attrs, '<p' . $class . '>' . $html . '</p>' );
	}

	/**
	 * A heading.
	 *
	 * @param string $html  Inline markup.
	 * @param int    $level 1 to 6. A level 1 becomes 2, since the post title is the page's h1.
	 * @param string $align center or right.
	 * @return string
	 */
	public static function heading( $html, $level = 2, $align = '' ) {

		$level   = min( 6, max( 2, (int) $level ) );
		$attrs   = array();
		$classes = array( 'wp-block-heading' );

		if ( in_array( $align, array( 'center', 'right' ), true ) ) {
			$attrs['textAlign'] = $align;
			$classes[]          = 'has-text-align-' . $align;
		}

		if ( 2 !== $level ) {
			$attrs['level'] = $level;
		}

		return self::wrap( 'heading', $attrs, '<h' . $level . ' class="' . implode( ' ', $classes ) . '">' . $html . '</h' . $level . '>' );
	}

	/**
	 * A list.
	 *
	 * @param array $items   Inline markup of each item.
	 * @param bool  $ordered Numbered list.
	 * @return string
	 */
	public static function a_list( $items, $ordered = false ) {

		$tag  = $ordered ? 'ol' : 'ul';
		$list = array();

		foreach ( (array) $items as $item ) {
			$list[] = self::wrap( 'list-item', array(), '<li>' . $item . '</li>' );
		}

		if ( ! $list ) {
			return '';
		}

		return self::wrap(
			'list',
			$ordered ? array( 'ordered' => true ) : array(),
			'<' . $tag . ' class="wp-block-list">' . implode( "\n\n", $list ) . '</' . $tag . '>'
		);
	}

	/**
	 * A quote.
	 *
	 * @param string $html Inline markup of the quote.
	 * @return string
	 */
	public static function quote( $html ) {
		return self::wrap( 'quote', array(), '<blockquote class="wp-block-quote">' . self::paragraph( $html ) . '</blockquote>' );
	}

	/**
	 * A quote holding other blocks, such as pictures or lists.
	 *
	 * @param string $blocks Inner block markup.
	 * @return string
	 */
	public static function quote_blocks( $blocks ) {
		return '' === trim( $blocks ) ? '' : self::wrap( 'quote', array(), '<blockquote class="wp-block-quote">' . $blocks . '</blockquote>' );
	}

	/**
	 * Buttons.
	 *
	 * @param array $buttons Each with text (inline markup) and url.
	 * @return string
	 */
	public static function buttons( $buttons ) {

		$inner = array();

		foreach ( (array) $buttons as $button ) {
			if ( '' === trim( wp_strip_all_tags( $button['text'] ) ) ) {
				continue;
			}
			$href    = $button['url'] ? ' href="' . esc_url( $button['url'] ) . '"' : '';
			$inner[] = self::wrap( 'button', array(), '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button"' . $href . '>' . $button['text'] . '</a></div>' );
		}

		if ( ! $inner ) {
			return '';
		}

		return self::wrap( 'buttons', array(), '<div class="wp-block-buttons">' . implode( "\n\n", $inner ) . '</div>' );
	}

	/**
	 * Preformatted code.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function code( $text ) {
		return self::wrap( 'code', array(), '<pre class="wp-block-code"><code>' . esc_html( $text ) . '</code></pre>' );
	}

	/**
	 * A horizontal line.
	 *
	 * @return string
	 */
	public static function separator() {
		return self::wrap( 'separator', array(), '<hr class="wp-block-separator has-alpha-channel-opacity"/>' );
	}

	/**
	 * A table.
	 *
	 * @param array $rows   Rows of inline cell markup.
	 * @param bool  $header Whether the first row is a header.
	 * @return string
	 */
	public static function table( $rows, $header = false ) {

		$rows = array_values( (array) $rows );

		if ( ! $rows ) {
			return '';
		}

		$html = '<table class="has-fixed-layout">';

		if ( $header ) {
			$first = array_shift( $rows );
			$html .= '<thead><tr>';
			foreach ( (array) $first as $cell ) {
				$html .= '<th>' . $cell . '</th>';
			}
			$html .= '</tr></thead>';
		}

		$html .= '<tbody>';

		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( (array) $row as $cell ) {
				$html .= '<td>' . $cell . '</td>';
			}
			$html .= '</tr>';
		}

		$html .= '</tbody></table>';

		return self::wrap( 'table', array(), '<figure class="wp-block-table">' . $html . '</figure>' );
	}

	/**
	 * An image.
	 *
	 * @param array $image url, id, alt, caption, align, link.
	 * @return string
	 */
	public static function image( $image ) {

		$image = wp_parse_args(
			$image,
			array(
				'url'     => '',
				'id'      => 0,
				'alt'     => '',
				'caption' => '',
				'align'   => '',
				'link'    => '',
			)
		);

		if ( ! $image['url'] ) {
			return '';
		}

		$attrs   = array();
		$classes = array( 'wp-block-image' );

		if ( $image['id'] ) {
			$attrs['id'] = (int) $image['id'];
		}

		if ( in_array( $image['align'], array( 'left', 'center', 'right' ), true ) ) {
			$attrs['align'] = $image['align'];
			$classes[]      = 'align' . $image['align'];
		}

		if ( $image['id'] ) {
			$attrs['sizeSlug'] = 'large';
			$classes[]         = 'size-large';
		}

		$attrs['linkDestination'] = $image['link'] ? 'custom' : 'none';

		$img = '<img src="' . esc_url( $image['url'] ) . '" alt="' . esc_attr( $image['alt'] ) . '"'
			. ( $image['id'] ? ' class="wp-image-' . (int) $image['id'] . '"' : '' ) . '/>';

		if ( $image['link'] ) {
			$img = '<a href="' . esc_url( $image['link'] ) . '">' . $img . '</a>';
		}

		$figure = '<figure class="' . implode( ' ', $classes ) . '">' . $img;

		if ( '' !== $image['caption'] ) {
			$figure .= '<figcaption class="wp-element-caption">' . $image['caption'] . '</figcaption>';
		}

		$figure .= '</figure>';

		return self::wrap( 'image', $attrs, $figure );
	}

	/**
	 * A video file.
	 *
	 * @param string $url Address of the video.
	 * @return string
	 */
	public static function video( $url ) {

		$url = trim( (string) $url );

		if ( ! $url ) {
			return '';
		}

		return self::wrap( 'video', array(), '<figure class="wp-block-video"><video controls src="' . esc_url( $url ) . '"></video></figure>' );
	}

	/**
	 * An embed, for any address WordPress knows how to embed.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function embed( $url ) {

		$url = esc_url_raw( trim( (string) $url ) );

		if ( ! $url ) {
			return '';
		}

		return self::wrap(
			'embed',
			array( 'url' => $url ),
			'<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . "\n" . esc_url( $url ) . "\n" . '</div></figure>'
		);
	}

	/**
	 * An audio file.
	 *
	 * @param string $url Address of the file.
	 * @return string
	 */
	public static function audio( $url ) {

		if ( ! $url ) {
			return '';
		}

		return self::wrap( 'audio', array(), '<figure class="wp-block-audio"><audio controls src="' . esc_url( $url ) . '"></audio></figure>' );
	}

	/**
	 * Markup kept as it is.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	public static function html( $html ) {

		$html = trim( (string) $html );

		return '' === $html ? '' : self::wrap( 'html', array(), $html );
	}
}
