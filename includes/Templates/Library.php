<?php
/**
 * The 25 free templates, written for Formume.
 *
 * @package Formume
 */

namespace Formume\Templates;

use Formume\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Each template: id, title, category, summary, and a form (steps, fields, rules, options) that Schema cleans like any other.
 * Add-ons add more with the formume_templates filter.
 */
final class Library {

	/**
	 * Categories in display order.
	 *
	 * @return array id => label
	 */
	public static function categories() {
		$cats = array(
			'contact'  => __( 'Contact', 'formume' ),
			'leads'    => __( 'Leads and quotes', 'formume' ),
			'bookings' => __( 'Bookings', 'formume' ),
			'jobs'     => __( 'Jobs', 'formume' ),
			'feedback' => __( 'Feedback', 'formume' ),
			'events'   => __( 'Events', 'formume' ),
		);
		/**
		 * Adds template categories (Formume Pro: surveys, orders, education…).
		 *
		 * @param array $cats id => label.
		 */
		return (array) apply_filters( 'formume_template_categories', $cats );
	}

	/**
	 * Every template, with its cleaned form.
	 *
	 * @return array
	 */
	public static function all() {
		$out = array();
		foreach ( self::raw() as $t ) {
			$t['config'] = Schema::clean( $t['config'] );
			$out[]       = $t;
		}
		/**
		 * Adds or changes templates (Formume Pro adds its own).
		 *
		 * @param array $templates Templates.
		 */
		return (array) apply_filters( 'formume_templates', $out );
	}

