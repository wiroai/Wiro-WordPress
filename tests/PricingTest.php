<?php
/**
 * Unit tests for Wiro_AI_Pricing.
 *
 * @package WiroAI
 */

use PHPUnit\Framework\TestCase;

/**
 * Price quotes, the way Wiro AI bills a run.
 */
final class PricingTest extends TestCase {

	/**
	 * The prices of FLUX.2 Pro.
	 */
	const FLUX = '[{"inputs":{"inputImage":"QUANTITY:0"},"price":0.03,"priceExtra":0.015,"priceInput":0,"priceMethod":"per-output-megapixel"},{"inputs":{"inputImage":"QUANTITY:1"},"price":0.03,"priceExtra":0.015,"priceInput":0.015,"priceMethod":"per-output-megapixel"}]';

	/**
	 * Per-run prices pick the row whose values match the settings.
	 */
	public function test_per_run_matches_the_settings_row() {
		$model = array(
			'dynamicprice' => '[{"inputs":{"resolution":"1K"},"price":0.0336,"priceMethod":"per-run"},{"inputs":{"resolution":"2K"},"price":0.0504,"priceMethod":"per-run"}]',
		);
		$quote = Wiro_AI_Pricing::quote( $model, array( 'resolution' => '2K' ) );
		$this->assertSame( 0.0504, $quote['amount'] );
		$this->assertFalse( $quote['approximate'] );
		$this->assertSame( '$0.05', $quote['label'] );

		$quote = Wiro_AI_Pricing::quote( $model, array( 'resolution' => '1K' ) );
		$this->assertSame( '$0.034', $quote['label'] );
	}

	/**
	 * Per-output-file prices multiply by the number of outputs.
	 */
	public function test_per_output_file_counts_outputs() {
		$model = array(
			'dynamicprice' => array(
				array(
					'inputs'      => array(),
					'price'       => 0.04,
					'priceMethod' => 'per-output-file',
				),
			),
		);
		$quote = Wiro_AI_Pricing::quote( $model, array( 'samples' => 3 ) );
		$this->assertEqualsWithDelta( 0.12, $quote['amount'], 0.000001 );
		$this->assertSame( '$0.12', $quote['label'] );
		$this->assertSame( '$0.04 per output file.', $quote['note'] );
	}

	/**
	 * A row with priceInput adds it to every output file for each input image.
	 */
	public function test_per_output_file_counts_input_images() {
		$cases = array(
			array( 0.006, '{"samples":"1"}', 0.006 ),
			array( 0.006, '{"samples":"1","inputImage":["a.png"]}', 0.016 ),
			array( 0.006, '{"samples":3,"inputImage":["a.png","b.png"]}', 0.078 ),
			array( 0.025, '{"samples":"2","inputImage":["a.png"],"inputImageMask":["m.png"],"inputImageMarkup":["k.png"]}', 0.07 ),
			array( 0.025, '{"samples":"1","inputImage":["a.png"],"inputImageUrl":"https://x.test/1.png,https://x.test/2.png"}', 0.055 ),
			array( 0.025, '{"samples":"1","inputImage":[""," ","a.png"]}', 0.035 ),
			array( 0.025, '{"samples":"2","inputImage":"https://x.test/1.png"}', 0.07 ),
			array( 0.025, '{"samples":"1","inputImage":["a.png","a.png"]}', 0.045 ),
			array( 0.05, '{"n":"4","inputImage":["a.png"]}', 0.24 ),
			array( 0.025, '{"inputImageUrl":"https://x.test/a,b.png","inputImageUrlMultiple":["https://x.test/1.png"]}', 0.045 ),
		);
		foreach ( $cases as $case ) {
			list( $price, $params, $amount ) = $case;

			$model = array( 'dynamicprice' => '[{"inputs":{},"price":' . $price . ',"priceInput":0.01,"priceMethod":"per-output-file"}]' );
			$quote = Wiro_AI_Pricing::quote( $model, json_decode( $params, true ) );
			$this->assertEqualsWithDelta( $amount, $quote['amount'], 0.0000001, $params );
		}

		$model = array( 'dynamicprice' => '[{"inputs":{},"price":0.03,"priceMethod":"per-output-file"}]' );
		$quote = Wiro_AI_Pricing::quote(
			$model,
			array(
				'samples'    => '2',
				'inputImage' => array( 'a.png', 'b.png' ),
			)
		);
		$this->assertEqualsWithDelta( 0.06, $quote['amount'], 0.0000001 );
		$this->assertSame( '$0.03 per output file.', $quote['note'] );
	}

