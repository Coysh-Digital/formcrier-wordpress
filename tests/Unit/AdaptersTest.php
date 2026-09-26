<?php

namespace Formcrier\WP\Tests\Unit;

use Formcrier\WP\Adapters\ContactForm7;
use Formcrier\WP\Adapters\Elementor;
use Formcrier\WP\Adapters\FluentForms;
use PHPUnit\Framework\TestCase;

final class AdaptersTest extends TestCase {

	public function test_it_reads_contact_form_7_labels(): void {
		$template = <<<'CF7'
<label> Your name
    [text* your-name autocomplete:name] </label>

<label for="email">Your email *</label>
[email* your-email]

<label>[checkbox services "Boilers" "Radiators"]</label>

[textarea your-message]
[submit "Send"]
CF7;

		$this->assertSame(
			array(
				'your-name'  => 'Your name',
				'your-email' => 'Your email',
			),
			ContactForm7::labels( $template )
		);
	}

	public function test_it_flattens_fluent_forms_fields(): void {
		$json = (string) json_encode(
			array(
				'fields' => array(
					array(
						'element'    => 'input_name',
						'attributes' => array( 'name' => 'names' ),
						'settings'   => array( 'label' => '' ),
					),
					array(
						'element' => 'container',
						'columns' => array(
							array(
								'fields' => array(
									array(
										'element'    => 'input_email',
										'attributes' => array( 'name' => 'email' ),
										'settings'   => array( 'label' => 'Email' ),
									),
								),
							),
						),
					),
					array(
						'element'    => 'recaptcha',
						'attributes' => array( 'name' => 'g-recaptcha-response' ),
						'settings'   => array( 'label' => '' ),
					),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'key'     => 'names',
					'label'   => 'Name',
					'element' => 'input_name',
				),
				array(
					'key'     => 'email',
					'label'   => 'Email',
					'element' => 'input_email',
				),
			),
			FluentForms::fields( $json )
		);
	}

	public function test_it_finds_elementor_form_widgets(): void {
		$json = (string) json_encode(
			array(
				array(
					'id'       => 'sec1',
					'elements' => array(
						array(
							'id'         => 'a1b2c3',
							'widgetType' => 'form',
							'settings'   => array(
								'form_name'   => 'Quote',
								'form_fields' => array(
									array(
										'custom_id'   => 'name',
										'field_label' => 'Name',
										'field_type'  => 'text',
									),
									array(
										'custom_id'  => 'hp',
										'field_type' => 'honeypot',
									),
								),
							),
						),
					),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'ref'    => 'el-a1b2c3',
					'name'   => 'Quote',
					'fields' => array(
						array(
							'key'   => 'form_fields[name]',
							'label' => 'Name',
							'type'  => 'text',
						),
					),
				),
			),
			Elementor::widgets( $json )
		);
	}
}
