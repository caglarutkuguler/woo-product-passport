<?php
/**
 * A small QR code encoder: byte mode, error correction level M, versions 1 to 15.
 *
 * Written for this plugin after ISO/IEC 18004. It has no dependencies and sends nothing anywhere.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * QR code encoder.
 */
class Qr {

	/**
	 * Error correction codewords per block, level M, by version.
	 */
	const ECC = array(
		1  => 10,
		2  => 16,
		3  => 26,
		4  => 18,
		5  => 24,
		6  => 16,
		7  => 18,
		8  => 22,
		9  => 22,
		10 => 26,
		11 => 30,
		12 => 22,
		13 => 22,
		14 => 24,
		15 => 24,
	);

	/**
	 * Number of blocks, level M, by version.
	 */
	const BLOCKS = array(
		1  => 1,
		2  => 1,
		3  => 1,
		4  => 2,
		5  => 2,
		6  => 4,
		7  => 4,
		8  => 4,
		9  => 5,
		10 => 5,
		11 => 5,
		12 => 8,
		13 => 9,
		14 => 9,
		15 => 10,
	);

	/**
	 * Modules, row by row; true is dark.
	 *
	 * @var array
	 */
	private $m = array();

	/**
	 * Which modules belong to fixed patterns.
	 *
	 * @var array
	 */
	private $fixed = array();

	/**
	 * Width and height in modules.
	 *
	 * @var int
	 */
	private $size = 0;

	/**
	 * Encode a text.
	 *
	 * @param string   $text Text, up to 412 bytes.
	 * @param int|null $mask Mask pattern 0 to 7; the best one is chosen when null.
	 * @return array Rows of booleans; an empty array when the text is empty or too long.
	 */
	public static function encode( $text, $mask = null ) {
		$length = strlen( $text );

		if ( 0 === $length ) {
			return array();
		}

		for ( $version = 1; $version <= 15; $version++ ) {
			$count_bits = $version < 10 ? 8 : 16;
			$capacity   = self::data_codewords( $version );

			if ( 4 + $count_bits + 8 * $length <= 8 * $capacity ) {
				$qr = new self();
				return $qr->build( $version, $qr->codewords( $text, $count_bits, $capacity ), $mask );
			}
		}

		return array();
	}

