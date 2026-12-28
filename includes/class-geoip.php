<?php
/**
 * Zero-dependency pure-PHP MaxMind GeoLite2 MMDB v2 reader (IPv4 & IPv6).
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GeoIP {

	private const METADATA_MARKER = "\xab\xcd\xefMaxMind.com";

	/**
	 * File handle.
	 *
	 * @var resource|null
	 */
	private $fh = null;

	private int $node_count       = 0;
	private int $record_size      = 0;
	private int $node_byte_size   = 0;
	private int $search_tree_size = 0;
	private int $data_section_off = 0;
	private int $ip_version       = 4;
	private int $ipv4_start_node  = 0;
	private string $db_type       = '';
	private bool $ready           = false;

	/**
	 * Return QuietPulse's upload directory for GeoIP database.
	 */
	public static function upload_dir(): string {
		$upload = wp_upload_dir();
		return trailingslashit( $upload['basedir'] ) . 'quietpulse-analytics';
	}

	/**
	 * Return full path to QuietPulse's GeoLite2-City.mmdb.
	 */
	public static function db_path(): string {
		return trailingslashit( self::upload_dir() ) . 'GeoLite2-City.mmdb';
	}

	/**
	 * Return DB status info for admin UI and CLI.
	 *
	 * @return array{exists:bool,path:string,size_bytes:int,updated_at:string,db_description:string,wp_stat_source_exists:bool}
	 */
	public static function status(): array {
		$path      = self::db_path();
		$upload    = wp_upload_dir();
		$wpstat_db = trailingslashit( $upload['basedir'] ) . 'wp-statistics/GeoLite2-City.mmdb';
		$exists    = is_file( $path ) && is_readable( $path );
		$db_desc   = '';
		if ( $exists ) {
			$reader  = new self( $path );
			$db_desc = $reader->db_type;
			$reader->close();
		}

		return array(
			'exists'                => $exists,
			'path'                  => $path,
			'size_bytes'            => $exists ? (int) filesize( $path ) : 0,
			'updated_at'            => $exists ? gmdate( 'Y-m-d H:i', (int) filemtime( $path ) ) : '',
			'db_description'        => $db_desc,
			'wp_stat_source_exists' => is_file( $wpstat_db ) && is_readable( $wpstat_db ),
		);
	}

	/**
	 * Ensure upload directory exists and is blocked from direct web access.
	 */
	private static function ensure_secure_dir(): string {
		$dir = self::upload_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents( $htaccess, "Deny from all\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		}
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/**
	 * Copy existing GeoLite2-City.mmdb from WP Statistics uploads folder if present.
	 */
	public static function copy_from_wp_statistics(): bool {
		$upload = wp_upload_dir();
		$src    = trailingslashit( $upload['basedir'] ) . 'wp-statistics/GeoLite2-City.mmdb';
		if ( ! is_file( $src ) || ! is_readable( $src ) ) {
			return false;
		}
		self::ensure_secure_dir();
		$dst = self::db_path();
		return @copy( $src, $dst ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Download official GeoIP MMDB database from DB-IP City Lite (CC BY 4.0) or MaxMind GeoLite2 (license key).
	 *
	 * @param string $provider    Optional provider override ('dbip' | 'maxmind').
	 * @param string $license_key Optional MaxMind license key override.
	 * @return array{ok:bool,message:string}
	 */
	public static function download_database( string $provider = '', string $license_key = '' ): array {
		self::ensure_secure_dir();

		if ( '' === $provider ) {
			$provider = (string) Settings::get( 'geoip_provider', 'dbip' );
		}
		if ( ! in_array( $provider, array( 'dbip', 'maxmind' ), true ) ) {
			$provider = 'dbip';
		}

		if ( 'maxmind' === $provider ) {
			if ( '' === $license_key ) {
				$license_key = (string) Settings::get( 'maxmind_license_key', '' );
			}
			$license_key = trim( $license_key );
			if ( '' === $license_key ) {
				return array(
					'ok'      => false,
					'message' => __( 'Please enter your MaxMind License Key before downloading GeoLite2-City.', 'quietpulse-analytics' ),
				);
			}
			$url = add_query_arg(
				array(
					'edition_id'  => 'GeoLite2-City',
					'license_key' => $license_key,
					'suffix'      => 'tar.gz',
				),
				'https://download.maxmind.com/app/geoip_download'
			);
			$res = wp_remote_get( $url, array( 'timeout' => 60 ) );
			if ( is_wp_error( $res ) ) {
				return array( 'ok' => false, 'message' => $res->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 200 !== $code ) {
				return array(
					'ok'      => false,
					/* translators: %d: HTTP status code */
					'message' => sprintf( __( 'MaxMind download failed (HTTP %d). Please verify your License Key.', 'quietpulse-analytics' ), $code ),
				);
			}
			$tar_gz = wp_remote_retrieve_body( $res );
			$tar    = function_exists( 'gzdecode' ) ? @gzdecode( $tar_gz ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $tar || strlen( $tar ) < 100000 ) {
				return array( 'ok' => false, 'message' => __( 'Failed to decompress MaxMind tar.gz archive.', 'quietpulse-analytics' ) );
			}
			$mmdb_data = self::extract_mmdb_from_tar( $tar );
			if ( null === $mmdb_data || ! str_contains( $mmdb_data, self::METADATA_MARKER ) ) {
				return array( 'ok' => false, 'message' => __( 'Could not locate a valid .mmdb file inside the MaxMind archive.', 'quietpulse-analytics' ) );
			}
			return self::write_database_atomic( $mmdb_data, 'MaxMind GeoLite2-City' );
		}

		// Default provider: DB-IP City Lite (CC BY 4.0, no account required).
		$months = array(
			gmdate( 'Y-m' ),
			gmdate( 'Y-m', strtotime( 'first day of last month' ) ),
		);
		$last_err = __( 'Empty response body', 'quietpulse-analytics' );
		foreach ( $months as $ym ) {
			$url = sprintf( 'https://download.db-ip.com/free/dbip-city-lite-%s.mmdb.gz', $ym );
			$res = wp_remote_get( $url, array( 'timeout' => 60 ) );
			if ( is_wp_error( $res ) ) {
				$last_err = $res->get_error_message();
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 404 === $code ) {
				$last_err = 'HTTP 404';
				continue;
			}
			if ( 200 !== $code ) {
				return array(
					'ok'      => false,
					/* translators: %d: HTTP status code */
					'message' => sprintf( __( 'DB-IP download failed (HTTP %d).', 'quietpulse-analytics' ), $code ),
				);
			}
			$body    = wp_remote_retrieve_body( $res );
			$decoded = function_exists( 'gzdecode' ) ? @gzdecode( $body ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $decoded || strlen( $decoded ) < 100000 || ! str_contains( $decoded, self::METADATA_MARKER ) ) {
				return array( 'ok' => false, 'message' => __( 'Failed to decompress a valid DB-IP MMDB database.', 'quietpulse-analytics' ) );
			}
			return self::write_database_atomic( $decoded, 'DB-IP City Lite (' . $ym . ')' );
		}

		return array( 'ok' => false, 'message' => $last_err );
	}

	/**
	 * Minimal pure-PHP TAR stream reader extracting the first *.mmdb file (no PharData dependency).
	 */
	private static function extract_mmdb_from_tar( string $tar ): ?string {
		$len    = strlen( $tar );
		$offset = 0;
		while ( $offset + 512 <= $len ) {
			$header = substr( $tar, $offset, 512 );
			$offset += 512;
			if ( str_repeat( "\0", 512 ) === $header ) {
				break;
			}
			$name     = rtrim( substr( $header, 0, 100 ), "\0 " );
			$prefix   = rtrim( substr( $header, 345, 155 ), "\0 " );
			$full     = '' !== $prefix ? $prefix . '/' . $name : $name;
			$size_oct = trim( rtrim( substr( $header, 124, 12 ), "\0 " ) );
			$size     = '' !== $size_oct ? (int) octdec( $size_oct ) : 0;
			$type     = substr( $header, 156, 1 );

			if ( ( '0' === $type || "\0" === $type || '' === $type ) && str_ends_with( strtolower( $full ), '.mmdb' ) && $size > 0 && $offset + $size <= $len ) {
				return substr( $tar, $offset, $size );
			}
			$offset += (int) ( ceil( $size / 512 ) * 512 );
		}
		return null;
	}

	/**
	 * Atomically write MMDB binary contents to disk.
	 *
	 * @return array{ok:bool,message:string}
	 */
	private static function write_database_atomic( string $bytes, string $label ): array {
		$tmp = self::db_path() . '.tmp';
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		if ( is_object( $wp_filesystem ) ) {
			if ( ! $wp_filesystem->put_contents( $tmp, $bytes, FS_CHMOD_FILE ) ) {
				return array( 'ok' => false, 'message' => __( 'Failed to write database file.', 'quietpulse-analytics' ) );
			}
			if ( ! $wp_filesystem->move( $tmp, self::db_path(), true ) ) {
				wp_delete_file( $tmp );
				return array( 'ok' => false, 'message' => __( 'Failed to finalize database file.', 'quietpulse-analytics' ) );
			}
		} else {
			if ( false === file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return array( 'ok' => false, 'message' => __( 'Failed to write database file.', 'quietpulse-analytics' ) );
			}
			if ( ! copy( $tmp, self::db_path() ) ) {
				wp_delete_file( $tmp );
				return array( 'ok' => false, 'message' => __( 'Failed to finalize database file.', 'quietpulse-analytics' ) );
			}
			wp_delete_file( $tmp );
		}
		return array(
			'ok'      => true,
			/* translators: 1: provider label, 2: formatted file size */
			'message' => sprintf( __( '%1$s updated (%2$s).', 'quietpulse-analytics' ), $label, size_format( strlen( $bytes ) ) ),
		);
	}

	/**
	 * Quick static lookup helper.
	 *
	 * @param string $ip Raw IPv4/IPv6 address.
	 * @return array{country_code:string,region:string,city:string}
	 */
	public static function lookup_ip( string $ip ): array {
		$empty = array(
			'country_code' => '',
			'region'       => '',
			'city'         => '',
		);
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return $empty;
		}
		$path = self::db_path();
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return $empty;
		}
		$reader = new self( $path );
		$res    = $reader->lookup( $ip );
		$reader->close();
		return $res;
	}

	/**
	 * Construct reader from MMDB file path.
	 *
	 * @param string $path Absolute path to .mmdb file.
	 */
	public function __construct( string $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return;
		}
		$fh = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return;
		}
		$this->fh = $fh;

		$size = (int) filesize( $path );
		if ( $size < 128 ) {
			return;
		}
		$tail_len = min( 131072, $size );
		fseek( $this->fh, $size - $tail_len );
		// Random-access binary MMDB metadata seek (no WP_Filesystem equivalent for byte-range reads).
		$tail = fread( $this->fh, $tail_len ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false === $tail ) {
			return;
		}
		$pos = strrpos( $tail, self::METADATA_MARKER );
		if ( false === $pos ) {
			return;
		}
		$meta_offset = ( $size - $tail_len ) + $pos + strlen( self::METADATA_MARKER );
		$meta        = $this->decode_at( $meta_offset, 0 )[0] ?? null;
		if ( ! is_array( $meta ) || empty( $meta['node_count'] ) || empty( $meta['record_size'] ) ) {
			return;
		}

		$this->node_count       = (int) $meta['node_count'];
		$this->record_size      = (int) $meta['record_size'];
		$this->ip_version       = (int) ( $meta['ip_version'] ?? 4 );
		$this->db_type          = (string) ( $meta['database_type'] ?? '' );
		$this->node_byte_size   = (int) ( ( $this->record_size * 2 ) / 8 );
		$this->search_tree_size = $this->node_count * $this->node_byte_size;
		$this->data_section_off = $this->search_tree_size + 16;

		if ( 6 === $this->ip_version ) {
			$node = 0;
			for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
				$node = $this->read_node( $node, 0 );
			}
			$this->ipv4_start_node = $node;
		}

		$this->ready = true;
	}

	/**
	 * Close open file handle.
	 */
	public function close(): void {
		if ( is_resource( $this->fh ) ) {
			fclose( $this->fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$this->fh = null;
		}
		$this->ready = false;
	}

	/**
	 * Look up an IP address in the MMDB database.
	 *
	 * @param string $ip Valid IPv4/IPv6 address.
	 * @return array{country_code:string,region:string,city:string}
	 */
	public function lookup( string $ip ): array {
		$empty = array(
			'country_code' => '',
			'region'       => '',
			'city'         => '',
		);
		if ( ! $this->ready || ! is_resource( $this->fh ) ) {
			return $empty;
		}
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $packed ) {
			return $empty;
		}
		$bit_count = strlen( $packed ) * 8;
		if ( 32 === $bit_count && 6 === $this->ip_version ) {
			$node = $this->ipv4_start_node;
		} elseif ( 128 === $bit_count && 4 === $this->ip_version ) {
			return $empty;
		} else {
			$node = 0;
		}

		for ( $i = 0; $i < $bit_count; $i++ ) {
			if ( $node >= $this->node_count ) {
				break;
			}
			$byte = ord( $packed[ $i >> 3 ] );
			$bit  = 1 & ( $byte >> ( 7 - ( $i % 8 ) ) );
			$node = $this->read_node( $node, $bit );
		}

		if ( $node === $this->node_count || $node < $this->node_count ) {
			return $empty;
		}

		$data_offset = ( $node - $this->node_count ) - 16 + $this->data_section_off;
		if ( $data_offset < $this->data_section_off ) {
			return $empty;
		}

		$record = $this->decode_at( $data_offset, $this->data_section_off )[0] ?? null;
		if ( ! is_array( $record ) ) {
			return $empty;
		}

		$country_code = strtoupper( (string) ( $record['country']['iso_code'] ?? $record['registered_country']['iso_code'] ?? '' ) );
		$city         = (string) ( $record['city']['names']['en'] ?? '' );
		$region       = '';
		if ( ! empty( $record['subdivisions'][0]['names']['en'] ) ) {
			$region = (string) $record['subdivisions'][0]['names']['en'];
		}

		return array(
			'country_code' => substr( $country_code, 0, 2 ),
			'region'       => substr( $region, 0, 80 ),
			'city'         => substr( $city, 0, 80 ),
		);
	}

	/**
	 * Read left (0) or right (1) record from search tree node.
	 */
	private function read_node( int $node_num, int $index ): int {
		$offset = $node_num * $this->node_byte_size;
		fseek( $this->fh, $offset );
		$buf = fread( $this->fh, $this->node_byte_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false === $buf || strlen( $buf ) < $this->node_byte_size ) {
			return $this->node_count;
		}

		if ( 24 === $this->record_size ) {
			$slice = ( 0 === $index ) ? substr( $buf, 0, 3 ) : substr( $buf, 3, 3 );
			return unpack( 'N', "\x00" . $slice )[1];
		}
		if ( 28 === $this->record_size ) {
			$middle = ord( $buf[3] );
			if ( 0 === $index ) {
				return ( ( $middle & 0xF0 ) << 20 ) | unpack( 'N', "\x00" . substr( $buf, 0, 3 ) )[1];
			}
			return ( ( $middle & 0x0F ) << 24 ) | unpack( 'N', "\x00" . substr( $buf, 4, 3 ) )[1];
		}
		if ( 32 === $this->record_size ) {
			$slice = ( 0 === $index ) ? substr( $buf, 0, 4 ) : substr( $buf, 4, 4 );
			return unpack( 'N', $slice )[1];
		}
		return $this->node_count;
	}

	/**
	 * Decode a single MMDB value at absolute file offset.
	 *
	 * @return array{0:mixed,1:int}
	 */
	private function decode_at( int $offset, int $data_base ): array {
		fseek( $this->fh, $offset );
		$ctrl_raw = fread( $this->fh, 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false === $ctrl_raw || '' === $ctrl_raw ) {
			return array( null, $offset + 1 );
		}
		$ctrl   = ord( $ctrl_raw );
		$offset++;
		$type   = $ctrl >> 5;

		// Pointer (type 1).
		if ( 1 === $type ) {
			$ptr_size = ( $ctrl >> 3 ) & 3;
			$b        = fread( $this->fh, $ptr_size + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$offset  += ( $ptr_size + 1 );
			$val      = $ctrl & 7;
			if ( 0 === $ptr_size ) {
				$ptr = ( $val << 8 ) + ord( $b[0] );
			} elseif ( 1 === $ptr_size ) {
				$ptr = ( ( $val << 16 ) + unpack( 'n', $b )[1] ) + 2048;
			} elseif ( 2 === $ptr_size ) {
				$ptr = ( ( $val << 24 ) + unpack( 'N', "\x00" . $b )[1] ) + 526336;
			} else {
				$ptr = unpack( 'N', $b )[1];
			}
			$decoded = $this->decode_at( $data_base + $ptr, $data_base );
			return array( $decoded[0], $offset );
		}

		// Extended type (type 0).
		if ( 0 === $type ) {
			$next_raw = fread( $this->fh, 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$offset++;
			$type = ord( $next_raw ) + 7;
		}

		$size = $ctrl & 0x1F;
		if ( $size >= 29 ) {
			$bytes_to_read = $size - 28;
			$extra         = fread( $this->fh, $bytes_to_read ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$offset       += $bytes_to_read;
			if ( 29 === $size ) {
				$size = 29 + ord( $extra[0] );
			} elseif ( 30 === $size ) {
				$size = 285 + unpack( 'n', $extra )[1];
			} else {
				$size = 65821 + unpack( 'N', "\x00" . $extra )[1];
			}
		}

		switch ( $type ) {
			case 2: // UTF-8 string.
				$val = ( $size > 0 ) ? fread( $this->fh, $size ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				return array( (string) $val, $offset + $size );

			case 3: // Double.
				$raw = fread( $this->fh, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				return array( unpack( 'E', $raw )[1], $offset + 8 );

			case 4: // Bytes.
				$val = ( $size > 0 ) ? fread( $this->fh, $size ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				return array( $val, $offset + $size );

			case 5: // uint16.
			case 6: // uint32.
			case 9: // uint64.
				$raw = ( $size > 0 ) ? fread( $this->fh, $size ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				$int = 0;
				for ( $i = 0; $i < $size; $i++ ) {
					$int = ( $int << 8 ) + ord( $raw[ $i ] );
				}
				return array( $int, $offset + $size );

			case 8: // int32.
				$raw = str_pad( ( $size > 0 ) ? fread( $this->fh, $size ) : '', 4, "\x00", STR_PAD_LEFT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				$u   = unpack( 'N', $raw )[1];
				return array( $u >= 0x80000000 ? $u - 0x100000000 : $u, $offset + $size );

			case 14: // Boolean.
				return array( 0 !== $size, $offset );

			case 15: // Float.
				$raw = fread( $this->fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				return array( unpack( 'G', $raw )[1], $offset + 4 );

			case 7: // Map.
				$map = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $k, $offset ) = $this->decode_at( $offset, $data_base );
					list( $v, $offset ) = $this->decode_at( $offset, $data_base );
					$map[ (string) $k ] = $v;
				}
				return array( $map, $offset );

			case 11: // Array.
				$arr = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $v, $offset ) = $this->decode_at( $offset, $data_base );
					$arr[]              = $v;
				}
				return array( $arr, $offset );

			case 10: // uint128 (skip to hex string).
				$raw = ( $size > 0 ) ? fread( $this->fh, $size ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				return array( bin2hex( $raw ), $offset + $size );

			default:
				return array( null, $offset );
		}
	}
}
