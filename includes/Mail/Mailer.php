<?php
/**
 * Form emails: notifications (up to 10 per form, each with an optional condition) and the auto-reply.
 *
 * @package Formume
 */

namespace Formume\Mail;

use Formume\Entries\EntryRepository;
use Formume\Forms\FormRepository;
use Formume\Rules\Evaluator;
use Formume\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sends through wp_mail(), one email per recipient (people never see each other's addresses), and logs each one.
 * When SMTP is on in Settings, only Formume's own emails use it: other mail on the site is left alone.
 */
final class Mailer {

	/**
	 * True while Formume is sending (the SMTP set-up and failure capture only act then).
	 *
	 * @var bool
	 */
	private static $ours = false;

	/**
	 * Why the last send failed.
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'formume_after_save_entry', array( __CLASS__, 'on_entry' ), 10, 3 );
		add_action( 'phpmailer_init', array( __CLASS__, 'smtp' ), 20 );
		add_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ), 30 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_formume_mail_ok', array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * A form email failed: counts it for the notice in wp-admin and, at most once an hour, tells the site's admin
	 * address through the site's normal mail (not Formume's SMTP, which may be what is broken).
	 *
	 * @param string $to    Address that did not get the email.
	 * @param string $error Reason.
	 */
	private static function alert( $to, $error ) {
		$state = get_option( 'formume_mail_failed', array() );
		$count = isset( $state['count'] ) ? (int) $state['count'] + 1 : 1;
		update_option(
			'formume_mail_failed',
			array(
				'count' => $count,
				'last'  => time(),
			),
			false
		);
		if ( get_transient( 'formume_mail_alert' ) ) {
			return;
		}
		set_transient( 'formume_mail_alert', 1, HOUR_IN_SECONDS );
		$admin = (string) get_option( 'admin_email' );
		if ( ! is_email( $admin ) || strtolower( $admin ) === strtolower( $to ) ) {
			return; // The admin address itself is failing: the wp-admin notice is the only way left.
		}
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] A form email could not be sent', 'formume' ), $site );
		$body    = implode(
			"\n\n",
			array(
				/* translators: %s: email address. */
				sprintf( __( 'Formume could not send an email to %s.', 'formume' ), $to ),
				/* translators: %s: reason from the mail server. */
				sprintf( __( 'Reason: %s', 'formume' ), $error ),
				__( 'The entry itself is saved. Check the delivery log and send it again from there:', 'formume' ) . "\n" . admin_url( 'admin.php?page=formume-settings' ),
				__( 'You get this message at most once an hour.', 'formume' ),
			)
		);
		wp_mail( $admin, $subject, $body );
	}

	/**
	 * wp-admin notice while form emails are failing (people who can change the email settings only).
	 */
	public static function notice() {
		$state = get_option( 'formume_mail_failed', array() );
		if ( empty( $state['count'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$log = admin_url( 'admin.php?page=formume-settings' );
		$ok  = wp_nonce_url( admin_url( 'admin-post.php?action=formume_mail_ok' ), 'formume_mail_ok' );
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Formume:', 'formume' ) . '</strong> ';
		/* translators: %d: number of emails. */
		echo esc_html( sprintf( _n( '%d form email could not be sent. The entries are saved.', '%d form emails could not be sent. The entries are saved.', (int) $state['count'], 'formume' ), (int) $state['count'] ) );
		echo ' <a href="' . esc_url( $log ) . '">' . esc_html__( 'Open the delivery log', 'formume' ) . '</a> · <a href="' . esc_url( $ok ) . '">' . esc_html__( 'Hide until the next failure', 'formume' ) . '</a></p></div>';
	}

	/**
	 * Clears the failure notice (admin-post.php?action=formume_mail_ok).
	 */
	public static function dismiss() {
		check_admin_referer( 'formume_mail_ok' );
		if ( current_user_can( 'manage_options' ) ) {
			delete_option( 'formume_mail_failed' );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=formume' ) );
		exit;
	}

	/**
	 * Emails a visitor the link to finish a form later.
	 *
	 * @param array  $form     Form.
	 * @param int    $entry_id Partial entry id.
	 * @param string $to       Visitor's address.
	 * @param string $link     Link back to the form.
	 * @return string '' when sent, or the reason.
	 */
	public static function send_resume( array $form, $entry_id, $to, $link ) {
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$body = '<p>' . esc_html__( 'Your answers are saved. Use this link to finish the form when you are ready:', 'formume' ) . '</p>'
			. '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Finish the form', 'formume' ) . '</a></p>'
			. '<p style="color:#6b7488;font-size:13px">' . esc_html__( 'The link works for 30 days. If you did not ask for it, you can ignore this email.', 'formume' ) . '</p>';
		return self::send(
			array(
				'to'      => $to,
				/* translators: %s: form name. */
				'subject' => self::subject( sprintf( __( 'Finish later: %s', 'formume' ), $form['title'] ) ),
				'html'    => self::wrap( $body, array( 'site_name' => $site ) ),
			),
			(int) $form['id'],
			(int) $entry_id
		);
	}

	/**
	 * Sends the form's emails for a new entry.
	 *
	 * @param int   $id    Entry id.
	 * @param array $entry Entry (form_id, status, data, meta).
	 * @param array $form  Form.
	 */
	public static function on_entry( $id, $entry, $form ) {
		if ( 'new' !== $entry['status'] ) {
			return;
		}
		foreach ( self::build( $form, (int) $id, $entry['data'], $entry['meta'] ) as $mail ) {
			self::send( $mail, (int) $form['id'], (int) $id );
		}
	}

	/**
	 * The emails an entry gives: list of (to, subject, html, reply_to, kind). Nothing is sent here.
	 *
	 * @param array $form     Form.
	 * @param int   $entry_id Entry id.
	 * @param array $data     Answers.
	 * @param array $meta     Entry meta.
	 * @return array
	 */
	public static function build( array $form, $entry_id, array $data, array $meta ) {
		$config = $form['config'];
		$ctx    = array(
			'config'   => $config,
			'data'     => $data,
			'meta'     => $meta,
			'entry_id' => $entry_id,
			'title'    => $form['title'],
		);
		$tags   = Tags::values( $ctx );
		$out    = array();

		// The visitor's address, so "Reply" in the notification answers them.
		$visitor = '';
		foreach ( $config['fields'] as $f ) {
			if ( '' === $visitor && 'email' === $f['type'] && ! empty( $data[ $f['id'] ] ) && is_email( $data[ $f['id'] ] ) ) {
				$visitor = (string) $data[ $f['id'] ];
			}
		}

		// In "Send to", only email fields can fill in an address: a text field would let visitors pick the recipients.
		$to_tags = $tags;
		foreach ( $config['fields'] as $f ) {
			if ( 'email' !== $f['type'] ) {
				$to_tags[ $f['id'] ] = '';
			}
		}

		foreach ( $config['emails']['notify'] as $n ) {
			if ( ! empty( $n['when'] ) && ! Evaluator::matches( $n['when'], $data ) ) {
				continue;
			}
			$to = self::addresses( Tags::text( '' !== $n['to'] ? $n['to'] : '{admin_email}', $to_tags, $ctx ) );
			/**
			 * Changes who gets a notification.
			 *
			 * @param string[] $to       Addresses.
			 * @param array    $n        The notification settings.
			 * @param array    $form     Form.
			 * @param int      $entry_id Entry id.
			 */
			$to      = self::addresses( implode( ',', (array) apply_filters( 'formume_notification_recipients', $to, $n, $form, $entry_id ) ) );
			$subject = self::subject( Tags::text( '' !== $n['subject'] ? $n['subject'] : __( 'New entry: {form}', 'formume' ), $tags, $ctx ) );
			$html    = self::wrap( Tags::html( '' !== $n['body'] ? $n['body'] : '{all_fields}', $tags, $ctx ), $tags );
			foreach ( $to as $addr ) {
				$out[] = array(
					'to'       => $addr,
					'subject'  => $subject,
					'html'     => $html,
					'reply_to' => $visitor,
					'kind'     => 'notify',
				);
			}
		}

		$ar = $config['emails']['autoReply'];
		if ( ! empty( $ar['on'] ) && ! empty( $data[ $ar['to'] ] ) && is_email( $data[ $ar['to'] ] ) ) {
			$from  = Settings::get( 'fromEmail' );
			$out[] = array(
				'to'       => (string) $data[ $ar['to'] ],
				'subject'  => self::subject( Tags::text( '' !== $ar['subject'] ? $ar['subject'] : __( 'Thanks, we got your message', 'formume' ), $tags, $ctx ) ),
				// The default never repeats what was typed: an auto-reply goes to any address a visitor enters,
				// so copying free text into it would let strangers send their words to others from this site.
				'html'     => self::wrap( Tags::html( '' !== $ar['body'] ? $ar['body'] : __( 'Thanks for getting in touch. We got your message and will reply soon.', 'formume' ), $tags, $ctx ), $tags ),
				'reply_to' => '' !== $from ? $from : (string) get_option( 'admin_email' ),
				'kind'     => 'reply',
			);
		}
		return $out;
	}

	/**
	 * Sends one email and logs it. Returns '' when the mail server took it, or the reason it did not.
	 *
	 * @param array $mail     to, subject, html, reply_to, attachments (file paths).
	 * @param int   $form_id  Form id.
	 * @param int   $entry_id Entry id.
	 * @return string
	 */
	public static function send( array $mail, $form_id, $entry_id ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$from    = Settings::get( 'fromEmail' );
		if ( '' !== $from ) {
			$name      = str_replace( array( '"', "\r", "\n", '<', '>' ), '', Settings::get( 'fromName' ) );
			$headers[] = 'From: ' . ( '' !== $name ? '"' . $name . '" ' : '' ) . '<' . $from . '>';
		}
		if ( ! empty( $mail['reply_to'] ) && is_email( $mail['reply_to'] ) ) {
			$headers[] = 'Reply-To: ' . $mail['reply_to'];
		}
		self::$error = '';
		self::$ours  = true;
		$ok          = wp_mail( $mail['to'], $mail['subject'], $mail['html'], $headers, isset( $mail['attachments'] ) ? (array) $mail['attachments'] : array() );
		self::$ours  = false;
		$error       = $ok ? '' : ( '' !== self::$error ? self::$error : __( 'The mail server did not accept the email.', 'formume' ) );
		Log::add( $form_id, $entry_id, $mail['to'], $mail['subject'], $error );
		if ( '' !== $error && $entry_id ) {
			self::alert( $mail['to'], $error );
		}
		return $error;
	}

	/**
	 * Sends a test email (Settings → Emails).
	 *
	 * @param string $to Address.
	 * @return string '' or the reason it failed.
	 */
	public static function send_test( $to ) {
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Test email from %s', 'formume' ), $site );
		$body    = esc_html__( 'This is a test from Formume. If you can read it, the emails your forms send will arrive too.', 'formume' );
		return self::send(
			array(
				'to'      => $to,
				'subject' => $subject,
				'html'    => self::wrap( $body, array( 'site_name' => $site ) ),
			),
			0,
			0
		);
	}

	/**
	 * Sends a logged email again (rebuilt from its entry, so it matches what was meant to go out).
	 *
	 * @param array $row Log row.
	 * @return string|null '' sent, a reason it failed, or null when it can no longer be rebuilt.
	 */
	public static function resend( array $row ) {
		if ( ! (int) $row['entry_id'] ) {
			return self::send_test( $row['recipient'] );
		}
		$entry = EntryRepository::find( (int) $row['entry_id'] );
		$form  = $entry ? FormRepository::find( $entry['form_id'] ) : null;
		if ( ! $form ) {
			return null;
		}
		foreach ( self::build( $form, $entry['id'], $entry['data'], $entry['meta'] ) as $mail ) {
			if ( $mail['to'] === $row['recipient'] && $mail['subject'] === $row['subject'] ) {
				return self::send( $mail, $form['id'], $entry['id'] );
			}
		}
		return null;
	}

	/**
	 * Points PHPMailer at the SMTP server, for Formume's own emails only (phpmailer_init).
	 *
	 * @param object $phpmailer PHPMailer.
	 */
	public static function smtp( $phpmailer ) {
		$s = Settings::get( 'smtp' );
		if ( ! self::$ours || empty( $s['on'] ) || ! is_object( $phpmailer ) || ! method_exists( $phpmailer, 'isSMTP' ) ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property names.
		$phpmailer->isSMTP();
		$phpmailer->Host        = $s['host'];
		$phpmailer->Port        = $s['port'];
		$phpmailer->SMTPSecure  = 'none' === $s['secure'] ? '' : $s['secure'];
		$phpmailer->SMTPAutoTLS = 'none' !== $s['secure'];
		$phpmailer->SMTPAuth    = '' !== $s['user'];
		$phpmailer->Username    = $s['user'];
		$phpmailer->Password    = Settings::smtp_password();
		$phpmailer->Timeout     = 15;
		// phpcs:enable
	}

	/**
	 * Adds a plain-text version to Formume's own HTML emails (phpmailer_init). Mail apps that do not show HTML read it,
	 * and spam filters score an HTML-only email worse.
	 *
	 * @param object $phpmailer PHPMailer.
	 */
	public static function alt_body( $phpmailer ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property names.
		if ( ! self::$ours || ! is_object( $phpmailer ) || ! isset( $phpmailer->Body ) || ! is_string( $phpmailer->Body ) ) {
			return;
		}
		$phpmailer->AltBody = self::text( $phpmailer->Body );
		// phpcs:enable
	}

	/**
	 * Readable plain text from an email's HTML: links keep their address, paragraphs and lines stay apart. Pure.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function text( $html ) {
		$t = preg_replace( '#<(head|style|script)\b[^>]*>.*?</\1>#is', '', (string) $html );
		$t = preg_replace_callback(
			'#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$url   = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$label = trim( wp_strip_all_tags( $m[3] ) );
				return ( '' === $label || $label === $url ) ? $url : $label . ' (' . $url . ')';
			},
			$t
		);
		$t = preg_replace( '#<br\s*/?>#i', "\n", $t );
		$t = preg_replace( '#<li\b[^>]*>#i', "\n- ", $t );
		$t = preg_replace( '#</(p|div|tr|h[1-6]|li|ul|ol|table|blockquote)>#i', "\n\n", $t );
		$t = preg_replace( '#</t[dh]>#i', '  ', $t );
		$t = html_entity_decode( wp_strip_all_tags( $t, false ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = preg_replace( '/[ \t\x{00A0}]+/u', ' ', $t );
		$t = preg_replace( '/ *\n */', "\n", $t );
		$t = preg_replace( "/\n{3,}/", "\n\n", $t );
		return trim( $t );
	}

	/**
	 * Keeps the reason a Formume email failed (wp_mail_failed).
	 *
	 * @param \WP_Error $error Error.
	 */
	public static function failed( $error ) {
		if ( self::$ours && is_wp_error( $error ) ) {
			self::$error = $error->get_error_message();
		}
	}

	/**
	 * Valid, unique addresses from a list ("a@x.com, b@y.com"), at most 20.
	 *
	 * @param string $list Addresses.
	 * @return string[]
	 */
	public static function addresses( $list ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY ) as $a ) {
			$a = strtolower( trim( $a ) );
			if ( is_email( $a ) && ! in_array( $a, $out, true ) && count( $out ) < 20 ) {
				$out[] = $a;
			}
		}
		return $out;
	}

	/**
	 * A one-line subject.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function subject( $s ) {
		$s = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, 200 ) : substr( $s, 0, 200 );
	}

	/**
	 * The email around a message: a plain card that reads well in every email app (inline styles only).
	 *
	 * @param string $body HTML (already escaped).
	 * @param array  $tags Values (site_name).
	 * @return string
	 */
	public static function wrap( $body, array $tags ) {
		$site = isset( $tags['site_name'] ) ? $tags['site_name'] : '';
		return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
			. '<body style="margin:0;padding:0;background:#f5f6fb">'
			. '<div style="max-width:600px;margin:0 auto;padding:24px 16px">'
			. '<div style="background:#ffffff;border:1px solid #e7e9f2;border-radius:12px;padding:24px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;color:#0f172a">' . $body . '</div>'
			. '<p style="margin:12px 0 0;text-align:center;font-family:Arial,sans-serif;font-size:12px;color:#6b7488">' . esc_html( $site ) . '</p>'
			. '</div></body></html>';
	}
}
