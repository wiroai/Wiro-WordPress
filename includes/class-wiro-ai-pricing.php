<?php
/**
 * Price shown before a run.
 *
 * Plain PHP with no WordPress calls, so the unit tests can load it on its own.
 * It follows the way Wiro AI bills a run: the first price row whose values all
 * match the run's settings (or, when rows count files, the valid row with the
 * highest count), then the row's priceMethod: per-run, per-output-file (plus
 * what each input image adds to every output file), per-input-character,
 * per-output-megapixel (started 1024 x 1024 blocks of the output, plus those
 * of each input image where the row prices them), and so on.
 * A price is followed by Wiro AI's own words for its method ("per second of
 * input audio"), never by the method's id. A model without price rows is
 * billed for its run time. The model's discount comes off every price; at 100%
 * a run is free.
 *
 * @package WiroAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a model's price rows and a run's settings into a short price line.
 */
final class Wiro_AI_Pricing {

	/**
	 * Pixels in one billing block of per-output-megapixel models.
	 */
	const PIXEL_BLOCK = 1048576;

	/**
	 * Most blocks one input image counts for.
	 */
	const IMAGE_BLOCKS = 4;

	/**
	 * Price rows from a Tool/List or Tool/Detail record.
	 *
	 * @param mixed $dynamicprice The "dynamicprice" field: a JSON string or a list.
	 * @return array[]
	 */
	public static function rows( $dynamicprice ) {
		if ( is_string( $dynamicprice ) ) {
			$dynamicprice = json_decode( $dynamicprice, true );
		}
		if ( ! is_array( $dynamicprice ) ) {
			return array();
		}
		$rows = array();
		foreach ( $dynamicprice as $row ) {
			if ( is_array( $row ) && isset( $row['priceMethod'] ) ) {
				$row['inputs'] = isset( $row['inputs'] ) && is_array( $row['inputs'] ) ? $row['inputs'] : array();
				$rows[]        = $row;
			}
		}
		return $rows;
	}

	/**
	 * The row Wiro AI bills these settings with.
	 *
	 * @param array[] $rows   Price rows.
	 * @param array   $params Run parameters.
	 * @return array|null
	 */
	public static function matching_row( array $rows, array $params ) {
		$counts = false;
		foreach ( $rows as $row ) {
			foreach ( $row['inputs'] as $expected ) {
				if ( null !== self::quantity( $expected ) ) {
					$counts = true;
				}
			}
		}

		if ( ! $counts ) {
			foreach ( $rows as $row ) {
				$all = true;
				foreach ( $row['inputs'] as $key => $expected ) {
					if ( ! self::same_value( $expected, isset( $params[ $key ] ) ? $params[ $key ] : null ) ) {
						$all = false;
						break;
					}
				}
				if ( $all ) {
					return $row;
				}
			}
			return null;
		}

		$best       = null;
		$best_score = -1;
		foreach ( $rows as $row ) {
			$score = self::files_of( $row );
			$valid = true;
			foreach ( $row['inputs'] as $key => $expected ) {
				$quantity = self::quantity( $expected );
				$actual   = isset( $params[ $key ] ) ? $params[ $key ] : null;
				if ( null === $quantity ? ! self::same_value( $expected, $actual ) : $quantity > self::count_of( $actual ) ) {
					$valid = false;
					break;
				}
			}
			if ( $valid && $score > $best_score ) {
				$best       = $row;
				$best_score = $score;
			}
		}
		return $best;
	}