	/**
	 * The note says how much of the price the input images are.
	 */
	public function test_input_image_note() {
		$model = array( 'dynamicprice' => '[{"inputs":{},"price":0.013,"priceInput":0.01,"priceMethod":"per-output-file"}]' );
		$quote = Wiro_AI_Pricing::quote( $model, array( 'inputImage' => array( 'a.png' ) ) );
		$this->assertSame( '$0.023', $quote['label'] );
		$this->assertSame( 'This includes $0.01 for 1 input image, which adds $0.01 to every output file.', $quote['note'] );

		$quote = Wiro_AI_Pricing::quote(
			$model,
			array(
				'samples'    => 3,
				'inputImage' => array( 'a.png', 'b.png' ),
			)
		);
		$this->assertSame( '$0.099', $quote['label'] );
		$this->assertSame( '$0.033 per output file. This includes $0.06 for 2 input images. Each adds $0.01 to every output file.', $quote['note'] );

		$quote = Wiro_AI_Pricing::quote( $model, array() );
		$this->assertSame( '$0.013', $quote['label'] );
		$this->assertSame( '', $quote['note'] );

		$model['discount'] = 50;
		$quote             = Wiro_AI_Pricing::quote( $model, array( 'inputImage' => array( 'a.png' ) ) );
		$this->assertEqualsWithDelta( 0.0115, $quote['amount'], 0.0000001 );
		$this->assertSame( '50% off. This includes $0.005 for 1 input image, which adds $0.005 to every output file.', $quote['note'] );
	}

	/**
	 * The image of an edit counts in each kind of field a model takes it in.
	 */
	public function test_the_image_of_an_edit_counts() {
		$model = array( 'dynamicprice' => '[{"inputs":{},"price":0.013,"priceInput":0.01,"priceMethod":"per-output-file"}]' );
		foreach ( array( 'combinefileinput', 'fileinput', 'multifileinput' ) as $type ) {
			$items  = array(
				array(
					'id'       => 'inputImage',
					'type'     => $type,
					'required' => false,
					'default'  => '',
					'options'  => array(),
				),
			);
			$params = Wiro_AI_Models::build_run_params( $items, array( 'image_url' => 'https://cdn1.wiro.ai/placeholder.png' ) );
			$this->assertSame( '$0.023', Wiro_AI_Pricing::quote( $model, $params )['label'], $type );
		}
	}

	/**
	 * Per-character prices use the length of the text.
	 */
	public function test_per_input_character_uses_characters() {
		$model = array(
			'dynamicprice' => array(
				array(
					'inputs'      => array(),
					'price'       => 0.00004,
					'priceMethod' => 'per-input-character',
				),
			),
		);
		$quote = Wiro_AI_Pricing::quote( $model, array(), array( 'chars' => 6000 ) );
		$this->assertEqualsWithDelta( 0.24, $quote['amount'], 0.000001 );
		$this->assertSame( '$0.24', $quote['label'] );
		$this->assertStringContainsString( '6,000 characters', $quote['note'] );

		$quote = Wiro_AI_Pricing::quote( $model, array() );
		$this->assertNull( $quote['amount'] );
		$this->assertSame( '$0.00004 per prompt character', $quote['label'] );
	}

	/**
	 * Per-output-megapixel prices count 1024 x 1024 blocks.
	 */
	public function test_per_output_megapixel_counts_blocks() {
		$model = array(
			'dynamicprice' => array(
				array(
					'inputs'      => array( 'inputImage' => 'QUANTITY:0' ),
					'price'       => 0.03,
					'priceMethod' => 'per-output-megapixel',
					'priceExtra'  => 0.015,
				),
			),
		);
		$quote = Wiro_AI_Pricing::quote( $model, array(), array( 'pixels' => 1360 * 768 ) );
		$this->assertEqualsWithDelta( 0.03, $quote['amount'], 0.000001 );
		$quote = Wiro_AI_Pricing::quote( $model, array(), array( 'pixels' => 2048 * 2048 ) );
		$this->assertEqualsWithDelta( 0.075, $quote['amount'], 0.000001 );
	}

