<?php
/**
 * Title: Whole-home renovations page
 * Slug: alder-finch/service-whole-home
 * Categories: alder-finch
 * Description: The whole-home service page: hero with typical price, three price tiers, timeline, finished projects, estimate card and questions.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$alder_finch_copy = array(
	'service'          => 'whole-home',
	'heading'          => __( 'Several rooms, one plan and one price', 'alder-finch' ),
	'lead'             => __( 'Walls opened, a basement made liveable, or a whole floor reworked. One designer, one project lead and one fixed price for all of it.', 'alder-finch' ),
	'primary'          => __( 'Price my project', 'alder-finch' ),
	'secondary'        => __( 'Projects we’ve built', 'alder-finch' ),
	'image'            => 'living',
	'image_alt'        => __( 'Open living room with a timber ceiling and a large sofa', 'alder-finch' ),
	'costs_heading'    => __( 'Three sizes of whole-home work', 'alder-finch' ),
	'costs_text'       => __( 'Ranges for homes of 1,200–2,400 sq ft in Pierce County, including design, labour, materials, permits and clean-up.', 'alder-finch' ),
	'steps_heading'    => __( 'From first visit to moving back in', 'alder-finch' ),
	'steps_text'       => __( 'Bigger jobs need drawings and a building permit, so we plan for longer up front and keep the build itself as short as we can.', 'alder-finch' ),
	'steps'            => array(
		array(
			'label' => __( 'Week 0', 'alder-finch' ),
			'title' => __( 'Site visit.', 'alder-finch' ),
			'text'  => __( 'Measure every room, check the structure, walk through your estimate.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Weeks 1–3', 'alder-finch' ),
			'title' => __( 'Design and fixed price.', 'alder-finch' ),
			'text'  => __( 'Drawings, engineering where walls move, finishes, schedule.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Weeks 4–8', 'alder-finch' ),
			'title' => __( 'Permits and orders.', 'alder-finch' ),
			'text'  => __( 'You stay in the house as it is.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Months 3–6', 'alder-finch' ),
			'title' => __( 'Build.', 'alder-finch' ),
			'text'  => __( 'Room by room where we can, so part of the house stays usable.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Handover', 'alder-finch' ),
			'title' => __( 'Walk-through and snag list,', 'alder-finch' ),
			'text'  => __( 'then the 10-year warranty starts.', 'alder-finch' ),
		),
	),
	'work_heading'     => __( 'Projects we’ve built', 'alder-finch' ),
	'work'             => array(
		array(
			'image' => 'marble',
			'alt'   => __( 'Bright kitchen opened into the living room, with a marble island', 'alder-finch' ),
			'title' => __( 'Open main floor, Gig Harbor', 'alder-finch' ),
			'meta'  => __( 'Whole floor · 4 months', 'alder-finch' ),
		),
		array(
			'image' => 'reno',
			'alt'   => __( 'Kitchen during the build, with the walls stripped and the cabinets covered', 'alder-finch' ),
			'title' => __( 'Kitchen and dining room, Fircrest', 'alder-finch' ),
			'meta'  => __( 'Two rooms · during the build', 'alder-finch' ),
		),
	),
	'estimate_eyebrow' => __( 'Price your project', 'alder-finch' ),
	'estimate_heading' => __( 'Your range, line by line, in about a minute', 'alder-finch' ),
	'faq_heading'      => __( 'Whole-home questions', 'alder-finch' ),
	'faq'              => array(
		array(
			'question' => __( 'Do we need to move out?', 'alder-finch' ),
			'answer'   => __( 'For two rooms, usually not. For a whole floor or the whole home, most families move out for the noisiest weeks. We plan the build so you know those dates at the start.', 'alder-finch' ),
		),
		array(
			'question' => __( 'Can you remove a load-bearing wall?', 'alder-finch' ),
			'answer'   => __( 'Yes. A structural engineer sizes the beam, the city approves the drawings, and the beam and posts are in the fixed price.', 'alder-finch' ),
		),
		array(
			'question' => __( 'Who designs it?', 'alder-finch' ),
			'answer'   => __( 'Our own designer draws the plan with you, and your project lead prices every line of it, so the design and the price never drift apart.', 'alder-finch' ),
		),
	),
);

require get_theme_file_path( 'inc/partials/service-page.php' );