	/**
	 * Price quote for one run.
	 *
	 * @param array $model   Model record with "dynamicprice", and optionally
	 *                       "approximatelycost" and "discount" (percent).
	 * @param array $params  Run parameters.
	 * @param array $context Optional "chars" (prompt characters), "pixels"
	 *                       (output width times height) and "image_pixels"
	 *                       (the same of the input image).
	 * @return array{amount: float|null, approximate: bool, label: string, note: string}
	 */
	public static function quote( array $model, array $params, array $context = array() ) {
		$discount = self::discount_of( $model );
		$off      = sprintf( self::t( 'discount' ), self::number( $discount ) );
		if ( $discount >= 100 ) {
			return self::result( 0.0, false, self::t( 'free' ), $off );
		}

		$scale = 1 - $discount / 100;
		$row   = self::matching_row( self::rows( isset( $model['dynamicprice'] ) ? $model['dynamicprice'] : null ), $params );
		$quote = null === $row ? self::run_time_quote( $model, $scale ) : self::row_quote( $row, $params, $context, $scale );

		if ( $discount > 0 && ( null === $quote['amount'] || $quote['amount'] > 0 ) ) {
			$quote['note'] = trim( $off . ' ' . $quote['note'] );
		}
		return $quote;
	}

	/**
	 * What Wiro AI charged for a finished task.
	 *
	 * The charge is booked a moment after the task ends, and "chargedcost" is
	 * null until then. "totalcost" is the list price, before the discount.
	 *
	 * @param array $task Finished task from Task/Detail.
	 * @return float|null US dollars, or null while the charge is not booked.
	 */
	public static function charge( array $task ) {
		if ( array_key_exists( 'chargedcost', $task ) && null === $task['chargedcost'] ) {
			return null;
		}
		return isset( $task['chargedcost'] ) && is_numeric( $task['chargedcost'] ) ? (float) $task['chargedcost'] : self::list_cost( $task );
	}

	/**
	 * The list price of a finished task, before the discount.
	 *
	 * @param array $task Finished task from Task/Detail.
	 * @return float US dollars.
	 */
	public static function list_cost( array $task ) {
		return isset( $task['totalcost'] ) && is_numeric( $task['totalcost'] ) ? (float) $task['totalcost'] : 0.0;
	}

	/**
	 * Price quote for a request to the LLM gateway.
	 *
	 * @param array $pricing       The model's "pricing" (USD per token for "prompt" and "completion").
	 * @param int   $input_tokens  Estimated input tokens.
	 * @param int   $output_tokens Estimated output tokens.
	 * @return array{amount: float|null, approximate: bool, label: string, note: string}
	 */
	public static function llm_quote( array $pricing, $input_tokens, $output_tokens ) {
		$in  = isset( $pricing['prompt'] ) && is_numeric( $pricing['prompt'] ) ? (float) $pricing['prompt'] : 0.0;
		$out = isset( $pricing['completion'] ) && is_numeric( $pricing['completion'] ) ? (float) $pricing['completion'] : 0.0;
		if ( $in <= 0 && $out <= 0 ) {
			return array(
				'amount'      => null,
				'approximate' => true,
				'label'       => self::t( 'by_tokens' ),
				'note'        => self::t( 'answer_note' ),
			);
		}
		$amount = $in * max( 0, (int) $input_tokens ) + $out * max( 0, (int) $output_tokens );
		return array(
			'amount'      => $amount,
			'approximate' => true,
			'label'       => sprintf( self::t( 'about' ), self::format_usd( $amount ) ),
			'note'        => sprintf( self::t( 'token_rates' ), self::format_usd( $in * 1000000 ), self::format_usd( $out * 1000000 ) ),
		);
	}

	/**
	 * Short price for a model list, such as "$0.034", "about $0.022" or, with
	 * a discount, "$0.017 (50% off)".
	 *
	 * @param array $model  Tool/List record.
	 * @param int   $images Input images every request of the list's task sends.
	 * @return string Empty when nothing useful is known.
	 */
	public static function short_label( array $model, $images = 0 ) {
		$discount = self::discount_of( $model );
		$free     = self::t( 'free' );
		$price    = $discount < 100 ? self::list_price( $model, $images, 1 - $discount / 100 ) : $free;
		if ( $discount <= 0 || '' === $price || ( $discount < 100 && $free === $price ) ) {
			return $price;
		}
		return sprintf( self::t( 'price_off' ), $price, self::number( $discount ) );
	}