	/**
	 * One template, or null.
	 *
	 * @param string $id Template id.
	 * @return array|null
	 */
	public static function find( $id ) {
		foreach ( self::all() as $t ) {
			if ( $t['id'] === $id && empty( $t['pro'] ) ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * A field.
	 *
	 * @param string $id    Id without f_.
	 * @param string $type  Type.
	 * @param string $label Label.
	 * @param array  $more  Other settings (r = required shorthand).
	 * @return array
	 */
	private static function f( $id, $type, $label, array $more = array() ) {
		if ( isset( $more['r'] ) ) {
			$more['required'] = (bool) $more['r'];
			unset( $more['r'] );
		}
		return array_merge(
			array(
				'id'    => 'f_' . $id,
				'type'  => $type,
				'label' => $label,
				'step'  => 's_1',
				'cols'  => 12,
			),
			$more
		);
	}

	/**
	 * A template.
	 *
	 * @param string $id       Id.
	 * @param string $title    Title.
	 * @param string $category Category id.
	 * @param string $summary  One line.
	 * @param array  $fields   Fields.
	 * @param array  $extra    steps, rules, options, after, emails.
	 * @return array
	 */
	private static function t( $id, $title, $category, $summary, array $fields, array $extra = array() ) {
		$steps = isset( $extra['steps'] ) ? $extra['steps'] : array(
			array(
				'id'    => 's_1',
				'title' => '',
			),
		);
		return array(
			'id'       => $id,
			'title'    => $title,
			'category' => $category,
			'summary'  => $summary,
			'steps'    => count( $steps ),
			'config'   => array(
				'steps'   => $steps,
				'fields'  => $fields,
				'rules'   => isset( $extra['rules'] ) ? $extra['rules'] : array(),
				'options' => isset( $extra['options'] ) ? $extra['options'] : array(),
				'after'   => isset( $extra['after'] ) ? $extra['after'] : array(
					'type'    => 'message',
					'message' => __( 'Thanks! We got your message and will reply soon.', 'formume' ),
				),
			),
		);
	}

	/**
	 * Rule: show a field or step when a field has an answer.
	 *
	 * @param string $id     Rule id without r_.
	 * @param string $kind   field | step.
	 * @param string $target Target id.
	 * @param string $field  Field that decides.
	 * @param string $op     Operator.
	 * @param string $value  Value.
	 * @param string $action show | hide.
	 * @return array
	 */
	private static function rule( $id, $kind, $target, $field, $op, $value, $action = 'show' ) {
		return array(
			'id'     => 'r_' . $id,
			'target' => array(
				'kind' => $kind,
				'id'   => $target,
			),
			'action' => $action,
			'when'   => array(
				'match' => 'all',
				'items' => array(
					array(
						'field' => $field,
						'op'    => $op,
						'value' => $value,
					),
				),
			),
		);
	}

	/**
	 * The templates before cleaning.
	 *
	 * @return array
	 */
	private static function raw() {
		$name    = self::f( 'name', 'name', __( 'Your name', 'formume' ), array( 'r' => 1 ) );
		$email   = self::f( 'email', 'email', __( 'Email', 'formume' ), array( 'r' => 1, 'cols' => 6 ) );
		$phone   = self::f( 'phone', 'phone', __( 'Phone', 'formume' ), array( 'cols' => 6 ) );
		$message = self::f( 'message', 'textarea', __( 'Message', 'formume' ), array( 'r' => 1 ) );
		$step    = static function ( $f, $s ) {
			$f['step'] = $s;
			return $f;
		};
		$on      = static function ( $f, array $more ) {
			return array_merge( $f, $more );
		};

		return array(
			// Contact.
			self::t( 'contact', __( 'Contact us', 'formume' ), 'contact', __( 'Name, email, message', 'formume' ), array( $name, $email, $phone, $message ) ),
			self::t(
				'callback',
				__( 'Call me back', 'formume' ),
				'contact',
				__( 'Phone and the best time to call', 'formume' ),
				array(
					$name,
					$on( $phone, array( 'required' => true ) ),
					self::f( 'when', 'radio', __( 'Best time to call', 'formume' ), array( 'r' => 1, 'cols' => 6, 'options' => array( __( 'Morning', 'formume' ), __( 'Afternoon', 'formume' ), __( 'Evening', 'formume' ) ) ) ),
					self::f( 'topic', 'text', __( 'What is it about?', 'formume' ), array( 'cols' => 6 ) ),
				)
			),
			self::t(
				'newsletter',
				__( 'Newsletter sign-up', 'formume' ),
				'contact',
				__( 'First name, email, consent', 'formume' ),
				array(
					self::f( 'first', 'text', __( 'First name', 'formume' ), array( 'cols' => 6 ) ),
					$email,
					self::f( 'agree', 'consent', __( 'Send me the newsletter. I can unsubscribe at any time.', 'formume' ), array( 'r' => 1 ) ),
				),
				array(
					'options' => array( 'submitLabel' => __( 'Subscribe', 'formume' ) ),
					'after'   => array(
						'type'    => 'message',
						'message' => __( 'You are on the list. Thank you!', 'formume' ),
					),
				)
			),
			self::t(
				'support',
				__( 'Support ticket', 'formume' ),
				'contact',
				__( 'Topic, priority, screenshot', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'topic', 'select', __( 'Topic', 'formume' ), array( 'r' => 1, 'cols' => 6, 'options' => array( __( 'Billing', 'formume' ), __( 'Technical problem', 'formume' ), __( 'My account', 'formume' ), __( 'Something else', 'formume' ) ) ) ),
					self::f( 'priority', 'radio', __( 'How urgent is it?', 'formume' ), array( 'cols' => 6, 'options' => array( __( 'Low', 'formume' ), __( 'Normal', 'formume' ), __( 'Urgent', 'formume' ) ) ) ),
					self::f( 'details', 'textarea', __( 'What happened?', 'formume' ), array( 'r' => 1 ) ),
					self::f( 'shot', 'file', __( 'Screenshot', 'formume' ), array( 'accept' => 'images', 'maxMb' => 5, 'max' => 3 ) ),
				)
			),
			self::t(
				'brochure',
				__( 'Brochure request', 'formume' ),
				'contact',
				__( 'Address and the brochures wanted', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'which', 'checkbox', __( 'Which brochures?', 'formume' ), array( 'r' => 1, 'options' => array( __( 'Products', 'formume' ), __( 'Services', 'formume' ), __( 'Price list', 'formume' ) ) ) ),
					self::f( 'address', 'address', __( 'Postal address', 'formume' ), array( 'r' => 1 ) ),
				)
			),

			// Leads and quotes.
			self::t(
				'quote',
				__( 'Quote request', 'formume' ),
				'leads',
				__( 'Project, budget, files', 'formume' ),
				array(
					$name,
					$email,
					$phone,
					$step( self::f( 'need', 'radio', __( 'What do you need?', 'formume' ), array( 'r' => 1, 'options' => array( __( 'Website', 'formume' ), __( 'Online shop', 'formume' ), __( 'Something else', 'formume' ) ) ) ), 's_2' ),
					$step( self::f( 'budget', 'select', __( 'Budget', 'formume' ), array( 'cols' => 6, 'options' => array( __( 'Under 2,000', 'formume' ), __( '2,000 – 5,000', 'formume' ), __( '5,000 – 10,000', 'formume' ), __( 'Over 10,000', 'formume' ) ) ) ), 's_2' ),
					$step( self::f( 'deadline', 'date', __( 'Ideal start date', 'formume' ), array( 'cols' => 6 ) ), 's_2' ),
					$step( self::f( 'about', 'textarea', __( 'About the project', 'formume' ) ), 's_2' ),
					$step( self::f( 'brief', 'file', __( 'Brief or sketches', 'formume' ), array( 'accept' => 'both', 'max' => 3 ) ), 's_3' ),
				),
				array(
					'steps'   => array(
						array( 'id' => 's_1', 'title' => __( 'About you', 'formume' ) ),
						array( 'id' => 's_2', 'title' => __( 'Your project', 'formume' ) ),
						array( 'id' => 's_3', 'title' => __( 'Files', 'formume' ) ),
					),
					'rules'   => array( self::rule( 'files', 'step', 's_3', 'f_need', 'is', __( 'Something else', 'formume' ), 'hide' ) ),
					'options' => array( 'submitLabel' => __( 'Send request', 'formume' ) ),
				)
			),
			self::t(
				'website-brief',
				__( 'Website project brief', 'formume' ),
				'leads',
				__( 'Goals, pages, deadline, budget', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'company', 'text', __( 'Company', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'site', 'url', __( 'Current website', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'goals', 'checkbox', __( 'What should the site do?', 'formume' ), array( 'options' => array( __( 'Bring in leads', 'formume' ), __( 'Sell online', 'formume' ), __( 'Take bookings', 'formume' ), __( 'Share news', 'formume' ) ) ) ),
					self::f( 'pages', 'number', __( 'About how many pages?', 'formume' ), array( 'cols' => 6, 'min' => 1, 'max' => 500 ) ),
					self::f( 'deadline', 'date', __( 'Deadline', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'budget', 'select', __( 'Budget', 'formume' ), array( 'options' => array( __( 'Under 2,000', 'formume' ), __( '2,000 – 5,000', 'formume' ), __( 'Over 5,000', 'formume' ) ) ) ),
				)
			),
			self::t(
				'consultation',
				__( 'Free consultation', 'formume' ),
				'leads',
				__( 'Service, preferred date, question', 'formume' ),
				array(
					$name,
					$email,
					$phone,
					self::f( 'service', 'select', __( 'Service', 'formume' ), array( 'r' => 1, 'cols' => 6, 'options' => array( __( 'Advice', 'formume' ), __( 'Planning', 'formume' ), __( 'Review', 'formume' ) ) ) ),
					self::f( 'date', 'date', __( 'Preferred date', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'question', 'textarea', __( 'What would you like to talk about?', 'formume' ) ),
				)
			),
			self::t(
				'partnership',
				__( 'Partnership enquiry', 'formume' ),
				'leads',
				__( 'Company, type of partnership, idea', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'company', 'text', __( 'Company', 'formume' ), array( 'r' => 1, 'cols' => 6 ) ),
					self::f( 'site', 'url', __( 'Website', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'kind', 'radio', __( 'Type of partnership', 'formume' ), array( 'options' => array( __( 'Reseller', 'formume' ), __( 'Referral', 'formume' ), __( 'Co-marketing', 'formume' ), __( 'Other', 'formume' ) ) ) ),
					self::f( 'idea', 'textarea', __( 'Your idea', 'formume' ), array( 'r' => 1 ) ),
				)
			),
			self::t(
				'product-enquiry',
				__( 'Product enquiry', 'formume' ),
				'leads',
				__( 'Product, quantity, country', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'product', 'text', __( 'Product', 'formume' ), array( 'r' => 1, 'cols' => 6 ) ),
					self::f( 'qty', 'number', __( 'Quantity', 'formume' ), array( 'cols' => 6, 'min' => 1 ) ),
					self::f( 'country', 'country', __( 'Country', 'formume' ) ),
					self::f( 'question', 'textarea', __( 'Question', 'formume' ) ),
				)
			),

			// Bookings.
			self::t(
				'booking',
				__( 'Booking request', 'formume' ),
				'bookings',
				__( 'Date, time, people', 'formume' ),
				array(
					$name,
					$email,
					$phone,
					self::f( 'date', 'date', __( 'Date', 'formume' ), array( 'r' => 1, 'cols' => 4 ) ),
					self::f( 'time', 'time', __( 'Time', 'formume' ), array( 'r' => 1, 'cols' => 4 ) ),
					self::f( 'people', 'number', __( 'People', 'formume' ), array( 'r' => 1, 'cols' => 4, 'min' => 1, 'max' => 50 ) ),
					self::f( 'notes', 'textarea', __( 'Anything we should know?', 'formume' ) ),
				),
				array( 'options' => array( 'submitLabel' => __( 'Request booking', 'formume' ) ) )
			),
			self::t(
				'table',
				__( 'Table reservation', 'formume' ),
				'bookings',
				__( 'Guests, occasion, requests', 'formume' ),
				array(
					$name,
					$on( $phone, array( 'required' => true ) ),
					self::f( 'date', 'date', __( 'Date', 'formume' ), array( 'r' => 1, 'cols' => 4 ) ),
					self::f( 'time', 'time', __( 'Time', 'formume' ), array( 'r' => 1, 'cols' => 4 ) ),
					self::f( 'guests', 'select', __( 'Guests', 'formume' ), array( 'r' => 1, 'cols' => 4, 'options' => array( '1', '2', '3', '4', '5', '6', '7', '8+' ) ) ),
					self::f( 'occasion', 'select', __( 'Occasion', 'formume' ), array( 'options' => array( __( 'None', 'formume' ), __( 'Birthday', 'formume' ), __( 'Anniversary', 'formume' ), __( 'Business', 'formume' ) ) ) ),
					self::f( 'requests', 'textarea', __( 'Special requests', 'formume' ) ),
				)
			),
			self::t(
				'appointment',
				__( 'Appointment request', 'formume' ),
				'bookings',
				__( 'Service, day, morning or afternoon', 'formume' ),
				array(
					$name,
					$email,
					$phone,
					self::f( 'service', 'select', __( 'Service', 'formume' ), array( 'r' => 1, 'options' => array( __( 'First visit', 'formume' ), __( 'Follow-up', 'formume' ), __( 'Other', 'formume' ) ) ) ),
					self::f( 'date', 'date', __( 'Preferred day', 'formume' ), array( 'r' => 1, 'cols' => 6 ) ),
					self::f( 'part', 'radio', __( 'Time of day', 'formume' ), array( 'cols' => 6, 'options' => array( __( 'Morning', 'formume' ), __( 'Afternoon', 'formume' ) ) ) ),
					self::f( 'notes', 'textarea', __( 'Notes', 'formume' ) ),
				)
			),
			self::t(
				'venue',
				__( 'Room or venue hire', 'formume' ),
				'bookings',
				__( 'Date, times, attendees, layout', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'org', 'text', __( 'Organisation', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'date', 'date', __( 'Date', 'formume' ), array( 'r' => 1, 'cols' => 6 ) ),
					self::f( 'from', 'time', __( 'From', 'formume' ), array( 'r' => 1, 'cols' => 4 ) ),
					self::f( 'to', 'time', __( 'Until', 'formume' ), array( 'r' => 1, 'cols' => 4 ) ),
					self::f( 'people', 'number', __( 'Attendees', 'formume' ), array( 'cols' => 4, 'min' => 1 ) ),
					self::f( 'layout', 'radio', __( 'Layout', 'formume' ), array( 'options' => array( __( 'Theatre', 'formume' ), __( 'Classroom', 'formume' ), __( 'Boardroom', 'formume' ), __( 'Standing', 'formume' ) ) ) ),
				)
			),

			// Jobs.
			self::t(
				'job',
				__( 'Job application', 'formume' ),
				'jobs',
				__( 'CV upload, links, notice period', 'formume' ),
				array(
					$name,
					$email,
					$phone,
					self::f( 'profile', 'url', __( 'LinkedIn or portfolio', 'formume' ) ),
					$step( self::f( 'cv', 'file', __( 'CV', 'formume' ), array( 'r' => 1, 'accept' => 'documents' ) ), 's_2' ),
					$step( self::f( 'notice', 'select', __( 'Notice period', 'formume' ), array( 'cols' => 6, 'options' => array( __( 'Can start now', 'formume' ), __( '2 weeks', 'formume' ), __( '1 month', 'formume' ), __( '3 months', 'formume' ) ) ) ), 's_2' ),
					$step( self::f( 'salary', 'text', __( 'Expected salary', 'formume' ), array( 'cols' => 6 ) ), 's_2' ),
					$step( self::f( 'cover', 'textarea', __( 'Why this job?', 'formume' ) ), 's_2' ),
				),
				array(
					'steps'   => array(
						array( 'id' => 's_1', 'title' => __( 'About you', 'formume' ) ),
						array( 'id' => 's_2', 'title' => __( 'Your experience', 'formume' ) ),
					),
					'options' => array( 'submitLabel' => __( 'Send application', 'formume' ) ),
				)
			),
			self::t(
				'volunteer',
				__( 'Volunteer sign-up', 'formume' ),
				'jobs',
				__( 'Availability, interests, motivation', 'formume' ),
				array(
					$name,
					$email,
					$phone,
					self::f( 'when', 'checkbox', __( 'When can you help?', 'formume' ), array( 'r' => 1, 'options' => array( __( 'Weekdays', 'formume' ), __( 'Evenings', 'formume' ), __( 'Weekends', 'formume' ) ) ) ),
					self::f( 'why', 'textarea', __( 'Why would you like to volunteer?', 'formume' ) ),
				)
			),
			self::t(
				'internship',
				__( 'Internship application', 'formume' ),
				'jobs',
				__( 'Studies, CV, motivation', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'school', 'text', __( 'University or school', 'formume' ), array( 'r' => 1, 'cols' => 6 ) ),
					self::f( 'course', 'text', __( 'Course', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'cv', 'file', __( 'CV', 'formume' ), array( 'r' => 1, 'accept' => 'documents' ) ),
					self::f( 'why', 'textarea', __( 'What would you like to learn?', 'formume' ) ),
				)
			),

			// Feedback.
			self::t(
				'feedback',
				__( 'Customer feedback', 'formume' ),
				'feedback',
				__( 'Rating, what went well, what to improve', 'formume' ),
				array(
					self::f( 'rating', 'rating', __( 'How was your experience?', 'formume' ), array( 'r' => 1, 'max' => 5 ) ),
					self::f( 'good', 'textarea', __( 'What went well?', 'formume' ) ),
					self::f( 'better', 'textarea', __( 'What could we do better?', 'formume' ) ),
					self::f( 'email', 'email', __( 'Email (if you would like a reply)', 'formume' ) ),
				)
			),
			self::t(
				'recommend',
				__( 'Would you recommend us?', 'formume' ),
				'feedback',
				__( 'Score from 0 to 10 and the reason', 'formume' ),
				array(
					self::f( 'score', 'slider', __( 'How likely are you to recommend us to a friend?', 'formume' ), array( 'r' => 1, 'min' => 0, 'max' => 10, 'help' => __( '0 = not at all, 10 = very likely', 'formume' ) ) ),
					self::f( 'why', 'textarea', __( 'What is the main reason for your score?', 'formume' ) ),
				)
			),
			self::t(
				'testimonial',
				__( 'Testimonial', 'formume' ),
				'feedback',
				__( 'Quote, rating, photo, permission', 'formume' ),
				array(
					$name,
					self::f( 'role', 'text', __( 'Role and company', 'formume' ) ),
					self::f( 'rating', 'rating', __( 'Rating', 'formume' ), array( 'max' => 5 ) ),
					self::f( 'quote', 'textarea', __( 'Your testimonial', 'formume' ), array( 'r' => 1 ) ),
					self::f( 'photo', 'file', __( 'Photo (optional)', 'formume' ), array( 'accept' => 'images' ) ),
					self::f( 'ok', 'consent', __( 'You may publish this with my name.', 'formume' ), array( 'r' => 1 ) ),
				)
			),
			self::t(
				'bug',
				__( 'Bug report', 'formume' ),
				'feedback',
				__( 'Page, steps to repeat, screenshot', 'formume' ),
				array(
					$email,
					self::f( 'page', 'url', __( 'Page where it happened', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'what', 'textarea', __( 'What happened?', 'formume' ), array( 'r' => 1 ) ),
					self::f( 'steps', 'textarea', __( 'How can we see it too?', 'formume' ), array( 'help' => __( 'The steps you took, one per line.', 'formume' ) ) ),
					self::f( 'device', 'select', __( 'Device', 'formume' ), array( 'cols' => 6, 'options' => array( __( 'Computer', 'formume' ), __( 'Phone', 'formume' ), __( 'Tablet', 'formume' ) ) ) ),
					self::f( 'shot', 'file', __( 'Screenshot', 'formume' ), array( 'accept' => 'images', 'max' => 3 ) ),
				)
			),

			// Events.
			self::t(
				'rsvp',
				__( 'Event RSVP', 'formume' ),
				'events',
				__( 'Attending, guests, diet', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'coming', 'radio', __( 'Will you come?', 'formume' ), array( 'r' => 1, 'options' => array( __( 'Yes', 'formume' ), __( 'No', 'formume' ), __( 'Maybe', 'formume' ) ) ) ),
					self::f( 'guests', 'number', __( 'Guests with you', 'formume' ), array( 'cols' => 6, 'min' => 0, 'max' => 10 ) ),
					self::f( 'diet', 'checkbox', __( 'Dietary needs', 'formume' ), array( 'options' => array( __( 'Vegetarian', 'formume' ), __( 'Vegan', 'formume' ), __( 'Gluten-free', 'formume' ), __( 'Halal', 'formume' ) ) ) ),
				),
				array(
					'rules' => array(
						self::rule( 'guests', 'field', 'f_guests', 'f_coming', 'is', __( 'Yes', 'formume' ) ),
						self::rule( 'diet', 'field', 'f_diet', 'f_coming', 'is', __( 'Yes', 'formume' ) ),
					),
				)
			),
			self::t(
				'registration',
				__( 'Event registration', 'formume' ),
				'events',
				__( 'Ticket details and sessions', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'company', 'text', __( 'Company', 'formume' ), array( 'cols' => 6 ) ),
					self::f( 'title', 'text', __( 'Job title', 'formume' ), array( 'cols' => 6 ) ),
					$step( self::f( 'sessions', 'checkbox', __( 'Sessions', 'formume' ), array( 'r' => 1, 'options' => array( __( 'Morning keynote', 'formume' ), __( 'Workshop A', 'formume' ), __( 'Workshop B', 'formume' ), __( 'Evening drinks', 'formume' ) ) ) ), 's_2' ),
					$step( self::f( 'diet', 'select', __( 'Dietary needs', 'formume' ), array( 'options' => array( __( 'None', 'formume' ), __( 'Vegetarian', 'formume' ), __( 'Vegan', 'formume' ), __( 'Other', 'formume' ) ) ) ), 's_2' ),
					$step( self::f( 'agree', 'consent', __( 'I agree to the event terms.', 'formume' ), array( 'r' => 1 ) ), 's_2' ),
				),
				array(
					'steps'   => array(
						array( 'id' => 's_1', 'title' => __( 'Your details', 'formume' ) ),
						array( 'id' => 's_2', 'title' => __( 'Your day', 'formume' ) ),
					),
					'options' => array( 'submitLabel' => __( 'Register', 'formume' ) ),
				)
			),
			self::t(
				'workshop',
				__( 'Workshop sign-up', 'formume' ),
				'events',
				__( 'Session, level, questions', 'formume' ),
				array(
					$name,
					$email,
					self::f( 'session', 'radio', __( 'Session', 'formume' ), array( 'r' => 1, 'options' => array( __( 'Session 1', 'formume' ), __( 'Session 2', 'formume' ), __( 'Session 3', 'formume' ) ) ) ),
					self::f( 'level', 'radio', __( 'Your level', 'formume' ), array( 'options' => array( __( 'New to it', 'formume' ), __( 'Some experience', 'formume' ), __( 'Advanced', 'formume' ) ) ) ),
					self::f( 'questions', 'textarea', __( 'Anything you want covered?', 'formume' ) ),
				)
			),
			self::t(
				'waitlist',
				__( 'Waiting list', 'formume' ),
				'events',
				__( 'Email and what to be told about', 'formume' ),
				array(
					self::f( 'first', 'text', __( 'First name', 'formume' ), array( 'cols' => 6 ) ),
					$email,
					self::f( 'interest', 'checkbox', __( 'Tell me about', 'formume' ), array( 'options' => array( __( 'New dates', 'formume' ), __( 'Early-bird offers', 'formume' ), __( 'News', 'formume' ) ) ) ),
				),
				array(
					'options' => array( 'submitLabel' => __( 'Join the list', 'formume' ) ),
					'after'   => array(
						'type'    => 'message',
						'message' => __( 'You are on the waiting list. We will email you first.', 'formume' ),
					),
				)
			),
		);
	}
}
