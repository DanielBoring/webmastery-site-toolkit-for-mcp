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
	 * Allow callers to omit the entire object when every field is optional.
	 *
	 * @param array<string, mixed> $properties Property schemas.
	 * @return array<string, mixed>
	 */
	public static function optional_input( array $properties ): array {
		return [ 'type' => 'object', 'default' => [], 'properties' => $properties ];
	}
}