	/**
	 * Price of a model list entry, without the word about its discount.
	 *
	 * @param array $model  Tool/List record.
	 * @param int   $images Input images every request of the list's task sends.
	 * @param float $scale  Discount factor.
	 * @return string Empty when nothing useful is known.
	 */
	private static function list_price( array $model, $images, $scale ) {
		$rows = self::rows_for( self::rows( isset( $model['dynamicprice'] ) ? $model['dynamicprice'] : null ), $images );
		if ( ! $rows ) {
			$estimate = isset( $model['approximatelycost'] ) && is_numeric( $model['approximatelycost'] ) ? (float) $model['approximatelycost'] * $scale : 0.0;
			return $estimate > 0 ? sprintf( self::t( 'about' ), self::format_usd( $estimate ) ) : '';
		}
		$prices = array();
		$method = (string) $rows[0]['priceMethod'];
		$open   = false;
		foreach ( $rows as $row ) {
			$added = $images * self::image_price( $row );
			// The sizes that count are not known in a list: neither the input image's, nor the output's of a task that sends one.
			$open = $open || ( 'per-output-megapixel' === $method && ( $added > 0 || ( $images > 0 && self::block_price( $row ) > 0 ) ) );
			if ( isset( $row['price'] ) && is_numeric( $row['price'] ) ) {
				$prices[] = ( (float) $row['price'] + $added ) * $scale;
			}
		}
		$low  = $prices ? min( $prices ) : 0.0;
		$high = $prices ? max( $prices ) : 0.0;
		switch ( $method ) {
			case 'per-run':
			case 'per-output-file':
			case 'per-output-megapixel':
				if ( $low <= 0 && $high <= 0 ) {
					return self::t( 'free' );
				}
				return $low < $high || $open ? sprintf( self::t( 'from' ), self::format_usd( $low ) ) : self::format_usd( $low );
			case 'per-input-character':
				return sprintf( self::t( 'per_1k_chars' ), self::format_usd( $low * 1000 ) );
			case 'per-run-second':
				return sprintf( self::t( 'per_run_second' ), self::format_usd( $low ) );
			case 'per-total-token':
				return sprintf( self::t( 'per_token' ), self::format_usd( $low ) );
			case 'per-input-audio-second':
				return sprintf( self::t( 'per_input_audio_second' ), self::format_usd( $low ) );
			case 'per-input-video-second':
				return sprintf( self::t( 'per_input_video_second' ), self::format_usd( $low ) );
			case 'per-output-video-second':
				return sprintf( self::t( 'per_output_video_second' ), self::format_usd( $low ) );
			default:
				return $low > 0 ? sprintf( self::t( 'about' ), self::format_usd( $low ) ) : self::t( 'set_when_ends' );
		}
	}