	/**
	 * FLUX.2 also counts the blocks of the input image, four at most. Until
	 * its size is known, the price is the least the run costs.
	 */
	public function test_per_output_megapixel_counts_the_input_image() {
		$model = array( 'dynamicprice' => self::FLUX );
		$image = array( 'inputImage' => array( 'https://cdn1.wiro.ai/a.png' ) );
		$cases = array(
			array( 1024 * 1024, 1200 * 800, 0.045, false, '$0.045' ),
			array( 1024 * 1024, 4000 * 3000, 0.09, false, '$0.09' ),
			array( 2048 * 1024, 1600 * 1200, 0.075, false, '$0.075' ),
			array( 1024 * 1024, 0, 0.045, true, 'from $0.045' ),
			array( 0, 4000 * 3000, 0.09, true, 'from $0.09' ),
		);
		foreach ( $cases as list( $pixels, $size, $amount, $approximate, $label ) ) {
			$context = array(
				'pixels'       => $pixels,
				'image_pixels' => $size,
			);
			$quote   = Wiro_AI_Pricing::quote( $model, $image, $context );
			$this->assertEqualsWithDelta( $amount, $quote['amount'], 0.000001, $label );
			$this->assertSame( array( $approximate, $label ), array( $quote['approximate'], $quote['label'] ) );
			$this->assertSame( $approximate ? 'The exact charge shows when the task ends.' : '', $quote['note'] );
		}
		$half = Wiro_AI_Pricing::quote(
			array_merge( $model, array( 'discount' => 50 ) ),
			$image,
			array(
				'pixels'       => 1024 * 1024,
				'image_pixels' => 4000 * 3000,
			)
		);
		$this->assertSame( array( '$0.045', '50% off.' ), array( $half['label'], $half['note'] ) );
	}

	/**
	 * Rows that count files pick the valid row with the highest count.
	 */
	public function test_quantity_rows() {
		$rows = Wiro_AI_Pricing::rows(
			array(
				array(
					'inputs'      => array( 'inputImage' => 'QUANTITY:0' ),
					'price'       => 0.03,
					'priceMethod' => 'per-run',
				),
				array(
					'inputs'      => array( 'inputImage' => 'QUANTITY:1' ),
					'price'       => 0.05,
					'priceMethod' => 'per-run',
				),
			)
		);
		$this->assertSame( 0.05, Wiro_AI_Pricing::matching_row( $rows, array( 'inputImage' => array( 'https://cdn1.wiro.ai/a.png' ) ) )['price'] );
		$this->assertSame( 0.03, Wiro_AI_Pricing::matching_row( $rows, array() )['price'] );
	}

	/**
	 * Models without price rows are billed by run time.
	 */
	public function test_run_time_estimate() {
		$quote = Wiro_AI_Pricing::quote( array( 'approximatelycost' => 0.0218 ), array() );
		$this->assertTrue( $quote['approximate'] );
		$this->assertSame( 'about $0.022', $quote['label'] );
		$quote = Wiro_AI_Pricing::quote( array(), array() );
		$this->assertSame( 'billed by run time', $quote['label'] );
	}

	/**
	 * Unit prices read in Wiro AI's words for their method.
	 */
	public function test_unit_prices_read_in_plain_words() {
		$labels = array(
			'per-input-audio-second'  => '$0.0006 per second of input audio',
			'per-input-video-second'  => '$0.0006 per second of input video',
			'per-output-video-second' => '$0.0006 per second of output video',
			'per-run-second'          => '$0.0006 per second of run time',
			'per-total-token'         => '$0.0006 per input and output token',
		);
		foreach ( $labels as $method => $label ) {
			$model = array(
				'dynamicprice' => array(
					array(
						'inputs'      => array(),
						'price'       => 0.0006,
						'priceMethod' => $method,
						'maxSeconds'  => 60,
					),
				),
			);
			$quote = Wiro_AI_Pricing::quote( $model, array() );
			$this->assertNull( $quote['amount'], $method );
			$this->assertSame( $label, $quote['label'], $method );
		}
	}

