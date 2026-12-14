<?php
/**
 * Title: Bathroom remodels page
 * Slug: alder-finch/service-bathroom
 * Categories: alder-finch
 * Description: The bathroom service page: hero with typical price, three price tiers, timeline, finished bathrooms, estimate card and questions.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$alder_finch_copy = array(
	'service'          => 'bathroom',
	'heading'          => __( 'A bathroom that stays dry behind the tile', 'alder-finch' ),
	'lead'             => __( 'Walk-in showers, tub swaps and heated floors, built on a waterproofed base. You see a price range today, and a fixed price after one visit.', 'alder-finch' ),
	'primary'          => __( 'Price my bathroom', 'alder-finch' ),
	'secondary'        => __( 'Bathrooms we’ve built', 'alder-finch' ),
	'image'            => 'bath2',
	'image_alt'        => __( 'White bathroom with a glass shower, a freestanding tub and a long vanity', 'alder-finch' ),
	'costs_heading'    => __( 'Three levels of bathroom work', 'alder-finch' ),
	'costs_text'       => __( 'Ranges for a typical 40–80 sq ft bathroom in Pierce County, including labour, materials, permits and clean-up.', 'alder-finch' ),
	'steps_heading'    => __( 'From first visit to first shower', 'alder-finch' ),
	'steps_text'       => __( 'Tile and fixtures arrive before we start, so the room is out of use only while we build. If it is your only bathroom, we plan the days without water with you.', 'alder-finch' ),
	'steps'            => array(
		array(
			'label' => __( 'Week 0', 'alder-finch' ),
			'title' => __( 'Site visit.', 'alder-finch' ),
			'text'  => __( 'Measure, check the floor and the plumbing, walk through your estimate.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Week 1', 'alder-finch' ),
			'title' => __( 'Fixed price and design.', 'alder-finch' ),
			'text'  => __( 'Layout, tile, fixtures, schedule.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Weeks 2–3', 'alder-finch' ),
			'title' => __( 'Order and permits.', 'alder-finch' ),
			'text'  => __( 'You keep using your bathroom.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Weeks 4–8', 'alder-finch' ),
			'title' => __( 'Build.', 'alder-finch' ),
			'text'  => __( 'Strip-out, plumbing, waterproofing test, tile, fixtures.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Handover', 'alder-finch' ),
			'title' => __( 'Walk-through and snag list,', 'alder-finch' ),
			'text'  => __( 'then the 10-year warranty starts.', 'alder-finch' ),
		),
	),
	'work_heading'     => __( 'Bathrooms we’ve built', 'alder-finch' ),
	'work'             => array(
		array(
			'image' => 'vanity',
			'alt'   => __( 'Bathroom with a floating wood vanity and stone-look tiles', 'alder-finch' ),
			'title' => __( 'Guest bath, North End', 'alder-finch' ),
			'meta'  => __( 'Remodel · 4 weeks', 'alder-finch' ),
		),
		array(
			'image' => 'bath',
			'alt'   => __( 'Bathroom with a freestanding tub, a glass shower and a long white vanity', 'alder-finch' ),
			'title' => __( 'Main bath, Gig Harbor', 'alder-finch' ),
			'meta'  => __( 'Full rebuild · 6 weeks', 'alder-finch' ),
		),
	),
	'estimate_eyebrow' => __( 'Price your bathroom', 'alder-finch' ),
	'estimate_heading' => __( 'Your range, line by line, in about a minute', 'alder-finch' ),
	'faq_heading'      => __( 'Bathroom questions', 'alder-finch' ),
	'faq'              => array(
		array(
			'question' => __( 'Can you turn our tub into a walk-in shower?', 'alder-finch' ),
			'answer'   => __( 'Yes, it is the job we are asked for most. A tub-to-shower swap with new tile and glass usually sits in the Remodel tier.', 'alder-finch' ),
		),
		array(
			'question' => __( 'How do you stop leaks behind the tile?', 'alder-finch' ),
			'answer'   => __( 'Every wet area gets a waterproof membrane, and we flood-test the shower floor for a day before any tile goes on.', 'alder-finch' ),
		),
		array(
			'question' => __( 'It is our only bathroom. What happens during the work?', 'alder-finch' ),
			'answer'   => __( 'We keep the toilet working at the end of most days and tell you in advance about the few days without water. Many clients book a short stay elsewhere for those days.', 'alder-finch' ),
		),
	),
);

require get_theme_file_path( 'inc/partials/service-page.php' );
