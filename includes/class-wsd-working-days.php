<?php

defined( 'ABSPATH' ) || exit;

final class WSD_Working_Days {
	private const API_URL          = 'https://www.gov.uk/bank-holidays.json';
	private const CACHE_TRANSIENT  = 'wsd_england_wales_bank_holidays';
	private const FALLBACK_OPTION  = 'wsd_england_wales_bank_holidays_fallback';
	private const LAST_SYNC_OPTION = 'wsd_england_wales_bank_holidays_last_sync';
	private const REFRESH_HOOK     = 'wsd_refresh_bank_holidays';

	public static function init(): void {
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'refresh_bank_holidays' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_refresh_bank_holidays' ) );

		if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::REFRESH_HOOK );
		}
	}

	public static function maybe_refresh_bank_holidays(): void {
		$last_sync = (int) get_option( self::LAST_SYNC_OPTION, 0 );

		if ( $last_sync < time() - 12 * HOUR_IN_SECONDS ) {
			self::refresh_bank_holidays();
		}
	}

	public static function activate(): void {
		if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::REFRESH_HOOK );
		}

		self::refresh_bank_holidays();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::REFRESH_HOOK );
	}

	/**
	 * Refresh England and Wales bank holidays from the official GOV.UK feed.
	 *
	 * A successful response is kept in both a short-lived transient and a
	 * persistent fallback option, so checkout never relies on a live request.
	 *
	 * @return string[]
	 */
	public static function refresh_bank_holidays(): array {
		$response = wp_remote_get(
			self::API_URL,
			array(
				'timeout'    => 5,
				'redirection' => 2,
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return self::stored_bank_holidays();
		}

		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$events = $data['england-and-wales']['events'] ?? array();
		$dates  = array();

		foreach ( $events as $event ) {
			$date = (string) ( $event['date'] ?? '' );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$dates[] = $date;
			}
		}

		$dates = array_values( array_unique( $dates ) );
		if ( empty( $dates ) ) {
			return self::stored_bank_holidays();
		}

		update_option( self::FALLBACK_OPTION, $dates, false );
		update_option( self::LAST_SYNC_OPTION, time(), false );
		set_transient( self::CACHE_TRANSIENT, $dates, 12 * HOUR_IN_SECONDS );

		return $dates;
	}

	/**
	 * @return string[]
	 */
	public static function bank_holidays(): array {
		$dates = get_transient( self::CACHE_TRANSIENT );
		if ( is_array( $dates ) && ! empty( $dates ) ) {
			return $dates;
		}

		$dates = self::stored_bank_holidays();
		if ( ! empty( $dates ) ) {
			set_transient( self::CACHE_TRANSIENT, $dates, 12 * HOUR_IN_SECONDS );
		}

		return $dates;
	}

	public static function is_working_day( DateTimeInterface $date, ?array $bank_holidays = null ): bool {
		if ( (int) $date->format( 'N' ) >= 6 ) {
			return false;
		}

		$bank_holidays ??= self::bank_holidays();

		return ! in_array( $date->format( 'Y-m-d' ), $bank_holidays, true );
	}

	public static function dispatch_is_deferred( DateTimeImmutable $now, string $cutoff, ?array $bank_holidays = null ): bool {
		if ( ! self::is_working_day( $now, $bank_holidays ) ) {
			return true;
		}

		$cutoff_parts = self::parse_cutoff( $cutoff );
		$cutoff_at    = $now->setTime( $cutoff_parts[0], $cutoff_parts[1] );

		return $now >= $cutoff_at;
	}

	/** Dispatch moves to the next working day at the cutoff. */
	public static function dispatch_date( DateTimeImmutable $now, string $cutoff, ?array $bank_holidays = null ): DateTimeImmutable {
		if ( ! self::dispatch_is_deferred( $now, $cutoff, $bank_holidays ) ) {
			return $now->setTime( 0, 0 );
		}

		return self::next_working_day( $now, $bank_holidays );
	}

	public static function next_day_delivery_date( DateTimeImmutable $now, string $cutoff, ?array $bank_holidays = null ): DateTimeImmutable {
		$dispatch = self::dispatch_date( $now, $cutoff, $bank_holidays );

		return self::next_working_day( $dispatch, $bank_holidays );
	}

	public static function next_working_day( DateTimeImmutable $date, ?array $bank_holidays = null ): DateTimeImmutable {
		$candidate = $date->setTime( 0, 0 );

		do {
			$candidate = $candidate->modify( '+1 day' );
		} while ( ! self::is_working_day( $candidate, $bank_holidays ) );

		return $candidate;
	}

	/**
	 * @return string[]
	 */
	private static function stored_bank_holidays(): array {
		$dates = get_option( self::FALLBACK_OPTION, array() );

		return is_array( $dates ) ? $dates : array();
	}

	/**
	 * @return int[]
	 */
	private static function parse_cutoff( string $cutoff ): array {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $cutoff, $matches ) ) {
			return array( 15, 0 );
		}

		return array( (int) $matches[1], (int) $matches[2] );
	}
}