	/**
	 * Prices set when the run ends show the row's note.
	 */
	public function test_reported_price_note() {
		$model = array(
			'dynamicprice' => array(
				array(
					'inputs'      => array(),
					'price'       => 0,
					'priceMethod' => 'reported-price',
					'note'        => 'Input: $1.00 per 1M tokens.',
				),
			),
		);
		$quote = Wiro_AI_Pricing::quote( $model, array() );
		$this->assertSame( 'set when the run ends', $quote['label'] );
		$this->assertSame( 'Input: $1.00 per 1M tokens.', $quote['note'] );
	}

	/**
	 * A discount scales the price and says so.
	 */
	public function test_discount() {
		$model = array(
			'dynamicprice' => array(
				array(
					'inputs'      => array(),
					'price'       => 0.1,
					'priceMethod' => 'per-run',
				),
			),
			'discount'     => 50,
		);
		$quote = Wiro_AI_Pricing::quote( $model, array() );
		$this->assertEqualsWithDelta( 0.05, $quote['amount'], 0.000001 );
		$this->assertSame( '$0.05', $quote['label'] );
		$this->assertSame( '50% off.', $quote['note'] );

		$quote = Wiro_AI_Pricing::quote( array_merge( $model, array( 'discount' => -5 ) ), array() );
		$this->assertSame( '$0.10', $quote['label'] );
		$this->assertSame( '', $quote['note'] );
	}

	/**
	 * The discount is named beside a price per unit and beside a price that
	 * is not known before the run, but not beside a model that is free.
	 */
	public function test_discount_without_an_amount() {
		$rows = array(
			array( '[{"inputs":{},"price":0.002,"priceMethod":"per-run-second"}]', '$0.001 per second of run time', '50% off.' ),
			array( '[{"inputs":{},"price":0,"priceMethod":"reported-price","note":"Input: $1.00 per 1M tokens."}]', 'set when the run ends', '50% off. Input: $1.00 per 1M tokens.' ),
			array( '', 'billed by run time', '50% off. The exact charge shows when the task ends.' ),
			array( '[{"inputs":{},"price":0,"priceMethod":"per-run"}]', 'free', '' ),
		);
		foreach ( $rows as list( $prices, $label, $note ) ) {
			$quote = Wiro_AI_Pricing::quote(
				array(
					'dynamicprice' => $prices,
					'discount'     => '50',
				),
				array()
			);
			$this->assertSame( $label, $quote['label'] );
			$this->assertSame( $note, $quote['note'] );
		}
	}

	/**
	 * At 100% off a run is free, however the model is priced.
	 */
	public function test_full_discount_is_free() {
		$models = array(
			array( 'dynamicprice' => '[{"inputs":{},"price":0.04,"priceInput":0.01,"priceMethod":"per-output-file"}]' ),
			array( 'dynamicprice' => '[{"inputs":{},"price":0.002,"priceMethod":"per-run-second"}]' ),
			array( 'dynamicprice' => '[{"inputs":{},"price":0,"priceMethod":"reported-price"}]' ),
			array( 'approximatelycost' => 0.0024 ),
			array(),
		);
		foreach ( $models as $model ) {
			$model['discount'] = 100;
			$this->assertSame(
				array(
					'amount'      => 0.0,
					'approximate' => false,
					'label'       => 'free',
					'note'        => '100% off.',
				),
				Wiro_AI_Pricing::quote( $model, array( 'inputImage' => array( 'a.png' ) ) )
			);
			$this->assertSame( 'free (100% off)', Wiro_AI_Pricing::short_label( $model ) );
		}
	}

	/**
	 * A finished task cost what the wallet paid, not the list price. Until
	 * Wiro AI books the charge, chargedcost is null.
	 */
	public function test_charge_of_a_finished_task() {
		$cases = array(
			array( '{"totalcost":"0.100000","chargedcost":"0.050000000000"}', 0.05 ),
			array( '{"totalcost":"0.100000","chargedcost":"0"}', 0.0 ),
			array( '{"totalcost":"0.100000","chargedcost":null}', null ),
			array( '{"totalcost":"0.100000"}', 0.1 ),
			array( '{"totalcost":null}', 0.0 ),
		);
		foreach ( $cases as list( $task, $charge ) ) {
			$this->assertSame( $charge, Wiro_AI_Pricing::charge( json_decode( $task, true ) ), $task );
		}
		$this->assertSame( 0.1, Wiro_AI_Pricing::list_cost( array( 'totalcost' => '0.100000' ) ) );
	}