	/**
	 * Dollar amount as wiro.ai writes it: $0.20, $0.034, $0.00012.
	 *
	 * @param float $amount Amount in US dollars.
	 * @return string
	 */
	public static function format_usd( $amount ) {
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return '$0';
		}
		if ( $amount >= 1 ) {
			return '$' . number_format( $amount, 2, '.', ',' );
		}
		if ( $amount >= 0.01 ) {
			return '$' . self::trim_zeros( number_format( $amount, 3, '.', '' ) );
		}
		return '$' . self::trim_zeros( rtrim( rtrim( sprintf( '%.8F', (float) sprintf( '%.3G', $amount ) ), '0' ), '.' ) );
	}

	/**
	 * Text for a price phrase: translated inside WordPress, English in the unit tests.
	 *
	 * @param string $key Phrase key.
	 * @return string
	 */
	private static function t( $key ) {
		$english = array(
			'free'                    => 'free',
			'about'                   => 'about %s',
			'from'                    => 'from %s',
			'per_character'           => '%s per prompt character',
			'chars_at'                => '%1$s characters at %2$s each.',
			'per_output'              => '%s per output file.',
			'input_image'             => 'This includes %1$s for 1 input image, which adds %2$s to every output file.',
			'input_images'            => 'This includes %1$s for %2$d input images. Each adds %3$s to every output file.',
			'per_input_audio_second'  => '%s per second of input audio',
			'per_input_video_second'  => '%s per second of input video',
			'per_output_video_second' => '%s per second of output video',
			'per_run_second'          => '%s per second of run time',
			'per_token'               => '%s per input and output token',
			'by_tokens'               => 'billed by tokens',
			'by_run_time'             => 'billed by run time',
			'set_when_ends'           => 'set when the run ends',
			'task_note'               => 'The exact charge shows when the task ends.',
			'answer_note'             => 'The exact charge shows when the answer arrives.',
			'run_time_note'           => 'Billed by run time; past runs averaged this.',
			'token_rates'             => '%1$s per 1M input tokens, %2$s per 1M output tokens.',
			'discount'                => '%s%% off.',
			'price_off'               => '%1$s (%2$s%% off)',
			'per_1k_chars'            => '%s per 1K prompt characters',
		);
		if ( ! function_exists( '__' ) ) {
			return isset( $english[ $key ] ) ? $english[ $key ] : $key;
		}
		switch ( $key ) {
			case 'free':
				return __( 'free', 'wiro-ai' );
			case 'about':
				/* translators: %s: price such as $0.03. */
				return __( 'about %s', 'wiro-ai' );
			case 'from':
				/* translators: %s: price such as $0.03. */
				return __( 'from %s', 'wiro-ai' );
			case 'per_character':
				/* translators: %s: price such as $0.00004. */
				return __( '%s per prompt character', 'wiro-ai' );
			case 'chars_at':
				/* translators: 1: number of characters, 2: price per character. */
				return __( '%1$s characters at %2$s each.', 'wiro-ai' );
			case 'per_output':
				/* translators: %s: price such as $0.03. */
				return __( '%s per output file.', 'wiro-ai' );
			case 'input_image':
				/* translators: 1: part of the price such as $0.01, 2: price of one input image on one output file. */
				return __( 'This includes %1$s for 1 input image, which adds %2$s to every output file.', 'wiro-ai' );
			case 'input_images':
				/* translators: 1: part of the price such as $0.06, 2: number of input images, 3: price of one input image on one output file. */
				return __( 'This includes %1$s for %2$d input images. Each adds %3$s to every output file.', 'wiro-ai' );
			case 'per_input_audio_second':
				/* translators: %s: price such as $0.01. */
				return __( '%s per second of input audio', 'wiro-ai' );
			case 'per_input_video_second':
				/* translators: %s: price such as $0.01. */
				return __( '%s per second of input video', 'wiro-ai' );
			case 'per_output_video_second':
				/* translators: %s: price such as $0.01. */
				return __( '%s per second of output video', 'wiro-ai' );
			case 'per_run_second':
				/* translators: %s: price such as $0.001. */
				return __( '%s per second of run time', 'wiro-ai' );
			case 'per_token':
				/* translators: %s: price such as $0.00001. */
				return __( '%s per input and output token', 'wiro-ai' );
			case 'by_tokens':
				return __( 'billed by tokens', 'wiro-ai' );
			case 'by_run_time':
				return __( 'billed by run time', 'wiro-ai' );
			case 'set_when_ends':
				return __( 'set when the run ends', 'wiro-ai' );
			case 'task_note':
				return __( 'The exact charge shows when the task ends.', 'wiro-ai' );
			case 'answer_note':
				return __( 'The exact charge shows when the answer arrives.', 'wiro-ai' );
			case 'run_time_note':
				return __( 'Billed by run time; past runs averaged this.', 'wiro-ai' );
			case 'token_rates':
				/* translators: 1: price per million input tokens, 2: price per million output tokens. */
				return __( '%1$s per 1M input tokens, %2$s per 1M output tokens.', 'wiro-ai' );
			case 'discount':
				/* translators: %s: discount percent, such as 50. */
				return __( '%s%% off.', 'wiro-ai' );
			case 'price_off':
				/* translators: 1: price such as $0.03, 2: discount percent, such as 50. */
				return __( '%1$s (%2$s%% off)', 'wiro-ai' );
			case 'per_1k_chars':
				/* translators: %s: price such as $0.04. */
				return __( '%s per 1K prompt characters', 'wiro-ai' );
		}
		return isset( $english[ $key ] ) ? $english[ $key ] : $key;
	}

	/**
	 * Quote for one matched row.
	 *
	 * @param array $row     Price row.
	 * @param array $params  Run parameters.
	 * @param array $context Characters and pixels.
	 * @param float $scale   Discount factor.
	 * @return array
	 */
	private static function row_quote( array $row, array $params, array $context, $scale ) {
		$price = ( isset( $row['price'] ) && is_numeric( $row['price'] ) ? (float) $row['price'] : 0.0 ) * $scale;
		$note  = isset( $row['note'] ) && is_string( $row['note'] ) ? trim( preg_replace( '/\s+/', ' ', $row['note'] ) ) : '';

		switch ( (string) $row['priceMethod'] ) {
			case 'per-run':
				return self::result( $price, false, $price > 0 ? self::format_usd( $price ) : self::t( 'free' ), $note );
			case 'per-output-file':
				$count  = self::output_count( $params );
				$images = self::image_count( $params );
				$added  = self::image_price( $row ) * $scale;
				$price += $images * $added;
				$amount = $price * $count;
				$sub    = $count > 1 ? sprintf( self::t( 'per_output' ), self::format_usd( $price ) ) : '';
				if ( 1 === $images && $added > 0 ) {
					$sub .= ' ' . sprintf( self::t( 'input_image' ), self::format_usd( $added * $count ), self::format_usd( $added ) );
				} elseif ( $images > 1 && $added > 0 ) {
					$sub .= ' ' . sprintf( self::t( 'input_images' ), self::format_usd( $added * $images * $count ), $images, self::format_usd( $added ) );
				}
				return self::result( $amount, false, $amount > 0 ? self::format_usd( $amount ) : self::t( 'free' ), $note . ' ' . trim( $sub ) );
			case 'per-input-character':
				$chars = isset( $context['chars'] ) ? max( 0, (int) $context['chars'] ) : 0;
				if ( 0 === $chars ) {
					return self::result( null, true, sprintf( self::t( 'per_character' ), self::format_usd( $price ) ), $note );
				}
				return self::result( $price * $chars, false, self::format_usd( $price * $chars ), trim( sprintf( self::t( 'chars_at' ), number_format( $chars ), self::format_usd( $price ) ) . ' ' . $note ) );
			case 'per-output-megapixel':
				$pixels = isset( $context['pixels'] ) ? max( 0, (int) $context['pixels'] ) : 0;
				$extra  = self::block_price( $row ) * $scale;
				$added  = self::image_count( $params ) * self::image_price( $row ) * $scale;
				$size   = isset( $context['image_pixels'] ) ? max( 0, (int) $context['image_pixels'] ) : 0;
				$amount = $price + ( self::blocks( $pixels ) - 1 ) * $extra + min( self::IMAGE_BLOCKS, self::blocks( $size ) ) * $added;
				if ( 0 === $pixels || ( $added > 0 && 0 === $size ) ) {
					// A size that is not known counts as one block: the least the run costs.
					return self::result( $amount, true, sprintf( self::t( 'from' ), self::format_usd( $amount ) ), '' !== $note ? $note : self::t( 'task_note' ) );
				}
				return self::result( $amount, false, self::format_usd( $amount ), $note );
			case 'per-input-audio-second':
				return self::result( null, true, sprintf( self::t( 'per_input_audio_second' ), self::format_usd( $price ) ), $note );
			case 'per-input-video-second':
				return self::result( null, true, sprintf( self::t( 'per_input_video_second' ), self::format_usd( $price ) ), $note );
			case 'per-output-video-second':
				return self::result( null, true, sprintf( self::t( 'per_output_video_second' ), self::format_usd( $price ) ), $note );
			case 'per-run-second':
				return self::result( null, true, sprintf( self::t( 'per_run_second' ), self::format_usd( $price ) ), $note );
			case 'per-total-token':
				return self::result( null, true, sprintf( self::t( 'per_token' ), self::format_usd( $price ) ), '' !== $note ? $note : self::t( 'task_note' ) );
			case 'reported-price':
				return $price > 0
					? self::result( $price, true, sprintf( self::t( 'about' ), self::format_usd( $price ) ), '' !== $note ? $note : self::t( 'task_note' ) )
					: self::result( null, true, self::t( 'set_when_ends' ), '' !== $note ? $note : self::t( 'task_note' ) );
			default:
				return self::result( null, true, self::t( 'by_run_time' ), $note );
		}
	}

	/**
	 * Quote for a model billed by its run time.
	 *
	 * @param array $model Model record.
	 * @param float $scale Discount factor.
	 * @return array
	 */
	private static function run_time_quote( array $model, $scale ) {
		$estimate = isset( $model['approximatelycost'] ) && is_numeric( $model['approximatelycost'] ) ? (float) $model['approximatelycost'] * $scale : 0.0;
		if ( $estimate > 0 ) {
			return self::result( $estimate, true, sprintf( self::t( 'about' ), self::format_usd( $estimate ) ), self::t( 'run_time_note' ) );
		}
		return self::result( null, true, self::t( 'by_run_time' ), self::t( 'task_note' ) );
	}

	/**
	 * Quote array.
	 *
	 * @param float|null $amount      Amount, when known.
	 * @param bool       $approximate Whether the amount is an estimate.
	 * @param string     $label       Short label.
	 * @param string     $note        Longer note.
	 * @return array
	 */
	private static function result( $amount, $approximate, $label, $note ) {
		return array(
			'amount'      => null === $amount ? null : (float) $amount,
			'approximate' => (bool) $approximate,
			'label'       => (string) $label,
			'note'        => trim( (string) $note ),
		);
	}

	/**
	 * A model's discount.
	 *
	 * @param array $model Model record.
	 * @return float Percent, from 0 to 100.
	 */
	private static function discount_of( array $model ) {
		$percent = isset( $model['discount'] ) && is_numeric( $model['discount'] ) ? (float) $model['discount'] : 0.0;
		return max( 0.0, min( 100.0, $percent ) );
	}

	/**
	 * Number of outputs a run asks for.
	 *
	 * @param array $params Run parameters.
	 * @return int
	 */
	private static function output_count( array $params ) {
		foreach ( array( 'samples', 'n', 'numberOfImages', 'numImages', 'numOutputs', 'numberOfOutputs', 'count', 'batchSize' ) as $key ) {
			if ( isset( $params[ $key ] ) && is_numeric( $params[ $key ] ) && (int) $params[ $key ] > 0 ) {
				return (int) $params[ $key ];
			}
		}
		return 1;
	}

	/**
	 * Number of input images a run sends: the entries of the four image
	 * fields. A mask or a markup is not one. Outside a list, one address is one
	 * image and several addresses with commas between them are that many.
	 *
	 * @param array $params Run parameters.
	 * @return int
	 */
	private static function image_count( array $params ) {
		$count = 0;
		foreach ( array( 'inputImage', 'inputImageUrl', 'inputImageMultiple', 'inputImageUrlMultiple' ) as $key ) {
			$value = isset( $params[ $key ] ) ? $params[ $key ] : '';
			$list  = is_array( $value ) ? $value : explode( ',', (string) $value );
			$list  = array_filter( array_map( 'trim', array_map( 'strval', $list ) ), 'strlen' );
			if ( is_array( $value ) || count( preg_grep( '#^https?://#i', $list ) ) === count( $list ) ) {
				$count += count( $list );
			} else {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * What an input image adds to a price row: to every output file
	 * (per-output-file), or for each of its own blocks (per-output-megapixel,
	 * on a row for runs with input images).
	 *
	 * @param array $row Price row.
	 * @return float
	 */
	private static function image_price( array $row ) {
		$counted = 'per-output-file' === $row['priceMethod'] || ( 'per-output-megapixel' === $row['priceMethod'] && self::files_of( $row ) > 0 );
		return $counted && isset( $row['priceInput'] ) && is_numeric( $row['priceInput'] ) ? max( 0.0, (float) $row['priceInput'] ) : 0.0;
	}

	/**
	 * What each started block of the output after the first one adds to a
	 * per-output-megapixel row.
	 *
	 * @param array $row Price row.
	 * @return float
	 */
	private static function block_price( array $row ) {
		return isset( $row['priceExtra'] ) && is_numeric( $row['priceExtra'] ) ? max( 0.0, (float) $row['priceExtra'] ) : 0.0;
	}

	/**
	 * Started blocks of an image, at least one.
	 *
	 * @param int $pixels Width times height.
	 * @return int
	 */
	private static function blocks( $pixels ) {
		return max( 1, (int) ceil( $pixels / self::PIXEL_BLOCK ) );
	}

	/**
	 * How many files a price row asks for: the sum of its "QUANTITY:n" values.
	 *
	 * @param array $row Price row.
	 * @return int
	 */
	private static function files_of( array $row ) {
		return (int) array_sum( array_map( array( __CLASS__, 'quantity' ), $row['inputs'] ) );
	}

	/**
	 * The rows that can price a run with a number of input images. Rows that
	 * ask for as many as it sends go before the rows that ask for fewer, as in
	 * matching_row().
	 *
	 * @param array[] $rows   Price rows.
	 * @param int     $images Input images of the run.
	 * @return array[] Every row when none fits.
	 */
	private static function rows_for( array $rows, $images ) {
		$fit = array();
		foreach ( $rows as $row ) {
			$files = self::files_of( $row );
			if ( $files <= $images ) {
				$fit[ $files ][] = $row;
			}
		}
		return $fit ? $fit[ max( array_keys( $fit ) ) ] : $rows;
	}

	/**
	 * The n of a "QUANTITY:n" price input, or null.
	 *
	 * @param mixed $value Price input value.
	 * @return int|null
	 */
	private static function quantity( $value ) {
		if ( is_string( $value ) && preg_match( '/^QUANTITY:(\d+)$/', $value, $match ) ) {
			return (int) $match[1];
		}
		return null;
	}

	/**
	 * How many items a parameter value sends.
	 *
	 * @param mixed $value Parameter value.
	 * @return int
	 */
	private static function count_of( $value ) {
		if ( null === $value || '' === $value ) {
			return 0;
		}
		if ( is_array( $value ) ) {
			return count(
				array_filter(
					$value,
					static function ( $item ) {
						return null !== $item && '' !== $item;
					}
				)
			);
		}
		return 1;
	}

	/**
	 * Loose comparison, as Wiro AI matches rows: 5 matches "5".
	 *
	 * @param mixed $expected Row value.
	 * @param mixed $actual   Run value.
	 * @return bool
	 */
	private static function same_value( $expected, $actual ) {
		if ( null === $actual ) {
			return false;
		}
		if ( is_int( $expected ) || is_float( $expected ) ) {
			return is_numeric( $actual ) && (float) $actual === (float) $expected;
		}
		return (string) $actual === (string) $expected;
	}

	/**
	 * "2.50" becomes "2.50", "0.200" becomes "0.20", "0.0340" becomes "0.034".
	 *
	 * @param string $value Number as text.
	 * @return string
	 */
	private static function trim_zeros( $value ) {
		if ( false === strpos( $value, '.' ) ) {
			return $value;
		}
		$trimmed = rtrim( rtrim( $value, '0' ), '.' );
		return preg_match( '/\.\d$/', $trimmed ) ? $trimmed . '0' : $trimmed;
	}

	/**
	 * A number without trailing zeros.
	 *
	 * @param float $value Number.
	 * @return string
	 */
	private static function number( $value ) {
		return rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' );
	}
}
