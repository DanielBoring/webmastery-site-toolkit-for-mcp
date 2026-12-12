<?php

declare(strict_types=1);

namespace WP\MCP\Core {
	final class McpAdapter {
		public const VERSION = WSTM_TEST_ADAPTER_VERSION;
	}
}

namespace {
	// Model only the two preparation boundaries. The real adapter runs in transport QA.
	class Wstm_Legacy_Preparation {
		public int $preparations = 0;
		public ?WP_Error $rejection = null;

		public function get_input_schema(): array {
			return array( 'type' => 'string' );
		}

		public function normalize_input( $input = null ) {
			return $input ?? ' default ';
		}

		public function validate_input( $input = null ) {
			if ( is_string( $input ) ) {
				return true;
			}
			$this->rejection = new WP_Error( 'ability_invalid_input', 'Private core diagnostic' );
			return $this->rejection;
		}
	}

	class Wstm_Native_Preparation extends Wstm_Legacy_Preparation {
		public function prepare_input( $input = null ) {
			++$this->preparations;
			$input = $this->normalize_input( $input );
			$valid = $this->validate_input( $input );
			return is_wp_error( $valid ) ? $valid : trim( $input );
		}
	}
}