	/**
	 * LLM quotes estimate from token prices.
	 */
	public function test_llm_quote() {
		$quote = Wiro_AI_Pricing::llm_quote(
			array(
				'prompt'     => '0.0000003',
				'completion' => '0.0000025',
			),
			1000,
			200
		);
		$this->assertEqualsWithDelta( 0.0008, $quote['amount'], 0.0000001 );
		$this->assertSame( 'about $0.0008', $quote['label'] );
		$this->assertTrue( $quote['approximate'] );
		$this->assertSame( 'billed by tokens', Wiro_AI_Pricing::llm_quote( array(), 10, 10 )['label'] );
	}

	/**
	 * Dollar amounts read the way wiro.ai writes them.
	 */
	public function test_format_usd() {
		$this->assertSame( '$0', Wiro_AI_Pricing::format_usd( 0 ) );
		$this->assertSame( '$1.50', Wiro_AI_Pricing::format_usd( 1.5 ) );
		$this->assertSame( '$0.20', Wiro_AI_Pricing::format_usd( 0.2 ) );
		$this->assertSame( '$0.034', Wiro_AI_Pricing::format_usd( 0.0336 ) );
		$this->assertSame( '$0.005', Wiro_AI_Pricing::format_usd( 0.005 ) );
		$this->assertSame( '$0.000408', Wiro_AI_Pricing::format_usd( 0.0004082 ) );
		$this->assertSame( '$0.0000997', Wiro_AI_Pricing::format_usd( 9.97e-5 ) );
	}

