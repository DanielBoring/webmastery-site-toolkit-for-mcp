<?php

defined( 'ABSPATH' ) || exit;

/**
 * Registration metadata and input shapes. Callers always supply their own permissions.
 */
final class Webmastery_MCP_Tool {
	private const MCP = [ 'public' => true, 'type' => 'tool' ];

	public const READ                   = [
		'annotations' => [ 'readonly' => true, 'destructive' => false, 'idempotent' => true ],
		'mcp'         => self::MCP,
	];
	public const VOLATILE_READ          = [
		'annotations' => [ 'readonly' => true, 'destructive' => false, 'idempotent' => false ],
		'mcp'         => self::MCP,
	];
	public const WRITE                  = [
		'annotations' => [ 'readonly' => false, 'destructive' => false, 'idempotent' => false ],
		'mcp'         => self::MCP,
	];
	public const IDEMPOTENT_WRITE       = [
		'annotations' => [ 'readonly' => false, 'destructive' => false, 'idempotent' => true ],
		'mcp'         => self::MCP,
	];
	public const DESTRUCTIVE            = [
		'annotations' => [ 'readonly' => false, 'destructive' => true, 'idempotent' => false ],
		'mcp'         => self::MCP,
	];
	public const IDEMPOTENT_DESTRUCTIVE = [
		'annotations' => [ 'readonly' => false, 'destructive' => true, 'idempotent' => true ],
		'mcp'         => self::MCP,
	];

	/**
	 * Build an ability registration definition for this plugin's category.
	 *
	 * @param string                    $label       Human-readable label.
	 * @param string                    $description Ability description.
	 * @param callable                  $execute     Execute callback.
	 * @param callable                  $permission  Permission callback.
	 * @param array<string, mixed>      $meta        Tool metadata constant.
	 * @param array<string, mixed>|null $input       Optional input schema.
	 * @return array<string, mixed>
	 */
	public static function def( string $label, string $description, callable $execute, callable $permission, array $meta = self::READ, ?array $input = null ): array {
		$args = [
			'label'       => $label,
			'description' => $description,
			'category'    => 'webmastery-site-toolkit-for-mcp',
		];
		if ( null !== $input ) {
			$args['input_schema'] = $input;
		}
		return $args + [
			'execute_callback'    => $execute,
			'permission_callback' => $permission,
			'meta'                => $meta,
		];
	}

	/**
	 * Build an object schema with explicit required fields.
	 *
	 * @param array<string, mixed> $properties Property schemas.
	 * @param array<int, string>   $required   Required field names.
	 * @return array<string, mixed>
	 */
	public static function input( array $properties, array $required ): array {
		return [ 'type' => 'object', 'properties' => $properties, 'required' => $required ];
	}

	/**
	 * Build an object schema whose root defaults to an empty object.
	 *
	 * @param array<string, mixed> $properties Property schemas.
	 * @return array<string, mixed>
	 */
	public static function optional_input( array $properties ): array {
		return [ 'type' => 'object', 'default' => [], 'properties' => $properties ];
	}

	/**
	 * Build an object schema requiring a single integer identifier.
	 *
	 * @param string $key         Property name.
	 * @param string $description Property description.
	 * @return array<string, mixed>
	 */
	public static function id_input( string $key, string $description ): array {
		return self::input( [ $key => [ 'type' => 'integer', 'description' => $description ] ], [ $key ] );
	}

	/**
	 * Build shared per_page and page property schemas.
	 *
	 * @param int $default_per_page Default page size.
	 * @param int $max_per_page     Maximum page size.
	 * @return array<string, array<string, mixed>>
	 */
	public static function pagination( int $default_per_page = 20, int $max_per_page = 100 ): array {
		return [
			'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => $max_per_page, 'default' => $default_per_page ],
			'page'     => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1 ],
		];
	}

	/**
	 * Build a strict confirm:true schema property.
	 *
	 * @param string $description Property description.
	 * @return array<string, mixed>
	 */
	public static function confirm( string $description = 'Must be exactly true to acknowledge permanent deletion.' ): array {
		return [ 'type' => 'boolean', 'enum' => [ true ], 'description' => $description ];
	}

	/**
	 * Accept only a short version-shaped token (no spaces or markup); anything else is null.
	 *
	 * @param mixed $value Header or update-transient value.
	 */
	public static function version_token( $value ): ?string {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		return 1 === preg_match( '/^[0-9][0-9A-Za-z.+-]{0,31}$/D', $value ) ? $value : null;
	}
}