	/**
	 * Scalable vector picture of a matrix.
	 *
	 * @param array $matrix Matrix from encode().
	 * @param int   $scale  Pixels per module for the width and height attributes.
	 * @return string
	 */
	public static function svg( array $matrix, $scale = 4 ) {
		if ( ! $matrix ) {
			return '';
		}

		$quiet = 4;
		$total = count( $matrix ) + 2 * $quiet;
		$path  = '';

		foreach ( $matrix as $y => $row ) {
			foreach ( $row as $x => $dark ) {
				if ( $dark ) {
					$path .= 'M' . ( $x + $quiet ) . ' ' . ( $y + $quiet ) . 'h1v1h-1z';
				}
			}
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" width="' . (int) ( $total * $scale ) . '" height="' . (int) ( $total * $scale ) . '" shape-rendering="crispEdges" aria-hidden="true" focusable="false"><rect width="' . $total . '" height="' . $total . '" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
	}

	/**
	 * Data codewords a version holds.
	 *
	 * @param int $version Version.
	 * @return int
	 */
	private static function data_codewords( $version ) {
		return self::total_codewords( $version ) - self::ECC[ $version ] * self::BLOCKS[ $version ];
	}

	/**
	 * All codewords of a version.
	 *
	 * @param int $version Version.
	 * @return int
	 */
	private static function total_codewords( $version ) {
		$bits = ( 16 * $version + 128 ) * $version + 64;

		if ( $version >= 2 ) {
			$align = intdiv( $version, 7 ) + 2;
			$bits -= ( 25 * $align - 10 ) * $align - 55;
			if ( $version >= 7 ) {
				$bits -= 36;
			}
		}

		return intdiv( $bits, 8 );
	}

	/**
	 * The text as data codewords: mode, length, bytes, terminator and padding.
	 *
	 * @param string $text       Text.
	 * @param int    $count_bits Width of the length field.
	 * @param int    $capacity   Data codewords of the version.
	 * @return array
	 */
	private function codewords( $text, $count_bits, $capacity ) {
		$bits = '0100' . str_pad( decbin( strlen( $text ) ), $count_bits, '0', STR_PAD_LEFT );

		foreach ( str_split( $text ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}

		$bits .= str_repeat( '0', min( 4, 8 * $capacity - strlen( $bits ) ) );
		$bits .= str_repeat( '0', ( 8 - strlen( $bits ) % 8 ) % 8 );
		$data  = array_map( 'bindec', str_split( $bits, 8 ) );

		for ( $pad = $capacity - count( $data ), $i = 0; $i < $pad; $i++ ) {
			$data[] = $i % 2 ? 0x11 : 0xEC;
		}

		return $data;
	}

	/**
	 * Multiply in GF(256) with the QR polynomial.
	 *
	 * @param int $x Factor.
	 * @param int $y Factor.
	 * @return int
	 */
	private function multiply( $x, $y ) {
		$z = 0;

		for ( $i = 7; $i >= 0; $i-- ) {
			$z  = ( $z << 1 ) ^ ( ( $z >> 7 ) * 0x11D );
			$z ^= ( ( $y >> $i ) & 1 ) * $x;
		}

		return $z;
	}

	/**
	 * Split into blocks, add Reed-Solomon codewords and interleave.
	 *
	 * @param int   $version Version.
	 * @param array $data    Data codewords.
	 * @return array
	 */
	private function interleave( $version, array $data ) {
		$blocks = self::BLOCKS[ $version ];
		$ecc    = self::ECC[ $version ];
		$total  = self::total_codewords( $version );
		$short  = $blocks - $total % $blocks;
		$length = intdiv( $total, $blocks ) - $ecc;

		// Generator polynomial.
		$divisor             = array_fill( 0, $ecc, 0 );
		$divisor[ $ecc - 1 ] = 1;
		$root                = 1;

		for ( $i = 0; $i < $ecc; $i++ ) {
			for ( $j = 0; $j < $ecc; $j++ ) {
				$divisor[ $j ] = $this->multiply( $divisor[ $j ], $root );
				if ( $j + 1 < $ecc ) {
					$divisor[ $j ] ^= $divisor[ $j + 1 ];
				}
			}
			$root = $this->multiply( $root, 2 );
		}

		$parts  = array();
		$checks = array();
		$offset = 0;

		for ( $b = 0; $b < $blocks; $b++ ) {
			$part    = array_slice( $data, $offset, $length + ( $b < $short ? 0 : 1 ) );
			$offset += count( $part );
			$rest    = array_fill( 0, $ecc, 0 );

			foreach ( $part as $byte ) {
				$factor = $byte ^ array_shift( $rest );
				$rest[] = 0;
				foreach ( $divisor as $i => $coefficient ) {
					$rest[ $i ] ^= $this->multiply( $coefficient, $factor );
				}
			}

			$parts[]  = $part;
			$checks[] = $rest;
		}

		$out = array();

		for ( $i = 0; $i <= $length; $i++ ) {
			foreach ( $parts as $part ) {
				if ( isset( $part[ $i ] ) ) {
					$out[] = $part[ $i ];
				}
			}
		}

		for ( $i = 0; $i < $ecc; $i++ ) {
			foreach ( $checks as $check ) {
				$out[] = $check[ $i ];
			}
		}

		return $out;
	}

	/**
	 * Draw the matrix.
	 *
	 * @param int      $version Version.
	 * @param array    $data    Data codewords.
	 * @param int|null $mask    Mask pattern.
	 * @return array
	 */
	private function build( $version, array $data, $mask ) {
		$this->size  = 17 + 4 * $version;
		$this->m     = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
		$this->fixed = $this->m;

		$this->patterns( $version );
		$this->place( $this->interleave( $version, $data ) );

		if ( null === $mask ) {
			$best = null;
			for ( $try = 0; $try < 8; $try++ ) {
				$this->apply_mask( $try );
				$this->format( $try );
				$score = $this->penalty();
				if ( null === $best || $score < $best ) {
					$best = $score;
					$mask = $try;
				}
				$this->apply_mask( $try ); // Undo.
			}
		}

		$this->apply_mask( $mask );
		$this->format( $mask );

		return $this->m;
	}

	/**
	 * Set a module of a fixed pattern.
	 *
	 * @param int  $x    Column.
	 * @param int  $y    Row.
	 * @param bool $dark Dark.
	 * @return void
	 */
	private function set( $x, $y, $dark ) {
		$this->m[ $y ][ $x ]     = (bool) $dark;
		$this->fixed[ $y ][ $x ] = true;
	}

	/**
	 * Finder, timing, alignment, format and version areas.
	 *
	 * @param int $version Version.
	 * @return void
	 */
	private function patterns( $version ) {
		$size = $this->size;

		for ( $i = 0; $i < $size; $i++ ) {
			$this->set( 6, $i, 0 === $i % 2 );
			$this->set( $i, 6, 0 === $i % 2 );
		}

		foreach ( array( array( 3, 3 ), array( $size - 4, 3 ), array( 3, $size - 4 ) ) as $centre ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$x = $centre[0] + $dx;
					$y = $centre[1] + $dy;
					if ( $x >= 0 && $x < $size && $y >= 0 && $y < $size ) {
						$ring = max( abs( $dx ), abs( $dy ) );
						$this->set( $x, $y, 2 !== $ring && 4 !== $ring );
					}
				}
			}
		}

		if ( $version >= 2 ) {
			$count     = intdiv( $version, 7 ) + 2;
			$step      = (int) ceil( ( $version * 4 + 4 ) / ( $count * 2 - 2 ) ) * 2;
			$positions = array( 6 );
			for ( $i = $count - 2; $i >= 0; $i-- ) {
				$positions[] = $size - 7 - $i * $step;
			}
			$last = count( $positions ) - 1;
			foreach ( $positions as $i => $x ) {
				foreach ( $positions as $j => $y ) {
					if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $last === $j ) || ( $last === $i && 0 === $j ) ) {
						continue;
					}
					for ( $dy = -2; $dy <= 2; $dy++ ) {
						for ( $dx = -2; $dx <= 2; $dx++ ) {
							$ring = max( abs( $dx ), abs( $dy ) );
							$this->set( $x + $dx, $y + $dy, 1 !== $ring );
						}
					}
				}
			}
		}

		$this->format( 0 ); // Reserves the area; written again with the chosen mask.

		if ( $version >= 7 ) {
			$rest = $version;
			for ( $i = 0; $i < 12; $i++ ) {
				$rest = ( $rest << 1 ) ^ ( ( $rest >> 11 ) * 0x1F25 );
			}
			$bits = ( $version << 12 ) | $rest;
			for ( $i = 0; $i < 18; $i++ ) {
				$dark = ( $bits >> $i ) & 1;
				$a    = $size - 11 + $i % 3;
				$b    = intdiv( $i, 3 );
				$this->set( $a, $b, $dark );
				$this->set( $b, $a, $dark );
			}
		}
	}

	/**
	 * Write the format information for level M and a mask.
	 *
	 * @param int $mask Mask pattern.
	 * @return void
	 */
	private function format( $mask ) {
		$data = $mask; // Level M is 00 in the two high bits.
		$rest = $data;

		for ( $i = 0; $i < 10; $i++ ) {
			$rest = ( $rest << 1 ) ^ ( ( $rest >> 9 ) * 0x537 );
		}

		$bits = ( ( $data << 10 ) | $rest ) ^ 0x5412;
		$bit  = static function ( $i ) use ( $bits ) {
			return (bool) ( ( $bits >> $i ) & 1 );
		};

		for ( $i = 0; $i <= 5; $i++ ) {
			$this->set( 8, $i, $bit( $i ) );
		}
		$this->set( 8, 7, $bit( 6 ) );
		$this->set( 8, 8, $bit( 7 ) );
		$this->set( 7, 8, $bit( 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$this->set( 14 - $i, 8, $bit( $i ) );
		}

		for ( $i = 0; $i < 8; $i++ ) {
			$this->set( $this->size - 1 - $i, 8, $bit( $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$this->set( 8, $this->size - 15 + $i, $bit( $i ) );
		}
		$this->set( 8, $this->size - 8, true );
	}

	/**
	 * Place the codewords in the zigzag order.
	 *
	 * @param array $codewords Codewords.
	 * @return void
	 */
	private function place( array $codewords ) {
		$i     = 0;
		$total = count( $codewords ) * 8;

		for ( $right = $this->size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $vert = 0; $vert < $this->size; $vert++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x = $right - $j;
					$y = 0 === ( ( $right + 1 ) & 2 ) ? $this->size - 1 - $vert : $vert;
					if ( ! $this->fixed[ $y ][ $x ] && $i < $total ) {
						$this->m[ $y ][ $x ] = (bool) ( ( $codewords[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) ) & 1 );
						++$i;
					}
				}
			}
		}
	}

	/**
	 * Invert the data modules a mask selects. Applying it twice restores them.
	 *
	 * @param int $mask Mask pattern.
	 * @return void
	 */
	private function apply_mask( $mask ) {
		for ( $y = 0; $y < $this->size; $y++ ) {
			for ( $x = 0; $x < $this->size; $x++ ) {
				if ( $this->fixed[ $y ][ $x ] ) {
					continue;
				}
				switch ( $mask ) {
					case 0:
						$value = ( $x + $y ) % 2;
						break;
					case 1:
						$value = $y % 2;
						break;
					case 2:
						$value = $x % 3;
						break;
					case 3:
						$value = ( $x + $y ) % 3;
						break;
					case 4:
						$value = ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2;
						break;
					case 5:
						$value = $x * $y % 2 + $x * $y % 3;
						break;
					case 6:
						$value = ( $x * $y % 2 + $x * $y % 3 ) % 2;
						break;
					default:
						$value = ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2;
				}
				if ( 0 === $value ) {
					$this->m[ $y ][ $x ] = ! $this->m[ $y ][ $x ];
				}
			}
		}
	}

	/**
	 * How hard the matrix is to read; the lowest score wins.
	 *
	 * @return int
	 */
	private function penalty() {
		$size  = $this->size;
		$score = 0;
		$dark  = 0;
		$lines = array();

		for ( $i = 0; $i < $size; $i++ ) {
			$row    = '';
			$column = '';
			for ( $j = 0; $j < $size; $j++ ) {
				$row    .= $this->m[ $i ][ $j ] ? '1' : '0';
				$column .= $this->m[ $j ][ $i ] ? '1' : '0';
			}
			$lines[] = $row;
			$lines[] = $column;
			$dark   += substr_count( $row, '1' );
		}

		foreach ( $lines as $line ) {
			preg_match_all( '/0{5,}|1{5,}/', $line, $runs );
			foreach ( $runs[0] as $run ) {
				$score += strlen( $run ) - 2;
			}
			$padded = '0000' . $line . '0000';
			$score += 40 * preg_match_all( '/(?=00001011101|10111010000)/', $padded );
		}

		for ( $y = 0; $y < $size - 1; $y++ ) {
			for ( $x = 0; $x < $size - 1; $x++ ) {
				$value = $this->m[ $y ][ $x ];
				if ( $this->m[ $y ][ $x + 1 ] === $value && $this->m[ $y + 1 ][ $x ] === $value && $this->m[ $y + 1 ][ $x + 1 ] === $value ) {
					$score += 3;
				}
			}
		}

		return $score + 10 * (int) floor( abs( $dark * 20 - $size * $size * 10 ) / ( $size * $size ) );
	}
}