	/**
	 * Short list labels.
	 */
	public function test_short_label() {
		$this->assertSame( '$0.034', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.0336,"priceMethod":"per-run"}]' ) ) );
		$this->assertSame( 'from $0.003', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{"q":"low"},"price":0.003,"priceMethod":"per-run"},{"inputs":{"q":"high"},"price":0.2,"priceMethod":"per-run"}]' ) ) );
		$this->assertSame( '$0.04 per 1K prompt characters', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.00004,"priceMethod":"per-input-character"}]' ) ) );
		$this->assertSame( 'about $0.00121', Wiro_AI_Pricing::short_label( array( 'approximatelycost' => 0.0012083 ) ) );
		$this->assertSame( '$0.00001 per input and output token', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.00001,"priceMethod":"per-total-token"}]' ) ) );
		$this->assertSame( '$0.025 per second of input video', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{"resolution":"1080p"},"price":0.025,"priceMethod":"per-input-video-second","maxSeconds":60}]' ) ) );
		$this->assertSame( '$0.0006 per second of input audio', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.0006,"priceMethod":"per-input-audio-second"}]' ) ) );
		$this->assertSame( '$0.05 per second of output video', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.05,"priceMethod":"per-output-video-second"}]' ) ) );
		$this->assertSame( '$0.04', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.04,"priceMethod":"per-output-file"}]' ) ) );
		$this->assertSame( 'set when the run ends', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0,"priceMethod":"reported-price"}]' ) ) );
		$this->assertSame( '', Wiro_AI_Pricing::short_label( array() ) );
	}

	/**
	 * A list shows the price after the discount and names the discount.
	 */
	public function test_short_label_takes_the_discount_off() {
		$cases = array(
			array( '[{"inputs":{},"price":0.05,"priceMethod":"per-run"}]', 60, '$0.02 (60% off)' ),
			array( '[{"inputs":{"q":"low"},"price":0.006,"priceMethod":"per-run"},{"inputs":{"q":"high"},"price":0.2,"priceMethod":"per-run"}]', '12.5', 'from $0.00525 (12.5% off)' ),
			array( '[{"inputs":{},"price":0.00004,"priceMethod":"per-input-character"}]', 50, '$0.02 per 1K prompt characters (50% off)' ),
			array( '[{"inputs":{},"price":0,"priceMethod":"reported-price"}]', 50, 'set when the run ends (50% off)' ),
			array( '[{"inputs":{},"price":0,"priceMethod":"per-run"}]', 50, 'free' ),
			array( '[{"inputs":{},"price":0.05,"priceMethod":"per-run"}]', 0, '$0.05' ),
		);
		foreach ( $cases as list( $prices, $discount, $label ) ) {
			$model = array(
				'dynamicprice' => $prices,
				'discount'     => $discount,
			);
			$this->assertSame( $label, Wiro_AI_Pricing::short_label( $model ) );
		}
		$estimate = array(
			'approximatelycost' => 0.0024,
			'discount'          => 50,
		);
		$this->assertSame( 'about $0.0012 (50% off)', Wiro_AI_Pricing::short_label( $estimate ) );
		$this->assertSame( '', Wiro_AI_Pricing::short_label( array( 'discount' => 50 ) ) );
		$edit = array(
			'dynamicprice' => '[{"inputs":{},"price":0.03,"priceInput":0.01,"priceMethod":"per-output-file"}]',
			'discount'     => 50,
		);
		$this->assertSame( '$0.02 (50% off)', Wiro_AI_Pricing::short_label( $edit, 1 ) );
	}

	/**
	 * Lists for a task that sends an image count it in the price.
	 */
	public function test_short_label_counts_the_image_of_a_task() {
		$model = array( 'dynamicprice' => '[{"inputs":{"q":"low"},"price":0.013,"priceInput":0.01,"priceMethod":"per-output-file"},{"inputs":{"q":"high"},"price":0.05,"priceInput":0.01,"priceMethod":"per-output-file"}]' );
		$this->assertSame( 'from $0.013', Wiro_AI_Pricing::short_label( $model ) );
		$this->assertSame( 'from $0.023', Wiro_AI_Pricing::short_label( $model, 1 ) );
		$this->assertSame( '$0.04', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.04,"priceMethod":"per-output-file"}]' ), 1 ) );
		$this->assertSame( '$0.03', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => self::FLUX ) ) );
		$this->assertSame( 'from $0.045', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => self::FLUX ), 1 ) );

		// The size of the output is not known either, when the task sends an image and no size.
		$output = array( 'dynamicprice' => '[{"inputs":{},"price":0.02,"priceExtra":0.02,"priceMethod":"per-output-megapixel"}]' );
		$this->assertSame( '$0.02', Wiro_AI_Pricing::short_label( $output ) );
		$this->assertSame( 'from $0.02', Wiro_AI_Pricing::short_label( $output, 1 ) );
		$this->assertSame( '$0.02', Wiro_AI_Pricing::short_label( array( 'dynamicprice' => '[{"inputs":{},"price":0.02,"priceMethod":"per-output-megapixel"}]' ), 1 ) );
	}

	/**
	 * Only the rows a task can be billed with count: those that ask for more
	 * images than it sends do not, nor those for runs without one.
	 */
	public function test_short_label_uses_the_rows_of_the_task() {
		$model = array( 'dynamicprice' => '[{"inputs":{"samples":"1"},"price":0.03,"priceMethod":"per-run"},{"inputs":{"samples":"2"},"price":0.06,"priceMethod":"per-run"},{"inputs":{"inputImage":"QUANTITY:1","samples":"1"},"price":0.05,"priceMethod":"per-run"},{"inputs":{"inputImage":"QUANTITY:1","samples":"2"},"price":0.1,"priceMethod":"per-run"},{"inputs":{"inputImage":"QUANTITY:2"},"price":0.01,"priceMethod":"per-run"}]' );
		$this->assertSame( 'from $0.03', Wiro_AI_Pricing::short_label( $model ) );
		$this->assertSame( 'from $0.05', Wiro_AI_Pricing::short_label( $model, 1 ) );
		$only = array( 'dynamicprice' => '[{"inputs":{"inputImage":"QUANTITY:1"},"price":0.05,"priceMethod":"per-run"}]' );
		$this->assertSame( '$0.05', Wiro_AI_Pricing::short_label( $only ) );
	}
}
