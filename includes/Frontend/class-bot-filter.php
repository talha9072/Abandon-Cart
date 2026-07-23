<?php
/**
 * Bot & junk-cart filtering. On by default. The product's headline feature.
 *
 * @package CartRescue
 */

namespace CartRescue\Frontend;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Scores a capture request for bot signals.
 */
class BotFilter {

	/**
	 * Score a capture request. Higher = more bot-like.
	 *
	 * @param array $signals Signals: user_agent, interacted (bool), referer,
	 *                        time_on_page (float seconds), honeypot (string), ip, has_email.
	 * @return array [ 'score' => int, 'reasons' => string[] ]
	 */
	public function score( array $signals ) {
		$score   = 0;
		$reasons = array();

		// 2. User agent.
		$ua = isset( $signals['user_agent'] ) ? strtolower( trim( $signals['user_agent'] ) ) : '';
		if ( '' === $ua ) {
			$score  += 5;
			$reasons[] = 'empty_ua';
		} else {
			foreach ( $this->bot_signatures() as $sig ) {
				if ( '' !== $sig && false !== strpos( $ua, $sig ) ) {
					$score  += 5;
					$reasons[] = 'ua:' . $sig;
					break;
				}
			}
		}

		// 8. Honeypot.
		if ( ! empty( $signals['honeypot'] ) ) {
			$score  += 10;
			$reasons[] = 'honeypot';
		}

		// 3. Human-interaction proof.
		if ( empty( $signals['interacted'] ) ) {
			$score  += 3;
			$reasons[] = 'no_interaction';
		}

		// 4. Timing.
		$min = (float) Settings::get( 'bot_min_seconds', 1.5 );
		if ( isset( $signals['time_on_page'] ) && $signals['time_on_page'] > 0 && $signals['time_on_page'] < $min ) {
			$score  += 2;
			$reasons[] = 'too_fast';
		}

		// 5. Referer / direct navigation.
		if ( empty( $signals['referer'] ) && empty( $signals['has_prior_pageview'] ) ) {
			$score  += 2;
			$reasons[] = 'no_referer';
		}

		// 6. Per-IP rate limiting.
		if ( ! empty( $signals['ip'] ) && $this->ip_over_limit( $signals['ip'] ) ) {
			$score  += 4;
			$reasons[] = 'ip_rate';
		}

		$score = max( 0, min( 255, $score ) );

		/**
		 * Filter the computed bot score.
		 *
		 * @param int   $score   Score.
		 * @param array $signals Signals.
		 * @param array $request The raw request context.
		 */
		$score = (int) apply_filters( 'cr_bot_score', $score, $signals, $signals );

		return array(
			'score'   => $score,
			'reasons' => array_slice( array_unique( $reasons ), 0, 10 ),
		);
	}

	/**
	 * Is a score high enough to treat as a bot?
	 *
	 * @param int $score Score.
	 * @return bool
	 */
	public function is_bot( $score ) {
		return $score >= 5;
	}

	/**
	 * Track an IP capture attempt and report whether it is over the limit.
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public function ip_over_limit( $ip ) {
		if ( '' === $ip ) {
			return false;
		}
		$max = (int) Settings::get( 'bot_max_per_ip_hour', 5 );
		if ( $max <= 0 ) {
			return false;
		}
		$key   = 'cr_ipc_' . md5( $ip );
		$count = (int) get_transient( $key );
		$count++;
		set_transient( $key, $count, HOUR_IN_SECONDS );
		return $count > $max;
	}

	/**
	 * The active mode: strict | flag | off.
	 *
	 * @return string
	 */
	public function mode() {
		$mode = Settings::get( 'bot_mode', 'strict' );
		return in_array( $mode, array( 'strict', 'flag', 'off' ), true ) ? $mode : 'strict';
	}

	/**
	 * Bot user-agent signatures (defaults + custom list).
	 *
	 * @return string[]
	 */
	private function bot_signatures() {
		$raw   = (string) Settings::get( 'bot_user_agents', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$lines = array_map( 'trim', $lines );
		$lines = array_map( 'strtolower', $lines );
		return array_filter( $lines, 'strlen' );
	}
}
